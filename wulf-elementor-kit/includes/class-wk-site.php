<?php
/**
 * Pages the theme would otherwise draw on its own:
 *
 * - "Page not found": an address that doesn't exist shows the page chosen in Wulf Kit › Settings
 *   (built in Elementor, like the rest of the site) and still answers 404, so search engines drop
 *   the address. The page can stay a draft.
 * - Blog posts: in the kit's look. A title banner with the breadcrumb (Home / Blog / the post's
 *   category / the post), category, date and reading time; the article; a booking strip; three more
 *   posts from the same category. Posts built in Elementor keep their own layout.
 * - Category and tag pages: in the same look. A title banner, the blog's topic links (the category
 *   being shown marked), the posts as cards, 12 to a page with page numbers, and the booking strip.
 * - The breadcrumb Rank Math gives search engines on posts and category pages names the Blog page
 *   too, as the one on the page does: Home › Blog › category › post.
 * - The blog page's page numbers (Journal widget › Page numbers): /blog/page/2/ and on list the older
 *   posts, name themselves as the canonical address, and a page past the last one answers 404.
 * - "Only on the first page of a catalog list": a switch on every section, container and widget
 *   (Advanced tab) that hides it on page 2 and on of the page's catalog (?om_page=2), so an
 *   introduction or FAQ isn't repeated on every page of the list.
 *
 * @package WulfKit
 */

defined( 'ABSPATH' ) || exit;

class WK_Site {

	/** @var int The page shown for this "not found" request. */
	private static $not_found = 0;

	public static function init() {
		add_filter( 'template_include', array( __CLASS__, 'template' ), 99 );
		add_action( 'pre_get_posts', array( __CLASS__, 'archive_size' ) );
		add_action( 'wp', array( __CLASS__, 'paged_page_check' ) );
		add_filter( 'rank_math/frontend/canonical', array( __CLASS__, 'paged_canonical' ) );
		add_filter( 'get_canonical_url', array( __CLASS__, 'paged_canonical' ) );
		add_filter( 'rank_math/frontend/title', array( __CLASS__, 'paged_title' ), 20 );
		add_filter( 'rank_math/frontend/breadcrumb/items', array( __CLASS__, 'search_crumbs' ) );
		add_action( 'elementor/element/after_section_end', array( __CLASS__, 'page_one_control' ), 10, 2 );
		foreach ( array( 'widget', 'section', 'container' ) as $type ) {
			add_filter( 'elementor/frontend/' . $type . '/should_render', array( __CLASS__, 'page_one_render' ), 10, 2 );
		}
	}

	public static function template( $template ) {
		// Elementor's own editor preview always draws the page itself.
		if ( ! class_exists( '\Elementor\Plugin' ) || \Elementor\Plugin::$instance->preview->is_preview_mode() ) {
			return $template;
		}
		if ( is_404() ) {
			$id = (int) WK_Settings::get( 'not_found_page' );
			if ( $id && 'page' === get_post_type( $id ) && 'trash' !== get_post_status( $id ) && self::built_with_elementor( $id ) ) {
				self::$not_found = $id;
				self::assets();
				return WK_DIR . 'templates/not-found.php';
			}
			return $template;
		}
		if ( is_singular( 'post' ) && '1' === (string) WK_Settings::get( 'post_layout' ) && ! self::built_with_elementor( get_queried_object_id() ) && ! post_password_required() ) {
			self::assets();
			return WK_DIR . 'templates/single-post.php';
		}
		if ( is_search() && WK_Search::kit_page() ) {
			self::assets();
			WK_Search::assets();
			return WK_DIR . 'templates/search.php';
		}
		if ( self::kit_archive() ) {
			self::assets();
			return WK_DIR . 'templates/archive-posts.php';
		}
		return $template;
	}

	/** A category or tag page drawn in the kit's look (unless an Elementor Pro archive template is set). */
	private static function kit_archive() {
		if ( ! ( is_category() || is_tag() ) || '1' !== (string) WK_Settings::get( 'post_layout' ) ) {
			return false;
		}
		return ! ( function_exists( 'elementor_location_exits' ) && elementor_location_exits( 'archive', true ) );
	}

	/** Category and tag pages list 12 posts to a page, like the blog page: four full rows of three. */
	public static function archive_size( $q ) {
		if ( ! is_admin() && $q->is_main_query() && ( $q->is_category() || $q->is_tag() ) && '1' === (string) WK_Settings::get( 'post_layout' ) ) {
			$q->set( 'posts_per_page', 12 );
		}
	}

	/** The page of the list being shown: /blog/page/3/ is 3. */
	public static function current_page() {
		return max( 1, (int) get_query_var( 'paged' ), (int) get_query_var( 'page' ) );
	}

	/** The posts one page of a list shows, and (max_num_pages) how many pages it has. */
	public static function paged_query( $count, $cat, $paged ) {
		return new WP_Query(
			array(
				'post_type'           => 'post',
				'post_status'         => 'publish',
				'posts_per_page'      => max( 1, (int) $count ),
				'paged'               => max( 1, (int) $paged ),
				'cat'                 => $cat ? (int) $cat : 0,
				'ignore_sticky_posts' => true,
			)
		);
	}

	/** How many pages a blog list runs to, counted once per request. */
	private static function list_pages( $list ) {
		static $pages = array();
		$key = (int) $list['count'] . ':' . (int) $list['cat'];
		if ( ! isset( $pages[ $key ] ) ) {
			$pages[ $key ] = (int) self::paged_query( $list['count'], $list['cat'], 1 )->max_num_pages;
		}
		return $pages[ $key ];
	}

	/**
	 * The Journal widget with page numbers on a page built in Elementor, as array( count, cat ), or
	 * null when the page has none.
	 */
	private static function paged_list( $id ) {
		static $found = array();
		if ( ! $id ) {
			return null;
		}
		if ( ! array_key_exists( $id, $found ) ) {
			$found[ $id ] = null;
			$data         = self::built_with_elementor( $id ) ? json_decode( (string) get_post_meta( $id, '_elementor_data', true ), true ) : null;
			$stack        = is_array( $data ) ? $data : array();
			while ( $stack ) {
				$el = array_shift( $stack );
				if ( ! is_array( $el ) ) {
					continue;
				}
				$set = isset( $el['settings'] ) && is_array( $el['settings'] ) ? $el['settings'] : array();
				if ( 'wk-posts' === ( $el['widgetType'] ?? '' ) && 'latest' === ( $set['source'] ?? '' ) && 'yes' === ( $set['paginate'] ?? '' ) ) {
					$found[ $id ] = array(
						'count' => max( 1, (int) ( $set['count'] ?? 3 ) ),
						'cat'   => $set['cat'] ?? '',
					);
					break;
				}
				if ( ! empty( $el['elements'] ) && is_array( $el['elements'] ) ) {
					$stack = array_merge( $el['elements'], $stack );
				}
			}
		}
		return $found[ $id ];
	}

	/** /blog/page/9/ past the last page of posts is "not found", not a copy of the blog page. */
	public static function paged_page_check() {
		$paged = (int) get_query_var( 'paged' );
		if ( is_admin() || $paged < 2 || ! is_page() ) {
			return;
		}
		$list = self::paged_list( get_queried_object_id() );
		if ( $list && $paged > self::list_pages( $list ) ) {
			global $wp_query;
			$wp_query->set_404();
			status_header( 404 );
			nocache_headers();
		}
	}

	/** Each page of the blog list is its own address for search engines, not a copy of page 1. */
	public static function paged_canonical( $url ) {
		$paged = (int) get_query_var( 'paged' );
		if ( $url && $paged > 1 && is_page() && self::paged_list( get_queried_object_id() ) ) {
			return get_pagenum_link( $paged, false );
		}
		return $url;
	}

	/**
	 * "Page 2 of 21" in the Rank Math title of the blog list's later pages, right before the site
	 * name, as Rank Math's own %page% reads on category pages.
	 */
	public static function paged_title( $title ) {
		$paged = (int) get_query_var( 'paged' );
		$list  = $paged > 1 && is_page() ? self::paged_list( get_queried_object_id() ) : null;
		if ( ! $list || '' === trim( (string) $title ) ) {
			return $title;
		}
		$sep  = class_exists( '\RankMath\Helper' ) ? trim( (string) \RankMath\Helper::get_settings( 'titles.title_separator', '-' ) ) : '';
		$sep  = '' !== $sep ? $sep : '-';
		/* translators: 1: page number, 2: number of pages */
		$page = ' ' . $sep . ' ' . sprintf( __( 'Page %1$s of %2$s', 'wulf-kit' ), number_format_i18n( $paged ), number_format_i18n( max( $paged, self::list_pages( $list ) ) ) );
		$site = ' ' . $sep . ' ' . wp_strip_all_tags( (string) get_bloginfo( 'name' ) );
		if ( strlen( $title ) > strlen( $site ) && substr( $title, -strlen( $site ) ) === $site ) {
			return substr( $title, 0, -strlen( $site ) ) . $page . $site;
		}
		return $title . $page;
	}

	/** A category or tag page's banner: breadcrumb, the name, its description. */
	public static function archive_banner() {
		$term  = get_queried_object();
		$blog  = self::blog_page();
		$name  = $term instanceof WP_Term ? $term->name : wp_strip_all_tags( get_the_archive_title() );
		$paged = self::current_page();
		$total = (int) $GLOBALS['wp_query']->max_num_pages;
		$bits  = array( __( 'The Wulf blog', 'wulf-kit' ) );
		if ( $paged > 1 && $total > 1 ) {
			/* translators: 1: page number, 2: number of pages */
			$bits[] = sprintf( __( 'Page %1$d of %2$d', 'wulf-kit' ), $paged, $total );
		}
		self::widget(
			'wk-pagehero',
			array(
				'crumbs'         => 'yes',
				'crumb_mid'      => $blog ? get_the_title( $blog ) : __( 'Blog', 'wulf-kit' ),
				'crumb_mid_link' => array( 'url' => $blog ? get_permalink( $blog ) : '' ),
				'crumb_last'     => $name,
				'eyebrow'        => implode( ' · ', $bits ),
				'title'          => $name,
				'title_tag'      => 'h1',
				'lead'           => $term instanceof WP_Term ? wp_strip_all_tags( term_description( $term ) ) : '',
				'tone'           => 'ivory',
				'call_line'      => '',
				'assure_note'    => '',
				'trust'          => array(),
				'media'          => 'none',
				'spot'           => 'off',
				'b1_text'        => '',
				'b2_text'        => '',
			),
			'wkarch1'
		);
	}

	/** A category or tag page's posts as cards, with page numbers, then the booking strip. */
	public static function archive_list() {
		if ( have_posts() ) {
			self::widget(
				'wk-posts',
				array(
					'source'   => 'main',
					'filter'   => 'yes',
					'fit'      => 'cover',
					'shape'    => 'wide',
					'eyebrow'  => '',
					'title'    => '',
					'lead'     => '',
					'all_text' => '',
					'rule'     => '',
				),
				'wkarch2'
			);
		} else {
			$blog = self::blog_page();
			echo '<div class="wk wk-prose"><section class="sec"><div class="wrap"><p class="lead">' . esc_html__( 'No posts here yet.', 'wulf-kit' ) . ( $blog ? ' <a href="' . esc_url( get_permalink( $blog ) ) . '">' . esc_html__( 'See all posts', 'wulf-kit' ) . '</a>' : '' ) . '</p></div></section></div>';
		}
		self::widget( 'wk-cta', array( 'layout' => 'card' ), 'wkarch3' );
	}

	/** The kit's and Elementor's styles, for the pages drawn here. */
	private static function assets() {
		add_action(
			'wp_enqueue_scripts',
			static function () {
				wp_enqueue_style( 'wulf-kit' );
				wp_enqueue_script( 'wulf-kit' );
				\Elementor\Plugin::$instance->frontend->enqueue_styles();
			},
			20
		);
	}

	public static function not_found_page() {
		return self::$not_found;
	}

	private static function built_with_elementor( $id ) {
		return $id && 'builder' === get_post_meta( $id, '_elementor_edit_mode', true );
	}

	/**
	 * One of the kit's widgets, drawn with these settings (the rest are its defaults). For the
	 * templates above, so a post looks like the pages around it.
	 */
	public static function widget( $type, $settings, $id ) {
		$el = \Elementor\Plugin::$instance->elements_manager->create_element_instance(
			array(
				'id'         => $id,
				'elType'     => 'widget',
				'widgetType' => $type,
				'settings'   => $settings,
			)
		);
		if ( $el ) {
			$el->print_element();
		}
	}

	/** The ID of the page that lists the posts, or 0 when there's none. */
	public static function blog_id() {
		return self::blog_page();
	}

	/** The address of the page that lists the posts, or '' when there's none. */
	public static function blog_link() {
		$id = self::blog_page();
		return $id ? (string) get_permalink( $id ) : '';
	}

	/**
	 * The blog's topics, for the links above a list of posts: every category with a post in it, leaving
	 * out the catch-alls ("Uncategorized", "Blog"). In the order set in Wulf Kit › Settings › Blog topic
	 * order; topics it doesn't list follow, the most posts first.
	 */
	/**
	 * Posts carried over from the old site often start at h3 under their title, or jump from h2 to h4. Each
	 * heading is numbered one below the heading it belongs to, the post's title being the page's h1, so a
	 * screen reader's list of headings follows the post. A heading that moves keeps its old look through a
	 * class (wk-h3 on an h2 looks like an h3). The post itself is not changed.
	 *
	 * @param string $html The post's content, filtered.
	 */
	public static function heading_outline( $html ) {
		if ( false === stripos( $html, '<h' ) ) {
			return $html;
		}
		$stack = array( array( 1, 1 ) ); // Each: the heading's own level, its level now.
		$open  = 0;
		return preg_replace_callback(
			'#<(/?)h([1-6])(\s[^>]*)?>#i',
			function ( $m ) use ( &$stack, &$open ) {
				if ( '/' === $m[1] ) {
					$n    = $open ? $open : (int) $m[2];
					$open = 0;
					return '</h' . $n . '>';
				}
				$lv = (int) $m[2];
				while ( count( $stack ) > 1 && $stack[ count( $stack ) - 1 ][0] >= $lv ) {
					array_pop( $stack );
				}
				$new     = min( 6, $stack[ count( $stack ) - 1 ][1] + 1 );
				$stack[] = array( $lv, $new );
				$open    = $new;
				$attrs   = isset( $m[3] ) ? $m[3] : '';
				if ( $new !== $lv ) {
					$cls   = 'wk-h' . $lv;
					$attrs = preg_match( '/\sclass=(["\'])/i', $attrs ) ? preg_replace( '/\sclass=(["\'])/i', ' class=$1' . $cls . ' ', $attrs, 1 ) : $attrs . ' class="' . $cls . '"';
				}
				return '<h' . $new . $attrs . '>';
			},
			$html
		);
	}

	public static function topics() {
		$generic = (array) apply_filters( 'wulf_kit_generic_categories', array( 'uncategorized', 'blog', 'blog-post', 'blog-posts', 'blogs' ) );
		$out     = array();
		foreach ( get_categories( array( 'hide_empty' => true, 'orderby' => 'count', 'order' => 'DESC' ) ) as $cat ) {
			if ( ! in_array( $cat->slug, $generic, true ) ) {
				$out[] = $cat;
			}
		}
		$rank = array_flip( array_values( array_filter( preg_split( '/[\s,]+/', (string) WK_Settings::get( 'blog_topics' ) ) ) ) );
		if ( $rank ) {
			usort(
				$out,
				function ( $a, $b ) use ( $rank ) {
					$ra = $rank[ $a->slug ] ?? PHP_INT_MAX;
					$rb = $rank[ $b->slug ] ?? PHP_INT_MAX;
					return $ra === $rb ? $b->count <=> $a->count : $ra <=> $rb;
				}
			);
		}
		return $out;
	}

	/**
	 * Rank Math's breadcrumb (the one search engines read) on a post or a category or tag page:
	 * Home › Blog › …, as the breadcrumb on the page reads. Rank Math only names a blog page set in
	 * Settings › Reading, and this site's Blog page is an Elementor page.
	 */
	public static function search_crumbs( $crumbs ) {
		if ( ! is_array( $crumbs ) || ! $crumbs || ! ( is_singular( 'post' ) || is_category() || is_tag() ) ) {
			return $crumbs;
		}
		$blog = self::blog_page();
		if ( ! $blog || (int) get_option( 'page_for_posts' ) === $blog ) {
			return $crumbs;
		}
		$url = (string) get_permalink( $blog );
		foreach ( $crumbs as $crumb ) {
			if ( isset( $crumb[1] ) && untrailingslashit( (string) $crumb[1] ) === untrailingslashit( $url ) ) {
				return $crumbs; // Already there (Rank Math asks for the list more than once).
			}
		}
		$home = isset( $crumbs[0][1] ) && untrailingslashit( (string) $crumbs[0][1] ) === untrailingslashit( home_url( '/' ) );
		array_splice( $crumbs, $home ? 1 : 0, 0, array( array( wp_strip_all_tags( get_the_title( $blog ) ), $url, 'hide_in_schema' => false ) ) );
		return $crumbs;
	}

	/** The page that lists the posts: the one set in Settings › Reading, or the kit's Blog page. */
	private static function blog_page() {
		$id = (int) get_option( 'page_for_posts' );
		if ( ! $id ) {
			$built = WK_Pages::built();
			$id    = (int) ( $built['blog'] ?? 0 );
		}
		return $id && 'publish' === get_post_status( $id ) ? $id : 0;
	}

	/**
	 * The category to show for a post: its Rank Math primary category, else its first, leaving out
	 * the catch-alls ("Uncategorized", "Blog") that tell a reader nothing on a blog page. Null when
	 * the post has only those.
	 */
	public static function post_category( $post_id ) {
		$default = (int) get_option( 'default_category' );
		$generic = (array) apply_filters( 'wulf_kit_generic_categories', array( 'uncategorized', 'blog', 'blog-post', 'blog-posts', 'blogs' ) );
		$real    = array();
		foreach ( get_the_category( $post_id ) as $cat ) {
			if ( (int) $cat->term_id !== $default && ! in_array( $cat->slug, $generic, true ) ) {
				$real[ (int) $cat->term_id ] = $cat;
			}
		}
		$primary = (int) get_post_meta( $post_id, 'rank_math_primary_category', true );
		if ( $primary && isset( $real[ $primary ] ) ) {
			return $real[ $primary ];
		}
		return $real ? reset( $real ) : null;
	}

	/**
	 * A post card's short text: the post's own excerpt, else its first real paragraph. WordPress's
	 * automatic excerpt runs a post's opening heading into the paragraph after it.
	 */
	public static function card_text( $post, $words = 14 ) {
		if ( ! has_excerpt( $post ) && preg_match_all( '#<p[^>]*>(.*?)</p>#is', (string) $post->post_content, $m ) ) {
			foreach ( $m[1] as $para ) {
				$text = trim( wp_strip_all_tags( strip_shortcodes( $para ) ) );
				if ( str_word_count( $text ) >= 8 ) {
					return wptexturize( wp_trim_words( $text, $words ) );
				}
			}
		}
		return wp_trim_words( get_the_excerpt( $post ), $words );
	}

	/** The post's banner: breadcrumb, category, date and reading time, title, photo. */
	public static function post_banner( $post ) {
		$blog  = self::blog_page();
		$cat   = self::post_category( $post->ID );
		$words = str_word_count( wp_strip_all_tags( (string) $post->post_content ) );
		$bits  = array();
		if ( $cat ) {
			$bits[] = $cat->name;
		}
		$bits[] = get_the_date( '', $post );
		/* translators: %d: minutes */
		$bits[] = sprintf( __( '%d min read', 'wulf-kit' ), max( 1, (int) round( $words / 220 ) ) );
		$image  = get_the_post_thumbnail_url( $post, 'large' );
		self::widget(
			'wk-pagehero',
			array(
				'crumbs'         => 'yes',
				'crumb_mid'       => $blog ? get_the_title( $blog ) : __( 'Blog', 'wulf-kit' ),
				'crumb_mid_link'  => array( 'url' => $blog ? get_permalink( $blog ) : '' ),
				'crumb_mid2'      => $cat ? $cat->name : '',
				'crumb_mid2_link' => array( 'url' => $cat ? get_category_link( $cat ) : '' ),
				'crumb_last'      => get_the_title( $post ),
				'eyebrow'        => implode( ' · ', $bits ),
				'title'          => wp_strip_all_tags( get_the_title( $post ) ),
				'title_tag'      => 'h1',
				'lead'           => has_excerpt( $post ) ? wp_strip_all_tags( get_the_excerpt( $post ) ) : '',
				'call_line'      => '',
				'assure_note'    => '',
				'trust'          => array(),
				'media'          => $image ? 'image' : 'none',
				'image'          => array( 'url' => $image ? $image : '', 'id' => (int) get_post_thumbnail_id( $post ) ),
				'spot'           => 'off',
				'b1_text'        => '',
				'b2_text'        => '',
			),
			'wkpost1'
		);
	}

	/** After the article: the booking strip, then more posts from the same category. */
	public static function post_after( $post ) {
		self::widget( 'wk-cta', array( 'layout' => 'card' ), 'wkpost2' );
		// "Keep reading": more from the post's category, else the latest posts; nothing when it's the only post.
		$cat  = '';
		$term = self::post_category( $post->ID );
		if ( $term && self::others( $post->ID, $term->term_id ) ) {
			$cat = (string) $term->term_id;
		} elseif ( ! self::others( $post->ID, 0 ) ) {
			return;
		}
		$blog = self::blog_page();
		self::widget(
			'wk-posts',
			array(
				'source'   => 'latest',
				'cat'      => $cat,
				'count'    => 3,
				'fit'      => 'cover',
				'shape'    => 'wide',
				'eyebrow'  => __( 'The journal', 'wulf-kit' ),
				'title'    => __( 'Keep reading', 'wulf-kit' ),
				'lead'     => '',
				'all_text' => $blog ? __( 'All posts', 'wulf-kit' ) : '',
				'all_link' => array( 'url' => $blog ? get_permalink( $blog ) : '' ),
				'rule'     => 'yes',
			),
			'wkpost3'
		);
	}

	/** Whether another published post exists (in the category, when one is given). */
	private static function others( $post_id, $cat ) {
		$args = array(
			'post_type'              => 'post',
			'post_status'            => 'publish',
			'posts_per_page'         => 1,
			'post__not_in'           => array( $post_id ),
			'fields'                 => 'ids',
			'no_found_rows'          => true,
			'ignore_sticky_posts'    => true,
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
		);
		if ( $cat ) {
			$args['cat'] = (int) $cat;
		}
		return (bool) get_posts( $args );
	}

	/* ------------------------------------------------------------------
	 * Only on the first page of a catalog list
	 * ------------------------------------------------------------------ */

	public static function page_one_control( $element, $section_id ) {
		if ( '_section_responsive' !== $section_id || ! in_array( $element->get_type(), array( 'widget', 'section', 'container' ), true ) ) {
			return;
		}
		$element->start_controls_section(
			'wk_page_one_section',
			array(
				'label' => __( 'Catalog pages', 'wulf-kit' ),
				'tab'   => \Elementor\Controls_Manager::TAB_ADVANCED,
			)
		);
		$element->add_control(
			'wk_page_one',
			array(
				'label'        => __( 'Only on the first page', 'wulf-kit' ),
				'type'         => \Elementor\Controls_Manager::SWITCHER,
				'default'      => '',
				'return_value' => 'yes',
				'description'  => __( 'Hidden on page 2 and on of this page\'s catalog list (?om_page=2), so an introduction or FAQ isn\'t repeated on every page of the list.', 'wulf-kit' ),
			)
		);
		$element->end_controls_section();
	}

	/** Page 2 and on of a catalog list. */
	public static function later_page() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only view state.
		return isset( $_GET['om_page'] ) && is_scalar( $_GET['om_page'] ) && absint( $_GET['om_page'] ) > 1;
	}

	public static function page_one_render( $should, $element ) {
		if ( $should && self::later_page() && 'yes' === $element->get_settings( 'wk_page_one' ) && ! \Elementor\Plugin::$instance->editor->is_edit_mode() ) {
			return false;
		}
		return $should;
	}
}
