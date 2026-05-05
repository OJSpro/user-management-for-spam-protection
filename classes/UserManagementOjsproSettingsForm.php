<?php

/**
 * @file plugins/generic/userManagementOjspro/classes/UserManagementOjsproSettingsForm.php
 *
 * @class UserManagementOjsproSettingsForm
 * @ingroup plugins_generic_userManagementOjspro
 *
 * @brief Settings form for the User Management by OJSpro plugin.
 *        Handles captcha configuration only.
 *        Spam cleanup is triggered via separate AJAX verbs in the plugin's manage().
 */

namespace APP\plugins\generic\userManagementOjspro\classes;

use APP\template\TemplateManager;
use PKP\form\Form;
use PKP\form\validation\FormValidatorCSRF;
use PKP\form\validation\FormValidatorPost;

class UserManagementOjsproSettingsForm extends Form
{
    private object $plugin;
    private int $contextId;

    public function __construct(object $plugin, int $contextId = 0)
    {
        $this->plugin    = $plugin;
        $this->contextId = $contextId;

        parent::__construct($plugin->getTemplateResource('settingsForm.tpl'));

        $this->addCheck(new FormValidatorPost($this));
        $this->addCheck(new FormValidatorCSRF($this));
    }

    public function initData(): void
    {
        $this->_data = [
            'captchaEnabled'           => (bool) $this->plugin->getSetting($this->contextId, 'captchaEnabled'),
            'recaptchaSiteKey'         => (string) ($this->plugin->getSetting($this->contextId, 'recaptchaSiteKey') ?? ''),
            'recaptchaSecretKey'       => (string) ($this->plugin->getSetting($this->contextId, 'recaptchaSecretKey') ?? ''),
            'recaptchaScoreThreshold'  => (string) ($this->plugin->getSetting($this->contextId, 'recaptchaScoreThreshold') ?? '0.5'),
        ];
    }

    public function readInputData(): void
    {
        $this->readUserVars([
            'captchaEnabled',
            'recaptchaSiteKey',
            'recaptchaSecretKey',
            'recaptchaScoreThreshold',
        ]);
    }

    public function fetch($request, $template = null, $display = false): string
    {
        $templateMgr = TemplateManager::getManager($request);
        $templateMgr->assign([
            'pluginName' => $this->plugin->getName(),
            'csrfToken'  => $request->getSession()->getCSRFToken(),
            // Pre-translated JS strings (avoids tricky {translate|json_encode} Smarty syntax)
            'ojsproI18n' => [
                'noFilters'     => __('plugins.generic.userManagementOjspro.settings.noFilters'),
                'processing'    => __('plugins.generic.userManagementOjspro.settings.processing'),
                'previewResult' => __('plugins.generic.userManagementOjspro.settings.previewResult'),
                'noMatch'       => __('plugins.generic.userManagementOjspro.settings.noMatch'),
                'deleteConfirm' => __('plugins.generic.userManagementOjspro.settings.deleteConfirm'),
                'deleteResult'  => __('plugins.generic.userManagementOjspro.settings.deleteResult'),
            ],
        ]);
        return parent::fetch($request, $template, $display);
    }

    public function execute(...$functionArgs): void
    {
        $threshold = (float) $this->getData('recaptchaScoreThreshold');
        // Clamp threshold to [0.0, 1.0]
        $threshold = max(0.0, min(1.0, $threshold));

        $this->plugin->updateSetting($this->contextId, 'captchaEnabled',          (bool) $this->getData('captchaEnabled'), 'bool');
        $this->plugin->updateSetting($this->contextId, 'recaptchaSiteKey',         trim((string) $this->getData('recaptchaSiteKey')),   'string');
        $this->plugin->updateSetting($this->contextId, 'recaptchaSecretKey',       trim((string) $this->getData('recaptchaSecretKey')), 'string');
        $this->plugin->updateSetting($this->contextId, 'recaptchaScoreThreshold',  (string) $threshold, 'string');

        parent::execute(...$functionArgs);
    }
}
