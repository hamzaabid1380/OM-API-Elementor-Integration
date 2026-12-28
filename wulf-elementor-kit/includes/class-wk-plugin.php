<?php
/**
 * Boots the kit: Elementor category and widgets, assets, brand variables, site header/footer.
 *
 * @package WulfKit
 */

defined( 'ABSPATH' ) || exit;

class WK_Plugin {

	/** @var WK_Plugin|null */
	private static $instance = null;

	/** Widget file => class. */
	const WIDGETS = array(
		'announce' => 'WK_Announce_Widget',
		'header'   => 'WK_Header_Widget',
		'hero'     => 'WK_Hero_Widget',
		'help'     => 'WK_Help_Widget',
		'tiles'    => 'WK_Tiles_Widget',
		'products' => 'WK_Products_Widget',
		'craft'    => 'WK_Craft_Widget',
		'studio'   => 'WK_Studio_Widget',
		'values'   => 'WK_Values_Widget',
		'reviews'  => 'WK_Reviews_Widget',
		'story'    => 'WK_Story_Widget',
		'fourcs'   => 'WK_Fourcs_Widget',
		'services' => 'WK_Services_Widget',
		'posts'    => 'WK_Posts_Widget',
		'visit'    => 'WK_Visit_Widget',
		'footer'   => 'WK_Footer_Widget',
		'pagehero' => 'WK_Pagehero_Widget',
		'split'    => 'WK_Split_Widget',
		'steps'    => 'WK_Steps_Widget',
		'lists'    => 'WK_Lists_Widget',
		'faq'      => 'WK_Faq_Widget',
		'cta'      => 'WK_Cta_Widget',
		'prose'    => 'WK_Prose_Widget',
		'spotlight' => 'WK_Spotlight_Widget',
		'paths'    => 'WK_Paths_Widget',
		'bookbar'  => 'WK_Bookbar_Widget',
		'quiz'     => 'WK_Quiz_Widget',
		'film'     => 'WK_Film_Widget',
		'reel'     => 'WK_Reel_Widget',
		'filmtabs' => 'WK_Filmtabs_Widget',
	);

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		WK_Settings::init();
		WK_Booking::init();
		WK_Schema::init();
		WK_Setup::init();
		WK_Site::init();
		WK_Search::init();
		WK_Proof::init();
		WK_Shortcodes::init();
		WK_Templates::init();
		WK_Sets::init();
		add_action( 'plugins_loaded', array( $this, 'boot' ), 20 );
	}

	public function boot() {
		if ( ! did_action( 'elementor/loaded' ) ) {
			add_action( 'admin_notices', array( $this, 'need_elementor' ) );
			return;
		}
		add_action( 'elementor/elements/categories_registered', array( $this, 'category' ) );
		add_action( 'elementor/widgets/register', array( $this, 'widgets' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'register_assets' ), 5 );
		add_action( 'wp_enqueue_scripts', array( $this, 'load_after_theme' ), 999 );
		add_action( 'elementor/editor/after_enqueue_styles', array( $this, 'editor_styles' ) );
		add_action( 'wp_head', array( $this, 'motion_head' ), 0 );
		add_action( 'wp_head', array( $this, 'tags_head' ), 1 );
		add_action( 'wp_body_open', array( $this, 'tags_body' ), 1 );
		add_action( 'wp_body_open', array( $this, 'site_header' ), 5 );
		add_action( 'wp_footer', array( $this, 'site_footer' ), 5 );
		add_action( 'wp_footer', array( $this, 'om_saved_css' ), 6 );
		add_filter( 'hello_elementor_header_footer', array( $this, 'hide_theme_parts' ) );
		add_filter( 'hello_elementor_enable_skip_link', array( $this, 'theme_skip_link' ), 20 );
		add_filter( 'body_class', array( $this, 'body_class' ) );
		// Elementor › page settings (the cog): a page's own look and corners.
		add_action( 'elementor/documents/register_controls', array( $this, 'page_look_controls' ) );
		// "Ask our jeweller" (OM Catalog plugin) on the homepage and its library versions.
		add_filter( 'om_assistant_is_home', array( $this, 'assistant_is_home' ) );
		add_filter( 'om_assistant_show_here', array( $this, 'assistant_show_here' ) );
		// ...and wears the Wulf mark, name and US spelling (its own settings still win).
		add_filter( 'om_assistant_brand', array( $this, 'assistant_brand' ) );
		// The OM Catalog plugin (its pages, pop-ups and hint page) wears the kit's ink and fonts.
		add_filter( 'om_catalog_style_tokens', array( $this, 'om_brand' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'om_fonts' ), 30 );
		// Google Fonts: connect early, so the headings' font arrives with the first screen.
		add_filter( 'wp_resource_hints', array( $this, 'font_hints' ), 10, 2 );
		// A "main" landmark around the content of Elementor full-width and canvas pages: screen readers
		// jump to it, and Hello Elementor's "Skip to content" link lands on it.
		foreach ( array( 'header-footer', 'canvas' ) as $tpl ) {
			add_action( 'elementor/page_templates/' . $tpl . '/before_content', array( $this, 'main_open' ) );
			add_action( 'elementor/page_templates/' . $tpl . '/after_content', array( $this, 'main_close' ) );
		}
		// After an update, Elementor rebuilds its saved CSS once, so changed widget styles apply at once.
		add_action( 'init', array( $this, 'after_update' ) );
	}

	/** @var bool */
	private $main = false;

	public function main_open() {
		if ( $this->main || ! apply_filters( 'wk_main_landmark', true ) ) {
			return;
		}
		$this->main = true;
		echo '<main' . ( 'hello-elementor' === get_template() ? ' id="content"' : '' ) . ' class="wk-main">';
	}

	public function main_close() {
		if ( $this->main ) {
			$this->main = false;
			echo '</main>';
		}
	}

	public function after_update() {
		if ( WK_VERSION === get_option( 'wk_css_version' ) ) {
			return;
		}
		update_option( 'wk_css_version', WK_VERSION );
		\Elementor\Plugin::$instance->files_manager->clear_cache();
	}

	public function need_elementor() {
		echo '<div class="notice notice-warning"><p>' . esc_html__( 'Wulf Elementor Kit needs the Elementor plugin. Please install and activate Elementor.', 'wulf-kit' ) . '</p></div>';
	}

	public function category( $manager ) {
		$manager->add_category( 'wulf-kit', array( 'title' => __( 'Wulf Diamond Jewelers', 'wulf-kit' ), 'icon' => 'eicon-star' ) );
	}

	public function widgets( $manager ) {
		require_once WK_DIR . 'includes/class-wk-widget.php';
		foreach ( self::WIDGETS as $file => $class ) {
			require_once WK_DIR . 'widgets/class-wk-' . $file . '.php';
			$manager->register( new $class() );
		}
	}

	public function register_assets() {
		$s = WK_Settings::all();
		$deps = array();
		if ( $s['google_fonts'] ) {
			$fam = array();
			if ( $s['font_serif'] ) {
				$fam[] = 'family=' . rawurlencode( $s['font_serif'] ) . ( 'Fraunces' === $s['font_serif'] ? ':ital,opsz,wght@0,9..144,400..600;1,9..144,400' : ':ital,wght@0,400;0,500;1,400' );
			}
			if ( $s['font_sans'] ) {
				$fam[] = 'family=' . rawurlencode( $s['font_sans'] ) . ':wght@400;500;600;700';
			}
			wp_register_style( 'wulf-kit-fonts', 'https://fonts.googleapis.com/css2?' . implode( '&', $fam ) . '&display=swap', array(), null ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion
			$deps[] = 'wulf-kit-fonts';
		}
		// The SimplyBook calendar in the booking panel (OM Catalog's loader and styles).
		$cal = self::booking_calendar();
		wp_register_style( 'wulf-kit', WK_URL . 'assets/css/wulf-kit.css', $cal ? array_merge( $deps, array( 'om-booking-css' ) ) : $deps, WK_VERSION );
		wp_add_inline_style( 'wulf-kit', self::brand_css() );
		// Saves go to OM Catalog's list, so its script (the list and its Saved panel) comes first.
		$js_deps = array_merge( $cal ? array( 'om-booking' ) : array(), self::om_saved() ? array( 'om-catalog-js' ) : array() );
		wp_register_script( 'wulf-kit', WK_URL . 'assets/js/wulf-kit.js', $js_deps, WK_VERSION, true );
		wp_localize_script( 'wulf-kit', 'wkConfig', self::js_config() );
		// The cinematic film (3D): only loaded on pages that use its widget. Deferred, so it never holds up the page.
		wp_register_style( 'wulf-kit-film', WK_URL . 'assets/css/wulf-film.css', array( 'wulf-kit' ), WK_VERSION );
		wp_register_script( 'wulf-kit-film', WK_URL . 'assets/js/wulf-film.js', array(), WK_VERSION, array( 'in_footer' => true, 'strategy' => 'defer' ) );
		// Contact shadows: a small add-on the film fetches itself, only on computers that run its best quality.
		wp_add_inline_script( 'wulf-kit-film', 'window.wkFilm=' . wp_json_encode( array( 'ao' => add_query_arg( 'ver', WK_VERSION, WK_URL . 'assets/js/wulf-film-ao.js' ), 'v' => WK_VERSION ) ) . ';', 'before' );
		// The brand films (video): only on pages that use their widgets.
		wp_register_style( 'wulf-kit-reel', WK_URL . 'assets/css/wulf-reel.css', array( 'wulf-kit' ), WK_VERSION );
		if ( $s['header_tpl'] || $s['footer_tpl'] || $s['actbar'] || $s['book_pill'] ) {
			// Site-wide pieces need the kit on every page.
			wp_enqueue_style( 'wulf-kit' );
			wp_enqueue_script( 'wulf-kit' );
		}
	}

	/**
	 * One saved list for the whole site: with the OM Catalog plugin's "Saved designs" on, the kit's
	 * hearts save into its list and the header button opens its Saved panel (catalog pages included).
	 * Otherwise the kit keeps its own tray.
	 */
	public static function om_saved() {
		return (bool) WK_Settings::get( 'tray' ) && class_exists( 'OM_Saved' ) && OM_Saved::enabled();
	}

	/**
	 * OM Catalog's styles for its Saved panel and messages, on kit pages that don't load them already.
	 * In the footer: nothing needs them until a visitor saves a piece or opens the list.
	 */
	public function om_saved_css() {
		if ( self::om_saved() && wp_script_is( 'wulf-kit', 'enqueued' ) && ! wp_style_is( 'om-catalog-css', 'enqueued' ) ) {
			wp_enqueue_style( 'om-catalog-css' );
		}
	}

	/**
	 * Print the kit's stylesheet after the theme's and Elementor's global styles, so theme link
	 * and button colours can't leak into the Wulf sections.
	 */
	public function load_after_theme() {
		$styles = wp_styles();
		if ( empty( $styles->registered['wulf-kit'] ) ) {
			return;
		}
		$themes = array( get_template_directory_uri(), get_stylesheet_directory_uri() );
		// Only the site-wide Elementor kit; page CSS (which holds your widget settings) must stay after us.
		$kit = 'elementor-post-' . (int) get_option( 'elementor_active_kit' );
		foreach ( $styles->queue as $h ) {
			if ( 'wulf-kit' === $h || empty( $styles->registered[ $h ] ) || in_array( 'wulf-kit', (array) $styles->registered[ $h ]->deps, true ) ) {
				continue;
			}
			$src = (string) $styles->registered[ $h ]->src;
			$is_theme = false;
			foreach ( $themes as $t ) {
				$is_theme = $is_theme || ( $t && 0 === strpos( $src, $t ) );
			}
			if ( $is_theme || 'elementor-frontend' === $h || $kit === $h ) {
				$styles->registered['wulf-kit']->deps[] = $h;
			}
		}
	}

	public function editor_styles() {
		wp_add_inline_style( 'elementor-editor', '.elementor-element .icon .wk-eicon{font-size:28px}' );
	}

	/** Brand settings as CSS variables on every kit wrapper. */
	public static function brand_css() {
		$s   = WK_Settings::all();
		$map = array( 'bg' => 'c_bg', 'ivory' => 'c_ivory', 'line' => 'c_line', 'ink' => 'c_ink', 'text' => 'c_text', 'sub' => 'c_sub', 'night' => 'c_night', 'gold' => 'c_gold', 'gold-deep' => 'c_gold_deep', 'gold-ink' => 'c_gold_ink', 'gold-hd' => 'c_gold_hd' );
		$css = '';
		foreach ( $map as $var => $key ) {
			$css .= '--' . $var . ':' . $s[ $key ] . ';';
		}
		if ( $s['font_serif'] ) {
			$css .= '--serif:"' . str_replace( '"', '', $s['font_serif'] ) . '",Georgia,"Times New Roman",serif;';
		}
		if ( $s['font_sans'] ) {
			$css .= '--sans:"' . str_replace( '"', '', $s['font_sans'] ) . '",system-ui,-apple-system,"Segoe UI",Arial,sans-serif;';
		}
		$css .= '--r:' . max( 0, (int) $s['radius'] ) . 'px;';
		$css .= '--max:' . max( 600, (int) $s['max_width'] ) . 'px;';
		// The hallmark stamp (Daylight look) as a CSS string.
		$mark = trim( (string) ( $s['mark'] ?? '' ) );
		$css .= '' === $mark ? '--mark-d:none;' : '--mark:"' . addcslashes( str_replace( array( "\n", "\r" ), ' ', $mark ), '"\\' ) . '";';
		return '.wk{' . $css . '}';
	}

	/**
	 * The SimplyBook calendar for "Book" buttons and the visit form, when the
	 * OM Catalog plugin has one (Settings > OM Catalog > Inquiries) and the
	 * kit's place there isn't set to the form: mode (booking = the calendar
	 * only, both = calendar and booking form as two tabs), the calendar's
	 * markup, the tab names and which opens first. False otherwise.
	 *
	 * @param string $override A widget's own choice ('' = OM Catalog's settings).
	 * @return array|false
	 */
	public static function booking_calendar( $override = '' ) {
		if ( ! class_exists( 'OM_Booking' ) || ! method_exists( 'OM_Booking', 'mode' ) ) {
			return false;
		}
		$mode = OM_Booking::mode( 'kit', $override );
		if ( 'form' === $mode ) {
			return false;
		}
		return array(
			'mode'  => $mode,
			'html'  => OM_Booking::calendar( array(), false ),
			'book'  => OM_Booking::label( 'book' ),
			'form'  => __( 'Request a visit', 'wulf-kit' ),
			'first' => OM_Booking::first(),
		);
	}

	/** The ring designer: OM Catalog's ring builder page, else the library's Ring Builder page. */
	public static function designer_url() {
		$url = function_exists( 'om_builder_url' ) ? (string) om_builder_url() : '';
		return '' !== $url ? $url : WK_Pages::url( 'ring-builder' );
	}

	/** Tracking code goes on the site's pages, never in the Elementor editor or the Customizer. */
	private static function tags_here() {
		if ( is_admin() || is_feed() || is_customize_preview() || isset( $_GET['elementor-preview'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return false;
		}
		return ! ( class_exists( '\\Elementor\\Plugin' ) && isset( \Elementor\Plugin::$instance->preview ) && \Elementor\Plugin::$instance->preview->is_preview_mode() );
	}

	/** Google Tag Manager and a GA4 property (Wulf Kit › Settings), at the top of the head. */
	/**
	 * "Pause animations" is remembered on the visitor's device. Put it on <html> before anything paints, so
	 * nothing starts moving first. (data-no-optimize, data-no-defer: page optimizers leave it where it is.)
	 */
	public function motion_head() {
		echo "<script data-no-optimize=\"1\" data-no-defer=\"1\" data-cfasync=\"false\">try{if(localStorage.getItem('wk-motion')==='off')document.documentElement.classList.add('wk-still')}catch(e){}</script>\n";
	}

	public function tags_head() {
		if ( ! self::tags_here() ) {
			return;
		}
		$gtm = (string) WK_Settings::get( 'gtm_id' );
		$ga4 = (string) WK_Settings::get( 'ga4_id' );
		if ( preg_match( '/^GTM-[A-Z0-9]{4,12}$/', $gtm ) ) {
			echo "<!-- Google Tag Manager -->\n<script>(function(w,d,s,l,i){w[l]=w[l]||[];w[l].push({'gtm.start':new Date().getTime(),event:'gtm.js'});var f=d.getElementsByTagName(s)[0],j=d.createElement(s),dl=l!='dataLayer'?'&l='+l:'';j.async=true;j.src='https://www.googletagmanager.com/gtm.js?id='+i+dl;f.parentNode.insertBefore(j,f);})(window,document,'script','dataLayer','" . esc_js( $gtm ) . "');</script>\n<!-- End Google Tag Manager -->\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed snippet, validated ID.
		}
		if ( preg_match( '/^G-[A-Z0-9]{4,16}$/', $ga4 ) ) {
			echo '<script async src="https://www.googletagmanager.com/gtag/js?id=' . esc_attr( $ga4 ) . '"></script>' . "\n<script>window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments);}gtag('js',new Date());gtag('config','" . esc_js( $ga4 ) . "');</script>\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped,WordPress.WP.EnqueuedResources.NonEnqueuedScript -- Google's own snippet, validated ID.
		}
	}

	/** Tag Manager's fallback for browsers without scripts, first thing in the body. */
	public function tags_body() {
		$gtm = (string) WK_Settings::get( 'gtm_id' );
		if ( self::tags_here() && preg_match( '/^GTM-[A-Z0-9]{4,12}$/', $gtm ) ) {
			echo '<noscript><iframe src="https://www.googletagmanager.com/ns.html?id=' . esc_attr( $gtm ) . '" height="0" width="0" style="display:none;visibility:hidden"></iframe></noscript>' . "\n";
		}
	}

	/**
	 * Where a booking request ends: the published Thank You page (the library's, else any page at
	 * /thank-you/), so tags that count bookings on that page keep working. Empty: thank in place.
	 */
	public static function thanks_url() {
		if ( ! WK_Settings::get( 'book_thanks' ) ) {
			return '';
		}
		$b  = WK_Pages::built();
		$id = ! empty( $b['thank-you'] ) ? (int) $b['thank-you'] : 0;
		if ( ! $id || 'publish' !== get_post_status( $id ) ) {
			$p  = get_page_by_path( 'thank-you', OBJECT, 'page' );
			$id = ( $p && 'publish' === $p->post_status ) ? (int) $p->ID : 0;
		}
		$url = $id ? get_permalink( $id ) : '';
		return (string) apply_filters( 'wk_thanks_url', $url ? $url : '' );
	}

	public static function js_config() {
		$s = WK_Settings::all();
		return array(
			'ajax'     => admin_url( 'admin-ajax.php' ),
			'nonce'    => wp_create_nonce( 'wk_front' ),
			'hours'    => WK_Settings::hours_for_js(),
			'tz'       => $s['timezone'] ? $s['timezone'] : wp_timezone_string(),
			'phone'    => $s['phone'],
			'turn'     => (float) ( $s['turn_speed'] ? $s['turn_speed'] : 0.6 ),
			'tel'      => WK_Settings::tel(),
			'sms'      => WK_Settings::sms(),
			'maps'     => $s['maps_url'],
			'book'     => $s['book_url'] ? $s['book_url'] : '#visit',
			// The contact page's visit section, for "#visit" links on pages that have none of their own.
			'visit'    => WK_Pages::url( 'contact-us', '#visit' ),
			'tray'     => (bool) $s['tray'],
			// Saves go to OM Catalog's list (see om_saved()); otherwise the kit's own tray.
			'omSaved'  => self::om_saved(),
			// The kit's own tray can email itself as OM Catalog's saved-designs email, following that switch (Settings > OM Catalog > Look & feel).
			'trayMail' => (bool) $s['tray'] && ! self::om_saved() && class_exists( 'OM_Saved' ) && '0' !== get_option( 'om_saved_email', '1' ),
			'actbar'   => (bool) $s['actbar'],
			'pill'     => (bool) $s['book_pill'],
			'act'      => array( $s['act_call'], $s['act_book'], $s['act_dir'], $s['act_text'] ),
			'welcome'  => (bool) $s['welcome'],
			// "Design your ring" links to a ring designer section (#studio) go here on pages without one.
			'designer' => self::designer_url(),
			// The rating, short reviews and promises for the booking window.
			'proof'    => WK_Proof::for_js(),
			'panel'    => (bool) $s['book_panel'] && ( '' === (string) $s['book_url'] || '#' === substr( (string) $s['book_url'], 0, 1 ) ),
			'track'    => (bool) $s['track'],
			'thanks'   => self::thanks_url(),
			'bk'       => array(
				'title'  => $s['book_title'],
				'sub'    => $s['book_sub'],
				// [ topic, what to bring, what it's about (for matching a short review) ].
				'topics' => array_map( static function ( $t ) { return array( $t[0], $t[1], WK_Proof::key( $t[0] ) ); }, WK_Settings::book_topics() ),
				'done'   => $s['book_done'],
				'name'   => $s['name'],
				'addr'   => $s['address'],
				'style'  => $s['book_style'],
				'img'    => $s['book_img'] ? $s['book_img'] : WK_URL . 'assets/media/showroom-tall.webp',
				'points' => array_values( array_filter( array_map( 'trim', preg_split( '/\r\n|\r|\n/', (string) $s['book_points'] ) ) ) ),
				'cal'    => self::booking_calendar(),
			),
			// Results while typing in the header's search (WK_Search).
			'search'   => array(
				'api'  => esc_url_raw( rest_url( 'wulf-kit/v1/search' ) ),
				'page' => esc_url_raw( home_url( '/?s=' ) ),
			),
			'icons'    => WK_Icons::for_js(),
			'i18n'     => array(
				'openUntil'  => __( 'Open today until %s', 'wulf-kit' ),
				'motionPause' => __( 'Pause animations', 'wulf-kit' ),
				'motionPlay'  => __( 'Play animations', 'wulf-kit' ),
				'opensToday' => __( 'Closed now · opens today at %s', 'wulf-kit' ),
				'opensOn'    => __( 'Closed now · opens %1$s at %2$s', 'wulf-kit' ),
				'tomorrow'   => __( 'tomorrow', 'wulf-kit' ),
				'today'      => __( 'today', 'wulf-kit' ),
				'closed'     => __( 'Closed', 'wulf-kit' ),
				'days'       => array( __( 'Sunday', 'wulf-kit' ), __( 'Monday', 'wulf-kit' ), __( 'Tuesday', 'wulf-kit' ), __( 'Wednesday', 'wulf-kit' ), __( 'Thursday', 'wulf-kit' ), __( 'Friday', 'wulf-kit' ), __( 'Saturday', 'wulf-kit' ) ),
				'saved'      => __( 'Saved to your tray. We’ll have it out for your visit.', 'wulf-kit' ),
				'removed'    => __( 'Removed from your tray.', 'wulf-kit' ),
				'trayTitle'  => __( 'Your tray', 'wulf-kit' ),
				'traySub'    => __( 'Save pieces as you browse. We\'ll set them out on a tray for your visit, so you can see and try them in person.', 'wulf-kit' ),
				'trayEmpty'  => __( 'Your tray is empty. Tap the heart on any piece to add it here.', 'wulf-kit' ),
				'trayBook'   => __( 'Book to see them in person', 'wulf-kit' ),
				'trayKeep'   => __( 'Keep browsing', 'wulf-kit' ),
				'trayNote'   => __( 'We\'ll bring them in for your visit, usually within a few business days.', 'wulf-kit' ),
				'trayMail'   => __( 'Email me my tray', 'wulf-kit' ),
				'mailSub'    => __( 'Photos and links to every piece, in your inbox.', 'wulf-kit' ),
				'mailEmail'  => __( 'Your email', 'wulf-kit' ),
				'mailSend'   => __( 'Send', 'wulf-kit' ),
				/* translators: %s: the visitor's email address. */
				'mailSent'   => __( 'Sent to %s. Check your inbox.', 'wulf-kit' ),
				'remove'     => __( 'Remove', 'wulf-kit' ),
				'close'      => __( 'Close', 'wulf-kit' ),
				'searchBtn'  => __( 'Search', 'wulf-kit' ),
				'pieces'     => __( 'Your tray · %d piece', 'wulf-kit' ),
				'piecesN'    => __( 'Your tray · %d pieces', 'wulf-kit' ),
				'onTray'     => __( 'On your tray', 'wulf-kit' ),
				'addTray'    => __( 'Add to my tray', 'wulf-kit' ),
				// Saving into OM Catalog's list.
				'savedOne'   => __( 'Your saved designs · %d design', 'wulf-kit' ),
				'savedMany'  => __( 'Your saved designs · %d designs', 'wulf-kit' ),
				/* translators: %s: design name. */
				'saveOne'    => __( 'Save %s', 'wulf-kit' ),
				/* translators: %s: design name. */
				'unsaveOne'  => __( 'Remove %s from saved', 'wulf-kit' ),
				'savedIt'    => __( 'Saved', 'wulf-kit' ),
				/* translators: %s: style number. */
				'styleN'     => __( 'style %s', 'wulf-kit' ),
				'sending'    => __( 'Sending…', 'wulf-kit' ),
				'error'      => __( 'Sorry, that didn\'t send. Please call us instead.', 'wulf-kit' ),
				'badEmail'   => __( 'Please enter a valid email address.', 'wulf-kit' ),
				'subscribed' => __( 'Subscribed', 'wulf-kit' ),
				'bkEyebrow'  => __( 'Free consultation', 'wulf-kit' ),
				'bkStep'     => __( 'Step %1$d of %2$d', 'wulf-kit' ),
				'bkQ1'       => __( 'What would you like to talk about?', 'wulf-kit' ),
				'bkQ1s'      => __( 'Choose any. Not sure yet? Just continue.', 'wulf-kit' ),
				'bkQ2'       => __( 'When suits you?', 'wulf-kit' ),
				'bkQ2s'      => __( 'Pick a day. We\'ll confirm the exact time with you.', 'wulf-kit' ),
				'bkQ3'       => __( 'Where can we reach you?', 'wulf-kit' ),
				'bkQ3s'      => __( 'So we can confirm your visit.', 'wulf-kit' ),
				'bkNext'     => __( 'Continue', 'wulf-kit' ),
				'bkBack'     => __( 'Back', 'wulf-kit' ),
				'bkSend'     => __( 'Request my visit', 'wulf-kit' ),
				'bkFlex'     => __( 'I\'m flexible', 'wulf-kit' ),
				'bkAny'      => __( 'Any time', 'wulf-kit' ),
				'bkMorning'  => __( 'Morning', 'wulf-kit' ),
				'bkMidday'   => __( 'Midday', 'wulf-kit' ),
				'bkAfter'    => __( 'Afternoon', 'wulf-kit' ),
				'bkTime'     => __( 'Time of day', 'wulf-kit' ),
				'bkDay'      => __( 'Day', 'wulf-kit' ),
				'bkName'     => __( 'Name', 'wulf-kit' ),
				'bkPhone'    => __( 'Mobile', 'wulf-kit' ),
				'bkEmail'    => __( 'Email', 'wulf-kit' ),
				'bkOpt'      => __( '(optional)', 'wulf-kit' ),
				'bkPref'     => __( 'Best way to reach you', 'wulf-kit' ),
				'bkCall'     => __( 'Call', 'wulf-kit' ),
				'bkText'     => __( 'Text', 'wulf-kit' ),
				'bkNeedName' => __( 'Please add your name.', 'wulf-kit' ),
				'bkNeedTel'  => __( 'Please add a 10-digit number.', 'wulf-kit' ),
				'bkNeedDay'  => __( 'Please pick a day, or "I\'m flexible".', 'wulf-kit' ),
				'bkLooking'  => __( 'You\'re asking about', 'wulf-kit' ),
				'bkYour'     => __( 'Your visit', 'wulf-kit' ),
				'hoursMore'  => __( 'See all hours', 'wulf-kit' ),
				'hide'       => __( 'Hide', 'wulf-kit' ),
				'hoursLess'  => __( 'Show today only', 'wulf-kit' ),
				'bkChange'   => __( 'Change', 'wulf-kit' ),
				'bkOrCall'   => __( 'Prefer to talk? Call %s', 'wulf-kit' ),
				'bkThanks'   => __( 'Thank you, %s.', 'wulf-kit' ),
				'bkBring'    => __( 'What to bring', 'wulf-kit' ),
				'bkCal'      => __( 'Add to my calendar', 'wulf-kit' ),
				'bkDir'      => __( 'Get directions', 'wulf-kit' ),
				'bkDone'     => __( 'Done', 'wulf-kit' ),
				'bkCalTitle' => __( 'Visit to %s (we\'ll confirm the time)', 'wulf-kit' ),
				'bkFlexDay'  => __( 'a day that suits you', 'wulf-kit' ),
				'filmParts'  => __( 'Parts of the film', 'wulf-kit' ),
				'wbHi'       => __( 'Welcome back', 'wulf-kit' ),
				/* translators: %s: name of a ring or other piece */
				'turning'    => __( '%s, turning to show every side', 'wulf-kit' ),
				'srLabel'    => __( 'Search suggestions', 'wulf-kit' ),
				'srDesigns'  => __( 'Designs', 'wulf-kit' ),
				'srShop'     => __( 'Shop', 'wulf-kit' ),
				'srPages'    => __( 'Pages', 'wulf-kit' ),
				'srBlog'     => __( 'From the blog', 'wulf-kit' ),
				'srIn'       => __( 'In', 'wulf-kit' ),
				'srPopular'  => __( 'Popular searches', 'wulf-kit' ),
				'srBrowse'   => __( 'Shop by category', 'wulf-kit' ),
				/* translators: %s: what was searched */
				'srAll'      => __( 'See all results for “%s”', 'wulf-kit' ),
				/* translators: %s: what was searched */
				'srNone'     => __( 'Nothing matches “%s”. Try a style number, a shape like oval, or one of these:', 'wulf-kit' ),
				'srWait'     => __( 'Searching…', 'wulf-kit' ),
				'srMore'     => __( 'Still gathering designs from the catalog…', 'wulf-kit' ),
				'srHint'     => __( 'Press the down arrow to browse them.', 'wulf-kit' ),
				'srNoRes'    => __( 'No results.', 'wulf-kit' ),
				'srDesign1'  => __( 'design', 'wulf-kit' ),
				'srDesignN'  => __( 'designs', 'wulf-kit' ),
				'srPage1'    => __( 'page', 'wulf-kit' ),
				'srPageN'    => __( 'pages', 'wulf-kit' ),
				'srPost1'    => __( 'blog post', 'wulf-kit' ),
				'srPostN'    => __( 'blog posts', 'wulf-kit' ),
				'wbOne'      => __( 'Your saved design', 'wulf-kit' ),
				/* translators: %d: number of saved designs (2 or more) */
				'wbMany'     => __( 'Your %d saved designs', 'wulf-kit' ),
				'wbView'     => __( 'View', 'wulf-kit' ),
				'wbBook'     => __( 'Book a viewing', 'wulf-kit' ),
			),
		);
	}

	/* ---------- Site header / footer from Elementor templates ---------- */

	private function template_on( $key ) {
		$id = (int) WK_Settings::get( $key );
		if ( ! $id || is_page_template( 'elementor_canvas' ) || 'publish' !== get_post_status( $id ) ) {
			return 0;
		}
		return $id;
	}

	public function hide_theme_parts( $show ) {
		return ( $this->template_on( 'header_tpl' ) || $this->template_on( 'footer_tpl' ) ) ? false : $show;
	}

	/** @var bool */
	private $skip = false;

	/**
	 * Hello Elementor prints "Skip to content" after wp_body_open, so after the kit's header and its whole
	 * menu. With the kit's header on, the kit prints that link first instead (site_header()).
	 */
	public function theme_skip_link( $show ) {
		if ( $show && 'hello-elementor' === get_template() && $this->template_on( 'header_tpl' ) && apply_filters( 'wk_skip_link_first', true ) ) {
			$this->skip = true;
			return false;
		}
		return $show;
	}

	public function assistant_is_home( $is ) {
		return $is || ( class_exists( 'WK_Pages' ) && WK_Pages::current_is_home() );
	}

	public function assistant_show_here( $show ) {
		return $show || ( WK_Settings::get( 'assistant_home' ) && class_exists( 'WK_Pages' ) && WK_Pages::current_is_home() );
	}

	/**
	 * OM Catalog's chat: the logo's diamond W instead of a sparkle, the business name over the chat and
	 * "Ask our jeweler" on its button. Whatever is filled in under its Settings › AI assistant still wins.
	 */
	public function assistant_brand( $brand ) {
		$brand = is_array( $brand ) ? $brand : array();
		return $brand + array(
			'mark'     => WK_Icons::svg( 'wulf' ),
			'name'     => (string) WK_Settings::get( 'name' ),
			'launcher' => __( 'Ask our jeweler', 'wulf-kit' ),
		);
	}

	/**
	 * The OM Catalog plugin follows the Elementor kit's global colours and fonts. Whatever that kit
	 * doesn't set (or still has at Elementor's starting blue and Roboto) comes from this kit instead,
	 * so product pages, the catalog's pop-ups and the "Drop a hint" page match the rest of the site.
	 * When Settings > OM Catalog uses its own colours, those stay.
	 */
	public function om_brand( $t ) {
		if ( ! is_array( $t ) || 'kit' !== ( $t['source'] ?? '' ) ) {
			return $t;
		}
		$s     = WK_Settings::all();
		$from  = (array) ( $t['elementor'] ?? array() );
		$clean = static function ( $font ) {
			return str_replace( array( '"', ';', '{', '}', '<', '>' ), '', (string) $font );
		};
		foreach ( array( 'primary' => 'c_ink', 'text' => 'c_text' ) as $key => $opt ) {
			$color = sanitize_hex_color( (string) ( $s[ $opt ] ?? '' ) );
			if ( empty( $from[ $key ] ) && $color ) {
				$t[ $key ] = $color;
			}
		}
		if ( empty( $from['heading_font'] ) && '' !== $clean( $s['font_serif'] ?? '' ) ) {
			$t['heading_font'] = '"' . $clean( $s['font_serif'] ) . '", Georgia, "Times New Roman", serif';
		}
		if ( empty( $from['body_font'] ) && '' !== $clean( $s['font_sans'] ?? '' ) ) {
			$t['body_font'] = '"' . $clean( $s['font_sans'] ) . '", system-ui, -apple-system, "Segoe UI", Arial, sans-serif';
		}
		return $t;
	}

	public function font_hints( $urls, $type ) {
		if ( 'preconnect' === $type && wp_style_is( 'wulf-kit-fonts', 'enqueued' ) ) {
			$urls[] = 'https://fonts.googleapis.com';
			$urls[] = array( 'href' => 'https://fonts.gstatic.com', 'crossorigin' );
		}
		return $urls;
	}

	/** Catalog pages without any kit section still load the kit's fonts. */
	public function om_fonts() {
		if ( wp_style_is( 'om-catalog-css', 'enqueued' ) && wp_style_is( 'wulf-kit-fonts', 'registered' ) ) {
			wp_enqueue_style( 'wulf-kit-fonts' );
		}
	}

	public function body_class( $classes ) {
		if ( $this->template_on( 'header_tpl' ) ) {
			$classes[] = 'wk-has-header';
		}
		if ( WK_Settings::get( 'actbar' ) ) {
			$classes[] = 'wk-has-actbar';
		}
		if ( WK_Settings::get( 'calm_all' ) || ( is_singular() && 'calm' === get_post_meta( get_queried_object_id(), '_wk_style', true ) ) ) {
			$classes[] = 'wk-calm';
		}
		$l = self::look( is_singular() ? (int) get_queried_object_id() : 0 );
		if ( 'day' === $l['look'] ) {
			$classes[] = 'wk-day';
		}
		if ( 'round' !== $l['corners'] ) {
			$classes[] = 'wk-' . $l['corners'];
		}
		if ( 'edge' === $l['frames'] ) {
			$classes[] = 'wk-edge';
		}
		if ( 'black' === $l['header'] ) {
			$classes[] = 'wk-hd-black';
		}
		if ( 'cut' === $l['corners'] ) {
			$size = (string) WK_Settings::get( 'cut_size' );
			if ( in_array( $size, array( 'small', 'large' ), true ) ) {
				$classes[] = 'wk-cut-' . $size[0]; // wk-cut-s or wk-cut-l; medium is the usual.
			}
		}
		return $classes;
	}

	/**
	 * A page's look (night or day) and corner shape (round, square or cut): its own choice in Elementor's
	 * page settings, else Wulf Kit › Settings (or the design set an admin is previewing). "Automatic"
	 * corners: rounded at night, square by day. Frames: how banner pictures are framed by day (the
	 * display case, or the films' case with its fine metal edge), from the site's settings or set. Header:
	 * black (by day, the header and top strip stay black) or light.
	 *
	 * @param int $id Page ID, 0 for the site settings alone.
	 * @return array look, corners, frames, header
	 */
	public static function look( $id = 0 ) {
		$ps      = $id ? get_post_meta( $id, '_elementor_page_settings', true ) : array();
		$ps      = is_array( $ps ) ? $ps : array();
		$site    = WK_Sets::site_look();
		$look    = ! empty( $ps['wk_look'] ) ? (string) $ps['wk_look'] : $site['look'];
		$look    = 'day' === $look ? 'day' : 'night';
		$corners = ! empty( $ps['wk_corners'] ) ? (string) $ps['wk_corners'] : $site['corners'];
		if ( ! in_array( $corners, array( 'round', 'square', 'cut' ), true ) ) {
			$corners = 'day' === $look ? 'square' : 'round';
		}
		if ( 'cut' === $corners && 'day' !== $look ) {
			$corners = 'square'; // Cut corners go with Daylight's cards without outlines; Night's outlines would break at the cuts.
		}
		$frames = 'day' === $look && 'edge' === ( $site['frames'] ?? '' ) ? 'edge' : 'case';
		$header = 'day' === $look && 'light' !== ( $site['header'] ?? '' ) ? 'black' : 'light';
		return array( 'look' => $look, 'corners' => $corners, 'frames' => $frames, 'header' => $header );
	}

	/**
	 * Is the page being shown (or edited) in the Daylight look? Sections designed dark then print as
	 * "designed dark, on a light background".
	 */
	public static function is_day() {
		static $day = array();
		$id = did_action( 'wp' ) ? ( is_singular() ? (int) get_queried_object_id() : 0 ) : (int) get_the_ID();
		if ( ! isset( $day[ $id ] ) ) {
			$l          = self::look( $id );
			$day[ $id ] = 'day' === $l['look'];
		}
		return $day[ $id ];
	}

	/**
	 * Does the page being shown (or edited) keep its header black? Daylight with Wulf Kit › Settings ›
	 * Header in Daylight on Black (or a design set with it being previewed). The Night look has its own.
	 */
	public static function black_header() {
		static $black = array();
		$id = did_action( 'wp' ) ? ( is_singular() ? (int) get_queried_object_id() : 0 ) : (int) get_the_ID();
		if ( ! isset( $black[ $id ] ) ) {
			$l            = self::look( $id );
			$black[ $id ] = 'black' === $l['header'];
		}
		return $black[ $id ];
	}

	/** Elementor › page settings: this page's own look and corners (the rest of the site keeps the kit's settings). */
	public function page_look_controls( $document ) {
		if ( ! $document instanceof \Elementor\Core\DocumentTypes\PageBase ) {
			return;
		}
		$document->start_controls_section( 'wk_look_section', array( 'label' => __( 'Wulf look', 'wulf-kit' ), 'tab' => \Elementor\Controls_Manager::TAB_SETTINGS ) );
		$document->add_control( 'wk_look', array(
			'label'   => __( 'Look', 'wulf-kit' ),
			'type'    => \Elementor\Controls_Manager::SELECT,
			'default' => '',
			'options' => array( '' => __( 'As in Wulf Kit settings', 'wulf-kit' ), 'night' => __( 'Night', 'wulf-kit' ), 'day' => __( 'Daylight', 'wulf-kit' ) ),
		) );
		$document->add_control( 'wk_corners', array(
			'label'       => __( 'Corners', 'wulf-kit' ),
			'type'        => \Elementor\Controls_Manager::SELECT,
			'default'     => '',
			'options'     => array( '' => __( 'As in Wulf Kit settings', 'wulf-kit' ), 'round' => __( 'Rounded', 'wulf-kit' ), 'square' => __( 'Square', 'wulf-kit' ), 'cut' => __( 'Cut, like a step-cut diamond', 'wulf-kit' ) ),
			'description' => __( 'For this page only, header and footer included. Cut corners go with the Daylight look; on a Night page they show square. Save, then reload the page to see a change.', 'wulf-kit' ),
		) );
		$document->end_controls_section();
	}

	public function site_header() {
		$id = $this->template_on( 'header_tpl' );
		if ( $id && class_exists( '\Elementor\Plugin' ) ) {
			if ( $this->skip ) {
				echo '<a class="skip-link screen-reader-text" href="' . esc_url( apply_filters( 'hello_elementor_skip_link_url', '#content' ) ) . '">' . esc_html__( 'Skip to content', 'wulf-kit' ) . '</a>';
				// Shown like "Skip to content" when it has keyboard focus; the script shows it and names it.
				echo '<button type="button" class="skip-link screen-reader-text wk-motion-top" data-wk-motion hidden>' . esc_html__( 'Pause animations', 'wulf-kit' ) . '</button>';
			}
			echo '<div class="wk-site-header">' . \Elementor\Plugin::$instance->frontend->get_builder_content_for_display( $id ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
	}

	public function site_footer() {
		$id = $this->template_on( 'footer_tpl' );
		if ( $id && class_exists( '\Elementor\Plugin' ) ) {
			echo '<div class="wk-site-footer">' . \Elementor\Plugin::$instance->frontend->get_builder_content_for_display( $id ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
	}
}
