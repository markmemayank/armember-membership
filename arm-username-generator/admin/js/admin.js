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
        var numStr  = formatNumber(last + 1, padding);

        /* Per-plan preview cells */
        $('.arm-ugen-prefix-input').each(function () {
            var prefix = $(this).val().toUpperCase().replace(/[^A-Z0-9]/g, '');
            var planId = $(this).data('plan-id');
            var $cell  = $('#preview_' + planId + ' code');
            $cell.text(prefix ? (prefix + numStr) : '—');
        });

        /* Padding demo line */
        var demoPrefix = $('.arm-ugen-prefix-input').first().val().toUpperCase().replace(/[^A-Z0-9]/g, '') || 'LM';
        $('#arm_ugen_padding_demo').text(demoPrefix + numStr);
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
