<?php
/*
 * Plugin Name: WooCommerce Auto Discount
 * Description: Automatically applies cart discounts based on configurable admin settings.
 * Version:     1.2.3
 * Author:      Vishal Kanjariya
 * Text Domain: wc-auto-discount
 * Domain Path: /languages
 * Requires at least: 5.8
 * Requires PHP: 7.4
 * WC requires at least: 6.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'WC_AUTO_DISCOUNT_VERSION', '1.2.3' );
define( 'WC_AUTO_DISCOUNT_FILE',    __FILE__ );
define( 'WC_AUTO_DISCOUNT_DIR',     plugin_dir_path( __FILE__ ) );

add_action( 'plugins_loaded', function () {

	if ( ! class_exists( 'WooCommerce' ) ) {
		add_action( 'admin_notices', function () {
			printf(
				'<div class="notice notice-error"><p>%s</p></div>',
				esc_html__( 'WooCommerce Auto Discount requires WooCommerce to be active.', 'wc-auto-discount' )
			);
		} );
		return;
	}

	require_once WC_AUTO_DISCOUNT_DIR . 'includes/class-wc-auto-discount-settings.php';
	require_once WC_AUTO_DISCOUNT_DIR . 'includes/class-wc-auto-discount-cart.php';
	require_once WC_AUTO_DISCOUNT_DIR . 'includes/class-wc-auto-discount-order.php';

	WC_Auto_Discount_Settings::instance();
	WC_Auto_Discount_Cart::instance();
	WC_Auto_Discount_Order::instance();
} );
