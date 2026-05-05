/* global jQuery */
(function ($) {
    'use strict';

    /* ---------------------------------------------------------------
       Helpers
       --------------------------------------------------------------- */

    function getCurrentPadding() {
        return parseInt($('#arm_ugen_padding').val(), 10) || 0;
    }

    function getCurrentLastNumber() {
        return parseInt($('#arm_ugen_last_number').val(), 10) || 0;
    }

    function formatNumber(number, padding) {
        var s = String(number);
        if (padding > 0) {
            while (s.length < padding) { s = '0' + s; }
        }
        return s;
    }

    /* ---------------------------------------------------------------
       Rebuild ALL preview cells (called whenever counter or padding changes)
       --------------------------------------------------------------- */

    function refreshAllPreviews() {
        var last    = getCurrentLastNumber();
        var padding = getCurrentPadding();
        /* next number = last allotted + 1 */
        var numStr  = formatNumber(last + 1, padding);

        /* Per-plan preview cells — show filled prefix or suggested prefix */
        $('.arm-ugen-prefix-input').each(function () {
            var $input    = $(this);
            var prefix    = $input.val().toUpperCase().replace(/[^A-Z0-9]/g, '');
            var suggested = ($input.data('suggested') || '').toUpperCase().replace(/[^A-Z0-9]/g, '');
            var display   = prefix || suggested;
            var planId    = $input.data('plan-id');
            var $cell     = $('#preview_' + planId + ' code');
            $cell.text(display ? (display + numStr) : '—');
        });

        /* Padding demo: use first filled prefix, then first suggested, skip if none */
        var demoPrefix = '';
        $('.arm-ugen-prefix-input').each(function () {
            var v = $(this).val().toUpperCase().replace(/[^A-Z0-9]/g, '');
            if (v) { demoPrefix = v; return false; }
        });
        if (!demoPrefix) {
            $('.arm-ugen-prefix-input').each(function () {
                var s = ($(this).data('suggested') || '').toUpperCase().replace(/[^A-Z0-9]/g, '');
                if (s) { demoPrefix = s; return false; }
            });
        }
        if (demoPrefix) {
            $('#arm_ugen_padding_demo').text(demoPrefix + numStr);
        }
    }

    /* ---------------------------------------------------------------
       Event bindings
       --------------------------------------------------------------- */

    /* Keep prefix input uppercase and trigger preview refresh */
    $(document).on('input', '.arm-ugen-prefix-input', function () {
        $(this).val($(this).val().toUpperCase().replace(/[^A-Z0-9]/g, ''));
        refreshAllPreviews();
    });

    /* Re-calculate previews when the counter changes */
    $('#arm_ugen_last_number').on('input', refreshAllPreviews);

    /* Re-calculate previews when padding changes */
    $('#arm_ugen_padding').on('input', refreshAllPreviews);

    /* Run once on load to sync the padding demo with saved values */
    $(document).ready(refreshAllPreviews);

}(jQuery));
