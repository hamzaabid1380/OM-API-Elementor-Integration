<?php
/**
 * Reviews: rating summary and review cards, typed in or live from Google; or another reviews
 * plugin's widget (its shortcode) under the section's title.
 *
 * @package WulfKit
 */

defined( 'ABSPATH' ) || exit;

use Elementor\Controls_Manager;
use Elementor\Repeater;

class WK_Reviews_Widget extends WK_Widget {

	protected $key = 'reviews';

	public function get_title() {
		return __( 'Wulf · Reviews', 'wulf-kit' );
	}

	public function get_icon() {
		return 'eicon-testimonial-carousel';
	}

	protected function register_controls() {
		$this->section_controls( array( 'anchor' => 'reviews' ) );
		$this->start_controls_section( 'c_sum', array( 'label' => __( 'Rating', 'wulf-kit' ) ) );
		if ( '' !== WK_Reviews::plugin_shortcode() ) {
			$this->add_control( 'plugin_note', array(
				'type'            => Controls_Manager::RAW_HTML,
				/* translators: %s: a shortcode, e.g. [trustindex no-registration=google] */
				'raw'             => esc_html( sprintf( __( 'Wulf Kit › Settings › Google reviews has a reviews plugin: this section shows %s under its title and link. Its colors and layout are set in that plugin\'s own settings; the rating and reviews below show only if it shows nothing.', 'wulf-kit' ), WK_Reviews::plugin_shortcode() ) ),
				'content_classes' => 'elementor-panel-alert elementor-panel-alert-info',
			) );
		}
		$this->add_control( 'source', array(
			'label'       => __( 'Reviews come from', 'wulf-kit' ),
			'type'        => Controls_Manager::SELECT,
			'default'     => 'manual',
			'options'     => array(
				'manual' => __( 'Typed in below', 'wulf-kit' ),
				'google' => __( 'Google, live', 'wulf-kit' ),
				'saved'  => __( 'Google reviews, this page\'s topic first', 'wulf-kit' ),
				'plugin' => __( 'A reviews plugin (shortcode)', 'wulf-kit' ),
			),
			'description' => __( 'Google needs a free Featurable widget ID (or your own Google key and Place ID) in Wulf Kit › Settings › Google reviews. If none has arrived yet, the typed-in reviews show instead. A reviews plugin shows its own widget under the title, like Widgets for Google Reviews by Trustindex.', 'wulf-kit' ),
		) );
		$this->add_control( 'topic', array(
			'label'       => __( 'This page is about', 'wulf-kit' ),
			'type'        => Controls_Manager::TEXT,
			'default'     => '',
			'placeholder' => __( 'Repair', 'wulf-kit' ),
			'label_block' => true,
			'description' => __( 'Reviews about it come first, in the kit\'s own cards: Engagement ring, Wedding bands, Custom design, Repair, Appraisal or Selling. They are the 5-star Google reviews the live Google feed or Widgets for Google Reviews by Trustindex has saved; with none saved, the reviews plugin or the typed-in reviews show.', 'wulf-kit' ),
			'condition'   => array( 'source' => 'saved' ),
		) );
		$this->add_control( 'shortcode', array(
			'label'       => __( 'Shortcode', 'wulf-kit' ),
			'type'        => Controls_Manager::TEXT,
			'default'     => '',
			'placeholder' => '[trustindex no-registration=google]',
			'label_block' => true,
			'description' => __( 'Empty uses the one in Wulf Kit › Settings › Google reviews.', 'wulf-kit' ),
			'condition'   => array( 'source' => 'plugin' ),
		) );
		$this->add_control( 'eyebrow', array( 'label' => __( 'Small label', 'wulf-kit' ), 'type' => Controls_Manager::TEXT, 'default' => __( 'Reviews', 'wulf-kit' ) ) );
		$this->add_control( 'title', array( 'label' => __( 'Title', 'wulf-kit' ), 'type' => Controls_Manager::TEXTAREA, 'rows' => 2, 'default' => __( 'What our customers say.', 'wulf-kit' ) ) );
		$this->add_control( 'title_tag', array( 'type' => Controls_Manager::HIDDEN, 'default' => 'h2' ) );
		$this->add_control( 'rating', array( 'label' => __( 'Rating', 'wulf-kit' ), 'type' => Controls_Manager::TEXT, 'default' => '[4.9]', 'description' => __( 'Your real Google rating, e.g. 4.9.', 'wulf-kit' ) ) );
		$this->add_control( 'count', array( 'label' => __( 'Under the rating', 'wulf-kit' ), 'type' => Controls_Manager::TEXT, 'default' => __( 'Google rating · [N] reviews', 'wulf-kit' ) ) );
		$this->add_control( 'g_text', array( 'label' => __( 'Link text', 'wulf-kit' ), 'type' => Controls_Manager::TEXT, 'default' => __( 'Read all reviews on Google', 'wulf-kit' ) ) );
		$this->add_control( 'g_link', array( 'label' => __( 'Link', 'wulf-kit' ), 'type' => Controls_Manager::URL, 'default' => array( 'url' => 'https://share.google/ZIKvRTnr9JcbLdgex', 'is_external' => 'on' ) ) );
		$this->add_control( 'max', array( 'label' => __( 'Most reviews to show', 'wulf-kit' ), 'type' => Controls_Manager::NUMBER, 'default' => 3, 'min' => 1, 'max' => 10 ) );
		$this->add_control( 'min_stars', array( 'label' => __( 'Only Google reviews with at least', 'wulf-kit' ), 'type' => Controls_Manager::SELECT, 'default' => '4', 'options' => array( '1' => '1 ★', '3' => '3 ★', '4' => '4 ★', '5' => '5 ★' ), 'condition' => array( 'source' => 'google' ) ) );
		$this->end_controls_section();

		$this->start_controls_section( 'c_list', array( 'label' => __( 'Reviews (typed in)', 'wulf-kit' ) ) );
		$r = new Repeater();
		$r->add_control( 'quote', array( 'label' => __( 'Review', 'wulf-kit' ), 'type' => Controls_Manager::TEXTAREA, 'rows' => 4, 'default' => '' ) );
		$r->add_control( 'name', array( 'label' => __( 'Name', 'wulf-kit' ), 'type' => Controls_Manager::TEXT, 'default' => '' ) );
		$r->add_control( 'what', array( 'label' => __( 'What for', 'wulf-kit' ), 'type' => Controls_Manager::TEXT, 'default' => '' ) );
		$r->add_control( 'stars', array( 'label' => __( 'Stars', 'wulf-kit' ), 'type' => Controls_Manager::NUMBER, 'default' => 5, 'min' => 1, 'max' => 5 ) );
		$this->add_control( 'items', array(
			'label'       => __( 'Reviews', 'wulf-kit' ),
			'type'        => Controls_Manager::REPEATER,
			'fields'      => $r->get_controls(),
			'title_field' => '{{{ name }}}',
			'default'     => array(
				array( 'quote' => __( '[A real Google review from an engagement-ring customer goes here, two or three sentences long.]', 'wulf-kit' ), 'name' => __( 'First name · Town', 'wulf-kit' ), 'what' => __( 'Engagement ring', 'wulf-kit' ), 'stars' => 5 ),
				array( 'quote' => __( '[A real review from a repair or sizing customer goes here, ideally mentioning speed and care.]', 'wulf-kit' ), 'name' => __( 'First name · Town', 'wulf-kit' ), 'what' => __( 'Ring repair', 'wulf-kit' ), 'stars' => 5 ),
				array( 'quote' => __( '[A real review from someone who sold gold or diamonds goes here, ideally mentioning a fair offer.]', 'wulf-kit' ), 'name' => __( 'First name · Town', 'wulf-kit' ), 'what' => __( 'Sold gold', 'wulf-kit' ), 'stars' => 5 ),
			),
		) );
		$this->end_controls_section();

		$this->style_section();
		// Label, title and link: beside the kit's own rating, or above a reviews plugin's widget (.is-plugin).
		$this->text_style( 'eyebrow', __( 'Small label', 'wulf-kit' ), '.rating .eyebrow, {{WRAPPER}} .wk .is-plugin .shead .eyebrow' );
		$this->text_style( 'title', __( 'Title', 'wulf-kit' ), '.rating .h2, {{WRAPPER}} .wk .is-plugin .shead .h2' );
		$this->text_style( 'big', __( 'Rating number', 'wulf-kit' ), '.rating .big', false, true, array(
			'small' => array( 'label' => __( 'Small text color', 'wulf-kit' ), 'type' => Controls_Manager::COLOR, 'selectors' => array( '{{WRAPPER}} .wk .rating .big small' => 'color: {{VALUE}};' ) ),
			'stars' => array( 'label' => __( 'Stars color', 'wulf-kit' ), 'type' => Controls_Manager::COLOR, 'selectors' => array( '{{WRAPPER}} .wk .stars' => 'color: {{VALUE}};' ) ),
		) );
		$this->text_style( 'link', __( 'Link', 'wulf-kit' ), '.rating .link, {{WRAPPER}} .wk .is-plugin .shead .link', '.rating .link:hover, {{WRAPPER}} .wk .is-plugin .shead .link:hover' );
		$this->box_style( 'card', __( 'Review cards', 'wulf-kit' ), '.rev' );
		$this->text_style( 'q', __( 'Review text', 'wulf-kit' ), '.rev blockquote', false, true, array(
			'qm' => array( 'label' => __( 'Quote mark color', 'wulf-kit' ), 'type' => Controls_Manager::COLOR, 'selectors' => array( '{{WRAPPER}} .wk .rev .qm' => 'color: {{VALUE}};' ) ),
		) );
		$this->text_style( 'who', __( 'Name', 'wulf-kit' ), '.rev figcaption' );
	}

	private static function stars( $n ) {
		return str_repeat( WK_Icons::svg( 'star' ), max( 0, min( 5, (int) $n ) ) );
	}

	/**
	 * The reviews plugin's shortcode this section shows: its own (Reviews come from › A reviews plugin)
	 * or the one in Settings, which every Reviews section follows. '' when none, or its plugin is off.
	 */
	private static function plugin_code( $s ) {
		if ( 'saved' === ( $s['source'] ?? '' ) && self::saved( $s ) ) {
			return ''; // Saved Google reviews show in the kit's own cards, matching the page.
		}
		$own  = 'plugin' === ( $s['source'] ?? '' ) ? WK_Reviews::clean_shortcode( $s['shortcode'] ?? '' ) : '';
		$code = '' !== $own ? $own : (string) WK_Settings::get( 'reviews_shortcode' );
		return WK_Reviews::shortcode_ready( $code ) ? $code : '';
	}

	/**
	 * The saved 5-star Google reviews for "Google reviews, this page's topic first": the ones about the
	 * page's topic, then the rest (newest first within each), as cards. Empty when none are saved.
	 */
	private static function saved( $s ) {
		static $memo = array();
		$key = WK_Proof::key( (string) ( $s['topic'] ?? '' ) );
		if ( isset( $memo[ $key ] ) ) {
			return $memo[ $key ];
		}
		$on = array();
		$off = array();
		foreach ( WK_Reviews::quotable() as $r ) {
			$text = trim( (string) $r['text'] );
			if ( strlen( $text ) < 40 ) {
				continue; // "Great!" says little on a page about one thing.
			}
			$item = array( 'quote' => wp_trim_words( $text, 34, '…' ), 'name' => WK_Proof::name( $r['author'] ), 'what' => __( 'Google review', 'wulf-kit' ), 'stars' => 5 );
			if ( '' !== $key && WK_Proof::about( $text ) === $key ) {
				$on[] = $item;
			} else {
				$off[] = $item;
			}
		}
		$memo[ $key ] = array_merge( $on, $off );
		return $memo[ $key ];
	}

	/** The plugin's reviews under the section's title and link, in place of the cards. False when it shows nothing. */
	private function render_plugin( $s, $code ) {
		$html = trim( (string) do_shortcode( $code ) );
		if ( '' === trim( (string) preg_replace( '/<!--[\s\S]*?-->/', '', $html ) ) ) {
			return false; // Not set up yet (for visitors it prints nothing): the kit's own reviews show.
		}
		$link = $s['g_text'] && ! empty( $s['g_link']['url'] ) ? '<a class="link"' . self::link_attrs( $s['g_link'] ) . '>' . esc_html( $s['g_text'] ) . ' ' . WK_Icons::svg( 'arr' ) . '</a>' : '';
		$this->open( $s );
		echo '<section class="' . esc_attr( $this->sec_class( $s ) ) . ' rev-sec is-plugin"' . $this->anchor_attr( $s ) . '><div class="wrap">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		$this->head( array( 'eyebrow' => $s['eyebrow'], 'title' => $s['title'], 'lead' => '', 'title_tag' => $s['title_tag'] ?? 'h2' ), $link );
		// Another plugin's widget: .wk-foreign keeps the kit's base styles out of it, so it looks as its plugin made it.
		echo '<div class="rev-plugin wk-foreign">' . $html . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the plugin's own shortcode output.
		echo '</div></section>';
		$this->close();
		return true;
	}

	protected function render() {
		$s    = $this->get_settings_for_display();
		$code = self::plugin_code( $s );
		if ( '' !== $code && $this->render_plugin( $s, $code ) ) {
			return;
		}
		$rating = $s['rating'];
		$count  = $s['count'];
		$link   = $s['g_link'];
		$items  = array();
		if ( 'saved' === $s['source'] ) {
			$items = self::saved( $s );
			$sum   = WK_Reviews::summary();
			if ( $items && $sum ) {
				$rating = number_format_i18n( $sum['rating'], 1 );
				/* translators: %s: number of reviews */
				$count = sprintf( __( 'Google rating · %s reviews', 'wulf-kit' ), number_format_i18n( $sum['count'] ) );
				if ( $sum['url'] ) {
					$link = array( 'url' => $sum['url'], 'is_external' => 'on' );
				}
			}
		}
		$g      = 'google' === $s['source'] ? WK_Reviews::google() : null;
		if ( $g ) {
			$rating = number_format_i18n( $g['rating'], 1 );
			/* translators: %s: number of reviews */
			$count = $g['count'] ? sprintf( __( 'Google rating · %s reviews', 'wulf-kit' ), number_format_i18n( $g['count'] ) ) : __( 'Google rating', 'wulf-kit' );
			if ( $g['url'] ) {
				$link = array( 'url' => $g['url'], 'is_external' => 'on' );
			}
			// Reviews with a few sentences first; very long ones are shortened (the link opens them all).
			$short = array();
			foreach ( $g['reviews'] as $r ) {
				if ( $r['rating'] < (int) $s['min_stars'] ) {
					continue;
				}
				$item = array( 'quote' => wp_trim_words( $r['text'], 34, '…' ), 'name' => $r['author'], 'what' => WK_Reviews::when( $r ), 'stars' => $r['rating'] );
				if ( strlen( $r['text'] ) >= 60 ) {
					$items[] = $item;
				} else {
					$short[] = $item;
				}
			}
			$items = array_merge( $items, $short );
		}
		if ( ! $items ) {
			$items = (array) $s['items'];
		}
		$items = array_slice( $items, 0, max( 1, (int) $s['max'] ) );
		$this->open( $s );
		echo '<section class="' . esc_attr( $this->sec_class( $s ) ) . '"' . $this->anchor_attr( $s ) . '><div class="wrap reviews"><div class="rating">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		if ( $s['eyebrow'] ) {
			echo '<p class="eyebrow">' . esc_html( $s['eyebrow'] ) . '</p>';
		}
		if ( $s['title'] ) {
			echo '<h2 class="h2">' . self::rich( $s['title'] ) . '</h2>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
		echo '<div class="stars" aria-hidden="true">' . self::stars( 5 ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		if ( $rating ) {
			echo '<p class="big">' . esc_html( $rating ) . '<small>' . esc_html( $count ) . '</small></p>';
		}
		if ( $s['g_text'] && ! empty( $link['url'] ) ) {
			echo '<a class="link"' . self::link_attrs( $link ) . '>' . esc_html( $s['g_text'] ) . ' ' . WK_Icons::svg( 'arr' ) . '</a>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
		// A phone scrolls the reviews sideways: the strip takes keyboard focus so arrow keys can scroll it too.
		echo '</div><div class="rev-list" role="region" aria-label="' . esc_attr__( 'Reviews', 'wulf-kit' ) . '" tabindex="0">';
		foreach ( $items as $r ) {
			/* translators: %d: stars */
			echo '<figure class="rev"><span class="qm" aria-hidden="true">“</span><blockquote>' . esc_html( $r['quote'] ) . '</blockquote><figcaption><b>' . esc_html( $r['name'] ) . '</b>' . esc_html( $r['what'] ) . '</figcaption><div class="stars" role="img" aria-label="' . esc_attr( sprintf( __( '%d out of 5 stars', 'wulf-kit' ), (int) $r['stars'] ) ) . '">' . self::stars( $r['stars'] ) . '</div></figure>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
		echo '</div></div></section>';
		$this->close();
	}
}
