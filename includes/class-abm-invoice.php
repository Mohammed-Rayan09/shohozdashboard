<?php
defined( 'ABSPATH' ) || exit;

/** Printable invoice page at /business/invoice/<order id>/ (login + abm_view_orders). Uses browser print / Save as PDF. */
final class ABM_Invoice {

	public static function money( float $amount, string $currency ): string {
		return html_entity_decode( wp_strip_all_tags( wc_price( $amount, array( 'currency' => $currency ) ) ), ENT_QUOTES, 'UTF-8' );
	}

	public static function date( int $ts ): string {
		return $ts ? wp_date( 'd-m-Y, h:i A', $ts ) : '';
	}

	/** Seller address from the WooCommerce store settings. */
	public static function store_lines(): array {
		$c = WC()->countries;
		if ( ! $c ) {
			return array();
		}
		$city  = trim( $c->get_base_city() . ' ' . $c->get_base_postcode() );
		$names = $c->get_countries();
		$code  = $c->get_base_country();
		return array_values( array_filter( array( $c->get_base_address(), $c->get_base_address_2(), $city, $names[ $code ] ?? $code ) ) );
	}

	/** Never returns: prints the page (or a not-found message) and exits. */
	public static function render( string $raw_id ): void {
		$id    = ctype_digit( $raw_id ) ? (int) $raw_id : 0;
		$order = $id ? ABM_Orders::order_for_invoice( $id ) : new WP_Error( 'abm_order_not_found', 'Order not found.' );
		if ( is_wp_error( $order ) ) {
			ABM_Auth::message( __( 'Order not found.', 'shohozdashboard' ), __( 'Back to orders', 'shohozdashboard' ), ABM_Access::dashboard_url( 'orders/' ), 404 );
		}
		$abm = array(
			'o'        => ABM_Orders::detail( $order ),
			'statuses' => ABM_Orders::statuses(),
			'store'    => self::store_lines(),
			'lang'     => ABM_I18n::html_lang(),
		);
		ABM_Router::send_headers( 200 );
		include ABM_PATH . 'templates/invoice.php';
		exit;
	}
}
