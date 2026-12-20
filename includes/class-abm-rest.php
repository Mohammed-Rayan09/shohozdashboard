<?php
defined( 'ABSPATH' ) || exit;

/**
 * REST API (namespace abm/v1). Cookie auth + X-WP-Nonce (core), then a capability check per route.
 */
final class ABM_REST {

	const NAMESPACE = 'abm/v1';

	public static function register(): void {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	/** permission_callback factory for module routes: ABM_REST::permission( 'view', 'orders' ). */
	public static function permission( string $action, string $module ): callable {
		return static function () use ( $action, $module ) {
			if ( ! is_user_logged_in() ) {
				return new WP_Error( 'abm_unauthorized', 'Sign in required.', array( 'status' => 401 ) );
			}
			if ( ! ABM_Access::can( $action, $module ) ) {
				return new WP_Error( 'abm_forbidden', 'You do not have permission.', array( 'status' => 403 ) );
			}
			return true;
		};
	}

	public static function dashboard_permission() {
		if ( ! is_user_logged_in() ) {
			return new WP_Error( 'abm_unauthorized', 'Sign in required.', array( 'status' => 401 ) );
		}
		if ( ! current_user_can( ABM_Access::CAP_ACCESS ) ) {
			return new WP_Error( 'abm_forbidden', 'You do not have permission.', array( 'status' => 403 ) );
		}
		return true;
	}

	public static function routes(): void {
		register_rest_route(
			self::NAMESPACE,
			'/me',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'me' ),
				'permission_callback' => array( __CLASS__, 'dashboard_permission' ),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/products',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( 'ABM_Products', 'rest_list' ),
					'permission_callback' => self::permission( 'view', 'products' ),
					'args'                => ABM_Products::list_args(),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( 'ABM_Products', 'rest_create' ),
					'permission_callback' => self::permission( 'manage', 'products' ),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/products/categories',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( 'ABM_Products', 'rest_create_category' ),
				'permission_callback' => self::permission( 'manage', 'products' ),
			)
		);
		register_rest_route( self::NAMESPACE, '/products/bulk', array(
			'methods' => WP_REST_Server::CREATABLE,
			'callback' => array( 'ABM_Products', 'rest_bulk' ),
			'permission_callback' => self::permission( 'manage', 'products' ),
		) );
		register_rest_route( self::NAMESPACE, '/products/taxonomies', array(
			'methods' => WP_REST_Server::READABLE,
			'callback' => array( 'ABM_Products', 'rest_taxonomies' ),
			'permission_callback' => self::permission( 'view', 'products' ),
		) );
		register_rest_route( self::NAMESPACE, '/products/terms', array(
			'methods' => WP_REST_Server::CREATABLE,
			'callback' => array( 'ABM_Products', 'rest_create_term' ),
			'permission_callback' => self::permission( 'manage', 'products' ),
		) );
		register_rest_route(
			self::NAMESPACE,
			'/products/image',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( 'ABM_Products', 'rest_upload_image' ),
				'permission_callback' => self::permission( 'manage', 'products' ),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/products/(?P<id>\d+)',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( 'ABM_Products', 'rest_detail' ),
					'permission_callback' => self::permission( 'view', 'products' ),
				),
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( 'ABM_Products', 'rest_update' ),
					'permission_callback' => self::permission( 'manage', 'products' ),
				),
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( 'ABM_Products', 'rest_delete' ),
					'permission_callback' => self::permission( 'manage', 'products' ),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/orders',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( 'ABM_Orders', 'rest_list' ),
				'permission_callback' => self::permission( 'view', 'orders' ),
				'args'                => ABM_Orders::list_args(),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/orders/(?P<id>\d+)',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( 'ABM_Orders', 'rest_detail' ),
				'permission_callback' => self::permission( 'view', 'orders' ),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/orders/(?P<id>\d+)/status',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( 'ABM_Orders', 'rest_update_status' ),
				'permission_callback' => self::permission( 'manage', 'orders' ),
				'args'                => ABM_Orders::status_args(),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/me/language',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'set_language' ),
				'permission_callback' => array( __CLASS__, 'dashboard_permission' ),
				'args'                => array(
					'language' => array(
						'required'          => true,
						'validate_callback' => static function ( $v ) {
							return in_array( $v, array( 'bn', 'en' ), true );
						},
					),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/overview',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( 'ABM_Overview', 'rest' ),
				'permission_callback' => self::permission( 'view', 'overview' ),
			)
		);
	}

	public static function set_language( WP_REST_Request $r ) {
		update_user_meta( get_current_user_id(), ABM_I18n::USER_META, (string) $r['language'] );
		return new WP_REST_Response( array( 'language' => (string) $r['language'] ) );
	}

	public static function me(): WP_REST_Response {
		$user = wp_get_current_user();
		$caps = array();
		foreach ( ABM_Access::all_caps() as $cap ) {
			if ( user_can( $user, $cap ) ) {
				$caps[] = $cap;
			}
		}
		return new WP_REST_Response(
			array(
				'id'           => $user->ID,
				'display_name' => $user->display_name,
				'roles'        => array_values( (array) $user->roles ),
				'caps'         => $caps,
			)
		);
	}
}
