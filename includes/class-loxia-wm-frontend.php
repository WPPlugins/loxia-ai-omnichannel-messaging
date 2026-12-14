<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Loxia_WM_Frontend {

	public function __construct() {
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'wp_footer', array( $this, 'render_floating_button' ) );
		add_shortcode( 'loxia_whatsapp_button', array( $this, 'render_shortcode_button' ) );
		add_shortcode( 'loxia_whatsapp_lead_form', array( $this, 'render_lead_form_shortcode' ) );
		add_action( 'wp_ajax_loxia_wm_submit_lead', array( $this, 'ajax_submit_lead' ) );
		add_action( 'wp_ajax_nopriv_loxia_wm_submit_lead', array( $this, 'ajax_submit_lead' ) );
	}

	public function enqueue_assets() {
		wp_register_style(
			'loxia-wm-frontend',
			LOXIA_WM_PLUGIN_URL . 'assets/css/loxia-wm-frontend.css',
			array(),
			LOXIA_WM_VERSION
		);

		wp_register_script(
			'loxia-wm-frontend',
			LOXIA_WM_PLUGIN_URL . 'assets/js/loxia-wm-frontend.js',
			array(),
			LOXIA_WM_VERSION,
			true
		);

		wp_localize_script(
			'loxia-wm-frontend',
			'loxiaWmFrontend',
			array(
				'ajaxUrl'    => admin_url( 'admin-ajax.php' ),
				'nonce'      => wp_create_nonce( 'loxia_wm_lead_nonce' ),
				'sending'    => __( 'Sending...', 'loxia-ai-omnichannel-messaging' ),
				'errorMsg'   => __( 'Could not send request. Please check your WhatsApp number.', 'loxia-ai-omnichannel-messaging' ),
			)
		);

		if ( 'yes' === get_option( 'loxia_wm_float_enabled', 'yes' ) ) {
			wp_enqueue_style( 'loxia-wm-frontend' );
		}
	}

	private function build_wa_url( $phone, $message_template ) {
		$clean_phone = preg_replace( '/\D+/', '', (string) $phone );
		if ( empty( $clean_phone ) ) {
			return '';
		}

		$post_title    = is_singular() ? wp_strip_all_tags( get_the_title() ) : get_bloginfo( 'name' );
		$product_name  = $post_title;
		$product_price = '';

		if ( function_exists( 'is_product' ) && is_product() ) {
			global $product;
			if ( $product instanceof WC_Product ) {
				$product_name  = $product->get_name();
				$product_price = wp_strip_all_tags( wc_price( $product->get_price() ) );
			}
		}

		$current_url = home_url( add_query_arg( array(), isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '/' ) );

		$message = str_replace(
			array( '{post_title}', '{product_name}', '{product_price}', '{page_url}', '{site_name}' ),
			array( $post_title, $product_name, $product_price, $current_url, get_bloginfo( 'name' ) ),
			(string) $message_template
		);
		$message = trim( preg_replace( '/\s+/', ' ', $message ) );

		return add_query_arg(
			array( 'text' => rawurlencode( $message ) ),
			'https://wa.me/' . $clean_phone
		);
	}

	private function get_allowed_svg_tags() {
		return array(
			'svg'  => array(
				'xmlns'           => true,
				'width'           => true,
				'height'          => true,
				'viewbox'         => true,
				'fill'            => true,
				'stroke'          => true,
				'stroke-width'    => true,
				'stroke-linecap'  => true,
				'stroke-linejoin' => true,
				'aria-hidden'     => true,
				'class'           => true,
			),
			'path' => array(
				'd' => true,
			),
		);
	}

	private function whatsapp_svg_icon() {
		return '<svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" class="loxia-wm-icon"><path d="M21 11.5a8.38 8.38 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.38 8.38 0 0 1 3.8-.9h.5a8.48 8.48 0 0 1 8 8v.5z"/></svg>';
	}

	public function render_floating_button() {
		if ( 'yes' !== get_option( 'loxia_wm_float_enabled', 'yes' ) ) {
			return;
		}

		$phone = get_option( 'loxia_wm_whatsapp_number', '' );
		if ( empty( $phone ) ) {
			return;
		}

		wp_enqueue_style( 'loxia-wm-frontend' );
		wp_enqueue_script( 'loxia-wm-frontend' );

		$position = get_option( 'loxia_wm_float_position', 'bottom-right' );
		$label    = get_option( 'loxia_wm_float_label', __( 'Chat on WhatsApp', 'loxia-ai-omnichannel-messaging' ) );
		$theme    = get_option( 'loxia_wm_float_theme', 'whatsapp' );
		$default_msg = get_option(
			'loxia_wm_float_prefill',
			__( 'Hi! I have a question about {post_title} ({page_url})', 'loxia-ai-omnichannel-messaging' )
		);

		$url = $this->build_wa_url( $phone, $default_msg );
		if ( empty( $url ) ) {
			return;
		}

		$classes = array(
			'loxia-wm-float',
			'bottom-left' === $position ? 'loxia-wm-pos-left' : 'loxia-wm-pos-right',
			'dark' === $theme ? 'loxia-wm-theme-dark' : 'loxia-wm-theme-green',
		);

		// Auto-stack cleanly above Loxia AI Voice/Chat Widget if active in the same corner
		if (
			class_exists( 'Loxia_AI_Voice_Assistant' )
			&& 'yes' === get_option( 'loxia_ai_enabled', 'yes' )
			&& (
				! empty( get_option( 'loxia_ai_chat_widget_id', '' ) )
				|| ! empty( get_option( 'loxia_ai_voice_widget_id', '' ) )
				|| ! empty( get_option( 'loxia_ai_agent_id', '' ) )
			)
		) {
			$vc_pos = get_option( 'loxia_ai_position', 'bottom-right' );
			if ( $vc_pos === $position ) {
				$classes[] = 'loxia-wm-stacked';
			}
		}

		if ( 'no' === get_option( 'loxia_wm_float_mobile', 'yes' ) ) {
			$classes[] = 'loxia-wm-hide-mobile';
		}

		printf(
			'<a href="%1$s" target="_blank" rel="noopener noreferrer" class="%2$s" aria-label="%3$s">%4$s<span>%5$s</span></a>',
			esc_url( $url ),
			esc_attr( implode( ' ', $classes ) ),
			esc_attr( $label ),
			wp_kses( $this->whatsapp_svg_icon(), $this->get_allowed_svg_tags() ),
			esc_html( $label )
		);
	}

	public function render_shortcode_button( $atts ) {
		wp_enqueue_style( 'loxia-wm-frontend' );

		$atts = shortcode_atts(
			array(
				'text'    => get_option( 'loxia_wm_float_label', __( 'Ask on WhatsApp', 'loxia-ai-omnichannel-messaging' ) ),
				'phone'   => get_option( 'loxia_wm_whatsapp_number', '' ),
				'message' => get_option( 'loxia_wm_float_prefill', __( 'Hi! I would like info about {post_title}', 'loxia-ai-omnichannel-messaging' ) ),
				'theme'   => get_option( 'loxia_wm_float_theme', 'whatsapp' ),
			),
			$atts,
			'loxia_whatsapp_button'
		);

		$url = $this->build_wa_url( $atts['phone'], $atts['message'] );
		if ( empty( $url ) ) {
			return '';
		}

		$theme_class = 'dark' === $atts['theme'] ? 'loxia-wm-btn-dark' : 'loxia-wm-btn-green';

		return sprintf(
			'<a href="%1$s" target="_blank" rel="noopener noreferrer" class="loxia-wm-inline-btn %2$s">%3$s<span>%4$s</span></a>',
			esc_url( $url ),
			esc_attr( $theme_class ),
			wp_kses( $this->whatsapp_svg_icon(), $this->get_allowed_svg_tags() ),
			esc_html( $atts['text'] )
		);
	}

	/**
	 * Shortcode [loxia_whatsapp_lead_form] for any WordPress page/post (works without WooCommerce).
	 */
	public function render_lead_form_shortcode( $atts ) {
		wp_enqueue_style( 'loxia-wm-frontend' );
		wp_enqueue_script( 'loxia-wm-frontend' );

		$atts = shortcode_atts(
			array(
				'title'       => __( 'Get an instant reply on WhatsApp', 'loxia-ai-omnichannel-messaging' ),
				'button_text' => __( 'Continue on WhatsApp', 'loxia-ai-omnichannel-messaging' ),
				'consent'     => __( 'I agree to receive a WhatsApp / SMS reply regarding this request.', 'loxia-ai-omnichannel-messaging' ),
			),
			$atts,
			'loxia_whatsapp_lead_form'
		);

		$page_url = home_url( add_query_arg( array(), isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '/' ) );

		ob_start();
		?>
		<form class="loxia-wm-lead-form" data-loxia-lead-form="1">
			<input type="hidden" name="page_url" value="<?php echo esc_attr( $page_url ); ?>" />
			<div class="loxia-wm-lead-title"><?php echo esc_html( $atts['title'] ); ?></div>
			<div class="loxia-wm-lead-fields">
				<input type="text" name="lead_name" required placeholder="<?php echo esc_attr__( 'Your Name', 'loxia-ai-omnichannel-messaging' ); ?>" class="loxia-wm-lead-input" />
				<input type="tel" name="lead_phone" required placeholder="<?php echo esc_attr__( 'WhatsApp Number (+39...)', 'loxia-ai-omnichannel-messaging' ); ?>" class="loxia-wm-lead-input" />
				<textarea name="lead_note" rows="2" placeholder="<?php echo esc_attr__( 'How can we help?', 'loxia-ai-omnichannel-messaging' ); ?>" class="loxia-wm-lead-input"></textarea>
			</div>
			<label class="loxia-wm-lead-consent">
				<input type="checkbox" name="lead_optin" value="1" required checked />
				<span><?php echo esc_html( $atts['consent'] ); ?></span>
			</label>
			<button type="submit" class="loxia-wm-lead-submit">
				<?php echo wp_kses( $this->whatsapp_svg_icon(), $this->get_allowed_svg_tags() ); ?>
				<span><?php echo esc_html( $atts['button_text'] ); ?></span>
			</button>
			<div class="loxia-wm-lead-feedback" aria-live="polite"></div>
		</form>
		<?php
		return ob_get_clean();
	}

	public function ajax_submit_lead() {
		check_ajax_referer( 'loxia_wm_lead_nonce', 'nonce' );

		$name     = isset( $_POST['lead_name'] ) ? sanitize_text_field( wp_unslash( $_POST['lead_name'] ) ) : '';
		$phone    = isset( $_POST['lead_phone'] ) ? sanitize_text_field( wp_unslash( $_POST['lead_phone'] ) ) : '';
		$note     = isset( $_POST['lead_note'] ) ? sanitize_textarea_field( wp_unslash( $_POST['lead_note'] ) ) : '';
		$page_url = isset( $_POST['page_url'] ) ? esc_url_raw( wp_unslash( $_POST['page_url'] ) ) : '';
		$opt_in   = isset( $_POST['lead_optin'] ) ? absint( wp_unslash( $_POST['lead_optin'] ) ) : 0;

		if ( ! $opt_in ) {
			wp_send_json_error( array( 'message' => __( 'Please accept WhatsApp contact permission.', 'loxia-ai-omnichannel-messaging' ) ), 400 );
		}

		$digits = preg_replace( '/\D+/', '', $phone );
		if ( strlen( $digits ) < 7 ) {
			wp_send_json_error( array( 'message' => __( 'Please enter a valid WhatsApp phone number including country code.', 'loxia-ai-omnichannel-messaging' ) ), 400 );
		}

		global $wpdb;
		$table = $wpdb->prefix . 'loxia_wm_leads';

		$status       = 'CAPTURED';
		$channel_used = '';
		$message_id   = '';

		// Dispatch automated welcome message via Loxia AI if configured
		$api_key = get_option( 'loxia_wm_api_key', '' );
		if ( ! empty( $api_key ) ) {
			$template = get_option(
				'loxia_wm_lead_welcome_tpl',
				__( 'Hi {customer_name}! Thanks for contacting {site_name}. We received your request and our AI assistant is ready to help you right here on WhatsApp.', 'loxia-ai-omnichannel-messaging' )
			);
			$message = str_replace(
				array( '{customer_name}', '{site_name}', '{note}', '{page_url}' ),
				array( ! empty( $name ) ? $name : __( 'there', 'loxia-ai-omnichannel-messaging' ), get_bloginfo( 'name' ), $note, $page_url ),
				$template
			);

			$secret   = get_option( 'loxia_wm_secret_key', '' );
			$url      = Loxia_WM_Plugin::get_api_base_url() . '/api/wordpress/whatsapp-marketing/dispatch';
			$response = wp_remote_post(
				$url,
				array(
					'timeout' => 10,
					'headers' => array(
						'Content-Type'   => 'application/json',
						'X-Loxia-Secret' => $secret,
					),
					'body'    => wp_json_encode( array(
						'site_url'       => get_bloginfo( 'url' ),
						'secret_key'     => $secret,
						'event_type'     => 'WP_LEAD_WELCOME',
						'customer_name'  => $name,
						'customer_phone' => $phone,
						'message'        => trim( $message ),
						'channel_mode'   => get_option( 'loxia_wm_channel_mode', 'WHATSAPP_FIRST' ),
					) ),
				)
			);

			if ( ! is_wp_error( $response ) ) {
				$decoded = json_decode( wp_remote_retrieve_body( $response ), true );
				if ( is_array( $decoded ) && ! empty( $decoded['success'] ) ) {
					$channel_used = isset( $decoded['channel'] ) ? sanitize_text_field( $decoded['channel'] ) : 'WHATSAPP';
					$status       = ( 'SMS' === $channel_used ) ? 'SENT_SMS' : 'SENT_WHATSAPP';
					$message_id   = isset( $decoded['messageId'] ) ? sanitize_text_field( $decoded['messageId'] ) : '';
				}
			}
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$wpdb->insert(
			$table,
			array(
				'lead_name'    => $name,
				'lead_phone'   => $phone,
				'lead_note'    => $note,
				'page_url'     => $page_url,
				'opt_in'       => 1,
				'status'       => $status,
				'channel_used' => $channel_used,
				'message_id'   => $message_id,
				'created_at'   => current_time( 'mysql' ),
			),
			array( '%s', '%s', '%s', '%s', '%d', '%s', '%s', '%s', '%s' )
		);
		wp_cache_delete( 'dashboard_stats', 'loxia_wm' );

		$biz_phone = preg_replace( '/\D+/', '', (string) get_option( 'loxia_wm_whatsapp_number', '' ) );
		$wa_url    = ! empty( $biz_phone )
			? add_query_arg( array( 'text' => rawurlencode( trim( $note ? $note : __( 'Hi! I just submitted my request on your website.', 'loxia-ai-omnichannel-messaging' ) ) ) ), 'https://wa.me/' . $biz_phone )
			: '';

		wp_send_json_success( array(
			'message' => __( 'Thanks! Check your WhatsApp — we just sent you a confirmation.', 'loxia-ai-omnichannel-messaging' ),
			'waUrl'   => $wa_url,
		) );
	}
}
