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
 * A new version of this kit or of the OM Catalog plugin, the same as Plugins › Add New › Upload
 * Plugin › Replace current with uploaded. Only those two plugins, and only for administrators who
 * may install plugins. The zip is the request's body, or one uploaded to the Media Library (it is
 * deleted afterwards). The plugin stays active, and the caches are cleared.
 *
 *   POST /wp-json/wulf-kit/v1/setup/plugin?plugin=wulf-elementor-kit   (body: the zip, Content-Type: application/zip)
 *   POST /wp-json/wulf-kit/v1/setup/plugin?plugin=om-catalog-integration&attachment=123
 *
 * A page's Elementor sections, read and saved the way the Elementor editor saves them: the page's
 * CSS and cached sections are rebuilt and WordPress keeps a revision, so Elementor › History ›
 * Revisions can put the page back as it was. Only pages, and only for administrators who may edit
 * the page.
 *
 *   GET  /wp-json/wulf-kit/v1/setup/page?id=123   { id, title, status, link, elements: […] }
 *   POST /wp-json/wulf-kit/v1/setup/page          { id: 123, elements: […] }
 *
 * Blog posts filed under categories, each post's categories replaced with the ones given. The posts
 * themselves aren't saved, so their "last updated" date (which search engines read) stays as it was.
 * Up to 300 posts a request, for administrators who may edit others' posts and manage categories.
 *
 *   POST /wp-json/wulf-kit/v1/setup/categories    { posts: { "123": [ 11 ], "124": [ 10, 12 ] } }
 *
 * @package WulfKit
 */

defined( 'ABSPATH' ) || exit;

class WK_Setup {

	/** Kit settings that are only ever sent back masked. */
	const SECRET = array( 'google_key' );

	/** The plugins this can install a new version of: folder => the name in its main file's header. */
	const PLUGINS = array(
		'wulf-elementor-kit'     => 'Wulf Elementor Kit',
		'om-catalog-integration' => 'Overnight Mountings Catalog Integration',
	);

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
		register_rest_route(
			'wulf-kit/v1',
			'/setup/page',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( __CLASS__, 'page_read' ),
					'permission_callback' => array( __CLASS__, 'may_edit_page' ),
					'args'                => array(
						'id' => array(
							'required' => true,
							'type'     => 'integer',
							'minimum'  => 1,
						),
					),
				),
				array(
					'methods'             => 'POST',
					'callback'            => array( __CLASS__, 'page_write' ),
					'permission_callback' => array( __CLASS__, 'may_edit_page' ),
					'args'                => array(
						'id' => array(
							'required' => true,
							'type'     => 'integer',
							'minimum'  => 1,
						),
					),
				),
			)
		);
		register_rest_route(
			'wulf-kit/v1',
			'/setup/categories',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'categories' ),
				'permission_callback' => array( __CLASS__, 'may_file_posts' ),
			)
		);
		register_rest_route(
			'wulf-kit/v1',
			'/setup/plugin',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'install' ),
				'permission_callback' => array( __CLASS__, 'may_install' ),
				'args'                => array(
					'plugin'     => array(
						'required' => true,
						'type'     => 'string',
						'enum'     => array_keys( self::PLUGINS ),
					),
					'attachment' => array(
						'type'    => 'integer',
						'minimum' => 1,
					),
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

	public static function may_install() {
		$ok = self::allowed();
		if ( true !== $ok ) {
			return $ok;
		}
		if ( ! current_user_can( 'install_plugins' ) || ! current_user_can( 'update_plugins' ) ) {
			return new WP_Error( 'rest_forbidden', __( 'Only administrators who may install plugins can do this.', 'wulf-kit' ), array( 'status' => 403 ) );
		}
		return true;
	}

	public static function may_file_posts() {
		$ok = self::allowed();
		if ( true !== $ok ) {
			return $ok;
		}
		if ( ! current_user_can( 'edit_others_posts' ) || ! current_user_can( 'manage_categories' ) ) {
			return new WP_Error( 'rest_forbidden', __( 'Only administrators who may edit posts and manage categories can do this.', 'wulf-kit' ), array( 'status' => 403 ) );
		}
		return true;
	}

	/**
	 * Files posts under categories: { posts: { "123": [ 11 ] } } replaces post 123's categories with
	 * category 11. Only blog posts, only categories that exist. A post with a problem is left as it was
	 * and named under "errors"; the rest are filed. The posts aren't saved, so their dates don't move.
	 */
	public static function categories( WP_REST_Request $request ) {
		$body  = (array) $request->get_json_params();
		$posts = isset( $body['posts'] ) && is_array( $body['posts'] ) ? $body['posts'] : array();
		if ( ! $posts || count( $posts ) > 300 ) {
			return new WP_Error( 'wk_bad_posts', __( 'Send 1 to 300 posts as { "posts": { "post ID": [ category IDs ] } }.', 'wulf-kit' ), array( 'status' => 400 ) );
		}
		$filed  = array();
		$errors = array();
		foreach ( $posts as $id => $cats ) {
			$id   = absint( $id );
			$post = $id ? get_post( $id ) : null;
			if ( ! $post || 'post' !== $post->post_type || ! current_user_can( 'edit_post', $id ) ) {
				$errors[ (string) $id ] = 'not a blog post you may edit';
				continue;
			}
			$ids = array();
			foreach ( is_array( $cats ) ? $cats : array( $cats ) as $cat ) {
				$term = get_term( absint( $cat ), 'category' );
				if ( ! $term || is_wp_error( $term ) ) {
					$errors[ (string) $id ] = 'there is no category ' . absint( $cat );
					continue 2;
				}
				$ids[] = (int) $term->term_id;
			}
			if ( ! $ids ) {
				$errors[ (string) $id ] = 'no categories given';
				continue;
			}
			$set = wp_set_post_categories( $id, array_unique( $ids ), false );
			if ( false === $set || is_wp_error( $set ) ) {
				$errors[ (string) $id ] = 'not saved';
				continue;
			}
			$filed[ (string) $id ] = array_map( 'intval', wp_get_post_categories( $id ) );
		}
		return rest_ensure_response(
			array(
				'filed'   => count( $filed ),
				'posts'   => $filed,
				'errors'  => $errors,
				'cleared' => $filed ? self::clear( array( 'cache' ) ) : array(),
			)
		);
	}

	public static function may_edit_page( WP_REST_Request $request ) {
		$ok = self::allowed();
		if ( true !== $ok ) {
			return $ok;
		}
		$id = (int) $request['id'];
		if ( ! current_user_can( 'edit_post', $id ) ) {
			return new WP_Error( 'rest_forbidden', __( 'You may not edit this page.', 'wulf-kit' ), array( 'status' => 403 ) );
		}
		return true;
	}

	/** The page's Elementor document, or an error when it isn't a page Elementor can edit. */
	private static function page_document( $id ) {
		$post = get_post( (int) $id );
		if ( ! $post || 'page' !== $post->post_type ) {
			return new WP_Error( 'wk_no_page', __( 'There is no page with that ID.', 'wulf-kit' ), array( 'status' => 404 ) );
		}
		if ( ! class_exists( '\Elementor\Plugin' ) || ! isset( \Elementor\Plugin::$instance->documents ) ) {
			return new WP_Error( 'wk_no_elementor', __( 'Elementor is not active.', 'wulf-kit' ), array( 'status' => 409 ) );
		}
		$doc = \Elementor\Plugin::$instance->documents->get( $post->ID, false );
		if ( ! $doc ) {
			return new WP_Error( 'wk_no_document', __( 'Elementor cannot edit this page.', 'wulf-kit' ), array( 'status' => 409 ) );
		}
		return $doc;
	}

	public static function page_read( WP_REST_Request $request ) {
		$doc = self::page_document( $request['id'] );
		if ( is_wp_error( $doc ) ) {
			return $doc;
		}
		$post = $doc->get_post();
		return rest_ensure_response(
			array(
				'id'       => $post->ID,
				'title'    => get_the_title( $post ),
				'status'   => $post->post_status,
				'link'     => get_permalink( $post ),
				'elements' => $doc->is_built_with_elementor() ? (array) $doc->get_elements_data() : array(),
			)
		);
	}

	/** Saves the page's sections through Elementor, with a revision, and clears the page caches. */
	public static function page_write( WP_REST_Request $request ) {
		$doc = self::page_document( $request['id'] );
		if ( is_wp_error( $doc ) ) {
			return $doc;
		}
		$body     = (array) $request->get_json_params();
		$elements = $body['elements'] ?? null;
		if ( ! is_array( $elements ) || ( $elements && array_keys( $elements ) !== range( 0, count( $elements ) - 1 ) ) ) {
			return new WP_Error( 'wk_bad_elements', __( 'Send the page\'s sections as a list in "elements".', 'wulf-kit' ), array( 'status' => 400 ) );
		}
		foreach ( $elements as $el ) {
			if ( ! is_array( $el ) || empty( $el['id'] ) || empty( $el['elType'] ) ) {
				return new WP_Error( 'wk_bad_elements', __( 'Every section needs an id and an elType.', 'wulf-kit' ), array( 'status' => 400 ) );
			}
		}
		if ( ! $doc->is_built_with_elementor() ) {
			$doc->set_is_built_with_elementor( true );
		}
		if ( ! $doc->save( array( 'elements' => $elements ) ) ) {
			return new WP_Error( 'wk_not_saved', __( 'Elementor did not save the page.', 'wulf-kit' ), array( 'status' => 500 ) );
		}
		$post = $doc->get_post();
		$revs = wp_get_post_revisions( $post->ID, array( 'numberposts' => 1, 'fields' => 'ids' ) );
		do_action( 'litespeed_purge_post', $post->ID );
		return rest_ensure_response(
			array(
				'id'       => $post->ID,
				'saved'    => true,
				'revision' => $revs ? (int) reset( $revs ) : 0,
				'sections' => count( $elements ),
				'cleared'  => self::clear( array( 'cache' ) ),
			)
		);
	}

	/** The WordPress options this can change, each with its check (null: not accepted). */
	private static function option_rules() {
		$rules = array(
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
			// Rank Math stays switched off until its account step is skipped (or the site is connected);
			// its own settings are then set through its own REST routes.
			'rank_math_registration_skip' => static function ( $v ) {
				return in_array( (string) $v, array( '0', '1' ), true ) ? (int) $v : null;
			},
			'rank_math_wizard_completed'  => static function ( $v ) {
				return in_array( (string) $v, array( '0', '1' ), true ) ? (int) $v : null;
			},
			// The page WordPress links as the privacy policy (footers, forms, the data tools).
			'wp_page_for_privacy_policy'  => static function ( $v ) {
				$id = absint( $v );
				return ( 0 === $id || 'page' === get_post_type( $id ) ) ? $id : null;
			},
			// The OM catalog: where its inquiries are emailed, the searches its boxes suggest, and
			// where leads go (the CRM settings that aren't secret; the token is entered on its
			// Settings page, never sent here).
			'om_inquiry_email'            => static function ( $v ) {
				$v = trim( (string) $v );
				return '' === $v || is_email( $v ) ? sanitize_email( $v ) : null;
			},
			'om_popular_searches'         => static function ( $v ) {
				return is_string( $v ) && strlen( $v ) <= 400 ? sanitize_text_field( $v ) : null;
			},
			'om_crm_mode'                 => static function ( $v ) {
				return in_array( (string) $v, array( 'off', 'ghl', 'webhook', 'both' ), true ) ? (string) $v : null;
			},
			'om_crm_ghl_location'         => static function ( $v ) {
				return is_string( $v ) && preg_match( '/^[A-Za-z0-9]{0,64}$/', $v ) ? $v : null;
			},
			'om_crm_ghl_pipeline'         => static function ( $v ) {
				return is_string( $v ) && preg_match( '/^[A-Za-z0-9-]{0,64}$/', $v ) ? $v : null;
			},
			'om_crm_ghl_stage'            => static function ( $v ) {
				return is_string( $v ) && preg_match( '/^[A-Za-z0-9-]{0,64}$/', $v ) ? $v : null;
			},
			'om_crm_tags'                 => static function ( $v ) {
				return is_string( $v ) && strlen( $v ) <= 200 ? sanitize_text_field( $v ) : null;
			},
			'om_crm_source'               => static function ( $v ) {
				return is_string( $v ) && strlen( $v ) <= 60 ? sanitize_text_field( $v ) : null;
			},
		);
		// Which kinds of lead go to the CRM, stored as the catalog's own settings store them ('1' / '0').
		$flag = static function ( $v ) {
			return in_array( (string) $v, array( '0', '1' ), true ) ? (string) $v : null;
		};
		foreach ( array( 'om_crm_ev_inquiry', 'om_crm_ev_saved', 'om_crm_ev_design', 'om_crm_ev_hint', 'om_crm_ghl_fields_on' ) as $key ) {
			$rules[ $key ] = $flag;
		}
		return $rules;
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

	public static function read( $request = null ) {
		$state = self::state();
		// The OM catalog's connection, as its own Settings page shows it (read only). With ?om_line=…&om_style=…
		// it also looks one product up, so a page that shows "temporarily unavailable" can be explained.
		if ( class_exists( 'OM_API_Client' ) ) {
			$st          = OM_API_Client::status();
			$state['om'] = array(
				'ok_at'    => empty( $st['ok_at'] ) ? null : gmdate( 'Y-m-d H:i:s', (int) $st['ok_at'] ) . ' UTC',
				'err_at'   => empty( $st['err_at'] ) ? null : gmdate( 'Y-m-d H:i:s', (int) $st['err_at'] ) . ' UTC',
				'err_msg'  => (string) ( $st['err_msg'] ?? '' ),
				'err_on'   => (string) ( $st['err_on'] ?? '' ),
				'err_code' => (int) ( $st['err_code'] ?? 0 ),
				'failing'  => ! empty( $st['failing'] ),
				'paused'   => method_exists( 'OM_API_Client', 'paused' ) && OM_API_Client::paused(),
			);
			// Its background refresh: when it last ran and what it did, and when it runs next.
			$fmt  = static function ( $t ) {
				return $t ? gmdate( 'Y-m-d H:i:s', (int) $t ) . ' UTC' : null;
			};
			$warm = (array) get_option( 'om_warm_status', array() );
			$state['om']['warm'] = array(
				'on'      => '1' === (string) get_option( 'om_warm_cache', '1' ),
				'ran'     => $fmt( $warm['time'] ?? 0 ),
				'pages'   => (int) ( $warm['pages'] ?? 0 ),
				'tracked' => (int) ( $warm['tracked'] ?? 0 ),
				'secs'    => (int) ( $warm['secs'] ?? 0 ),
				'skipped' => $fmt( $warm['skipped'] ?? 0 ),
				'next'    => $fmt( wp_next_scheduled( 'om_catalog_warm' ) ),
			);
			// Its calls to Overnight Mountings per minute (newest first) and what made them.
			if ( method_exists( 'OM_API_Client', 'calls' ) ) {
				$state['om']['calls'] = array_slice( OM_API_Client::calls(), 0, 30, true );
			}
			$line  = $request instanceof WP_REST_Request ? sanitize_title( (string) $request->get_param( 'om_line' ) ) : '';
			$style = $request instanceof WP_REST_Request ? sanitize_text_field( (string) $request->get_param( 'om_style' ) ) : '';
			if ( '' !== $line && '' !== $style ) {
				$p                    = OM_API_Client::get_product_by_style( $line, $style );
				$state['om']['probe'] = is_wp_error( $p )
					? array( 'error' => $p->get_error_code(), 'message' => $p->get_error_message(), 'status' => (int) ( ( (array) $p->get_error_data() )['status'] ?? 0 ) )
					: array( 'found' => (string) ( $p['styleNumber'] ?? $style ) );
			}
		}
		return rest_ensure_response( $state );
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
				// A key that isn't an API key is refused too (the saved one stays); the value is never echoed.
				if ( in_array( $key, self::SECRET, true ) && is_scalar( $value ) && '' !== trim( (string) $value ) && 0 !== strpos( (string) $value, '••••' ) && ( $clean[ $key ] ?? '' ) !== trim( (string) $value ) ) {
					$errors[] = 'kit.' . $key . ': not accepted';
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
		$clear   = isset( $body['clear'] ) ? array_map( 'strval', (array) $body['clear'] ) : array();
		$cleared = self::clear( $changed ? array_merge( $clear, array( 'cache' ) ) : $clear );

		return rest_ensure_response( array_merge( self::state(), array( 'changed' => $changed, 'errors' => $errors, 'cleared' => $cleared ) ) );
	}

	/** Clears Elementor's built CSS ("elementor") and the page cache ("cache"); returns what it cleared. */
	private static function clear( array $what ) {
		$cleared = array();
		if ( in_array( 'elementor', $what, true ) && class_exists( '\Elementor\Plugin' ) && isset( \Elementor\Plugin::$instance->files_manager ) ) {
			\Elementor\Plugin::$instance->files_manager->clear_cache();
			$cleared[] = 'elementor';
		}
		if ( in_array( 'cache', $what, true ) ) {
			do_action( 'litespeed_purge_all' );
			if ( function_exists( 'wp_cache_flush' ) ) {
				wp_cache_flush();
			}
			$cleared[] = 'cache';
		}
		return $cleared;
	}

	/* ------------------------------------------------------------------
	 * A new version of the kit or the OM Catalog plugin
	 * ------------------------------------------------------------------ */

	public static function install( WP_REST_Request $request ) {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/misc.php';
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';

		$slug = (string) $request['plugin'];
		$file = $slug . '/' . $slug . '.php';

		// A copy of the zip to unpack: the upgrader deletes the file it unpacks.
		$attachment = (int) $request['attachment'];
		$tmp        = wp_tempnam( $slug . '.zip' );
		if ( $attachment ) {
			$source = get_attached_file( $attachment );
			$ok     = $tmp && $source && 'zip' === strtolower( pathinfo( $source, PATHINFO_EXTENSION ) ) && copy( $source, $tmp );
		} else {
			$body = $request->get_body();
			$ok   = $tmp && '' !== $body && false !== file_put_contents( $tmp, $body ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			unset( $body );
		}
		if ( ! $ok ) {
			self::remove( $tmp );
			return new WP_Error( 'wk_no_zip', __( 'Send the plugin zip as the body (Content-Type: application/zip), or the ID of a zip in the Media Library as attachment.', 'wulf-kit' ), array( 'status' => 400 ) );
		}
		$zip = self::check_zip( $tmp, $slug );
		if ( is_wp_error( $zip ) ) {
			self::remove( $tmp );
			return $zip;
		}

		$path   = WP_PLUGIN_DIR . '/' . $file;
		$from   = file_exists( $path ) ? get_plugin_data( $path, false, false )['Version'] : '';
		$active = is_plugin_active( $file );

		ob_start(); // Nothing the upgrader prints (a filesystem form, say) may end up in the JSON.
		$skin     = new WP_Ajax_Upgrader_Skin();
		$upgrader = new Plugin_Upgrader( $skin );
		$result   = $upgrader->install( $tmp, array( 'overwrite_package' => true ) );
		ob_end_clean();
		self::remove( $tmp );

		if ( true !== $result ) {
			$error = is_wp_error( $result ) ? $result : $skin->get_errors();
			return new WP_Error(
				'wk_install_failed',
				is_wp_error( $error ) && $error->has_errors() ? $error->get_error_message() : __( 'The plugin couldn\'t be installed.', 'wulf-kit' ),
				array(
					'status'   => 500,
					'messages' => $skin->get_upgrade_messages(),
				)
			);
		}

		wp_clean_plugins_cache();
		if ( $active && ! is_plugin_active( $file ) ) {
			activate_plugin( $file );
		}
		if ( $attachment ) {
			wp_delete_attachment( $attachment, true );
		}

		return rest_ensure_response(
			array(
				'plugin'   => $file,
				'from'     => $from,
				'to'       => $zip['version'],
				'active'   => is_plugin_active( $file ),
				'messages' => $skin->get_upgrade_messages(),
				'cleared'  => self::clear( array( 'elementor', 'cache' ) ),
			)
		);
	}

	/** The zip holds the named plugin and nothing else: [ 'version' => … ], or an error. */
	private static function check_zip( $zip_file, $slug ) {
		if ( ! class_exists( 'ZipArchive' ) ) {
			return new WP_Error( 'wk_zip', __( 'This server can\'t read zip files (PHP ZipArchive).', 'wulf-kit' ), array( 'status' => 500 ) );
		}
		$zip = new ZipArchive();
		if ( true !== $zip->open( $zip_file ) ) {
			return new WP_Error( 'wk_zip', __( 'That isn\'t a zip file.', 'wulf-kit' ), array( 'status' => 400 ) );
		}
		$main = '';
		for ( $i = 0; $i < $zip->numFiles; $i++ ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
			$name = str_replace( '\\', '/', (string) $zip->getNameIndex( $i ) );
			if ( 0 !== strpos( $name, $slug . '/' ) || false !== strpos( $name, '..' ) ) {
				$zip->close();
				/* translators: %s: the plugin's folder */
				return new WP_Error( 'wk_zip', sprintf( __( 'Everything in the zip must be in its %s folder.', 'wulf-kit' ), $slug ), array( 'status' => 400 ) );
			}
			if ( $slug . '/' . $slug . '.php' === $name ) {
				$main = (string) $zip->getFromIndex( $i, 8192 );
			}
		}
		$zip->close();
		if ( ! preg_match( '/^[ \t\/*#@]*Plugin Name:(.*)$/mi', $main, $title ) || trim( $title[1] ) !== self::PLUGINS[ $slug ] || ! preg_match( '/^[ \t\/*#@]*Version:(.*)$/mi', $main, $version ) ) {
			/* translators: %s: the plugin's name */
			return new WP_Error( 'wk_zip', sprintf( __( 'The zip doesn\'t hold %s.', 'wulf-kit' ), self::PLUGINS[ $slug ] ), array( 'status' => 400 ) );
		}
		return array( 'version' => trim( $version[1] ) );
	}

	private static function remove( $file ) {
		if ( $file && file_exists( $file ) ) {
			wp_delete_file( $file );
		}
	}
}
