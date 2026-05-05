<?php

/**
 * @file plugins/generic/userManagementOjspro/UserManagementOjsproPlugin.php
 *
 * @class UserManagementOjsproPlugin
 * @ingroup plugins_generic_userManagementOjspro
 *
 * @brief User Management by OJSpro — invisible reCAPTCHA v3 + bulk spam cleanup.
 *
 * Compatible with OJS 3.4 and OMP 3.4 (uses only shared PKP lib classes).
 */

namespace APP\plugins\generic\userManagementOjspro;

use APP\core\Application;
use APP\template\TemplateManager;
use PKP\core\JSONMessage;
use PKP\linkAction\LinkAction;
use PKP\linkAction\request\AjaxModal;
use PKP\plugins\GenericPlugin;
use PKP\plugins\Hook;

use APP\plugins\generic\userManagementOjspro\classes\FormValidatorCaptchaV3;
use APP\plugins\generic\userManagementOjspro\classes\SpamUserManager;
use APP\plugins\generic\userManagementOjspro\classes\UserManagementOjsproSettingsForm;

class UserManagementOjsproPlugin extends GenericPlugin
{
    // -------------------------------------------------------------------------
    // Plugin bootstrap
    // -------------------------------------------------------------------------

    public function register($category, $path, $mainContextId = null): bool
    {
        $success = parent::register($category, $path, $mainContextId);

        if (Application::isUnderMaintenance()) {
            return true;
        }

        if ($success && $this->getEnabled($mainContextId)) {
            // Inject reCAPTCHA v3 JS on the frontend registration page
            Hook::add('TemplateManager::display', [$this, 'injectCaptchaScript']);

            // Add our captcha validator to the registration form validation cycle.
            // PKP fires a class-specific hook: strtolower(ClassName) . '::validate'
            Hook::add('registrationform::validate', [$this, 'validateCaptcha']);
        }

        return $success;
    }

    public function getDisplayName(): string
    {
        return __('plugins.generic.userManagementOjspro.displayName');
    }

    public function getDescription(): string
    {
        return __('plugins.generic.userManagementOjspro.description');
    }

    // -------------------------------------------------------------------------
    // Plugin settings button in the gallery
    // -------------------------------------------------------------------------

    public function getActions($request, $verb): array
    {
        $router = $request->getRouter();
        return array_merge(
            $this->getEnabled() ? [
                new LinkAction(
                    'settings',
                    new AjaxModal(
                        $router->url(
                            $request, null, null, 'manage', null,
                            ['verb' => 'settings', 'plugin' => $this->getName(), 'category' => 'generic']
                        ),
                        $this->getDisplayName()
                    ),
                    __('manager.plugins.settings'),
                    null
                ),
            ] : [],
            parent::getActions($request, $verb)
        );
    }

    // -------------------------------------------------------------------------
    // Settings / AJAX action handler
    // -------------------------------------------------------------------------

    public function manage($args, $request): JSONMessage
    {
        $contextId = $this->getContextId($request);

        switch ($request->getUserVar('verb')) {

            case 'settings':
                $templateMgr = TemplateManager::getManager($request);
                $templateMgr->registerPlugin('function', 'plugin_url', [$this, 'smartyPluginUrl']);

                $form = new UserManagementOjsproSettingsForm($this, $contextId);

                if ($request->getUserVar('save')) {
                    $form->readInputData();
                    if ($form->validate()) {
                        $form->execute();
                        return new JSONMessage(true);
                    }
                } else {
                    $form->initData();
                }
                return new JSONMessage(true, $form->fetch($request));

            case 'previewSpam':
                if (!$request->checkCSRF()) {
                    return new JSONMessage(false, 'Invalid request.');
                }
                $manager = new SpamUserManager($this, $this->getAdminUserId($request));
                $count   = $manager->countMatching($this->readSpamFilters($request));
                return new JSONMessage(true, ['count' => $count]);

            case 'deleteSpam':
                if (!$request->checkCSRF()) {
                    return new JSONMessage(false, 'Invalid request.');
                }
                $adminId = $this->getAdminUserId($request);
                if (!$adminId) {
                    return new JSONMessage(false, __('plugins.generic.userManagementOjspro.error.noAdminUser'));
                }
                $manager = new SpamUserManager($this, $adminId);
                $deleted = $manager->deleteMatching($this->readSpamFilters($request));
                return new JSONMessage(true, ['deleted' => $deleted]);
        }

        return parent::manage($args, $request);
    }

    // -------------------------------------------------------------------------
    // Hook: inject reCAPTCHA v3 on the registration page
    // -------------------------------------------------------------------------

    public function injectCaptchaScript(string $hookName, array $params): bool
    {
        /** @var TemplateManager $templateMgr */
        $templateMgr = $params[0];
        $template    = $params[1] ?? '';

        // Only act on the user registration template
        if (strpos($template, 'userRegister') === false) {
            return false;
        }

        $contextId = $this->getContextIdFromRequest();

        if (!$this->getSetting($contextId, 'captchaEnabled')) {
            return false;
        }

        $siteKey = $this->getSetting($contextId, 'recaptchaSiteKey');
        if (empty($siteKey)) {
            return false;
        }

        $request = Application::get()->getRequest();

        // 1. Load the reCAPTCHA v3 API script
        $templateMgr->addJavaScript(
            'ojsproRecaptchaApi',
            'https://www.google.com/recaptcha/api.js?render=' . urlencode($siteKey),
            ['priority' => TemplateManager::STYLE_SEQUENCE_LATE]
        );

        // 2. Expose the site key to our handler script via a global variable
        $templateMgr->addJavaScript(
            'ojsproRecaptchaConfig',
            'window.ojsproRecaptchaSiteKey = ' . json_encode($siteKey) . ';',
            ['inline' => true, 'priority' => TemplateManager::STYLE_SEQUENCE_LATE]
        );

        // 3. Load our form-submit interceptor
        $handlerUrl = $request->getBaseUrl() . '/' . $this->getPluginPath() . '/js/recaptchaV3.js';
        $templateMgr->addJavaScript(
            'ojsproRecaptchaHandler',
            $handlerUrl,
            ['priority' => TemplateManager::STYLE_SEQUENCE_LAST]
        );

        return false;
    }

    // -------------------------------------------------------------------------
    // Hook: validate reCAPTCHA v3 token during registration form validation
    //
    // PKP calls strtolower(ClassName) . '::validate' AFTER the _checks loop runs.
    // Args: [Form $form, &$returnValue]
    // Return true + set $args[1] = false to signal validation failed.
    // -------------------------------------------------------------------------

    public function validateCaptcha(string $hookName, array $args): bool
    {
        $form      = $args[0];
        $contextId = $this->getContextIdFromRequest();

        if (!$this->getSetting($contextId, 'captchaEnabled')) {
            return false; // Captcha disabled — don't interfere
        }

        $secretKey = $this->getSetting($contextId, 'recaptchaSecretKey');
        if (empty($secretKey)) {
            return false; // Not configured — don't block
        }

        $validator = new FormValidatorCaptchaV3($form, $this, $contextId);

        if (!$validator->isValid()) {
            $form->addError(
                'recaptcha_v3_token',
                __('plugins.generic.userManagementOjspro.captchaFailed')
            );
            $args[1] = false; // Signal validation failure to the Form::validate caller
            return true;      // Tell the hook system we handled the result
        }

        return false; // Captcha passed — let normal flow continue
    }

    // -------------------------------------------------------------------------
    // Private helpers
    // -------------------------------------------------------------------------

    private function getContextId($request): int
    {
        return $request->getContext()?->getId() ?? Application::CONTEXT_SITE;
    }

    private function getContextIdFromRequest(): int
    {
        $request = Application::get()->getRequest();
        return $request->getContext()?->getId() ?? Application::CONTEXT_SITE;
    }

    private function getAdminUserId($request): int
    {
        return (int) ($request->getUser()?->getId() ?? 0);
    }

    /** Reads spam filter parameters from the current request. */
    private function readSpamFilters($request): array
    {
        return [
            'registeredAfter'   => (string) $request->getUserVar('registeredAfter'),
            'registeredBefore'  => (string) $request->getUserVar('registeredBefore'),
            'onlyDisabled'      => (bool)   $request->getUserVar('onlyDisabled'),
            'missingGivenName'  => (bool)   $request->getUserVar('missingGivenName'),
            'missingFamilyName' => (bool)   $request->getUserVar('missingFamilyName'),
            'missingBothNames'  => (bool)   $request->getUserVar('missingBothNames'),
        ];
    }
}
