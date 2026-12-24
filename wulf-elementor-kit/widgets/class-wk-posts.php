<?php
/**
 * Journal: your latest blog posts, or hand-picked articles.
 *
 * @package WulfKit
 */

defined( 'ABSPATH' ) || exit;

use Elementor\Controls_Manager;
use Elementor\Repeater;

class WK_Posts_Widget extends WK_Widget {

	protected $key = 'posts';

	public function get_title() {
		return __( 'Wulf · Journal', 'wulf-kit' );
	}

	public function get_icon() {
		return 'eicon-posts-grid';
	}

	protected function register_controls() {
		$m = WK_URL . 'assets/media/';
		$this->section_controls( array( 'anchor' => 'journal', 'rule' => 'yes' ) );
		$this->head_controls( array( 'eyebrow' => __( 'The journal', 'wulf-kit' ), 'title' => __( 'Good to know, before you buy.', 'wulf-kit' ) ) );
		$this->start_controls_section( 'c_src', array( 'label' => __( 'Articles', 'wulf-kit' ) ) );
		$this->add_control( 'source', array(
			'label'   => __( 'Show', 'wulf-kit' ),
			'type'    => Controls_Manager::SELECT,
			'default' => 'manual',
			'options' => array( 'latest' => __( 'My latest blog posts', 'wulf-kit' ), 'manual' => __( 'Hand-picked below', 'wulf-kit' ) ),
		) );
		$cats = array( '' => __( 'All categories', 'wulf-kit' ) );
		foreach ( get_categories( array( 'hide_empty' => false ) ) as $c ) {
			$cats[ (string) $c->term_id ] = $c->name;
		}
		$this->add_control( 'cat', array( 'label' => __( 'Category', 'wulf-kit' ), 'type' => Controls_Manager::SELECT, 'default' => '', 'options' => $cats, 'condition' => array( 'source' => 'latest' ) ) );
		$this->add_control( 'count', array( 'label' => __( 'How many', 'wulf-kit' ), 'type' => Controls_Manager::NUMBER, 'default' => 3, 'min' => 1, 'max' => 12, 'condition' => array( 'source' => 'latest' ) ) );
		$this->add_control( 'paginate', array(
			'label'        => __( 'Page numbers', 'wulf-kit' ),
			'type'         => Controls_Manager::SWITCHER,
			'default'      => '',
			'return_value' => 'yes',
			'description'  => __( 'Lists every post, "How many" to a page, with page numbers under the grid (/blog/page/2/ and on). For the main blog page.', 'wulf-kit' ),
			'condition'    => array( 'source' => 'latest' ),
		) );
		$this->add_control( 'filter', array(
			'label'        => __( 'Topic links', 'wulf-kit' ),
			'type'         => Controls_Manager::SWITCHER,
			'default'      => '',
			'return_value' => 'yes',
			'description'  => __( 'A row of links above the posts: "All posts", then each blog category with posts in it, the most posts first. Each opens that category\'s page, where the row marks it. For the main blog page; category pages always show it.', 'wulf-kit' ),
			'condition'    => array( 'source' => 'latest' ),
		) );
		$r = new Repeater();
		$r->add_control( 'image', array( 'label' => __( 'Picture', 'wulf-kit' ), 'type' => Controls_Manager::MEDIA ) );
		$r->add_control( 'kicker', array( 'label' => __( 'Small label', 'wulf-kit' ), 'type' => Controls_Manager::TEXT, 'default' => '' ) );
		$r->add_control( 'title', array( 'label' => __( 'Title', 'wulf-kit' ), 'type' => Controls_Manager::TEXT, 'default' => '', 'label_block' => true ) );
		$r->add_control( 'text', array( 'label' => __( 'Text', 'wulf-kit' ), 'type' => Controls_Manager::TEXTAREA, 'rows' => 2, 'default' => '' ) );
		$r->add_control( 'link', array( 'label' => __( 'Link', 'wulf-kit' ), 'type' => Controls_Manager::URL, 'dynamic' => array( 'active' => true ) ) );
		$this->add_control( 'items', array(
			'label'       => __( 'Articles', 'wulf-kit' ),
			'type'        => Controls_Manager::REPEATER,
			'fields'      => $r->get_controls(),
			'title_field' => '{{{ title }}}',
			'condition'   => array( 'source' => 'manual' ),
			'default'     => array(
				array( 'image' => array( 'url' => $m . '85121.webp' ), 'kicker' => 'Care · 5 min read', 'title' => 'The 5 most common jewelry repair issues, and how to fix them', 'text' => 'Loose prongs, thin shanks, broken clasps and more.' ),
				array( 'image' => array( 'url' => $m . '40664.webp' ), 'kicker' => 'Care · 4 min read', 'title' => 'How to tell when your jewelry needs repair', 'text' => 'The small signs worth a free inspection.' ),
				array( 'image' => array( 'url' => $m . 'LG-Studs-1cttw.webp' ), 'kicker' => 'Guide · 6 min read', 'title' => 'Lab-grown or natural? An honest side-by-side', 'text' => 'What\'s actually different, and how to choose.' ),
			),
		) );
		$this->add_control( 'fit', array(
			'label'     => __( 'Picture fit', 'wulf-kit' ),
			'type'      => Controls_Manager::SELECT,
			'default'   => 'contain',
			'options'   => array( 'contain' => __( 'Product on white', 'wulf-kit' ), 'cover' => __( 'Fill the frame', 'wulf-kit' ) ),
		) );
		$this->add_control( 'shape', array(
			'label'       => __( 'Picture shape', 'wulf-kit' ),
			'type'        => Controls_Manager::SELECT,
			'default'     => '',
			'options'     => array( '' => __( 'Photo (4:3)', 'wulf-kit' ), 'wide' => __( 'Wide, like a blog image (1.9:1)', 'wulf-kit' ) ),
			'description' => __( 'Wide shows a blog post\'s image (1200 × 630) whole, words and all, edge to edge.', 'wulf-kit' ),
		) );
		$this->add_control( 'all_text', array( 'label' => __( '"All articles" text', 'wulf-kit' ), 'type' => Controls_Manager::TEXT, 'default' => __( 'All articles', 'wulf-kit' ), 'separator' => 'before' ) );
		$this->add_control( 'all_link', array( 'label' => __( '"All articles" link', 'wulf-kit' ), 'type' => Controls_Manager::URL, 'default' => array( 'url' => get_option( 'page_for_posts' ) ? get_permalink( (int) get_option( 'page_for_posts' ) ) : home_url( '/blog/' ) ) ) );
		$this->end_controls_section();

		$this->style_section();
		$this->style_head();
		$this->start_controls_section( 's_grid', array( 'label' => __( 'Grid', 'wulf-kit' ), 'tab' => Controls_Manager::TAB_STYLE ) );
		$this->grid_controls( 'g', '.posts', null, 4 );
		$this->color( 'img_bg', __( 'Picture background', 'wulf-kit' ), '.post .slot', 'background-color' );
		$this->color( 'img_bd', __( 'Picture border', 'wulf-kit' ), '.post .slot', 'border-color' );
		$this->end_controls_section();
		$this->text_style( 'k', __( 'Small labels', 'wulf-kit' ), '.post small' );
		$this->text_style( 't', __( 'Titles', 'wulf-kit' ), '.post .h3 a', true );
		$this->text_style( 'x', __( 'Text', 'wulf-kit' ), '.post p' );
		$this->text_style( 'all', __( '"All articles" link', 'wulf-kit' ), '.shead .link', true );
	}

	/** Page numbers under the grid, as plain links that work without scripts. */
	private static function pager( $paged, $total ) {
		$links = paginate_links(
			array(
				'base'      => str_replace( 999999999, '%#%', esc_url( get_pagenum_link( 999999999 ) ) ),
				'format'    => '',
				'current'   => $paged,
				'total'     => $total,
				'mid_size'  => 1,
				'end_size'  => 1,
				'type'      => 'array',
				'prev_text' => WK_Icons::svg( 'arr' ) . '<span class="sr">' . esc_html__( 'Newer posts', 'wulf-kit' ) . '</span>',
				'next_text' => '<span class="sr">' . esc_html__( 'Older posts', 'wulf-kit' ) . '</span>' . WK_Icons::svg( 'arr' ),
			)
		);
		if ( ! $links ) {
			return '';
		}
		$out = '';
		foreach ( $links as $l ) {
			// The numbers and arrows take the kit's chip style; the "…" stays plain text.
			$out .= false === strpos( $l, 'dots' ) ? preg_replace( '/class="/', 'class="opt ', $l, 1 ) : $l;
		}
		/* translators: 1: page number, 2: number of pages */
		$label = sprintf( __( 'Blog pages, page %1$d of %2$d', 'wulf-kit' ), $paged, $total );
		return '<nav class="wk-pager" aria-label="' . esc_attr( $label ) . '">' . $out . '</nav>';
	}

	/**
	 * The blog's topics as the kit's chips: "All posts" (the blog page), then each category. The one
	 * being shown is marked, for screen readers too. Plain links, so they work without scripts and
	 * search engines follow them to the category pages.
	 */
	private static function topics() {
		$cats = WK_Site::topics();
		if ( count( $cats ) < 2 ) {
			return '';
		}
		$now   = is_category() ? (int) get_queried_object_id() : 0;
		$blog  = WK_Site::blog_link();
		$links = '';
		if ( $blog ) {
			$here   = ! $now && is_page() && (int) get_queried_object_id() === WK_Site::blog_id();
			$links .= '<a class="opt" href="' . esc_url( $blog ) . '"' . ( $here ? ' aria-current="page"' : '' ) . '>' . esc_html__( 'All posts', 'wulf-kit' ) . '</a>';
		}
		foreach ( $cats as $cat ) {
			$links .= '<a class="opt" href="' . esc_url( get_category_link( $cat ) ) . '"' . ( (int) $cat->term_id === $now ? ' aria-current="page"' : '' ) . '>' . esc_html( $cat->name ) . '</a>';
		}
		return '<nav class="wk-topics" aria-label="' . esc_attr__( 'Blog topics', 'wulf-kit' ) . '"><div class="wk-topics-row">' . $links . '</div></nav>';
	}

	protected function render() {
		$s     = $this->get_settings_for_display();
		$items = array();
		$pager = '';
		if ( 'main' === $s['source'] || 'latest' === $s['source'] ) {
			if ( 'main' === $s['source'] ) {
				// A category or tag page: the posts WordPress found for it.
				global $wp_query;
				$q     = $wp_query->posts;
				$paged = WK_Site::current_page();
				$total = (int) $wp_query->max_num_pages;
			} elseif ( 'yes' === ( $s['paginate'] ?? '' ) && ! is_singular( 'post' ) ) {
				$paged = WK_Site::current_page();
				$pq    = WK_Site::paged_query( $s['count'], $s['cat'], $paged );
				$q     = $pq->posts;
				$total = (int) $pq->max_num_pages;
			} else {
				// On a post, the others (not the one being read).
				$q     = get_posts( array( 'numberposts' => max( 1, (int) $s['count'] ), 'post_status' => 'publish', 'category' => $s['cat'] ? (int) $s['cat'] : 0, 'exclude' => is_singular( 'post' ) ? array( get_queried_object_id() ) : array() ) );
				$paged = 1;
				$total = 1;
			}
			if ( $total > 1 ) {
				$pager = self::pager( $paged, $total );
			}
			foreach ( $q as $p ) {
				$cat     = WK_Site::post_category( $p->ID );
				$words   = str_word_count( wp_strip_all_tags( $p->post_content ) );
				$items[] = array(
					'img'     => get_the_post_thumbnail_url( $p, 'large' ),
					/* translators: %d: minutes */
					'kicker'  => sprintf( __( '%d min read', 'wulf-kit' ), max( 1, (int) round( $words / 220 ) ) ),
					// The post's category, linked to its page, ahead of the reading time.
					'cat'     => $cat ? $cat->name : '',
					'cat_url' => $cat ? get_category_link( $cat ) : '',
					'title'   => get_the_title( $p ),
					'text'    => WK_Site::card_text( $p, 14 ),
					'link'    => array( 'url' => get_permalink( $p ) ),
				);
			}
		} else {
			foreach ( (array) $s['items'] as $it ) {
				$items[] = array( 'img' => $this->img_url( $it['image'] ), 'kicker' => $it['kicker'], 'title' => $it['title'], 'text' => $it['text'], 'link' => $it['link'] );
			}
		}
		$all = $s['all_text'] && ! empty( $s['all_link']['url'] ) ? '<a class="link"' . self::link_attrs( $s['all_link'] ) . '>' . esc_html( $s['all_text'] ) . ' ' . WK_Icons::svg( 'arr' ) . '</a>' : '';
		$this->open( $s );
		echo '<section class="' . esc_attr( $this->sec_class( $s ) ) . '"' . $this->anchor_attr( $s ) . '><div class="wrap">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		$this->head( $s, $all );
		// The blog's topics above its own lists (not above search results).
		if ( ( 'main' === $s['source'] && ! is_search() ) || ( 'latest' === $s['source'] && 'yes' === ( $s['filter'] ?? '' ) ) ) {
			echo self::topics(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts.
		}
		// A full list (with page numbers) stacks on phones; a short teaser row stays a swipe row.
		echo '<div class="posts' . ( 'main' === $s['source'] || $pager ? ' posts-list' : '' ) . '">';
		$wide = 'wide' === ( $s['shape'] ?? '' );
		// Post titles sit one level under the section title. A section with only its small label (the
		// blog's own list) puts them right under the page's title, as h2.
		$head_tag = in_array( $s['title_tag'] ?? 'h2', array( 'h1', 'h2', 'h3' ), true ) ? (string) $s['title_tag'] : '';
		$card_tag = '' !== trim( (string) $s['title'] ) && '' !== $head_tag ? 'h' . ( (int) substr( $head_tag, 1 ) + 1 ) : 'h2';
		foreach ( $items as $p ) {
			// A post with no featured image shows the Wulf mark on the ivory tone, not an empty box.
			echo '<article class="post"><div class="slot pv' . ( 'cover' === $s['fit'] || $wide ? ' fit-cover' : '' ) . ( $wide ? ' shape-wide' : '' ) . ( $p['img'] ? '' : ' no-img' ) . '">' . ( $p['img'] ? '<img src="' . esc_url( $p['img'] ) . '" alt="" loading="lazy" decoding="async">' : WK_Icons::svg( 'mono' ) ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			$cat = ! empty( $p['cat'] ) ? ( ! empty( $p['cat_url'] ) ? '<a href="' . esc_url( $p['cat_url'] ) . '">' . esc_html( $p['cat'] ) . '</a>' : esc_html( $p['cat'] ) ) : '';
			if ( $cat || $p['kicker'] ) {
				echo '<small>' . $cat . ( $cat && $p['kicker'] ? ' · ' : '' ) . esc_html( $p['kicker'] ) . '</small>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts.
			}
			echo '<' . $card_tag . ' class="h3"><a' . self::link_attrs( $p['link'] ) . '>' . esc_html( $p['title'] ) . '</a></' . $card_tag . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			if ( $p['text'] ) {
				echo '<p>' . esc_html( $p['text'] ) . '</p>';
			}
			echo '</article>';
		}
		echo '</div>' . $pager . '</div></section>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts.
		$this->close();
	}
}
