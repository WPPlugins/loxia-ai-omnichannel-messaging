<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Loxia_WM_Admin {

	public function __construct() {
		add_action( 'admin_menu', array( $this, 'add_admin_menu' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );
		add_action( 'admin_init', array( $this, 'maybe_sync_on_save' ) );
	}

	public function add_admin_menu() {
		$icon_svg = 'data:image/svg+xml;base64,' . base64_encode(
			'<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="white" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M21 11.5a8.38 8.38 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.38 8.38 0 0 1 3.8-.9h.5a8.48 8.48 0 0 1 8 8v.5z"/></svg>'
		);

		add_menu_page(
			__( 'Loxia WhatsApp Marketing', 'loxia-ai-omnichannel-messaging' ),
			__( 'WhatsApp AI', 'loxia-ai-omnichannel-messaging' ),
			'manage_options',
			'loxia-whatsapp-marketing',
			array( $this, 'render_admin_page' ),
			$icon_svg,
			59
		);
	}

	public function register_settings() {
		$text_fields = array(
			'loxia_wm_api_key',
			'loxia_wm_whatsapp_number',
			'loxia_wm_channel_mode',
			'loxia_wm_float_enabled',
			'loxia_wm_float_label',
			'loxia_wm_float_position',
			'loxia_wm_float_theme',
			'loxia_wm_float_mobile',
			'loxia_wm_cart_recovery_enabled',
			'loxia_wm_optin_checkbox_enabled',
			'loxia_wm_optin_checkbox_label',
			'loxia_wm_cart_coupon_code',
			'loxia_wm_notify_processing',
			'loxia_wm_notify_completed',
			'loxia_wm_notify_on_hold',
			'loxia_wm_notify_cancelled',
		);

		foreach ( $text_fields as $field ) {
			register_setting( 'loxia_wm_settings_group', $field, array(
				'type'              => 'string',
				'sanitize_callback' => 'sanitize_text_field',
			) );
		}

		register_setting( 'loxia_wm_settings_group', 'loxia_wm_cart_delay_minutes', array(
			'type'              => 'integer',
			'sanitize_callback' => 'absint',
			'default'           => 30,
		) );

		$textarea_fields = array(
			'loxia_wm_float_prefill',
			'loxia_wm_lead_welcome_tpl',
			'loxia_wm_cart_template',
			'loxia_wm_tpl_processing',
			'loxia_wm_tpl_completed',
			'loxia_wm_tpl_on_hold',
			'loxia_wm_tpl_cancelled',
		);

		foreach ( $textarea_fields as $field ) {
			register_setting( 'loxia_wm_settings_group', $field, array(
				'type'              => 'string',
				'sanitize_callback' => 'sanitize_textarea_field',
			) );
		}
	}

	public function enqueue_admin_assets( $hook ) {
		if ( 'toplevel_page_loxia-whatsapp-marketing' !== $hook ) {
			return;
		}
		wp_enqueue_style(
			'loxia-wm-admin-css',
			LOXIA_WM_PLUGIN_URL . 'assets/css/loxia-wm-admin.css',
			array(),
			filemtime( LOXIA_WM_PLUGIN_DIR . 'assets/css/loxia-wm-admin.css' )
		);
		wp_enqueue_script(
			'loxia-wm-admin-js',
			LOXIA_WM_PLUGIN_URL . 'assets/js/loxia-wm-admin.js',
			array(),
			filemtime( LOXIA_WM_PLUGIN_DIR . 'assets/js/loxia-wm-admin.js' ),
			true
		);
		wp_localize_script(
			'loxia-wm-admin-js',
			'loxiaWmAdmin',
			array(
				'copied' => __( 'Copied', 'loxia-ai-omnichannel-messaging' ),
			)
		);
	}

	public function maybe_sync_on_save() {
		if ( ! isset( $_GET['page'] ) || 'loxia-whatsapp-marketing' !== $_GET['page'] ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}
		if ( isset( $_GET['settings-updated'] ) && 'true' === $_GET['settings-updated'] && current_user_can( 'manage_options' ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$this->sync_with_loxia();
		}
	}

	private function sync_with_loxia() {
		$api_key = trim( (string) get_option( 'loxia_wm_api_key', '' ) );
		if ( empty( $api_key ) ) {
			update_option( 'loxia_wm_connection_state', array( 'connected' => false ) );
			return;
		}

		$secret_key = get_option( 'loxia_wm_secret_key', '' );
		if ( empty( $secret_key ) ) {
			$secret_key = wp_generate_password( 32, false );
			update_option( 'loxia_wm_secret_key', $secret_key );
		}

		$url = Loxia_WM_Plugin::get_api_base_url() . '/api/wordpress/whatsapp-marketing/connect';

		$response = wp_remote_post(
			$url,
			array(
				'timeout' => 10,
				'headers' => array( 'Content-Type' => 'application/json' ),
				'body'    => wp_json_encode( array(
					'site_url'        => get_bloginfo( 'url' ),
					'api_key'         => $api_key,
					'secret_key'      => $secret_key,
					'whatsapp_number' => get_option( 'loxia_wm_whatsapp_number', '' ),
					'channel_mode'    => get_option( 'loxia_wm_channel_mode', 'WHATSAPP_FIRST' ),
					'plugin_version'  => LOXIA_WM_VERSION,
				) ),
			)
		);

		if ( is_wp_error( $response ) ) {
			update_option( 'loxia_wm_connection_state', array(
				'connected' => false,
				'error'     => $response->get_error_message(),
			) );
			return;
		}

		$data = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( is_array( $data ) && ! empty( $data['success'] ) ) {
			update_option( 'loxia_wm_connection_state', array(
				'connected'           => true,
				'accountName'         => isset( $data['accountName'] ) ? sanitize_text_field( $data['accountName'] ) : '',
				'credits'             => isset( $data['credits'] ) ? intval( $data['credits'] ) : 0,
				'whatsappCloudActive' => ! empty( $data['whatsappCloudActive'] ),
				'whatsappCloudNumber' => isset( $data['whatsappCloudNumber'] ) ? sanitize_text_field( $data['whatsappCloudNumber'] ) : '',
				'smsActive'           => ! empty( $data['smsActive'] ),
				'syncedAt'            => current_time( 'mysql' ),
			) );
		} else {
			update_option( 'loxia_wm_connection_state', array(
				'connected' => false,
				'error'     => isset( $data['error'] ) ? sanitize_text_field( $data['error'] ) : __( 'Connection failed', 'loxia-ai-omnichannel-messaging' ),
			) );
		}
	}

	private function get_dashboard_stats() {
		$cached = wp_cache_get( 'dashboard_stats', 'loxia_wm' );
		if ( false !== $cached && is_array( $cached ) ) {
			return $cached;
		}

		global $wpdb;
		$carts_table = $wpdb->prefix . 'loxia_wm_carts';
		$leads_table = $wpdb->prefix . 'loxia_wm_leads';

		$stats = array(
			'leads_total' => 0,
			'carts_total' => 0,
			'sent'        => 0,
			'recovered'   => 0,
			'revenue'     => 0.0,
			'cart_rows'   => array(),
			'lead_rows'   => array(),
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$has_leads_table = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $leads_table ) );
		if ( $has_leads_table === $leads_table ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			$stats['leads_total'] = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $leads_table ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			$lead_rows            = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY created_at DESC LIMIT 10', $leads_table ) );
			$stats['lead_rows']   = is_array( $lead_rows ) ? $lead_rows : array();
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$has_carts_table = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $carts_table ) );
		if ( $has_carts_table === $carts_table ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			$stats['carts_total'] = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $carts_table ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			$stats['sent']        = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE status IN ('SENT_WHATSAPP','SENT_SMS','RECOVERED')", $carts_table ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			$stats['recovered']   = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE status = 'RECOVERED'", $carts_table ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			$stats['revenue']     = (float) $wpdb->get_var( $wpdb->prepare( "SELECT COALESCE(SUM(cart_total), 0) FROM %i WHERE status = 'RECOVERED'", $carts_table ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			$cart_rows            = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY updated_at DESC LIMIT 10', $carts_table ) );
			$stats['cart_rows']   = is_array( $cart_rows ) ? $cart_rows : array();
		}

		wp_cache_set( 'dashboard_stats', $stats, 'loxia_wm', 60 );

		return $stats;
	}

	/**
	 * Render an accessible architectural custom dropdown bound to a hidden option input.
	 */
	private function render_custom_select( $id, $name, $current_value, array $options ) {
		$current_label = isset( $options[ $current_value ] ) ? $options[ $current_value ] : reset( $options );
		?>
		<input type="hidden" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( $current_value ); ?>" />
		<div class="loxia-wm-select-wrap" data-target="#<?php echo esc_attr( $id ); ?>">
			<button type="button" class="loxia-wm-select-trigger" aria-haspopup="listbox" aria-expanded="false" aria-labelledby="<?php echo esc_attr( $id ); ?>_label">
				<span class="loxia-wm-select-val" id="<?php echo esc_attr( $id ); ?>_label"><?php echo esc_html( $current_label ); ?></span>
				<span class="loxia-wm-select-chevron" aria-hidden="true"></span>
			</button>
			<div class="loxia-wm-select-dropdown" role="listbox">
				<?php foreach ( $options as $val => $label ) : ?>
					<?php $selected = ( (string) $val === (string) $current_value ); ?>
					<button
						type="button"
						role="option"
						class="loxia-wm-select-opt <?php echo $selected ? 'is-selected' : ''; ?>"
						data-value="<?php echo esc_attr( (string) $val ); ?>"
						aria-selected="<?php echo $selected ? 'true' : 'false'; ?>"
					>
						<span class="loxia-wm-select-opt-label"><?php echo esc_html( $label ); ?></span>
						<span class="loxia-wm-select-check" aria-hidden="true">&#10003;</span>
					</button>
				<?php endforeach; ?>
			</div>
		</div>
		<?php
	}

	public function render_admin_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$api_key      = get_option( 'loxia_wm_api_key', '' );
		$secret_key   = get_option( 'loxia_wm_secret_key', '' );
		$wa_number    = get_option( 'loxia_wm_whatsapp_number', '' );
		$channel_mode = get_option( 'loxia_wm_channel_mode', 'WHATSAPP_FIRST' );

		$float_enabled    = get_option( 'loxia_wm_float_enabled', 'yes' );
		$float_label      = get_option( 'loxia_wm_float_label', __( 'Chat on WhatsApp', 'loxia-ai-omnichannel-messaging' ) );
		$float_pos        = get_option( 'loxia_wm_float_position', 'bottom-right' );
		$float_theme      = get_option( 'loxia_wm_float_theme', 'whatsapp' );
		$float_mobile     = get_option( 'loxia_wm_float_mobile', 'yes' );
		$float_prefill    = get_option( 'loxia_wm_float_prefill', __( 'Hi! I have a question about {post_title} ({page_url})', 'loxia-ai-omnichannel-messaging' ) );
		$lead_welcome_tpl = get_option( 'loxia_wm_lead_welcome_tpl', __( 'Hi {customer_name}! Thanks for contacting {site_name}. We received your request and our AI assistant is ready to help you right here on WhatsApp.', 'loxia-ai-omnichannel-messaging' ) );

		$cart_enabled  = get_option( 'loxia_wm_cart_recovery_enabled', 'yes' );
		$cart_delay    = absint( get_option( 'loxia_wm_cart_delay_minutes', 30 ) );
		$optin_enabled = get_option( 'loxia_wm_optin_checkbox_enabled', 'yes' );
		$optin_label   = get_option( 'loxia_wm_optin_checkbox_label', __( 'Receive order updates and cart reminders on WhatsApp & SMS', 'loxia-ai-omnichannel-messaging' ) );
		$coupon_code   = get_option( 'loxia_wm_cart_coupon_code', '' );
		$cart_tpl      = get_option( 'loxia_wm_cart_template', __( "Hi {customer_name}! You left items in your cart on {shop_name}:\n\n{products}\n\nComplete your order in 1 click:\n{checkout_url}", 'loxia-ai-omnichannel-messaging' ) );

		$notify_proc = get_option( 'loxia_wm_notify_processing', 'yes' );
		$notify_comp = get_option( 'loxia_wm_notify_completed', 'yes' );
		$notify_hold = get_option( 'loxia_wm_notify_on_hold', 'no' );
		$notify_canc = get_option( 'loxia_wm_notify_cancelled', 'no' );

		$tpl_proc = get_option( 'loxia_wm_tpl_processing', __( 'Hi {customer_name}, thanks for your order #{order_id} ({order_total}) on {shop_name}! We are preparing it now.', 'loxia-ai-omnichannel-messaging' ) );
		$tpl_comp = get_option( 'loxia_wm_tpl_completed', __( 'Great news {customer_name}! Your order #{order_id} on {shop_name} has been completed/shipped.', 'loxia-ai-omnichannel-messaging' ) );
		$tpl_hold = get_option( 'loxia_wm_tpl_on_hold', __( 'Hi {customer_name}, your order #{order_id} on {shop_name} is currently on hold awaiting payment.', 'loxia-ai-omnichannel-messaging' ) );
		$tpl_canc = get_option( 'loxia_wm_tpl_cancelled', __( 'Hi {customer_name}, your order #{order_id} on {shop_name} has been cancelled. Reply here if you need help!', 'loxia-ai-omnichannel-messaging' ) );

		$conn_state  = get_option( 'loxia_wm_connection_state', array() );
		$is_conn     = ! empty( $conn_state['connected'] );
		$wa_active   = ! empty( $conn_state['whatsappCloudActive'] );
		$sms_active  = ! empty( $conn_state['smsActive'] );
		$site_host   = wp_parse_url( get_bloginfo( 'url' ), PHP_URL_HOST );
		$logo_url    = LOXIA_WM_PLUGIN_URL . 'assets/images/loxia-bird-white.png';
		$stats       = $this->get_dashboard_stats();
		$is_wc       = class_exists( 'WooCommerce' );
		$logs_count  = count( $stats['lead_rows'] ) + count( $stats['cart_rows'] );
		$default_tab = $is_conn ? 'connection' : 'overview';

		$channel_options = array(
			'WHATSAPP_FIRST' => __( 'WhatsApp Cloud First + SMS Fallback (Recommended)', 'loxia-ai-omnichannel-messaging' ),
			'WHATSAPP_ONLY'  => __( 'WhatsApp Cloud API Only', 'loxia-ai-omnichannel-messaging' ),
			'SMS_ONLY'       => __( 'SMS Only', 'loxia-ai-omnichannel-messaging' ),
		);
		$position_options = array(
			'bottom-right' => __( 'Bottom Right (Standard)', 'loxia-ai-omnichannel-messaging' ),
			'bottom-left'  => __( 'Bottom Left (Best if Loxia Chat is Bottom Right)', 'loxia-ai-omnichannel-messaging' ),
		);
		$theme_options = array(
			'whatsapp' => __( 'WhatsApp Green (#25D366)', 'loxia-ai-omnichannel-messaging' ),
			'dark'     => __( 'Architectural Black (#09090b)', 'loxia-ai-omnichannel-messaging' ),
		);
		$mobile_options = array(
			'yes' => __( 'Show on Desktop & Mobile', 'loxia-ai-omnichannel-messaging' ),
			'no'  => __( 'Desktop Only', 'loxia-ai-omnichannel-messaging' ),
		);
		?>
<div class="loxia-wm-page" data-loxia-default-tab="<?php echo esc_attr( $default_tab ); ?>">
	<?php settings_errors(); ?>

	<div class="loxia-wm-container">

		<!-- Header -->
		<div class="loxia-wm-section">
			<div class="loxia-wm-header">
				<div class="loxia-wm-brand">
					<div class="loxia-wm-brand-icon">
						<img src="<?php echo esc_url( $logo_url ); ?>" alt="Loxia AI" />
					</div>
					<div>
						<div class="loxia-wm-title-row">
							<span class="loxia-wm-wordmark">Loxia AI</span>
							<span class="loxia-wm-tag">WHATSAPP MARKETING &amp; SMS</span>
						</div>
						<div class="loxia-wm-meta-row">
							<span class="loxia-wm-pill loxia-wm-mono"><?php echo esc_html( $site_host ); ?></span>
							<?php if ( ! empty( $conn_state['accountName'] ) ) : ?>
								<span class="loxia-wm-pill"><?php echo esc_html( $conn_state['accountName'] ); ?></span>
							<?php endif; ?>
						</div>
					</div>
				</div>

				<div class="loxia-wm-badges">
					<span class="loxia-wm-status <?php echo $is_conn ? 'is-ok' : 'is-off'; ?>">
						<span class="loxia-wm-dot"></span>
						<?php echo $is_conn ? esc_html__( 'Loxia Connected', 'loxia-ai-omnichannel-messaging' ) : esc_html__( 'Not Connected', 'loxia-ai-omnichannel-messaging' ); ?>
					</span>
					<?php if ( $is_conn ) : ?>
						<span class="loxia-wm-status <?php echo $wa_active ? 'is-ok' : 'is-warn'; ?>">
							<span class="loxia-wm-dot"></span>
							<?php echo $wa_active ? esc_html__( 'Meta Cloud API Active', 'loxia-ai-omnichannel-messaging' ) : esc_html__( 'Meta Cloud Not Linked', 'loxia-ai-omnichannel-messaging' ); ?>
						</span>
						<span class="loxia-wm-status <?php echo $sms_active ? 'is-ok' : 'is-warn'; ?>">
							<span class="loxia-wm-dot"></span>
							<?php echo $sms_active ? esc_html__( 'SMS Ready', 'loxia-ai-omnichannel-messaging' ) : esc_html__( 'SMS Off', 'loxia-ai-omnichannel-messaging' ); ?>
						</span>
					<?php endif; ?>
				</div>
			</div>
			<?php if ( ! empty( $conn_state['error'] ) ) : ?>
				<div class="loxia-wm-alert is-error">
					<?php echo esc_html( $conn_state['error'] ); ?>
				</div>
			<?php endif; ?>
		</div>

		<div class="loxia-wm-divider"></div>

		<!-- Quick Access Hub -->
		<div class="loxia-wm-section loxia-wm-muted">
			<div class="loxia-wm-hub-grid">
				<a href="https://loxiaai.com/dashboard/integrations" target="_blank" rel="noopener noreferrer" class="loxia-wm-hub-tile is-primary">
					<div class="loxia-wm-tile-top">
						<span>01 / META CLOUD API</span>
						<span>&#8599;</span>
					</div>
					<div>
						<div class="loxia-wm-tile-title"><?php esc_html_e( 'Connect WhatsApp in 1 Click', 'loxia-ai-omnichannel-messaging' ); ?></div>
						<p class="loxia-wm-tile-desc"><?php esc_html_e( 'Meta Embedded Signup (1,000 free chats/mo)', 'loxia-ai-omnichannel-messaging' ); ?></p>
					</div>
				</a>
				<a href="https://loxiaai.com/dashboard/settings" target="_blank" rel="noopener noreferrer" class="loxia-wm-hub-tile">
					<div class="loxia-wm-tile-top">
						<span>02 / API KEY</span>
						<span>&#8599;</span>
					</div>
					<div>
						<div class="loxia-wm-tile-title"><?php esc_html_e( 'Get API Key / Widget ID', 'loxia-ai-omnichannel-messaging' ); ?></div>
						<p class="loxia-wm-tile-desc"><?php esc_html_e( 'Works on any WordPress site or store', 'loxia-ai-omnichannel-messaging' ); ?></p>
					</div>
				</a>
				<a href="https://loxiaai.com/dashboard/whatsapp" target="_blank" rel="noopener noreferrer" class="loxia-wm-hub-tile">
					<div class="loxia-wm-tile-top">
						<span>03 / INBOX &amp; AI</span>
						<span>&#8599;</span>
					</div>
					<div>
						<div class="loxia-wm-tile-title"><?php esc_html_e( 'WhatsApp AI &amp; Whisper', 'loxia-ai-omnichannel-messaging' ); ?></div>
						<p class="loxia-wm-tile-desc"><?php esc_html_e( 'AI prompts, voice notes &amp; bookings', 'loxia-ai-omnichannel-messaging' ); ?></p>
					</div>
				</a>
				<a href="https://loxiaai.com/dashboard/billing" target="_blank" rel="noopener noreferrer" class="loxia-wm-hub-tile">
					<div class="loxia-wm-tile-top">
						<span>04 / CREDITS</span>
						<span>&#8599;</span>
					</div>
					<div>
						<div class="loxia-wm-tile-title">
							<?php
							if ( isset( $conn_state['credits'] ) ) {
								/* translators: %d: Number of remaining AI credits. */
								echo esc_html( sprintf( __( 'Balance: %d Credits', 'loxia-ai-omnichannel-messaging' ), intval( $conn_state['credits'] ) ) );
							} else {
								esc_html_e( 'Billing &amp; Plan', 'loxia-ai-omnichannel-messaging' );
							}
							?>
						</div>
						<p class="loxia-wm-tile-desc"><?php esc_html_e( 'Top up credits &amp; view usage logs', 'loxia-ai-omnichannel-messaging' ); ?></p>
					</div>
				</a>
			</div>
		</div>

		<div class="loxia-wm-divider"></div>

		<!-- KPI Strip -->
		<div class="loxia-wm-section">
			<div class="loxia-wm-kpi-grid">
				<div class="loxia-wm-kpi">
					<div class="loxia-wm-kpi-label"><?php esc_html_e( 'WordPress Leads', 'loxia-ai-omnichannel-messaging' ); ?></div>
					<div class="loxia-wm-kpi-val"><?php echo esc_html( (string) $stats['leads_total'] ); ?></div>
				</div>
				<div class="loxia-wm-kpi">
					<div class="loxia-wm-kpi-label"><?php esc_html_e( 'Checkouts Tracked', 'loxia-ai-omnichannel-messaging' ); ?></div>
					<div class="loxia-wm-kpi-val"><?php echo esc_html( (string) $stats['carts_total'] ); ?></div>
				</div>
				<div class="loxia-wm-kpi">
					<div class="loxia-wm-kpi-label"><?php esc_html_e( 'Recoveries Dispatched', 'loxia-ai-omnichannel-messaging' ); ?></div>
					<div class="loxia-wm-kpi-val"><?php echo esc_html( (string) $stats['sent'] ); ?></div>
				</div>
				<div class="loxia-wm-kpi">
					<div class="loxia-wm-kpi-label"><?php esc_html_e( 'Recovered Revenue', 'loxia-ai-omnichannel-messaging' ); ?></div>
					<div class="loxia-wm-kpi-val"><?php echo $is_wc ? wp_kses_post( wc_price( $stats['revenue'] ) ) : esc_html( number_format_i18n( $stats['revenue'], 2 ) ); ?></div>
				</div>
			</div>
		</div>

		<!-- Tab Navigation -->
		<div class="loxia-wm-tabs" role="tablist">
			<button type="button" role="tab" class="loxia-wm-tab" data-loxia-tab="overview">
				<span><?php esc_html_e( 'How It Works &amp; Setup', 'loxia-ai-omnichannel-messaging' ); ?></span>
			</button>
			<button type="button" role="tab" class="loxia-wm-tab" data-loxia-tab="connection">
				<span><?php esc_html_e( 'Connection &amp; Channels', 'loxia-ai-omnichannel-messaging' ); ?></span>
			</button>
			<button type="button" role="tab" class="loxia-wm-tab" data-loxia-tab="wordpress">
				<span><?php esc_html_e( 'WordPress &amp; Shortcodes', 'loxia-ai-omnichannel-messaging' ); ?></span>
			</button>
			<button type="button" role="tab" class="loxia-wm-tab" data-loxia-tab="woocommerce">
				<span><?php esc_html_e( 'WooCommerce &amp; Carts', 'loxia-ai-omnichannel-messaging' ); ?></span>
			</button>
			<button type="button" role="tab" class="loxia-wm-tab" data-loxia-tab="logs">
				<span><?php esc_html_e( 'Leads &amp; Recovery Log', 'loxia-ai-omnichannel-messaging' ); ?></span>
				<span class="loxia-wm-tab-count"><?php echo esc_html( (string) $logs_count ); ?></span>
			</button>
		</div>

		<!-- Tab 1: Overview & Guide (non-form educational & onboarding panel) -->
		<div class="loxia-wm-tab-panel" data-loxia-panel="overview" role="tabpanel">
			<div class="loxia-wm-section">
				<h2 class="loxia-wm-sec-title"><?php esc_html_e( 'What This Plugin Does For Your Site', 'loxia-ai-omnichannel-messaging' ); ?></h2>
				<p class="loxia-wm-sec-desc"><?php esc_html_e( 'Unlike simple click-to-chat icons, Loxia AI sends real automated WhatsApp messages (via Meta Cloud API v22.0) and SMS alerts directly from your WordPress site or WooCommerce store, then lets your Loxia AI Assistant handle replies 24/7.', 'loxia-ai-omnichannel-messaging' ); ?></p>

				<div class="loxia-wm-guide-grid">
					<div class="loxia-wm-guide-card">
						<div>
							<span class="loxia-wm-guide-badge is-wa"><?php esc_html_e( 'All WordPress Sites', 'loxia-ai-omnichannel-messaging' ); ?></span>
							<h3><?php esc_html_e( '1. Lead Capture &amp; Buttons', 'loxia-ai-omnichannel-messaging' ); ?></h3>
							<p><?php esc_html_e( 'Works on any website (agencies, clinics, hotels, blogs) even without WooCommerce:', 'loxia-ai-omnichannel-messaging' ); ?></p>
							<ul class="loxia-wm-guide-list">
								<li><?php esc_html_e( 'Floating WhatsApp launcher pre-filled with the current page or product.', 'loxia-ai-omnichannel-messaging' ); ?></li>
								<li><?php esc_html_e( 'Lead form shortcode: visitor enters phone &amp; gets an instant automatic WhatsApp Cloud API welcome message.', 'loxia-ai-omnichannel-messaging' ); ?></li>
								<li><?php esc_html_e( 'Replies go straight into your Loxia AI WhatsApp Inbox (with Whisper voice note AI &amp; booking).', 'loxia-ai-omnichannel-messaging' ); ?></li>
							</ul>
						</div>
						<button type="button" class="loxia-wm-btn-outline" data-jump-tab="wordpress"><?php esc_html_e( 'Configure Buttons &amp; Forms', 'loxia-ai-omnichannel-messaging' ); ?></button>
					</div>

					<div class="loxia-wm-guide-card">
						<div>
							<span class="loxia-wm-guide-badge is-wc"><?php esc_html_e( 'WooCommerce Stores', 'loxia-ai-omnichannel-messaging' ); ?></span>
							<h3><?php esc_html_e( '2. Cart Recovery &amp; Orders', 'loxia-ai-omnichannel-messaging' ); ?></h3>
							<p><?php esc_html_e( 'Activates automatically when WooCommerce is installed:', 'loxia-ai-omnichannel-messaging' ); ?></p>
							<ul class="loxia-wm-guide-list">
								<li><?php esc_html_e( 'Captures phone numbers live at Checkout (Classic &amp; Blocks) with GDPR opt-in.', 'loxia-ai-omnichannel-messaging' ); ?></li>
								<li><?php esc_html_e( 'Sends automatic reminders after X minutes with a 1-click cart restore link and optional coupon.', 'loxia-ai-omnichannel-messaging' ); ?></li>
								<li><?php esc_html_e( 'Sends real-time WhatsApp/SMS updates on Processing, Completed, On-Hold, or Cancelled orders.', 'loxia-ai-omnichannel-messaging' ); ?></li>
							</ul>
						</div>
						<button type="button" class="loxia-wm-btn-outline" data-jump-tab="woocommerce"><?php esc_html_e( 'Configure WooCommerce', 'loxia-ai-omnichannel-messaging' ); ?></button>
					</div>

					<div class="loxia-wm-guide-card">
						<div>
							<span class="loxia-wm-guide-badge"><?php esc_html_e( 'Cloud API + SMS', 'loxia-ai-omnichannel-messaging' ); ?></span>
							<h3><?php esc_html_e( '3. How Messages Are Sent', 'loxia-ai-omnichannel-messaging' ); ?></h3>
							<p><?php esc_html_e( 'Two modes work side by side:', 'loxia-ai-omnichannel-messaging' ); ?></p>
							<ul class="loxia-wm-guide-list">
								<li><?php esc_html_e( 'With Loxia API Key: Server-side Meta WhatsApp Cloud API (1,000 free monthly service chats) + automatic SMS fallback if WhatsApp fails.', 'loxia-ai-omnichannel-messaging' ); ?></li>
								<li><?php esc_html_e( 'With Business Phone only: Classic wa.me click-to-chat button on your site.', 'loxia-ai-omnichannel-messaging' ); ?></li>
								<li><?php esc_html_e( 'Shared Account: If you already use the Loxia Voice &amp; Chat plugin, both share the exact same Loxia account &amp; credits.', 'loxia-ai-omnichannel-messaging' ); ?></li>
							</ul>
						</div>
						<button type="button" class="loxia-wm-btn-outline" data-jump-tab="connection"><?php esc_html_e( 'Connect Loxia Account', 'loxia-ai-omnichannel-messaging' ); ?></button>
					</div>
				</div>

				<h3 class="loxia-wm-sec-title" style="margin-bottom:10px !important;"><?php esc_html_e( '3-Step Quick Start', 'loxia-ai-omnichannel-messaging' ); ?></h3>
				<div class="loxia-wm-step-list">
					<div class="loxia-wm-step-card">
						<div>
							<div class="loxia-wm-step-num">STEP 01</div>
							<div class="loxia-wm-step-title"><?php esc_html_e( 'Link WhatsApp on Loxia AI', 'loxia-ai-omnichannel-messaging' ); ?></div>
							<p class="loxia-wm-step-desc"><?php esc_html_e( 'Open Integrations on loxiaai.com and connect your official Meta WhatsApp Business number in 1 click.', 'loxia-ai-omnichannel-messaging' ); ?></p>
						</div>
						<a href="https://loxiaai.com/dashboard/integrations" target="_blank" rel="noopener noreferrer" class="loxia-wm-btn-outline"><?php esc_html_e( 'Open Integrations', 'loxia-ai-omnichannel-messaging' ); ?> &#8599;</a>
					</div>
					<div class="loxia-wm-step-card">
						<div>
							<div class="loxia-wm-step-num">STEP 02</div>
							<div class="loxia-wm-step-title"><?php esc_html_e( 'Paste API Key or Widget ID', 'loxia-ai-omnichannel-messaging' ); ?></div>
							<p class="loxia-wm-step-desc"><?php esc_html_e( 'Go to Connection &amp; Channels, paste your key, add your E.164 WhatsApp number, and click Save &amp; Sync.', 'loxia-ai-omnichannel-messaging' ); ?></p>
						</div>
						<button type="button" class="loxia-wm-btn-outline" data-jump-tab="connection"><?php esc_html_e( 'Go to Connection Tab', 'loxia-ai-omnichannel-messaging' ); ?></button>
					</div>
					<div class="loxia-wm-step-card">
						<div>
							<div class="loxia-wm-step-num">STEP 03</div>
							<div class="loxia-wm-step-title"><?php esc_html_e( 'Publish Shortcode or Recovery', 'loxia-ai-omnichannel-messaging' ); ?></div>
							<p class="loxia-wm-step-desc"><?php esc_html_e( 'Paste [loxia_whatsapp_lead_form] on any contact/landing page, or enable Cart Recovery in WooCommerce.', 'loxia-ai-omnichannel-messaging' ); ?></p>
						</div>
						<button type="button" class="loxia-wm-btn-outline" data-jump-tab="wordpress"><?php esc_html_e( 'Get Shortcodes', 'loxia-ai-omnichannel-messaging' ); ?></button>
					</div>
				</div>

				<div class="loxia-wm-shortcode-box" style="margin-bottom:0;">
					<div class="loxia-wm-shortcode-row" style="padding-top:0;">
						<div>
							<code class="loxia-wm-shortcode-code loxia-wm-mono">[loxia_whatsapp_lead_form]</code>
							<p class="loxia-wm-hint" style="margin-top:2px;"><?php esc_html_e( 'Embeds a complete opt-in lead form (Name, WhatsApp Number, Note) on any WordPress page. Sends an automatic WhatsApp welcome message and logs the lead.', 'loxia-ai-omnichannel-messaging' ); ?></p>
						</div>
						<button type="button" class="loxia-wm-btn-outline" data-copy-value="[loxia_whatsapp_lead_form]"><?php esc_html_e( 'Copy', 'loxia-ai-omnichannel-messaging' ); ?></button>
					</div>
					<div class="loxia-wm-shortcode-row">
						<div>
							<code class="loxia-wm-shortcode-code loxia-wm-mono">[loxia_whatsapp_button]</code>
							<p class="loxia-wm-hint" style="margin-top:2px;"><?php esc_html_e( 'Places an inline WhatsApp CTA button anywhere inside posts or landing pages, auto-prefilled with the page/product name.', 'loxia-ai-omnichannel-messaging' ); ?></p>
						</div>
						<button type="button" class="loxia-wm-btn-outline" data-copy-value="[loxia_whatsapp_button]"><?php esc_html_e( 'Copy', 'loxia-ai-omnichannel-messaging' ); ?></button>
					</div>
				</div>
			</div>
		</div>

		<form method="post" action="options.php">
			<?php settings_fields( 'loxia_wm_settings_group' ); ?>

			<!-- Tab 2: Connection & Channels -->
			<div class="loxia-wm-tab-panel" data-loxia-panel="connection" role="tabpanel">
				<div class="loxia-wm-section">
					<h2 class="loxia-wm-sec-title"><?php esc_html_e( 'Loxia AI &amp; Meta Cloud API Connection', 'loxia-ai-omnichannel-messaging' ); ?></h2>
					<p class="loxia-wm-sec-desc"><?php esc_html_e( 'Paste your Loxia API Key or Agent/Widget ID to enable automated server-side WhatsApp Cloud API &amp; SMS delivery. Saving automatically syncs with Loxia AI.', 'loxia-ai-omnichannel-messaging' ); ?></p>

					<?php if ( $is_conn ) : ?>
						<div class="loxia-wm-callout">
							<div>
								<strong>
									<?php
									/* translators: %s: Loxia AI account name. */
									echo esc_html( sprintf( __( 'Connected to Loxia Account: %s', 'loxia-ai-omnichannel-messaging' ), ! empty( $conn_state['accountName'] ) ? $conn_state['accountName'] : $site_host ) );
									?>
								</strong>
								<p>
									<?php
									if ( $wa_active ) {
										/* translators: %s: Connected WhatsApp display phone number. */
										echo esc_html( sprintf( __( 'Meta WhatsApp Cloud API is active (%s). ', 'loxia-ai-omnichannel-messaging' ), ! empty( $conn_state['whatsappCloudNumber'] ) ? $conn_state['whatsappCloudNumber'] : __( 'Verified', 'loxia-ai-omnichannel-messaging' ) ) );
									} else {
										esc_html_e( 'Meta WhatsApp Cloud API is not linked yet on loxiaai.com/dashboard/integrations. ', 'loxia-ai-omnichannel-messaging' );
									}
									echo $sms_active ? esc_html__( 'SMS Fallback is ready.', 'loxia-ai-omnichannel-messaging' ) : esc_html__( 'SMS Fallback is currently inactive.', 'loxia-ai-omnichannel-messaging' );
									?>
								</p>
							</div>
							<a href="https://loxiaai.com/dashboard/integrations" target="_blank" rel="noopener noreferrer" class="loxia-wm-btn-outline"><?php esc_html_e( 'Manage Meta Cloud', 'loxia-ai-omnichannel-messaging' ); ?> &#8599;</a>
						</div>
					<?php else : ?>
						<div class="loxia-wm-callout">
							<div>
								<strong><?php esc_html_e( 'Not synced yet — paste your Loxia API Key or Widget ID below', 'loxia-ai-omnichannel-messaging' ); ?></strong>
								<p><?php esc_html_e( 'Already using the Loxia AI Voice &amp; Chat plugin on this site? You can paste the same Widget ID (or your account API Key) to keep everything on one shared account and credit balance.', 'loxia-ai-omnichannel-messaging' ); ?></p>
							</div>
							<a href="https://loxiaai.com/dashboard/settings" target="_blank" rel="noopener noreferrer" class="loxia-wm-btn-outline"><?php esc_html_e( 'Get API Key', 'loxia-ai-omnichannel-messaging' ); ?> &#8599;</a>
						</div>
					<?php endif; ?>

					<div class="loxia-wm-grid-2">
						<div class="loxia-wm-field">
							<label class="loxia-wm-label" for="loxia_wm_api_key"><?php esc_html_e( 'Loxia API Key or Agent / Widget ID', 'loxia-ai-omnichannel-messaging' ); ?></label>
							<input type="text" id="loxia_wm_api_key" name="loxia_wm_api_key" value="<?php echo esc_attr( $api_key ); ?>" class="loxia-wm-input loxia-wm-mono" placeholder="lx_live_... or chat-widget-..." />
							<p class="loxia-wm-hint"><?php esc_html_e( 'Found in Loxia Dashboard &rarr; Settings &rarr; API Keys (or copy your Chat Widget ID).', 'loxia-ai-omnichannel-messaging' ); ?></p>
						</div>
						<div class="loxia-wm-field">
							<label class="loxia-wm-label" for="loxia_wm_whatsapp_number"><?php esc_html_e( 'WhatsApp Business Number (E.164)', 'loxia-ai-omnichannel-messaging' ); ?></label>
							<input type="text" id="loxia_wm_whatsapp_number" name="loxia_wm_whatsapp_number" value="<?php echo esc_attr( $wa_number ); ?>" class="loxia-wm-input loxia-wm-mono" placeholder="+39021234567" />
							<p class="loxia-wm-hint"><?php esc_html_e( 'Include country code (e.g. +39...). Used for floating/inline wa.me buttons.', 'loxia-ai-omnichannel-messaging' ); ?></p>
						</div>
						<div class="loxia-wm-field">
							<label class="loxia-wm-label" id="loxia_wm_channel_mode_label"><?php esc_html_e( 'Dispatch Channel Strategy', 'loxia-ai-omnichannel-messaging' ); ?></label>
							<?php $this->render_custom_select( 'loxia_wm_channel_mode', 'loxia_wm_channel_mode', $channel_mode, $channel_options ); ?>
							<p class="loxia-wm-hint"><?php esc_html_e( 'Choose whether automated messages try Meta WhatsApp Cloud first and fall back to SMS.', 'loxia-ai-omnichannel-messaging' ); ?></p>
						</div>
						<div class="loxia-wm-field">
							<label class="loxia-wm-label" for="loxia_wm_secret_key"><?php esc_html_e( 'Store Secret Key (Auto-Generated)', 'loxia-ai-omnichannel-messaging' ); ?></label>
							<div class="loxia-wm-copy-group">
								<input type="text" id="loxia_wm_secret_key" value="<?php echo esc_attr( $secret_key ); ?>" readonly class="loxia-wm-input loxia-wm-mono" />
								<button type="button" class="loxia-wm-btn-outline" data-copy-target="loxia_wm_secret_key"><?php esc_html_e( 'Copy', 'loxia-ai-omnichannel-messaging' ); ?></button>
							</div>
							<p class="loxia-wm-hint"><?php esc_html_e( 'Used to sign all automated message dispatches between this site and Loxia AI.', 'loxia-ai-omnichannel-messaging' ); ?></p>
						</div>
					</div>
				</div>
			</div>

			<!-- Tab 3: WordPress Site & Shortcodes -->
			<div class="loxia-wm-tab-panel" data-loxia-panel="wordpress" role="tabpanel">
				<div class="loxia-wm-section">
					<h2 class="loxia-wm-sec-title"><?php esc_html_e( 'WordPress Button &amp; Lead Capture Form', 'loxia-ai-omnichannel-messaging' ); ?></h2>
					<p class="loxia-wm-sec-desc"><?php esc_html_e( 'Works on every WordPress site (no WooCommerce required). Display a floating WhatsApp launcher or embed shortcodes inside Elementor, Gutenberg, or any page.', 'loxia-ai-omnichannel-messaging' ); ?></p>

					<div class="loxia-wm-shortcode-box">
						<div class="loxia-wm-shortcode-row" style="padding-top:0;">
							<div>
								<code class="loxia-wm-shortcode-code loxia-wm-mono">[loxia_whatsapp_lead_form]</code>
								<p class="loxia-wm-hint" style="margin-top:2px;"><?php esc_html_e( 'Lead capture form with instant automated WhatsApp/SMS welcome message.', 'loxia-ai-omnichannel-messaging' ); ?></p>
							</div>
							<button type="button" class="loxia-wm-btn-outline" data-copy-value="[loxia_whatsapp_lead_form]"><?php esc_html_e( 'Copy', 'loxia-ai-omnichannel-messaging' ); ?></button>
						</div>
						<div class="loxia-wm-shortcode-row">
							<div>
								<code class="loxia-wm-shortcode-code loxia-wm-mono">[loxia_whatsapp_button text="Chat with us"]</code>
								<p class="loxia-wm-hint" style="margin-top:2px;"><?php esc_html_e( 'Inline CTA button pre-filled with current page/post/product details.', 'loxia-ai-omnichannel-messaging' ); ?></p>
							</div>
							<button type="button" class="loxia-wm-btn-outline" data-copy-value='[loxia_whatsapp_button text="Chat with us"]'><?php esc_html_e( 'Copy', 'loxia-ai-omnichannel-messaging' ); ?></button>
						</div>
					</div>

					<div class="loxia-wm-toggle-row">
						<div>
							<strong><?php esc_html_e( 'Enable Floating WhatsApp Button', 'loxia-ai-omnichannel-messaging' ); ?></strong>
							<span><?php esc_html_e( 'Opens WhatsApp pre-filled with current page/post or product context. Smart anti-overlap: if the Loxia Voice/Chat widget is active in the same corner, this button automatically stacks cleanly above it (and hides when chat opens).', 'loxia-ai-omnichannel-messaging' ); ?></span>
						</div>
						<label class="loxia-wm-toggle">
							<input type="hidden" name="loxia_wm_float_enabled" value="no" />
							<input type="checkbox" name="loxia_wm_float_enabled" value="yes" <?php checked( $float_enabled, 'yes' ); ?> />
							<span class="loxia-wm-slider"></span>
						</label>
					</div>

					<div class="loxia-wm-grid-2" style="margin-top:16px;">
						<div class="loxia-wm-field">
							<label class="loxia-wm-label" for="loxia_wm_float_label"><?php esc_html_e( 'Button Label', 'loxia-ai-omnichannel-messaging' ); ?></label>
							<input type="text" id="loxia_wm_float_label" name="loxia_wm_float_label" value="<?php echo esc_attr( $float_label ); ?>" class="loxia-wm-input" />
						</div>
						<div class="loxia-wm-field">
							<label class="loxia-wm-label" id="loxia_wm_float_position_label"><?php esc_html_e( 'Button Position', 'loxia-ai-omnichannel-messaging' ); ?></label>
							<?php $this->render_custom_select( 'loxia_wm_float_position', 'loxia_wm_float_position', $float_pos, $position_options ); ?>
						</div>
						<div class="loxia-wm-field">
							<label class="loxia-wm-label" id="loxia_wm_float_theme_label"><?php esc_html_e( 'Button Style', 'loxia-ai-omnichannel-messaging' ); ?></label>
							<?php $this->render_custom_select( 'loxia_wm_float_theme', 'loxia_wm_float_theme', $float_theme, $theme_options ); ?>
						</div>
						<div class="loxia-wm-field">
							<label class="loxia-wm-label" id="loxia_wm_float_mobile_label"><?php esc_html_e( 'Mobile Visibility', 'loxia-ai-omnichannel-messaging' ); ?></label>
							<?php $this->render_custom_select( 'loxia_wm_float_mobile', 'loxia_wm_float_mobile', $float_mobile, $mobile_options ); ?>
						</div>
					</div>

					<div class="loxia-wm-field" style="margin-top:14px;">
						<label class="loxia-wm-label" for="loxia_wm_float_prefill"><?php esc_html_e( 'Pre-filled Button Message Template', 'loxia-ai-omnichannel-messaging' ); ?></label>
						<input type="text" id="loxia_wm_float_prefill" name="loxia_wm_float_prefill" value="<?php echo esc_attr( $float_prefill ); ?>" class="loxia-wm-input" />
						<p class="loxia-wm-hint"><?php esc_html_e( 'Placeholders: {post_title}, {product_name}, {product_price}, {page_url}, {site_name}.', 'loxia-ai-omnichannel-messaging' ); ?></p>
					</div>

					<div class="loxia-wm-field" style="margin-top:14px;">
						<label class="loxia-wm-label" for="loxia_wm_lead_welcome_tpl"><?php esc_html_e( 'Auto-Welcome Message for [loxia_whatsapp_lead_form]', 'loxia-ai-omnichannel-messaging' ); ?></label>
						<textarea id="loxia_wm_lead_welcome_tpl" name="loxia_wm_lead_welcome_tpl" rows="2" class="loxia-wm-textarea"><?php echo esc_textarea( $lead_welcome_tpl ); ?></textarea>
						<p class="loxia-wm-hint"><?php esc_html_e( 'Sent automatically via Meta Cloud API / SMS when a visitor submits [loxia_whatsapp_lead_form]. Placeholders: {customer_name}, {site_name}, {note}, {page_url}.', 'loxia-ai-omnichannel-messaging' ); ?></p>
					</div>
				</div>
			</div>

			<!-- Tab 4: WooCommerce Carts & Order Notifications -->
			<div class="loxia-wm-tab-panel" data-loxia-panel="woocommerce" role="tabpanel">
				<div class="loxia-wm-section">
					<div class="loxia-wm-header" style="margin-bottom:14px;">
						<div>
							<h2 class="loxia-wm-sec-title"><?php esc_html_e( 'WooCommerce Abandoned Cart Recovery', 'loxia-ai-omnichannel-messaging' ); ?></h2>
							<p class="loxia-wm-sec-desc" style="margin-bottom:0;"><?php esc_html_e( 'Captures checkout phone numbers with GDPR opt-in and sends 1-click cart recovery links on WhatsApp &amp; SMS.', 'loxia-ai-omnichannel-messaging' ); ?></p>
						</div>
						<span class="loxia-wm-status <?php echo $is_wc ? 'is-ok' : 'is-warn'; ?>">
							<span class="loxia-wm-dot"></span>
							<?php echo $is_wc ? esc_html__( 'WooCommerce Active', 'loxia-ai-omnichannel-messaging' ) : esc_html__( 'WooCommerce Optional (Not Active)', 'loxia-ai-omnichannel-messaging' ); ?>
						</span>
					</div>

					<?php if ( ! $is_wc ) : ?>
						<div class="loxia-wm-callout">
							<div>
								<strong><?php esc_html_e( 'WooCommerce is not active on this site', 'loxia-ai-omnichannel-messaging' ); ?></strong>
								<p><?php esc_html_e( 'These e-commerce settings stay dormant until WooCommerce is installed. You can already use the WordPress Lead Form and WhatsApp Buttons from the previous tab.', 'loxia-ai-omnichannel-messaging' ); ?></p>
							</div>
							<button type="button" class="loxia-wm-btn-outline" data-jump-tab="wordpress"><?php esc_html_e( 'Go to WordPress Tab', 'loxia-ai-omnichannel-messaging' ); ?></button>
						</div>
					<?php endif; ?>

					<div class="loxia-wm-toggle-row">
						<div>
							<strong><?php esc_html_e( 'Enable Abandoned Cart Recovery', 'loxia-ai-omnichannel-messaging' ); ?></strong>
							<span><?php esc_html_e( 'Tracks incomplete checkouts (Classic &amp; Blocks) and dispatches recovery messages via WP-Cron after the configured delay.', 'loxia-ai-omnichannel-messaging' ); ?></span>
						</div>
						<label class="loxia-wm-toggle">
							<input type="hidden" name="loxia_wm_cart_recovery_enabled" value="no" />
							<input type="checkbox" name="loxia_wm_cart_recovery_enabled" value="yes" <?php checked( $cart_enabled, 'yes' ); ?> />
							<span class="loxia-wm-slider"></span>
						</label>
					</div>

					<div class="loxia-wm-toggle-row">
						<div>
							<strong><?php esc_html_e( 'Show Checkout Opt-In Checkbox (GDPR)', 'loxia-ai-omnichannel-messaging' ); ?></strong>
							<span><?php esc_html_e( 'Adds a consent checkbox on WooCommerce Checkout for WhatsApp &amp; SMS order/cart messages.', 'loxia-ai-omnichannel-messaging' ); ?></span>
						</div>
						<label class="loxia-wm-toggle">
							<input type="hidden" name="loxia_wm_optin_checkbox_enabled" value="no" />
							<input type="checkbox" name="loxia_wm_optin_checkbox_enabled" value="yes" <?php checked( $optin_enabled, 'yes' ); ?> />
							<span class="loxia-wm-slider"></span>
						</label>
					</div>

					<div class="loxia-wm-grid-2" style="margin-top:16px;">
						<div class="loxia-wm-field">
							<label class="loxia-wm-label" for="loxia_wm_cart_delay_minutes"><?php esc_html_e( 'Recovery Delay (Minutes)', 'loxia-ai-omnichannel-messaging' ); ?></label>
							<input type="number" min="5" max="1440" id="loxia_wm_cart_delay_minutes" name="loxia_wm_cart_delay_minutes" value="<?php echo esc_attr( (string) $cart_delay ); ?>" class="loxia-wm-input" />
						</div>
						<div class="loxia-wm-field">
							<label class="loxia-wm-label" for="loxia_wm_cart_coupon_code"><?php esc_html_e( 'Auto-Apply WooCommerce Coupon Code (Optional)', 'loxia-ai-omnichannel-messaging' ); ?></label>
							<input type="text" id="loxia_wm_cart_coupon_code" name="loxia_wm_cart_coupon_code" value="<?php echo esc_attr( $coupon_code ); ?>" class="loxia-wm-input loxia-wm-mono" placeholder="SAVE10" />
						</div>
					</div>

					<div class="loxia-wm-field" style="margin-top:14px;">
						<label class="loxia-wm-label" for="loxia_wm_optin_checkbox_label"><?php esc_html_e( 'Checkout Opt-In Label', 'loxia-ai-omnichannel-messaging' ); ?></label>
						<input type="text" id="loxia_wm_optin_checkbox_label" name="loxia_wm_optin_checkbox_label" value="<?php echo esc_attr( $optin_label ); ?>" class="loxia-wm-input" />
					</div>

					<div class="loxia-wm-field" style="margin-top:14px;">
						<label class="loxia-wm-label" for="loxia_wm_cart_template"><?php esc_html_e( 'Cart Recovery Message Template', 'loxia-ai-omnichannel-messaging' ); ?></label>
						<textarea id="loxia_wm_cart_template" name="loxia_wm_cart_template" rows="4" class="loxia-wm-textarea"><?php echo esc_textarea( $cart_tpl ); ?></textarea>
						<p class="loxia-wm-hint"><?php esc_html_e( 'Placeholders: {customer_name}, {shop_name}, {products}, {checkout_url}, {discount_code}', 'loxia-ai-omnichannel-messaging' ); ?></p>
					</div>
				</div>

				<div class="loxia-wm-divider"></div>

				<div class="loxia-wm-section">
					<h2 class="loxia-wm-sec-title"><?php esc_html_e( 'WooCommerce Order Status Notifications', 'loxia-ai-omnichannel-messaging' ); ?></h2>
					<p class="loxia-wm-sec-desc"><?php esc_html_e( 'Send instant WhatsApp Cloud API &amp; SMS updates whenever an order status changes. Placeholders: {customer_name}, {order_id}, {order_total}, {order_status}, {shop_name}.', 'loxia-ai-omnichannel-messaging' ); ?></p>

					<?php
					$order_events = array(
						array(
							'title'  => __( 'Order Processing (Confirmed)', 'loxia-ai-omnichannel-messaging' ),
							'toggle' => 'loxia_wm_notify_processing',
							'val'    => $notify_proc,
							'tpl_k'  => 'loxia_wm_tpl_processing',
							'tpl_v'  => $tpl_proc,
						),
						array(
							'title'  => __( 'Order Completed / Shipped', 'loxia-ai-omnichannel-messaging' ),
							'toggle' => 'loxia_wm_notify_completed',
							'val'    => $notify_comp,
							'tpl_k'  => 'loxia_wm_tpl_completed',
							'tpl_v'  => $tpl_comp,
						),
						array(
							'title'  => __( 'Order On-Hold (Awaiting Payment)', 'loxia-ai-omnichannel-messaging' ),
							'toggle' => 'loxia_wm_notify_on_hold',
							'val'    => $notify_hold,
							'tpl_k'  => 'loxia_wm_tpl_on_hold',
							'tpl_v'  => $tpl_hold,
						),
						array(
							'title'  => __( 'Order Cancelled', 'loxia-ai-omnichannel-messaging' ),
							'toggle' => 'loxia_wm_notify_cancelled',
							'val'    => $notify_canc,
							'tpl_k'  => 'loxia_wm_tpl_cancelled',
							'tpl_v'  => $tpl_canc,
						),
					);
					foreach ( $order_events as $ev ) :
						?>
						<div class="loxia-wm-order-box">
							<div class="loxia-wm-toggle-row" style="border-bottom:none; padding:0 0 10px 0;">
								<strong><?php echo esc_html( $ev['title'] ); ?></strong>
								<label class="loxia-wm-toggle">
									<input type="hidden" name="<?php echo esc_attr( $ev['toggle'] ); ?>" value="no" />
									<input type="checkbox" name="<?php echo esc_attr( $ev['toggle'] ); ?>" value="yes" <?php checked( $ev['val'], 'yes' ); ?> />
									<span class="loxia-wm-slider"></span>
								</label>
							</div>
							<textarea name="<?php echo esc_attr( $ev['tpl_k'] ); ?>" rows="2" class="loxia-wm-textarea"><?php echo esc_textarea( $ev['tpl_v'] ); ?></textarea>
						</div>
					<?php endforeach; ?>
				</div>
			</div>

			<!-- Persistent Save Bar for Settings Tabs -->
			<div class="loxia-wm-save-bar">
				<div class="loxia-wm-save-note"><?php esc_html_e( 'Settings across all tabs are saved together and synced with Loxia AI.', 'loxia-ai-omnichannel-messaging' ); ?></div>
				<button type="submit" class="loxia-wm-btn-primary"><?php esc_html_e( 'Save Settings &amp; Sync Loxia AI', 'loxia-ai-omnichannel-messaging' ); ?></button>
			</div>
		</form>

		<!-- Tab 5: Recent Leads & Checkouts -->
		<div class="loxia-wm-tab-panel" data-loxia-panel="logs" role="tabpanel">
			<div class="loxia-wm-section">
				<h2 class="loxia-wm-sec-title"><?php esc_html_e( 'Recent WordPress Leads &amp; WooCommerce Recovery Log', 'loxia-ai-omnichannel-messaging' ); ?></h2>
				<p class="loxia-wm-sec-desc"><?php esc_html_e( 'Shows the last 10 leads captured from [loxia_whatsapp_lead_form] and the last 10 WooCommerce checkout recovery sessions.', 'loxia-ai-omnichannel-messaging' ); ?></p>

				<?php if ( ! empty( $stats['lead_rows'] ) ) : ?>
					<div class="loxia-wm-table-wrap" style="margin-bottom:18px;">
						<table class="loxia-wm-table">
							<thead>
								<tr>
									<th><?php esc_html_e( 'WordPress Lead', 'loxia-ai-omnichannel-messaging' ); ?></th>
									<th><?php esc_html_e( 'WhatsApp', 'loxia-ai-omnichannel-messaging' ); ?></th>
									<th><?php esc_html_e( 'Note', 'loxia-ai-omnichannel-messaging' ); ?></th>
									<th><?php esc_html_e( 'Status', 'loxia-ai-omnichannel-messaging' ); ?></th>
									<th><?php esc_html_e( 'Date', 'loxia-ai-omnichannel-messaging' ); ?></th>
								</tr>
							</thead>
							<tbody>
								<?php foreach ( $stats['lead_rows'] as $lead ) : ?>
									<tr>
										<td><?php echo esc_html( $lead->lead_name ); ?></td>
										<td class="loxia-wm-mono"><?php echo esc_html( $lead->lead_phone ); ?></td>
										<td><?php echo esc_html( $lead->lead_note ); ?></td>
										<td><span class="loxia-wm-pill"><?php echo esc_html( $lead->status ); ?></span></td>
										<td class="loxia-wm-mono"><?php echo esc_html( $lead->created_at ); ?></td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					</div>
				<?php endif; ?>

				<?php if ( empty( $stats['cart_rows'] ) && empty( $stats['lead_rows'] ) ) : ?>
					<p class="loxia-wm-sec-desc" style="margin-bottom:0;"><?php esc_html_e( 'No leads or checkouts captured yet. Leads from [loxia_whatsapp_lead_form] and WooCommerce checkouts will appear here automatically.', 'loxia-ai-omnichannel-messaging' ); ?></p>
				<?php elseif ( ! empty( $stats['cart_rows'] ) ) : ?>
					<div class="loxia-wm-table-wrap">
						<table class="loxia-wm-table">
							<thead>
								<tr>
									<th><?php esc_html_e( 'Checkout Customer', 'loxia-ai-omnichannel-messaging' ); ?></th>
									<th><?php esc_html_e( 'Phone', 'loxia-ai-omnichannel-messaging' ); ?></th>
									<th><?php esc_html_e( 'Total', 'loxia-ai-omnichannel-messaging' ); ?></th>
									<th><?php esc_html_e( 'Status', 'loxia-ai-omnichannel-messaging' ); ?></th>
									<th><?php esc_html_e( 'Updated', 'loxia-ai-omnichannel-messaging' ); ?></th>
								</tr>
							</thead>
							<tbody>
								<?php foreach ( $stats['cart_rows'] as $row ) : ?>
									<tr>
										<td><?php echo esc_html( ! empty( $row->customer_name ) ? $row->customer_name : $row->customer_email ); ?></td>
										<td class="loxia-wm-mono"><?php echo esc_html( $row->customer_phone ); ?></td>
										<td><?php echo esc_html( number_format_i18n( (float) $row->cart_total, 2 ) . ' ' . $row->currency ); ?></td>
										<td><span class="loxia-wm-pill"><?php echo esc_html( $row->status ); ?></span></td>
										<td class="loxia-wm-mono"><?php echo esc_html( $row->updated_at ); ?></td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					</div>
				<?php endif; ?>
			</div>
		</div>

	</div>
</div>
		<?php
	}
}
