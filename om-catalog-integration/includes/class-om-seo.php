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
 * "show more" (?om_style=…, ?om_shape=…, ?om_metal=…, ?om_sort=…, ?om_upto=…), a search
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
	const NARROW = array( 'om_style', 'om_shape', 'om_metal', 'om_sort', 'om_upto' );

	public static function init() {
		add_filter( 'get_canonical_url', array( __CLASS__, 'core_canonical' ), 20, 2 );
		add_filter( 'wp_robots', array( __CLASS__, 'core_robots' ), 20 );
		add_filter( 'document_title_parts', array( __CLASS__, 'core_title_parts' ), 20 );
		add_filter( 'rank_math/frontend/canonical', array( __CLASS__, 'rank_math_canonical' ), 20 );
		add_filter( 'rank_math/frontend/robots', array( __CLASS__, 'rank_math_robots' ), 20 );
		add_filter( 'rank_math/frontend/title', array( __CLASS__, 'rank_math_title' ), 20 );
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
