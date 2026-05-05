<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WC_Auto_Discount_Settings {

	const OPTION_KEY = 'wc_auto_discount_settings';
	const SECTION_ID = 'wc_auto_discount';

	private static $instance = null;

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_filter( 'woocommerce_get_sections_general',  array( $this, 'add_section' ) );
		add_filter( 'woocommerce_get_settings_general',  array( $this, 'add_fields' ), 10, 2 );
		add_action( 'woocommerce_settings_save_general', array( $this, 'save_fields' ) );
	}

	public function add_section( $sections ) {
		$sections[ self::SECTION_ID ] = __( 'Auto Discount', 'wc-auto-discount' );
		return $sections;
	}

	public function add_fields( $settings, $current_section ) {
		if ( self::SECTION_ID !== $current_section ) {
			return $settings;
		}
		return $this->get_field_definitions();
	}

	public function save_fields() {
		global $current_section;
		if ( self::SECTION_ID !== $current_section ) {
			return;
		}
		woocommerce_update_options( $this->get_field_definitions() );
	}

	private function get_field_definitions() {
		return array(
			array(
				'title' => __( 'Auto Discount Settings', 'wc-auto-discount' ),
				'type'  => 'title',
				'desc'  => __( 'Configure automatic cart discounts applied at checkout.', 'wc-auto-discount' ),
				'id'    => 'wc_auto_discount_section_start',
			),
			array(
				'title'   => __( 'Enable Auto Discount', 'wc-auto-discount' ),
				'type'    => 'checkbox',
				'desc'    => __( 'Enable or disable the automatic discount feature.', 'wc-auto-discount' ),
				'id'      => 'wc_auto_discount_enabled',
				'default' => 'no',
			),
			array(
				'title'             => __( 'Minimum Cart Amount', 'wc-auto-discount' ),
				'type'              => 'number',
				'desc'              => __( 'Discount applies only when cart subtotal reaches this amount.', 'wc-auto-discount' ),
				'id'                => 'wc_auto_discount_min_amount',
				'default'           => '0',
				'custom_attributes' => array( 'min' => '0', 'step' => '0.01' ),
				'css'               => 'width:100px;',
			),
			array(
				'title'   => __( 'Discount Type', 'wc-auto-discount' ),
				'type'    => 'select',
				'desc'    => __( 'Percentage or fixed amount.', 'wc-auto-discount' ),
				'id'      => 'wc_auto_discount_type',
				'default' => 'percentage',
				'options' => array(
					'percentage' => __( 'Percentage (%)', 'wc-auto-discount' ),
					'fixed'      => __( 'Fixed Amount',   'wc-auto-discount' ),
				),
				'css' => 'width:200px;',
			),
			array(
				'title'             => __( 'Discount Value', 'wc-auto-discount' ),
				'type'              => 'number',
				'desc'              => __( 'For percentage, enter a value between 0–100.', 'wc-auto-discount' ),
				'id'                => 'wc_auto_discount_value',
				'default'           => '0',
				'custom_attributes' => array( 'min' => '0', 'step' => '0.01' ),
				'css'               => 'width:100px;',
			),
			array(
				'title'   => __( 'Discount Message', 'wc-auto-discount' ),
				'type'    => 'textarea',
				'desc'    => sprintf(
					__( 'Message shown on cart/checkout. Use %1$s for threshold and %2$s for discount amount.', 'wc-auto-discount' ),
					'<code>{{Minimum Cart Amount}}</code>',
					'<code>{{Discount Value}}</code>'
				),
				'id'      => 'wc_auto_discount_message',
				'default' => '',
				'css'     => 'width:100%; height:80px;',
			),
			array(
				'type' => 'sectionend',
				'id'   => 'wc_auto_discount_section_end',
			),
		);
	}

	public function is_enabled() {
		return 'yes' === get_option( 'wc_auto_discount_enabled', 'no' );
	}

	public function get_min_amount() {
		return (float) get_option( 'wc_auto_discount_min_amount', 0 );
	}

	public function get_type() {
		$type = get_option( 'wc_auto_discount_type', 'percentage' );
		return in_array( $type, array( 'percentage', 'fixed' ), true ) ? $type : 'percentage';
	}

	public function get_value() {
		return (float) get_option( 'wc_auto_discount_value', 0 );
	}

	public function get_message_template() {
		return (string) get_option( 'wc_auto_discount_message', '' );
	}

	public function calculate_discount( $subtotal ) {
		if ( ! $this->is_enabled() ) {
			return 0.0;
		}

		$min = $this->get_min_amount();
		if ( $subtotal < $min ) {
			return 0.0;
		}

		$value = $this->get_value();

		if ( 'percentage' === $this->get_type() ) {
			$discount = round( $subtotal * ( $value / 100 ), 2 );
		} else {
			$discount = min( round( $value, 2 ), $subtotal );
		}

		return max( 0.0, $discount );
	}

	public function build_message( $discount_amount ) {
		$template = $this->get_message_template();

		if ( '' === $template ) {
			$template = sprintf(
				__( 'Auto discount applied! You saved %2$s on orders over %1$s.', 'wc-auto-discount' ),
				'{{Minimum Cart Amount}}',
				'{{Discount Value}}'
			);
		}

		$formatted_min = wc_price( $this->get_min_amount() );

		if ( 'percentage' === $this->get_type() ) {
			$formatted_discount = wc_price( $discount_amount ) . ' (' . number_format_i18n( $this->get_value(), 2 ) . '%)';
		} else {
			$formatted_discount = wc_price( $discount_amount );
		}

		return str_replace(
			array( '{{Minimum Cart Amount}}', '{{Discount Value}}' ),
			array( $formatted_min, $formatted_discount ),
			$template
		);
	}
}
