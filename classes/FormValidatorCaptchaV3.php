<?php

/**
 * @file plugins/generic/userManagementOjspro/classes/FormValidatorCaptchaV3.php
 *
 * @class FormValidatorCaptchaV3
 * @ingroup plugins_generic_userManagementOjspro
 *
 * @brief Form validation check for Google reCAPTCHA v3 (invisible, score-based).
 */

namespace APP\plugins\generic\userManagementOjspro\classes;

use APP\core\Application;
use Exception;
use PKP\form\validation\FormValidator;

class FormValidatorCaptchaV3 extends FormValidator
{
    private const RECAPTCHA_V3_VERIFY_URL = 'https://www.google.com/recaptcha/api/siteverify';
    private const TOKEN_FIELD = 'recaptcha_v3_token';

    private object $plugin;
    private int $contextId;

    public function __construct(\PKP\form\Form $form, object $plugin, int $contextId = 0)
    {
        parent::__construct(
            $form,
            self::TOKEN_FIELD,
            FormValidator::FORM_VALIDATOR_REQUIRED_VALUE,
            'plugins.generic.userManagementOjspro.captchaFailed'
        );
        $this->plugin = $plugin;
        $this->contextId = $contextId;
    }

    public function isValid(): bool
    {
        // Skip if captcha is disabled
        if (!$this->plugin->getSetting($this->contextId, 'captchaEnabled')) {
            return true;
        }

        $secretKey = $this->plugin->getSetting($this->contextId, 'recaptchaSecretKey');
        if (empty($secretKey)) {
            return true; // Not configured — don't block
        }

        $threshold = (float) ($this->plugin->getSetting($this->contextId, 'recaptchaScoreThreshold') ?: 0.5);
        $token = Application::get()->getRequest()->getUserVar(self::TOKEN_FIELD);

        if (empty($token)) {
            return false;
        }

        try {
            $score = $this->verifyToken((string) $token, $secretKey);
            return $score >= $threshold;
        } catch (Exception $e) {
            // On API failure, don't block the user — fail open
            return true;
        }
    }

    /**
     * Sends the token to Google's siteverify endpoint and returns the score.
     * Throws on API or network failure.
     */
    private function verifyToken(string $token, string $secretKey): float
    {
        $httpClient = Application::get()->getHttpClient();

        $response = $httpClient->request(
            'POST',
            self::RECAPTCHA_V3_VERIFY_URL,
            [
                'multipart' => [
                    ['name' => 'secret',   'contents' => $secretKey],
                    ['name' => 'response', 'contents' => $token],
                ]
            ]
        );

        $data = json_decode((string) $response->getBody(), true);

        if (!is_array($data)) {
            throw new Exception('Invalid response from reCAPTCHA API.');
        }

        if (!($data['success'] ?? false)) {
            $errors = implode(', ', $data['error-codes'] ?? ['unknown']);
            throw new Exception("reCAPTCHA verification failed: {$errors}");
        }

        return (float) ($data['score'] ?? 0.0);
    }
}
