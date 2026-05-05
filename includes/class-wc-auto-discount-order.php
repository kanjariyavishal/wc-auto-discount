<?php
/**
 * WC_Auto_Discount_Order
 *
 * Handles the full order lifecycle:
 *  - Saves discount meta when an order is created.
 *  - Displays discount details on the Thank You page.
 *  - Injects discount details into order confirmation emails.
 *  - Shows a formatted row in the admin order detail screen.
 */

defined( 'ABSPATH' ) || exit;

final class WC_Auto_Discount_Order {

    /** Meta key used to persist discount data on the order. */
    const META_KEY_AMOUNT  = '_wc_auto_discount_amount';
    const META_KEY_TYPE    = '_wc_auto_discount_type';
    const META_KEY_MESSAGE = '_wc_auto_discount_message';

    /** @var self|null */
    private static ?self $instance = null;

    // ─────────────────────────────────────────────────────────────────────────
    // Singleton
    // ─────────────────────────────────────────────────────────────────────────

    public static function instance(): self {
        if ( null === self::$instance ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        // ── Save discount data when the order is placed. ──────────────────
        add_action( 'woocommerce_checkout_create_order', [ $this, 'save_discount_to_order' ], 10, 2 );

        // ── Thank You page. ───────────────────────────────────────────────
        add_action( 'woocommerce_thankyou', [ $this, 'display_thankyou_notice' ], 10, 1 );

        // ── Order review block (checkout page). ───────────────────────────
        add_action( 'woocommerce_review_order_after_order_total', [ $this, 'display_checkout_review_notice' ] );

        // ── Admin order detail page. ──────────────────────────────────────
        add_action( 'woocommerce_admin_order_data_after_billing_address', [ $this, 'display_admin_order_meta' ], 10, 1 );

        // ── Order emails: add a line after the totals table. ──────────────
        add_action( 'woocommerce_email_after_order_table', [ $this, 'display_email_discount_info' ], 10, 4 );

        // ── Add a custom row to the order items table in emails & my-account. ──
        add_filter( 'woocommerce_get_order_item_totals', [ $this, 'add_discount_row_to_totals' ], 10, 3 );
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Save
    // ─────────────────────────────────────────────────────────────────────────

    /**
     * Hook: woocommerce_checkout_create_order
     *
     * Reads the fee that was added by WC_Auto_Discount_Cart and persists
     * the discount amount / type / message as order meta so it is available
     * even after the cart is cleared.
     *
     * @param WC_Order $order
     * @param array    $data  Checkout POST data.
     */
    public function save_discount_to_order( WC_Order $order, array $data ): void {
        $settings  = WC_Auto_Discount_Settings::instance();
        $subtotal  = (float) $order->get_subtotal();
        $discount  = $settings->calculate_discount( $subtotal );

        if ( $discount <= 0.0 ) {
            return;
        }

        $order->update_meta_data( self::META_KEY_AMOUNT,  $discount );
        $order->update_meta_data( self::META_KEY_TYPE,    $settings->get_type() );
        $order->update_meta_data( self::META_KEY_MESSAGE, $settings->build_message( $discount ) );
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Helpers
    // ─────────────────────────────────────────────────────────────────────────

    /**
     * Retrieve the saved discount amount for an order (or 0).
     *
     * @param WC_Order $order
     * @return float
     */
    private function get_order_discount( WC_Order $order ): float {
        return (float) $order->get_meta( self::META_KEY_AMOUNT, true );
    }

    /**
     * Retrieve the saved message, falling back to the settings-generated one.
     *
     * @param WC_Order $order
     * @return string
     */
    private function get_order_message( WC_Order $order ): string {
        $message = $order->get_meta( self::META_KEY_MESSAGE, true );
        if ( $message ) {
            return (string) $message;
        }

        $discount = $this->get_order_discount( $order );
        return $discount > 0.0
            ? WC_Auto_Discount_Settings::instance()->build_message( $discount )
            : '';
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Checkout review (live order-review section)
    // ─────────────────────────────────────────────────────────────────────────

    /**
     * Hook: woocommerce_review_order_after_order_total
     *
     * Renders a small notice below the totals table inside the checkout
     * order-review section (before the payment methods).
     */
    public function display_checkout_review_notice(): void {
        $settings = WC_Auto_Discount_Settings::instance();

        if ( ! $settings->is_enabled() || ! WC()->cart ) {
            return;
        }

        $subtotal = (float) WC()->cart->get_subtotal();
        $discount = $settings->calculate_discount( $subtotal );

        if ( $discount <= 0.0 ) {
            return;
        }

        $message = $settings->build_message( $discount );

        printf(
            '<tr class="wc-auto-discount-review-row"><td colspan="2"><small class="wc-auto-discount-notice">%s</small></td></tr>',
            wp_kses_post( $message )
        );
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Thank You page
    // ─────────────────────────────────────────────────────────────────────────

    /**
     * Hook: woocommerce_thankyou
     *
     * @param int $order_id
     */
    public function display_thankyou_notice( int $order_id ): void {
        $order    = wc_get_order( $order_id );
        $discount = $order ? $this->get_order_discount( $order ) : 0.0;

        if ( $discount <= 0.0 ) {
            return;
        }

        $message = $this->get_order_message( $order );

        printf(
            '<div class="woocommerce-message wc-auto-discount-thankyou">%s</div>',
            wp_kses_post( $message )
        );
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Admin order screen
    // ─────────────────────────────────────────────────────────────────────────

    /**
     * Hook: woocommerce_admin_order_data_after_billing_address
     *
     * Adds a meta box-style info block in the order admin screen.
     *
     * @param WC_Order $order
     */
    public function display_admin_order_meta( WC_Order $order ): void {
        $discount = $this->get_order_discount( $order );

        if ( $discount <= 0.0 ) {
            return;
        }

        $type    = $order->get_meta( self::META_KEY_TYPE, true );
        $message = $this->get_order_message( $order );

        echo '<div class="wc-auto-discount-admin-box" style="margin-top:12px;padding:8px 12px;background:#f8f9fa;border-left:4px solid #2271b1;">';
        echo '<strong>' . esc_html__( 'Auto Discount Applied', 'wc-auto-discount' ) . '</strong><br>';
        printf(
            '<span>%s: %s (%s)</span>',
            esc_html__( 'Discount', 'wc-auto-discount' ),
            wp_kses_post( wc_price( $discount ) ),
            esc_html( 'percentage' === $type
                ? __( 'Percentage', 'wc-auto-discount' )
                : __( 'Fixed Amount', 'wc-auto-discount' )
            )
        );

        if ( $message ) {
            echo '<br><em style="color:#666;font-size:12px;">' . wp_kses_post( $message ) . '</em>';
        }

        echo '</div>';
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Emails
    // ─────────────────────────────────────────────────────────────────────────

    /**
     * Hook: woocommerce_email_after_order_table
     *
     * Appends a discount summary line below the order items table in
     * WooCommerce-generated emails.
     *
     * @param WC_Order $order
     * @param bool     $sent_to_admin
     * @param bool     $plain_text
     * @param WC_Email $email
     */
    public function display_email_discount_info(
        WC_Order $order,
        bool     $sent_to_admin,
        bool     $plain_text,
        WC_Email $email
    ): void {
        $discount = $this->get_order_discount( $order );

        if ( $discount <= 0.0 ) {
            return;
        }

        $message = $this->get_order_message( $order );

        if ( $plain_text ) {
            // Plain-text emails.
            echo "\n" . wp_strip_all_tags( $message ) . "\n";
        } else {
            // HTML emails.
            printf(
                '<p style="margin:12px 0;padding:8px 12px;background:#f0fdf4;border-left:4px solid #22c55e;font-size:14px;">%s</p>',
                wp_kses_post( $message )
            );
        }
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Order totals row (My Account, emails totals table)
    // ─────────────────────────────────────────────────────────────────────────

    /**
     * Filter: woocommerce_get_order_item_totals
     *
     * Inserts a discount row into the order-totals table displayed in
     * My Account → Orders and the HTML email totals block.
     *
     * @param array    $total_rows
     * @param WC_Order $order
     * @param bool     $tax_display
     * @return array
     */
    public function add_discount_row_to_totals(
        array    $total_rows,
        WC_Order $order,
        bool     $tax_display
    ): array {
        $discount = $this->get_order_discount( $order );

        if ( $discount <= 0.0 ) {
            return $total_rows;
        }

        // Insert before the 'total' row so the order is logical.
        $new_rows  = [];
        $inserted  = false;

        foreach ( $total_rows as $key => $row ) {
            if ( 'order_total' === $key && ! $inserted ) {
                $new_rows['wc_auto_discount'] = [
                    'label' => __( 'Auto Discount:', 'wc-auto-discount' ),
                    'value' => '-' . wc_price( $discount, [ 'currency' => $order->get_currency() ] ),
                ];
                $inserted = true;
            }
            $new_rows[ $key ] = $row;
        }

        // Fallback: append if 'order_total' key was not found.
        if ( ! $inserted ) {
            $new_rows['wc_auto_discount'] = [
                'label' => __( 'Auto Discount:', 'wc-auto-discount' ),
                'value' => '-' . wc_price( $discount, [ 'currency' => $order->get_currency() ] ),
            ];
        }

        return $new_rows;
    }
}
