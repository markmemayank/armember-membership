/* global armUgen, jQuery */
/**
 * ARM Username Generator – Frontend Script
 *
 * Locks the username field on ARMember registration forms and pre-fills it
 * with the next auto-generated username so users know what they'll get.
 *
 * The real sequential username is always assigned server-side (insert_user_data
 * filter), so this script is display-only. Even if two users see the same
 * preview, the server guarantees uniqueness.
 *
 * Uses MutationObserver so forms rendered dynamically via AJAX (e.g. the
 * "Configure Plan + Signup Page") are caught immediately as they appear.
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
       Lock a field with a placeholder when plan is unknown.
       The server will always assign the correct username regardless.
       --------------------------------------------------------------- */
    function lockFieldPlaceholder($field) {
        lockField($field, '—');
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

        $form.data('arm-ugen-done', true);

        /* If no plan or plan has no prefix → lock with placeholder.
           The server still assigns the correct username on submit. */
        if (!planId || !armUgen.planPrefixes[planId]) {
            lockFieldPlaceholder($field);
            return;
        }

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
       Lock any free-standing username field that appears outside a
       recognised ARM form (defensive catch-all).
       --------------------------------------------------------------- */
    function lockStandaloneField(el) {
        var $field = $(el);
        var $form  = $field.closest('form');
        if ($form.length) {
            processForm($form);
        } else {
            /* No parent form context — lock with placeholder */
            if (!$field.data('arm-ugen-locked')) {
                $field.data('arm-ugen-locked', true);
                lockFieldPlaceholder($field);
            }
        }
    }

    /* ---------------------------------------------------------------
       Scan the page for ARM registration forms
       --------------------------------------------------------------- */
    function scanForms() {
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

        /* Also check for any username fields that might already be in the DOM
           but not inside a recognised form structure */
        $('#arm_username, input[name="user_login"]').each(function () {
            lockStandaloneField(this);
        });
    }

    /* ---------------------------------------------------------------
       MutationObserver – catches forms injected via AJAX after page load
       (e.g. the "Configure Plan + Signup Page" which renders the
       registration form dynamically after the user clicks a plan)
       --------------------------------------------------------------- */
    function observeDOM() {
        if (typeof MutationObserver === 'undefined') { return; }

        var observer = new MutationObserver(function (mutations) {
            var needsScan = false;

            for (var i = 0; i < mutations.length; i++) {
                var added = mutations[i].addedNodes;
                for (var j = 0; j < added.length; j++) {
                    var node = added[j];
                    if (node.nodeType !== 1) { continue; } /* Element nodes only */

                    /* Check if the added node is or contains a username field */
                    var isField = (node.id === 'arm_username' || node.name === 'user_login');
                    var hasField = node.querySelector
                        ? node.querySelector('#arm_username, input[name="user_login"]') !== null
                        : false;

                    if (isField || hasField) {
                        needsScan = true;
                        break;
                    }
                }
                if (needsScan) { break; }
            }

            if (needsScan) {
                /* Small delay lets ARM finish rendering the full form */
                setTimeout(scanForms, 50);
            }
        });

        observer.observe(document.body, { childList: true, subtree: true });
    }

    /* ---------------------------------------------------------------
       Init on DOM ready + re-run after dynamic ARM form renders
       --------------------------------------------------------------- */
    $(document).ready(function () {
        scanForms();
        observeDOM();
    });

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
