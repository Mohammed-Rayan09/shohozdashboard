<?php
defined( 'ABSPATH' ) || exit;

/** WooCommerce product management through CRUD APIs (HPOS-independent). */
final class ABM_Products {

	public static function list_args(): array {
		return array(
			'page'      => array( 'default' => 1, 'sanitize_callback' => 'absint' ),
			'per_page'  => array( 'default' => 20, 'sanitize_callback' => 'absint' ),
			'search'    => array( 'default' => '', 'sanitize_callback' => 'sanitize_text_field' ),
			'status'    => array( 'default' => 'any', 'sanitize_callback' => 'sanitize_key' ),
			'category'  => array( 'default' => 0, 'sanitize_callback' => 'absint' ),
			'stock'     => array( 'default' => 'any', 'sanitize_callback' => 'sanitize_key' ),
		);
	}

	public static function rest_list( WP_REST_Request $request ) {
		$page     = max( 1, (int) $request['page'] );
		$per_page = min( 50, max( 1, (int) $request['per_page'] ) );
		$status   = (string) $request['status'];
		$stock    = (string) $request['stock'];
		$args     = array(
			'limit'   => $per_page,
			'page'    => $page,
			'paginate'=> true,
			'orderby' => 'date',
			'order'   => 'DESC',
			'type'    => array( 'simple', 'variable', 'grouped', 'external' ),
			'return'  => 'objects',
		);
		if ( in_array( $status, array( 'publish', 'draft', 'pending', 'private' ), true ) ) {
			$args['status'] = $status;
		} else {
			$args['status'] = array( 'publish', 'draft', 'pending', 'private' );
		}
		if ( '' !== (string) $request['search'] ) {
			$args['s'] = (string) $request['search'];
		}
		if ( (int) $request['category'] > 0 ) {
			$term = get_term( (int) $request['category'], 'product_cat' );
			if ( $term && ! is_wp_error( $term ) ) {
				$args['category'] = array( $term->slug );
			}
		}
		if ( in_array( $stock, array( 'instock', 'outofstock', 'onbackorder' ), true ) ) {
			$args['stock_status'] = $stock;
		}
		$result = wc_get_products( $args );
		$items  = array();
		foreach ( $result->products as $product ) {
			$items[] = self::serialize( $product );
		}
		return new WP_REST_Response(
			array(
				'items'       => $items,
				'total'       => (int) $result->total,
				'total_pages' => (int) $result->max_num_pages,
				'page'        => $page,
				'per_page'    => $per_page,
				'categories'  => self::categories(),
				'counts'      => self::counts(),
			)
		);
	}

	public static function rest_detail( WP_REST_Request $request ) {
		$product = wc_get_product( absint( $request['id'] ) );
		if ( ! $product ) {
			return new WP_Error( 'abm_product_missing', __( 'Product not found.', 'shohozdashboard' ), array( 'status' => 404 ) );
		}
		$data = self::serialize( $product );
		$data['description'] = $product->get_description();
		$data['short_description'] = $product->get_short_description();
		$data['category_ids'] = array_map( 'absint', $product->get_category_ids() );
		$tag_ids = wp_get_object_terms( $product->get_id(), 'product_tag', array( 'fields' => 'ids' ) );
		$data['tag_ids'] = is_wp_error( $tag_ids ) ? array() : array_map( 'absint', $tag_ids );
		$data['slug'] = $product->get_slug();
		$data['featured'] = $product->get_featured();
		$data['catalog_visibility'] = $product->get_catalog_visibility();
		$data['brand_taxonomy'] = self::brand_taxonomy();
		$data['brand_ids'] = self::product_brand_ids( $product->get_id() );
		$data['gallery_image_ids'] = array_map( 'absint', $product->get_gallery_image_ids() );
		$data['sale_from'] = $product->get_date_on_sale_from() ? $product->get_date_on_sale_from()->date( 'Y-m-d\\TH:i' ) : '';
		$data['sale_to'] = $product->get_date_on_sale_to() ? $product->get_date_on_sale_to()->date( 'Y-m-d\\TH:i' ) : '';
		$data['tax_status'] = $product->get_tax_status();
		$data['tax_class'] = $product->get_tax_class();
		$data['tax_classes'] = array_keys( wc_get_product_tax_class_options() );
		$data['shipping_classes'] = self::shipping_classes();
		$data['weight_unit'] = get_option( 'woocommerce_weight_unit', 'kg' );
		$data['dimension_unit'] = get_option( 'woocommerce_dimension_unit', 'cm' );
		$data['upsell_products'] = self::linked_products( $product->get_upsell_ids() );
		$data['cross_sell_products'] = self::linked_products( $product->get_cross_sell_ids() );
		$data['product_type'] = $product->get_type();
		$data['variable_attributes'] = self::serialize_variable_attributes( $product );
		$data['variations'] = self::serialize_variations( $product );
		return new WP_REST_Response( $data );
	}

	public static function rest_create( WP_REST_Request $request ) {
		$data = $request->get_json_params();
		$type = is_array( $data ) && isset( $data['product_type'] ) ? sanitize_key( $data['product_type'] ) : 'simple';
		if ( ! in_array( $type, array( 'simple', 'variable' ), true ) ) {
			return new WP_Error( 'abm_product_type', __( 'Only simple and variable products are supported in this release.', 'shohozdashboard' ), array( 'status' => 400 ) );
		}
		$product = 'variable' === $type ? new WC_Product_Variable() : new WC_Product_Simple();
		return self::save( $product, $request );
	}

	public static function rest_update( WP_REST_Request $request ) {
		$product = wc_get_product( absint( $request['id'] ) );
		if ( ! $product ) {
			return new WP_Error( 'abm_product_missing', __( 'Product not found.', 'shohozdashboard' ), array( 'status' => 404 ) );
		}
		if ( ! $product->is_type( array( 'simple', 'variable' ) ) ) {
			return new WP_Error( 'abm_product_type', __( 'Grouped and external products are not editable yet.', 'shohozdashboard' ), array( 'status' => 400 ) );
		}
		return self::save( $product, $request );
	}

	private static function save( WC_Product $product, WP_REST_Request $request ) {
		$data = $request->get_json_params();
		$data = is_array( $data ) ? $data : array();
		$was_variable = $product->is_type( 'variable' );
		$old_variation_ids = $was_variable ? $product->get_children() : array();
		if ( isset( $data['product_type'] ) && 'variable' === $data['product_type'] && ! $product->is_type( 'variable' ) ) {
			$product = new WC_Product_Variable( $product->get_id() );
		} elseif ( isset( $data['product_type'] ) && 'simple' === $data['product_type'] && $was_variable ) {
			$product = new WC_Product_Simple( $product->get_id() );
		}
		$name = isset( $data['name'] ) ? sanitize_text_field( $data['name'] ) : '';
		if ( '' === $name ) {
			return new WP_Error( 'abm_product_name', __( 'Product name is required.', 'shohozdashboard' ), array( 'status' => 400 ) );
		}
		$price = isset( $data['regular_price'] ) ? wc_format_decimal( $data['regular_price'] ) : '';
		if ( '' !== $price && ( ! is_numeric( $price ) || (float) $price < 0 ) ) {
			return new WP_Error( 'abm_product_price', __( 'Enter a valid non-negative price.', 'shohozdashboard' ), array( 'status' => 400 ) );
		}
		$sale_price = isset( $data['sale_price'] ) ? wc_format_decimal( $data['sale_price'] ) : '';
		if ( '' !== $sale_price && ( ! is_numeric( $sale_price ) || (float) $sale_price < 0 ) ) {
			return new WP_Error( 'abm_product_sale_price', __( 'Enter a valid non-negative sale price.', 'shohozdashboard' ), array( 'status' => 400 ) );
		}
		$product->set_name( $name );
		$product->set_status( isset( $data['status'] ) && in_array( $data['status'], array( 'publish', 'draft', 'pending', 'private' ), true ) ? $data['status'] : 'draft' );
		if ( array_key_exists( 'slug', $data ) ) { $product->set_slug( sanitize_title( $data['slug'] ) ); }
		if ( array_key_exists( 'featured', $data ) ) { $product->set_featured( ! empty( $data['featured'] ) ); }
		if ( isset( $data['catalog_visibility'] ) && in_array( $data['catalog_visibility'], array( 'visible', 'catalog', 'search', 'hidden' ), true ) ) { $product->set_catalog_visibility( $data['catalog_visibility'] ); }
		$product->set_description( isset( $data['description'] ) ? wp_kses_post( $data['description'] ) : '' );
		$product->set_short_description( isset( $data['short_description'] ) ? wp_kses_post( $data['short_description'] ) : '' );
		$product->set_regular_price( $price );
		$product->set_sale_price( $sale_price );
		if ( '' !== $sale_price && '' !== $price && (float) $sale_price > (float) $price ) {
			return new WP_Error( 'abm_product_sale_price_high', __( 'Sale price cannot be higher than the regular price.', 'shohozdashboard' ), array( 'status' => 400 ) );
		}
		$from = isset( $data['sale_from'] ) ? sanitize_text_field( $data['sale_from'] ) : '';
		$to   = isset( $data['sale_to'] ) ? sanitize_text_field( $data['sale_to'] ) : '';
		if ( $from && $to && strtotime( $from ) > strtotime( $to ) ) {
			return new WP_Error( 'abm_product_sale_dates', __( 'Sale end date must be after the sale start date.', 'shohozdashboard' ), array( 'status' => 400 ) );
		}
		$product->set_date_on_sale_from( $from ? $from : null );
		$product->set_date_on_sale_to( $to ? $to : null );
		$tax_status = isset( $data['tax_status'] ) && in_array( $data['tax_status'], array( 'taxable', 'shipping', 'none' ), true ) ? $data['tax_status'] : 'taxable';
		$product->set_tax_status( $tax_status );
		$tax_class = isset( $data['tax_class'] ) ? sanitize_text_field( $data['tax_class'] ) : '';
		if ( ! array_key_exists( $tax_class, wc_get_product_tax_class_options() ) && '' !== $tax_class ) {
			return new WP_Error( 'abm_product_tax_class', __( 'Selected tax class is invalid.', 'shohozdashboard' ), array( 'status' => 400 ) );
		}
		$product->set_tax_class( $tax_class );

		// Shipping data is stored through WooCommerce CRUD, never post meta directly.
		foreach ( array( 'weight', 'length', 'width', 'height' ) as $dimension ) {
			if ( array_key_exists( $dimension, $data ) ) {
				$value = '' === (string) $data[ $dimension ] ? '' : wc_format_decimal( $data[ $dimension ] );
				if ( '' !== $value && ( ! is_numeric( $value ) || (float) $value < 0 ) ) {
					return new WP_Error( 'abm_product_dimension', __( 'Weight and dimensions must be non-negative numbers.', 'shohozdashboard' ), array( 'status' => 400 ) );
				}
				$setter = 'set_' . $dimension;
				$product->{$setter}( $value );
			}
		}
		if ( array_key_exists( 'shipping_class_id', $data ) ) {
			$class_id = absint( $data['shipping_class_id'] );
			if ( $class_id && ! term_exists( $class_id, 'product_shipping_class' ) ) {
				return new WP_Error( 'abm_product_shipping_class', __( 'Selected shipping class is invalid.', 'shohozdashboard' ), array( 'status' => 400 ) );
			}
			$product->set_shipping_class_id( $class_id );
		}
		if ( array_key_exists( 'purchase_note', $data ) ) { $product->set_purchase_note( wp_kses_post( $data['purchase_note'] ) ); }
		if ( array_key_exists( 'menu_order', $data ) ) { $product->set_menu_order( (int) $data['menu_order'] ); }
		if ( array_key_exists( 'reviews_allowed', $data ) ) { $product->set_reviews_allowed( ! empty( $data['reviews_allowed'] ) ); }
		if ( array_key_exists( 'upsell_ids', $data ) ) {
			$ids = self::validate_linked_ids( $data['upsell_ids'], (int) $product->get_id() );
			if ( is_wp_error( $ids ) ) { return $ids; }
			$product->set_upsell_ids( $ids );
		}
		if ( array_key_exists( 'cross_sell_ids', $data ) ) {
			$ids = self::validate_linked_ids( $data['cross_sell_ids'], (int) $product->get_id() );
			if ( is_wp_error( $ids ) ) { return $ids; }
			$product->set_cross_sell_ids( $ids );
		}
		if ( isset( $data['gallery_image_ids'] ) && is_array( $data['gallery_image_ids'] ) ) {
			$gallery_ids = array_values( array_unique( array_filter( array_map( 'absint', $data['gallery_image_ids'] ) ) ) );
			if ( count( $gallery_ids ) > 20 ) {
				return new WP_Error( 'abm_product_gallery_limit', __( 'A product gallery can contain up to 20 images.', 'shohozdashboard' ), array( 'status' => 400 ) );
			}
			foreach ( $gallery_ids as $gallery_id ) {
				if ( 'attachment' !== get_post_type( $gallery_id ) || ! wp_attachment_is_image( $gallery_id ) ) {
					return new WP_Error( 'abm_product_gallery_image', __( 'One or more gallery images are invalid.', 'shohozdashboard' ), array( 'status' => 400 ) );
				}
			}
			$product->set_gallery_image_ids( $gallery_ids );
		}
		$product->set_sku( isset( $data['sku'] ) ? wc_clean( $data['sku'] ) : '' );
		$product->set_manage_stock( ! empty( $data['manage_stock'] ) );
		$product->set_stock_quantity( isset( $data['stock_quantity'] ) ? max( 0, (int) $data['stock_quantity'] ) : null );
		$product->set_stock_status( isset( $data['stock_status'] ) && in_array( $data['stock_status'], array( 'instock', 'outofstock', 'onbackorder' ), true ) ? $data['stock_status'] : 'instock' );
		if ( isset( $data['image_id'] ) ) {
			$image_id = absint( $data['image_id'] );
			if ( $image_id && 'attachment' !== get_post_type( $image_id ) ) {
				return new WP_Error( 'abm_product_image', __( 'Invalid product image.', 'shohozdashboard' ), array( 'status' => 400 ) );
			}
			$product->set_image_id( $image_id );
		}
		if ( isset( $data['category_ids'] ) && is_array( $data['category_ids'] ) ) {
			$ids = array_values( array_filter( array_map( 'absint', $data['category_ids'] ) ) );
			foreach ( $ids as $term_id ) {
				if ( ! term_exists( $term_id, 'product_cat' ) ) {
					return new WP_Error( 'abm_product_category', __( 'One or more categories are invalid.', 'shohozdashboard' ), array( 'status' => 400 ) );
				}
			}
			$product->set_category_ids( $ids );
		}
		$tag_ids = array();
		if ( isset( $data['tag_ids'] ) && is_array( $data['tag_ids'] ) ) {
			$tag_ids = array_values( array_filter( array_map( 'absint', $data['tag_ids'] ) ) );
			foreach ( $tag_ids as $term_id ) { if ( ! term_exists( $term_id, 'product_tag' ) ) { return new WP_Error( 'abm_product_tag', __( 'One or more product tags are invalid.', 'shohozdashboard' ), array( 'status' => 400 ) ); } }
		}
		$brand_tax = self::brand_taxonomy(); $brand_ids = array();
		if ( $brand_tax && isset( $data['brand_ids'] ) && is_array( $data['brand_ids'] ) ) {
			$brand_ids = array_values( array_filter( array_map( 'absint', $data['brand_ids'] ) ) );
			foreach ( $brand_ids as $term_id ) { if ( ! term_exists( $term_id, $brand_tax ) ) { return new WP_Error( 'abm_product_brand', __( 'One or more product brands are invalid.', 'shohozdashboard' ), array( 'status' => 400 ) ); } }
		}
		$is_variable = $product->is_type( 'variable' ) || ( isset( $data['product_type'] ) && 'variable' === $data['product_type'] );
		if ( $is_variable ) {
			$attributes = self::prepare_variable_attributes( $data['variable_attributes'] ?? array() );
			if ( is_wp_error( $attributes ) ) { return $attributes; }
			if ( count( $attributes ) < 1 ) {
				return new WP_Error( 'abm_variable_attributes_required', __( 'Add at least one attribute and mark it for variations.', 'shohozdashboard' ), array( 'status' => 400 ) );
			}
			$product->set_attributes( $attributes );
			$product->set_regular_price( '' );
			$product->set_sale_price( '' );
			$product->set_manage_stock( false );
		} else {
			$product->set_attributes( array() );
		}
		$is_new = ! $product->get_id();
		try {
			$id = $product->save();
		} catch ( Exception $e ) {
			return new WP_Error( 'abm_product_save', __( 'Could not save the product. Check the SKU and product data.', 'shohozdashboard' ), array( 'status' => 400 ) );
		}
		if ( ! $id ) {
			return new WP_Error( 'abm_product_save', __( 'Could not save the product.', 'shohozdashboard' ), array( 'status' => 500 ) );
		}
		if ( ! $is_variable && $was_variable ) {
			foreach ( $old_variation_ids as $old_variation_id ) { $old_variation = wc_get_product( $old_variation_id ); if ( $old_variation && $old_variation->is_type( 'variation' ) ) { $old_variation->delete( true ); } }
		}
		if ( $is_variable ) {
			$variation_result = self::save_variations( (int) $id, $data['variations'] ?? array(), $attributes );
			if ( is_wp_error( $variation_result ) ) { return $variation_result; }
		}
		if ( isset( $data['tag_ids'] ) && is_array( $data['tag_ids'] ) ) { wp_set_object_terms( $id, $tag_ids, 'product_tag', false ); }
		if ( $brand_tax && isset( $data['brand_ids'] ) && is_array( $data['brand_ids'] ) ) { wp_set_object_terms( $id, $brand_ids, $brand_tax, false ); }
		ABM_Activity::log( 'products', 'product_saved', 'product', (int) $id, array( 'name' => $name ) );
		return new WP_REST_Response( self::serialize( wc_get_product( $id ) ), $is_new ? 201 : 200 );
	}

	public static function rest_upload_image( WP_REST_Request $request ) {
		$files = $request->get_file_params();
		if ( empty( $files['file'] ) || ! is_array( $files['file'] ) ) {
			return new WP_Error( 'abm_product_upload_missing', __( 'Choose an image to upload.', 'shohozdashboard' ), array( 'status' => 400 ) );
		}
		$file = $files['file'];
		if ( ! empty( $file['error'] ) || empty( $file['tmp_name'] ) || ! is_uploaded_file( $file['tmp_name'] ) ) {
			return new WP_Error( 'abm_product_upload_error', __( 'The image could not be uploaded.', 'shohozdashboard' ), array( 'status' => 400 ) );
		}
		if ( ! empty( $file['size'] ) && (int) $file['size'] > 8 * MB_IN_BYTES ) {
			return new WP_Error( 'abm_product_upload_size', __( 'Image must be 8 MB or smaller.', 'shohozdashboard' ), array( 'status' => 400 ) );
		}
		$checked = wp_check_filetype_and_ext( $file['tmp_name'], $file['name'] );
		$allowed = array( 'image/jpeg', 'image/png', 'image/gif', 'image/webp' );
		if ( empty( $checked['type'] ) || ! in_array( $checked['type'], $allowed, true ) ) {
			return new WP_Error( 'abm_product_upload_type', __( 'Upload a JPG, PNG, GIF or WebP image.', 'shohozdashboard' ), array( 'status' => 400 ) );
		}
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		$overrides = array( 'test_form' => false, 'mimes' => array( 'jpg|jpeg|jpe' => 'image/jpeg', 'png' => 'image/png', 'gif' => 'image/gif', 'webp' => 'image/webp' ) );
		$uploaded = wp_handle_upload( $file, $overrides );
		if ( isset( $uploaded['error'] ) ) {
			return new WP_Error( 'abm_product_upload_failed', sanitize_text_field( $uploaded['error'] ), array( 'status' => 400 ) );
		}
		$attachment = array( 'post_mime_type' => $uploaded['type'], 'post_title' => sanitize_text_field( pathinfo( sanitize_file_name( $file['name'] ), PATHINFO_FILENAME ) ), 'post_content' => '', 'post_status' => 'inherit' );
		$attachment_id = wp_insert_attachment( $attachment, $uploaded['file'], 0, true );
		if ( is_wp_error( $attachment_id ) ) {
			wp_delete_file( $uploaded['file'] );
			return $attachment_id;
		}
		$metadata = wp_generate_attachment_metadata( $attachment_id, $uploaded['file'] );
		if ( ! is_wp_error( $metadata ) && ! empty( $metadata ) ) { wp_update_attachment_metadata( $attachment_id, $metadata ); }
		$url = wp_get_attachment_image_url( $attachment_id, 'medium' );
		if ( ! $url ) { $url = wp_get_attachment_url( $attachment_id ); }
		return new WP_REST_Response( array( 'id' => (int) $attachment_id, 'url' => $url ? esc_url_raw( $url ) : '' ), 201 );
	}

	/** Create a WooCommerce product category from the dashboard. */
	public static function rest_create_category( WP_REST_Request $request ) {
		$data = $request->get_json_params();
		$data = is_array( $data ) ? $data : array();
		$name = isset( $data['name'] ) ? sanitize_text_field( $data['name'] ) : '';
		$parent = isset( $data['parent'] ) ? absint( $data['parent'] ) : 0;
		if ( '' === $name ) {
			return new WP_Error( 'abm_category_name', __( 'Category name is required.', 'shohozdashboard' ), array( 'status' => 400 ) );
		}
		if ( $parent && ! term_exists( $parent, 'product_cat' ) ) {
			return new WP_Error( 'abm_category_parent', __( 'Selected parent category is invalid.', 'shohozdashboard' ), array( 'status' => 400 ) );
		}
		$existing = term_exists( $name, 'product_cat', $parent );
		if ( $existing ) {
			$term_id = is_array( $existing ) ? (int) $existing['term_id'] : (int) $existing;
			$term = get_term( $term_id, 'product_cat' );
			return new WP_REST_Response( array( 'id' => $term_id, 'name' => $term ? $term->name : $name, 'existing' => true ), 200 );
		}
		$created = wp_insert_term( $name, 'product_cat', array( 'parent' => $parent ) );
		if ( is_wp_error( $created ) ) {
			return new WP_Error( 'abm_category_create', $created->get_error_message(), array( 'status' => 400 ) );
		}
		ABM_Activity::log( 'products', 'category_created', 'term', (int) $created['term_id'], array( 'name' => $name ) );
		return new WP_REST_Response( array( 'id' => (int) $created['term_id'], 'name' => $name, 'existing' => false ), 201 );
	}

	/** Apply safe bulk actions to products using WooCommerce CRUD. */
	public static function rest_bulk( WP_REST_Request $request ) {
		$data = $request->get_json_params(); $data = is_array( $data ) ? $data : array();
		$ids = isset( $data['ids'] ) && is_array( $data['ids'] ) ? array_slice( array_values( array_unique( array_filter( array_map( 'absint', $data['ids'] ) ) ) ), 0, 100 ) : array();
		$action = isset( $data['action'] ) ? sanitize_key( $data['action'] ) : '';
		if ( empty( $ids ) || ! in_array( $action, array( 'publish', 'draft', 'trash' ), true ) ) { return new WP_Error( 'abm_product_bulk_args', __( 'Select products and a valid bulk action.', 'shohozdashboard' ), array( 'status' => 400 ) ); }
		$done = array(); $failed = array();
		foreach ( $ids as $id ) {
			$product = wc_get_product( $id );
			if ( ! $product ) { $failed[] = $id; continue; }
			if ( 'trash' === $action ) { $product->delete( false ); }
			else { $product->set_status( $action ); $product->save(); }
			$done[] = $id;
		}
		ABM_Activity::log( 'products', 'products_bulk_' . $action, 'product', 0, array( 'ids' => $done ) );
		return new WP_REST_Response( array( 'updated' => $done, 'failed' => $failed, 'count' => count( $done ) ) );
	}

	/** Return hierarchical categories, tags and a detected product brand taxonomy. */
	public static function rest_taxonomies( WP_REST_Request $request ) {
		$categories = get_terms( array( 'taxonomy' => 'product_cat', 'hide_empty' => false, 'number' => 0, 'orderby' => 'name', 'order' => 'ASC' ) );
		$tags = get_terms( array( 'taxonomy' => 'product_tag', 'hide_empty' => false, 'number' => 0, 'orderby' => 'name', 'order' => 'ASC' ) );
		$brand_tax = self::brand_taxonomy();
		$brands = $brand_tax ? get_terms( array( 'taxonomy' => $brand_tax, 'hide_empty' => false, 'number' => 0, 'orderby' => 'name', 'order' => 'ASC' ) ) : array();
		$shipping_classes = get_terms( array( 'taxonomy' => 'product_shipping_class', 'hide_empty' => false, 'number' => 0, 'orderby' => 'name', 'order' => 'ASC' ) );
		return new WP_REST_Response( array(
			'categories' => self::term_tree( is_wp_error( $categories ) ? array() : $categories ),
			'tags' => self::term_list( is_wp_error( $tags ) ? array() : $tags ),
			'brand_taxonomy' => $brand_tax,
			'brands' => self::term_list( is_wp_error( $brands ) ? array() : $brands ),
			'shipping_classes' => self::term_list( is_wp_error( $shipping_classes ) ? array() : $shipping_classes ),
			'weight_unit' => get_option( 'woocommerce_weight_unit', 'kg' ),
			'dimension_unit' => get_option( 'woocommerce_dimension_unit', 'cm' ),
			'global_attributes' => self::global_attributes(),
		) );
	}

	/** Create product_cat, product_tag or the detected product brand taxonomy. */
	public static function rest_create_term( WP_REST_Request $request ) {
		$data = $request->get_json_params(); $data = is_array( $data ) ? $data : array();
		$taxonomy = isset( $data['taxonomy'] ) ? sanitize_key( $data['taxonomy'] ) : '';
		$name = isset( $data['name'] ) ? sanitize_text_field( $data['name'] ) : '';
		$parent = isset( $data['parent'] ) ? absint( $data['parent'] ) : 0;
		$allowed = array( 'product_cat', 'product_tag' );
		$brand_tax = self::brand_taxonomy(); if ( $brand_tax ) { $allowed[] = $brand_tax; }
		if ( ! in_array( $taxonomy, $allowed, true ) || ! taxonomy_exists( $taxonomy ) ) { return new WP_Error( 'abm_product_taxonomy', __( 'This product taxonomy is not supported.', 'shohozdashboard' ), array( 'status' => 400 ) ); }
		if ( '' === $name ) { return new WP_Error( 'abm_term_name', __( 'Enter a name.', 'shohozdashboard' ), array( 'status' => 400 ) ); }
		$args = array();
		if ( 'product_cat' === $taxonomy ) {
			if ( $parent && ! term_exists( $parent, $taxonomy ) ) { return new WP_Error( 'abm_term_parent', __( 'Invalid parent category.', 'shohozdashboard' ), array( 'status' => 400 ) ); }
			$args['parent'] = $parent;
		}
		$created = wp_insert_term( $name, $taxonomy, $args );
		if ( is_wp_error( $created ) ) {
			if ( 'term_exists' === $created->get_error_code() ) { return new WP_REST_Response( array( 'id' => (int) $created->get_error_data(), 'name' => $name, 'existing' => true ), 200 ); }
			return new WP_Error( 'abm_term_create', $created->get_error_message(), array( 'status' => 400 ) );
		}
		ABM_Activity::log( 'products', 'term_created', 'term', (int) $created['term_id'], array( 'taxonomy' => $taxonomy, 'name' => $name ) );
		return new WP_REST_Response( array( 'id' => (int) $created['term_id'], 'name' => $name, 'taxonomy' => $taxonomy, 'parent' => $parent, 'existing' => false ), 201 );
	}

	/** Return registered global WooCommerce product attributes and their terms. */
	private static function global_attributes(): array {
		$items = array();
		foreach ( (array) wc_get_attribute_taxonomies() as $attribute ) {
			$taxonomy = wc_attribute_taxonomy_name( $attribute->attribute_name );
			if ( ! taxonomy_exists( $taxonomy ) ) { continue; }
			$terms = get_terms( array( 'taxonomy' => $taxonomy, 'hide_empty' => false ) );
			$options = array();
			if ( ! is_wp_error( $terms ) ) {
				foreach ( $terms as $term ) { $options[] = array( 'id' => (int) $term->term_id, 'name' => $term->name, 'slug' => $term->slug ); }
			}
			$items[] = array( 'id' => (int) $attribute->attribute_id, 'name' => $attribute->attribute_label, 'taxonomy' => $taxonomy, 'options' => $options );
		}
		return $items;
	}

	/** Build WC_Product_Attribute objects from the dashboard payload. */
	private static function prepare_variable_attributes( $raw ) {
		if ( ! is_array( $raw ) || count( $raw ) > 10 ) {
			return new WP_Error( 'abm_variable_attributes', __( 'Provide up to 10 valid variation attributes.', 'shohozdashboard' ), array( 'status' => 400 ) );
		}
		$result = array();
		$position = 0;
		foreach ( $raw as $row ) {
			if ( ! is_array( $row ) ) { continue; }
			$name = isset( $row['name'] ) ? sanitize_text_field( $row['name'] ) : '';
			$options = isset( $row['options'] ) && is_array( $row['options'] ) ? $row['options'] : array();
			$options = array_values( array_unique( array_filter( array_map( 'sanitize_text_field', $options ) ) ) );
			if ( '' === $name || count( $options ) < 1 || count( $options ) > 50 ) { continue; }
			$attribute = new WC_Product_Attribute();
			$taxonomy = isset( $row['taxonomy'] ) ? sanitize_key( $row['taxonomy'] ) : '';
			if ( $taxonomy && taxonomy_exists( $taxonomy ) && 0 === strpos( $taxonomy, 'pa_' ) ) {
				$attribute_id = (int) wc_attribute_taxonomy_id_by_name( $taxonomy );
				if ( ! $attribute_id ) { return new WP_Error( 'abm_variable_taxonomy', __( 'A selected global attribute is unavailable.', 'shohozdashboard' ), array( 'status' => 400 ) ); }
				$term_ids = array();
				foreach ( $options as $option ) {
					$term = is_numeric( $option ) ? get_term( (int) $option, $taxonomy ) : get_term_by( 'slug', sanitize_title( $option ), $taxonomy );
					if ( ! $term || is_wp_error( $term ) ) { $term = get_term_by( 'name', (string) $option, $taxonomy ); }
					if ( ! $term || is_wp_error( $term ) ) { return new WP_Error( 'abm_variable_term', __( 'One or more global attribute values are invalid.', 'shohozdashboard' ), array( 'status' => 400 ) ); }
					$term_ids[] = (int) $term->term_id;
				}
				$attribute->set_id( $attribute_id );
				$attribute->set_name( $taxonomy );
				$attribute->set_options( $term_ids );
			} else {
				$attribute->set_id( 0 );
				$attribute->set_name( $name );
				$attribute->set_options( $options );
			}
			$attribute->set_position( $position++ );
			$attribute->set_visible( ! empty( $row['visible'] ) );
			$attribute->set_variation( true );
			$result[] = $attribute;
		}
		return $result;
	}

	private static function save_variations( int $product_id, $raw, array $attributes ) {
		if ( ! is_array( $raw ) || count( $raw ) < 1 ) {
			return new WP_Error( 'abm_variations_required', __( 'Generate at least one variation before saving this product.', 'shohozdashboard' ), array( 'status' => 400 ) );
		}
		if ( count( $raw ) > 100 ) {
			return new WP_Error( 'abm_variations_limit', __( 'A product can have up to 100 variations in this editor.', 'shohozdashboard' ), array( 'status' => 400 ) );
		}
		$parent = wc_get_product( $product_id );
		$allowed = array();
		foreach ( $attributes as $attribute ) {
			$key = sanitize_title( $attribute->get_name() );
			$options = array();
			foreach ( $attribute->get_options() as $option ) {
				if ( $attribute->is_taxonomy() ) { $term = get_term( $option, $attribute->get_name() ); if ( $term && ! is_wp_error( $term ) ) { $options[] = (string) $term->slug; } }
				else { $options[] = (string) $option; }
			}
			$allowed[ $key ] = $options;
		}
		$keep = array();
		$seen_combinations = array();
		foreach ( $raw as $row ) {
			if ( ! is_array( $row ) ) { continue; }
			$attrs = isset( $row['attributes'] ) && is_array( $row['attributes'] ) ? $row['attributes'] : array();
			$variation_attrs = array();
			foreach ( $allowed as $key => $options ) {
				$value = isset( $attrs[ $key ] ) ? sanitize_text_field( $attrs[ $key ] ) : '';
				if ( '' === $value || ! in_array( $value, $options, true ) ) { return new WP_Error( 'abm_variation_attribute', __( 'A variation contains an invalid attribute value.', 'shohozdashboard' ), array( 'status' => 400 ) ); }
				$variation_attrs[ $key ] = $value;
			}
			$combination_key = wp_json_encode( $variation_attrs );
			if ( isset( $seen_combinations[ $combination_key ] ) ) { return new WP_Error( 'abm_variation_duplicate', __( 'Duplicate variation combinations are not allowed.', 'shohozdashboard' ), array( 'status' => 400 ) ); }
			$seen_combinations[ $combination_key ] = true;
			$variation_id = isset( $row['id'] ) ? absint( $row['id'] ) : 0;
			$variation = $variation_id ? wc_get_product( $variation_id ) : new WC_Product_Variation();
			if ( ! $variation || ( $variation_id && ( ! $variation->is_type( 'variation' ) || (int) $variation->get_parent_id() !== $product_id ) ) ) { return new WP_Error( 'abm_variation_invalid', __( 'A selected variation does not belong to this product.', 'shohozdashboard' ), array( 'status' => 400 ) ); }
			$variation->set_parent_id( $product_id );
			$variation->set_attributes( $variation_attrs );
			$variation->set_regular_price( isset( $row['regular_price'] ) ? wc_format_decimal( $row['regular_price'] ) : '' );
			$variation->set_sale_price( isset( $row['sale_price'] ) ? wc_format_decimal( $row['sale_price'] ) : '' );
			if ( $variation->get_sale_price() !== '' && $variation->get_regular_price() !== '' && (float) $variation->get_sale_price() > (float) $variation->get_regular_price() ) { return new WP_Error( 'abm_variation_price', __( 'Variation sale price cannot exceed its regular price.', 'shohozdashboard' ), array( 'status' => 400 ) ); }
			$variation->set_sku( isset( $row['sku'] ) ? wc_clean( $row['sku'] ) : '' );
			$variation->set_manage_stock( ! empty( $row['manage_stock'] ) );
			$variation->set_stock_quantity( isset( $row['stock_quantity'] ) && '' !== (string) $row['stock_quantity'] ? max( 0, (int) $row['stock_quantity'] ) : null );
			$variation->set_stock_status( isset( $row['stock_status'] ) && in_array( $row['stock_status'], array( 'instock', 'outofstock', 'onbackorder' ), true ) ? $row['stock_status'] : 'instock' );
			foreach ( array( 'weight', 'length', 'width', 'height' ) as $dimension ) { if ( array_key_exists( $dimension, $row ) ) { $value = '' === (string) $row[ $dimension ] ? '' : wc_format_decimal( $row[ $dimension ] ); if ( '' !== $value && ( ! is_numeric( $value ) || (float) $value < 0 ) ) { return new WP_Error( 'abm_variation_dimension', __( 'Variation dimensions must be non-negative numbers.', 'shohozdashboard' ), array( 'status' => 400 ) ); } $setter = 'set_' . $dimension; $variation->{$setter}( $value ); } }
			$variation->set_status( ! empty( $row['enabled'] ) ? 'publish' : 'private' );
			if ( isset( $row['image_id'] ) ) { $image_id = absint( $row['image_id'] ); if ( $image_id && ( 'attachment' !== get_post_type( $image_id ) || ! wp_attachment_is_image( $image_id ) ) ) { return new WP_Error( 'abm_variation_image', __( 'Invalid variation image.', 'shohozdashboard' ), array( 'status' => 400 ) ); } $variation->set_image_id( $image_id ); }
			try { $saved_id = $variation->save(); } catch ( Exception $e ) { return new WP_Error( 'abm_variation_save', __( 'Could not save a variation. Check that every SKU is unique.', 'shohozdashboard' ), array( 'status' => 400 ) ); }
			if ( $saved_id ) { $keep[] = (int) $saved_id; }
		}
		foreach ( $parent->get_children() as $old_id ) {
			if ( ! in_array( (int) $old_id, $keep, true ) ) { $old = wc_get_product( $old_id ); if ( $old && $old->is_type( 'variation' ) ) { $old->delete( true ); } }
		}
		WC_Product_Variable::sync( $product_id );
		return true;
	}

	private static function serialize_variable_attributes( WC_Product $product ): array {
		$out = array();
		foreach ( $product->get_attributes() as $attribute ) {
			$options = array();
			foreach ( $attribute->get_options() as $option ) { if ( $attribute->is_taxonomy() ) { $term = get_term( $option, $attribute->get_name() ); $options[] = $term && ! is_wp_error( $term ) ? $term->slug : (string) $option; } else { $options[] = (string) $option; } }
			$out[] = array( 'name' => $attribute->get_name(), 'label' => wc_attribute_label( $attribute->get_name() ), 'taxonomy' => $attribute->is_taxonomy() ? $attribute->get_name() : '', 'options' => $options, 'visible' => $attribute->get_visible(), 'variation' => $attribute->get_variation() );
		}
		return $out;
	}

	private static function serialize_variations( WC_Product $product ): array {
		if ( ! $product->is_type( 'variable' ) ) { return array(); }
		$out = array();
		foreach ( $product->get_children() as $variation_id ) {
			$variation = wc_get_product( $variation_id ); if ( ! $variation || ! $variation->is_type( 'variation' ) ) { continue; }
			$out[] = array( 'id' => (int) $variation_id, 'attributes' => $variation->get_attributes(), 'regular_price' => $variation->get_regular_price(), 'sale_price' => $variation->get_sale_price(), 'sku' => $variation->get_sku(), 'manage_stock' => $variation->get_manage_stock(), 'stock_quantity' => $variation->get_stock_quantity(), 'stock_status' => $variation->get_stock_status(), 'weight' => $variation->get_weight(), 'length' => $variation->get_length(), 'width' => $variation->get_width(), 'height' => $variation->get_height(), 'enabled' => 'publish' === $variation->get_status(), 'image_id' => (int) $variation->get_image_id(), 'image' => $variation->get_image_id() ? wp_get_attachment_image_url( $variation->get_image_id(), 'thumbnail' ) : '' );
		}
		return $out;
	}

	private static function brand_taxonomy(): string {
		$taxonomies = get_object_taxonomies( 'product', 'objects' );
		foreach ( $taxonomies as $name => $object ) {
			if ( false !== stripos( $name, 'brand' ) && ! empty( $object->show_ui ) ) { return (string) $name; }
		}
		return '';
	}

	private static function product_brand_ids( int $product_id ): array {
		$taxonomy = self::brand_taxonomy();
		if ( ! $taxonomy ) { return array(); }
		$ids = wp_get_object_terms( $product_id, $taxonomy, array( 'fields' => 'ids' ) );
		return is_wp_error( $ids ) ? array() : array_map( 'absint', $ids );
	}

	private static function term_list( array $terms ): array {
		return array_map( static function ( $term ) { return array( 'id' => (int) $term->term_id, 'name' => $term->name, 'slug' => $term->slug ); }, $terms );
	}

	private static function term_tree( array $terms, int $parent = 0, int $depth = 0 ): array {
		$out = array();
		foreach ( $terms as $term ) {
			if ( (int) $term->parent !== $parent ) { continue; }
			$out[] = array( 'id' => (int) $term->term_id, 'name' => $term->name, 'slug' => $term->slug, 'parent' => (int) $term->parent, 'depth' => $depth );
			$out = array_merge( $out, self::term_tree( $terms, (int) $term->term_id, $depth + 1 ) );
		}
		return $out;
	}

	public static function rest_delete( WP_REST_Request $request ) {
		$product = wc_get_product( absint( $request['id'] ) );
		if ( ! $product ) {
			return new WP_Error( 'abm_product_missing', __( 'Product not found.', 'shohozdashboard' ), array( 'status' => 404 ) );
		}
		$id = $product->get_id();
		$product->delete( false ); // Move to Trash; never permanently delete from the dashboard.
		ABM_Activity::log( 'products', 'product_trashed', 'product', (int) $id, array() );
		return new WP_REST_Response( array( 'deleted' => true, 'id' => $id ) );
	}

	private static function serialize( WC_Product $product ): array {
		$image_id = $product->get_image_id();
		$image    = $image_id ? wp_get_attachment_image_url( $image_id, 'thumbnail' ) : '';
		return array(
			'id'          => $product->get_id(),
			'name'        => $product->get_name(),
			'sku'         => $product->get_sku(),
			'type'        => $product->get_type(),
			'status'      => $product->get_status(),
			'slug'        => $product->get_slug(),
			'featured'    => $product->get_featured(),
			'catalog_visibility' => $product->get_catalog_visibility(),
			'price'       => $product->get_price(),
			'regular_price'=> $product->get_regular_price(),
			'sale_price'  => $product->get_sale_price(),
			'stock_status'=> $product->get_stock_status(),
			'stock_quantity' => $product->get_stock_quantity(),
			'manage_stock'=> $product->get_manage_stock(),
			'image_id'    => (int) $image_id,
			'image'       => $image ? esc_url_raw( $image ) : '',
			'gallery_image_ids' => array_map( 'absint', $product->get_gallery_image_ids() ),
			'gallery_images' => array_values( array_filter( array_map( static function ( $id ) { $url = wp_get_attachment_image_url( $id, 'thumbnail' ); return $url ? array( 'id' => (int) $id, 'url' => esc_url_raw( $url ) ) : null; }, $product->get_gallery_image_ids() ) ) ),
			'sale_from' => $product->get_date_on_sale_from() ? $product->get_date_on_sale_from()->date( 'Y-m-d\\TH:i' ) : '',
			'sale_to' => $product->get_date_on_sale_to() ? $product->get_date_on_sale_to()->date( 'Y-m-d\\TH:i' ) : '',
			'tax_status' => $product->get_tax_status(),
			'tax_class' => $product->get_tax_class(),
			'weight' => $product->get_weight(),
			'length' => $product->get_length(),
			'width' => $product->get_width(),
			'height' => $product->get_height(),
			'shipping_class_id' => (int) $product->get_shipping_class_id(),
			'shipping_class' => $product->get_shipping_class(),
			'upsell_ids' => array_map( 'absint', $product->get_upsell_ids() ),
			'cross_sell_ids' => array_map( 'absint', $product->get_cross_sell_ids() ),
			'purchase_note' => $product->get_purchase_note(),
			'menu_order' => $product->get_menu_order(),
			'reviews_allowed' => $product->get_reviews_allowed(),
			'permalink'   => get_permalink( $product->get_id() ),
		);
	}

	/** Validate product IDs selected for upsells/cross-sells. */
	private static function validate_linked_ids( $raw, int $current_id ) {
		if ( ! is_array( $raw ) ) {
			return new WP_Error( 'abm_product_linked_ids', __( 'Linked products must be a list of product IDs.', 'shohozdashboard' ), array( 'status' => 400 ) );
		}
		$ids = array_values( array_unique( array_filter( array_map( 'absint', $raw ) ) ) );
		if ( count( $ids ) > 50 ) {
			return new WP_Error( 'abm_product_linked_limit', __( 'You can link up to 50 products in each group.', 'shohozdashboard' ), array( 'status' => 400 ) );
		}
		foreach ( $ids as $id ) {
			$linked = wc_get_product( $id );
			if ( $id === $current_id || ! $linked || $linked->is_type( 'variation' ) || 'trash' === $linked->get_status() ) {
				return new WP_Error( 'abm_product_linked_invalid', __( 'One or more linked products are invalid.', 'shohozdashboard' ), array( 'status' => 400 ) );
			}
		}
		return $ids;
	}

	/** Small labels for linked products, so the editor can show existing selections. */
	private static function linked_products( array $ids ): array {
		$items = array();
		foreach ( $ids as $id ) {
			$linked = wc_get_product( $id );
			if ( $linked ) { $items[] = array( 'id' => (int) $id, 'name' => $linked->get_name() ); }
		}
		return $items;
	}

	private static function shipping_classes(): array {
		$terms = get_terms( array( 'taxonomy' => 'product_shipping_class', 'hide_empty' => false, 'number' => 0, 'orderby' => 'name', 'order' => 'ASC' ) );
		return is_wp_error( $terms ) ? array() : self::term_list( $terms );
	}

	private static function categories(): array {
		$terms = get_terms( array( 'taxonomy' => 'product_cat', 'hide_empty' => false, 'number' => 200 ) );
		if ( is_wp_error( $terms ) ) { return array(); }
		return array_map( static function ( $term ) { return array( 'id' => (int) $term->term_id, 'name' => $term->name ); }, $terms );
	}

	private static function counts(): array {
		$counts = array();
		foreach ( array( 'publish', 'draft', 'pending', 'private' ) as $status ) {
			$counts[ $status ] = (int) ( wp_count_posts( 'product' )->$status ?? 0 );
		}
		return $counts;
	}
}
