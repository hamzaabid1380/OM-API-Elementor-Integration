<?php
/**
 * Site search: results while typing in the header (catalog designs, the shop's categories, pages and
 * blog posts), and the results page in the kit's look.
 *
 * WordPress's own search only reads the text of pages and posts, so it never finds a design, and its
 * results page is the theme's. Here the catalog's designs come from OM Catalog's search index (the one
 * its catalog search uses), pages are ranked by their title first, and the blog's posts keep
 * WordPress's search with page numbers.
 *
 * @package WulfKit
 */

defined( 'ABSPATH' ) || exit;

class WK_Search {
	/** The pages' search rows, rebuilt when a page is saved. */
	const PAGES = 'wk_search_pages_v2';
	/** Designs from each product line on the results page; and on a line's own results, per page. */
	const PER_LINE  = 4;
	const LINE_PAGE = 24;
	/** Lines shown with their designs on the results page; the rest are listed as links. */
	const LINES_SHOWN = 3;
	/** Words that say nothing about what's wanted. */
	const STOP = array( 'a', 'an', 'the', 'and', 'or', 'for', 'of', 'in', 'on', 'to', 'with', 'my', 'your', 'our', 'me', 'near', 'i', 'is', 'are', 'what', 'how', 'do', 'does', 'can', 'at', 'by', 'from', 'best', 'buy', 'shop', 'get', 'wulf', 'wulfs' );

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_action( 'pre_get_posts', array( __CLASS__, 'main_query' ) );
		foreach ( array( 'save_post_page', 'deleted_post', 'trashed_post', 'untrashed_post' ) as $hook ) {
			add_action( $hook, array( __CLASS__, 'forget' ) );
		}
	}

	/** The results page is drawn in the kit's look (with the blog's other pages, Wulf Kit › Settings › Blog posts). */
	public static function kit_page() {
		return '1' === (string) WK_Settings::get( 'post_layout' );
	}

	public static function forget() {
		delete_transient( self::PAGES );
	}

	/** On the results page, WordPress's own list is the blog's posts, twelve to a page; pages and designs have their own sections. */
	public static function main_query( $q ) {
		if ( is_admin() || ! $q->is_main_query() || ! $q->is_search() || ! self::kit_page() ) {
			return;
		}
		$q->set( 'post_type', 'post' );
		$q->set( 'posts_per_page', 12 );
	}

	public static function routes() {
		register_rest_route(
			'wulf-kit/v1',
			'/search',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'rest' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'q' => array(
						'type'    => 'string',
						'default' => '',
					),
				),
			)
		);
	}

	/** Results while typing; with nothing typed, popular searches and the shop's lines. */
	public static function rest( WP_REST_Request $request ) {
		$q    = self::clean( (string) $request->get_param( 'q' ) );
		$data = mb_strlen( $q ) < 2 ? self::starters() : self::suggest( $q );
		$res  = rest_ensure_response( $data );
		$res->header( 'Cache-Control', empty( $data['pending'] ) ? 'public, max-age=300' : 'no-store' );
		$res->header( 'X-Robots-Tag', 'noindex' );
		return $res;
	}

	/** What was typed, tidied: no tags or stars, single spaces, at most 80 characters. */
	public static function clean( $q ) {
		$q = trim( (string) preg_replace( '/\s+/u', ' ', str_replace( '*', ' ', wp_strip_all_tags( (string) $q ) ) ) );
		return mb_substr( $q, 0, 80 );
	}

	/** A title as plain text ("Services &#038; Repairs" is "Services & Repairs"). */
	public static function title( $post ) {
		return self::plain( get_the_title( $post ) );
	}

	/** Text as plain text: no tags, no character codes ("News &amp; Local" is "News & Local"). */
	public static function plain( $text ) {
		return trim( html_entity_decode( wp_strip_all_tags( (string) $text ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
	}

	/** Lower case, no accents, letters and digits only. */
	public static function norm( $text ) {
		$text = mb_strtolower( remove_accents( wp_strip_all_tags( (string) $text ) ) );
		return trim( (string) preg_replace( '/[^a-z0-9]+/', ' ', $text ) );
	}

	/** The words that matter, each cut to its stem ("rings" → "ring", "watches" → "watch"); at most eight. */
	public static function words( $q ) {
		$out = array();
		foreach ( explode( ' ', self::norm( $q ) ) as $w ) {
			if ( '' === $w || in_array( $w, self::STOP, true ) || ( strlen( $w ) < 2 && ! ctype_digit( $w ) ) ) {
				continue;
			}
			if ( strlen( $w ) > 4 && 'ies' === substr( $w, -3 ) ) {
				$w = substr( $w, 0, -3 ) . 'y';
			} elseif ( strlen( $w ) > 4 && preg_match( '/(s|x|z|ch|sh)es$/', $w ) ) {
				$w = substr( $w, 0, -2 );
			} elseif ( strlen( $w ) > 3 && 's' === substr( $w, -1 ) && 'ss' !== substr( $w, -2 ) ) {
				$w = substr( $w, 0, -1 );
			}
			$out[ $w ] = true;
		}
		return array_slice( array_keys( $out ), 0, 8 );
	}

	/** A results page address: the search, and optionally one product line's designs. */
	public static function url( $q, $line = '', $page = 1 ) {
		$args = array( 's' => rawurlencode( $q ) );
		if ( '' !== $line ) {
			$args['wk_line'] = rawurlencode( $line );
		}
		if ( $page > 1 ) {
			$args['wk_dp'] = (int) $page;
		}
		return add_query_arg( $args, home_url( '/' ) );
	}

	/* ---------- What's found ---------- */

	public static function suggest( $q ) {
		$designs = self::designs( $q, 6 );
		$pages   = self::pages( self::words( $q ), 4 );
		$posts   = self::posts( $q, 3 );
		return array(
			'q'         => $q,
			'designs'   => $designs['items'],
			'total'     => $designs['total'],
			'lines'     => $designs['lines'],
			'shop'      => self::shop( $q, $designs['groups'] ),
			'pages'     => $pages['items'],
			'pageTotal' => $pages['total'],
			'posts'     => $posts['items'],
			'postTotal' => $posts['total'],
			'all'       => self::url( $q ),
			'pending'   => $designs['pending'],
		);
	}

	/** Popular searches (OM Catalog › Settings › Search, then what visitors search most) and the shop's lines. */
	public static function starters() {
		return array(
			'popular' => function_exists( 'om_popular_searches' ) ? array_values( array_map( 'strval', (array) om_popular_searches( 8 ) ) ) : array(),
			'browse'  => self::browse(),
		);
	}

	/** The catalog's product lines, each with the page that lists it. */
	public static function browse() {
		$out = array();
		if ( ! class_exists( 'OM_Shortcodes' ) || ! class_exists( 'OM_SEO' ) ) {
			return $out;
		}
		foreach ( OM_Shortcodes::line_labels() as $line => $label ) {
			if ( 'in-stock' === $line ) {
				continue;
			}
			$page = OM_SEO::line_page( $line );
			if ( ! empty( $page['url'] ) ) {
				$out[] = array(
					't' => self::plain( $label ),
					'u' => (string) $page['url'],
				);
			}
		}
		return $out;
	}

	/** The catalog's product lines that can be searched. */
	private static function lines() {
		if ( ! class_exists( 'OM_Search' ) || ! class_exists( 'OM_Shortcodes' ) ) {
			return array();
		}
		return array_values( array_diff( array_keys( OM_Shortcodes::line_labels() ), array( 'in-stock' ) ) );
	}

	private static function label( $line ) {
		$labels = class_exists( 'OM_Shortcodes' ) ? OM_Shortcodes::line_labels() : array();
		return (string) ( $labels[ $line ] ?? ucwords( str_replace( '-', ' ', $line ) ) );
	}

	/**
	 * Designs from every line: the best-matching line's first, then one from each of the next two, then
	 * more of the best line. A line whose search index isn't built yet is built (one per request) and
	 * reported as pending, so the script asks again.
	 */
	public static function designs( $q, $limit, $per_line = 4 ) {
		$out   = array(
			'items'   => array(),
			'total'   => 0,
			'lines'   => array(),
			'groups'  => array(),
			'pending' => false,
		);
		$lines = self::lines();
		if ( ! $lines ) {
			return $out;
		}
		$res            = OM_Search::search_lines( $lines, $q, max( $limit, $per_line ) );
		$out['total']   = (int) $res['total'];
		$out['pending'] = ! empty( $res['pending'] );
		$out['groups']  = (array) $res['groups'];
		foreach ( $out['groups'] as $g ) {
			$out['lines'][] = array(
				'line'  => $g['line'],
				'label' => self::plain( self::label( $g['line'] ) ),
				'total' => (int) $g['total'],
				'u'     => self::url( $q, $g['line'] ),
			);
		}
		$plan = array( 4, 1, 1 );
		$used = array();
		foreach ( $out['groups'] as $i => $g ) {
			$used[ $i ] = 0;
			foreach ( array_slice( $g['items'], 0, $plan[ $i ] ?? 0 ) as $p ) {
				$out['items'][] = self::item( $g['line'], $p );
				$used[ $i ]++;
			}
		}
		foreach ( $out['groups'] as $i => $g ) {
			foreach ( array_slice( $g['items'], $used[ $i ] ) as $p ) {
				if ( count( $out['items'] ) >= $limit ) {
					break 2;
				}
				$out['items'][] = self::item( $g['line'], $p );
			}
		}
		$out['items'] = array_slice( $out['items'], 0, $limit );
		return $out;
	}

	private static function item( $line, $p ) {
		$title = (string) ( $p['title'] ?? '' );
		// A few names come in capitals ("OVAL HALO"); shown as a name.
		if ( '' !== $title && mb_strtoupper( $title ) === $title && preg_match( '/[A-Z]{3}/', $title ) ) {
			$title = ucwords( mb_strtolower( $title ) );
		}
		return array(
			't'   => '' !== $title ? $title : (string) $p['style_number'],
			's'   => (string) $p['style_number'],
			'img' => (string) ( $p['images'][0] ?? '' ),
			'u'   => om_product_url( $line, $p['style_number'] ),
			'l'   => self::label( $line ),
		);
	}

	/**
	 * Shop links for what the search names: a line ("earrings": the Earrings page) or one of a line's
	 * categories ("tennis bracelet": Bracelets, Tennis), as the catalog's own search box reads it.
	 */
	public static function shop( $q, $groups ) {
		$out = array();
		if ( ! class_exists( 'OM_Search' ) || ! class_exists( 'OM_SEO' ) ) {
			return $out;
		}
		$named = (string) OM_Search::line_for( $q );
		$lines = array_unique( array_filter( array_merge( array( $named ), wp_list_pluck( (array) $groups, 'line' ) ) ) );
		foreach ( $lines as $line ) {
			if ( count( $out ) >= 3 ) {
				break;
			}
			$page = OM_SEO::line_page( $line );
			if ( empty( $page['url'] ) ) {
				continue;
			}
			$cats  = OM_Search::categories( $line );
			$meant = OM_Search::understand( $q, $line, $cats );
			if ( ! $meant && $line !== $named ) {
				continue;
			}
			$name = self::label( $line );
			$url  = (string) $page['url'];
			if ( $meant && '' !== (string) $meant['style'] ) {
				$cat  = (string) ( $cats[ $meant['style'] ] ?? $meant['style'] );
				/* translators: 1: a category, like "Tennis"; 2: a product line, like "Bracelets" */
				$name = sprintf( __( '%1$s · %2$s', 'wulf-kit' ), $cat, $name );
				$url  = add_query_arg( 'om_style', rawurlencode( (string) $meant['style'] ), $url );
			} else {
				/* translators: %s: a product line, like "Earrings" */
				$name = sprintf( __( 'All %s', 'wulf-kit' ), $name );
			}
			$out[] = array(
				't' => self::plain( $name ),
				'u' => $url,
			);
		}
		return $out;
	}

	/** Pages: every word must appear; a word in the title counts most, then in the search title and description, then the text. */
	public static function pages( $words, $limit ) {
		$found = array();
		if ( ! $words ) {
			return array(
				'items' => array(),
				'total' => 0,
			);
		}
		$phrase = implode( ' ', $words );
		$strong = false;
		foreach ( self::page_rows() as $r ) {
			$score = 0;
			$named = false;
			foreach ( $words as $w ) {
				$re = '/\b' . preg_quote( $w, '/' ) . '/';
				if ( preg_match( $re, $r['k'] ) ) {
					$score += 10;
					$named  = true;
				} elseif ( preg_match( $re, $r['m'] ) ) {
					$score += 4;
					$named  = true;
				} elseif ( preg_match( $re, $r['x'] ) ) {
					$score += 1;
				} else {
					$score = 0;
					break;
				}
			}
			if ( $score ) {
				if ( count( $words ) > 1 && false !== strpos( $r['k'], $phrase ) ) {
					$score += 8;
				}
				$strong  = $strong || $named;
				$found[] = array( $score, $r, $named );
			}
		}
		// Pages that only mention the words in passing count when none has them in its title or description.
		if ( $strong ) {
			$found = array_values(
				array_filter(
					$found,
					static function ( $f ) {
						return $f[2];
					}
				)
			);
		}
		usort(
			$found,
			static function ( $a, $b ) {
				return $b[0] <=> $a[0] ?: mb_strlen( $a[1]['t'] ) <=> mb_strlen( $b[1]['t'] );
			}
		);
		$items = array();
		foreach ( array_slice( $found, 0, $limit ) as $f ) {
			$items[] = array(
				't' => $f[1]['t'],
				'u' => $f[1]['u'],
				'd' => $f[1]['d'],
			);
		}
		return array(
			'items' => $items,
			'total' => count( $found ),
		);
	}

	/** Blog posts, as WordPress's search finds them (title first). */
	public static function posts( $q, $limit ) {
		$query = new WP_Query(
			array(
				's'                   => $q,
				'post_type'           => 'post',
				'post_status'         => 'publish',
				'posts_per_page'      => $limit,
				'ignore_sticky_posts' => true,
			)
		);
		$items = array();
		foreach ( $query->posts as $p ) {
			$cat     = WK_Site::post_category( $p->ID );
			$items[] = array(
				't' => self::title( $p ),
				'u' => get_permalink( $p ),
				'd' => $cat ? self::plain( $cat->name ) : get_the_date( '', $p ),
			);
		}
		return array(
			'items' => $items,
			'total' => (int) $query->found_posts,
		);
	}

	/**
	 * Every published page that search engines may show, as search rows: k (title and address words),
	 * m (search title, description, focus keywords), x (the page's text), and what a result shows.
	 * Not the homepage (every search would find it), the thank-you page, the page-not-found page, other
	 * homepage designs, or pages set to noindex.
	 */
	private static function page_rows() {
		$rows = get_transient( self::PAGES );
		if ( is_array( $rows ) ) {
			return $rows;
		}
		$rows  = array();
		$skip  = array_filter( array( (int) WK_Settings::get( 'not_found_page' ), (int) ( WK_Pages::built()['thank-you'] ?? 0 ) ) );
		$pages = get_posts(
			array(
				'post_type'        => 'page',
				'post_status'      => 'publish',
				'numberposts'      => 400,
				'has_password'     => false,
				'suppress_filters' => true,
			)
		);
		$front = (int) get_option( 'page_on_front' );
		foreach ( $pages as $p ) {
			$title  = self::title( $p );
			$robots = get_post_meta( $p->ID, 'rank_math_robots', true );
			if ( (int) $p->ID === $front || in_array( (int) $p->ID, $skip, true ) || 'thank-you' === $p->post_name || ( is_array( $robots ) && in_array( 'noindex', $robots, true ) ) || preg_match( '/^home\s*\(/i', $title ) ) {
				continue;
			}
			$vars = static function ( $text ) {
				return trim( (string) preg_replace( '/\s+/', ' ', preg_replace( '/%[a-z_]+%/i', ' ', (string) $text ) ) );
			};
			$text = self::page_text( $p );
			$desc = $vars( get_post_meta( $p->ID, 'rank_math_description', true ) );
			if ( mb_strlen( $desc ) < 40 ) {
				$desc = wp_trim_words( $text, 22, '…' );
			}
			$rows[] = array(
				't' => $title,
				'u' => get_permalink( $p ),
				'd' => $desc,
				'k' => self::norm( $title . ' ' . str_replace( '-', ' ', $p->post_name ) ),
				'm' => self::norm( $vars( get_post_meta( $p->ID, 'rank_math_title', true ) ) . ' ' . $desc . ' ' . get_post_meta( $p->ID, 'rank_math_focus_keyword', true ) ),
				'x' => mb_substr( self::norm( $text ), 0, 8000 ),
			);
		}
		set_transient( self::PAGES, $rows, 12 * HOUR_IN_SECONDS );
		return $rows;
	}

	/** A page's words: from its Elementor sections when it has them (what visitors read), else its content. */
	private static function page_text( $p ) {
		$raw  = get_post_meta( $p->ID, '_elementor_data', true );
		$data = is_string( $raw ) && '' !== $raw ? json_decode( $raw, true ) : ( is_array( $raw ) ? $raw : null );
		if ( ! is_array( $data ) ) {
			return trim( (string) preg_replace( '/\s+/', ' ', wp_strip_all_tags( strip_shortcodes( (string) $p->post_content ) ) ) );
		}
		$bits = array();
		array_walk_recursive(
			$data,
			static function ( $v ) use ( &$bits ) {
				if ( is_string( $v ) && strlen( $v ) > 2 && false !== strpos( $v, ' ' ) && ! preg_match( '#^(https?:|/|\#|\{|\[|rgba?\()#i', $v ) ) {
					$bits[] = $v;
				}
			}
		);
		return trim( (string) preg_replace( '/\s+/', ' ', wp_strip_all_tags( str_replace( '*', '', implode( ' ', $bits ) ) ) ) );
	}

	/* ---------- The results page ---------- */

	/** The catalog's cards and their prices on the results page. */
	public static function assets() {
		add_action(
			'wp_enqueue_scripts',
			static function () {
				foreach ( array( 'om-catalog-css' ) as $h ) {
					if ( wp_style_is( $h, 'registered' ) ) {
						wp_enqueue_style( $h );
					}
				}
				if ( wp_script_is( 'om-catalog-js', 'registered' ) ) {
					wp_enqueue_script( 'om-catalog-js' );
				}
			},
			20
		);
	}

	/** Everything the results page shows, worked out once. */
	public static function results() {
		static $r = null;
		if ( null !== $r ) {
			return $r;
		}
		global $wp_query;
		$q     = self::clean( get_search_query( false ) );
		$paged = WK_Site::current_page();
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- a public results page.
		$line = isset( $_GET['wk_line'] ) ? sanitize_title( wp_unslash( $_GET['wk_line'] ) ) : '';
		$dp   = isset( $_GET['wk_dp'] ) ? max( 1, (int) $_GET['wk_dp'] ) : 1;
		// phpcs:enable
		$line = in_array( $line, self::lines(), true ) ? $line : '';
		$r    = array(
			'q'       => $q,
			'paged'   => $paged,
			'line'    => $line,
			'dp'      => $dp,
			'groups'  => array(),
			'total'   => 0,
			'hits'    => array(),
			'pending' => false,
			'shop'    => array(),
			'pages'   => array(),
			'pTotal'  => 0,
			'posts'   => (int) $wp_query->found_posts,
			'bTotal'  => (int) $wp_query->max_num_pages,
		);
		if ( '' === $q ) {
			return $r;
		}
		if ( '' !== $line ) {
			$hits         = OM_Search::search( $line, $q );
			$r['hits']    = is_wp_error( $hits ) ? array() : $hits;
			$r['pending'] = is_wp_error( $hits );
			$r['total']   = count( $r['hits'] );
			return $r;
		}
		if ( 1 === $paged ) {
			$d            = self::designs( $q, 0, self::PER_LINE );
			$r['groups']  = $d['groups'];
			$r['total']   = $d['total'];
			$r['pending'] = $d['pending'];
			$r['shop']    = self::shop( $q, $d['groups'] );
			$pages        = self::pages( self::words( $q ), 6 );
			$r['pages']   = $pages['items'];
			$r['pTotal']  = $pages['total'];
		}
		return $r;
	}

	/** "60 designs, 3 pages and 12 blog posts". */
	private static function counts( $r ) {
		$bits = array();
		if ( $r['total'] ) {
			/* translators: %s: number of designs */
			$bits[] = sprintf( _n( '%s design', '%s designs', $r['total'], 'wulf-kit' ), number_format_i18n( $r['total'] ) );
		}
		if ( $r['pTotal'] ) {
			/* translators: %s: number of pages */
			$bits[] = sprintf( _n( '%s page', '%s pages', $r['pTotal'], 'wulf-kit' ), number_format_i18n( $r['pTotal'] ) );
		}
		if ( $r['posts'] ) {
			/* translators: %s: number of blog posts */
			$bits[] = sprintf( _n( '%s blog post', '%s blog posts', $r['posts'], 'wulf-kit' ), number_format_i18n( $r['posts'] ) );
		}
		if ( ! $bits ) {
			return '';
		}
		$last = array_pop( $bits );
		/* translators: 1: a list like "60 designs, 3 pages", 2: the last item, like "12 blog posts" */
		return $bits ? sprintf( __( '%1$s and %2$s', 'wulf-kit' ), implode( ', ', $bits ), $last ) : $last;
	}

	public static function banner() {
		$r    = self::results();
		$q    = $r['q'];
		$bits = array( __( 'Search', 'wulf-kit' ) );
		if ( '' !== $r['line'] && $r['dp'] > 1 ) {
			/* translators: %d: page number */
			$bits[] = sprintf( __( 'Page %d', 'wulf-kit' ), $r['dp'] );
		} elseif ( $r['paged'] > 1 && $r['bTotal'] > 1 ) {
			/* translators: 1: page number, 2: number of pages */
			$bits[] = sprintf( __( 'Page %1$d of %2$d', 'wulf-kit' ), $r['paged'], $r['bTotal'] );
		}
		if ( '' === $q ) {
			$title = __( 'Search *Wulf*', 'wulf-kit' );
			$lead  = __( 'Find a ring or other piece by name, shape or style number, or a service, a guide or a blog post.', 'wulf-kit' );
		} elseif ( '' !== $r['line'] ) {
			/* translators: 1: what was searched, 2: a product line, like "Engagement Rings" */
			$title = sprintf( __( '%2$s: *%1$s*', 'wulf-kit' ), $q, self::label( $r['line'] ) );
			/* translators: %s: number of designs */
			$lead = $r['total'] ? sprintf( _n( '%s design matches.', '%s designs match.', $r['total'], 'wulf-kit' ), number_format_i18n( $r['total'] ) ) : __( 'No designs in this line match.', 'wulf-kit' );
		} else {
			/* translators: %s: what was searched */
			$title = sprintf( __( 'Results for *%s*', 'wulf-kit' ), $q );
			$n     = self::counts( $r );
			/* translators: %s: what was searched */
			$lead = '' !== $n ? $n . '.' : sprintf( __( 'Nothing matched “%s”. Try a style number, a shape like oval, or one of the searches below.', 'wulf-kit' ), $q );
		}
		WK_Site::widget(
			'wk-pagehero',
			array(
				'crumbs'         => 'yes',
				'crumb_mid'      => '' !== $r['line'] ? __( 'Search', 'wulf-kit' ) : '',
				'crumb_mid_link' => array( 'url' => '' !== $r['line'] ? self::url( $q ) : '' ),
				'crumb_last'     => '' !== $r['line'] ? self::label( $r['line'] ) : __( 'Search', 'wulf-kit' ),
				'eyebrow'        => implode( ' · ', $bits ),
				'title'          => $title,
				'title_tag'      => 'h1',
				'lead'           => $lead,
				'tone'           => 'ivory',
				'call_line'      => '',
				'assure_note'    => '',
				'trust'          => array(),
				'media'          => 'none',
				'spot'           => 'off',
				'b1_text'        => '',
				'b2_text'        => '',
			),
			'wksr1'
		);
	}

	/** The search box (with results while typing), then designs, shop links and pages; the blog's posts follow. */
	public static function body() {
		$r     = self::results();
		$q     = $r['q'];
		$first = 1 === $r['paged'] && '' === $r['line'];
		echo '<div class="wk wk-search" data-wk="search"><section class="sec sp-top"><div class="wrap">';
		self::form( $q );
		if ( '' === $q ) {
			self::starters_html();
			echo '</div></section></div>';
			return;
		}
		if ( $r['pending'] ) {
			echo '<p class="sp-note" role="status">' . esc_html__( 'Some designs are still being gathered from the catalog.', 'wulf-kit' ) . ' <a href="' . esc_url( '' !== $r['line'] ? self::url( $q, $r['line'], $r['dp'] ) : self::url( $q ) ) . '">' . esc_html__( 'Refresh the results', 'wulf-kit' ) . '</a></p>';
		}
		if ( '' !== $r['line'] ) {
			self::line_view( $r );
			echo '</div></section></div>';
			return;
		}
		if ( $first ) {
			if ( $r['shop'] ) {
				echo '<nav class="sp-shop" aria-label="' . esc_attr__( 'Shop', 'wulf-kit' ) . '"><span class="sp-shop-h">' . esc_html__( 'Shop', 'wulf-kit' ) . '</span>';
				foreach ( $r['shop'] as $s ) {
					echo '<a class="opt" href="' . esc_url( $s['u'] ) . '">' . esc_html( $s['t'] ) . '</a>';
				}
				echo '</nav>';
			}
			if ( $r['groups'] ) {
				self::designs_html( $r );
			}
			if ( $r['pages'] ) {
				self::pages_html( $r );
			}
			if ( ! $r['total'] && ! $r['pTotal'] && ! $r['posts'] ) {
				self::starters_html();
			}
		}
		echo '</div></section></div>';
	}

	/** A section's title and count, laid out as the kit's own section heads (the blog's below). */
	private static function head( $title, $lead ) {
		if ( WK_Plugin::is_day() ) {
			echo '<div class="shead sh-split"><div class="sh-main"><h2 class="h2">' . esc_html( $title ) . '</h2></div><div class="sh-side"><p class="lead">' . esc_html( $lead ) . '</p></div></div>';
			return;
		}
		echo '<div class="shead"><div><h2 class="h2">' . esc_html( $title ) . '</h2><p class="lead">' . esc_html( $lead ) . '</p></div></div>';
	}

	private static function form( $q ) {
		echo '<form class="sp-form" role="search" method="get" action="' . esc_url( home_url( '/' ) ) . '" data-wk-live>'
			. '<label class="sr" for="wk-sp-q">' . esc_html__( 'Search the site', 'wulf-kit' ) . '</label>'
			. '<div class="sp-row"><input id="wk-sp-q" type="search" name="s" value="' . esc_attr( $q ) . '" placeholder="' . esc_attr__( 'Search rings, diamonds, jewelry', 'wulf-kit' ) . '" autocomplete="off" spellcheck="false">'
			. '<button type="submit" class="btn btn-ink">' . esc_html__( 'Search', 'wulf-kit' ) . '</button></div></form>';
	}

	/** Popular searches and the shop's lines: on an empty search, and when nothing matched. */
	private static function starters_html() {
		$s = self::starters();
		if ( $s['popular'] ) {
			echo '<div class="sp-sec"><h2 class="sp-h">' . esc_html__( 'Popular searches', 'wulf-kit' ) . '</h2><div class="sp-chips">';
			foreach ( $s['popular'] as $t ) {
				echo '<a class="opt" href="' . esc_url( self::url( $t ) ) . '">' . esc_html( $t ) . '</a>';
			}
			echo '</div></div>';
		}
		if ( $s['browse'] ) {
			echo '<div class="sp-sec"><h2 class="sp-h">' . esc_html__( 'Shop by category', 'wulf-kit' ) . '</h2><div class="sp-chips">';
			foreach ( $s['browse'] as $b ) {
				echo '<a class="opt" href="' . esc_url( $b['u'] ) . '">' . esc_html( $b['t'] ) . '</a>';
			}
			echo '</div></div>';
		}
	}

	private static function card_opts( $line ) {
		return array(
			'prices' => function_exists( 'om_markup_is_configured' ) && om_markup_is_configured(),
		);
	}

	private static function grid( $line, $products ) {
		echo '<div class="om-catalog-wrap' . esc_attr( function_exists( 'om_refined_class' ) ? om_refined_class() : '' ) . '"><div class="om-catalog-grid om-layout-grid" style="--om-columns:4" data-om-prices="' . esc_attr( $line ) . '">';
		foreach ( $products as $p ) {
			echo om_render_card( $p, $line, self::card_opts( $line ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the catalog's own card, escaped there.
		}
		echo '</div></div>';
	}

	/** Designs: the best three lines with four each, and a link to each line's full results. */
	private static function designs_html( $r ) {
		$q = $r['q'];
		echo '<div class="sp-sec" id="designs">';
		/* translators: %s: number of designs */
		self::head( __( 'Designs', 'wulf-kit' ), sprintf( _n( '%s design', '%s designs', $r['total'], 'wulf-kit' ), number_format_i18n( $r['total'] ) ) );
		foreach ( array_slice( $r['groups'], 0, self::LINES_SHOWN ) as $g ) {
			$label = self::label( $g['line'] );
			echo '<div class="sp-line"><p><b>' . esc_html( $label ) . '</b> ';
			/* translators: %s: number of designs */
			echo esc_html( sprintf( _n( '%s design', '%s designs', $g['total'], 'wulf-kit' ), number_format_i18n( $g['total'] ) ) ) . '</p>';
			if ( $g['total'] > count( $g['items'] ) ) {
				/* translators: 1: number of designs, 2: a product line, like "Engagement Rings" */
				echo '<a class="link" href="' . esc_url( self::url( $q, $g['line'] ) ) . '">' . esc_html( sprintf( __( 'See all %1$s %2$s', 'wulf-kit' ), number_format_i18n( $g['total'] ), $label ) ) . ' ' . WK_Icons::svg( 'arr' ) . '</a>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the kit's icon.
			}
			echo '</div>';
			self::grid( $g['line'], array_slice( $g['items'], 0, self::PER_LINE ) );
		}
		$rest = array_slice( $r['groups'], self::LINES_SHOWN );
		if ( $rest ) {
			echo '<div class="sp-also"><span>' . esc_html__( 'Also in', 'wulf-kit' ) . '</span>';
			foreach ( $rest as $g ) {
				echo '<a class="opt" href="' . esc_url( self::url( $q, $g['line'] ) ) . '">' . esc_html( self::label( $g['line'] ) ) . ' <span>' . esc_html( number_format_i18n( $g['total'] ) ) . '</span></a>';
			}
			echo '</div>';
		}
		echo '</div>';
	}

	/** One line's matching designs, 24 to a page, with page numbers. */
	private static function line_view( $r ) {
		$q     = $r['q'];
		$pages = max( 1, (int) ceil( $r['total'] / self::LINE_PAGE ) );
		$dp    = min( $r['dp'], $pages );
		echo '<div class="sp-sec"><p class="sp-back"><a class="link" href="' . esc_url( self::url( $q ) ) . '">' . esc_html__( 'All results', 'wulf-kit' ) . '</a></p>';
		if ( $r['hits'] ) {
			self::grid( $r['line'], array_slice( $r['hits'], ( $dp - 1 ) * self::LINE_PAGE, self::LINE_PAGE ) );
		}
		if ( $pages > 1 ) {
			$out = '';
			for ( $i = 1; $i <= $pages; $i++ ) {
				$out .= $i === $dp ? '<span class="page-numbers current" aria-current="page">' . $i . '</span>' : '<a class="page-numbers" href="' . esc_url( self::url( $q, $r['line'], $i ) ) . '">' . $i . '</a>';
			}
			/* translators: 1: page number, 2: number of pages */
			echo '<nav class="wk-pager" aria-label="' . esc_attr( sprintf( __( 'Design pages, page %1$d of %2$d', 'wulf-kit' ), $dp, $pages ) ) . '">' . $out . '</nav>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts.
		}
		echo '</div>';
	}

	private static function pages_html( $r ) {
		echo '<div class="sp-sec" id="pages">';
		/* translators: %s: number of pages */
		self::head( __( 'Pages', 'wulf-kit' ), sprintf( _n( '%s page', '%s pages', $r['pTotal'], 'wulf-kit' ), number_format_i18n( $r['pTotal'] ) ) );
		echo '<ul class="sp-pages">';
		foreach ( $r['pages'] as $p ) {
			echo '<li><a class="sp-page" href="' . esc_url( $p['u'] ) . '"><h3 class="sp-page-t">' . esc_html( $p['t'] ) . '</h3><p>' . esc_html( $p['d'] ) . '</p></a></li>';
		}
		echo '</ul></div>';
	}

	/** The blog's posts that match (WordPress's list for this page), as the blog's cards with page numbers. */
	public static function posts_html() {
		$r = self::results();
		if ( '' === $r['q'] || '' !== $r['line'] || ! have_posts() ) {
			return;
		}
		WK_Site::widget(
			'wk-posts',
			array(
				'source'    => 'main',
				'fit'       => 'cover',
				'shape'     => 'wide',
				'eyebrow'   => '',
				'title'     => __( 'From the blog', 'wulf-kit' ),
				'title_tag' => 'h2',
				/* translators: %s: number of blog posts */
				'lead'      => sprintf( _n( '%s post', '%s posts', $r['posts'], 'wulf-kit' ), number_format_i18n( $r['posts'] ) ),
				'all_text'  => '',
				'rule'      => '',
			),
			'wksr2'
		);
	}

	/** Counted for the catalog's "popular searches" (not robots, not page 2). */
	public static function record() {
		$r  = self::results();
		$ua = isset( $_SERVER['HTTP_USER_AGENT'] ) ? strtolower( sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) ) : '';
		if ( '' === $r['q'] || 1 !== $r['paged'] || '' !== $r['line'] || '' === $ua || preg_match( '/bot|crawl|spider|slurp|preview|headless/', $ua ) || ! function_exists( 'om_record_search' ) ) {
			return;
		}
		om_record_search( $r['q'] );
	}
}
