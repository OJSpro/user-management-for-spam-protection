{**
 * plugins/generic/userManagementOjspro/templates/settingsForm.tpl
 *
 * User Management by OJSpro — plugin settings template.
 * Section 1: reCAPTCHA v3 configuration (saved via standard form POST).
 * Section 2: Spam user cleanup (AJAX preview + delete with confirmation).
 *}

<script>
$(function() {ldelim}
    // Attach the AjaxFormHandler to the captcha settings section
    $('#ojsproSettingsForm').pkpHandler('$.pkp.controllers.form.AjaxFormHandler');
{rdelim});
</script>

{* =========================================================
   Section 1 – reCAPTCHA v3 Settings
   ========================================================= *}
<form class="pkp_form" id="ojsproSettingsForm" method="post"
      action="{url router=\PKP\core\PKPApplication::ROUTE_COMPONENT op="manage" category="generic" plugin=$pluginName verb="settings" save=true}">
    {csrf}
    {include file="controllers/notification/inPlaceNotification.tpl" notificationId="ojsproSettingsFormNotification"}

    {fbvFormArea id="ojsproCaptchaSection"}
        <h3>{translate key="plugins.generic.userManagementOjspro.settings.captchaSection"}</h3>
        <p class="pkp_help">{translate key="plugins.generic.userManagementOjspro.settings.captchaSection.description"}</p>

        {fbvElement type="checkbox" id="captchaEnabled" name="captchaEnabled" checked=$captchaEnabled label="plugins.generic.userManagementOjspro.settings.captchaEnabled"}

        {fbvElement type="text" id="recaptchaSiteKey" name="recaptchaSiteKey" value=$recaptchaSiteKey label="plugins.generic.userManagementOjspro.settings.recaptchaSiteKey"}
        {fbvElement type="text" id="recaptchaSecretKey" name="recaptchaSecretKey" value=$recaptchaSecretKey label="plugins.generic.userManagementOjspro.settings.recaptchaSecretKey"}
        {fbvElement type="text" id="recaptchaScoreThreshold" name="recaptchaScoreThreshold" value=$recaptchaScoreThreshold label="plugins.generic.userManagementOjspro.settings.recaptchaScoreThreshold"}
        <p class="pkp_help">{translate key="plugins.generic.userManagementOjspro.settings.recaptchaScoreThreshold.description"}</p>
    {/fbvFormArea}

    {fbvFormButtons}
</form>

{* =========================================================
   Section 2 – Spam User Cleanup
   ========================================================= *}
<hr style="margin: 2em 0;" />

<div id="ojsproSpamSection">
    <h3>{translate key="plugins.generic.userManagementOjspro.settings.spamSection"}</h3>
    <p class="pkp_help">{translate key="plugins.generic.userManagementOjspro.settings.spamSection.description"}</p>

    {* Hidden CSRF token for the AJAX cleanup calls *}
    <input type="hidden" id="ojsproCsrfToken" value="{$csrfToken|escape}" />

    <table class="pkp_table" style="width:100%; border-collapse: collapse; margin-bottom: 1em;">
        <tr>
            <td style="padding: 0.4em 0.8em; width: 50%; vertical-align: top;">
                <label for="ojsproRegisteredAfter">
                    {translate key="plugins.generic.userManagementOjspro.settings.registeredAfter"}
                </label><br/>
                <input type="date" id="ojsproRegisteredAfter" name="registeredAfter"
                       style="width:100%; padding:4px; box-sizing:border-box;" />
            </td>
            <td style="padding: 0.4em 0.8em; width: 50%; vertical-align: top;">
                <label for="ojsproRegisteredBefore">
                    {translate key="plugins.generic.userManagementOjspro.settings.registeredBefore"}
                </label><br/>
                <input type="date" id="ojsproRegisteredBefore" name="registeredBefore"
                       style="width:100%; padding:4px; box-sizing:border-box;" />
            </td>
        </tr>
        <tr>
            <td style="padding: 0.4em 0.8em;" colspan="2">
                <label>
                    <input type="checkbox" id="ojsproOnlyDisabled" value="1" />
                    {translate key="plugins.generic.userManagementOjspro.settings.onlyDisabled"}
                </label>
            </td>
        </tr>
        <tr>
            <td style="padding: 0.4em 0.8em;" colspan="2">
                <label>
                    <input type="checkbox" id="ojsproMissingGivenName" value="1" />
                    {translate key="plugins.generic.userManagementOjspro.settings.missingGivenName"}
                </label>
            </td>
        </tr>
        <tr>
            <td style="padding: 0.4em 0.8em;" colspan="2">
                <label>
                    <input type="checkbox" id="ojsproMissingFamilyName" value="1" />
                    {translate key="plugins.generic.userManagementOjspro.settings.missingFamilyName"}
                </label>
            </td>
        </tr>
        <tr>
            <td style="padding: 0.4em 0.8em;" colspan="2">
                <label>
                    <input type="checkbox" id="ojsproMissingBothNames" value="1" />
                    {translate key="plugins.generic.userManagementOjspro.settings.missingBothNames"}
                </label>
            </td>
        </tr>
    </table>

    <div id="ojsproSpamStatus" style="margin: 0.8em 0; min-height: 1.5em; font-weight: bold; color: #333;"></div>

    <button id="ojsproPreviewBtn" class="pkp_button" type="button">
        {translate key="plugins.generic.userManagementOjspro.settings.previewBtn"}
    </button>
    &nbsp;
    <button id="ojsproDeleteBtn" class="pkp_button pkp_button_offset" type="button"
            style="background:#c0392b; color:#fff; border-color:#c0392b;" disabled>
        {translate key="plugins.generic.userManagementOjspro.settings.deleteBtn"}
    </button>
</div>

<script>
(function ($) {ldelim}
    'use strict';

    var previewUrl = {url|json_encode router=\PKP\core\PKPApplication::ROUTE_COMPONENT op="manage" category="generic" plugin=$pluginName verb="previewSpam" escape=false};
    var deleteUrl  = {url|json_encode router=\PKP\core\PKPApplication::ROUTE_COMPONENT op="manage" category="generic" plugin=$pluginName verb="deleteSpam" escape=false};
    var i18n       = {$ojsproI18n|@json_encode};

    var $status    = $('#ojsproSpamStatus');
    var $deleteBtn = $('#ojsproDeleteBtn');
    var lastCount  = 0;

    function getFilters() {ldelim}
        return {ldelim}
            csrfToken:          $('#ojsproCsrfToken').val(),
            registeredAfter:    $('#ojsproRegisteredAfter').val(),
            registeredBefore:   $('#ojsproRegisteredBefore').val(),
            onlyDisabled:       $('#ojsproOnlyDisabled').is(':checked')       ? 1 : 0,
            missingGivenName:   $('#ojsproMissingGivenName').is(':checked')   ? 1 : 0,
            missingFamilyName:  $('#ojsproMissingFamilyName').is(':checked')  ? 1 : 0,
            missingBothNames:   $('#ojsproMissingBothNames').is(':checked')   ? 1 : 0
        {rdelim};
    {rdelim}

    function hasFilter(f) {ldelim}
        return f.registeredAfter || f.registeredBefore || f.onlyDisabled
            || f.missingGivenName || f.missingFamilyName || f.missingBothNames;
    {rdelim}

    $('#ojsproPreviewBtn').on('click', function () {ldelim}
        var filters = getFilters();
        if (!hasFilter(filters)) {ldelim}
            $status.css('color', '#c0392b').text(i18n.noFilters);
            $deleteBtn.prop('disabled', true);
            return;
        {rdelim}

        $status.css('color', '#333').text(i18n.processing);
        $deleteBtn.prop('disabled', true);

        $.ajax({ldelim}
            url:  previewUrl,
            type: 'POST',
            data: filters,
            success: function (data) {ldelim}
                if (data && data.status) {ldelim}
                    lastCount = parseInt(data.content.count, 10) || 0;
                    if (lastCount === 0) {ldelim}
                        $status.css('color', '#27ae60').text(i18n.noMatch);
                    {rdelim} else {ldelim}
                        $status.css('color', '#e67e22').text(i18n.previewResult.replace('%s', lastCount));
                        $deleteBtn.prop('disabled', false);
                    {rdelim}
                {rdelim} else {ldelim}
                    $status.css('color', '#c0392b').text(data && data.content ? data.content : 'Error');
                {rdelim}
            {rdelim},
            error: function () {ldelim}
                $status.css('color', '#c0392b').text('Request failed. Please try again.');
            {rdelim}
        {rdelim});
    {rdelim});

    $('#ojsproDeleteBtn').on('click', function () {ldelim}
        var confirmMsg = i18n.deleteConfirm.replace('%s', lastCount);
        if (!confirm(confirmMsg)) return;

        $status.css('color', '#333').text(i18n.processing);
        $deleteBtn.prop('disabled', true);

        var filters = getFilters();

        $.ajax({ldelim}
            url:  deleteUrl,
            type: 'POST',
            data: filters,
            success: function (data) {ldelim}
                if (data && data.status) {ldelim}
                    $status.css('color', '#27ae60').text(i18n.deleteResult.replace('%s', data.content.deleted));
                    lastCount = 0;
                {rdelim} else {ldelim}
                    $status.css('color', '#c0392b').text(data && data.content ? data.content : 'Error');
                    $deleteBtn.prop('disabled', false);
                {rdelim}
            {rdelim},
            error: function () {ldelim}
                $status.css('color', '#c0392b').text('Request failed. Please try again.');
                $deleteBtn.prop('disabled', false);
            {rdelim}
        {rdelim});
    {rdelim});

{rdelim}(jQuery));
</script>
