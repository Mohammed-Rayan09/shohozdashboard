<?php
defined( 'ABSPATH' ) || exit;

/**
 * Overview data from WooCommerce CRUD APIs (HPOS-safe). Counts only: no money is summed or calculated.
 * Each block is included only if the user may view that module.
 */
final class ABM_Overview {

	const STATUSES = array( 'pending', 'processing', 'on-hold', 'completed', 'cancelled', 'refunded', 'failed' );
	const RECENT   = 8;

	public static function rest() {
		if ( ! ABM_Plugin::woocommerce_active() ) {
			return new WP_Error( 'abm_no_wc', 'WooCommerce is not active.', array( 'status' => 503 ) );
		}
		return new WP_REST_Response( self::data() );
	}

	private static function prefixed_statuses(): array {
		return array_map(
			static function ( $s ) {
				return 'wc-' . $s;
			},
			self::STATUSES
		);
	}

	public static function timezone_warning(): bool {
		return ABM_I18n::is_bangla() && in_array( wp_timezone_string(), array( 'UTC', '+00:00', 'UTC+0', 'Etc/UTC' ), true );
	}

	public static function data(): array {
		$out = array(
			'generated_at'     => time(),
			'timezone_warning' => self::timezone_warning(),
		);

		if ( ABM_Access::can( 'view', 'orders' ) ) {
			$out['orders'] = self::orders_block();
		}
		if ( ABM_Access::can( 'view', 'products' ) ) {
			$out['products'] = self::products_block();
		}
		if ( ABM_Access::can( 'view', 'customers' ) ) {
			$counts            = count_users();
			$out['customers'] = array( 'registered' => (int) ( $counts['avail_roles']['customer'] ?? 0 ) );
		}
		return $out;
	}

	private static function orders_block(): array {
		$status_counts = array();
		foreach ( self::STATUSES as $status ) {
			$status_counts[ $status ] = (int) wc_orders_count( $status );
		}

		$start = ( new DateTimeImmutable( 'today', wp_timezone() ) )->getTimestamp();
		$today = wc_get_orders(
			array(
				'limit'        => 1,
				'paginate'     => true,
				'return'       => 'ids',
				'type'         => 'shop_order', // Excludes refund records, which WooCommerce stores as orders too.
				'status'       => self::prefixed_statuses(),
				'date_created' => '>=' . $start,
			)
		);

		$recent = array();
		$orders = wc_get_orders(
			array(
				'limit'   => self::RECENT,
				'orderby' => 'date',
				'order'   => 'DESC',
				'type'    => 'shop_order',
				'status'  => self::prefixed_statuses(),
			)
		);
		foreach ( $orders as $order ) {
			if ( ! $order instanceof WC_Order ) {
				continue;
			}
			$name = trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() );
			if ( '' === $name ) {
				$name = trim( $order->get_billing_company() );
			}
			$created  = $order->get_date_created();
			$recent[] = array(
				'id'       => $order->get_id(),
				'number'   => (string) $order->get_order_number(),
				'status'   => $order->get_status(),
				'customer' => $name,
				'created'  => $created ? $created->getTimestamp() : 0,
				'total'    => (float) $order->get_total(), // Displayed as stored; never summed.
			);
		}

		return array(
			'today'         => (int) $today->total,
			'status_counts' => $status_counts,
			'recent'        => $recent,
		);
	}

	private static function products_block(): array {
		$base      = array(
			'limit'    => 1,
			'paginate' => true,
			'return'   => 'ids',
			'status'   => 'publish',
		);
		$published = wc_get_products( $base );
		$oos       = wc_get_products( $base + array( 'stock_status' => 'outofstock' ) );
		return array(
			'published'    => (int) $published->total,
			'out_of_stock' => (int) $oos->total,
		);
	}
}
