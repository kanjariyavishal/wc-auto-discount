<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WC_Auto_Discount_Cart {

	private static $instance = null;
	private $notice_rendered = false;

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( 'woocommerce_cart_calculate_fees',      array( $this, 'apply_discount_fee' ) );
		add_action( 'woocommerce_before_cart',              array( $this, 'render_cart_notice' ) );
		add_action( 'woocommerce_before_cart_table',        array( $this, 'render_cart_notice' ) );
		add_action( 'woocommerce_before_checkout_form',     array( $this, 'render_cart_notice' ) );
		add_action( 'woocommerce_checkout_before_customer_details', array( $this, 'render_cart_notice' ) );
		add_action( 'wp_footer',                            array( $this, 'footer_notice_fallback' ) );
	}

	public function apply_discount_fee( $cart ) {
		if ( is_admin() && ! wp_doing_ajax() ) {
			return;
		}

		$settings = WC_Auto_Discount_Settings::instance();

		if ( ! $settings->is_enabled() ) {
			return;
		}

		$subtotal = (float) $cart->get_subtotal();
		$discount = $settings->calculate_discount( $subtotal );

		if ( $discount <= 0 ) {
			return;
		}

		$cart->add_fee( __( 'Auto Discount', 'wc-auto-discount' ), -$discount, false );
	}

	public function render_cart_notice() {
		if ( $this->notice_rendered ) {
			return;
		}

		$settings = WC_Auto_Discount_Settings::instance();

		if ( ! $settings->is_enabled() || ! WC()->cart ) {
			return;
		}

		$subtotal = (float) WC()->cart->get_subtotal();
		$discount = $settings->calculate_discount( $subtotal );

		if ( $discount > 0 ) {
			$message = $settings->build_message( $discount );
			printf(
				'<div class="woocommerce-message wc-auto-discount-notice" role="alert">%s</div>',
				wp_kses_post( $message )
			);
			$this->notice_rendered = true;
		} else {
			$min = $settings->get_min_amount();
			if ( $min > 0 && $subtotal < $min ) {
				printf(
					'<div class="woocommerce-info wc-auto-discount-nudge" role="status">%s</div>',
					wp_kses_post( sprintf(
						__( 'Add %s more to your cart to unlock an automatic discount!', 'wc-auto-discount' ),
						wc_price( $min - $subtotal )
					) )
				);
				$this->notice_rendered = true;
			}
		}
	}

	// Astra and some other themes suppress the standard WC notices wrapper.
	// This fallback injects the message via JS into whatever container is available.
	public function footer_notice_fallback() {
		if ( ! is_cart() && ! is_checkout() ) {
			return;
		}

		$settings = WC_Auto_Discount_Settings::instance();

		if ( ! $settings->is_enabled() || ! WC()->cart ) {
			return;
		}

		$subtotal = (float) WC()->cart->get_subtotal();
		$discount = $settings->calculate_discount( $subtotal );

		if ( $discount <= 0 ) {
			$min = $settings->get_min_amount();
			if ( $min > 0 && $subtotal < $min ) {
				$msg  = sprintf(
					__( 'Add %s more to your cart to unlock an automatic discount!', 'wc-auto-discount' ),
					wc_price( $min - $subtotal )
				);
				$type = 'woocommerce-info';
			} else {
				return;
			}
		} else {
			$msg  = $settings->build_message( $discount );
			$type = 'woocommerce-message';
		}
		?>
		<script>
		( function() {
			function injectNotice() {
				if ( document.querySelector( '.wc-auto-discount-notice, .wc-auto-discount-nudge' ) ) {
					return;
				}

				var div = document.createElement( 'div' );
				div.className = '<?php echo esc_js( $type ); ?> wc-auto-discount-notice';
				div.setAttribute( 'role', 'alert' );
				div.innerHTML = <?php echo wp_json_encode( $msg ); ?>;

				var targets = [
					document.querySelector( '.woocommerce-notices-wrapper' ),
					document.querySelector( '.woocommerce' ),
					document.querySelector( 'main .entry-content' ),
					document.querySelector( 'main' ),
					document.querySelector( '#main' ),
					document.querySelector( '.site-main' ),
					document.body
				];

				for ( var i = 0; i < targets.length; i++ ) {
					if ( targets[ i ] ) {
						targets[ i ].insertBefore( div, targets[ i ].firstChild );
						break;
					}
				}
			}

			if ( document.readyState === 'loading' ) {
				document.addEventListener( 'DOMContentLoaded', injectNotice );
			} else {
				injectNotice();
			}
		} )();
		</script>
		<?php
	}
}
