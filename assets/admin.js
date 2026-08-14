/**
 * DSPay for WooCommerce - admin settings scripts.
 */
(function ($) {
    'use strict';

    $(function () {
        $(document).on('click', '.dspay-copy-callback', function (e) {
            e.preventDefault();

            var $button = $(this);
            var targetId = $button.data('target');
            var $input = $('#' + targetId);

            if (!$input.length) {
                return;
            }

            var input = $input[0];
            input.focus();
            input.select();
            input.setSelectionRange(0, input.value.length);

            var originalText = $button.text();

            function showResult(copied) {
                $button.text(copied ? dspayAdmin.i18n.copied : dspayAdmin.i18n.copyFailed);
                setTimeout(function () {
                    $button.text(originalText);
                }, 2000);
            }

            if (window.navigator && window.navigator.clipboard) {
                window.navigator.clipboard.writeText(input.value).then(
                    function () {
                        showResult(true);
                    },
                    function () {
                        showResult(fallbackCopy(input));
                    }
                );
            } else {
                showResult(fallbackCopy(input));
            }
        });

        function fallbackCopy(input) {
            if (document.queryCommandSupported && document.queryCommandSupported('copy')) {
                try {
                    return document.execCommand('copy');
                } catch (err) {
                    return false;
                }
            }
            return false;
        }
    });
})(jQuery);
