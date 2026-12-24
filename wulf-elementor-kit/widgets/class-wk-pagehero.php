<?php
/**
 * Page banner for inner pages: breadcrumb, headline, intro, buttons, and a picture
 * (your photo, or an OM product on white by style number).
 *
 * @package WulfKit
 */

defined( 'ABSPATH' ) || exit;

use Elementor\Controls_Manager;
use Elementor\Repeater;

class WK_Pagehero_Widget extends WK_Widget {

	protected $key = 'pagehero';

	public function get_title() {
		return __( 'Wulf · Page banner', 'wulf-kit' );
	}

	public function get_icon() {
		return 'eicon-banner';
	}

	protected function register_controls() {
		$this->section_controls( array( 'tone' => 'dark' ) );

		$this->start_controls_section( 'c_text', array( 'label' => __( 'Text & buttons', 'wulf-kit' ) ) );
		$this->add_control( 'crumbs', array( 'label' => __( 'Breadcrumb (Home / …)', 'wulf-kit' ), 'type' => Controls_Manager::SWITCHER, 'default' => 'yes', 'return_value' => 'yes' ) );
		$this->add_control( 'crumb_mid', array( 'label' => __( 'Middle step (optional)', 'wulf-kit' ), 'type' => Controls_Manager::TEXT, 'default' => '', 'description' => __( 'e.g. Services', 'wulf-kit' ), 'condition' => array( 'crumbs' => 'yes' ) ) );
		$this->add_control( 'crumb_mid_link', array( 'label' => __( 'Middle step link', 'wulf-kit' ), 'type' => Controls_Manager::URL, 'condition' => array( 'crumbs' => 'yes' ) ) );
		$this->add_control( 'crumb_mid2', array( 'label' => __( 'Second middle step (optional)', 'wulf-kit' ), 'type' => Controls_Manager::TEXT, 'default' => '', 'description' => __( 'e.g. Repairs, after Services', 'wulf-kit' ), 'condition' => array( 'crumbs' => 'yes' ) ) );
		$this->add_control( 'crumb_mid2_link', array( 'label' => __( 'Second middle step link', 'wulf-kit' ), 'type' => Controls_Manager::URL, 'condition' => array( 'crumbs' => 'yes' ) ) );
		$this->add_control( 'crumb_last', array( 'label' => __( 'Last step', 'wulf-kit' ), 'type' => Controls_Manager::TEXT, 'default' => '', 'description' => __( 'Empty uses the page title.', 'wulf-kit' ), 'condition' => array( 'crumbs' => 'yes' ) ) );
		$this->add_control( 'eyebrow', array( 'label' => __( 'Small label above', 'wulf-kit' ), 'type' => Controls_Manager::TEXT, 'default' => __( 'Wulf Diamond Jewelers · Crown Point', 'wulf-kit' ), 'label_block' => true, 'separator' => 'before' ) );
		$this->add_control( 'title', array( 'label' => __( 'Headline', 'wulf-kit' ), 'type' => Controls_Manager::TEXTAREA, 'rows' => 2, 'default' => __( 'A page *title* goes here.', 'wulf-kit' ), 'description' => __( 'Wrap words in *stars* for gold italics.', 'wulf-kit' ) ) );
		$this->add_control( 'title_tag', array( 'label' => __( 'Headline tag', 'wulf-kit' ), 'type' => Controls_Manager::SELECT, 'default' => 'h1', 'options' => array( 'h1' => 'H1', 'h2' => 'H2', 'div' => 'div' ) ) );
		$this->add_control( 'lead', array( 'label' => __( 'Text', 'wulf-kit' ), 'type' => Controls_Manager::TEXTAREA, 'rows' => 3, 'default' => '' ) );
		$this->button_fields( 'b1', __( 'Main button', 'wulf-kit' ), __( 'Book a free consultation', 'wulf-kit' ), '#visit', true );
		$this->button_fields( 'b2', __( 'Second button', 'wulf-kit' ), '', '' );
		$this->add_control( 'call_line', array( 'label' => __( '"Or call…" line with open status', 'wulf-kit' ), 'type' => Controls_Manager::SWITCHER, 'default' => 'yes', 'return_value' => 'yes', 'separator' => 'before' ) );
		$this->add_control( 'call_text', array( 'label' => __( 'Starts with', 'wulf-kit' ), 'type' => Controls_Manager::TEXT, 'default' => __( 'Or call', 'wulf-kit' ), 'condition' => array( 'call_line' => 'yes' ) ) );
		$this->assure_control();
		$this->add_control( 'assure_note', array( 'type' => Controls_Manager::RAW_HTML, 'raw' => esc_html__( 'Shown in a slim strip along the foot of the banner, so the banner still fits the first screen.', 'wulf-kit' ), 'content_classes' => 'elementor-descriptor', 'condition' => array( 'assure' => 'yes' ) ) );
		$r = new Repeater();
		$r->add_control( 'icon', array( 'label' => __( 'Icon', 'wulf-kit' ), 'type' => Controls_Manager::SELECT, 'default' => 'check', 'options' => WK_Icons::options() ) );
		$r->add_control( 'text', array( 'label' => __( 'Text', 'wulf-kit' ), 'type' => Controls_Manager::TEXT, 'default' => '' ) );
		$this->add_control( 'trust', array(
			'label'       => __( 'Short points', 'wulf-kit' ),
			'type'        => Controls_Manager::REPEATER,
			'fields'      => $r->get_controls(),
			'title_field' => '{{{ text }}}',
			'separator'   => 'before',
			'default'     => array(),
		) );
		$this->end_controls_section();

		$this->start_controls_section( 'c_media', array( 'label' => __( 'Picture', 'wulf-kit' ) ) );
		$this->add_control( 'media', array(
			'label'   => __( 'Show', 'wulf-kit' ),
			'type'    => Controls_Manager::SELECT,
			'default' => 'image',
			'options' => array( 'none' => __( 'No picture (text only)', 'wulf-kit' ), 'image' => __( 'My picture', 'wulf-kit' ), 'om' => __( 'OM product by style number', 'wulf-kit' ) ),
		) );
		$this->add_control( 'media_look', array(
			'label'       => __( 'Show it in', 'wulf-kit' ),
			'type'        => Controls_Manager::SELECT,
			'default'     => 'all',
			'options'     => array( 'all' => __( 'Every look', 'wulf-kit' ), 'day' => __( 'The Daylight look only', 'wulf-kit' ) ),
			'condition'   => array( 'media!' => 'none' ),
			'description' => __( 'With "The Daylight look only", the banner is text only in the Night look.', 'wulf-kit' ),
		) );
		$this->add_control( 'image', array( 'label' => __( 'Picture', 'wulf-kit' ), 'type' => Controls_Manager::MEDIA, 'condition' => array( 'media' => 'image' ) ) );
		$this->add_control( 'style_no', array( 'label' => __( 'Style number', 'wulf-kit' ), 'type' => Controls_Manager::TEXT, 'default' => '', 'condition' => array( 'media' => 'om' ), 'description' => __( 'e.g. 85121. The OM photo on white is used.', 'wulf-kit' ) ) );
		$this->add_control( 'fit', array(
			'label'     => __( 'Picture fit', 'wulf-kit' ),
			'type'      => Controls_Manager::SELECT,
			'default'   => 'contain',
			'options'   => array( 'contain' => __( 'Product on white', 'wulf-kit' ), 'cover' => __( 'Fill the frame', 'wulf-kit' ) ),
			'condition' => array( 'media' => 'image' ),
		) );
		$this->add_control( 'video', array(
			'label'       => __( 'Turning video (optional)', 'wulf-kit' ),
			'type'        => Controls_Manager::MEDIA,
			'media_types' => array( 'video' ),
			'condition'   => array( 'media!' => 'none' ),
			'description' => __( 'A 360° video of a piece on white. It plays silently on a loop over the picture (the picture shows until it starts, and instead of it for visitors who ask for less motion).', 'wulf-kit' ),
		) );
		$this->add_control( 'cap', array( 'label' => __( 'Caption (optional)', 'wulf-kit' ), 'type' => Controls_Manager::TEXT, 'default' => '', 'condition' => array( 'media!' => 'none' ) ) );
		$this->add_control( 'cap_link', array( 'label' => __( 'Caption link', 'wulf-kit' ), 'type' => Controls_Manager::URL, 'condition' => array( 'media!' => 'none' ) ) );
		$this->add_control( 'alt', array( 'label' => __( 'Photo description (alt text)', 'wulf-kit' ), 'type' => Controls_Manager::TEXT, 'default' => '', 'condition' => array( 'media!' => 'none' ), 'description' => sprintf( __( 'Describes the photo for screen readers and search, like "Engagement ring try-on at the counter". Empty: the photo\'s alt text from the Media Library, else %s.', 'wulf-kit' ), __( 'the caption or the title', 'wulf-kit' ) ) ) );
		$this->add_control( 'spot', array(
			'label'       => __( 'Spotlight', 'wulf-kit' ),
			'type'        => Controls_Manager::SELECT,
			'default'     => 'auto',
			'separator'   => 'before',
			'options'     => array(
				'auto'  => __( 'As in Wulf Kit settings', 'wulf-kit' ),
				'dark'  => __( 'Dark showroom', 'wulf-kit' ),
				'light' => __( 'Warm light', 'wulf-kit' ),
				'orig'  => __( 'Original gold spotlight', 'wulf-kit' ),
				'off'   => __( 'None (plain banner)', 'wulf-kit' ),
			),
			'description' => __( 'A warm light shining down from a lamp at the top of the banner, onto the piece when there is one. Dark showroom: the banner turns a warm near-black and the light shows best. Warm light: the same light on warm paper. Original gold spotlight: the first one, a bright cone with gold edges and now and then a small glint. Wulf Kit › Settings › Spotlight chooses the look and where it shows (shop pages, every banner or none) for the whole site; this banner can choose its own.', 'wulf-kit' ),
		) );
		$this->end_controls_section();

		$this->style_section( '.pgh' );
		$this->start_controls_section( 's_layout', array( 'label' => __( 'Layout', 'wulf-kit' ), 'tab' => Controls_Manager::TAB_STYLE ) );
		$this->add_responsive_control( 'split', array(
			'label'      => __( 'Text column width (%)', 'wulf-kit' ),
			'type'       => Controls_Manager::SLIDER,
			'range'      => array( '%' => array( 'min' => 30, 'max' => 75 ) ),
			'size_units' => array( '%' ),
			'selectors'  => array( '{{WRAPPER}} .wk .pgh.has-media .pgh-grid' => 'grid-template-columns: {{SIZE}}% 1fr;' ),
		) );
		$this->add_responsive_control( 'min_h', array(
			'label'     => __( 'Minimum height', 'wulf-kit' ),
			'type'      => Controls_Manager::SLIDER,
			'range'     => array( 'px' => array( 'min' => 0, 'max' => 900 ) ),
			'selectors' => array( '{{WRAPPER}} .wk .pgh-grid' => 'min-height: {{SIZE}}{{UNIT}};' ),
		) );
		$this->add_control( 'align', array(
			'label'   => __( 'Text alignment (no picture)', 'wulf-kit' ),
			'type'    => Controls_Manager::CHOOSE,
			'default' => 'left',
			'options' => array(
				'left'   => array( 'title' => __( 'Left', 'wulf-kit' ), 'icon' => 'eicon-text-align-left' ),
				'center' => array( 'title' => __( 'Center', 'wulf-kit' ), 'icon' => 'eicon-text-align-center' ),
			),
		) );
		$this->color( 'media_bg', __( 'Picture background', 'wulf-kit' ), '.pgh-media', 'background-color' );
		$this->add_responsive_control( 'media_r', array(
			'label'     => __( 'Picture corners', 'wulf-kit' ),
			'type'      => Controls_Manager::SLIDER,
			'range'     => array( 'px' => array( 'min' => 0, 'max' => 40 ) ),
			'selectors' => array( '{{WRAPPER}} .wk .pgh-media' => 'border-radius: {{SIZE}}{{UNIT}};' ),
		) );
		$this->end_controls_section();
		$this->text_style( 'crumb', __( 'Breadcrumb', 'wulf-kit' ), '.crumbs', '.crumbs a:hover' );
		$this->text_style( 'kicker', __( 'Small label', 'wulf-kit' ), '.pgh .eyebrow' );
		$this->text_style( 'title', __( 'Headline', 'wulf-kit' ), '.pgh-title', false, true, array(
			'em' => array( 'label' => __( 'Gold words color', 'wulf-kit' ), 'type' => Controls_Manager::COLOR, 'selectors' => array( '{{WRAPPER}} .wk .pgh-title .gold-em' => 'color: {{VALUE}};' ) ),
		) );
		$this->text_style( 'lead', __( 'Text', 'wulf-kit' ), '.pgh .lead' );
		$this->button_style( 'b1', __( 'Main button', 'wulf-kit' ), '.pgh-cta .btn-main' );
		$this->button_style( 'b2', __( 'Second button', 'wulf-kit' ), '.pgh-cta .btn-second' );
		$this->text_style( 'call', __( '"Or call" line', 'wulf-kit' ), '.pgh-call', false, true, array(
			'link' => array( 'label' => __( 'Phone color', 'wulf-kit' ), 'type' => Controls_Manager::COLOR, 'selectors' => array( '{{WRAPPER}} .wk .pgh-call a' => 'color: {{VALUE}};' ) ),
		) );
		$this->text_style( 'trust', __( 'Short points', 'wulf-kit' ), '.pgh .trust li', false, true, array(
			'ic'   => array( 'label' => __( 'Icon color', 'wulf-kit' ), 'type' => Controls_Manager::COLOR, 'selectors' => array( '{{WRAPPER}} .wk .pgh .trust svg' => 'color: {{VALUE}};' ) ),
			'line' => array( 'label' => __( 'Line above', 'wulf-kit' ), 'type' => Controls_Manager::COLOR, 'selectors' => array( '{{WRAPPER}} .wk .pgh .trust' => 'border-top-color: {{VALUE}};' ) ),
		) );
		$this->text_style( 'cap', __( 'Caption', 'wulf-kit' ), '.pgh-cap', '.pgh-cap a:hover' );
	}

	/**
	 * A page that sells: one of the page library's shop pages, or a page showing OM Catalog's catalog or
	 * video highlights (its widgets or the [om_catalog] shortcode).
	 */
	private static function shop_here() {
		static $memo = array();
		$id = (int) get_the_ID();
		if ( ! $id ) {
			return false;
		}
		if ( ! isset( $memo[ $id ] ) ) {
			$key         = (string) get_post_meta( $id, WK_Pages::META, true );
			$lib         = WK_Pages::catalog();
			$memo[ $id ] = ( isset( $lib[ $key ] ) && 'shop' === $lib[ $key ][2] ) || (bool) preg_match( '/"widgetType":"om_(?:catalog|reels)_widget"|\[om_catalog\b/', (string) get_post_meta( $id, '_elementor_data', true ) );
		}
		return $memo[ $id ];
	}

	protected function render() {
		$s   = $this->get_settings_for_display();
		$img = '';
		if ( 'image' === $s['media'] ) {
			$img = $this->img_url( $s['image'] );
		} elseif ( 'om' === $s['media'] && trim( (string) $s['style_no'] ) ) {
			$img = trailingslashit( WK_Settings::get( 'om_media' ) ) . rawurlencode( trim( $s['style_no'] ) ) . '.jpg';
		}
		if ( 'day' === ( $s['media_look'] ?? 'all' ) && ! WK_Plugin::is_day() ) {
			$img = '';
		}
		// The spotlight: where and how Settings says, unless this banner chooses (1.26's "On" follows the site's look).
		// The dark showroom makes the banner dark in any look; a background of your own keeps it off unless chosen here.
		$spot = (string) ( $s['spot'] ?? 'auto' );
		if ( 'auto' === $spot || 'on' === $spot ) {
			$where = (string) WK_Settings::get( 'spot_where', 'shop' );
			$look  = (string) WK_Settings::get( 'spot_look', 'dark' );
			$here  = 'none' !== $look && ( 'on' === $spot || ( empty( $s['sec_bg_background'] ) && ( 'all' === $where || ( 'shop' === $where && self::shop_here() ) ) ) );
			$spot  = $here ? ( in_array( $look, array( 'light', 'orig' ), true ) ? $look : 'dark' ) : 'off';
		}
		$room = 'dark' === $spot;
		$dark  = $room || 'dark' === ( $s['tone'] ?? '' );
		$class = $this->sec_class( $room ? array_merge( $s, array( 'tone' => 'white' ) ) : $s, 'pgh' );
		// Its own class for each kind (the script that keeps text readable takes "dark" off while it measures):
		// warm light on a light banner, gold light on a dark one, or the dark showroom; the original light has its own.
		$night = in_array( 'dark', explode( ' ', $class ), true );
		$light = 'off' === $spot ? '' : ( $room ? 'spot-room' : ( $night ? 'spot-night' : 'spot-light' ) );
		if ( 'orig' === $spot ) {
			$light = 'spot-orig ' . ( $night ? 'orig-night' : 'orig-light' );
		}
		$class .= ( $room ? ' dark' : '' ) . ( $light ? ' spot ' . $light : '' ) . ( $img ? ' has-media' : ' no-media' ) . ( ! $img && 'center' === $s['align'] ? ' center' : '' );
		$this->open( $s );
		echo '<section class="' . esc_attr( $class ) . '"' . $this->anchor_attr( $s ) . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		if ( 'orig' === $spot ) {
			// The original light: a glow at the top, a bright cone with gold edges, a pool of light at its foot, glints.
			echo '<span class="pgh-spot" aria-hidden="true"><span class="po-beam"></span><span class="po-pool"></span>' . str_repeat( '<i></i>', 5 ) . '</span>';
		} elseif ( 'off' !== $spot ) {
			// The light on the wall, the beam, the lamp, the dust in the beam, and a fine grain.
			echo '<span class="pgh-spot" aria-hidden="true"><span class="ps-wall"></span><span class="ps-beam"></span><span class="ps-src"></span><span class="ps-dust">' . str_repeat( '<i></i>', 12 ) . '</span><span class="ps-grain"></span></span>';
		}
		echo '<div class="wrap pgh-grid"><div class="pgh-copy">';
		if ( 'yes' === $s['crumbs'] ) {
			$last = $s['crumb_last'] ? $s['crumb_last'] : get_the_title();
			echo '<nav class="crumbs" aria-label="' . esc_attr__( 'Breadcrumb', 'wulf-kit' ) . '"><a href="' . esc_url( home_url( '/' ) ) . '">' . esc_html__( 'Home', 'wulf-kit' ) . '</a>';
			foreach ( array( 'crumb_mid', 'crumb_mid2' ) as $step ) {
				if ( empty( $s[ $step ] ) ) {
					continue;
				}
				$link = $s[ $step . '_link' ] ?? array();
				echo '<span aria-hidden="true">/</span>' . ( ! empty( $link['url'] ) ? '<a' . self::link_attrs( $link ) . '>' . esc_html( $s[ $step ] ) . '</a>' : '<span>' . esc_html( $s[ $step ] ) . '</span>' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			}
			if ( $last ) {
				echo '<span aria-hidden="true">/</span><span aria-current="page">' . esc_html( $last ) . '</span>';
			}
			echo '</nav>';
		}
		if ( $s['eyebrow'] ) {
			echo '<p class="eyebrow">' . esc_html( $s['eyebrow'] ) . '</p>';
		}
		$tag = in_array( $s['title_tag'], array( 'h1', 'h2', 'div' ), true ) ? $s['title_tag'] : 'h1';
		echo '<' . $tag . ' class="h1 pgh-title">' . self::rich( $s['title'] ) . '</' . $tag . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		if ( $s['lead'] ) {
			echo '<p class="lead">' . esc_html( $s['lead'] ) . '</p>';
		}
		$b = $this->button( $s, 'b1', 'btn btn-main ' . ( $dark ? 'btn-gold' : 'btn-ink' ), true ) . $this->button( $s, 'b2', 'btn btn-second ' . ( $dark ? 'btn-ghost' : 'btn-line' ) );
		if ( $b ) {
			echo '<div class="pgh-cta">' . $b . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
		$phone = WK_Settings::get( 'phone' );
		if ( 'yes' === $s['call_line'] && $phone ) {
			echo '<p class="pgh-call">' . esc_html( $s['call_text'] ) . ' <a href="' . esc_attr( WK_Settings::tel() ) . '">' . esc_html( $phone ) . '</a> · <span data-status-text></span></p>';
		}
		if ( $s['trust'] ) {
			echo '<ul class="trust">';
			foreach ( $s['trust'] as $t ) {
				echo '<li>' . WK_Icons::svg( $t['icon'] ) . esc_html( $t['text'] ) . '</li>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			}
			echo '</ul>';
		}
		echo '</div>';
		if ( $img ) {
			$fit = 'image' === $s['media'] && 'cover' === $s['fit'] ? ' fit-cover' : '';
			$vid = (string) ( $s['video']['url'] ?? '' );
			// Daylight: the picture sits in the same case as the homepage's piece (corner marks or step-cut lines).
			$day = WK_Plugin::is_day();
			if ( $day ) {
				echo '<div class="pgh-case"><span class="steprows" data-steprows aria-hidden="true"></span>';
			}
			echo '<figure class="pgh-media' . esc_attr( $fit ) . ( $vid ? ' has-video' : '' ) . '"><img src="' . esc_url( $img ) . '" alt="' . esc_attr( $this->alt_text( $s['alt'] ?? '', $s['image'] ?? array(), $s['cap'] ? $s['cap'] : $s['title'] ) ) . '" decoding="async" fetchpriority="high">';
			if ( $vid ) {
				echo '<video class="pgh-v" muted loop playsinline preload="none" data-lazy data-src="' . esc_url( $vid ) . '" aria-hidden="true"></video>';
			}
			if ( $s['cap'] ) {
				$cap = esc_html( $s['cap'] );
				echo '<figcaption class="pgh-cap">' . ( ! empty( $s['cap_link']['url'] ) ? '<a' . self::link_attrs( $s['cap_link'] ) . '>' . $cap . ' ' . WK_Icons::svg( 'arr' ) . '</a>' : $cap ) . '</figcaption>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			}
			if ( $day ) {
				echo '<span class="vt-mk tl" aria-hidden="true"></span><span class="vt-mk tr" aria-hidden="true"></span><span class="vt-mk bl" aria-hidden="true"></span><span class="vt-mk br" aria-hidden="true"></span>';
			}
			echo '</figure>' . ( $day ? '</div>' : '' );
		}
		echo '</div></section>';
		// The rating and promises in a slim strip along the banner's foot, so the banner itself keeps fitting the
		// first screen. A banner with its own short points keeps those instead of the promises.
		$strip = $this->assure( $s, array( 'cls' => 'as-strip', 'promises' => ! $s['trust'] ) );
		if ( '' !== $strip ) {
			$tone = $room ? 'dark' : ( array( 'ivory' => 'ivory', 'dark' => WK_Plugin::is_day() ? 'is-light' : 'dark' )[ $s['tone'] ?? '' ] ?? '' );
			$tone = trim( $tone . ( $light ? ' ' . $light : '' ) );
			echo '<div class="pgh-strip' . ( $tone ? ' ' . esc_attr( $tone ) : '' ) . '"><div class="wrap">' . $strip . '</div></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts.
		}
		$this->close();
	}
}
