<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once OM_CATALOG_DIR . 'includes/functions-pricing.php';

class OM_Shortcodes {

	/** Pages shown at once by the current grid ("load more" restore). */
	private $window = 1;

	/** What the slim sticky toolbar repeats: count, chips, sort options. */
	private $sticky = array();

	/** Rendering the shape filter's links (they get shape icons). */
	private $sidebar_shapes = false;

	/**
	 * The API hard-rejects (400) any limit over 500 on product routes rather
	 * than capping it silently.
	 */
	const MAX_PER_PAGE = 500;

	/** Where the visitor filters render. */
	const FILTER_POSITIONS = array( 'top', 'dropdown', 'left', 'right' );

	/** Center-stone shapes offered by the visitor "Shape" filter. */
	const DEFAULT_SHAPES = array( 'Round', 'Oval', 'Cushion', 'Princess', 'Emerald', 'Pear', 'Marquise', 'Radiant', 'Asscher', 'Heart' );

	/**
	 * Visitor sort options => API sortBy/order. '' is OM's own curated
	 * order (sortOrder).
	 */
	const SORTS = array(
		''       => array(),
		'newest' => array( 'sortBy' => 'new', 'order' => 'desc' ),
		'style'  => array( 'sortBy' => 'styleNumber', 'order' => 'asc' ),
		// Most viewed first (views counted on this site), then OM's order.
		'popular' => array(),
	);

	/** Query-string parameters that carry visitor state. */
	const STATE_PARAMS = array( 'om_style', 'om_page', 'om_line', 'om_shape', 'om_metal', 'om_price', 'om_pmin', 'om_pmax', 'om_q', 'om_sort', 'om_upto' );

	/** Metal colours offered by the visitor "Metal" filter. */
	const DEFAULT_METAL_COLORS = array( 'White', 'Yellow', 'Rose' );

	private static $instance = null;

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_shortcode( 'om_catalog', array( $this, 'render_catalog_grid' ) );
	}

	/**
	 * Display names of the product lines. Uses OM's own list when it has
	 * been cached (by wp-admin or the Elementor editor), otherwise a built-in
	 * fallback. Never calls the API itself unless $fetch is true.
	 */
	public static function line_labels( $fetch = false ) {
		$from_api = OM_API_Client::get_product_lines_map( $fetch );
		if ( ! empty( $from_api ) ) {
			return $from_api;
		}
		return array(
			'engagement-rings' => __( 'Engagement Rings', 'om-catalog' ),
			'wedding-bands'    => __( 'Wedding Bands', 'om-catalog' ),
			'bracelets'        => __( 'Bracelets', 'om-catalog' ),
			'earrings'         => __( 'Earrings', 'om-catalog' ),
			'fashion-rings'    => __( 'Fashion Rings', 'om-catalog' ),
			'necklaces'        => __( 'Necklaces', 'om-catalog' ),
			'pendants'         => __( 'Pendants', 'om-catalog' ),
			'in-stock'         => __( 'In Stock', 'om-catalog' ),
		);
	}

	/**
	 * Tidy a comma-separated style-number list ("85121-2, 84842-2" ->
	 * "85121-2,84842-2") for the API's exact-match styleNumber filter.
	 */
	private static function normalize_style_list( $list ) {
		return implode( ',', array_filter( array_map( 'trim', explode( ',', (string) $list ) ) ) );
	}

	/** The product lines a catalog block covers. */
	private static function box_lines( $atts ) {
		$raw = '' !== trim( (string) ( $atts['lines'] ?? '' ) ) ? $atts['lines'] : ( $atts['line'] ?? '' );
		return array_values( array_unique( array_filter( array_map( 'sanitize_title', explode( ',', (string) $raw ) ) ) ) );
	}

	/** Split a comma-separated list into trimmed, non-empty values. */
	private static function csv( $list ) {
		return array_values( array_filter( array_map( 'trim', explode( ',', (string) $list ) ), 'strlen' ) );
	}

	/**
	 * Visitor state (active line, filter picks, page, base URL) from the
	 * current request. The AJAX endpoint builds the same array from the
	 * clicked link instead, so filtering works identically with and without
	 * JavaScript.
	 *
	 * A dedicated om_page parameter is used rather than WordPress's
	 * paged/page vars: on a static page (which is what the Elementor listing
	 * pages are), /page/2/ URLs get bounced by redirect_canonical and
	 * get_query_var('paged') stays 0, so pretty pagination silently breaks.
	 */
	public static function request_from_globals() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only view state.
		return self::request_from_query(
			wp_unslash( $_GET ),
			remove_query_arg( self::STATE_PARAMS )
		);
		// phpcs:enable
	}

	/** Build visitor state from a parsed query-string array. */
	public static function request_from_query( $query, $base_url ) {
		$get = function ( $key ) use ( $query ) {
			return isset( $query[ $key ] ) && is_scalar( $query[ $key ] ) ? (string) $query[ $key ] : '';
		};
		return array(
			'page'     => '' !== $get( 'om_page' ) ? max( 1, absint( $get( 'om_page' ) ) ) : 1,
			'style'    => sanitize_text_field( $get( 'om_style' ) ),
			'line'     => sanitize_title( $get( 'om_line' ) ),
			'shape'    => sanitize_text_field( $get( 'om_shape' ) ),
			'metal'    => sanitize_text_field( $get( 'om_metal' ) ),
			// The slider and the boxes send om_price; the boxes without the script send om_pmin/om_pmax.
			'price'    => '' !== $get( 'om_price' ) ? sanitize_key( $get( 'om_price' ) ) : self::price_boxes( $get( 'om_pmin' ), $get( 'om_pmax' ) ),
			'q'        => mb_substr( sanitize_text_field( $get( 'om_q' ) ), 0, 80 ),
			'sort'     => sanitize_key( $get( 'om_sort' ) ),
			// "Load more": pages 1..upto shown at once (coming back to a
			// longer list restores it).
			'upto'     => '' !== $get( 'om_upto' ) ? min( 20, max( 1, absint( $get( 'om_upto' ) ) ) ) : 0,
			'base_url' => $base_url,
		);
	}

	/**
	 * Sign a grid's attributes. The AJAX endpoint only re-renders attribute
	 * sets this site produced itself, so a visitor can't make the site query
	 * OM with settings no page on the site uses. Stateless, so it keeps
	 * working on pages served from a full-page cache.
	 */
	public static function sign_atts( $json ) {
		return hash_hmac( 'sha256', (string) $json, wp_salt( 'nonce' ) . '|om_catalog_grid' );
	}

	public function render_catalog_grid( $atts ) {
		return $this->render_grid( (array) $atts, self::request_from_globals() );
	}

	/**
	 * Parse "line:val|val;line2:val" (shortcode form) or an array
	 * (Elementor widget form) into [ line => [ values ] ].
	 */
	private static function parse_line_styles( $raw ) {
		$out = array();
		if ( is_array( $raw ) ) {
			foreach ( $raw as $code => $values ) {
				$code   = sanitize_title( $code );
				$values = array_values( array_filter( array_map( 'trim', (array) $values ), 'strlen' ) );
				if ( $code && $values ) {
					$out[ $code ] = $values;
				}
			}
			return $out;
		}
		foreach ( array_filter( explode( ';', (string) $raw ) ) as $chunk ) {
			$pair = explode( ':', $chunk, 2 );
			if ( 2 === count( $pair ) ) {
				$code   = sanitize_title( $pair[0] );
				$values = array_values( array_filter( array_map( 'trim', explode( '|', $pair[1] ) ), 'strlen' ) );
				if ( $code && $values ) {
					$out[ $code ] = $values;
				}
			}
		}
		return $out;
	}

	/**
	 * Render the full catalog block (filters + grid + pagination) for a set
	 * of shortcode attributes and a visitor request. Shared by the
	 * shortcode, the Elementor widget and the om_filter_grid AJAX endpoint.
	 */
	public function render_grid( $atts, $request ) {
		$atts = shortcode_atts(
			array(
				'line'            => 'engagement-rings',
				// Multi-line mode: comma-separated line codes (overrides
				// "line"), shown one at a time behind a line switcher.
				'lines'           => '',
				// Admin's per-line collection picks: "line:val|val;line2:val"
				// in a shortcode, or an array from the Elementor widget.
				'line_styles'     => '',
				'columns'         => 3,
				'per_page'        => 12,
				'style'           => '',
				'set'             => '',
				'shape'           => '',
				'in_stock'        => '',
				// Comma-separated style numbers: "include" shows ONLY those
				// products (API-side); "exclude" hides them (filtered here —
				// the API has no exclusion parameter).
				'include'         => '',
				'exclude'         => '',
				// "no" when the Elementor widget renders this: its responsive
				// Columns control owns the column count via CSS, which an
				// inline --om-columns would override.
				'inline_columns'  => 'yes',
				// Card layout: classic, editorial, boxed, overlay.
				'layout'          => 'classic',
				// Visitor filters: collections ("show_filters"), shape and
				// metal colour, and where they render.
				'show_filters'    => '',
				'filter_shapes'   => '',
				'shape_options'   => '',
				'filter_metals'   => '',
				// Starting-price groups ("Under $500" … "$10,000 and up"), shown once the line's
				// prices are in (see OM_Prices).
				'filter_prices'   => '',
				'filter_position' => 'top',
				// Top-bar design: pills, underline, buttons, minimal.
				'filter_style'    => 'pills',
				'filters_title'   => '',
				// Filter groups: order, hidden, start closed, own headings.
				// Tokens: line, collections, shape, metal, or a collection
				// group's name as a slug (e.g. peg-heads).
				'filter_order'    => '',
				'filter_hide'     => '',
				'filter_collapsed' => '',
				// token=Heading pairs separated by "|".
				'filter_labels'   => '',
				// Sidebar display.
				'filter_accordion' => 'yes',
				'filter_picked'   => 'yes',
				'filter_shape_look' => 'tiles',
				'filter_metal_look' => 'swatches',
				// Price filter in the sidebar: list (radio rows), buttons, or slider (with Min/Max boxes).
				'filter_price_look' => 'list',
				'filter_visible'  => 6,
				'show_count'      => 'yes',
				// Keyword search box with as-you-type suggestions.
				'show_search'     => 'yes',
				'search_placeholder' => '',
				// "From $X" beside each search suggestion (once a markup is set).
				'suggest_prices'  => 'yes',
				// The visitor's recently viewed designs in the search panel
				// (how many; 0 = off).
				'suggest_viewed'  => 4,
				// A row of this line's popular searches under the box (yes/no).
				'search_popular'  => 'yes',
				// What suggestions search: line (the line being browsed),
				// block (all of this block's lines, grouped) or all (every
				// product line, grouped).
				'search_scope'    => 'line',
				// Page design: modern (framed panels, soft corners, motion,
				// bottom-sheet filters on phones) or classic.
				'design'          => 'refined',
				// numbers, loadmore (a "Show more" button) or infinite
				// (loads as the visitor nears the end).
				'pagination_style' => 'numbers',
				// "Compare" toggle under each card (tray + side-by-side table).
				'compare'          => 'yes',
				// "Save" heart on each card (Saved designs).
				'save'             => 'yes',
				// "Popular" badge on the most viewed designs.
				'badge_popular'    => 'yes',
				// Badges double as quick filters (shape, New, Popular).
				'badge_links'      => 'yes',
				// Quiet page intro: the heading, toolbar and first cards ease
				// in one after another. intro_when: first (a visitor's first
				// visit to the page), session (once per visit) or always;
				// intro_style: rise, fade, blur or zoom; speed and stagger in
				// ms; intro_cards: how many cards take part.
				'intro'            => '',
				'intro_when'       => 'first',
				'intro_style'      => 'rise',
				'intro_speed'      => 700,
				'intro_stagger'    => 70,
				'intro_cards'      => 8,
				'intro_toolbar'    => 'yes',
				'intro_page_title' => '',
				// Optional heading above the catalog (eyebrow, title with
				// {line}, rule, text); part of the intro when it plays.
				'head'             => '',
				'head_eyebrow'     => '',
				'head_title'       => '{line}',
				'head_text'        => '',
				'head_rule'        => 'yes',
				'head_tag'         => 'h2',
				'head_align'       => 'center',
				// Story reels of this line under the heading (count 0 = none).
				'head_reels'       => '',
				'head_reels_count' => 8,
				// A small label above them, so visitors know what they are
				// ('' = none).
				'head_reels_title' => __( 'Video highlights · Tap to watch', 'om-catalog' ),
				// End-of-results card after the last design: layout cell or
				// banner; theme soft, outline, dark or image; eyebrow, title
				// and text ({count}, {line}); a primary action (inquiry opens
				// the built-in form in a dialog, link, none) and a secondary
				// one (auto = "See all" when filtered, else back to top;
				// top, link, none).
				// Slim toolbar that stays at the top while scrolling results:
				// sticky_on all|mobile|desktop; sticky_parts any of filters,
				// search, count, chips, sort, top.
				'sticky_tools'       => 'yes',
				'sticky_on'          => 'all',
				'sticky_parts'       => 'filters,search,count,chips,sort,top',
				'end_card'           => 'yes',
				'end_layout'         => 'cell',
				'end_theme'          => 'soft',
				'end_image'          => '',
				'end_eyebrow'        => '',
				'end_title'          => '',
				'end_text'           => '',
				'end_primary'        => 'inquiry',
				'end_primary_text'   => '',
				'end_primary_url'    => '',
				'end_subject'        => 'Custom design',
				'end_secondary'      => 'auto',
				'end_secondary_text' => '',
				'end_secondary_url'  => '',
				// Visitor sort dropdown, and the default order.
				'show_sort'       => 'yes',
				'sort'            => '',
				// "yes" shows a "From $X" starting price on each card (loaded
				// after the page, only when a markup is configured).
				'show_prices'     => '',
				// Extra query args appended to product links (the ring
				// builder uses this to carry its state).
				'card_query'      => '',
				// Ring builder: a "Choose this setting" link under each card
				// ({line} / {style} in the URL become the card's).
				'card_choose_url'  => '',
				'card_choose_text' => '',
				// "yes" adds a Quick view button to each card.
				'quick_view'      => 'yes',
				// Card badges: "STYLE: Label" lines, and "New" for designs
				// added within this many days (0 = off).
				'badges'          => '',
				'badge_new_days'  => 0,
				'badge_shape'     => '',
				// "yes": cards with a video show a play badge and preview it
				// on hover (desktop) / when centred on screen (phones).
				'card_video'      => 'yes',
				// Video badge on cards: icon, label (play icon + text) or
				// none; its text and corner (tr, tl, br, bl).
				'video_badge'      => 'icon',
				'video_badge_text' => '',
				'video_badge_pos'  => 'tr',
				// Card hover: lift, zoom, none; '' = Settings default.
				'card_hover'       => '',
				// Quick view button: text, look (bar, button, icon), shown
				// on phones/tablets too, and what the pop-up includes.
				'qv_text'         => '',
				'qv_style'        => 'bar',
				'qv_mobile'       => '',
				'qv_parts'        => 'price,options,description,meta,builder',
				'qv_video'        => 'first',
				'qv_thumbs'       => 'left',
				'qv_link_text'    => '',
			),
			$atts,
			'om_catalog'
		);

		wp_enqueue_style( 'om-catalog-css' );
		wp_enqueue_script( 'om-catalog-js' );

		$layout          = in_array( $atts['layout'], array( 'classic', 'editorial', 'boxed', 'overlay' ), true ) ? $atts['layout'] : 'classic';
		$filter_style    = in_array( $atts['filter_style'], array( 'pills', 'underline', 'buttons', 'minimal' ), true ) ? $atts['filter_style'] : 'pills';
		$filter_position = in_array( $atts['filter_position'], self::FILTER_POSITIONS, true ) ? $atts['filter_position'] : 'top';

		// Which product lines does this block cover, and which is active?
		$lines_raw = '' !== trim( (string) $atts['lines'] ) ? $atts['lines'] : $atts['line'];
		$lines     = array_values( array_unique( array_filter( array_map( 'sanitize_title', explode( ',', (string) $lines_raw ) ) ) ) );
		if ( empty( $lines ) ) {
			$lines = array( 'engagement-rings' );
		}
		$active_line = ( '' !== $request['line'] && in_array( $request['line'], $lines, true ) ) ? $request['line'] : $lines[0];

		// A search that names another of this block's lines ("halo engagement ring"), or a kind of
		// design only another line has ("bangles"), opens that line, as picking its tab would.
		$typed = 'yes' === $atts['show_search'] ? trim( (string) ( $request['q'] ?? '' ) ) : '';
		if ( '' !== $typed && '' === $request['line'] && count( $lines ) > 1 ) {
			$named = OM_Search::line_named( $typed, $lines );
			if ( '' === $named ) {
				foreach ( $lines as $candidate ) {
					// Only the categories already known: no call to Overnight Mountings for this.
					$meant = OM_Search::understand( $typed, $candidate, OM_Search::categories( $candidate ) );
					if ( $meant && '' !== $meant['style'] ) {
						$named = $candidate;
						break;
					}
				}
			}
			if ( '' !== $named ) {
				$active_line = $named;
			}
		}

		$line_styles = self::parse_line_styles( $atts['line_styles'] );

		// The default ("All") collection filter for the active line: the
		// admin's picks for that line plus the free-text filter, if any.
		$admin_base = isset( $line_styles[ $active_line ] ) ? implode( ',', $line_styles[ $active_line ] ) : '';
		if ( '' !== trim( (string) $atts['style'] ) ) {
			$admin_base = trim( $admin_base . ',' . trim( $atts['style'] ), ',' );
		}

		// ---- Visitor facets. Each has a whitelist of values; anything else
		// in the URL is ignored, so visitors can only pick what's offered. ----

		$collection_groups = 'yes' === $atts['show_filters'] ? $this->collection_groups( $active_line, $line_styles ) : array();
		$allowed_styles    = array();
		foreach ( $collection_groups as $group ) {
			$allowed_styles += $group['options'];
		}

		$shape_options = array();
		if ( 'yes' === $atts['filter_shapes'] ) {
			$list          = self::csv( '' !== trim( (string) $atts['shape_options'] ) ? $atts['shape_options'] : ( '' !== trim( (string) $atts['shape'] ) ? $atts['shape'] : implode( ',', self::DEFAULT_SHAPES ) ) );
			$shape_options = array_combine( $list, $list );
		}

		$metal_options = array();
		if ( 'yes' === $atts['filter_metals'] ) {
			$metal_options = array_combine( self::DEFAULT_METAL_COLORS, self::DEFAULT_METAL_COLORS );
		}

		// Price groups holding designs of this line, once its prices are in (none until then).
		$price_options = 'yes' === $atts['filter_prices'] && class_exists( 'OM_Prices' ) ? OM_Prices::options( $active_line ) : array();
		if ( 'yes' === $atts['filter_prices'] && class_exists( 'OM_Prices' ) ) {
			// Even before the group shows, so the page is emptied from the page cache when it appears.
			OM_Prices::tag_page( $active_line );
		}

		$state = array(
			'line'  => $active_line,
			'style' => isset( $allowed_styles[ $request['style'] ] ) ? $request['style'] : '',
			'shape' => isset( $shape_options[ $request['shape'] ] ) ? $request['shape'] : '',
			'metal' => isset( $metal_options[ $request['metal'] ] ) ? $request['metal'] : '',
			// A group's key, or any range from the slider or the boxes, once the line's filter shows.
			'price' => $price_options && class_exists( 'OM_Prices' ) ? OM_Prices::key( $request['price'] ?? '' ) : '',
			'sort'  => 'featured' === $request['sort'] ? '' : ( ( '' !== $request['sort'] && isset( self::SORTS[ $request['sort'] ] ) ) ? $request['sort'] : ( isset( self::SORTS[ $atts['sort'] ] ) ? (string) $atts['sort'] : '' ) ),
			'q'     => 'yes' === $atts['show_search'] ? trim( (string) ( $request['q'] ?? '' ) ) : '',
		);

		// A search that names one of the line's categories ("hoops", "tennis bracelet", "love knot
		// ring", "halo engagement ring") shows that category, as its filter would: few designs'
		// names say what kind they are. One that names only the line ("engagement rings", "14k gold
		// earrings") shows the whole line. The words stay in the search box and the count line.
		$state['asked'] = '';
		if ( '' !== $state['q'] && '' === $state['style'] && '' === $state['shape'] ) {
			$meant = OM_Search::understand( $state['q'], $active_line, $allowed_styles, $shape_options );
			if ( $meant && ( '' === $meant['style'] || isset( $allowed_styles[ $meant['style'] ] ) ) ) {
				$state['asked'] = $state['q'];
				$state['style'] = $meant['style'];
				$state['shape'] = isset( $shape_options[ $meant['shape'] ] ) ? $meant['shape'] : '';
				$state['q']     = '';
			}
		}
		$default_sort = isset( self::SORTS[ $atts['sort'] ] ) ? (string) $atts['sort'] : '';



		$style_filter = '' !== $state['style'] ? $state['style'] : $admin_base;
		$shape_filter = '' !== $state['shape'] ? $state['shape'] : self::normalize_style_list( $atts['shape'] );

		$columns  = max( 1, min( 5, (int) $atts['columns'] ) );
		$per_page = max( 1, min( self::MAX_PER_PAGE, (int) $atts['per_page'] ) );
		$paged    = max( 1, (int) $request['page'] );
		$base_url = $request['base_url'];
		$multi    = count( $lines ) > 1;

		// Links drop the search unless asked to keep it (pagination and
		// sorting do): picking a filter starts a fresh browse.
		$url = function ( $changes = array() ) use ( $state, $base_url, $multi, $default_sort ) {
			$s    = array_merge( $state, array( 'page' => 1, 'q' => '' ), $changes );
			$args = array();
			if ( $multi ) {
				$args['om_line'] = $s['line'];
			}
			if ( '' !== $s['q'] ) {
				$args['om_q'] = rawurlencode( $s['q'] );
			}
			if ( $s['sort'] !== $default_sort ) {
				$args['om_sort'] = '' === $s['sort'] ? 'featured' : $s['sort'];
			}
			foreach ( array( 'style' => 'om_style', 'shape' => 'om_shape', 'metal' => 'om_metal', 'price' => 'om_price' ) as $key => $param ) {
				if ( '' !== (string) $s[ $key ] ) {
					$args[ $param ] = rawurlencode( $s[ $key ] );
				}
			}
			if ( (int) $s['page'] > 1 ) {
				$args['om_page'] = (int) $s['page'];
			}
			return $args ? add_query_arg( $args, $base_url ) : $base_url;
		};

		// ---- Fetch ----

		$include = self::normalize_style_list( $atts['include'] );
		$args    = array_filter(
			array(
				'style'       => $style_filter,
				'set'         => $atts['set'],
				'shape'       => $shape_filter,
				'color'       => $state['metal'],
				'inStock'     => 'yes' === $atts['in_stock'] ? 'true' : '',
				'styleNumber' => $include,
				// Listings hide carat/size variants by default; a hand-picked
				// include list should show whatever was named, variant style
				// numbers included.
				'parentsOnly' => '' !== $include ? 'false' : '',
				'limit'       => $per_page,
			) + self::SORTS[ $state['sort'] ]
		);

		// Remember each query's total so out-of-range pages (or anyone
		// walking om_page upwards) don't cost an API call each.
		$total_key     = 'om_total_' . md5( $active_line . '|' . wp_json_encode( $args ) );
		$known_total   = get_transient( $total_key );
		$cache_minutes = max( 1, (int) get_option( 'om_listing_cache_minutes', 15 ) );
		$out_of_range  = false !== $known_total && $paged > max( 1, (int) ceil( (int) $known_total / $per_page ) );

		// "Load more" / infinite: coming back with om_upto=N shows pages
		// 1..N at once (the browser then restores the scroll position).
		$more_mode = in_array( $atts['pagination_style'], array( 'loadmore', 'infinite' ), true );
		$window    = 1;
		if ( $more_mode && (int) ( $request['upto'] ?? 0 ) > $paged ) {
			$window = min( (int) $request['upto'], (int) floor( 480 / $per_page ) );
			$paged  = max( 1, $window );
		}
		$w_offset = $window > 1 ? 0 : ( $paged - 1 ) * $per_page;
		$w_length = $per_page * $window;

		if ( '' !== $state['price'] && '' === $state['q'] ) {
			// A price group: the designs matching the other choices, in the order asked, kept to
			// those whose starting price is in the group (from the saved prices, no quotes), then
			// one call for this page's designs.
			$styles = OM_Prices::candidates( $active_line, $args, $state['sort'] );
			if ( is_wp_error( $styles ) ) {
				$data = $styles;
			} else {
				$styles = OM_Prices::in_band( $active_line, $styles, $state['price'] );
				if ( '' !== trim( (string) $atts['exclude'] ) ) {
					// The hide list comes off before counting, so the total and the pages are exact.
					$drop   = array_flip( array_map( 'strtoupper', self::csv( $atts['exclude'] ) ) );
					$styles = array_values(
						array_filter(
							$styles,
							static function ( $style ) use ( $drop ) {
								return ! isset( $drop[ strtoupper( (string) $style ) ] );
							}
						)
					);
				}
				$products = OM_Engage::products_in_order( $active_line, array_slice( $styles, $w_offset, $w_length ) );
				$data     = is_wp_error( $products ) ? $products : array(
					'products'    => $products,
					'total_count' => count( $styles ),
				);
			}
		} elseif ( '' !== $state['q'] ) {
			// Keyword search runs against the line's local index.
			$hits = OM_Search::search( $active_line, $state['q'] );
			if ( ! is_wp_error( $hits ) && '' !== $state['price'] ) {
				$hits = OM_Prices::keep_band( $active_line, $hits, $state['price'] );
			}
			$data = is_wp_error( $hits ) ? $hits : array(
				'products'    => array_slice( $hits, $w_offset, $w_length ),
				'total_count' => count( $hits ),
			);
		} elseif ( 'popular' === $state['sort'] ) {
			// Most viewed: order built locally from this site's view counts.
			$order = OM_Engage::popular_order( $active_line, $args );
			if ( is_wp_error( $order ) ) {
				$data = $order;
			} else {
				$slice    = array_slice( $order, $w_offset, $w_length );
				$products = OM_Engage::products_in_order( $active_line, $slice );
				$data     = is_wp_error( $products ) ? $products : array(
					'products'    => $products,
					'total_count' => count( $order ),
				);
			}
		} elseif ( $window > 1 ) {
			$args['limit']  = $w_length;
			$args['offset'] = 0;
			$data           = self::fetch_listing( $active_line, $args );
			$args['limit']  = $per_page;
		} elseif ( $out_of_range ) {
			$data = array(
				'products'    => array(),
				'total_count' => (int) $known_total,
			);
		} else {
			$args['offset'] = ( $paged - 1 ) * $per_page;
			$data           = self::fetch_listing( $active_line, $args );
		}

		// Hide list: drop excluded style numbers after the fetch. Totals stay
		// API-side, so a page can show slightly fewer cards than per_page.
		if ( ! is_wp_error( $data ) && '' !== trim( (string) $atts['exclude'] ) && ! empty( $data['products'] ) ) {
			$excluded         = array_map( 'strtoupper', self::csv( $atts['exclude'] ) );
			$data['products'] = array_values(
				array_filter(
					$data['products'],
					static function ( $product ) use ( $excluded ) {
						return ! in_array( strtoupper( (string) ( $product['style_number'] ?? '' ) ), $excluded, true );
					}
				)
			);
		}

		// ---- Facets for display ----

		$facets = array();
		if ( $multi ) {
			$labels = self::line_labels();
			$items  = array();
			foreach ( $lines as $code ) {
				$items[] = array(
					'label'  => isset( $labels[ $code ] ) ? $labels[ $code ] : ucwords( str_replace( '-', ' ', $code ) ),
					// Collections differ per line, so switching line resets them.
					'url'    => $url( array( 'line' => $code, 'style' => '' ) ),
					'active' => $code === $active_line,
				);
			}
			$facets[] = array( 'key' => 'line', 'title' => __( 'Product Type', 'om-catalog' ), 'items' => $items, 'all' => null );
		}
		foreach ( $collection_groups as $group ) {
			$items = array();
			foreach ( $group['options'] as $value => $label ) {
				$items[] = array(
					'label'  => $label,
					'url'    => $url( array( 'style' => $value ) ),
					'active' => $state['style'] === (string) $value,
					'depth'  => isset( $group['depth'][ $value ] ) ? $group['depth'][ $value ] : 0,
				);
			}
			$facets[] = array(
				'key'   => 'style',
				'title' => $group['title'],
				'items' => $items,
				// One "All" for collections, kept on the first group shown
				// (see arrange_facets).
				'all'   => array( 'label' => __( 'All', 'om-catalog' ), 'url' => $url( array( 'style' => '' ) ), 'active' => '' === $state['style'] ),
			);
		}
		if ( $price_options ) {
			$items = array();
			foreach ( $price_options as $value => $label ) {
				$items[] = array( 'label' => $label, 'url' => $url( array( 'price' => $value ) ), 'active' => $state['price'] === (string) $value );
			}
			$facet = array(
				'key'    => 'price',
				'title'  => __( 'Price', 'om-catalog' ),
				'items'  => $items,
				'all'    => array( 'label' => __( 'All prices', 'om-catalog' ), 'url' => $url( array( 'price' => '' ) ), 'active' => '' === $state['price'] ),
				// A range from the slider or the boxes is no one row: the heading still says it.
				'picked' => '' !== $state['price'] ? OM_Prices::label( $state['price'] ) : '',
			);
			if ( 'slider' === $atts['filter_price_look'] ) {
				$slider = OM_Prices::slider( $active_line );
				if ( $slider ) {
					$facet['slider'] = $slider + array(
						'pick' => OM_Prices::range( $state['price'] ),
						'base' => $url( array( 'price' => '' ) ),
					);
				}
			}
			$facets[] = $facet;
		}
		if ( $shape_options ) {
			$items = array();
			foreach ( $shape_options as $value ) {
				$items[] = array( 'label' => $value, 'url' => $url( array( 'shape' => $value ) ), 'active' => $state['shape'] === $value );
			}
			$facets[] = array(
				'key'   => 'shape',
				'title' => __( 'Shape', 'om-catalog' ),
				'items' => $items,
				'all'   => array( 'label' => __( 'All shapes', 'om-catalog' ), 'url' => $url( array( 'shape' => '' ) ), 'active' => '' === $state['shape'] ),
			);
		}
		if ( $metal_options ) {
			$items = array();
			foreach ( $metal_options as $value ) {
				$items[] = array( 'label' => $value, 'url' => $url( array( 'metal' => $value ) ), 'active' => $state['metal'] === $value, 'swatch' => strtolower( $value ) );
			}
			$facets[] = array(
				'key'   => 'metal',
				'title' => __( 'Metal', 'om-catalog' ),
				'items' => $items,
				'all'   => array( 'label' => __( 'All metals', 'om-catalog' ), 'url' => $url( array( 'metal' => '' ) ), 'active' => '' === $state['metal'] ),
			);
		}

		$facets = $this->arrange_facets( $facets, $atts );

		// Active filter chips (each removes one pick) + "Clear all".
		$chips = array();
		if ( '' !== $state['q'] ) {
			/* translators: %s: search words. */
			$chips[] = array( 'label' => sprintf( __( '"%s"', 'om-catalog' ), $state['q'] ), 'url' => $url( array( 'q' => '' ) ) );
		}
		if ( '' !== $state['style'] ) {
			$chips[] = array( 'label' => $allowed_styles[ $state['style'] ], 'url' => $url( array( 'style' => '' ) ) );
		}
		if ( '' !== $state['shape'] ) {
			$chips[] = array( 'label' => $state['shape'], 'url' => $url( array( 'shape' => '' ) ) );
		}
		if ( '' !== $state['metal'] ) {
			$chips[] = array( 'label' => $state['metal'], 'url' => $url( array( 'metal' => '' ) ) );
		}
		if ( '' !== $state['price'] ) {
			$chips[] = array( 'label' => OM_Prices::label( $state['price'] ), 'url' => $url( array( 'price' => '' ) ) );
		}
		$clear_url = $url( array( 'style' => '', 'shape' => '', 'metal' => '', 'price' => '' ) );

		// ---- Output ----

		$atts_json = wp_json_encode( $atts );
		$has_side  = in_array( $filter_position, array( 'left', 'right' ), true ) && ! empty( $facets );

		// Refined builds on Modern (bottom sheet, framed panels...).
		$classes = array( 'om-catalog-wrap', 'om-filterpos-' . $filter_position, 'om-cdesign-' . ( 'classic' === $atts['design'] ? 'classic' : 'modern' ) );
		if ( 'refined' === $atts['design'] ) {
			$classes[] = 'om-cdesign-refined';
			$classes[] = 'om-refined';
		}
		if ( $has_side ) {
			$classes[] = 'om-has-sidebar';
		}

		$intro_id = 'yes' === $atts['intro'] ? 'om-intro-' . substr( md5( $atts_json ), 0, 10 ) : '';

		ob_start();
		printf(
			'<div class="%s" data-om-atts="%s" data-om-sig="%s"%s>',
			esc_attr( implode( ' ', $classes ) ),
			esc_attr( $atts_json ),
			esc_attr( self::sign_atts( $atts_json ) ),
			'' !== $intro_id ? ' data-om-intro="' . esc_attr( $intro_id ) . '"' : ''
		);

		if ( 'yes' === $atts['head'] ) {
			$this->render_head( $atts, $active_line );
		}

		if ( $has_side ) {
			echo '<div class="om-catalog-layout">';
			$this->render_sidebar( $facets, $chips, $clear_url, $atts );
			echo '<div class="om-catalog-main">';
		} elseif ( 'dropdown' === $filter_position ) {
			$this->render_dropdowns( $facets );
		} else {
			$this->render_top_bars( $facets, $filter_style );
		}

		$this->window = $window;
		$this->sticky = array();
		if ( '' !== $state['price'] ) {
			OM_Prices::$band_view = true;
		}
		$this->render_results( $data, $atts, $paged, $per_page, $columns, $layout, $active_line, $chips, $clear_url, $state, $url, $base_url, $multi );
		OM_Prices::$band_view = false;

		if ( $has_side ) {
			echo '</div></div>';
		}
		if ( 'yes' === $atts['sticky_tools'] && ! empty( $this->sticky['products'] ) ) {
			$this->render_sticky_tools( $atts, $has_side || ! empty( $facets ) );
		}
		echo '</div>';

		// The intro starts from a tiny inline script right after the block,
		// before the first paint, so nothing flashes in and out. Filtering
		// (the AJAX re-render) never replays it.
		if ( '' !== $intro_id && ! wp_doing_ajax() ) {
			echo self::intro_script( $intro_id, $atts, $url( array() ) ); // phpcs:ignore WordPress.Security.EscapeOutput -- built from ints / JSON.
		}

		return ob_get_clean();
	}

	/**
	 * The card after the last design: "You've seen them all" with a next
	 * step (an inquiry in a dialog, or links).
	 */
	private function render_end_card( $atts, $state, $chips, $clear_url, $active_line, $total, $page_url = '' ) {
		$labels = self::line_labels();
		$line   = $labels[ $active_line ] ?? ucwords( str_replace( '-', ' ', $active_line ) );
		$fill   = static function ( $text ) use ( $line, $total ) {
			return trim( strtr( (string) $text, array( '{line}' => $line, '{count}' => number_format_i18n( $total ) ) ) );
		};
		$eyebrow = '' !== trim( (string) $atts['end_eyebrow'] ) ? $fill( $atts['end_eyebrow'] ) : __( "You've seen them all", 'om-catalog' );
		$title   = '' !== trim( (string) $atts['end_title'] ) ? $fill( $atts['end_title'] ) : __( "Haven't found the one?", 'om-catalog' );
		$text    = '' !== trim( (string) $atts['end_text'] ) ? $fill( $atts['end_text'] ) : __( 'Tell us what you have in mind and we will design it with you, or show you more in person.', 'om-catalog' );
		$layout  = 'banner' === $atts['end_layout'] ? 'banner' : 'cell';
		$theme   = in_array( $atts['end_theme'], array( 'soft', 'outline', 'dark', 'image' ), true ) ? $atts['end_theme'] : 'soft';
		$image   = 'image' === $theme ? esc_url_raw( (string) $atts['end_image'] ) : '';
		if ( 'image' === $theme && '' === $image ) {
			$theme = 'dark';
		}

		// Primary action.
		$primary = '';
		$dialog  = '';
		if ( 'inquiry' === $atts['end_primary'] && class_exists( 'OM_Inquiry' ) ) {
			$id      = 'om-end-dlg-' . wp_rand( 1000, 9999 );
			$label   = '' !== trim( (string) $atts['end_primary_text'] ) ? $atts['end_primary_text'] : __( 'Ask us to make it', 'om-catalog' );
			$primary = '<button type="button" class="om-end-btn om-end-btn--primary" data-om-end-dialog="' . esc_attr( $id ) . '" aria-haspopup="dialog">' . esc_html( $label ) . '</button>';
			$dialog  = '<dialog class="om-end-dialog" id="' . esc_attr( $id ) . '" aria-labelledby="' . esc_attr( $id ) . '-t"><div class="om-end-dialog-inner"><button type="button" class="om-end-dialog-close" aria-label="' . esc_attr__( 'Close', 'om-catalog' ) . '">&times;</button><p class="om-end-dialog-title" id="' . esc_attr( $id ) . '-t">' . esc_html( $title ) . '</p>'
				. OM_Inquiry::render_form(
					array(
						'collapsible' => false,
						'heading'     => '',
						'intro'       => $text,
						'subject'     => (string) $atts['end_subject'],
						// The listing they were on (with its filters), for the email.
						'url'         => 0 === strpos( $page_url, '/' ) ? preg_replace( '#^(https?://[^/]+).*$#', '$1', home_url() ) . $page_url : $page_url,
						'button'      => __( 'Send', 'om-catalog' ),
						'place'       => 'questions',
					)
				)
				. '</div></dialog>';
		} elseif ( 'link' === $atts['end_primary'] && '' !== trim( (string) $atts['end_primary_url'] ) ) {
			$label   = '' !== trim( (string) $atts['end_primary_text'] ) ? $atts['end_primary_text'] : __( 'Book a private viewing', 'om-catalog' );
			$primary = '<a class="om-end-btn om-end-btn--primary" href="' . esc_url( $atts['end_primary_url'] ) . '">' . esc_html( $label ) . '</a>';
		}

		// Secondary action.
		$secondary = '';
		$mode      = in_array( $atts['end_secondary'], array( 'auto', 'top', 'link', 'none' ), true ) ? $atts['end_secondary'] : 'auto';
		if ( 'auto' === $mode ) {
			$mode = $chips ? 'clear' : 'top';
		}
		if ( 'clear' === $mode ) {
			$secondary = '<a class="om-end-btn om-end-btn--secondary om-end-clear" href="' . esc_url( $clear_url ) . '">' . esc_html( '' !== trim( (string) $atts['end_secondary_text'] ) ? $atts['end_secondary_text'] : __( 'See all designs', 'om-catalog' ) ) . '</a>';
		} elseif ( 'top' === $mode ) {
			$secondary = '<button type="button" class="om-end-btn om-end-btn--secondary om-end-top">' . esc_html( '' !== trim( (string) $atts['end_secondary_text'] ) ? $atts['end_secondary_text'] : __( 'Back to top', 'om-catalog' ) ) . '</button>';
		} elseif ( 'link' === $mode && '' !== trim( (string) $atts['end_secondary_url'] ) ) {
			$secondary = '<a class="om-end-btn om-end-btn--secondary" href="' . esc_url( $atts['end_secondary_url'] ) . '">' . esc_html( '' !== trim( (string) $atts['end_secondary_text'] ) ? $atts['end_secondary_text'] : __( 'Browse more', 'om-catalog' ) ) . '</a>';
		}

		printf(
			'<aside class="om-end-card om-end-card--%s om-end-card--%s" aria-label="%s"%s>',
			esc_attr( $layout ),
			esc_attr( $theme ),
			esc_attr__( 'End of results', 'om-catalog' ),
			'' !== $image ? ' style="--om-end-image:url(\'' . esc_url( $image ) . '\');"' : ''
		);
		echo '<div class="om-end-inner">';
		if ( '' !== $eyebrow ) {
			echo '<p class="om-end-eyebrow">' . esc_html( $eyebrow ) . '</p>';
		}
		if ( '' !== $title ) {
			echo '<p class="om-end-title">' . esc_html( $title ) . '</p>';
		}
		if ( '' !== $text ) {
			echo '<p class="om-end-text">' . esc_html( $text ) . '</p>';
		}
		if ( $primary || $secondary ) {
			echo '<div class="om-end-actions">' . $primary . $secondary . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped above.
		}
		echo '</div>';
		echo $dialog; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped above / in the inquiry renderer.
		echo '</aside>';
	}

	/**
	 * The slim toolbar that stays at the top of the screen while scrolling
	 * the results: filters, search, count, active filters, sort, top. The
	 * script shows it once the real toolbar has scrolled away.
	 */
	private function render_sticky_tools( $atts, $has_filters ) {
		$on    = in_array( $atts['sticky_on'], array( 'all', 'mobile', 'desktop' ), true ) ? $atts['sticky_on'] : 'all';
		$parts = array_map( 'trim', explode( ',', (string) $atts['sticky_parts'] ) );
		$has   = static function ( $part ) use ( $parts ) {
			return in_array( $part, $parts, true );
		};
		$s     = $this->sticky;
		echo '<div class="om-sticky-tools om-sticky-tools--on-' . esc_attr( $on ) . '" hidden><div class="om-st-inner">';
		if ( $has_filters && $has( 'filters' ) ) {
			echo '<button type="button" class="om-st-btn om-st-filters"><span class="om-st-icon om-st-icon--filters" aria-hidden="true"></span><span class="om-st-text">' . esc_html__( 'Filters', 'om-catalog' ) . '</span>' . ( $s['chips'] ? '<span class="om-st-badge">' . (int) count( $s['chips'] ) . '</span>' : '' ) . '</button>';
		}
		if ( 'yes' === $atts['show_search'] && $has( 'search' ) ) {
			echo '<button type="button" class="om-st-btn om-st-search" aria-label="' . esc_attr__( 'Search the catalog', 'om-catalog' ) . '"><span class="om-st-icon om-st-icon--search" aria-hidden="true"></span></button>';
		}
		echo '<div class="om-st-middle">';
		if ( '' !== $s['count'] && $has( 'count' ) ) {
			echo '<span class="om-st-count">' . esc_html( $s['count'] ) . '</span>';
		}
		if ( $s['chips'] && $has( 'chips' ) ) {
			echo '<span class="om-st-chips">';
			foreach ( $s['chips'] as $chip ) {
				/* translators: %s: filter name. */
				printf( '<a class="om-chip om-st-chip" href="%s"%s aria-label="%s">%s<span aria-hidden="true">&times;</span></a>', esc_url( $chip['url'] ), self::rel( $chip['url'] ), esc_attr( sprintf( __( 'Remove filter: %s', 'om-catalog' ), $chip['label'] ) ), esc_html( $chip['label'] ) ); // phpcs:ignore WordPress.Security.EscapeOutput -- rel is a fixed attribute.
			}
			echo '</span>';
		}
		echo '</div>';
		// Saved designs: shown by the script once something is saved.
		if ( 'no' !== ( $atts['save'] ?? 'yes' ) && class_exists( 'OM_Saved' ) && OM_Saved::enabled() ) {
			echo '<button type="button" class="om-st-btn om-st-saved" data-om-saved-open aria-haspopup="dialog" aria-label="' . esc_attr__( 'Saved designs', 'om-catalog' ) . '" hidden><span class="om-save-icon" aria-hidden="true"></span><span class="om-saved-count" aria-hidden="true" hidden>0</span></button>';
		}
		if ( '' !== $s['sort'] && $has( 'sort' ) ) {
			$id = 'om-st-sort-' . wp_rand( 1000, 9999 );
			echo '<span class="om-st-sort"><select id="' . esc_attr( $id ) . '" class="om-filter-nav om-sort-select" aria-label="' . esc_attr__( 'Sort by', 'om-catalog' ) . '">' . $s['sort'] . '</select></span>'; // phpcs:ignore WordPress.Security.EscapeOutput -- options escaped when built.
		}
		if ( $has( 'top' ) ) {
			echo '<button type="button" class="om-st-btn om-st-top" aria-label="' . esc_attr__( 'Back to top', 'om-catalog' ) . '"><span class="om-st-icon om-st-icon--top" aria-hidden="true"></span></button>';
		}
		echo '</div></div>';
	}

	/** The heading above the catalog: eyebrow, title, rule, text. */
	private function render_head( $atts, $active_line ) {
		$labels = self::line_labels();
		$line   = $labels[ $active_line ] ?? ucwords( str_replace( '-', ' ', $active_line ) );
		$title  = trim( str_replace( '{line}', $line, (string) $atts['head_title'] ) );
		$tag    = in_array( $atts['head_tag'], array( 'h1', 'h2', 'h3', 'p' ), true ) ? $atts['head_tag'] : 'h2';
		$align  = in_array( $atts['head_align'], array( 'left', 'center', 'right' ), true ) ? $atts['head_align'] : 'center';
		echo '<header class="om-intro-head om-intro-head--' . esc_attr( $align ) . '">';
		if ( '' !== trim( (string) $atts['head_eyebrow'] ) ) {
			echo '<p class="om-intro-eyebrow">' . esc_html( str_replace( '{line}', $line, (string) $atts['head_eyebrow'] ) ) . '</p>';
		}
		if ( '' !== $title ) {
			echo '<' . $tag . ' class="om-intro-title">' . esc_html( $title ) . '</' . $tag . '>'; // phpcs:ignore WordPress.Security.EscapeOutput -- whitelisted tag.
		}
		if ( 'yes' === $atts['head_rule'] ) {
			echo '<span class="om-intro-rule" aria-hidden="true"></span>';
		}
		if ( '' !== trim( (string) $atts['head_text'] ) ) {
			echo '<p class="om-intro-text">' . esc_html( str_replace( '{line}', $line, (string) $atts['head_text'] ) ) . '</p>';
		}
		if ( 'yes' === $atts['head_reels'] && class_exists( 'OM_Reels' ) && (int) $atts['head_reels_count'] > 0 ) {
			$reels = OM_Reels::instance()->render( array( 'line' => $active_line, 'count' => (int) $atts['head_reels_count'] ) );
			$label = trim( (string) $atts['head_reels_title'] );
			// The label only when there are stories to watch.
			$label = '' !== $label && false !== strpos( $reels, 'om-reel-bubble' ) ? '<p class="om-intro-reels-title"><span class="om-intro-reels-play" aria-hidden="true"></span>' . esc_html( $label ) . '</p>' : '';
			echo '<div class="om-intro-reels">' . $label . $reels . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped above and in the renderer.
		}
		echo '</header>';
	}

	/**
	 * The script that plays the intro once, per the block's settings. It
	 * stays out for visitors who prefer reduced motion, and always plays in
	 * the Elementor editor so changes can be previewed.
	 */
	private static function intro_script( $id, $atts, $page_url ) {
		$cfg = array(
			'id'      => $id,
			'when'    => in_array( $atts['intro_when'], array( 'first', 'session', 'always' ), true ) ? $atts['intro_when'] : 'first',
			'style'   => in_array( $atts['intro_style'], array( 'rise', 'fade', 'blur', 'zoom' ), true ) ? $atts['intro_style'] : 'rise',
			'speed'   => max( 200, min( 2000, (int) $atts['intro_speed'] ) ),
			'stagger' => max( 0, min( 400, (int) $atts['intro_stagger'] ) ),
			'cards'   => max( 0, min( 24, (int) $atts['intro_cards'] ) ),
			'toolbar' => 'yes' === $atts['intro_toolbar'],
			'page'    => 'yes' === $atts['intro_page_title'],
			// One "seen" mark per page (and per block on it).
			'key'     => substr( md5( (string) wp_parse_url( $page_url, PHP_URL_PATH ) . '|' . $id ), 0, 12 ),
		);
		return '<script>(function(w,d,c){var el=d.querySelector(\'[data-om-intro="\'+c.id+\'"]\');if(!el||el.getAttribute("data-om-intro-ran"))return;el.setAttribute("data-om-intro-ran","1");'
			. 'var edit=d.body&&d.body.classList.contains("elementor-editor-active")||!!(w.elementorFrontend&&w.elementorFrontend.isEditMode&&w.elementorFrontend.isEditMode());'
			. 'try{if(w.matchMedia&&w.matchMedia("(prefers-reduced-motion: reduce)").matches)return;if(!edit&&c.when!=="always"){var st=c.when==="session"?w.sessionStorage:w.localStorage,k="om_intro_"+c.key;if(st.getItem(k))return;st.setItem(k,"1");}}catch(e){}'
			. 'el.style.setProperty("--om-intro-d",c.speed+"ms");el.style.setProperty("--om-intro-s",c.stagger+"ms");'
			. 'var cells=el.querySelectorAll(".om-catalog-grid > *"),last=0;for(var i=0;i<cells.length;i++){var n=Math.min(i,Math.max(c.cards-1,0));cells[i].style.setProperty("--om-i",n);if(i<c.cards)last=n;}'
			. 'var h=null;if(c.page){h=d.querySelector("h1");if(h&&(el.contains(h)||h.closest(".site-header,.elementor-location-header,#masthead,[role=banner]")))h=null;if(h)h.classList.add("om-intro-page-title","om-intro--"+c.style);}'
			. 'el.classList.add("om-intro","om-intro--"+c.style);if(!c.toolbar)el.classList.add("om-intro-no-toolbar");if(!c.cards)el.classList.add("om-intro-no-cards");'
			. 'setTimeout(function(){el.classList.remove("om-intro");el.classList.add("om-intro-done");if(h)h.classList.remove("om-intro-page-title");},c.speed*1.6+last*c.stagger+300);'
			. '})(window,document,' . wp_json_encode( $cfg ) . ');</script>';
	}

	/**
	 * The active line's collections, as display groups:
	 * [ [ 'title' => ..., 'options' => [ value => label ], 'depth' => [ value => 0|1 ] ], ... ]
	 * When the admin curated collections for the line, visitors filter
	 * within exactly that set.
	 */
	private function collection_groups( $line, $line_styles ) {
		$groups = OM_API_Client::get_line_collections( $line );

		if ( ! empty( $line_styles[ $line ] ) ) {
			$labels = array();
			foreach ( $groups as $group ) {
				$labels += $group['options'];
			}
			$options = array();
			foreach ( $line_styles[ $line ] as $value ) {
				$options[ $value ] = isset( $labels[ $value ] ) ? $labels[ $value ] : $value;
			}
			return array(
				array(
					'title'   => __( 'Collection', 'om-catalog' ),
					'options' => $options,
					'depth'   => array(),
				),
			);
		}

		$out = array();
		foreach ( $groups as $group ) {
			$options = array();
			$depth   = array();
			foreach ( $group['options'] as $value => $label ) {
				// Subcategories carry "Category / Sub" labels: nest them.
				$pos = strpos( $label, ' / ' );
				if ( false !== $pos ) {
					$options[ $value ] = substr( $label, $pos + 3 );
					$depth[ $value ]   = 1;
				} else {
					$options[ $value ] = $label;
				}
			}
			$out[] = array(
				'title'   => '' !== $group['label'] ? $group['label'] : __( 'Collection', 'om-catalog' ),
				'options' => $options,
				'depth'   => $depth,
			);
		}
		return $out;
	}

	/** Name(s) a facet answers to in filter_order / filter_hide / ... */
	private static function facet_token( $facet ) {
		return 'style' === $facet['key'] ? sanitize_title( $facet['title'] ) : $facet['key'];
	}

	/**
	 * Applies the widget's filter order, hidden groups, start-closed groups
	 * and custom headings. "collections" stands for every collection group
	 * not named on its own; groups not listed keep their place at the end.
	 */
	private function arrange_facets( $facets, $atts ) {
		$tokens = static function ( $list ) {
			return array_values( array_filter( array_map( 'sanitize_title', self::csv( $list ) ) ) );
		};
		$order     = $tokens( $atts['filter_order'] );
		$hide      = $tokens( $atts['filter_hide'] );
		$collapsed = $tokens( $atts['filter_collapsed'] );
		$labels    = array();
		foreach ( explode( '|', (string) $atts['filter_labels'] ) as $pair ) {
			$bits = explode( '=', $pair, 2 );
			if ( 2 === count( $bits ) && '' !== trim( $bits[1] ) ) {
				$labels[ sanitize_title( $bits[0] ) ] = trim( $bits[1] );
			}
		}

		// "product-type" reads naturally too.
		$alias = array( 'product-type' => 'line', 'type' => 'line', 'collection' => 'collections', 'shapes' => 'shape', 'metals' => 'metal', 'prices' => 'price' );
		foreach ( array( 'order', 'hide', 'collapsed' ) as $name ) {
			$$name = array_map(
				static function ( $t ) use ( $alias ) {
					return isset( $alias[ $t ] ) ? $alias[ $t ] : $t;
				},
				$$name
			);
		}
		foreach ( $alias as $from => $to ) {
			if ( isset( $labels[ $from ] ) && ! isset( $labels[ $to ] ) ) {
				$labels[ $to ] = $labels[ $from ];
			}
		}

		$named = array();
		foreach ( $facets as $i => $facet ) {
			$facets[ $i ]['token'] = self::facet_token( $facet );
			if ( 'style' === $facet['key'] && in_array( $facets[ $i ]['token'], $order, true ) ) {
				$named[] = $i;
			}
		}

		$out    = array();
		$placed = array();
		$take   = static function ( $i ) use ( &$out, &$placed, $facets ) {
			if ( ! isset( $placed[ $i ] ) ) {
				$placed[ $i ] = true;
				$out[]        = $facets[ $i ];
			}
		};
		foreach ( $order as $token ) {
			foreach ( $facets as $i => $facet ) {
				if ( $facet['token'] === $token || ( 'collections' === $token && 'style' === $facet['key'] && ! in_array( $i, $named, true ) ) ) {
					$take( $i );
				}
			}
		}
		foreach ( array_keys( $facets ) as $i ) {
			$take( $i );
		}

		// Price came after the orders saved so far: unless an order names it, it follows the
		// collections (ahead of shape and metal), where shoppers look for it.
		if ( ! in_array( 'price', $order, true ) ) {
			$at    = null;
			$after = -1;
			foreach ( $out as $i => $facet ) {
				if ( 'price' === $facet['key'] ) {
					$at = $i;
				} elseif ( in_array( $facet['key'], array( 'line', 'style' ), true ) ) {
					$after = $i;
				}
			}
			if ( null !== $at ) {
				$price = $out[ $at ];
				array_splice( $out, $at, 1 );
				array_splice( $out, $after > $at ? $after : $after + 1, 0, array( $price ) );
			}
		}

		$first_style = true;
		$kept        = array();
		foreach ( $out as $facet ) {
			$token   = $facet['token'];
			$generic = 'style' === $facet['key'] ? 'collections' : $token;
			if ( in_array( $token, $hide, true ) || in_array( $generic, $hide, true ) ) {
				continue;
			}
			if ( isset( $labels[ $token ] ) ) {
				$facet['title'] = $labels[ $token ];
			}
			$facet['collapsed'] = in_array( $token, $collapsed, true ) || in_array( $generic, $collapsed, true );
			// The collections' "All" goes with whichever group now comes first.
			if ( 'style' === $facet['key'] ) {
				if ( ! $first_style ) {
					$facet['all'] = null;
				}
				$first_style = false;
			}
			$kept[] = $facet;
		}
		return $kept;
	}

	/**
	 * For the one-row layouts (top bar, dropdowns) all collection groups
	 * become one facet. Two groups can share a category name ("Hidden Halo"
	 * exists in Bridal Rings and Peg Heads), so duplicates are qualified.
	 */
	private function merge_collection_facets( $facets ) {
		$out    = array();
		$merged = null;
		foreach ( $facets as $facet ) {
			if ( 'style' !== $facet['key'] ) {
				$out[] = $facet;
				continue;
			}
			if ( null === $merged ) {
				$merged          = $facet;
				$merged['title'] = __( 'Collection', 'om-catalog' );
				$merged['items'] = array();
				$out[]           = &$merged;
			}
			$seen = wp_list_pluck( $merged['items'], 'label' );
			foreach ( $facet['items'] as $item ) {
				if ( in_array( $item['label'], $seen, true ) ) {
					$item['label'] .= ' (' . $facet['title'] . ')';
				}
				$merged['items'][] = $item;
			}
		}
		unset( $merged );
		return $out;
	}

	/** Filters as rows of pills/tabs above the grid. */
	private function render_top_bars( $facets, $filter_style ) {
		foreach ( $this->merge_collection_facets( $facets ) as $facet ) {
			$items = $facet['items'];
			if ( 'style' === $facet['key'] ) {
				// Keep the top bar short: top-level categories only.
				$items = array_values(
					array_filter(
						$items,
						static function ( $item ) {
							return empty( $item['depth'] ) || $item['active'];
						}
					)
				);
			}
			printf(
				'<nav class="om-filter-bar om-%s-bar om-filters-%s" aria-label="%s">',
				esc_attr( 'line' === $facet['key'] ? 'line' : ( 'style' === $facet['key'] ? 'collection' : $facet['key'] ) ),
				esc_attr( $filter_style ),
				esc_attr( $facet['title'] )
			);
			if ( $facet['all'] ) {
				$this->pill( $facet['all'] );
			}
			foreach ( $items as $item ) {
				$this->pill( $item );
			}
			echo '</nav>';
		}
	}

	private function pill( $item ) {
		printf(
			'<a class="om-filter-pill%s" href="%s"%s%s>%s</a>',
			$item['active'] ? ' is-active' : '',
			esc_url( $item['url'] ),
			$item['active'] ? ' aria-current="true"' : '',
			self::rel( $item['url'] ), // phpcs:ignore WordPress.Security.EscapeOutput -- fixed attribute.
			esc_html( $item['label'] )
		);
	}

	/**
	 * rel="nofollow" for a link into two or more catalog choices at once (a filter on a filter,
	 * a page of a filtered list). Crawlers following every combination of styles, shapes and
	 * metals ask Overnight Mountings for hundreds of lists nobody looks at, each one keeping a
	 * server worker busy; single filters and plain pages stay followable.
	 */
	public static function rel( $url ) {
		$query = (string) wp_parse_url( html_entity_decode( (string) $url, ENT_QUOTES ), PHP_URL_QUERY );
		if ( '' === $query ) {
			return '';
		}
		parse_str( $query, $params );
		$picked = 0;
		foreach ( array_keys( $params ) as $key ) {
			// The product line of a several-line catalog is where a list starts, not a choice in it.
			if ( 0 === strpos( (string) $key, 'om_' ) && 'om_line' !== $key ) {
				$picked++;
			}
		}
		return $picked >= 2 ? ' rel="nofollow"' : '';
	}

	/** Filters as a row of compact dropdowns above the grid. */
	private function render_dropdowns( $facets ) {
		echo '<div class="om-filter-dropdowns">';
		foreach ( $this->merge_collection_facets( $facets ) as $i => $facet ) {
			$id = 'om-dd-' . $facet['key'] . '-' . $i . '-' . wp_rand( 100, 999 );
			echo '<label class="om-filter-select" for="' . esc_attr( $id ) . '">';
			echo '<span class="om-filter-select-label">' . esc_html( $facet['title'] ) . '</span>';
			echo '<select id="' . esc_attr( $id ) . '" class="om-filter-nav">';
			if ( $facet['all'] ) {
				printf( '<option value="%s"%s>%s</option>', esc_url( $facet['all']['url'] ), selected( $facet['all']['active'], true, false ), esc_html( $facet['all']['label'] ) );
			}
			foreach ( $facet['items'] as $item ) {
				printf(
					'<option value="%s"%s>%s%s</option>',
					esc_url( $item['url'] ),
					selected( $item['active'], true, false ),
					! empty( $item['depth'] ) ? '&nbsp;&nbsp;&ndash; ' : '',
					esc_html( $item['label'] )
				);
			}
			echo '</select></label>';
		}
		echo '</div>';
	}

	/**
	 * Filters as a sidebar. A <details> element holds them so that on small
	 * screens they collapse behind a "Filters" button (the script opens it
	 * on wide screens); without JavaScript it simply stays open.
	 */
	private function render_sidebar( $facets, $chips, $clear_url, $atts ) {
		$title = '' !== trim( (string) $atts['filters_title'] ) ? $atts['filters_title'] : __( 'Filters', 'om-catalog' );
		echo '<aside class="om-filter-sidebar" aria-label="' . esc_attr( wp_strip_all_tags( $title ) ) . '">';
		echo '<details class="om-filter-panel" open>';
		echo '<summary class="om-filter-toggle"><span class="om-filter-toggle-icon" aria-hidden="true"></span>' . esc_html( $title );
		if ( $chips ) {
			echo ' <span class="om-filter-count">' . esc_html( count( $chips ) ) . '</span>';
		}
		echo '</summary><div class="om-filter-panel-body">';
		echo '<div class="om-filter-panel-head"><span class="om-filter-panel-title">' . esc_html( $title ) . '</span>';
		if ( $chips ) {
			echo '<a class="om-clear-filters" href="' . esc_url( $clear_url ) . '">' . esc_html__( 'Clear all', 'om-catalog' ) . '</a>';
		}
		// Phones (modern design): the panel is a bottom sheet with a close
		// button; the head row carries it.
		echo '<button type="button" class="om-filter-close" aria-label="' . esc_attr__( 'Close filters', 'om-catalog' ) . '">&times;</button>';
		echo '</div>';

		$accordion = 'no' !== $atts['filter_accordion'];
		$visible   = max( 3, min( 30, (int) $atts['filter_visible'] ) );
		foreach ( $facets as $facet ) {
			$look = '';
			if ( 'shape' === $facet['key'] && 'list' !== $atts['filter_shape_look'] ) {
				$look = 'tiles';
			} elseif ( 'metal' === $facet['key'] && 'list' !== $atts['filter_metal_look'] ) {
				$look = 'swatches';
			} elseif ( 'price' === $facet['key'] && ! empty( $facet['slider'] ) ) {
				$look = 'slider';
			} elseif ( 'price' === $facet['key'] && in_array( $atts['filter_price_look'], array( 'buttons', 'slider' ), true ) ) {
				// Buttons; a slider with too few prices to slide over shows them too.
				$look = 'pills';
			}
			$this->sidebar_shapes = 'shape' === $facet['key'];

			// The pick shows beside the heading, so a closed group still says it.
			$picked = '';
			foreach ( $facet['items'] as $item ) {
				if ( $item['active'] ) {
					$picked = $item['label'];
				}
			}
			if ( '' === $picked && ! empty( $facet['picked'] ) ) {
				$picked = $facet['picked'];
			}

			printf(
				'<div class="om-filter-group om-filter-group--%s%s%s" data-om-group="%s">',
				esc_attr( $facet['key'] ),
				'' !== $look ? ' om-filter-group--' . esc_attr( $look ) : '',
				'' !== $picked ? ' has-pick' : '',
				esc_attr( $facet['token'] )
			);
			$heading = '<span class="om-filter-heading-text">' . esc_html( $facet['title'] ) . '</span>';
			if ( '' !== $picked && 'no' !== $atts['filter_picked'] ) {
				$heading .= '<span class="om-filter-picked"><span class="screen-reader-text">' . esc_html__( 'selected:', 'om-catalog' ) . ' </span>' . esc_html( $picked ) . '</span>';
			}
			if ( $accordion ) {
				echo '<details class="om-filter-acc"' . ( empty( $facet['collapsed'] ) ? ' open' : '' ) . '>';
				echo '<summary class="om-filter-heading">' . $heading . '<span class="om-filter-chev" aria-hidden="true"></span></summary>'; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped above.
			} else {
				echo '<p class="om-filter-heading">' . $heading . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped above.
			}

			if ( 'slider' === $look ) {
				$this->price_slider( $facet['slider'] );
				echo $accordion ? '</details>' : '';
				echo '</div>';
				continue;
			}

			// Long lists show the first few options plus "Show more"; tiles
			// and swatches are compact enough to show in full.
			$collapsible = '' === $look && count( $facet['items'] ) > $visible + 2;
			$hidden      = 0;
			echo '<ul class="om-filter-list' . ( $collapsible ? ' om-filter-list--collapsible' : '' ) . '">';
			if ( $facet['all'] ) {
				$all = $facet['all'];
				if ( 'swatches' === $look ) {
					$all['swatch'] = 'all';
					$all['label']  = __( 'All', 'om-catalog' );
				}
				$this->sidebar_link( $all );
			}
			foreach ( $facet['items'] as $i => $item ) {
				$extra = $collapsible && $i >= $visible && ! $item['active'];
				$hidden += $extra ? 1 : 0;
				$this->sidebar_link( $item, $extra );
			}
			if ( $collapsible && $hidden ) {
				printf(
					'<li class="om-filter-more"><button type="button" class="om-filter-more-btn" aria-expanded="false" data-om-less="%s">%s</button></li>',
					esc_attr__( 'Show fewer', 'om-catalog' ),
					/* translators: %d: number of hidden options. */
					esc_html( sprintf( _n( 'Show %d more', 'Show %d more', $hidden, 'om-catalog' ), $hidden ) )
				);
			}
			echo '</ul>';
			echo $accordion ? '</details>' : '';
			echo '</div>';
		}
		$this->sidebar_shapes = false;
		echo '<div class="om-filter-sheet-foot"><button type="button" class="om-filter-done">' . esc_html__( 'Show results', 'om-catalog' ) . '</button></div>';
		echo '</div></details></aside>';
	}

	/**
	 * The price slider: two handles on a scale from the line's lowest to its highest price (each
	 * step a fixed share more than the last, see OM_Prices::slider), bars showing where designs
	 * sit, and Min/Max boxes for exact amounts. The boxes are a real GET form, so they work without
	 * the script and give a way to pick a range without dragging; the script moves the handles and
	 * updates the list in place once a handle is let go or the boxes are applied.
	 *
	 * @param array $s [ min, max, bars, pick (OM_Prices::range or null), base (URL without a price) ].
	 */
	private function price_slider( $s ) {
		$steps = OM_Prices::SLIDER_STEPS;
		$from  = $s['pick'] ? (int) $s['pick'][0] : 0;
		$top   = $s['pick'] ? (int) $s['pick'][1] : 0;
		$lo    = $from > $s['min'] ? OM_Prices::slider_pos( $s, $from ) : 0;
		$hi    = $top && $top < $s['max'] ? OM_Prices::slider_pos( $s, $top ) : $steps;
		$hi    = max( $lo, $hi );

		printf(
			'<div class="om-price-slider" data-om-price-slider data-min="%d" data-max="%d" data-steps="%d" data-base="%s">',
			(int) $s['min'],
			(int) $s['max'],
			(int) $steps,
			esc_url( $s['base'] )
		);

		// Where the designs sit, darker between the handles (drawing only: the list says the rest).
		$most = max( 1, max( $s['bars'] ) );
		$per  = $steps / max( 1, count( $s['bars'] ) );
		echo '<div class="om-price-bars" aria-hidden="true">';
		foreach ( $s['bars'] as $i => $n ) {
			$in = ( $i + 1 ) * $per > $lo && $i * $per < $hi;
			printf( '<span class="om-price-bar%s" style="height:%d%%"></span>', $in ? ' is-in' : '', $n ? max( 8, (int) round( 100 * $n / $most ) ) : 0 );
		}
		echo '</div>';

		printf(
			'<div class="om-price-track"><span class="om-price-rail"><span class="om-price-fill" style="left:%1$s%%;right:%2$s%%"></span></span>',
			esc_attr( round( 100 * $lo / $steps, 2 ) ),
			esc_attr( round( 100 - 100 * $hi / $steps, 2 ) )
		);
		$ends = array(
			array( 'min', $lo, __( 'Lowest price', 'om-catalog' ), $lo ? om_format_price_short( $from ) : __( 'No minimum', 'om-catalog' ) ),
			array( 'max', $hi, __( 'Highest price', 'om-catalog' ), $hi < $steps ? om_format_price_short( $top ) : __( 'No maximum', 'om-catalog' ) ),
		);
		foreach ( $ends as $end ) {
			printf(
				'<input type="range" class="om-price-range om-price-range--%1$s%6$s" min="0" max="%2$d" step="1" value="%3$d" aria-label="%4$s" aria-valuetext="%5$s" data-om-focus="range-%1$s">',
				esc_attr( $end[0] ),
				(int) $steps,
				(int) $end[1],
				esc_attr( $end[2] ),
				esc_attr( $end[3] ),
				// Handles on one spot can always be pulled apart: the low one is on top in the dear half.
				'min' === $end[0] && $lo > $steps / 2 ? ' is-top' : ''
			);
		}
		echo '</div>';

		// The boxes: a GET form to the list without a price, carrying its other choices.
		$parts = wp_parse_url( $s['base'] );
		$keep  = array();
		if ( ! empty( $parts['query'] ) ) {
			wp_parse_str( $parts['query'], $keep );
		}
		printf( '<form class="om-price-boxes" action="%s" method="get">', esc_url( strtok( $s['base'], '?' ) ) );
		foreach ( $keep as $name => $value ) {
			if ( is_scalar( $value ) && ! in_array( $name, array( 'om_price', 'om_pmin', 'om_pmax', 'om_page' ), true ) ) {
				printf( '<input type="hidden" name="%s" value="%s">', esc_attr( $name ), esc_attr( (string) $value ) );
			}
		}
		$boxes = array(
			array( 'om_pmin', __( 'Min', 'om-catalog' ), $lo ? $from : '', number_format_i18n( $s['min'] ), 'box-min', __( 'price', 'om-catalog' ) ),
			array( 'om_pmax', __( 'Max', 'om-catalog' ), $hi < $steps ? $top : '', number_format_i18n( $s['max'] ) . '+', 'box-max', __( 'price', 'om-catalog' ) ),
		);
		foreach ( $boxes as $i => $box ) {
			if ( $i ) {
				echo '<span class="om-price-dash" aria-hidden="true">&ndash;</span>';
			}
			printf(
				'<label class="om-price-box"><span class="om-price-box-label">%1$s<span class="om-visually-hidden"> %6$s</span></span><span class="om-price-box-field"><span class="om-price-box-cur" aria-hidden="true">$</span><input type="text" inputmode="numeric" name="%2$s" value="%3$s" placeholder="%4$s" autocomplete="off" maxlength="9" data-om-focus="%5$s"></span></label>',
				esc_html( $box[1] ),
				esc_attr( $box[0] ),
				esc_attr( '' !== $box[2] ? number_format_i18n( (int) $box[2] ) : '' ),
				esc_attr( $box[3] ),
				esc_attr( $box[4] ),
				esc_html( $box[5] )
			);
		}
		echo '<button type="submit" class="om-price-go" data-om-focus="go">' . esc_html__( 'Apply', 'om-catalog' ) . '</button>';
		echo '</form></div>';
	}

	/** The Min/Max boxes' amounts as a price pick ("750-2400", "5000-"), '' when both are empty. */
	private static function price_boxes( $min, $max ) {
		$amount = static function ( $value ) {
			$whole = explode( '.', (string) $value );
			return min( 9999999, (int) preg_replace( '/\D/', '', $whole[0] ) );
		};
		$min = $amount( $min );
		$max = $amount( $max );
		return $min || $max ? $min . '-' . ( $max ? $max : '' ) : '';
	}

	private function sidebar_link( $item, $extra = false ) {
		$classes = 'om-filter-link' . ( $item['active'] ? ' is-active' : '' ) . ( ! empty( $item['depth'] ) ? ' is-sub' : '' ) . ( ! empty( $item['swatch'] ) ? ' has-swatch' : '' );
		$swatch  = ! empty( $item['swatch'] ) ? '<span class="om-swatch om-swatch--' . esc_attr( $item['swatch'] ) . '" aria-hidden="true"></span>' : '';
		if ( $this->sidebar_shapes ) {
			// A line drawing of the shape (shown as tiles in the Refined design).
			$known  = array( 'round', 'oval', 'cushion', 'princess', 'emerald', 'pear', 'marquise', 'radiant', 'asscher', 'heart' );
			$slug   = sanitize_title( (string) $item['label'] );
			$icon   = in_array( $slug, $known, true ) ? $slug : ( false !== strpos( $slug, 'all' ) ? 'all' : 'other' );
			$swatch = '<span class="om-shape-icon om-shape-icon--' . esc_attr( $icon ) . '" aria-hidden="true"></span>' . $swatch;
		}
		printf(
			'<li%s><a class="%s" href="%s"%s%s>%s<span class="om-filter-link-text">%s</span></a></li>',
			$extra ? ' class="om-more-item"' : '',
			esc_attr( $classes ),
			esc_url( $item['url'] ),
			$item['active'] ? ' aria-current="true"' : '',
			self::rel( $item['url'] ), // phpcs:ignore WordPress.Security.EscapeOutput -- fixed attribute.
			$swatch, // phpcs:ignore WordPress.Security.EscapeOutput -- built from esc_attr above.
			esc_html( $item['label'] )
		);
	}

	/**
	 * Search box: a real GET form (works without JavaScript) that the
	 * script upgrades with as-you-type suggestions and in-place results.
	 * Submitting a search starts fresh: filters are cleared, the line and
	 * sort order are kept.
	 */
	private function render_search( $atts, $state, $base_url, $multi, $active_line, $url = null ) {
		$action = strtok( $base_url, '?' );
		$query  = array();
		parse_str( (string) wp_parse_url( $base_url, PHP_URL_QUERY ), $query );
		$placeholder = '' !== trim( (string) $atts['search_placeholder'] ) ? $atts['search_placeholder'] : __( 'Search by name or style number', 'om-catalog' );
		$input_id    = 'om-q-' . wp_rand( 1000, 9999 );
		// "Popular searches" this box suggests: on a page of one line, that line's own.
		$popular = OM_Search::popular_for( $multi ? self::box_lines( $atts ) : array( $active_line ) );
		?>
		<form class="om-search" role="search" action="<?php echo esc_url( $action ); ?>" method="get" data-om-line="<?php echo esc_attr( $active_line ); ?>" data-om-viewed="<?php echo esc_attr( (string) max( 0, min( 8, (int) $atts['suggest_viewed'] ) ) ); ?>"<?php echo 'no' !== $atts['suggest_prices'] && om_markup_is_configured() ? ' data-om-priced="1"' : ''; ?> data-om-popular="<?php echo esc_attr( (string) wp_json_encode( $popular ) ); ?>">
			<?php foreach ( $query as $key => $value ) : ?>
				<?php if ( is_scalar( $value ) ) : ?>
					<input type="hidden" name="<?php echo esc_attr( $key ); ?>" value="<?php echo esc_attr( $value ); ?>" />
				<?php endif; ?>
			<?php endforeach; ?>
			<?php if ( $multi ) : ?>
				<input type="hidden" name="om_line" value="<?php echo esc_attr( $active_line ); ?>" />
			<?php endif; ?>
			<?php if ( '' !== $state['sort'] ) : ?>
				<input type="hidden" name="om_sort" value="<?php echo esc_attr( $state['sort'] ); ?>" />
			<?php endif; ?>
			<label class="screen-reader-text" for="<?php echo esc_attr( $input_id ); ?>"><?php esc_html_e( 'Search the catalog', 'om-catalog' ); ?></label>
			<span class="om-search-icon" aria-hidden="true"></span>
			<input id="<?php echo esc_attr( $input_id ); ?>" class="om-search-input" type="text" inputmode="search" name="om_q" value="<?php echo esc_attr( '' !== $state['q'] ? $state['q'] : ( $state['asked'] ?? '' ) ); ?>" placeholder="<?php echo esc_attr( $placeholder ); ?>" autocomplete="off" role="combobox" aria-expanded="false" aria-autocomplete="list" aria-controls="<?php echo esc_attr( $input_id ); ?>-list" enterkeyhint="search" />
			<button class="om-search-clear" type="button" aria-label="<?php esc_attr_e( 'Clear search', 'om-catalog' ); ?>"<?php echo '' === ( '' !== $state['q'] ? $state['q'] : (string) ( $state['asked'] ?? '' ) ) ? ' hidden' : ''; ?>></button>
			<button class="om-search-submit" type="submit"><?php esc_html_e( 'Search', 'om-catalog' ); ?></button>
			<ul class="om-suggest" id="<?php echo esc_attr( $input_id ); ?>-list" role="listbox" hidden></ul>
		</form>
		<?php
		// The line's popular searches as links under the box, while nothing is searched.
		if ( $popular && $url && 'no' !== ( $atts['search_popular'] ?? 'yes' ) && '' === $state['q'] && '' === ( $state['asked'] ?? '' ) ) {
			echo '<div class="om-search-popular"><span class="om-search-popular-label">' . esc_html__( 'Popular', 'om-catalog' ) . '</span>';
			foreach ( array_slice( $popular, 0, 6 ) as $term ) {
				// On a page of several lines, the search picks its line.
				$changes = array( 'q' => $term, 'style' => '', 'shape' => '', 'metal' => '', 'price' => '' );
				$link    = $url( $changes );
				if ( $multi ) {
					$link = remove_query_arg( 'om_line', $link );
				}
				echo '<a class="om-chip om-chip--ghost" href="' . esc_url( $link ) . '" rel="nofollow">' . esc_html( $term ) . '</a>';
			}
			echo '</div>';
		}
	}

	/**
	 * A card's badges: the admin's own, "Popular" (most viewed here),
	 * "New" and the centre shape. With badge links on, the ones that match
	 * a filter or sort this grid offers link to it (Oval -> shape filter,
	 * Popular -> Most viewed, New -> Newest).
	 *
	 * @return array[] [ label, url ] ('' url = plain badge).
	 */
	private function card_badges( $product, $atts, $state, $url, $line ) {
		$labels = om_card_badges( $product, (string) $atts['badges'], (int) $atts['badge_new_days'], 'yes' === $atts['badge_shape'] );
		$links  = 'yes' === $atts['badge_links'];
		$style  = strtoupper( (string) ( $product['style_number'] ?? '' ) );
		$out    = array();
		if ( 'yes' === $atts['badge_popular'] && in_array( $style, OM_Engage::popular( $line, 5, max( 1, (int) apply_filters( 'om_popular_badges', 6, $line ) ) ), true ) ) {
			$out[] = array( __( 'Popular', 'om-catalog' ), $links && 'popular' !== $state['sort'] ? $url( array( 'sort' => 'popular', 'q' => $state['q'] ) ) : '' );
		}
		$shape = '';
		foreach ( (array) ( $product['stone_breakdown'] ?? array() ) as $stone ) {
			if ( ! empty( $stone['shape'] ) && 1 === (int) ( $stone['quantity'] ?? 0 ) ) {
				$shape = (string) $stone['shape'];
				break;
			}
		}
		foreach ( $labels as $label ) {
			$link = '';
			if ( $links && '' !== $shape && $label === $shape && 'yes' === $atts['filter_shapes'] && $state['shape'] !== $shape ) {
				$link = $url( array( 'shape' => $shape ) );
			} elseif ( $links && __( 'New', 'om-catalog' ) === $label && 'newest' !== $state['sort'] ) {
				$link = $url( array( 'sort' => 'newest', 'q' => $state['q'] ) );
			}
			$out[] = array( $label, $link );
		}
		return array_slice( $out, 0, 3 );
	}

	/**
	 * Nothing matches: a designed empty state — what happened, one-click
	 * ways out (clear everything, or drop a single filter) and popular
	 * searches to try instead.
	 */
	private function render_empty( $atts, $state, $chips, $clear_url, $url ) {
		$searching = '' !== $state['q'];
		// A search that found nothing: worth knowing (Catalog insights).
		if ( $searching && class_exists( 'OM_Stats' ) && ! wp_doing_cron() && ( wp_doing_ajax() || ! is_admin() ) && ! ( class_exists( 'OM_Insights' ) && OM_Insights::is_bot() ) ) {
			OM_Stats::add( 'search_zero', mb_strtolower( trim( preg_replace( '/\s+/', ' ', (string) $state['q'] ) ) ) );
			if ( class_exists( 'OM_Insights' ) ) {
				OM_Insights::server_event( 'search_zero', array( 'label' => mb_strtolower( trim( preg_replace( '/\s+/', ' ', (string) $state['q'] ) ) ), 'page' => $url ) );
			}
		}
		echo '<div class="om-empty-state om-empty" role="status">';
		echo '<span class="om-empty-icon" aria-hidden="true"></span>';
		echo '<h2 class="om-empty-title">' . esc_html(
			$searching
				/* translators: %s: search words. */
				? sprintf( __( 'Nothing found for "%s"', 'om-catalog' ), $state['q'] )
				: __( 'No designs match these filters', 'om-catalog' )
		) . '</h2>';
		echo '<p class="om-empty-text">' . esc_html(
			$searching
				? __( 'Check the spelling, try fewer words, or search by style number.', 'om-catalog' )
				: __( 'Try removing a filter, or start again with everything.', 'om-catalog' )
		) . '</p>';

		// A multi-line block: the search may match in another line.
		$others = array();
		if ( $searching ) {
			$block = array_filter( array_map( 'sanitize_title', explode( ',', (string) ( ! empty( $atts['lines'] ) ? $atts['lines'] : ( $atts['line'] ?? '' ) ) ) ) );
			$block = array_values( array_diff( $block, array( $state['line'] ) ) );
			if ( $block ) {
				$found  = OM_Search::search_lines( $block, $state['q'], 0 );
				$labels = self::line_labels();
				foreach ( $found['groups'] as $group ) {
					$others[] = array(
						'label' => ( $labels[ $group['line'] ] ?? ucwords( str_replace( '-', ' ', $group['line'] ) ) ) . ' (' . number_format_i18n( $group['total'] ) . ')',
						'url'   => $url( array( 'line' => $group['line'], 'q' => $state['q'], 'style' => '', 'shape' => '', 'metal' => '', 'price' => '' ) ),
					);
				}
			}
		}
		if ( $others ) {
			echo '<div class="om-empty-popular om-empty-elsewhere"><span class="om-empty-popular-label">' . esc_html__( 'Found in', 'om-catalog' ) . '</span>';
			foreach ( $others as $other ) {
				echo '<a class="om-chip om-chip--ghost" href="' . esc_url( $other['url'] ) . '" rel="nofollow">' . esc_html( $other['label'] ) . '</a>';
			}
			echo '</div>';
		}

		echo '<div class="om-empty-actions">';
		if ( $chips || $searching ) {
			echo '<a class="om-btn om-btn--solid om-clear-filters-btn" href="' . esc_url( $clear_url ) . '">' . esc_html( $searching && count( $chips ) <= 1 ? __( 'Clear search', 'om-catalog' ) : __( 'Clear all filters', 'om-catalog' ) ) . '</a>';
		}
		// With several filters, dropping just one is often enough.
		if ( count( $chips ) > 1 ) {
			foreach ( $chips as $chip ) {
				/* translators: %s: filter name. */
				printf( '<a class="om-chip" href="%s">%s<span aria-hidden="true">&times;</span></a>', esc_url( $chip['url'] ), esc_html( sprintf( __( 'Without %s', 'om-catalog' ), $chip['label'] ) ) );
			}
		}
		echo '</div>';

		$popular = 'yes' === $atts['show_search'] ? OM_Search::popular_for( self::box_lines( $atts ) ) : array();
		$popular = array_values( array_filter( $popular, static function ( $term ) use ( $state ) { return 0 !== strcasecmp( $term, $state['q'] ); } ) );
		if ( $popular ) {
			echo '<div class="om-empty-popular"><span class="om-empty-popular-label">' . esc_html__( 'Popular searches', 'om-catalog' ) . '</span>';
			foreach ( array_slice( $popular, 0, 6 ) as $term ) {
				echo '<a class="om-chip om-chip--ghost" href="' . esc_url( $url( array( 'q' => $term, 'style' => '', 'shape' => '', 'metal' => '', 'price' => '' ) ) ) . '" rel="nofollow">' . esc_html( $term ) . '</a>';
			}
			echo '</div>';
		}
		echo '</div>';
	}

	/** Result toolbar, grid and pagination (or an empty/error state). */
	private function render_results( $data, $atts, $paged, $per_page, $columns, $layout, $active_line, $chips, $clear_url, $state, $url, $base_url, $multi ) {
		if ( 'yes' === $atts['show_search'] ) {
			$this->render_search( $atts, $state, $base_url, $multi, $active_line, $url );
		}

		if ( is_wp_error( $data ) ) {
			// Designed error state with a retry (re-renders just this block).
			echo '<div class="om-empty-state om-error" role="alert">';
			echo '<span class="om-empty-icon om-empty-icon--error" aria-hidden="true"></span>';
			echo '<h2 class="om-empty-title">' . esc_html__( 'The catalog didn\'t load', 'om-catalog' ) . '</h2>';
			echo '<p class="om-empty-text">' . esc_html( om_public_error_message( $data ) ) . '</p>';
			echo '<div class="om-empty-actions"><a class="om-btn om-btn--solid om-retry" href="' . esc_url( $url( array( 'q' => $state['q'], 'page' => $paged ) ) ) . '">' . esc_html__( 'Try again', 'om-catalog' ) . '</a></div>';
			echo '</div>';
			return;
		}

		$total    = isset( $data['total_count'] ) ? (int) $data['total_count'] : count( (array) ( $data['products'] ?? array() ) );
		$products = ! empty( $data['products'] ) ? $data['products'] : array();

		// Toolbar: result count + active-filter chips on the left, sort on
		// the right.
		$show_count = 'yes' === $atts['show_count'] && $total > 0 && $products;
		$show_sort  = 'yes' === $atts['show_sort'] && '' === $state['q'] && $products;
		$this->sticky = array( 'count' => '', 'chips' => $chips, 'clear' => $clear_url, 'sort' => '', 'products' => ! empty( $products ) );
		if ( $show_count || $chips || $show_sort ) {
			echo '<div class="om-catalog-toolbar"><div class="om-toolbar-start">';
			if ( $show_count ) {
				$first = $this->window > 1 || in_array( $atts['pagination_style'], array( 'loadmore', 'infinite' ), true ) ? 1 : ( $paged - 1 ) * $per_page + 1;
				$last  = 1 === $first && $paged > 1 ? min( $total, $paged * $per_page ) : min( $total, $first + count( $products ) - 1 );
				if ( '' !== $state['q'] || '' !== ( $state['asked'] ?? '' ) ) {
					/* translators: 1: number of results, 2: search words. */
					$count_text = sprintf( _n( '%1$s result for "%2$s"', '%1$s results for "%2$s"', $total, 'om-catalog' ), number_format_i18n( $total ), '' !== $state['q'] ? $state['q'] : $state['asked'] );
				} elseif ( $total > $per_page ) {
					/* translators: 1: first item, 2: last item, 3: total. */
					$count_text = sprintf( __( 'Showing %1$s–%2$s of %3$s', 'om-catalog' ), number_format_i18n( $first ), number_format_i18n( $last ), number_format_i18n( $total ) );
				} else {
					/* translators: %s: number of designs. */
					$count_text = sprintf( _n( '%s design', '%s designs', $total, 'om-catalog' ), number_format_i18n( $total ) );
				}
				echo '<p class="om-result-count" aria-live="polite">' . esc_html( $count_text ) . '</p>';
				$this->sticky['count'] = $count_text;
			}
			if ( $chips ) {
				echo '<div class="om-active-filters">';
				foreach ( $chips as $chip ) {
					/* translators: %s: filter name. */
					printf( '<a class="om-chip" href="%s" aria-label="%s">%s<span aria-hidden="true">&times;</span></a>', esc_url( $chip['url'] ), esc_attr( sprintf( __( 'Remove filter: %s', 'om-catalog' ), $chip['label'] ) ), esc_html( $chip['label'] ) );
				}
				if ( count( $chips ) > 1 ) {
					echo '<a class="om-clear-filters" href="' . esc_url( $clear_url ) . '">' . esc_html__( 'Clear all', 'om-catalog' ) . '</a>';
				}
				echo '</div>';
			}
			echo '</div>';
			if ( 'refined' === $atts['design'] && $products ) {
				// Phones: one large photo per row, or two (remembered).
				echo '<div class="om-grid-size" role="group" aria-label="' . esc_attr__( 'Grid size', 'om-catalog' ) . '">'
					. '<button type="button" class="om-grid-size-btn" data-om-grid="1" aria-pressed="false" aria-label="' . esc_attr__( 'One per row', 'om-catalog' ) . '"><svg width="14" height="14" viewBox="0 0 14 14" aria-hidden="true"><rect x="1" y="1" width="12" height="12" rx="2" fill="none" stroke="currentColor" stroke-width="1.3"/></svg></button>'
					. '<button type="button" class="om-grid-size-btn" data-om-grid="2" aria-pressed="false" aria-label="' . esc_attr__( 'Two per row', 'om-catalog' ) . '"><svg width="14" height="14" viewBox="0 0 14 14" aria-hidden="true"><rect x="1" y="1" width="5" height="12" rx="1.5" fill="none" stroke="currentColor" stroke-width="1.3"/><rect x="8" y="1" width="5" height="12" rx="1.5" fill="none" stroke="currentColor" stroke-width="1.3"/></svg></button>'
					. '</div>';
			}
			if ( $show_sort ) {
				$labels = array(
					''       => __( 'Featured', 'om-catalog' ),
					'newest' => __( 'Newest', 'om-catalog' ),
					'popular' => __( 'Most viewed', 'om-catalog' ),
					'style'  => __( 'Style number', 'om-catalog' ),
				);
				$sort_id = 'om-sort-' . wp_rand( 1000, 9999 );
				echo '<label class="om-sort" for="' . esc_attr( $sort_id ) . '"><span>' . esc_html__( 'Sort by', 'om-catalog' ) . '</span>';
				echo '<select id="' . esc_attr( $sort_id ) . '" class="om-filter-nav om-sort-select">';
				$options = '';
				foreach ( $labels as $key => $label ) {
					$options .= sprintf( '<option value="%s"%s>%s</option>', esc_url( $url( array( 'sort' => $key ) ) ), selected( $state['sort'], $key, false ), esc_html( $label ) );
				}
				echo $options; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped above.
				echo '</select></label>';
				$this->sticky['sort'] = $options;
			}
			echo '</div>';
		}

		if ( empty( $products ) ) {
			$this->render_empty( $atts, $state, $chips, $clear_url, $url );
			return;
		}

		// Count visitor searches that found something, for "Popular
		// searches" (first page only, never the background refresh).
		$searched = '' !== $state['q'] ? $state['q'] : (string) ( $state['asked'] ?? '' );
		if ( '' !== $searched && 1 === (int) $paged && ! wp_doing_cron() && ( wp_doing_ajax() || ! is_admin() ) && ! ( class_exists( 'OM_Insights' ) && OM_Insights::is_bot() ) ) {
			om_record_search( $searched );
		}

		$card_query = is_array( $atts['card_query'] ) ? $atts['card_query'] : wp_parse_args( (string) $atts['card_query'] );
		$card_query = array_map( 'rawurlencode', array_filter( array_map( 'strval', $card_query ), 'strlen' ) );
		$prices     = 'yes' === $atts['show_prices'] && om_markup_is_configured();

		$style_attr = 'no' === $atts['inline_columns'] ? '' : ' style="--om-columns: ' . esc_attr( $columns ) . ';"';
		// A heading for the grid (seen by screen readers only), so the product names under it follow in order.
		echo '<h2 class="screen-reader-text">' . esc_html__( 'Designs', 'om-catalog' ) . '</h2>';
		echo '<div class="om-catalog-grid om-layout-' . esc_attr( $layout ) . '"' . $style_attr . ( $prices ? ' data-om-prices="' . esc_attr( $active_line ) . '"' : '' ) . ( 'yes' === $atts['quick_view'] ? om_quick_view_attr( $atts ) : '' ) . '>'; // phpcs:ignore WordPress.Security.EscapeOutput -- built from an int / escaped in om_quick_view_attr().
		$card_opts = om_card_options( $atts );
		foreach ( $products as $product ) {
			$style_number = (string) ( $product['style_number'] ?? '' );
			if ( '' === $style_number ) {
				continue;
			}
			$link = om_product_url( $active_line, $style_number );
			if ( $card_query ) {
				$link = add_query_arg( $card_query, $link );
			}
			// Filtered to one metal colour: open the product in it too.
			if ( '' !== (string) $state['metal'] && false === strpos( (string) $state['metal'], ',' ) ) {
				$link = add_query_arg( 'om_color', rawurlencode( (string) $state['metal'] ), $link );
			}
			$after = '';
			if ( '' !== (string) $atts['card_choose_url'] ) {
				$choose = str_replace( array( '%7Bline%7D', '{line}', '%7Bstyle%7D', '{style}' ), array( rawurlencode( $active_line ), rawurlencode( $active_line ), rawurlencode( $style_number ), rawurlencode( $style_number ) ), (string) $atts['card_choose_url'] );
				$after  = '<a class="om-card-choose" href="' . esc_url( $choose ) . '">' . esc_html( '' !== trim( (string) $atts['card_choose_text'] ) ? $atts['card_choose_text'] : __( 'Choose this setting', 'om-catalog' ) ) . '<span class="om-visually-hidden">: ' . esc_html( (string) ( $product['title'] ?? $style_number ) ) . '</span></a>';
			}
			echo om_render_card( // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in the renderer.
				$product,
				$active_line,
				array(
					'after'  => $after,
					'link'   => $link,
					'prices' => $prices,
					'badges' => $this->card_badges( $product, $atts, $state, $url, $active_line ),
					// Filtered by metal colour: show photos in that colour.
					'color'  => (string) $state['metal'],
				) + $card_opts
			);
		}
		$total_pages = (int) ceil( $total / $per_page );
		// The last design is on screen: close the grid with the end card.
		if ( 'yes' === $atts['end_card'] && $paged >= $total_pages ) {
			$this->render_end_card( $atts, $state, $chips, $clear_url, $active_line, $total, $url( array( 'q' => $state['q'] ) ) );
		}
		echo '</div>';

		if ( $total_pages > 1 && 'classic' !== $atts['design'] ) {
			// "You've viewed 9 of 40" with a progress bar.
			$seen = min( $total, $paged * $per_page );
			printf(
				'<div class="om-progress"><p class="om-progress-text">%s</p><span class="om-progress-bar" aria-hidden="true"><span style="width:%s%%"></span></span></div>',
				/* translators: 1: designs seen so far, 2: total. */
				esc_html( sprintf( __( "You've viewed %1\$s of %2\$s designs", 'om-catalog' ), number_format_i18n( $seen ), number_format_i18n( $total ) ) ),
				esc_attr( round( 100 * $seen / max( 1, $total ), 1 ) )
			);
		}
		if ( in_array( $atts['pagination_style'], array( 'loadmore', 'infinite' ), true ) ) {
			// A real link, so it works without JavaScript too; the script
			// appends the next page instead of navigating.
			if ( $paged < $total_pages ) {
				$next = $url( array( 'page' => $paged + 1, 'q' => $state['q'] ) );
				printf(
					'<div class="om-load-more%s"><a class="om-load-more-btn" href="%s"%s data-om-upto="%s">%s</a></div>',
					'infinite' === $atts['pagination_style'] ? ' is-infinite' : '',
					esc_url( $next ),
					self::rel( $next ), // phpcs:ignore WordPress.Security.EscapeOutput -- fixed attribute.
					esc_url( add_query_arg( 'om_upto', $paged + 1, $url( array( 'page' => 1, 'q' => $state['q'] ) ) ) ),
					/* translators: %s: number of designs. */
					esc_html( sprintf( __( 'Show %s more', 'om-catalog' ), number_format_i18n( min( $per_page, $total - $paged * $per_page ) ) ) )
				);
			}
			return;
		}
		if ( $total_pages > 1 ) {
			echo '<nav class="om-pagination" aria-label="' . esc_attr__( 'Pages', 'om-catalog' ) . '">';
			$pages = (string) paginate_links(
				array(
					'base'      => str_replace( '999999999', '%#%', $url( array( 'page' => 999999999, 'q' => $state['q'] ) ) ),
					'format'    => '',
					'total'     => $total_pages,
					'current'   => min( $paged, $total_pages ),
					'mid_size'  => 1,
					'prev_text' => '&lsaquo;',
					'next_text' => '&rsaquo;',
				)
			);
			// Pages of a filtered list: not for crawlers (see rel()).
			if ( '' !== self::rel( $url( array( 'page' => 2, 'q' => $state['q'] ) ) ) ) {
				$pages = str_replace( '<a class="', '<a rel="nofollow" class="', $pages );
			}
			echo $pages; // phpcs:ignore WordPress.Security.EscapeOutput -- core function, escaped internally.
			echo '</nav>';
		}
	}

	/**
	 * One listing page, from cache or the API. Shared with the background
	 * refresh (OM_Warmer), which re-fetches the pages visitors actually
	 * use before they expire, so the cache keys must match exactly.
	 *
	 * @param string $line  Product line.
	 * @param array  $args  API query incl. limit/offset (empty values allowed).
	 * @param bool   $fresh Skip the cache (background refresh).
	 * @return array|WP_Error
	 */
	public static function fetch_listing( $line, $args, $fresh = false ) {
		$cache_key = 'om_listing_' . md5( $line . '|' . wp_json_encode( $args ) );
		$data      = $fresh ? false : get_transient( $cache_key );
		if ( false === $data ) {
			$data = OM_API_Client::get_products( $line, array_filter( $args ) );
			if ( ! is_wp_error( $data ) ) {
				$ttl = OM_Warmer::listing_ttl();
				set_transient( $cache_key, $data, $ttl );
				if ( isset( $data['total_count'] ) ) {
					$without_offset = $args;
					unset( $without_offset['offset'] );
					set_transient( 'om_total_' . md5( $line . '|' . wp_json_encode( $without_offset ) ), (int) $data['total_count'], $ttl );
				}
			}
		}
		if ( ! $fresh ) {
			OM_Warmer::remember( $line, $args );
		}
		return $data;
	}
}
