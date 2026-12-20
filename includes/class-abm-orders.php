<?php
defined( 'ABSPATH' ) || exit;

/**
 * Orders module backend. WooCommerce CRUD only (wc_get_orders, wc_get_order, WC_Order methods, order notes),
 * so it works with HPOS on or off. Money is shown exactly as WooCommerce stores it; nothing is recalculated here.
 */
final class ABM_Orders {

	const PER_PAGE     = 20;
	const MAX_PER_PAGE = 100;
	const MAX_SEARCH   = 1000;

	/** slug => label for every real order status (custom statuses included, drafts excluded). */
	public static function statuses(): array {
		$known = ABM_UI::status_labels();
		$out   = array();
		foreach ( wc_get_order_statuses() as $key => $label ) {
			$slug = 0 === strpos( $key, 'wc-' ) ? substr( $key, 3 ) : $key;
			if ( 'checkout-draft' === $slug ) {
				continue;
			}
			$out[ $slug ] = isset( $known[ $slug ] ) ? $known[ $slug ] : wp_strip_all_tags( $label );
		}
		return $out;
	}

	private static function prefixed( array $slugs ): array {
		return array_map(
			static function ( $s ) {
				return 'wc-' . $s;
			},
			$slugs
		);
	}

	/** Statuses that may be chosen in the dashboard (refunds must go through WooCommerce refunds). */
	public static function settable_statuses(): array {
		$all = self::statuses();
		unset( $all['refunded'] );
		return $all;
	}

	/* ---------- list ---------- */

	public static function validate_date( $value ): bool {
		if ( '' === $value || null === $value ) {
			return true;
		}
		return is_string( $value ) && (bool) preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m ) && checkdate( (int) $m[2], (int) $m[3], (int) $m[1] );
	}

	private static function day_ts( string $date, bool $end ): int {
		return ( new DateTimeImmutable( $date . ( $end ? ' 23:59:59' : ' 00:00:00' ), wp_timezone() ) )->getTimestamp();
	}

	private static function hpos(): bool {
		return class_exists( '\Automattic\WooCommerce\Utilities\OrderUtil' ) && \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();
	}

	/**
	 * Legacy (posts) storage only: ids matching the term. With HPOS the term is passed to wc_get_orders( 's' ) instead,
	 * because the HPOS search_orders() helper silently returns at most "posts per page" (10) ids.
	 */
	private static function search_ids_legacy( string $term ): array {
		$ids = array();
		if ( ctype_digit( $term ) ) {
			$ids[] = (int) $term; // Order id / number.
		}
		try {
			$found = WC_Data_Store::load( 'order' )->search_orders( $term );
			$ids   = array_merge( $ids, array_map( 'intval', (array) $found ) );
		} catch ( Throwable $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement
			// A failing search must not break the list; it simply finds nothing extra.
		}
		return array_slice( array_values( array_unique( array_filter( $ids ) ) ), 0, self::MAX_SEARCH );
	}

	public static function rest_list( WP_REST_Request $r ) {
		$page     = max( 1, (int) $r['page'] );
		$per_page = min( self::MAX_PER_PAGE, max( 1, (int) $r['per_page'] ) );
		$status   = (string) $r['status'];
		$statuses = self::statuses();

		$args = array(
			'type'     => 'shop_order',
			'limit'    => $per_page,
			'paged'    => $page,
			'paginate' => true,
			'orderby'  => 'date',
			'order'    => 'DESC',
			'status'   => ( '' === $status || 'all' === $status ) ? self::prefixed( array_keys( $statuses ) ) : array( 'wc-' . $status ),
		);

		$from = (string) $r['date_from'];
		$to   = (string) $r['date_to'];
		if ( '' !== $from && '' !== $to ) {
			$args['date_created'] = self::day_ts( $from, false ) . '...' . self::day_ts( $to, true );
		} elseif ( '' !== $from ) {
			$args['date_created'] = '>=' . self::day_ts( $from, false );
		} elseif ( '' !== $to ) {
			$args['date_created'] = '<=' . self::day_ts( $to, true );
		}
		if ( '' !== (string) $r['payment_method'] ) {
			$args['payment_method'] = (string) $r['payment_method'];
		}

		$term  = trim( ltrim( trim( (string) $r['search'] ), '#' ) );
		$empty = false;
		if ( '' !== $term ) {
			if ( self::hpos() ) {
				$args['s'] = $term;
			} else {
				$ids = self::search_ids_legacy( $term );
				if ( empty( $ids ) ) {
					$empty = true;
				} else {
					$args['post__in'] = $ids;
				}
			}
		}

		$items = array();
		$total = 0;
		$pages = 0;
		if ( ! $empty ) {
			$res   = wc_get_orders( $args );
			$total = (int) $res->total;
			$pages = (int) $res->max_num_pages;
			foreach ( $res->orders as $order ) {
				if ( $order instanceof WC_Order ) {
					$items[] = self::row( $order );
				}
			}
			if ( empty( $items ) && $page > 1 ) {
				// WooCommerce reports no total for a page past the end; ask for the first page so the client can jump back.
				$probe = wc_get_orders( array_merge( $args, array( 'paged' => 1, 'limit' => 1 ) ) );
				$total = (int) $probe->total;
				$pages = (int) ceil( $total / $per_page );
			}
		}

		return new WP_REST_Response(
			array(
				'items'       => $items,
				'total'       => $total,
				'total_pages' => $pages,
				'page'        => $page,
				'per_page'    => $per_page,
				'meta'        => self::meta(),
			)
		);
	}

	private static function meta(): array {
		$counts = array();
		$sum    = 0;
		foreach ( array_keys( self::statuses() ) as $slug ) {
			$counts[ $slug ] = (int) wc_orders_count( $slug );
			$sum            += $counts[ $slug ];
		}
		$counts = array_merge( array( 'all' => $sum ), $counts );

		$gateways = array();
		if ( function_exists( 'WC' ) && WC()->payment_gateways() ) {
			foreach ( WC()->payment_gateways()->payment_gateways() as $id => $gw ) {
				$gateways[] = array(
					'id'    => (string) $id,
					'title' => wp_strip_all_tags( (string) $gw->get_method_title() ),
				);
			}
		}
		return array(
			'counts'          => $counts,
			'payment_methods' => $gateways,
		);
	}

	private static function customer_name( WC_Order $o ): string {
		$name = trim( $o->get_billing_first_name() . ' ' . $o->get_billing_last_name() );
		return '' !== $name ? $name : trim( $o->get_billing_company() );
	}

	private static function row( WC_Order $o ): array {
		$created = $o->get_date_created();
		return array(
			'id'             => $o->get_id(),
			'number'         => (string) $o->get_order_number(),
			'status'         => $o->get_status(),
			'customer'       => self::customer_name( $o ),
			'phone'          => $o->get_billing_phone(),
			'created'        => $created ? $created->getTimestamp() : 0,
			'payment_method' => $o->get_payment_method(),
			'payment_title'  => wp_strip_all_tags( (string) $o->get_payment_method_title() ),
			'items'          => (int) $o->get_item_count(),
			'total'          => (float) $o->get_total(), // As stored by WooCommerce.
		);
	}

	/* ---------- detail ---------- */

	private static function get_order( $id ) {
		$order = wc_get_order( absint( $id ) );
		if ( ! $order instanceof WC_Order || 'shop_order' !== $order->get_type() ) {
			return new WP_Error( 'abm_order_not_found', 'Order not found.', array( 'status' => 404 ) );
		}
		return $order;
	}

	private static function address( WC_Order $o, string $type ): array {
		$get   = 'billing' === $type ? 'get_billing_' : 'get_shipping_';
		$line3 = trim( implode( ' ', array_filter( array( $o->{$get . 'city'}(), $o->{$get . 'state'}(), $o->{$get . 'postcode'}() ) ) ) );
		$code  = $o->{$get . 'country'}();
		$names = function_exists( 'WC' ) && WC()->countries ? WC()->countries->get_countries() : array();
		$lines = array_values( array_filter( array( $o->{$get . 'address_1'}(), $o->{$get . 'address_2'}(), $line3, $names[ $code ] ?? $code ) ) );
		return array(
			'name'    => trim( $o->{$get . 'first_name'}() . ' ' . $o->{$get . 'last_name'}() ),
			'company' => $o->{$get . 'company'}(),
			'lines'   => $lines,
			'phone'   => 'billing' === $type ? $o->get_billing_phone() : ( method_exists( $o, 'get_shipping_phone' ) ? $o->get_shipping_phone() : '' ),
			'email'   => 'billing' === $type ? $o->get_billing_email() : '',
		);
	}

	/** Full order data for the detail page and the invoice. */
	public static function detail( WC_Order $o ): array {
		$items = array();
		foreach ( $o->get_items( 'line_item' ) as $item ) {
			$product = $item->get_product();
			$meta    = array();
			foreach ( array_slice( $item->get_formatted_meta_data(), 0, 6 ) as $m ) {
				$meta[] = wp_strip_all_tags( $m->display_key ) . ': ' . wp_strip_all_tags( $m->display_value );
			}
			$items[] = array(
				'name'     => $item->get_name(),
				'sku'      => $product ? (string) $product->get_sku() : '',
				'qty'      => (float) $item->get_quantity(),
				'price'    => (float) $o->get_item_subtotal( $item, false, false ),
				'subtotal' => (float) $item->get_subtotal(),
				'total'    => (float) $item->get_total(),
				'meta'     => $meta,
			);
		}

		$shipping = array();
		foreach ( $o->get_shipping_methods() as $m ) {
			$shipping[] = $m->get_name();
		}

		$notes = array();
		foreach ( array_slice( (array) wc_get_order_notes( array( 'order_id' => $o->get_id(), 'order_by' => 'date_created', 'order' => 'DESC' ) ), 0, 50 ) as $n ) {
			$notes[] = array(
				'id'       => (int) $n->id,
				'content'  => wp_strip_all_tags( (string) $n->content ),
				'customer' => (bool) $n->customer_note,
				'by'       => (string) $n->added_by,
				'created'  => $n->date_created ? $n->date_created->getTimestamp() : 0,
			);
		}

		$created = $o->get_date_created();
		$paid    = $o->get_date_paid();
		return array(
			'id'            => $o->get_id(),
			'number'        => (string) $o->get_order_number(),
			'status'        => $o->get_status(),
			'created'       => $created ? $created->getTimestamp() : 0,
			'paid'          => $paid ? $paid->getTimestamp() : 0,
			'currency'      => html_entity_decode( get_woocommerce_currency_symbol( $o->get_currency() ), ENT_QUOTES, 'UTF-8' ),
			'currency_code' => $o->get_currency(),
			'payment_title' => wp_strip_all_tags( (string) $o->get_payment_method_title() ),
			'transaction'   => (string) $o->get_transaction_id(),
			'customer_note' => (string) $o->get_customer_note(),
			'billing'       => self::address( $o, 'billing' ),
			'shipping'      => self::address( $o, 'shipping' ),
			'shipping_via'  => $shipping,
			'coupons'       => array_values( $o->get_coupon_codes() ),
			'items'         => $items,
			'totals'        => array(
				'subtotal' => (float) $o->get_subtotal(),
				'discount' => (float) $o->get_total_discount(),
				'shipping' => (float) $o->get_shipping_total(),
				'fees'     => (float) $o->get_total_fees(),
				'tax'      => (float) $o->get_total_tax(),
				'total'    => (float) $o->get_total(),
				'refunded' => (float) $o->get_total_refunded(),
			),
			'notes'         => $notes,
			'activity'      => ABM_Activity::for_object( 'orders', 'order', $o->get_id() ),
		);
	}

	public static function rest_detail( WP_REST_Request $r ) {
		$order = self::get_order( $r['id'] );
		return is_wp_error( $order ) ? $order : new WP_REST_Response( self::detail( $order ) );
	}

	public static function order_for_invoice( $id ) {
		return self::get_order( $id );
	}

	/* ---------- status update ---------- */

	public static function rest_update_status( WP_REST_Request $r ) {
		$order = self::get_order( $r['id'] );
		if ( is_wp_error( $order ) ) {
			return $order;
		}
		$to       = (string) $r['status'];
		$settable = self::settable_statuses();
		if ( ! isset( $settable[ $to ] ) ) {
			return new WP_Error( 'abm_status_not_allowed', 'This status cannot be set here.', array( 'status' => 400 ) );
		}
		$from     = $order->get_status();
		$expected = (string) $r['from'];
		if ( '' !== $expected && $expected !== $from ) {
			return new WP_Error( 'abm_status_conflict', 'The order was changed by someone else.', array( 'status' => 409, 'current' => $from ) );
		}

		$changed = false;
		$warning = '';
		if ( $to !== $from ) {
			try {
				$order->update_status( $to ); // WooCommerce handles stock, emails and its own system note.
			} catch ( Throwable $e ) {
				// WooCommerce saves the new status first and then fires its notification emails. If an email
				// fails (e.g. the host has PHP mail() disabled) the exception comes after the save, so check
				// what really happened instead of reporting a failure for a change that was made.
				if ( $order->get_status() !== $to ) {
					return new WP_Error( 'abm_status_failed', 'The status could not be updated.', array( 'status' => 500 ) );
				}
				$warning = 'notify_failed';
			}
			$note = trim( (string) $r['note'] );
			if ( '' !== $note ) {
				try {
					$order->add_order_note( $note, 0, true );
				} catch ( Throwable $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement
					// The status change is what matters; a note failure must not hide it.
				}
			}
			$details = array( 'from' => $from, 'to' => $to, 'note' => '' !== $note );
			if ( '' !== $warning ) {
				$details['notify_failed'] = true;
			}
			ABM_Activity::log( 'orders', 'status_changed', 'order', $order->get_id(), $details );
			$changed = true;
		}

		$fresh = wc_get_order( $order->get_id() );
		return new WP_REST_Response(
			array(
				'changed' => $changed,
				'warning' => $warning,
				'order'   => self::detail( $fresh instanceof WC_Order ? $fresh : $order ),
			)
		);
	}

	/* ---------- route args ---------- */

	public static function list_args(): array {
		return array(
			'page'           => array( 'default' => 1, 'sanitize_callback' => 'absint' ),
			'per_page'       => array( 'default' => self::PER_PAGE, 'sanitize_callback' => 'absint' ),
			'search'         => array(
				'default'           => '',
				'sanitize_callback' => static function ( $v ) {
					return mb_substr( sanitize_text_field( is_string( $v ) ? $v : '' ), 0, 100 );
				},
			),
			'status'         => array(
				'default'           => 'all',
				'validate_callback' => static function ( $v ) {
					return is_string( $v ) && ( 'all' === $v || '' === $v || isset( self::statuses()[ $v ] ) );
				},
			),
			'date_from'      => array( 'default' => '', 'validate_callback' => array( __CLASS__, 'validate_date' ) ),
			'date_to'        => array( 'default' => '', 'validate_callback' => array( __CLASS__, 'validate_date' ) ),
			'payment_method' => array(
				'default'           => '',
				'sanitize_callback' => static function ( $v ) {
					return is_string( $v ) ? sanitize_key( $v ) : '';
				},
			),
		);
	}

	public static function status_args(): array {
		return array(
			'status' => array( 'required' => true, 'sanitize_callback' => 'sanitize_key' ),
			'from'   => array( 'default' => '', 'sanitize_callback' => 'sanitize_key' ),
			'note'   => array(
				'default'           => '',
				'sanitize_callback' => static function ( $v ) {
					return mb_substr( sanitize_textarea_field( is_string( $v ) ? $v : '' ), 0, 500 );
				},
			),
		);
	}
}
