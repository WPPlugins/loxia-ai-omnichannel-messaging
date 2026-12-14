(function () {
    'use strict';

    var STORAGE_KEY = 'loxia_wm_active_tab';
    var SETTINGS_TABS = { connection: true, wordpress: true, woocommerce: true };

    function setActiveTab(tabId, persist) {
        var tabs = document.querySelectorAll('[data-loxia-tab]');
        var panels = document.querySelectorAll('[data-loxia-panel]');
        if (!tabs.length || !panels.length) return;

        var matched = false;
        tabs.forEach(function (t) {
            if (t.getAttribute('data-loxia-tab') === tabId) matched = true;
        });
        if (!matched) {
            tabId = tabs[0].getAttribute('data-loxia-tab');
        }

        tabs.forEach(function (t) {
            var active = t.getAttribute('data-loxia-tab') === tabId;
            t.classList.toggle('is-active', active);
            t.setAttribute('aria-selected', active ? 'true' : 'false');
        });

        panels.forEach(function (p) {
            var active = p.getAttribute('data-loxia-panel') === tabId;
            p.classList.toggle('is-active', active);
        });

        var saveBar = document.querySelector('.loxia-wm-save-bar');
        if (saveBar) {
            saveBar.classList.toggle('is-hidden', !SETTINGS_TABS[tabId]);
        }

        if (persist) {
            try {
                window.localStorage.setItem(STORAGE_KEY, tabId);
            } catch (e) {}
        }
    }

    function closeAllSelects(exceptWrap) {
        document.querySelectorAll('.loxia-wm-select-wrap.is-open').forEach(function (wrap) {
            if (wrap !== exceptWrap) {
                wrap.classList.remove('is-open');
                var trigger = wrap.querySelector('.loxia-wm-select-trigger');
                if (trigger) trigger.setAttribute('aria-expanded', 'false');
            }
        });
    }

    function copyText(text, btn) {
        if (!text) return;
        if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(text);
        } else {
            var temp = document.createElement('textarea');
            temp.value = text;
            temp.setAttribute('readonly', '');
            temp.style.position = 'absolute';
            temp.style.left = '-9999px';
            document.body.appendChild(temp);
            temp.select();
            document.execCommand('copy');
            document.body.removeChild(temp);
        }
        var originalText = btn.textContent;
        btn.textContent = (typeof loxiaWmAdmin !== 'undefined' && loxiaWmAdmin.copied) ? loxiaWmAdmin.copied : 'Copied';
        setTimeout(function () {
            btn.textContent = originalText;
        }, 1400);
    }

    document.addEventListener('DOMContentLoaded', function () {
        var defaultTabEl = document.querySelector('[data-loxia-default-tab]');
        var initialTab = defaultTabEl ? defaultTabEl.getAttribute('data-loxia-default-tab') : 'overview';
        try {
            var saved = window.localStorage.getItem(STORAGE_KEY);
            if (saved) initialTab = saved;
        } catch (e) {}
        setActiveTab(initialTab, false);
    });

    document.addEventListener('click', function (e) {
        // Tab switch or jump link
        var tabBtn = e.target.closest('[data-loxia-tab]');
        if (tabBtn) {
            e.preventDefault();
            closeAllSelects(null);
            setActiveTab(tabBtn.getAttribute('data-loxia-tab'), true);
            return;
        }

        var jumpBtn = e.target.closest('[data-jump-tab]');
        if (jumpBtn) {
            e.preventDefault();
            closeAllSelects(null);
            setActiveTab(jumpBtn.getAttribute('data-jump-tab'), true);
            var tabsBar = document.querySelector('.loxia-wm-tabs');
            if (tabsBar) tabsBar.scrollIntoView({ behavior: 'smooth', block: 'start' });
            return;
        }

        // Custom select trigger
        var trigger = e.target.closest('.loxia-wm-select-trigger');
        if (trigger) {
            e.preventDefault();
            e.stopPropagation();
            var wrap = trigger.closest('.loxia-wm-select-wrap');
            var willOpen = !wrap.classList.contains('is-open');
            closeAllSelects(wrap);
            wrap.classList.toggle('is-open', willOpen);
            trigger.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
            return;
        }

        // Custom select option
        var opt = e.target.closest('.loxia-wm-select-opt');
        if (opt) {
            e.preventDefault();
            e.stopPropagation();
            var optWrap = opt.closest('.loxia-wm-select-wrap');
            var targetSelector = optWrap.getAttribute('data-target');
            var val = opt.getAttribute('data-value');
            var labelEl = opt.querySelector('.loxia-wm-select-opt-label');
            var labelText = labelEl ? labelEl.textContent : opt.textContent;

            if (targetSelector) {
                var hiddenInput = document.querySelector(targetSelector);
                if (hiddenInput) {
                    hiddenInput.value = val;
                    hiddenInput.dispatchEvent(new Event('change', { bubbles: true }));
                }
            }

            var valSpan = optWrap.querySelector('.loxia-wm-select-val');
            if (valSpan) valSpan.textContent = labelText;

            optWrap.querySelectorAll('.loxia-wm-select-opt').forEach(function (o) {
                o.classList.remove('is-selected');
                o.setAttribute('aria-selected', 'false');
            });
            opt.classList.add('is-selected');
            opt.setAttribute('aria-selected', 'true');
            closeAllSelects(null);
            return;
        }

        // Close open dropdowns on outside click
        if (!e.target.closest('.loxia-wm-select-wrap')) {
            closeAllSelects(null);
        }

        // Copy input or shortcode value
        var copyTargetBtn = e.target.closest('[data-copy-target]');
        if (copyTargetBtn) {
            var input = document.getElementById(copyTargetBtn.getAttribute('data-copy-target'));
            if (input) {
                copyText(input.value, copyTargetBtn);
            }
            return;
        }

        var copyValBtn = e.target.closest('[data-copy-value]');
        if (copyValBtn) {
            copyText(copyValBtn.getAttribute('data-copy-value'), copyValBtn);
        }
    });

    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') {
            closeAllSelects(null);
        }
    });
})();
