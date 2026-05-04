/* global armUgen, jQuery */
/**
 * ARM Username Generator – Frontend Script
 *
 * Finds every ARMember registration form on the page, reads the plan from
 * the hidden subscription_plan field, and pre-fills the username field with
 * the next auto-generated username — then locks the field so it cannot be
 * edited by the visitor.
 *
 * The real sequential username is always assigned server-side (insert_user_data
 * filter), so this script is display-only. Even if two users see the same
 * preview, the server guarantees uniqueness.
 */
(function ($) {
    'use strict';

    if (typeof armUgen === 'undefined') { return; }

    /* ---------------------------------------------------------------
       Format number with zero-padding (mirrors PHP str_pad)
       --------------------------------------------------------------- */
    function formatNumber(number, padding) {
        var s = String(number);
        if (padding > 0) {
            while (s.length < padding) { s = '0' + s; }
        }
        return s;
    }

    /* ---------------------------------------------------------------
       Apply readonly state to the username field
       --------------------------------------------------------------- */
    function lockField($field, username) {
        $field
            .val(username)
            .prop('readonly', true)
            .addClass('arm-ugen-username-readonly')
            .attr('title', armUgen.readonlyMsg)
            /* Remove HTML5 required — server side handles validation */
            .removeAttr('required');

        /* Insert badge once */
        if (!$field.siblings('.arm-ugen-badge').length) {
            $('<span class="arm-ugen-badge"></span>')
                .text(armUgen.readonlyMsg)
                .insertAfter($field);
        }
    }

    /* ---------------------------------------------------------------
       Process a single form
       --------------------------------------------------------------- */
    function processForm($form) {
        /* Skip forms already handled */
        if ($form.data('arm-ugen-done')) { return; }

        /* ---- Locate the username input ----------------------------- */
        var $field = $form.find('#arm_username, input[name="user_login"]').first();
        if (!$field.length) { return; }

        /* ---- Determine plan ID from the hidden field --------------- */
        var planId = 0;
        var $planField = $form.find('input[name="subscription_plan"], input[name="_subscription_plan"]').first();
        if ($planField.length) {
            planId = parseInt($planField.val(), 10) || 0;
        }
        /* Fallback: data attribute on the form itself */
        if (!planId && $form.data('arm-plan-id')) {
            planId = parseInt($form.data('arm-plan-id'), 10) || 0;
        }

        /* No plan, or plan not configured → leave the form untouched */
        if (!planId || !armUgen.planPrefixes[planId]) { return; }

        $form.data('arm-ugen-done', true);

        /* ---- Apply immediately with cached preview ----------------- */
        var cached = armUgen.planPreviews[planId];
        if (cached) {
            lockField($field, cached);
        } else {
            /* Show a placeholder while AJAX runs */
            var prefix  = armUgen.planPrefixes[planId] || '';
            var numStr  = formatNumber(armUgen.lastNumber + 1, armUgen.padding);
            lockField($field, prefix + numStr);
        }

        /* ---- Refresh via AJAX to get the live server-side value ---- */
        $.ajax({
            url    : armUgen.ajaxUrl,
            method : 'POST',
            data   : {
                action  : 'arm_ugen_preview',
                nonce   : armUgen.nonce,
                plan_id : planId,
            },
            success: function (response) {
                if (response.success && response.data.username) {
                    lockField($field, response.data.username);
                }
            },
        });
    }

    /* ---------------------------------------------------------------
       Scan the page for ARM registration forms
       --------------------------------------------------------------- */
    function scanForms() {
        /*
         * ARMember renders registration forms as <form> tags with either:
         *  - a class containing "arm_signup_form"
         *  - an id starting with "arm_signup_form"
         *  - a class containing "arm_form"
         * We also do a broader pass: any form that contains #arm_username.
         */
        var selectors = [
            'form[class*="arm_signup"]',
            'form[id*="arm_signup"]',
            'form[class*="arm_form"]',
            'form[id*="arm_form"]',
        ].join(', ');

        $(selectors).each(function () { processForm($(this)); });

        /* Broader fallback — any form that has the ARM username field */
        $('form').has('#arm_username, input[name="user_login"]').each(function () {
            processForm($(this));
        });
    }

    /* ---------------------------------------------------------------
       Init on DOM ready + re-run after dynamic ARM form renders
       --------------------------------------------------------------- */
    $(document).ready(scanForms);

    /* ARMember fires these after AJAX tab switches / form rebuilds */
    $(document).on('arm_form_loaded arm_after_form_render', scanForms);

    /*
     * When the user selects a different plan on a multi-plan page,
     * reset and re-process that form.
     */
    $(document).on('change', 'input[name="subscription_plan"], select[name="subscription_plan"]', function () {
        var $form = $(this).closest('form');
        if ($form.length) {
            $form.removeData('arm-ugen-done');
            processForm($form);
        }
    });

}(jQuery));
