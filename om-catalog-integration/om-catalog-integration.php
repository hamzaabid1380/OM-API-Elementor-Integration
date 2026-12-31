<?php
/**
 * Plugin Name: Overnight Mountings Catalog Integration
 * Description: Pulls live product & diamond data from the Overnight Mountings Product Catalog API and displays it on the WordPress site via shortcodes and Elementor widgets. Includes an admin settings page for credentials, pricing markup, and brand colors/fonts.
 * Version: 1.55.0
 * Author: Wulf Diamond Jewelers / Carpe Diem
 * Text Domain: om-catalog
 * Update URI: false
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // No direct access.
}

define( 'OM_CATALOG_VERSION', '1.55.0' );
// The last version that changed how catalog data is tidied as it arrives. Raising it fetches saved data again once.
define( 'OM_CATALOG_DATA_VERSION', '1.51.1' );
define( 'OM_CATALOG_DIR', plugin_dir_path( __FILE__ ) );
define( 'OM_CATALOG_URL', plugin_dir_url( __FILE__ ) );

require_once OM_CATALOG_DIR . 'includes/functions-pricing.php';
require_once OM_CATALOG_DIR . 'includes/class-om-api-client.php';
require_once OM_CATALOG_DIR . 'includes/class-om-settings.php';
require_once OM_CATALOG_DIR . 'includes/class-om-rewrites.php';
require_once OM_CATALOG_DIR . 'includes/class-om-seo.php';
require_once OM_CATALOG_DIR . 'includes/class-om-shortcodes.php';
require_once OM_CATALOG_DIR . 'includes/class-om-ajax.php';
require_once OM_CATALOG_DIR . 'includes/functions-product-render.php';
require_once OM_CATALOG_DIR . 'includes/functions-elementor.php';
require_once OM_CATALOG_DIR . 'includes/class-om-search.php';
require_once OM_CATALOG_DIR . 'includes/class-om-engage.php';
require_once OM_CATALOG_DIR . 'includes/class-om-saved.php';
require_once OM_CATALOG_DIR . 'includes/class-om-hint.php';
require_once OM_CATALOG_DIR . 'includes/class-om-assistant.php';
require_once OM_CATALOG_DIR . 'includes/class-om-emails.php';
require_once OM_CATALOG_DIR . 'includes/class-om-mail-watch.php';
require_once OM_CATALOG_DIR . 'includes/class-om-crm.php';
require_once OM_CATALOG_DIR . 'includes/class-om-booking.php';
require_once OM_CATALOG_DIR . 'includes/class-om-inquiry.php';
require_once OM_CATALOG_DIR . 'includes/class-om-diamonds.php';
require_once OM_CATALOG_DIR . 'includes/class-om-diamond-guide.php';
require_once OM_CATALOG_DIR . 'includes/class-om-ring-builder.php';
require_once OM_CATALOG_DIR . 'includes/class-om-related.php';
require_once OM_CATALOG_DIR . 'includes/class-om-reels.php';
require_once OM_CATALOG_DIR . 'includes/class-om-stats.php';
require_once OM_CATALOG_DIR . 'includes/class-om-insights.php';
require_once OM_CATALOG_DIR . 'includes/class-om-warmer.php';
require_once OM_CATALOG_DIR . 'includes/class-om-prices.php';
require_once OM_CATALOG_DIR . 'includes/class-om-elementor-widgets.php';
require_once OM_CATALOG_DIR . 'includes/class-om-crawl-guard.php';

// Crawlers and the catalog's endless addresses: checked first thing on every request.
OM_Crawl_Guard::init();

/**
 * Boot the plugin.
 */
function om_catalog_init() {
	load_plugin_textdomain( 'om-catalog', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );

	// After an update that tidies catalog data differently, data saved by the old version is fetched again once.
	if ( get_option( 'om_catalog_data_version' ) !== OM_CATALOG_DATA_VERSION ) {
		update_option( 'om_catalog_data_version', OM_CATALOG_DATA_VERSION, false );
		OM_API_Client::clear_all_caches();
	}

	OM_Settings::instance();
	om_watch_price_settings();
	OM_Rewrites::instance();
	OM_SEO::init();
	OM_Shortcodes::instance();
	OM_Ajax::instance();
	OM_Search::instance();
	OM_Engage::instance();
	OM_Saved::instance();
	OM_Hint::instance();
	OM_Assistant::instance();
	OM_Emails::instance();
	OM_Mail_Watch::instance();
	OM_CRM::instance();
	// 1.33: white photo backgrounds by default. Sites still on the old
	// default beige (never changed) move to white once.
	if ( '1' !== get_option( 'om_migrated_133' ) ) {
		if ( 0 === strcasecmp( (string) get_option( 'om_photo_tone', '' ), '#F3EFE8' ) ) {
			update_option( 'om_photo_tone', '#FFFFFF' );
		}
		update_option( 'om_migrated_133', '1' );
	}
	OM_Booking::instance();
	OM_Inquiry::instance();
	OM_Diamonds::instance();
	OM_Ring_Builder::instance();
	OM_Related::instance();
	OM_Reels::instance();
	OM_Stats::instance();
	OM_Insights::instance();
	if ( is_admin() ) {
		require_once OM_CATALOG_DIR . 'includes/class-om-insights-report.php';
		require_once OM_CATALOG_DIR . 'includes/class-om-insights-admin.php';
		OM_Insights_Admin::instance();
	}
	OM_Warmer::instance();
	OM_Elementor_Widgets::instance();
}
add_action( 'plugins_loaded', 'om_catalog_init' );

/**
 * Register front-end assets and enqueue them only where the catalog appears:
 * single product pages, and pages containing the shortcode or an OM Elementor
 * widget. The grid also enqueues them when it renders (in a sidebar, a theme
 * template, ...), and the Elementor widgets declare them as dependencies.
 */
function om_catalog_enqueue_assets() {
	// The SimplyBook calendar (Settings > OM Catalog > Inquiries): its loader
	// and styles, also used by the Wulf kit's booking panel. They come with
	// the catalog's own files whenever some place shows the calendar.
	$booking = OM_Booking::in_use();
	wp_register_style( 'om-booking-css', OM_CATALOG_URL . 'assets/css/om-booking.css', array(), OM_CATALOG_VERSION );
	wp_register_script( 'om-booking', OM_CATALOG_URL . 'assets/js/om-booking.js', array(), OM_CATALOG_VERSION, true );
	wp_register_style( 'om-catalog-css', OM_CATALOG_URL . 'assets/css/om-catalog.build.css', $booking ? array( 'om-booking-css' ) : array(), OM_CATALOG_VERSION );
	$tokens = om_catalog_style_tokens();
	// Our own Arapey / Inter load unless the fonts come from elsewhere: the
	// Elementor kit (Google or self-hosted, as the kit is configured) or a
	// theme plugin's om_catalog_style_tokens filter. Then this handle only
	// exists for dependencies.
	$own_fonts = 'kit' !== $tokens['source'] || 0 === stripos( ltrim( (string) $tokens['heading_font'], '"' ), 'Arapey' ) || 0 === stripos( ltrim( (string) $tokens['body_font'], '"' ), 'Inter' );
	if ( ! $own_fonts ) {
		wp_register_style( 'om-catalog-fonts', false, array(), OM_CATALOG_VERSION );
	} else {
		wp_register_style(
			'om-catalog-fonts',
			'https://fonts.googleapis.com/css?family=Arapey:400,400italic,500,600|Inter:300,400,500,600&display=swap',
			array(),
			null
		);
	}
	wp_register_script( 'om-catalog-js', OM_CATALOG_URL . 'assets/js/om-product.js', $booking ? array( 'jquery', 'om-booking' ) : array( 'jquery' ), OM_CATALOG_VERSION, true );

	wp_localize_script(
		'om-catalog-js',
		'omCatalog',
		array(
			'ajaxUrl' => admin_url( 'admin-ajax.php' ),
			'i18n'    => array(
				'gallery'   => __( 'Image gallery', 'om-catalog' ),
				'close'     => __( 'Close', 'om-catalog' ),
				'prev'      => __( 'Previous image', 'om-catalog' ),
				'next'      => __( 'Next image', 'om-catalog' ),
				'error'     => __( 'Something went wrong. Please try again.', 'om-catalog' ),
				'noMatches' => __( 'No matching designs', 'om-catalog' ),
				'seeAll'    => __( 'See all results', 'om-catalog' ),
				'style'     => __( 'Style', 'om-catalog' ),
				'quickView' => __( 'Quick view', 'om-catalog' ),
				'unmute'    => __( 'Turn sound on', 'om-catalog' ),
				'pauseVideo' => __( 'Pause the video', 'om-catalog' ),
				'playVideo'  => __( 'Play the video', 'om-catalog' ),
				'mute'      => __( 'Turn sound off', 'om-catalog' ),
				'sizeUnsure' => __( 'not sure — please help', 'om-catalog' ),
				'viewed'     => __( 'Recently viewed', 'om-catalog' ),
				'stories'    => __( 'Video stories', 'om-catalog' ),
				'storyOf'    => __( 'Story %1$s of %2$s', 'om-catalog' ),
				'pause'      => __( 'Pause', 'om-catalog' ),
				'play'       => __( 'Play', 'om-catalog' ),
				'soundOn'    => __( 'Turn sound on', 'om-catalog' ),
				'soundOff'   => __( 'Turn sound off', 'om-catalog' ),
				'prevStory'  => __( 'Previous', 'om-catalog' ),
				'nextStory'  => __( 'Next', 'om-catalog' ),
				'backTo'     => __( 'Back to %s', 'om-catalog' ),
				'backResults' => __( 'Back to results', 'om-catalog' ),
				'searchHelp' => __( 'Search suggestions', 'om-catalog' ),
				'recent'     => __( 'Recent searches', 'om-catalog' ),
				'popular'    => __( 'Popular searches', 'om-catalog' ),
				'clearRecent' => __( 'Clear', 'om-catalog' ),
				'removeSearch' => __( 'Remove', 'om-catalog' ),
				'copied'     => __( 'Copied', 'om-catalog' ),
				'zoom'       => __( 'Zoom', 'om-catalog' ),
				'zoomIn'     => __( 'Zoom in', 'om-catalog' ),
				'zoomOut'    => __( 'Zoom out', 'om-catalog' ),
				'compare'    => __( 'Compare', 'om-catalog' ),
				/* translators: %d: number of designs. */
				'compareMany' => __( '%d designs side by side', 'om-catalog' ),
				'compareOne' => __( '1 design', 'om-catalog' ),
				'compareDiff' => __( 'Highlight differences', 'om-catalog' ),
				'clearAll'   => __( 'Clear all', 'om-catalog' ),
				'prevDesign' => __( 'Previous design', 'om-catalog' ),
				'nextDesign' => __( 'Next design', 'om-catalog' ),
				/* translators: 1: position, 2: total. */
				'designOf'   => __( '%1$s of %2$s', 'om-catalog' ),
				'share'      => __( 'Share', 'om-catalog' ),
				'shareLink'  => __( 'Share link', 'om-catalog' ),
				'linkCopied' => __( 'Link copied', 'om-catalog' ),
				'undo'       => __( 'Undo', 'om-catalog' ),
				'rbWelcome'  => __( 'Welcome back — continue', 'om-catalog' ),
				'tsEyebrow'  => __( 'True size', 'om-catalog' ),
				'tsCompare'  => __( 'Compare carats', 'om-catalog' ),
				'tsTrue'     => __( 'True size', 'om-catalog' ),
				'tsZoom'     => __( 'Close-up ×3', 'om-catalog' ),
				'tsFinger'   => __( 'Ring size', 'om-catalog' ),
				'tsCheck'    => __( 'Screen check (once)', 'om-catalog' ),
				'tsCheckText' => __( 'Hold any bank card against the screen and drag the slider until the outline matches it. Sizes are then exact on this device.', 'om-catalog' ),
				'tsCheckRange' => __( 'Card outline size', 'om-catalog' ),
				'tsCheckDone' => __( 'Done — save for this device', 'om-catalog' ),
				'tsSaved'    => __( 'Saved. Sizes are exact on this screen.', 'om-catalog' ),
				/* translators: %s: ring size. */
				'tsOnFinger' => __( 'on a size %s finger', 'om-catalog' ),
				'tsTypical'  => __( 'Typical size for this carat', 'om-catalog' ),
				'tsScaleZoom' => __( 'Close-up — 3× real size', 'om-catalog' ),
				'tsScaleExact' => __( 'Real size on this screen', 'om-catalog' ),
				'tsScaleApprox' => __( 'About real size — do the screen check for exact', 'om-catalog' ),
				'tsThis'     => __( 'This one', 'om-catalog' ),
				'rbEmailBad' => __( 'Please enter a valid email address.', 'om-catalog' ),
				'filtersCleared' => __( 'Filters cleared', 'om-catalog' ),
				/* translators: %s: filter name. */
				'filterRemoved' => __( 'Removed %s', 'om-catalog' ),
				'priceNoMin'    => __( 'No minimum', 'om-catalog' ),
				'priceNoMax'    => __( 'No maximum', 'om-catalog' ),
				'compareCleared' => __( 'Compare list cleared', 'om-catalog' ),
				'compareNow' => __( 'Compare now', 'om-catalog' ),
				'compareMore' => __( 'Add one more', 'om-catalog' ),
				'compareFull' => __( 'You can compare up to 4 designs.', 'om-catalog' ),
				'compareAdded' => __( 'Added to compare', 'om-catalog' ),
				'compareRemoved' => __( 'Removed from compare', 'om-catalog' ),
				'inLine'     => __( 'in %s', 'om-catalog' ),
				'saved'      => __( 'Saved', 'om-catalog' ),
				'savedTitle' => __( 'Saved designs', 'om-catalog' ),
				'savedAdded' => __( 'Saved', 'om-catalog' ),
				'savedRemoved' => __( 'Removed from saved', 'om-catalog' ),
				'savedView'  => __( 'View saved', 'om-catalog' ),
				'savedEmpty' => __( 'Nothing saved yet. Tap the heart on any design to keep it here — it stays on this device, no account needed.', 'om-catalog' ),
				'savedShare' => __( 'Share list', 'om-catalog' ),
				'savedCompare' => __( 'Compare', 'om-catalog' ),
				'savedCompareHint' => __( 'Compare the first 4', 'om-catalog' ),
				'savedEmailMe' => __( 'Email me my list', 'om-catalog' ),
				'savedEmailIntro' => __( 'We will send the photos and links to your inbox.', 'om-catalog' ),
				'savedYourEmail' => __( 'Your email', 'om-catalog' ),
				'savedYourName' => __( 'Your name (optional)', 'om-catalog' ),
				'savedSend'  => __( 'Send', 'om-catalog' ),
				'savedClear' => __( 'Clear list', 'om-catalog' ),
				// With the Wulf kit's booking window on the site.
				'savedBook'  => __( 'Book to see them in person', 'om-catalog' ),
				'savedBookNote' => __( 'We will have them ready for your visit.', 'om-catalog' ),
				'savedCleared' => __( 'Saved list cleared', 'om-catalog' ),
				/* translators: %d: number of designs. */
				'savedShared' => __( '%d shared designs added to your saved list', 'om-catalog' ),
				'savedFull'  => __( 'Your list is full (24). Remove one to save another.', 'om-catalog' ),
				/* translators: %s: design name. */
				'savedRemove' => __( 'Remove %s', 'om-catalog' ),
				/* translators: %s: design name. */
				'saveThis'   => __( 'Save %s', 'om-catalog' ),
				/* translators: %s: design name. */
				'unsaveThis' => __( 'Remove %s from saved', 'om-catalog' ),
				'sending'    => __( 'Sending…', 'om-catalog' ),
				'aiPlaceholder' => __( 'Ask about rings, diamonds, sizes…', 'om-catalog' ),
				'aiSend'     => __( 'Send', 'om-catalog' ),
				'aiClose'    => __( 'Close chat', 'om-catalog' ),
				'aiTeam'     => __( 'Talk to our team', 'om-catalog' ),
				'aiBack'     => __( 'Back to chat', 'om-catalog' ),
				'aiThinking' => __( 'Thinking…', 'om-catalog' ),
				'aiRestart'  => __( 'New chat', 'om-catalog' ),
				'aiError'    => __( 'Sorry — that didn’t go through. Please try again.', 'om-catalog' ),
				'aiView'     => __( 'View', 'om-catalog' ),
				'aiSubtitle' => __( 'Usually replies in seconds', 'om-catalog' ),
				'aiYou'      => __( 'You', 'om-catalog' ),
				/* translators: %s: style number. */
				'styleN'     => __( 'Style %s', 'om-catalog' ),
				// Drop a hint.
				'hintEyebrow' => OM_Hint::label(),
				'hintTitle'  => __( 'Hoping someone gets the hint?', 'om-catalog' ),
				'hintSub'    => __( 'We will email them this design with your note, and a private page to see it in person.', 'om-catalog' ),
				'hintSubMany' => __( 'We will email them these designs with your note, and a private page to see them in person.', 'om-catalog' ),
				'hintFor'    => __( 'Who is it for?', 'om-catalog' ),
				'hintFromYou' => __( 'From you', 'om-catalog' ),
				'hintTheirName' => __( 'Their name', 'om-catalog' ),
				'hintTheirEmail' => __( 'Their email', 'om-catalog' ),
				'hintYourName' => __( 'Your name', 'om-catalog' ),
				'hintYourEmail' => __( 'Your email', 'om-catalog' ),
				'hintNote'   => __( 'A note', 'om-catalog' ),
				'hintOptional' => __( '(optional)', 'om-catalog' ),
				'hintNotePh' => __( 'I keep coming back to this one…', 'om-catalog' ),
				'hintIdeas'  => __( 'Note ideas', 'om-catalog' ),
				'hintSize'   => __( 'Your ring size', 'om-catalog' ),
				'hintSizeNot' => __( 'Not sure', 'om-catalog' ),
				'hintNoPrice' => __( 'Leave the prices out', 'om-catalog' ),
				'hintCopy'   => __( 'Send me a copy', 'om-catalog' ),
				'hintSend'   => __( 'Send the hint', 'om-catalog' ),
				'hintFine'   => __( 'We only use their email to send this hint.', 'om-catalog' ),
				'hintNeedNames' => __( 'Please add both names.', 'om-catalog' ),
				'hintBadTo'  => __( 'Please check their email address.', 'om-catalog' ),
				'hintBadFrom' => __( 'Please check your email address.', 'om-catalog' ),
				'hintNoLinks' => __( 'Please leave web links out of the note.', 'om-catalog' ),
				/* translators: %s: recipient's name. */
				'hintDone'   => __( 'Hint sent to %s.', 'om-catalog' ),
				/* translators: %s: recipient's name. */
				'hintDoneSub' => __( 'We have emailed %s, with a private page to see it and book a viewing.', 'om-catalog' ),
				'hintDoneCopy' => __( 'A copy is on its way to you.', 'om-catalog' ),
				'hintPreview' => __( 'See what they will see', 'om-catalog' ),
				'hintAnother' => __( 'Send another', 'om-catalog' ),
				'hintDoneBtn' => __( 'Done', 'om-catalog' ),
				/* translators: %d: number of designs. */
				'hintMore'   => __( '+%d more', 'om-catalog' ),
				/* translators: %s: gold colour, e.g. Yellow. */
				'hintGold'   => __( '%s gold', 'om-catalog' ),
				/* translators: %s: sender's name. */
				'hintFrom'   => __( 'From a hint by %s', 'om-catalog' ),
			),
			'cardHover' => (string) get_option( 'om_card_hover', 'lift' ),
			'refined'   => 'refined' === om_design(),
			'pageTransitions' => '0' !== get_option( 'om_page_transitions', '1' ),
			// True size: the screen check and "About real size" note.
			'tsCheck'         => '0' !== get_option( 'om_true_size_check', '1' ),
			// Saved designs (hearts) and "Email me my list".
			'saved'           => OM_Saved::enabled(),
			'savedEmail'      => '0' !== get_option( 'om_saved_email', '1' ),
			'savedFloat'      => '0' !== get_option( 'om_saved_float', '1' ),
			// Extra selector for the site's open menu (themes we don't detect).
			'menuSelector'    => (string) get_option( 'om_menu_selector', '' ),
			// Remember the visitor's source for CRM leads (only when a CRM is on).
			'crm'             => class_exists( 'OM_CRM' ) && 'off' !== OM_CRM::mode(),
			// Analytics events to the site's own GA4 / GTM / Meta pixel.
			'track'           => '0' !== get_option( 'om_analytics', '1' ),
			'trackMeta'       => '0' !== get_option( 'om_analytics_meta', '1' ),
			// Admins can watch the events in the browser console: ?om_debug_events=1
			'trackDebug'      => isset( $_GET['om_debug_events'] ) && current_user_can( 'manage_options' ), // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
			'currency'        => (string) apply_filters( 'om_analytics_currency', 'USD' ),
			// "Ask our jeweller" chat (false when switched off).
			'assistant'       => OM_Assistant::front_config(),
			// "Drop a hint" (false when switched off).
			'hint'            => OM_Hint::enabled() ? array(
				'sizes' => OM_Hint::sizes(),
				'chips' => OM_Hint::chips(),
				'max'   => OM_Hint::NOTE_MAX,
			) : false,
			'popular'   => om_popular_searches(),
		)
	);

	// Inline CSS variables: brand colours and fonts, from the Elementor kit
	// or the plugin's own settings (Settings > OM Catalog).
	$primary      = $tokens['primary'];
	$accent       = $tokens['accent'];
	$background   = $tokens['background'];
	$text         = $tokens['text'];
	$heading_font = $tokens['heading_font'];
	$body_font    = $tokens['body_font'];

	// The chat's icon: the shop's mark from its theme or kit, in place of the sparkle.
	$ai_mark = OM_Assistant::enabled() ? OM_Assistant::mark_css() : '';

	$css_vars = ":root{
		--om-color-primary: {$primary};
		--om-color-accent: {$accent};
		--om-color-background: {$background};
		--om-color-text: {$text};
		--om-font-heading: {$heading_font};
		--om-font-body: {$body_font};" . ( '' !== $ai_mark ? "
		--om-ai-mark: {$ai_mark};" : '' ) . "
	}";
	wp_add_inline_style( 'om-catalog-css', $css_vars . om_catalog_look_css() );

	if ( om_catalog_page_needs_assets() ) {
		wp_enqueue_style( 'om-catalog-css' );
		// The theme's Google Fonts, for pages the Elementor kit doesn't cover
		// (plugin-rendered product pages use the theme's plain header).
		wp_enqueue_style( 'om-catalog-fonts' );
		wp_enqueue_script( 'om-catalog-js' );
		// Kit mode: make sure the kit's fonts load here too (plugin-rendered
		// product pages aren't Elementor pages).
		foreach ( $tokens['kit_fonts'] as $font ) {
			\Elementor\Plugin::$instance->frontend->enqueue_font( $font );
		}
	}
}
add_action( 'wp_enqueue_scripts', 'om_catalog_enqueue_assets' );

/**
 * Brand colours and fonts for the catalog.
 *
 * "kit" (the default when Elementor is active) follows the site's Elementor
 * kit (Site Settings > Global Colors / Global Fonts), so the catalog
 * changes with the rest of the site: Primary, Accent and Text colours and
 * the Primary (headings) and Text (body) fonts. Anything the kit doesn't
 * set, or still has at Elementor's starting values (the blue #6EC1E4 and
 * Roboto of a kit nobody has styled), falls back to the plugin's own
 * values. 'elementor' says which values came from the kit, so a theme
 * plugin can fill in the rest through the om_catalog_style_tokens filter.
 *
 * @return array
 */
function om_catalog_style_tokens() {
	static $tokens = null;
	if ( null !== $tokens ) {
		return $tokens;
	}

	$clean_font = function ( $font ) {
		return str_replace( array( ';', '{', '}', '<', '>', '"' ), '', (string) $font );
	};
	$hex = function ( $color, $fallback ) {
		$color = sanitize_hex_color( (string) $color );
		return $color ? $color : $fallback;
	};

	$tokens = array(
		'source'       => 'custom',
		'primary'      => $hex( get_option( 'om_color_primary', '#00111C' ), '#00111C' ),
		'accent'       => $hex( get_option( 'om_color_accent', '#000000' ), '#000000' ),
		'background'   => $hex( get_option( 'om_color_background', '#ffffff' ), '#ffffff' ),
		'text'         => $hex( get_option( 'om_color_text', '#464646' ), '#464646' ),
		'heading_font' => $clean_font( get_option( 'om_font_heading', 'Arapey, Georgia, serif' ) ),
		'body_font'    => $clean_font( get_option( 'om_font_body', 'Inter, Helvetica, Arial, sans-serif' ) ),
		'kit_fonts'    => array(),
		'elementor'    => array(),
	);

	$source = get_option( 'om_style_source', 'kit' );
	if ( 'kit' === $source ) {
		$tokens['source'] = 'kit';
	}
	$kits = 'kit' === $source && did_action( 'elementor/loaded' ) && class_exists( '\\Elementor\\Plugin' ) ? ( \Elementor\Plugin::$instance->kits_manager ?? null ) : null;
	$kit  = $kits ? $kits->get_active_kit_for_frontend() : null;
	if ( ! $kit ) {
		/** Brand colours and fonts for the catalog (see om_catalog_style_tokens()). */
		$tokens = (array) apply_filters( 'om_catalog_style_tokens', $tokens );
		return $tokens;
	}

	$settings = (array) $kit->get_settings();
	$colors   = array();
	foreach ( (array) ( $settings['system_colors'] ?? array() ) as $item ) {
		if ( ! empty( $item['_id'] ) && ! empty( $item['color'] ) ) {
			$colors[ $item['_id'] ] = $item['color'];
		}
	}
	$fonts = array();
	foreach ( (array) ( $settings['system_typography'] ?? array() ) as $item ) {
		if ( ! empty( $item['_id'] ) && ! empty( $item['typography_font_family'] ) ) {
			$fonts[ $item['_id'] ] = $item['typography_font_family'];
		}
	}

	// Elementor's starting values are not a brand choice: keep ours for those.
	$factory = array( 'primary' => '#6EC1E4', 'secondary' => '#54595F', 'text' => '#7A7A7A', 'accent' => '#61CE70' );
	foreach ( $factory as $id => $value ) {
		if ( isset( $colors[ $id ] ) && 0 === strcasecmp( trim( (string) $colors[ $id ] ), $value ) ) {
			unset( $colors[ $id ] );
		}
	}
	foreach ( array( 'primary' => 'Roboto', 'text' => 'Roboto' ) as $id => $value ) {
		if ( isset( $fonts[ $id ] ) && 0 === strcasecmp( trim( (string) $fonts[ $id ] ), $value ) ) {
			unset( $fonts[ $id ] );
		}
	}

	foreach ( array( 'primary', 'accent', 'text' ) as $id ) {
		$color = $hex( $colors[ $id ] ?? '', '' );
		if ( '' !== $color ) {
			$tokens[ $id ]                = $color;
			$tokens['elementor'][ $id ] = true;
		}
	}
	if ( ! empty( $fonts['primary'] ) ) {
		$tokens['heading_font']              = '"' . $clean_font( $fonts['primary'] ) . '", ' . $tokens['heading_font'];
		$tokens['kit_fonts'][]               = $fonts['primary'];
		$tokens['elementor']['heading_font'] = true;
	}
	if ( ! empty( $fonts['text'] ) ) {
		$tokens['body_font']              = '"' . $clean_font( $fonts['text'] ) . '", ' . $tokens['body_font'];
		$tokens['kit_fonts'][]            = $fonts['text'];
		$tokens['elementor']['body_font'] = true;
	}
	$tokens['kit_fonts'] = array_unique( $tokens['kit_fonts'] );

	/** Brand colours and fonts for the catalog (see om_catalog_style_tokens()). */
	$tokens = (array) apply_filters( 'om_catalog_style_tokens', $tokens );
	return $tokens;
}

/**
 * Look & feel settings as CSS variables: corner radii, spacing scale and
 * phone text sizes. Empty settings keep the stylesheet's defaults.
 */
/** The site's design (Settings > Look & feel): refined, modern or classic. */
function om_design() {
	$design = (string) get_option( 'om_design', 'refined' );
	return in_array( $design, array( 'refined', 'modern', 'classic' ), true ) ? $design : 'refined';
}

/**
 * Opens or closes the "main" landmark around a catalog page's content, so screen readers can jump
 * to it (and Hello Elementor's "Skip to content" link lands on it). Off with the om_main_landmark
 * filter for a theme that already wraps the page in its own <main>.
 */
function om_main_landmark( $open = true ) {
	if ( ! apply_filters( 'om_main_landmark', true ) ) {
		return '';
	}
	if ( ! $open ) {
		return '</main>';
	}
	return '<main' . ( 'hello-elementor' === get_template() ? ' id="content"' : '' ) . ' class="om-main">';
}

/** " om-refined" when the site uses the Refined design (for rows and pop-ups). */
function om_refined_class() {
	return 'refined' === om_design() ? ' om-refined' : '';
}

function om_catalog_look_css() {
	$px = static function ( $option ) {
		$value = get_option( $option, '' );
		return '' === (string) $value ? null : max( 0, min( 60, (int) $value ) ) . 'px';
	};
	$space = array( 'compact' => '0.8', 'comfortable' => '1', 'airy' => '1.3' );
	$vars  = array(
		'--om-radius'    => $px( 'om_radius' ),
		'--om-radius-lg' => $px( 'om_radius_lg' ),
		'--om-space'     => $space[ get_option( 'om_spacing', 'comfortable' ) ] ?? '1',
	);
	$phone = array(
		'--om-m-title'      => $px( 'om_m_title' ),
		'--om-m-card-title' => $px( 'om_m_card_title' ),
		'--om-m-body'       => $px( 'om_m_body' ),
	);
	$line = static function ( $list ) {
		$out = '';
		foreach ( $list as $name => $value ) {
			if ( null !== $value ) {
				$out .= $name . ':' . $value . ';';
			}
		}
		return $out;
	};
	// Refined design tokens (widgets can override them on their own box).
	$hex    = static function ( $option, $default ) {
		$value = sanitize_hex_color( (string) get_option( $option, $default ) );
		return $value ? $value : $default;
	};
	$shapes = array( 'pill' => '999px', 'soft' => '10px', 'square' => '0px' );
	$vars  += array(
		'--om-btn-radius'  => $shapes[ get_option( 'om_button_shape', 'pill' ) ] ?? '999px',
		'--om-gold'        => $hex( 'om_color_gold', '#B8925A' ),
		'--om-gold-light'  => $hex( 'om_color_gold_light', '#F4DC9C' ),
		'--om-photo-tone'  => $hex( 'om_photo_tone', '#FFFFFF' ),
		'--om-photo-blend' => '0' === get_option( 'om_photo_blend', '1' ) ? 'normal' : 'multiply',
	);
	$css = ':root{' . $line( $vars ) . '}';
	// Smooth page transitions between listing and product pages (browsers
	// with cross-document view transitions; others navigate as usual).
	if ( '0' !== get_option( 'om_page_transitions', '1' ) ) {
		$css .= '@view-transition{navigation:auto}::view-transition-old(root),::view-transition-new(root){animation-duration:.28s}::view-transition-group(om-hero){animation-duration:.42s;animation-timing-function:cubic-bezier(.22,1,.36,1)}@media (prefers-reduced-motion:reduce){@view-transition{navigation:none}}';
	}
	if ( '' !== $line( $phone ) ) {
		$css .= '@media (max-width:600px){:root{' . $line( $phone ) . '}}';
	}
	return $css;
}

/**
 * Popular searches: the admin's list, topped up (when enabled) with what
 * visitors search most.
 *
 * @param int $limit At most this many (0: the admin's whole list).
 * @return string[]
 */
function om_popular_searches( $limit = 8 ) {
	$list = array_values( array_filter( array_map( 'trim', explode( ',', (string) get_option( 'om_popular_searches', '' ) ) ), 'strlen' ) );
	if ( count( $list ) < 8 && '0' !== get_option( 'om_track_searches', '1' ) ) {
		$counts = get_option( 'om_search_counts', array() );
		if ( is_array( $counts ) ) {
			arsort( $counts );
			foreach ( $counts as $query => $n ) {
				if ( $n >= 3 && ! in_array( mb_strtolower( $query ), array_map( 'mb_strtolower', $list ), true ) ) {
					$list[] = mb_strtoupper( mb_substr( (string) $query, 0, 1 ) ) . mb_substr( (string) $query, 1 );
				}
				if ( count( $list ) >= 8 ) {
					break;
				}
			}
		}
	}
	return $limit > 0 ? array_values( array_slice( $list, 0, $limit ) ) : $list;
}

/**
 * Count a visitor search (for "popular searches"). Kept small: the 50
 * most frequent queries of 2–40 characters.
 */
function om_record_search( $query ) {
	$query = trim( mb_strtolower( preg_replace( '/\s+/', ' ', (string) $query ) ) );
	if ( class_exists( 'OM_Stats' ) && mb_strlen( $query ) >= 2 ) {
		OM_Stats::add( 'search', $query );
	}
	if ( '0' === get_option( 'om_track_searches', '1' ) || mb_strlen( $query ) < 2 || mb_strlen( $query ) > 40 ) {
		return;
	}
	$counts = get_option( 'om_search_counts', array() );
	$counts = is_array( $counts ) ? $counts : array();
	$counts[ $query ] = ( $counts[ $query ] ?? 0 ) + 1;
	if ( count( $counts ) > 50 ) {
		arsort( $counts );
		$counts = array_slice( $counts, 0, 50, true );
	}
	update_option( 'om_search_counts', $counts, false );
}

/**
 * Does the current request render catalog output?
 */
function om_catalog_page_needs_assets() {
	if ( get_query_var( 'om_style_number' ) ) {
		return true;
	}

	if ( is_singular() ) {
		$post = get_post();
		if ( $post ) {
			foreach ( array( 'om_catalog', 'om_diamonds', 'om_ring_builder', 'om_related', 'om_search', 'om_reels' ) as $tag ) {
				if ( has_shortcode( (string) $post->post_content, $tag ) ) {
					return true;
				}
			}
			// Elementor stores widget data in post meta, not post_content.
			$elementor_data = get_post_meta( $post->ID, '_elementor_data', true );
			if ( is_string( $elementor_data ) && preg_match( '/"widgetType":"om_[a-z_]+"|\[om_(catalog|diamonds|ring_builder|related|search|reels)/', $elementor_data ) ) {
				return true;
			}
		}
	}

	return false;
}

/**
 * Flush rewrite rules on activation/deactivation so /catalog/... URLs work immediately.
 */
function om_catalog_activate() {
	require_once OM_CATALOG_DIR . 'includes/class-om-rewrites.php';
	OM_Rewrites::instance()->register_rules();
	flush_rewrite_rules();
	require_once OM_CATALOG_DIR . 'includes/class-om-insights.php';
	OM_Insights::install();
}
register_activation_hook( __FILE__, 'om_catalog_activate' );

function om_catalog_deactivate() {
	OM_Warmer::unschedule();
	OM_Insights::unschedule();
	flush_rewrite_rules();
}
register_deactivation_hook( __FILE__, 'om_catalog_deactivate' );
