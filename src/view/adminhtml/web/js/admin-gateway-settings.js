require([
    'jquery',
    'uiRegistry',
    'Magento_Ui/js/modal/alert',
    'mage/translate',
    'mage/validation',
    'domReady!',
], function ($, registry, uiAlert) {
    'use strict';

    const $testButton = $('#payment_forumpay_api_test');
    const baseUrl = $testButton.attr('data-test-credentials-url');
    if (!baseUrl) {
        return;
    }

    const SECRET_MASK = '******';
    const INVALID_URL_ERROR_CODE = 4022;

    const $apiEnvField = $('[id^=payment][id$=_forumpay_payment_environment]');
    const $apiUrlOverrideField = $('[id^=payment][id$=_forumpay_payment_environment_override]');
    const $apiUserField = $('[id^=payment][id$=_forumpay_merchant_api_user]');
    const $apiSecretField = $('[id^=payment][id$=_forumpay_merchant_api_secret]');

    function normalizeUrl(url) {
        url = (url || '').trim();
        if (!url) {
            return '';
        }
        return url.replace(/\/+$/, '').toLowerCase();
    }

    function isSecretMask(value) {
        value = (value || '').trim();
        return value === SECRET_MASK || /^\*+$/.test(value);
    }

    function secretMissing() {
        const value = ($apiSecretField.val() || '').trim();
        return value === '' || isSecretMask(value);
    }

    const savedOverrideUrl = normalizeUrl(
        $testButton.attr('data-saved-override') || $apiUrlOverrideField.val()
    );
    const savedApiEnv = ($apiEnvField.val() || '').trim();

    const $credentialNotice = $(
        '<p id="forumpay-api-url-change-notice" class="note" style="display:none; color:#e22626;"></p>'
    );
    $apiSecretField.closest('td').append($credentialNotice);

    function overrideChanged() {
        return normalizeUrl($apiUrlOverrideField.val()) !== savedOverrideUrl;
    }

    function apiEnvChanged() {
        return ($apiEnvField.val() || '').trim() !== savedApiEnv;
    }

    function shouldBlockCredentialSave() {
        return (overrideChanged() || apiEnvChanged()) && secretMissing();
    }

    function updateCredentialNotice() {
        if (shouldBlockCredentialSave()) {
            $credentialNotice.text(
                'Enter your API Secret to change the API environment.'
            ).show();
            return;
        }
        $credentialNotice.hide();
    }

    function updateTestButtonState() {
        $testButton.prop('disabled', shouldBlockCredentialSave());
        updateCredentialNotice();
    }

    function blockSettingsSaveIfCredentialsMissing(e) {
        if (!shouldBlockCredentialSave()) {
            return;
        }
        e.preventDefault();
        e.stopImmediatePropagation();
        updateCredentialNotice();
        $apiSecretField.focus();
        $('html, body').animate({ scrollTop: $apiSecretField.offset().top - 100 }, 200);
        return false;
    }

    $apiEnvField.on('change', updateTestButtonState);
    $apiUrlOverrideField.on('input change', updateTestButtonState);
    $apiSecretField.on('input change', updateTestButtonState);
    $('#config-edit-form').on('submit', blockSettingsSaveIfCredentialsMissing);
    updateTestButtonState();

    const fieldsLabel = [
        $('[id^=row_payment][id$=_forumpay_accept_underpayment_threshold]').find('td.label').find('span'),
        $('[id^=row_payment][id$=_forumpay_accept_underpayment_modify_order_total]').find('td.label').find('span'),
        $('[id^=row_payment][id$=_forumpay_accept_underpayment_modify_order_total_description]').find('td.label').find('span'),
        $('[id^=row_payment][id$=_forumpay_accept_overpayment_threshold]').find('td.label').find('span'),
        $('[id^=row_payment][id$=_forumpay_accept_overpayment_modify_order_total]').find('td.label').find('span'),
        $('[id^=row_payment][id$=_forumpay_accept_overpayment_modify_order_total_description]').find('td.label').find('span'),
        $('[id^=row_payment][id$=_forumpay_ping_button]').find('td.label').find('span'),
    ];

    const descriptionFields = [
        {
            title: 'validate-underpay-description',
            triggerFieldId: $('[id^=payment][id$=_forumpay_accept_underpayment_modify_order_total]'),
            targetFieldId: $('[id^=payment][id$=_forumpay_accept_underpayment_modify_order_total_description]'),
            errorMessage: 'This field is required when "Enable to modify the order total to reflect underpayment" is set to "Yes".',
        },
        {
            title: 'validate-overpay-description',
            triggerFieldId: $('[id^=payment][id$=_forumpay_accept_overpayment_modify_order_total]'),
            targetFieldId: $('[id^=payment][id$=_forumpay_accept_overpayment_modify_order_total_description]'),
            errorMessage: 'This field is required when "Enable to modify the order total to reflect overpayment" is set to "Yes".',
        },
    ];

    const thresholdFields = [
        {
            title: 'validate-underpay-threshold',
            triggerFieldId: $('[id^=payment][id$=_forumpay_accept_underpayment]'),
            targetFieldId: $('[id^=payment][id$=_forumpay_accept_underpayment_threshold]'),
            pattern: '^(?!0+(\\.0{1,2})?$)(\\d{1,2})(\\.\\d{1,2})?$',
            errorMessage: 'Please enter a valid percentage between 0 and 100 or leave blank to accept any underpayment amount.',
        },
        {
            title: 'validate-overpay-threshold',
            triggerFieldId: $('[id^=payment][id$=_forumpay_accept_overpayment]'),
            targetFieldId: $('[id^=payment][id$=_forumpay_accept_overpayment_threshold]'),
            pattern: '^(?!0+(\\.0{1,2})?$)(\\d{1,2})(\\.\\d{1,2})?$',
            errorMessage: 'Please enter a valid percentage between 0 and 100 or leave blank to accept any overpayment amount.',
        },
    ];

    const fieldsToValidate = [...descriptionFields, ...thresholdFields];

    function toggleFieldsVisibility(show, fieldsToToggle) {
        fieldsToToggle.forEach(function (field) {
            if (show) {
                field.show();
            } else {
                field.hide();
            }
        });
    }

    toggleFieldsVisibility(false, fieldsLabel);

    const form = $('#config-edit-form');

    fieldsToValidate.forEach(function (field) {
        $.validator.addMethod(
            field.title,
            function (value) {
                const selected = field.triggerFieldId.val();
                const fieldValue = value.trim();

                if (selected !== '1') {
                    return true;
                }

                if (thresholdFields.includes(field)) {
                    if (fieldValue === '') {
                        return true;
                    }
                    return new RegExp(field.pattern).test(value);
                }

                return fieldValue !== '';
            },
            $.mage.__(field.errorMessage)
        );
    });

    // Magento owns this form's validator (system/config/edit.phtml); only add rules to it
    // so its submit handler stays intact.
    function addValidationRules() {
        if (!form.data('validator')) {
            return;
        }

        fieldsToValidate.forEach(function (field) {
            if (field.targetFieldId.length) {
                field.targetFieldId.rules('add', {
                    [field.title]: true
                });
            }
        });
    }

    if (form.data('validator')) {
        addValidationRules();
    } else {
        registry.get('adminSystemConfig', addValidationRules);
    }

    thresholdFields.forEach(function (field) {
        field.targetFieldId.on('blur', function () {
            this.value = this.value.trim();
            const value = this.value;

            if (!isNaN(value) && value !== '') {
                const floatValue = Number(value);
                const decimals = (value.split('.')[1] || '').length;

                if (decimals > 2) {
                    this.value = floatValue.toFixed(2);
                }
            }

            if (/^0\d+/.test(value) || parseFloat(value) === 0) {
                this.value = 0;
            }

            $(this).valid();
        });
    });

    const $feePaidBySelect = $('[id^=payment][id$=_forumpay_network_processing_fee_paid_by]');

    function toggleMerchantNotice() {
        const noticeId = $feePaidBySelect.attr('id') + '_merchant_notice';
        $('#' + noticeId).toggle($feePaidBySelect.val() === 'merchant');
    }

    $feePaidBySelect.on('change', toggleMerchantNotice);
    toggleMerchantNotice();

    function escapeHtml(text) {
        return $('<div>').text(text == null ? '' : String(text)).html();
    }

    function emphasizeSellPermission(text) {
        const phrase = $.mage.__('Can perform Payments (can_sell)');
        const escapedPhrase = escapeHtml(phrase);
        const replacement = '<strong>' + escapeHtml($.mage.__('Can perform Payments')) +
            '</strong> (<code>can_sell</code>)';

        return escapeHtml(text).split(escapedPhrase).join(replacement);
    }

    function headingHtml(text) {
        return '<div><strong>' + escapeHtml(text) + '</strong></div>';
    }

    function labeledRow(label, valueHtml) {
        return '<div><strong>' + escapeHtml(label) + '</strong> ' + valueHtml + '</div>';
    }

    function detailRow(label, value) {
        if (value === undefined || value === null || value === '') {
            return '';
        }

        return labeledRow(label, escapeHtml(value));
    }

    const permissionNotices = {
        MISSING_PERMISSIONS: {
            messageClass: 'message-error',
            text: $.mage.__(
                'This API key cannot sell. Create an API key with Can perform Payments (can_sell) enabled, then use that key here. Checkout will not work until then.'
            ),
        },
        EXCESS_PERMISSIONS: {
            messageClass: 'message-warning',
            text: $.mage.__(
                'This API key has more permissions than Magento needs. Create a new API key with only Can perform Payments (can_sell), then use that key here.'
            ),
        },
        UNKNOWN: {
            messageClass: 'message-notice',
            text: $.mage.__('API key permissions could not be verified.'),
        },
    };

    function buildPermissionsNoticeHtml(permissionsStatus, permissions) {
        const notice = permissionNotices[permissionsStatus];
        if (!notice) {
            return '';
        }

        let html = '<div class="message ' + notice.messageClass + '">' +
            headingHtml($.mage.__('API Key Permissions')) +
            '<div>' + emphasizeSellPermission(notice.text) + '</div>';

        if (Array.isArray(permissions)) {
            const list = permissions.length > 0
                ? permissions.map(function (permission) {
                    return '<code>' + escapeHtml(permission) + '</code>';
                }).join(', ')
                : '<em>' + escapeHtml($.mage.__('none')) + '</em>';
            html += labeledRow($.mage.__('Enabled permissions:'), list);
        }

        return html + '</div>';
    }

    function buildConnectionHtml(response) {
        const message = response && response.message;
        const permissionsStatus = response && response.permissions_status;
        const credentialsOk = message === 'OK';
        const missingPermissions = permissionsStatus === 'MISSING_PERMISSIONS';
        const isSuccess = credentialsOk && !missingPermissions;
        const messageClass = missingPermissions
            ? 'message-error'
            : (isSuccess ? 'message-success' : 'message-warning');
        const heading = missingPermissions
            ? $.mage.__('API Test Failed')
            : (isSuccess ? $.mage.__('API Test Successful') : $.mage.__('API Test Results'));
        const status = missingPermissions
            ? $.mage.__('This API key cannot sell')
            : (isSuccess
                ? $.mage.__('Connected to ForumPay successfully')
                : $.mage.__('Connection issues detected'));

        return '<div class="message ' + messageClass + '">' +
            headingHtml(heading) +
            labeledRow($.mage.__('Server Response:'), escapeHtml(message)) +
            labeledRow($.mage.__('API Status:'), escapeHtml(status)) +
            '</div>';
    }

    // Delivery status values come from the ForumPay webhook notification (last_status).
    function webhookFailureReason(status, responseCode) {
        switch (status) {
            case 'ok':
                // Delivered with a 2xx response, but the body was not this shop's webhook reply
                return $.mage.__('Wrong response body');
            case 'wrong_response_code':
                return responseCode ? $.mage.__('Wrong response code') + ' (HTTP ' + responseCode + ')' : $.mage.__('Wrong response code');
            case 'timeout':
                return $.mage.__('Timeout');
            case 'connection_error':
                return $.mage.__('Connection error');
            case 'system_error':
                return $.mage.__('System error');
            default:
                return $.mage.__('Unknown error');
        }
    }

    function buildWebhookHtml(response) {
        const webhookSuccess = response && response.webhook_success;
        const webhook = response && response.webhook_ping_response;
        if (!webhookSuccess || !webhook) {
            return '';
        }

        const isSuccess = webhookSuccess === 'OK';
        let html = '<div class="message ' + (isSuccess ? 'message-success' : 'message-error') + '">' +
            headingHtml(isSuccess ? $.mage.__('Webhook Test Successful') : $.mage.__('Webhook Test Failed')) +
            labeledRow($.mage.__('Webhook responded:'), escapeHtml(webhookSuccess));

        if (isSuccess) {
            return html + '</div>';
        }

        html += detailRow($.mage.__('Reason:'), webhookFailureReason(webhook.status, webhook.response_code));
        if (webhook.duration !== undefined && webhook.duration !== null) {
            html += detailRow($.mage.__('Duration:'), webhook.duration + ' ' + $.mage.__('seconds'));
        }
        html += detailRow($.mage.__('Webhook URL:'), webhook.webhook_url);

        if (webhook.response_code) {
            html += detailRow($.mage.__('Response Code:'), webhook.response_code);
        }

        if (webhook.response_body) {
            html += detailRow($.mage.__('Response Body:'), webhook.response_body);
        }

        return html + '</div>';
    }

    function showTestResult(title, contentHtml) {
        uiAlert({
            title: title,
            content: contentHtml,
            modalClass: 'forumpay-api-test-result',
        });
    }

    function formatErrorMessage(error) {
        if (error?.responseJSON?.code === INVALID_URL_ERROR_CODE) {
            return error.responseJSON.message;
        }

        const now = new Date();
        const year = now.getUTCFullYear();
        const month = String(now.getUTCMonth() + 1).padStart(2, '0');
        const day = String(now.getUTCDate()).padStart(2, '0');
        const hours = String(now.getUTCHours()).padStart(2, '0');
        const minutes = String(now.getUTCMinutes()).padStart(2, '0');
        const seconds = String(now.getUTCSeconds()).padStart(2, '0');
        const currentDateTimeUTC = year + '-' + month + '-' + day + ' ' +
            hours + ':' + minutes + ':' + seconds + ' UTC';

        let message = '';

        if (error?.responseJSON?.code > 0) {
            message += error.responseJSON.code + ' - ';
        }

        message += error?.responseJSON?.message ??
            $.mage.__('Unknown error occurred. Please contact support.');
        message += '\n\n' + $.mage.__('Date:') + ' ' + currentDateTimeUTC;

        if (error?.responseJSON?.cfray_id) {
            message += '\n' + $.mage.__('Ray Id:') + ' ' + error.responseJSON.cfray_id;
        }

        return message;
    }

    $('#payment_forumpay_api_test').on('click', function (e) {
        e.preventDefault();

        if (shouldBlockCredentialSave()) {
            return;
        }

        var $button = $(this);
        var originalText = $button.text();
        $button.prop('disabled', true);
        $button.text($.mage.__('Testing ...'));

        $.ajax({
            url: baseUrl,
            type: 'POST',
            dataType: 'json',
            data: {
                form_key: window.FORM_KEY,
                apiEnv: $('[id^=payment][id$=_forumpay_payment_environment]').val(),
                apiKey: $apiUserField.val(),
                apiSecret: $apiSecretField.val(),
                apiUrlOverride: $apiUrlOverrideField.val(),
                webhookUrl: $('[id^=payment][id$=_forumpay_webhook_url]').val(),
            },
            showLoader: true,
            success: function (response) {
                updateTestButtonState();
                $button.text(originalText);

                showTestResult(
                    $.mage.__('API Test Results'),
                    buildConnectionHtml(response) +
                    buildPermissionsNoticeHtml(
                        response && response.permissions_status,
                        response && response.permissions
                    ) +
                    buildWebhookHtml(response)
                );
            },
            error: function (error) {
                updateTestButtonState();
                $button.text(originalText);
                showTestResult(
                    $.mage.__('API Test Error'),
                    '<div class="message message-error">' +
                    headingHtml($.mage.__('API Test Failed')) +
                    '<div>' + escapeHtml(formatErrorMessage(error)).replace(/\n/g, '<br>') +
                    '</div></div>'
                );
            }
        });
    });
});
