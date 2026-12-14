(function ($) {
    if (typeof loxiaWmCheckout === 'undefined') return;

    var timer = null;

    function getFieldValue(selectors) {
        for (var i = 0; i < selectors.length; i++) {
            var el = document.querySelector(selectors[i]);
            if (el && el.value) return el.value.trim();
        }
        return '';
    }

    function sendCapture() {
        var phone = getFieldValue(['#billing_phone', 'input[name="billing_phone"]', '#billing-phone', 'input[type="tel"]']);
        if (!phone || phone.replace(/\D/g, '').length < 7) return;

        var email = getFieldValue(['#billing_email', 'input[name="billing_email"]', '#email', 'input[type="email"]']);
        var first = getFieldValue(['#billing_first_name', 'input[name="billing_first_name"]', '#billing-first_name']);
        var last = getFieldValue(['#billing_last_name', 'input[name="billing_last_name"]', '#billing-last_name']);
        var name = (first + ' ' + last).trim();
        var optEl = document.querySelector('#loxia_wm_marketing_optin');
        var optin = optEl ? (optEl.checked ? 1 : 0) : 1;

        $.post(loxiaWmCheckout.ajaxUrl, {
            action: 'loxia_wm_capture_checkout',
            nonce: loxiaWmCheckout.nonce,
            phone: phone,
            email: email,
            name: name,
            optin: optin
        });
    }

    function scheduleCapture() {
        clearTimeout(timer);
        timer = setTimeout(sendCapture, 700);
    }

    $(document).on(
        'blur change',
        '#billing_phone, #billing_email, #billing_first_name, #billing_last_name, #loxia_wm_marketing_optin, input[name="billing_phone"], input[type="tel"], input[type="email"]',
        scheduleCapture
    );
})(jQuery);
