(function () {
    // 1. Lead capture AJAX form handler
    if (typeof loxiaWmFrontend !== 'undefined') {
        document.addEventListener('submit', function (e) {
            var form = e.target.closest('[data-loxia-lead-form="1"]');
            if (!form) return;
            e.preventDefault();

            var btn = form.querySelector('.loxia-wm-lead-submit');
            var feedback = form.querySelector('.loxia-wm-lead-feedback');
            var formData = new FormData(form);
            formData.append('action', 'loxia_wm_submit_lead');
            formData.append('nonce', loxiaWmFrontend.nonce);

            if (btn) btn.disabled = true;
            if (feedback) {
                feedback.textContent = loxiaWmFrontend.sending;
                feedback.className = 'loxia-wm-lead-feedback';
            }

            fetch(loxiaWmFrontend.ajaxUrl, {
                method: 'POST',
                credentials: 'same-origin',
                body: formData
            })
                .then(function (r) { return r.json(); })
                .then(function (res) {
                    if (btn) btn.disabled = false;
                    if (res && res.success) {
                        form.reset();
                        if (feedback) {
                            feedback.textContent = (res.data && res.data.message) ? res.data.message : 'OK';
                            feedback.className = 'loxia-wm-lead-feedback is-ok';
                        }
                        if (res.data && res.data.waUrl) {
                            window.open(res.data.waUrl, '_blank', 'noopener');
                        }
                    } else {
                        if (feedback) {
                            feedback.textContent = (res && res.data && res.data.message) ? res.data.message : loxiaWmFrontend.errorMsg;
                            feedback.className = 'loxia-wm-lead-feedback is-err';
                        }
                    }
                })
                .catch(function () {
                    if (btn) btn.disabled = false;
                    if (feedback) {
                        feedback.textContent = loxiaWmFrontend.errorMsg;
                        feedback.className = 'loxia-wm-lead-feedback is-err';
                    }
                });
        });
    }

    // 2. Smart anti-overlap positioning when Loxia Chat / Voice widgets are also active
    function adjustFloatingButtonForWidgets() {
        var floatBtn = document.querySelector('.loxia-wm-float');
        if (!floatBtn) return;

        var vw = window.innerWidth || document.documentElement.clientWidth || 0;
        var vh = window.innerHeight || document.documentElement.clientHeight || 0;
        if (!vw || !vh) return;

        var floatOnLeft = floatBtn.classList.contains('loxia-wm-pos-left');
        var widgets = document.querySelectorAll('#loxia-chat-widget, #loxia-vw-wrap');
        var minTopOnSameSide = null;
        var chatOpenOnSameSide = false;

        widgets.forEach(function (el) {
            if (!el) return;
            var cs = window.getComputedStyle(el);
            if (!cs || cs.display === 'none' || cs.visibility === 'hidden' || parseFloat(cs.opacity) <= 0.05) {
                return;
            }
            var r = el.getBoundingClientRect();
            if (r.width < 12 || r.height < 12 || r.top >= vh || r.bottom <= 0) {
                return;
            }

            var widgetOnLeft = (r.left + (r.width / 2)) < (vw / 2);
            var isFullScreen = r.width >= vw * 0.85;

            if (el.classList.contains('loxia-open') || r.height > 200) {
                if (isFullScreen || widgetOnLeft === floatOnLeft) {
                    chatOpenOnSameSide = true;
                }
                return;
            }

            if (widgetOnLeft === floatOnLeft) {
                if (minTopOnSameSide === null || r.top < minTopOnSameSide) {
                    minTopOnSameSide = r.top;
                }
            }
        });

        floatBtn.classList.toggle('loxia-wm-hidden-under-chat', chatOpenOnSameSide);

        if (!chatOpenOnSameSide && minTopOnSameSide !== null) {
            var desiredBottom = Math.max(96, Math.ceil(vh - minTopOnSameSide + 12));
            floatBtn.style.bottom = desiredBottom + 'px';
        } else {
            floatBtn.style.bottom = '';
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', adjustFloatingButtonForWidgets);
    } else {
        adjustFloatingButtonForWidgets();
    }

    window.addEventListener('resize', adjustFloatingButtonForWidgets);
    window.addEventListener('message', function (e) {
        if (e && e.data && (e.data.type === 'LOXIA_WIDGET_READY' || e.data.type === 'LOXIA_WIDGET_TOGGLE' || e.data.type === 'LOXIA_START_VOICE_CALL' || e.data.type === 'LOXIA_VOICE_CALL_ENDED')) {
            setTimeout(adjustFloatingButtonForWidgets, 50);
        }
    });

    if (typeof MutationObserver !== 'undefined' && document.body) {
        var obs = new MutationObserver(function () {
            adjustFloatingButtonForWidgets();
        });
        obs.observe(document.body, { childList: true, subtree: true, attributes: true, attributeFilter: ['class', 'style'] });
    }
})();
