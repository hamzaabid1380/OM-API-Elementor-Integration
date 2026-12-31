<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Search tags for the catalog: product titles and descriptions, and the canonical, robots and
 * title of the views a catalog, ring builder or diamond search adds to its page.
 *
 * These blocks sit on ordinary pages, and their views are that page with parameters: page 2 of a
 * list (?om_page=2), another line of a several-line catalog (?om_line=…), filters, sorting and
 * "show more" (?om_style=…, ?om_shape=…, ?om_metal=…, ?om_price=…, ?om_sort=…, ?om_upto=…), a search
 * (?om_q=…), ring builder designs (?rb_…, ?g_…) and diamond filters (?od_…). WordPress and Rank
 * Math name the bare page as the canonical of every one of them, which tells search engines that
 * page 2 is page 1, so designs listed only on later pages drop out of search.
 *
 * - Page 2 on, and another line, name themselves; page 2 on also get "Page 2" in their title.
 * - Filters, sorting and "show more" name the list without them.
 * - A search, a ring builder design and diamond filters are "noindex, follow" (the crawl guard
 *   keeps most crawlers off them as well).
 *
 * Works with WordPress's own tags and with Rank Math's. Filters: "om_seo_canonical",
 * "om_seo_noindex", "om_product_seo_title" and "om_product_seo_description".
 */
class OM_SEO {

	/** Choices that only filter, sort or lengthen a list. */
	const NARROW = array( 'om_style', 'om_shape', 'om_metal', 'om_price', 'om_pmin', 'om_pmax', 'om_sort', 'om_upto' );

	/** Transient: which page lists each product line (see line_page()). */
	const LINE_PAGES = 'om_line_pages';

	public static function init() {
		add_filter( 'get_canonical_url', array( __CLASS__, 'core_canonical' ), 20, 2 );
		add_filter( 'wp_robots', array( __CLASS__, 'core_robots' ), 20 );
		add_filter( 'document_title_parts', array( __CLASS__, 'core_title_parts' ), 20 );
		add_filter( 'rank_math/frontend/canonical', array( __CLASS__, 'rank_math_canonical' ), 20 );
		add_filter( 'rank_math/frontend/robots', array( __CLASS__, 'rank_math_robots' ), 20 );
		add_filter( 'rank_math/frontend/title', array( __CLASS__, 'rank_math_title' ), 20 );
		// A page saved, trashed or deleted may add or drop a catalog.
		add_action( 'save_post_page', array( __CLASS__, 'forget_line_pages' ) );
		add_action( 'elementor/document/after_save', array( __CLASS__, 'forget_line_pages' ) );
		add_action( 'trashed_post', array( __CLASS__, 'forget_line_pages' ) );
		add_action( 'untrashed_post', array( __CLASS__, 'forget_line_pages' ) );
		add_action( 'deleted_post', array( __CLASS__, 'forget_line_pages' ) );
		add_action( 'update_option_page_on_front', array( __CLASS__, 'forget_line_pages' ) );
	}

	/** Is Rank Math printing the search tags? */
	public static function rank_math() {
		return defined( 'RANK_MATH_VERSION' ) && class_exists( '\RankMath\Helper' );
	}

	/** Rank Math's title separator ("-" when it has none). */
	public static function rank_math_separator() {
		$sep = self::rank_math() ? trim( (string) \RankMath\Helper::get_settings( 'titles.title_separator', '-' ) ) : '';
		return '' !== $sep ? $sep : '-';
	}

	/* ------------------------------------------------------------------
	 * Views of a page
	 * ------------------------------------------------------------------ */

	/**
	 * This request's view of its page: 'args' (what the canonical adds to the bare page),
	 * 'noindex' and 'page' (the list's page number). Null on any other request.
	 */
	public static function view() {
		static $view = false;
		if ( is_admin() || ! did_action( 'wp' ) ) {
			return null;
		}
		if ( false === $view ) {
			$view = self::read_view();
		}
		return $view;
	}

	private static function read_view() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only view state.
		$get = empty( $_GET ) ? array() : wp_unslash( $_GET );
		if ( ! $get || ! is_singular() ) {
			return null;
		}
		$set = function ( $key ) use ( $get ) {
			return isset( $get[ $key ] ) && is_scalar( $get[ $key ] ) && '' !== trim( (string) $get[ $key ] );
		};

		$hidden = array_merge( OM_Ring_Builder::PARAMS, OM_Diamonds::PARAMS, OM_Diamond_Guide::PARAMS, array( 'om_q' ) );
		$ours   = array_merge( $hidden, OM_Shortcodes::STATE_PARAMS );
		$found  = array_filter( $ours, $set );
		if ( ! $found ) {
			return null;
		}

		$view = array(
			'args'    => array(),
			'noindex' => (bool) array_intersect( $found, $hidden ),
			'page'    => 1,
		);
		if ( ! $view['noindex'] ) {
			$lines = self::catalog_lines( get_queried_object_id() );
			if ( null !== $lines ) {
				$narrowed = (bool) array_intersect( $found, self::NARROW );
				$page     = ! $narrowed && $set( 'om_page' ) ? max( 1, absint( $get['om_page'] ) ) : 1;
				if ( count( $lines ) > 1 ) {
					// A several-line catalog: its own links always carry the line.
					$line = $set( 'om_line' ) ? sanitize_title( (string) $get['om_line'] ) : '';
					$line = in_array( $line, $lines, true ) ? $line : $lines[0];
					if ( $line !== $lines[0] || $page > 1 ) {
						$view['args']['om_line'] = $line;
					}
				}
				if ( $page > 1 ) {
					$view['args']['om_page'] = $page;
					$view['page']            = $page;
				}
			}
		}
		$view['noindex'] = (bool) apply_filters( 'om_seo_noindex', $view['noindex'], $get );
		return $view;
	}

	/**
	 * The product lines of the first catalog on a page, main line first; null when the page has
	 * none (then page 2 of a list can't be told from a stray parameter).
	 */
	private static function catalog_lines( $post_id ) {
		$post_id = (int) $post_id;
		if ( ! $post_id ) {
			return null;
		}
		$data = get_post_meta( $post_id, '_elementor_data', true );
		if ( is_string( $data ) && false !== strpos( $data, '"om_catalog_widget"' ) ) {
			$settings = self::find_widget( json_decode( $data, true ), 'om_catalog_widget' );
			if ( null !== $settings ) {
				// The widget's own default when the line was never changed.
				$lines = array( sanitize_title( (string) ( $settings['product_line'] ?? 'engagement-rings' ) ) );
				if ( ! empty( $settings['extra_lines'] ) && is_array( $settings['extra_lines'] ) ) {
					$lines = array_values( array_unique( array_merge( $lines, array_map( 'sanitize_title', array_map( 'strval', $settings['extra_lines'] ) ) ) ) );
				}
				return $lines;
			}
		}
		$post = get_post( $post_id );
		if ( $post && has_shortcode( (string) $post->post_content, 'om_catalog' ) && preg_match( '/' . get_shortcode_regex( array( 'om_catalog' ) ) . '/', (string) $post->post_content, $m ) ) {
			$atts  = shortcode_parse_atts( $m[3] );
			$atts  = is_array( $atts ) ? $atts : array();
			$lines = array_values( array_unique( array_filter( array_map( 'sanitize_title', explode( ',', (string) ( $atts['lines'] ?? ( $atts['line'] ?? '' ) ) ) ) ) ) );
			return $lines ? $lines : array( '' );
		}
		return null;
	}

	/* ------------------------------------------------------------------
	 * The page that lists a product line
	 * ------------------------------------------------------------------ */

	/**
	 * The page that lists a product line, for a product page's breadcrumb and its line label:
	 * 'id', 'url' and 'title'. A published page whose first catalog shows the line first wins,
	 * the one listing the fewest lines when several do ("Earrings" over a catalogue of every
	 * line); failing that, a page that lists it among other lines (its address then carries
	 * ?om_line=…). The home page and the product layout page don't count. Null when no page
	 * lists the line. Filter: "om_line_page".
	 */
	public static function line_page( $line ) {
		$line = sanitize_title( (string) $line );
		$map  = get_transient( self::LINE_PAGES );
		if ( ! is_array( $map ) ) {
			$map = self::find_line_pages();
			set_transient( self::LINE_PAGES, $map, DAY_IN_SECONDS );
		}
		$page = null;
		if ( '' !== $line && ! empty( $map[ $line ]['id'] ) && 'publish' === get_post_status( (int) $map[ $line ]['id'] ) ) {
			$id    = (int) $map[ $line ]['id'];
			$url   = (string) get_permalink( $id );
			$title = self::rank_math() ? trim( (string) get_post_meta( $id, 'rank_math_breadcrumb_title', true ) ) : '';
			if ( '' !== $url ) {
				$page = array(
					'id'    => $id,
					'url'   => empty( $map[ $line ]['main'] ) ? add_query_arg( 'om_line', $line, $url ) : $url,
					// The name Rank Math gives the page in its own breadcrumbs.
					'title' => '' !== $title ? $title : wp_strip_all_tags( get_the_title( $id ) ),
				);
			}
		}
		$page = apply_filters( 'om_line_page', $page, $line );
		return is_array( $page ) && ! empty( $page['url'] ) && ! empty( $page['title'] ) ? $page : null;
	}

	/** Forget which page lists each line (a page with a catalog may have changed). */
	public static function forget_line_pages() {
		delete_transient( self::LINE_PAGES );
	}

	/** line => array( 'id', 'main', 'rank' ), from the published pages that hold a catalog. */
	private static function find_line_pages() {
		global $wpdb;
		$ids = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- cached in a transient by the caller.
			$wpdb->prepare(
				"SELECT p.ID FROM {$wpdb->posts} p LEFT JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = '_elementor_data'
				WHERE p.post_type = 'page' AND p.post_status = 'publish' AND ( m.meta_value LIKE %s OR p.post_content LIKE %s )
				ORDER BY p.menu_order, p.ID LIMIT 300",
				'%' . $wpdb->esc_like( 'om_catalog_widget' ) . '%',
				'%' . $wpdb->esc_like( '[om_catalog' ) . '%'
			)
		);
		$skip = array( (int) get_option( 'page_on_front' ), (int) get_option( 'om_product_layout_page', 0 ) );
		$map  = array();
		foreach ( array_unique( array_map( 'intval', (array) $ids ) ) as $id ) {
			$lines = in_array( $id, $skip, true ) ? null : self::catalog_lines( $id );
			foreach ( array_values( (array) $lines ) as $i => $line ) {
				if ( '' === $line ) {
					continue;
				}
				// The line shown first beats one behind a switch; then the page with fewest lines.
				$rank = ( 0 === $i ? 0 : 1000 ) + count( $lines );
				if ( ! isset( $map[ $line ] ) || $rank < $map[ $line ]['rank'] ) {
					$map[ $line ] = array(
						'id'   => $id,
						'main' => 0 === $i,
						'rank' => $rank,
					);
				}
			}
		}
		return $map;
	}

	/** The settings of the first widget of a type in Elementor's page data. */
	private static function find_widget( $elements, $type ) {
		foreach ( (array) $elements as $el ) {
			if ( ! is_array( $el ) ) {
				continue;
			}
			if ( $type === ( $el['widgetType'] ?? '' ) ) {
				return is_array( $el['settings'] ?? null ) ? $el['settings'] : array();
			}
			if ( ! empty( $el['elements'] ) ) {
				$found = self::find_widget( $el['elements'], $type );
				if ( null !== $found ) {
					return $found;
				}
			}
		}
		return null;
	}

	/** The canonical of this view, from the page's own. */
	private static function view_canonical( $base ) {
		$view = self::view();
		$url  = $view['args'] ? add_query_arg( $view['args'], $base ) : $base;
		return (string) apply_filters( 'om_seo_canonical', $url, $base, $view );
	}

	/** WordPress's canonical (printed for pages and posts). */
	public static function core_canonical( $canonical_url, $post ) {
		if ( ! self::view() || ! $post || (int) $post->ID !== (int) get_queried_object_id() || ! $canonical_url ) {
			return $canonical_url;
		}
		return self::view_canonical( $canonical_url );
	}

	/** Rank Math's canonical. One set by hand in Rank Math (another address) is kept. */
	public static function rank_math_canonical( $canonical ) {
		if ( ! self::view() || ! is_string( $canonical ) || '' === $canonical ) {
			return $canonical;
		}
		$own = get_permalink( get_queried_object_id() );
		if ( is_front_page() ) {
			$own = home_url( '/' );
		}
		if ( ! $own || untrailingslashit( strtok( $canonical, '?' ) ) !== untrailingslashit( strtok( (string) $own, '?' ) ) ) {
			return $canonical;
		}
		return self::view_canonical( $canonical );
	}

	public static function core_robots( $robots ) {
		$view = self::view();
		if ( $view && $view['noindex'] ) {
			$robots['noindex'] = true;
			if ( empty( $robots['nofollow'] ) ) {
				$robots['follow'] = true;
			}
		}
		return $robots;
	}

	public static function rank_math_robots( $robots ) {
		$view = self::view();
		if ( $view && $view['noindex'] && is_array( $robots ) ) {
			$robots['index'] = 'noindex';
			if ( empty( $robots['follow'] ) ) {
				$robots['follow'] = 'follow';
			}
		}
		return $robots;
	}

	/** "Page 2" in the title of a list's later pages, as WordPress does for its own. */
	public static function core_title_parts( $parts ) {
		$view = self::view();
		if ( $view && $view['page'] > 1 && is_array( $parts ) ) {
			// Right after the page's own title, where WordPress puts it.
			$title = array_intersect_key( $parts, array( 'title' => 1 ) );
			$rest  = array_diff_key( $parts, array( 'title' => 1, 'page' => 1 ) );
			/* translators: %s: page number. */
			$parts = $title + array( 'page' => sprintf( __( 'Page %s', 'om-catalog' ), number_format_i18n( $view['page'] ) ) ) + $rest;
		}
		return $parts;
	}

	public static function rank_math_title( $title ) {
		$view = self::view();
		if ( $view && $view['page'] > 1 && '' !== trim( (string) $title ) ) {
			$sep = self::rank_math_separator();
			/* translators: %s: page number. */
			$page = ' ' . $sep . ' ' . sprintf( __( 'Page %s', 'om-catalog' ), number_format_i18n( $view['page'] ) );
			$site = ' ' . $sep . ' ' . wp_strip_all_tags( (string) get_bloginfo( 'name' ) );
			// Right after the page's own title, before the site name, where WordPress puts it.
			if ( strlen( $title ) > strlen( $site ) && substr( $title, -strlen( $site ) ) === $site ) {
				$title = substr( $title, 0, -strlen( $site ) ) . $page . $site;
			} else {
				$title .= $page;
			}
		}
		return $title;
	}

	/* ------------------------------------------------------------------
	 * Products
	 * ------------------------------------------------------------------ */

	/**
	 * The centre stone a design is made for: 'shape' ("Oval") and 'carat' (2.0, or null), from the
	 * product's own fields or the single stone in its stone list. An empty shape when it has none
	 * (bands, studs and other pieces with several stones).
	 */
	public static function center_stone( $product ) {
		$shape = '';
		$carat = null;
		foreach ( array( 'shape', 'center_shape', 'center_stone_shape' ) as $key ) {
			if ( ! empty( $product[ $key ] ) && is_string( $product[ $key ] ) ) {
				$shape = $product[ $key ];
				break;
			}
		}
		foreach ( (array) ( $product['stone_breakdown'] ?? array() ) as $stone ) {
			if ( ! is_array( $stone ) || 1 !== (int) ( $stone['quantity'] ?? 0 ) ) {
				continue;
			}
			if ( '' === $shape && ! empty( $stone['shape'] ) && is_string( $stone['shape'] ) ) {
				$shape = $stone['shape'];
			}
			if ( isset( $stone['carat'] ) && is_numeric( $stone['carat'] ) && (float) $stone['carat'] > 0 ) {
				$carat = (float) $stone['carat'];
			}
			break;
		}
		// The carat variant ("1 1/2 CT"), unless it is a total weight ("1/2 CTW").
		$variant = (string) ( $product['variant_name'] ?? '' );
		if ( null === $carat && '' !== $shape && false === stripos( $variant, 'tw' ) ) {
			$ct    = OM_Ring_Builder::parse_carat( $variant );
			$carat = null !== $ct && $ct > 0 ? (float) $ct : null;
		}
		$shape = trim( preg_replace( '/\s+/', ' ', $shape ) );
		return array(
			'shape' => '' !== $shape ? ucwords( strtolower( $shape ) ) : '',
			'carat' => '' !== $shape ? $carat : null,
		);
	}

	/** 2.0 → "2", 1.50 → "1.5", 0.333 → "0.33". */
	public static function carat_text( $carat ) {
		return rtrim( rtrim( number_format( (float) $carat, 2, '.', '' ), '0' ), '.' );
	}

	/**
	 * The product's name for search results, with the centre stone it is made for and its style
	 * number, so designs that share a name each have their own title:
	 * "Solitaire Bezel Engagement Ring, 2 ct Oval (85535-OV-10.5X7)".
	 */
	public static function product_title( $product, $style, $line = '' ) {
		$title = trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( (string) ( $product['title'] ?? '' ) ) ) );
		$stone = self::center_stone( $product );
		$extra = '';
		if ( '' !== $stone['shape'] ) {
			$named = false !== stripos( $title, $stone['shape'] );
			if ( null !== $stone['carat'] ) {
				$extra = self::carat_text( $stone['carat'] ) . ' ct' . ( $named ? '' : ' ' . $stone['shape'] );
			} elseif ( ! $named ) {
				$extra = $stone['shape'];
			}
		}
		$out = $title . ( '' !== $extra ? ', ' . $extra : '' ) . ( '' !== (string) $style ? ' (' . $style . ')' : '' );
		return (string) apply_filters( 'om_product_seo_title', $out, $product, $style, $line );
	}

	/**
	 * The product's search description (at most 160 characters): what it is, the centre stone it
	 * takes and its style number, then the start of its own description.
	 */
	public static function product_description( $product, $style, $line = '' ) {
		$title = trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( (string) ( $product['title'] ?? '' ) ) ) );
		$stone = self::center_stone( $product );
		$about = trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( (string) ( $product['description'] ?? '' ) ) ) );
		$site  = wp_strip_all_tags( (string) get_bloginfo( 'name' ) );
		if ( '' !== $stone['shape'] ) {
			$size = ( null !== $stone['carat'] ? self::carat_text( $stone['carat'] ) . ' ct ' : '' ) . strtolower( $stone['shape'] );
			$text = '' !== $about
				/* translators: 1: product name, 2: centre stone, as "2 ct oval", 3: style number, 4: the product's own description. */
				? sprintf( __( '%1$s for a %2$s center stone (style %3$s). %4$s', 'om-catalog' ), $title, $size, $style, $about )
				/* translators: 1: product name, 2: centre stone, as "2 ct oval", 3: style number, 4: site name. */
				: sprintf( __( '%1$s for a %2$s center stone (style %3$s), from %4$s.', 'om-catalog' ), $title, $size, $style, $site );
		} else {
			$text = '' !== $about
				/* translators: 1: product name, 2: style number, 3: the product's own description. */
				? sprintf( __( '%1$s (style %2$s). %3$s', 'om-catalog' ), $title, $style, $about )
				/* translators: 1: product name, 2: style number, 3: site name. */
				: sprintf( __( '%1$s (style %2$s), from %3$s.', 'om-catalog' ), $title, $style, $site );
		}
		return (string) apply_filters( 'om_product_seo_description', self::shorten( $text, 160 ), $product, $style, $line );
	}

	/** Cut text to a length at a word, with an ellipsis. */
	public static function shorten( $text, $max ) {
		$text = trim( (string) $text );
		if ( mb_strlen( $text ) <= $max ) {
			return $text;
		}
		$cut   = mb_substr( $text, 0, $max - 1 );
		$space = mb_strrpos( $cut, ' ' );
		if ( false !== $space && $space > $max * 0.6 ) {
			$cut = mb_substr( $cut, 0, $space );
		}
		return rtrim( $cut, " \t,.;:-–—" ) . '…';
	}
}
