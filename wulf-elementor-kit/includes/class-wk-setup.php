<?php
/**
 * Setting a site up over the REST API: read and change Wulf Kit › Settings, choose the product page
 * layout, the permalinks and whether search engines may index the site, and clear the page caches.
 * For preparing a site without clicking through every screen.
 *
 * Administrators only (signed in, or with an application password), and only while Wulf Kit ›
 * Settings › Remote setup is on. Kit values go through the same checks as the settings screen, and
 * settings a request doesn't name keep their values.
 *
 *   GET  /wp-json/wulf-kit/v1/setup   { version, kit: {…}, options: {…} }  (keys are masked)
 *   POST /wp-json/wulf-kit/v1/setup   { kit: { key: value }, options: { name: value }, clear: [ "elementor", "cache" ] }
 *
 * @package WulfKit
 */

defined( 'ABSPATH' ) || exit;

class WK_Setup {

	/** Kit settings that are only ever sent back masked. */
	const SECRET = array( 'google_key' );

	/** Permalink structures this sets (WordPress's own choices). */
	const PERMALINKS = array( '', '/%postname%/', '/%year%/%monthnum%/%day%/%postname%/', '/%year%/%monthnum%/%postname%/', '/%category%/%postname%/', '/archives/%post_id%' );

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	public static function routes() {
		register_rest_route(
			'wulf-kit/v1',
			'/setup',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( __CLASS__, 'read' ),
					'permission_callback' => array( __CLASS__, 'allowed' ),
				),
				array(
					'methods'             => 'POST',
					'callback'            => array( __CLASS__, 'write' ),
					'permission_callback' => array( __CLASS__, 'allowed' ),
				),
			)
		);
	}

	public static function allowed() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return new WP_Error( 'rest_forbidden', __( 'Only administrators can set the site up.', 'wulf-kit' ), array( 'status' => rest_authorization_required_code() ) );
		}
		if ( '1' !== (string) WK_Settings::get( 'remote_setup' ) ) {
			return new WP_Error( 'wk_setup_off', __( 'Remote setup is off (Wulf Kit › Settings › Remote setup).', 'wulf-kit' ), array( 'status' => 403 ) );
		}
		return true;
	}

	/** The WordPress options this can change, each with its check (null: not accepted). */
	private static function option_rules() {
		return array(
			'permalink_structure'    => static function ( $v ) {
				return is_string( $v ) && in_array( $v, self::PERMALINKS, true ) ? $v : null;
			},
			'blog_public'            => static function ( $v ) {
				return in_array( (string) $v, array( '0', '1' ), true ) ? (int) $v : null;
			},
			'om_product_layout_page' => static function ( $v ) {
				$id = absint( $v );
				return ( 0 === $id || 'page' === get_post_type( $id ) ) ? $id : null;
			},
		);
	}

	private static function state() {
		$kit = WK_Settings::all();
		foreach ( self::SECRET as $key ) {
			if ( ! empty( $kit[ $key ] ) ) {
				$kit[ $key ] = '••••' . substr( (string) $kit[ $key ], -4 );
			}
		}
		$options = array();
		foreach ( array_keys( self::option_rules() ) as $name ) {
			$options[ $name ] = get_option( $name );
		}
		return array(
			'version' => WK_VERSION,
			'kit'     => $kit,
			'options' => $options,
		);
	}

	public static function read() {
		return rest_ensure_response( self::state() );
	}

	public static function write( WP_REST_Request $request ) {
		$body    = (array) $request->get_json_params();
		$changed = array();
		$errors  = array();
		$cleared = array();

		// Kit settings: merged into the current ones, then checked as the settings screen does.
		$kit = isset( $body['kit'] ) && is_array( $body['kit'] ) ? $body['kit'] : array();
		if ( $kit ) {
			$current = WK_Settings::all();
			$next    = $current;
			foreach ( $kit as $key => $value ) {
				$key = (string) $key;
				if ( ! array_key_exists( $key, $current ) ) {
					$errors[] = 'kit.' . $key . ': not a kit setting';
					continue;
				}
				if ( in_array( $key, self::SECRET, true ) && is_string( $value ) && 0 === strpos( $value, '••••' ) ) {
					continue; // Sent back masked: unchanged.
				}
				if ( 'hours' === $key ) {
					foreach ( (array) $value as $day => $row ) {
						if ( isset( $next['hours'][ $day ] ) && is_array( $row ) ) {
							$next['hours'][ $day ] = array_merge( $next['hours'][ $day ], $row );
						}
					}
					continue;
				}
				if ( ! is_scalar( $value ) && null !== $value ) {
					$errors[] = 'kit.' . $key . ': not text';
					continue;
				}
				$next[ $key ] = (string) $value;
			}
			$clean = WK_Settings::sanitize( $next );
			// A value the settings screen would empty (a year like 19710, a missing page) is refused, and the saved one kept.
			foreach ( $kit as $key => $value ) {
				if ( isset( $clean[ $key ] ) && is_scalar( $value ) && ! in_array( trim( (string) $value ), array( '', '0' ), true ) && '' === $clean[ $key ] && ! in_array( $key, self::SECRET, true ) ) {
					$errors[]      = 'kit.' . $key . ': not accepted';
					$clean[ $key ] = $current[ $key ];
				}
			}
			$diff = array();
			foreach ( $clean as $key => $value ) {
				if ( $value !== ( $current[ $key ] ?? null ) ) {
					$diff[] = 'kit.' . $key;
				}
			}
			if ( $diff ) {
				update_option( WK_Settings::OPTION, $clean );
				WK_Settings::flush();
				$changed = array_merge( $changed, $diff );
			}
		}

		// WordPress options, from the short list above.
		$options = isset( $body['options'] ) && is_array( $body['options'] ) ? $body['options'] : array();
		$rules   = self::option_rules();
		$rewrite = false;
		foreach ( $options as $name => $value ) {
			$name = (string) $name;
			if ( ! isset( $rules[ $name ] ) ) {
				$errors[] = 'options.' . $name . ': not one this can change';
				continue;
			}
			$clean = call_user_func( $rules[ $name ], $value );
			if ( null === $clean ) {
				$errors[] = 'options.' . $name . ': not accepted';
				continue;
			}
			if ( (string) get_option( $name ) === (string) $clean ) {
				continue;
			}
			if ( 'permalink_structure' === $name ) {
				global $wp_rewrite;
				$wp_rewrite->set_permalink_structure( $clean );
			} else {
				update_option( $name, $clean );
			}
			$changed[] = 'options.' . $name;
			if ( in_array( $name, array( 'permalink_structure', 'om_product_layout_page' ), true ) ) {
				$rewrite = true;
			}
		}
		if ( $rewrite ) {
			flush_rewrite_rules( false );
		}

		// Caches: Elementor's built CSS, and the page cache (cleared after any change too).
		$clear = isset( $body['clear'] ) ? array_map( 'strval', (array) $body['clear'] ) : array();
		if ( in_array( 'elementor', $clear, true ) && class_exists( '\Elementor\Plugin' ) && isset( \Elementor\Plugin::$instance->files_manager ) ) {
			\Elementor\Plugin::$instance->files_manager->clear_cache();
			$cleared[] = 'elementor';
		}
		if ( $changed || in_array( 'cache', $clear, true ) ) {
			do_action( 'litespeed_purge_all' );
			if ( function_exists( 'wp_cache_flush' ) ) {
				wp_cache_flush();
			}
			$cleared[] = 'cache';
		}

		return rest_ensure_response( array_merge( self::state(), array( 'changed' => $changed, 'errors' => $errors, 'cleared' => $cleared ) ) );
	}
}
