=== Loxia AI – Omnichannel Messaging, SMS & Cart Recovery for WordPress & WooCommerce ===
Contributors: loxiaai
Tags: whatsapp, woocommerce, abandoned cart, sms, lead capture
Requires at least: 6.2
Tested up to: 7.2
Requires PHP: 7.4
WC requires at least: 6.0
WC tested up to: 9.6
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

WhatsApp Cloud API messaging, AI lead forms, WooCommerce abandoned cart recovery & SMS alerts for WordPress.

== Description ==

Connect **any WordPress website** (service businesses, agencies, clinics, hospitality, real estate, blogs) or **WooCommerce store** to the official **Meta WhatsApp Cloud API (v22.0)** with **Loxia AI**.

Unlike basic "Click to Chat" icon plugins, this plugin powers both standalone **WordPress WhatsApp lead generation & AI chat** AND optional **WooCommerce revenue recovery**.

### For All WordPress Websites (No WooCommerce Required)

* **Floating WhatsApp Marketing Launcher**: Add a floating button that dynamically pre-fills page/post context (`{post_title}`, `{page_url}`, `{site_name}`).
* **WhatsApp Lead Capture Shortcode (`[loxia_whatsapp_lead_form]`)**: Embed an opt-in WhatsApp lead form in any WordPress page, landing page, or contact section. Leads are stored locally in wp-admin and can automatically receive an instant WhatsApp Cloud API / SMS welcome message.
* **Inline CTA Shortcode (`[loxia_whatsapp_button]`)**: Place contextual WhatsApp CTA buttons anywhere inside posts or pages.
* **24/7 Meta Cloud API AI Agent & Whisper Voice Transcription**: When visitors message your WhatsApp Business number, your Loxia AI agent answers in 13+ languages from your knowledge base, transcribes incoming customer voice notes via OpenAI Whisper, books calendar appointments, and triggers outbound AI calls.

### Additional Power Features When WooCommerce Is Active (Optional)

* **Automated Abandoned Cart Recovery**: Captures checkout phone numbers (with an explicit GDPR opt-in checkbox), saves carts locally, and dispatches scheduled reminders via WhatsApp Cloud API with SMS fallback.
* **1-Click Cart Restore + Auto Coupon**: Every recovery link (`?loxia_recover=...`) rebuilds the shopper's cart, applies an optional WooCommerce coupon code, and redirects straight to checkout.
* **WooCommerce Order Status Notifications**: Notify shoppers automatically on WhatsApp & SMS for `Processing`, `Completed / Shipped`, `On-Hold`, and `Cancelled` orders (full HPOS compatibility).

### 🚀 Why Choose Loxia AI?

1. **Recover Lost Revenue Automatically**: Turn abandoned WooCommerce checkouts and inbound website visitors into recovered orders with 1-click cart restore links and WhatsApp/SMS follow-ups.
2. **Official Meta Cloud API Reliability**: Zero phone pairing, zero QR codes, and zero third-party bridge disconnections — plus 1,000 free monthly service messages per phone number included by Meta.
3. **All-in-One Omnichannel Continuity**: Combine automated WhatsApp AI replies, Whisper voice-note transcription, and SMS fallback across 13+ languages from one WordPress plugin.

== Installation ==

1. Upload the `loxia-ai-omnichannel-messaging` folder to `/wp-content/plugins/` or install via **Plugins > Add New > Upload Plugin**.
2. Activate the plugin in WordPress.
3. Go to **WhatsApp AI** in your WordPress admin sidebar.
4. Connect your **WhatsApp Business** number in 1 click inside your Loxia AI Dashboard (`Integrations > WhatsApp`), paste your Loxia API Key or Agent ID, enter your WhatsApp phone number (E.164), and click **Save Settings & Sync Loxia AI**.
5. Optional for regular WordPress pages: insert `[loxia_whatsapp_lead_form]` or `[loxia_whatsapp_button]` wherever you want to capture WhatsApp leads.

== Frequently Asked Questions ==

= Does this plugin work on a regular WordPress site without WooCommerce? =
Yes! You do not need WooCommerce installed. On any WordPress website you get the contextual floating WhatsApp launcher, `[loxia_whatsapp_button]`, the `[loxia_whatsapp_lead_form]` shortcode with instant Meta Cloud API welcome replies & lead tracking table, plus full 24/7 Loxia AI + Whisper voice-note automation on your connected WhatsApp number. WooCommerce Cart Recovery & Order Notifications activate automatically if WooCommerce is installed.

= How do Meta's 1,000 free monthly service messages and WhatsApp billing work? =
Meta's official WhatsApp Cloud API includes **1,000 free monthly service messages per phone number** (free-form replies within the 24-hour customer service window), with zero fixed monthly API fees from Meta to get started. Any official Meta fees (for Marketing/Utility templates or beyond 1,000 monthly service messages) are billed directly by Meta via the payment method in your Meta Business Manager, with zero markup from Loxia AI. On Loxia AI, only your plan credits are deducted for AI replies and automated server dispatches.

= Does it require scanning a QR code on a phone? =
No. Loxia AI connects via the official **Meta WhatsApp Cloud API (v22.0)** using Meta Embedded Signup so there are no fragile phone sessions or ban risks.

= Is it GDPR compliant for European websites and stores? =
Yes. Both `[loxia_whatsapp_lead_form]` and WooCommerce Checkout include explicit opt-in consent checkboxes before storing consent or sending WhatsApp/SMS messages.

= Is it compatible with WooCommerce HPOS (High-Performance Order Storage)? =
Yes, HPOS compatibility is explicitly declared and all order metadata uses standard `WC_Order` methods.

== External Services ==

This plugin connects to the **Loxia AI** platform (`https://loxiaai.com`) to connect with official Meta WhatsApp Cloud API and Twilio SMS delivery:

1. **Site Connection & Capability Sync** (`https://loxiaai.com/api/wordpress/whatsapp-marketing/connect`): When saving plugin settings in wp-admin, your WordPress site URL, API key / Agent ID, store secret key, WhatsApp phone number, and channel preference are transmitted to verify your account and sync channel status.
2. **WordPress Lead Welcome, Cart Recovery & Order Notification Dispatch** (`https://loxiaai.com/api/wordpress/whatsapp-marketing/dispatch`): When a visitor submits `[loxia_whatsapp_lead_form]`, when WP-Cron sends an abandoned cart reminder, or when a WooCommerce order status changes (if enabled), customer name/phone, context summary, and your configured message are transmitted over HTTPS to deliver the WhatsApp Cloud API or SMS notification.
3. **Frontend Chat Button (`https://wa.me/...`)**: When visitors click the floating WhatsApp launcher or `[loxia_whatsapp_button]`, they are redirected to official WhatsApp (`wa.me`) with your configured phone number and pre-filled message.

* Terms of Service: https://loxiaai.com/en/terms
* Privacy Policy: https://loxiaai.com/en/privacy

== Changelog ==

= 1.0.0 =
* Release Date: December 10, 2026
* Initial release: Standalone WordPress WhatsApp Marketing ([loxia_whatsapp_lead_form], [loxia_whatsapp_button], floating contextual launcher, automated Meta Cloud API welcome replies) plus full WooCommerce Abandoned Cart Recovery (1-click restore + coupon auto-apply) and WhatsApp/SMS Order Notifications.
