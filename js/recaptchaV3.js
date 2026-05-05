/**
 * recaptchaV3.js — User Management by OJSpro
 *
 * Intercepts the registration form submit, obtains a reCAPTCHA v3 token, injects
 * it as a hidden field, then re-submits natively (bypassing JS listeners so we
 * don't recurse). Falls through silently if reCAPTCHA hasn't loaded yet.
 */
(function ($) {
    'use strict';

    var SITE_KEY   = window.ojsproRecaptchaSiteKey || '';
    var TOKEN_NAME = 'recaptcha_v3_token';

    if (!SITE_KEY) return;

    function getForm() {
        // OJS/OMP frontend registration form — try a few selectors
        return $('form.pkp_form[method="post"]').first()
            || $('form[action*="register"]').first();
    }

    function injectTokenInput($form, token) {
        var $existing = $form.find('input[name="' + TOKEN_NAME + '"]');
        if ($existing.length) {
            $existing.val(token);
        } else {
            $form.append(
                $('<input>').attr({ type: 'hidden', name: TOKEN_NAME }).val(token)
            );
        }
    }

    $(document).ready(function () {
        var $form = getForm();
        if (!$form || !$form.length) return;

        $form.on('submit.ojsprocaptcha', function (e) {
            var $self = $(this);

            // If grecaptcha is not loaded yet, submit normally (fail open)
            if (typeof grecaptcha === 'undefined' || typeof grecaptcha.execute !== 'function') {
                return; // let the form proceed
            }

            e.preventDefault();

            grecaptcha.ready(function () {
                grecaptcha.execute(SITE_KEY, { action: 'register' }).then(function (token) {
                    injectTokenInput($self, token);
                    // Detach our handler then use the native DOM submit to avoid loops
                    $self.off('submit.ojsprocaptcha');
                    $self[0].submit();
                }).catch(function () {
                    // On any reCAPTCHA error, proceed without blocking the user
                    $self.off('submit.ojsprocaptcha');
                    $self[0].submit();
                });
            });
        });
    });

}(jQuery));
