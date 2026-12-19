<?php
/**
 * Pages the theme would otherwise draw on its own:
 *
 * - "Page not found": an address that doesn't exist shows the page chosen in Wulf Kit › Settings
 *   (built in Elementor, like the rest of the site) and still answers 404, so search engines drop
 *   the address. The page can stay a draft.
 * - Blog posts: in the kit's look. A title banner with the breadcrumb, category, date and reading
 *   time; the article; a booking strip; three more posts from the same category. Posts built in
 *   Elementor keep their own layout.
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
		return $template;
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

	/** The page that lists the posts: the one set in Settings › Reading, or the kit's Blog page. */
	private static function blog_page() {
		$id = (int) get_option( 'page_for_posts' );
		if ( ! $id ) {
			$built = WK_Pages::built();
			$id    = (int) ( $built['blog'] ?? 0 );
		}
		return $id && 'publish' === get_post_status( $id ) ? $id : 0;
	}

	/** The post's banner: breadcrumb, category, date and reading time, title, photo. */
	public static function post_banner( $post ) {
		$blog  = self::blog_page();
		$cats  = get_the_category( $post->ID );
		$words = str_word_count( wp_strip_all_tags( (string) $post->post_content ) );
		$bits  = array();
		if ( $cats ) {
			$bits[] = $cats[0]->name;
		}
		$bits[] = get_the_date( '', $post );
		/* translators: %d: minutes */
		$bits[] = sprintf( __( '%d min read', 'wulf-kit' ), max( 1, (int) round( $words / 220 ) ) );
		$image  = get_the_post_thumbnail_url( $post, 'large' );
		self::widget(
			'wk-pagehero',
			array(
				'crumbs'         => 'yes',
				'crumb_mid'      => $blog ? get_the_title( $blog ) : __( 'Blog', 'wulf-kit' ),
				'crumb_mid_link' => array( 'url' => $blog ? get_permalink( $blog ) : '' ),
				'crumb_last'     => get_the_title( $post ),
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
		// "Keep reading": more from the post's first category, else the latest posts; nothing when it's the only post.
		$cat  = '';
		$cats = get_the_category( $post->ID );
		if ( $cats && self::others( $post->ID, $cats[0]->term_id ) ) {
			$cat = (string) $cats[0]->term_id;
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
