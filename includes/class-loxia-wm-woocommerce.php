<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Loxia_WM_WooCommerce {

	public function __construct() {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return;
		}

		// Checkout capture JS & AJAX
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_checkout_script' ) );
		add_action( 'wp_ajax_loxia_wm_capture_checkout', array( $this, 'ajax_capture_checkout' ) );
		add_action( 'wp_ajax_nopriv_loxia_wm_capture_checkout', array( $this, 'ajax_capture_checkout' ) );

		// Explicit opt-in checkbox on WooCommerce checkout
		add_action( 'woocommerce_review_order_before_submit', array( $this, 'render_checkout_optin_checkbox' ), 15 );
		add_action( 'woocommerce_checkout_create_order', array( $this, 'save_checkout_optin_meta' ), 20, 2 );

		// Cart recovery restore link (?loxia_recover=TOKEN)
		add_action( 'template_redirect', array( $this, 'handle_recovery_link' ) );

		// Mark recovered when order completes / is processed
		add_action( 'woocommerce_checkout_order_processed', array( $this, 'handle_order_created' ), 20, 3 );
		add_action( 'woocommerce_store_api_checkout_order_processed', array( $this, 'handle_store_api_order_created' ), 20, 1 );

		// Order status notifications (WhatsApp & SMS)
		add_action( 'woocommerce_order_status_changed', array( $this, 'handle_order_status_changed' ), 20, 4 );

		// Cron abandoned cart processor
		add_action( 'loxia_wm_cron_dispatch', array( $this, 'process_abandoned_carts' ) );
	}

	private function get_table_name() {
		global $wpdb;
		return $wpdb->prefix . 'loxia_wm_carts';
	}

	public function enqueue_checkout_script() {
		if ( ! function_exists( 'is_checkout' ) || ! is_checkout() || is_order_received_page() ) {
			return;
		}
		if ( 'yes' !== get_option( 'loxia_wm_cart_recovery_enabled', 'yes' ) ) {
			return;
		}

		wp_enqueue_script(
			'loxia-wm-checkout',
			LOXIA_WM_PLUGIN_URL . 'assets/js/loxia-wm-checkout.js',
			array( 'jquery' ),
			LOXIA_WM_VERSION,
			true
		);

		wp_localize_script(
			'loxia-wm-checkout',
			'loxiaWmCheckout',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'loxia_wm_capture_nonce' ),
			)
		);
	}

	public function render_checkout_optin_checkbox() {
		if ( 'yes' !== get_option( 'loxia_wm_optin_checkbox_enabled', 'yes' ) ) {
			return;
		}

		$label = get_option(
			'loxia_wm_optin_checkbox_label',
			__( 'Receive order updates and cart reminders on WhatsApp & SMS', 'loxia-ai-omnichannel-messaging' )
		);

		woocommerce_form_field(
			'loxia_wm_marketing_optin',
			array(
				'type'    => 'checkbox',
				'class'   => array( 'form-row', 'loxia-wm-optin-row' ),
				'label'   => esc_html( $label ),
				'default' => 1,
			),
			1
		);
	}

	public function save_checkout_optin_meta( $order, $data ) {
		if ( 'yes' !== get_option( 'loxia_wm_optin_checkbox_enabled', 'yes' ) ) {
			$order->update_meta_data( '_loxia_wm_optin', 'yes' );
			return;
		}
		$opted_in = isset( $_POST['loxia_wm_marketing_optin'] ) ? 'yes' : 'no'; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$order->update_meta_data( '_loxia_wm_optin', $opted_in );
	}

	private function get_or_create_session_key() {
		if ( function_exists( 'WC' ) && WC()->session ) {
			$cust_id = WC()->session->get_customer_id();
			if ( ! empty( $cust_id ) ) {
				return md5( 'loxia_wm_' . (string) $cust_id );
			}
		}
		if ( isset( $_COOKIE['loxia_wm_session'] ) ) {
			return sanitize_key( wp_unslash( $_COOKIE['loxia_wm_session'] ) );
		}
		$generated = wp_generate_password( 24, false, false );
		if ( ! headers_sent() ) {
			setcookie( 'loxia_wm_session', $generated, time() + DAY_IN_SECONDS * 7, COOKIEPATH ? COOKIEPATH : '/', COOKIE_DOMAIN, is_ssl(), true );
		}
		return $generated;
	}

	public function ajax_capture_checkout() {
		check_ajax_referer( 'loxia_wm_capture_nonce', 'nonce' );

		if ( 'yes' !== get_option( 'loxia_wm_cart_recovery_enabled', 'yes' ) ) {
			wp_send_json_success( array( 'skipped' => true ) );
		}

		if ( ! function_exists( 'WC' ) || ! WC()->cart || WC()->cart->is_empty() ) {
			wp_send_json_success( array( 'empty' => true ) );
		}

		$phone = isset( $_POST['phone'] ) ? sanitize_text_field( wp_unslash( $_POST['phone'] ) ) : '';
		$email = isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '';
		$name  = isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '';
		$optin = isset( $_POST['optin'] ) ? absint( wp_unslash( $_POST['optin'] ) ) : 1;

		$digits = preg_replace( '/\D+/', '', $phone );
		if ( strlen( $digits ) < 7 ) {
			wp_send_json_success( array( 'waiting_for_phone' => true ) );
		}

		$items = array();
		foreach ( WC()->cart->get_cart() as $cart_item ) {
			if ( ! isset( $cart_item['data'] ) || ! $cart_item['data'] instanceof WC_Product ) {
				continue;
			}
			$prod = $cart_item['data'];
			$items[] = array(
				'id'       => $prod->get_id(),
				'title'    => $prod->get_name(),
				'quantity' => absint( $cart_item['quantity'] ),
				'price'    => (float) $prod->get_price(),
			);
		}

		$cart_total  = (float) WC()->cart->get_total( 'edit' );
		$currency    = get_woocommerce_currency();
		$session_key = $this->get_or_create_session_key();
		$now         = current_time( 'mysql' );

		global $wpdb;
		$table = $this->get_table_name();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$existing = $wpdb->get_row(
			$wpdb->prepare( 'SELECT id, recovery_token, status FROM %i WHERE session_key = %s LIMIT 1', $table, $session_key )
		);

		$token = ( $existing && ! empty( $existing->recovery_token ) )
			? $existing->recovery_token
			: wp_generate_password( 28, false, false );

		if ( $existing ) {
			if ( 'RECOVERED' === $existing->status ) {
				$token = wp_generate_password( 28, false, false );
			}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->update(
				$table,
				array(
					'customer_name'  => $name,
					'customer_email' => $email,
					'customer_phone' => $phone,
					'cart_contents'  => wp_json_encode( $items ),
					'cart_total'     => $cart_total,
					'currency'       => $currency,
					'recovery_token' => $token,
					'opt_in'         => $optin ? 1 : 0,
					'status'         => 'PENDING',
					'updated_at'     => $now,
				),
				array( 'id' => absint( $existing->id ) ),
				array( '%s', '%s', '%s', '%s', '%f', '%s', '%s', '%d', '%s', '%s' ),
				array( '%d' )
			);
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->insert(
				$table,
				array(
					'session_key'    => $session_key,
					'customer_name'  => $name,
					'customer_email' => $email,
					'customer_phone' => $phone,
					'cart_contents'  => wp_json_encode( $items ),
					'cart_total'     => $cart_total,
					'currency'       => $currency,
					'recovery_token' => $token,
					'opt_in'         => $optin ? 1 : 0,
					'status'         => 'PENDING',
					'created_at'     => $now,
					'updated_at'     => $now,
				),
				array( '%s', '%s', '%s', '%s', '%s', '%f', '%s', '%s', '%d', '%s', '%s', '%s' )
			);
		}

		wp_cache_delete( 'dashboard_stats', 'loxia_wm' );

		wp_send_json_success( array( 'captured' => true ) );
	}

	public function handle_recovery_link() {
		if ( ! isset( $_GET['loxia_recover'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}
		if ( ! function_exists( 'WC' ) || ! WC()->cart ) {
			return;
		}

		$token = sanitize_text_field( wp_unslash( $_GET['loxia_recover'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( empty( $token ) ) {
			return;
		}

		global $wpdb;
		$table = $this->get_table_name();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$row   = $wpdb->get_row(
			$wpdb->prepare( 'SELECT * FROM %i WHERE recovery_token = %s LIMIT 1', $table, $token )
		);

		if ( ! $row || empty( $row->cart_contents ) ) {
			return;
		}

		$items = json_decode( $row->cart_contents, true );
		if ( is_array( $items ) && ! empty( $items ) ) {
			WC()->cart->empty_cart();
			foreach ( $items as $item ) {
				$pid = isset( $item['id'] ) ? absint( $item['id'] ) : 0;
				$qty = isset( $item['quantity'] ) ? max( 1, absint( $item['quantity'] ) ) : 1;
				if ( $pid > 0 ) {
					WC()->cart->add_to_cart( $pid, $qty );
				}
			}

			$coupon = sanitize_text_field( get_option( 'loxia_wm_cart_coupon_code', '' ) );
			if ( ! empty( $coupon ) && ! WC()->cart->has_discount( $coupon ) ) {
				WC()->cart->apply_coupon( $coupon );
			}
		}

		wp_safe_redirect( wc_get_checkout_url() );
		exit;
	}

	public function handle_order_created( $order_id, $posted_data, $order ) {
		if ( $order instanceof WC_Order ) {
			$this->mark_cart_recovered_for_order( $order );
		}
	}

	public function handle_store_api_order_created( $order ) {
		if ( $order instanceof WC_Order ) {
			$this->mark_cart_recovered_for_order( $order );
		}
	}

	private function mark_cart_recovered_for_order( WC_Order $order ) {
		global $wpdb;
		$table = $this->get_table_name();
		$phone = $order->get_billing_phone();
		$email = $order->get_billing_email();
		$total = (float) $order->get_total();

		$row = null;
		if ( ! empty( $email ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$row = $wpdb->get_row(
				$wpdb->prepare(
					"SELECT * FROM %i WHERE customer_email = %s AND status != 'RECOVERED' ORDER BY updated_at DESC LIMIT 1",
					$table,
					$email
				)
			);
		}
		if ( ! $row && ! empty( $phone ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$row = $wpdb->get_row(
				$wpdb->prepare(
					"SELECT * FROM %i WHERE customer_phone = %s AND status != 'RECOVERED' ORDER BY updated_at DESC LIMIT 1",
					$table,
					$phone
				)
			);
		}

		if ( ! $row ) {
			return;
		}

		$was_sent = in_array( $row->status, array( 'SENT_WHATSAPP', 'SENT_SMS' ), true );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->update(
			$table,
			array(
				'status'       => 'RECOVERED',
				'recovered_at' => current_time( 'mysql' ),
			),
			array( 'id' => absint( $row->id ) ),
			array( '%s', '%s' ),
			array( '%d' )
		);
		wp_cache_delete( 'dashboard_stats', 'loxia_wm' );

		if ( $was_sent ) {
			$this->post_to_loxia( array(
				'event_type'       => 'ORDER_RECOVERED',
				'checkout_id'      => $row->recovery_token,
				'recovered_amount' => $total,
			) );
		}
	}

	public function process_abandoned_carts() {
		if ( 'yes' !== get_option( 'loxia_wm_cart_recovery_enabled', 'yes' ) ) {
			return;
		}
		if ( empty( get_option( 'loxia_wm_api_key', '' ) ) ) {
			return;
		}

		$delay_minutes = max( 5, absint( get_option( 'loxia_wm_cart_delay_minutes', 30 ) ) );
		$require_optin = ( 'yes' === get_option( 'loxia_wm_optin_checkbox_enabled', 'yes' ) );
		$cutoff        = gmdate( 'Y-m-d H:i:s', time() - ( $delay_minutes * 60 ) );
		$expiry_cutoff = gmdate( 'Y-m-d H:i:s', time() - ( 7 * DAY_IN_SECONDS ) );

		global $wpdb;
		$table = $this->get_table_name();

		// Expire old carts.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query(
			$wpdb->prepare(
				"UPDATE %i SET status = 'EXPIRED' WHERE status = 'PENDING' AND updated_at < %s",
				$table,
				$expiry_cutoff
			)
		);
		wp_cache_delete( 'dashboard_stats', 'loxia_wm' );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$pending = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM %i WHERE status = 'PENDING' AND updated_at <= %s ORDER BY updated_at ASC LIMIT 20",
				$table,
				$cutoff
			)
		);

		if ( empty( $pending ) ) {
			return;
		}

		$template = get_option(
			'loxia_wm_cart_template',
			__( "Hi {customer_name}! You left items in your cart on {shop_name}:\n\n{products}\n\nComplete your order in 1 click:\n{checkout_url}", 'loxia-ai-omnichannel-messaging' )
		);
		$coupon_code = sanitize_text_field( get_option( 'loxia_wm_cart_coupon_code', '' ) );

		foreach ( $pending as $row ) {
			if ( $require_optin && empty( $row->opt_in ) ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$wpdb->update(
					$table,
					array( 'status' => 'SKIPPED_NO_OPTIN' ),
					array( 'id' => absint( $row->id ) ),
					array( '%s' ),
					array( '%d' )
				);
				wp_cache_delete( 'dashboard_stats', 'loxia_wm' );
				continue;
			}

			$items = json_decode( (string) $row->cart_contents, true );
			$summary_parts = array();
			if ( is_array( $items ) ) {
				foreach ( array_slice( $items, 0, 3 ) as $it ) {
					$qty   = isset( $it['quantity'] ) ? absint( $it['quantity'] ) : 1;
					$title = isset( $it['title'] ) ? $it['title'] : 'Product';
					$summary_parts[] = $qty > 1 ? "{$title} (x{$qty})" : $title;
				}
			}
			$products_summary = ! empty( $summary_parts ) ? implode( ', ', $summary_parts ) : __( 'your selected items', 'loxia-ai-omnichannel-messaging' );

			$recovery_url = add_query_arg(
				array( 'loxia_recover' => $row->recovery_token ),
				wc_get_checkout_url()
			);

			$message = str_replace(
				array( '{customer_name}', '{shop_name}', '{products}', '{checkout_url}', '{discount_code}' ),
				array(
					! empty( $row->customer_name ) ? $row->customer_name : __( 'there', 'loxia-ai-omnichannel-messaging' ),
					get_bloginfo( 'name' ),
					$products_summary,
					$recovery_url,
					$coupon_code,
				),
				$template
			);

			$res = $this->post_to_loxia( array(
				'event_type'     => 'CART_RECOVERY',
				'checkout_id'    => $row->recovery_token,
				'customer_name'  => $row->customer_name,
				'customer_email' => $row->customer_email,
				'customer_phone' => $row->customer_phone,
				'line_items'     => is_array( $items ) ? $items : array(),
				'total_price'    => (float) $row->cart_total,
				'currency'       => $row->currency,
				'recovery_url'   => $recovery_url,
				'message'        => $message,
				'channel_mode'   => get_option( 'loxia_wm_channel_mode', 'WHATSAPP_FIRST' ),
			) );

			if ( ! empty( $res['success'] ) ) {
				$channel = isset( $res['channel'] ) ? sanitize_text_field( $res['channel'] ) : 'WHATSAPP';
				$status  = ( 'SMS' === $channel ) ? 'SENT_SMS' : 'SENT_WHATSAPP';
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$wpdb->update(
					$table,
					array(
						'status'        => $status,
						'channel_used'  => $channel,
						'message_id'    => isset( $res['messageId'] ) ? sanitize_text_field( $res['messageId'] ) : '',
						'sent_at'       => current_time( 'mysql' ),
						'error_message' => '',
					),
					array( 'id' => absint( $row->id ) ),
					array( '%s', '%s', '%s', '%s', '%s' ),
					array( '%d' )
				);
			} else {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$wpdb->update(
					$table,
					array(
						'status'        => 'FAILED',
						'error_message' => isset( $res['error'] ) ? sanitize_text_field( $res['error'] ) : 'Dispatch failed',
					),
					array( 'id' => absint( $row->id ) ),
					array( '%s', '%s' ),
					array( '%d' )
				);
			}
			wp_cache_delete( 'dashboard_stats', 'loxia_wm' );
		}
	}

	public function handle_order_status_changed( $order_id, $old_status, $new_status, $order ) {
		if ( ! $order instanceof WC_Order ) {
			$order = wc_get_order( $order_id );
		}
		if ( ! $order ) {
			return;
		}
		if ( empty( get_option( 'loxia_wm_api_key', '' ) ) ) {
			return;
		}

		// Respect customer opt-in if checkbox is enabled
		if ( 'yes' === get_option( 'loxia_wm_optin_checkbox_enabled', 'yes' ) ) {
			if ( 'no' === $order->get_meta( '_loxia_wm_optin' ) ) {
				return;
			}
		}

		$option_map = array(
			'processing' => array(
				'toggle'   => 'loxia_wm_notify_processing',
				'template' => 'loxia_wm_tpl_processing',
				'default'  => __( 'Hi {customer_name}, thanks for your order #{order_id} ({order_total}) on {shop_name}! We are preparing it now.', 'loxia-ai-omnichannel-messaging' ),
			),
			'completed'  => array(
				'toggle'   => 'loxia_wm_notify_completed',
				'template' => 'loxia_wm_tpl_completed',
				'default'  => __( 'Great news {customer_name}! Your order #{order_id} on {shop_name} has been completed/shipped.', 'loxia-ai-omnichannel-messaging' ),
			),
			'on-hold'    => array(
				'toggle'   => 'loxia_wm_notify_on_hold',
				'template' => 'loxia_wm_tpl_on_hold',
				'default'  => __( 'Hi {customer_name}, your order #{order_id} on {shop_name} is currently on hold awaiting payment.', 'loxia-ai-omnichannel-messaging' ),
			),
			'cancelled'  => array(
				'toggle'   => 'loxia_wm_notify_cancelled',
				'template' => 'loxia_wm_tpl_cancelled',
				'default'  => __( 'Hi {customer_name}, your order #{order_id} on {shop_name} has been cancelled. Reply here if you need help!', 'loxia-ai-omnichannel-messaging' ),
			),
		);

		if ( ! isset( $option_map[ $new_status ] ) ) {
			return;
		}

		$cfg = $option_map[ $new_status ];
		if ( 'yes' !== get_option( $cfg['toggle'], 'no' ) ) {
			return;
		}

		$phone = $order->get_billing_phone();
		if ( empty( $phone ) ) {
			return;
		}

		$template = get_option( $cfg['template'], $cfg['default'] );
		$message  = str_replace(
			array( '{customer_name}', '{order_id}', '{order_total}', '{order_status}', '{shop_name}' ),
			array(
				$order->get_billing_first_name(),
				$order->get_order_number(),
				wp_strip_all_tags( $order->get_formatted_order_total() ),
				wc_get_order_status_name( $new_status ),
				get_bloginfo( 'name' ),
			),
			$template
		);

		$this->post_to_loxia( array(
			'event_type'     => 'ORDER_STATUS',
			'order_id'       => $order->get_order_number(),
			'order_status'   => $new_status,
			'customer_phone' => $phone,
			'message'        => $message,
			'channel_mode'   => get_option( 'loxia_wm_channel_mode', 'WHATSAPP_FIRST' ),
		) );
	}

	private function post_to_loxia( array $payload ) {
		$url    = Loxia_WM_Plugin::get_api_base_url() . '/api/wordpress/whatsapp-marketing/dispatch';
		$secret = get_option( 'loxia_wm_secret_key', '' );

		$payload['site_url']   = get_bloginfo( 'url' );
		$payload['secret_key'] = $secret;

		$response = wp_remote_post(
			$url,
			array(
				'timeout' => 10,
				'headers' => array(
					'Content-Type'   => 'application/json',
					'X-Loxia-Secret' => $secret,
				),
				'body'    => wp_json_encode( $payload ),
			)
		);

		if ( is_wp_error( $response ) ) {
			return array( 'success' => false, 'error' => $response->get_error_message() );
		}

		$decoded = json_decode( wp_remote_retrieve_body( $response ), true );
		return is_array( $decoded ) ? $decoded : array( 'success' => false, 'error' => 'Invalid server response' );
	}
}
