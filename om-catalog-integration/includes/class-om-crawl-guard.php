<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Keeps crawlers out of the catalog's endless addresses.
 *
 * Ring builder designs (?rb_setting=…&rb_diamond=…), diamond filters (?od_…) and catalog filter
 * combinations (two or more om_ choices) have an address for every combination: hundreds of
 * thousands of them, none cached, each a full page that asks Overnight Mountings live. In
 * November 2026 a crawler spread over thousands of addresses (one request each, posing as an
 * ordinary browser) sent the live site about 13 ring builder designs a second, far more than its
 * PHP workers could build, so pages everywhere timed out (504).
 *
 * - These addresses are "noindex, nofollow" (X-Robots-Tag), and robots.txt asks crawlers to leave
 *   them alone (ClaudeBot, GPTBot, Bingbot and Google obey it).
 * - A visit to one without any cookie from this site gets a tiny page instead of the full one: its
 *   script sets a cookie and reloads, so a person (opening a shared design, say) sees the design a
 *   moment later, while a crawler that doesn't run scripts costs almost nothing and finds no links
 *   to follow. Visitors who've been on the site carry the cookie already (the catalog's script sets
 *   it). Filter "om_crawl_guard" (false) turns the small page off; it runs before the theme loads,
 *   so add it from a plugin or must-use plugin.
 */
class OM_Crawl_Guard {

	/** Set by the catalog's script on every page it runs on, and by the small page. */
	const COOKIE = 'om_rb';

	/** Added by the small page when the browser keeps no cookies, so those visitors get through. */
	const PASS = 'rb_go';

	public static function init() {
		// As early as possible: before the theme, the page builder and the catalog start work.
		add_action( 'plugins_loaded', array( __CLASS__, 'gate' ), 1 );
		add_filter( 'robots_txt', array( __CLASS__, 'robots_txt' ), 99, 2 );
	}

	/** An address with a ring builder design, diamond filters or two or more catalog choices. */
	public static function endless( $params ) {
		$keys = array_map( 'strval', array_keys( (array) $params ) );
		if ( array_intersect( $keys, array_merge( OM_Ring_Builder::PARAMS, OM_Diamonds::PARAMS ) ) ) {
			return true;
		}
		$picked = 0;
		foreach ( $keys as $key ) {
			// The product line of a several-line catalog is where a list starts, not a choice in it.
			if ( 0 === strpos( $key, 'om_' ) && 'om_line' !== $key ) {
				$picked++;
			}
		}
		return $picked >= 2;
	}

	/** A visitor who has been on the site (or is signed in). */
	private static function known_visitor() {
		foreach ( array_keys( $_COOKIE ) as $name ) {
			if ( preg_match( '/^(om_|wk_|wordpress|wp-|wp_|comment_author)/', (string) $name ) ) {
				return true;
			}
		}
		return false;
	}

	/** A page view (not the admin, AJAX, REST, cron or a preview) with such an address. */
	private static function applies() {
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( (string) $_SERVER['REQUEST_METHOD'] ) : 'GET';
		if ( empty( $_GET ) || ! in_array( $method, array( 'GET', 'HEAD' ), true ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only the names are read.
			return false;
		}
		if ( is_admin() || wp_doing_ajax() || wp_doing_cron() || ( defined( 'WP_CLI' ) && WP_CLI ) || ( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST ) ) {
			return false;
		}
		$path = (string) wp_parse_url( (string) ( $_SERVER['REQUEST_URI'] ?? '' ), PHP_URL_PATH ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- only matched.
		if ( preg_match( '#/(wp-json|wp-admin)/|/(wp-login|wp-cron|xmlrpc)\.php#', $path ) ) {
			return false;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only the names are read.
		if ( isset( $_GET['rest_route'] ) || isset( $_GET['elementor-preview'] ) || isset( $_GET['preview'] ) ) {
			return false;
		}
		return self::endless( $_GET ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only the names are read.
	}

	public static function gate() {
		if ( ! self::applies() ) {
			return;
		}
		if ( ! headers_sent() ) {
			header( 'X-Robots-Tag: noindex, nofollow', false );
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- a marker, not form data.
		if ( isset( $_GET[ self::PASS ] ) ) {
			// Let it through, and keep the marker out of every link built from this address.
			unset( $_GET[ self::PASS ], $_REQUEST[ self::PASS ] );
			$_SERVER['REQUEST_URI']  = remove_query_arg( self::PASS, (string) ( $_SERVER['REQUEST_URI'] ?? '' ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- rebuilt from itself.
			$_SERVER['QUERY_STRING'] = (string) wp_parse_url( $_SERVER['REQUEST_URI'], PHP_URL_QUERY );
			return;
		}
		// phpcs:enable
		if ( self::known_visitor() || ! apply_filters( 'om_crawl_guard', true ) ) {
			return;
		}
		nocache_headers();
		status_header( 200 );
		header( 'Content-Type: text/html; charset=utf-8' );
		echo self::page(); // phpcs:ignore WordPress.Security.EscapeOutput -- built escaped.
		exit;
	}

	/**
	 * The small page: sets the cookie and reloads (no links for crawlers to follow). It is made
	 * before WordPress loads translations, so its two lines are plain text; filter
	 * "om_crawl_guard_text" (from a plugin, not the theme, which loads later) changes them.
	 */
	private static function page() {
		$text  = (array) apply_filters( 'om_crawl_guard_text', array( 'title' => 'Opening your design…', 'no_js' => 'Please turn on JavaScript to see this design.' ) );
		$lang  = esc_attr( str_replace( '_', '-', (string) get_locale() ) );
		$title = esc_html( (string) ( $text['title'] ?? '' ) );
		$no_js = esc_html( (string) ( $text['no_js'] ?? '' ) );
		$js    = "(function(){var u=location.href,k='om_rb_tried',t=false;"
			// The marker goes before any #part, where the server sees it.
			. "function go(){var h=u.indexOf('#'),b=h>-1?u.slice(0,h):u;location.replace(b+(b.indexOf('?')>-1?'&':'?')+'" . self::PASS . "=1'+(h>-1?u.slice(h):''));}"
			. "try{document.cookie='" . self::COOKIE . "=1; path=/; max-age=31536000; SameSite=Lax'+(location.protocol==='https:'?'; Secure':'');}catch(e){}"
			// Shown again for the same address in this tab (a cache kept this page): go straight through.
			. "try{t=sessionStorage.getItem(k)===u;sessionStorage.setItem(k,u);"
			// Where the visitor came from (the reload would report this site instead): Insights and the CRM read it.
			. "if(!t){sessionStorage.setItem('om_rb_ref',JSON.stringify({r:document.referrer||'',t:Date.now()}));}}catch(e){}"
			. "if(t||!navigator.cookieEnabled||document.cookie.indexOf('" . self::COOKIE . "=1')<0){go();}else{location.replace(u);}})();";
		return '<!doctype html><html lang="' . $lang . '"><head><meta charset="utf-8"><meta name="robots" content="noindex, nofollow"><meta name="viewport" content="width=device-width, initial-scale=1"><title>' . $title . '</title></head>'
			. '<body style="margin:0;padding:48px 20px;font:16px/1.5 system-ui,-apple-system,Segoe UI,sans-serif;color:#00111C;text-align:center">'
			. '<p>' . $title . '</p><noscript><p>' . $no_js . '</p></noscript>'
			. '<script>' . $js . '</script></body></html>';
	}

	/**
	 * robots.txt (the one WordPress makes): ask crawlers not to walk ring builder designs, diamond
	 * filters and filter combinations. Plain catalog pages, single filters and products stay open.
	 * Filter "om_crawl_guard_robots" changes the lines (an empty list adds none).
	 */
	public static function robots_txt( $output, $public ) {
		if ( ! $public ) {
			return $output;
		}
		$rules = (array) apply_filters(
			'om_crawl_guard_robots',
			array(
				'Disallow: /*?*rb_',
				'Disallow: /*?rb=',
				'Disallow: /*&rb=',
				'Disallow: /*?*od_',
				'Disallow: /*?*om_*&om_',
			)
		);
		if ( ! $rules ) {
			return $output;
		}
		return rtrim( (string) $output ) . "\n\n# OM Catalog: ring builder designs, diamond filters and filter combinations (an address for every combination)\nUser-agent: *\n" . implode( "\n", array_map( 'trim', $rules ) ) . "\n";
	}
}
