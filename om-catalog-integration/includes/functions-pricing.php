<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Has a retail markup been configured yet? Until it has, no price is shown
 * anywhere on the front end — the API returns wholesale prices, and showing
 * those to customers would be worse than showing none.
 */
function om_markup_is_configured() {
	$value = floatval( get_option( 'om_markup_value', 0 ) );
	return $value > 0;
}

/**
 * Text shown in place of a price until the markup is configured.
 */
function om_price_placeholder() {
	return __( 'Call for pricing', 'om-catalog' );
}

/**
 * Apply the admin-configured markup to a wholesale price from the API.
 *
 * @param float $wholesale_price
 * @return float Retail price, rounded to 2 decimals.
 */
function om_apply_markup( $wholesale_price ) {
	$type  = get_option( 'om_markup_type', 'percentage' );
	$value = floatval( get_option( 'om_markup_value', 0 ) );

	if ( 'multiplier' === $type ) {
		$multiplier = $value > 0 ? $value : 1;
		$retail     = $wholesale_price * $multiplier;
	} else {
		// Percentage on top of wholesale, e.g. 120 => wholesale * 2.2
		$retail = $wholesale_price * ( 1 + ( $value / 100 ) );
	}

	om_price_on_page();
	return round( $retail, 2 );
}

/**
 * Format a price for display, e.g. $1,234.00
 */
function om_format_price( $price ) {
	return '$' . number_format_i18n( $price, 2 );
}

/**
 * Style numbers can contain "/" (carat variants like "85121-1/2"), which
 * cannot survive as a path segment — encoded slashes (%2F) are rejected or
 * mangled by most servers. Swap them for "~" (URL-safe, never seen in OM
 * style numbers) in URLs and back on read.
 */
function om_style_slug( $style_number ) {
	return rawurlencode( str_replace( '/', '~', (string) $style_number ) );
}

function om_style_from_slug( $slug ) {
	return str_replace( '~', '/', (string) $slug );
}

/**
 * Canonical URL of a product page.
 */
function om_product_url( $product_line, $style_number ) {
	return home_url( '/catalog/' . $product_line . '/' . om_style_slug( $style_number ) . '/' );
}

/**
 * Resolve an entry of a product's images[] array to a URL. Handles both a
 * plain URL string and an object shape ({url: ...} / {image_url: ...} /
 * {src: ...}), so a change in the API's image representation degrades to an
 * empty string instead of printing "Array".
 *
 * @param string|array $image
 * @return string URL or ''.
 */
function om_image_url( $image ) {
	if ( is_string( $image ) ) {
		return $image;
	}
	if ( is_array( $image ) ) {
		foreach ( array( 'url', 'image_url', 'src', 'href' ) as $key ) {
			if ( ! empty( $image[ $key ] ) && is_string( $image[ $key ] ) ) {
				return $image[ $key ];
			}
		}
	}
	return '';
}

/**
 * True when $error means Overnight Mountings couldn't answer just now (busy, down, a pause after
 * "too many requests", this request out of time, sign-in failing), as opposed to a real "no such
 * design" (none found, or OM's own 400, 404 or 410).
 *
 * @param mixed $error
 * @return bool
 */
function om_is_outage( $error ) {
	if ( ! is_wp_error( $error ) || 'om_not_found' === $error->get_error_code() ) {
		return false;
	}
	$data = $error->get_error_data();
	$code = is_array( $data ) && isset( $data['status'] ) ? (int) $data['status'] : 0;
	return ! in_array( $code, array( 400, 404, 410 ), true );
}

/**
 * Keeps the page being built out of page caches (LiteSpeed's, and any that honor DONOTCACHEPAGE
 * or no-cache headers), so a page made while the catalog couldn't answer isn't kept and shown
 * again for an hour: the next visit builds it afresh.
 *
 * @param string $why Shown in LiteSpeed's debug log.
 */
function om_no_page_cache( $why = 'OM catalog unavailable' ) {
	if ( ! defined( 'DONOTCACHEPAGE' ) ) {
		define( 'DONOTCACHEPAGE', true );
	}
	do_action( 'litespeed_control_set_nocache', $why );
	if ( ! headers_sent() ) {
		nocache_headers();
	}
}

/**
 * Lets page caches keep the page being built for at most $seconds (LiteSpeed's), for a page that
 * is whole but lacks something the catalog didn't send just now (a price, a row of similar
 * designs): it is tried again soon, without every visit asking Overnight Mountings again.
 *
 * @param int $seconds
 */
function om_short_page_cache( $seconds = 300 ) {
	om_cap_page_cache( $seconds );
}

/**
 * Lets page caches keep the page being built for at most $seconds. The shortest time asked for while
 * the page is built wins (a page missing a price: 5 minutes, over a page with prices: 12 hours), and
 * a time longer than the site's own cache setting is never asked for: this only shortens.
 *
 * LiteSpeed is the cache this speaks to (others ignore it); its own default keeps a page a week.
 *
 * @param int $seconds
 */
function om_cap_page_cache( $seconds ) {
	static $asked = 0;
	$seconds = max( 60, (int) $seconds );
	if ( $asked && $asked <= $seconds ) {
		return;
	}
	// The site's own time for this page (LiteSpeed's setting; 0 or not a number when unknown).
	$own = apply_filters( 'litespeed_conf', function_exists( 'is_front_page' ) && is_front_page() ? 'cache-ttl_frontpage' : 'cache-ttl_pub' );
	if ( is_numeric( $own ) && (int) $own > 0 && (int) $own <= $seconds ) {
		return;
	}
	$asked = $seconds;
	do_action( 'litespeed_control_set_ttl', $seconds, 'OM catalog prices' );
}

/**
 * A page that shows a catalog price is kept in page caches for at most 12 hours, as long as the
 * catalog keeps a piece's price: the first price a visitor sees is then never more than about a day
 * old, and matches the one they get when they pick another metal (that one is always fresh).
 * Only pages being built for a visitor: not the admin area, background requests or emails.
 */
function om_price_on_page() {
	if ( is_admin() || wp_doing_ajax() || wp_doing_cron() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
		return;
	}
	om_cap_page_cache( (int) apply_filters( 'om_price_page_cache_seconds', 12 * HOUR_IN_SECONDS ) );
}

/**
 * When the markup or the no-price wording changes, every cached page shows the old prices or wording
 * until it expires: empty the page cache at once (LiteSpeed's; other caches listen for their own).
 */
function om_watch_price_settings() {
	$options = array( 'om_markup_type', 'om_markup_value', 'om_diamond_markup_type', 'om_diamond_markup_value', 'om_price_placeholder', 'om_price_link' );
	foreach ( $options as $option ) {
		add_action( 'update_option_' . $option, 'om_price_setting_changed', 10, 2 );
		add_action( 'add_option_' . $option, 'om_purge_page_caches', 10, 0 );
	}
}

/** A price setting was saved: empty the page cache only when its value really changed ("3" and 3.0 are the same). */
function om_price_setting_changed( $old, $new ) {
	if ( is_scalar( $old ) && is_scalar( $new ) && (string) $old === (string) $new ) {
		return;
	}
	om_purge_page_caches();
}

/**
 * Empties the site's page cache (LiteSpeed), once per request however many settings changed.
 *
 * @param string $why Shown in LiteSpeed's log.
 */
function om_purge_page_caches( $why = 'OM catalog price settings changed' ) {
	static $done = false;
	if ( $done ) {
		return;
	}
	$done = true;
	do_action( 'litespeed_purge_all', is_string( $why ) && '' !== $why ? $why : 'OM catalog price settings changed' );
}

/**
 * What a visitor sees when the catalog can't load. Admins get the real
 * reason (missing credentials, an API error message) so they can fix it;
 * visitors get a calm, generic message instead of setup details.
 *
 * @param WP_Error $error
 * @return string
 */
function om_public_error_message( $error ) {
	if ( om_is_outage( $error ) ) {
		// The page shows this in place of catalog content: no page cache keeps it.
		om_no_page_cache( 'OM catalog unavailable: ' . $error->get_error_code() );
	}
	if ( is_wp_error( $error ) && current_user_can( 'manage_options' ) ) {
		/* translators: %s: error message from the plugin or the Overnight Mountings API. */
		return sprintf( __( 'Catalog error (only admins see this): %s', 'om-catalog' ), $error->get_error_message() );
	}
	return __( 'Our catalog is temporarily unavailable. Please check back shortly.', 'om-catalog' );
}

/**
 * Loose diamonds can carry their own markup (Settings > OM Catalog >
 * Diamond markup); when none is set they use the jewelry markup.
 */
function om_diamond_markup_multiplier() {
	$value = floatval( get_option( 'om_diamond_markup_value', 0 ) );
	$type  = get_option( 'om_diamond_markup_type', 'multiplier' );
	if ( $value <= 0 ) {
		$value = floatval( get_option( 'om_markup_value', 0 ) );
		$type  = get_option( 'om_markup_type', 'percentage' );
	}
	if ( $value <= 0 ) {
		return 0.0;
	}
	return 'multiplier' === $type ? $value : 1 + ( $value / 100 );
}

/** Retail price of a loose diamond, or null when no markup is configured. */
function om_diamond_retail( $wholesale ) {
	$m = om_diamond_markup_multiplier();
	if ( $m > 0 ) {
		om_price_on_page();
	}
	return $m > 0 ? round( floatval( $wholesale ) * $m, 2 ) : null;
}

/**
 * The multiplier the jewelry markup applies (e.g. 120% => 2.2). Used to
 * turn a visitor's retail price range back into the API's terms.
 */
function om_markup_multiplier() {
	$value = floatval( get_option( 'om_markup_value', 0 ) );
	if ( $value <= 0 ) {
		return 0.0;
	}
	return 'multiplier' === get_option( 'om_markup_type', 'percentage' ) ? $value : 1 + ( $value / 100 );
}

/** Format a whole-dollar price for compact spots (cards, tables): $1,188. */
function om_format_price_short( $price ) {
	return '$' . number_format_i18n( round( (float) $price ) );
}

/**
 * The ring builder page: the one chosen in Settings > OM Catalog > Ring
 * builder or, when none is chosen (or the chosen page isn't published, as
 * on a rebuilt or copied site), a published page holding the OM Ring
 * Builder widget or [om_ring_builder]. 0 when there is none or the
 * builder is turned off (-1 in Settings).
 */
function om_builder_page_id() {
	$chosen = (int) get_option( 'om_builder_page', 0 );
	if ( $chosen < 0 ) {
		return 0;
	}
	if ( $chosen && 'publish' === get_post_status( $chosen ) ) {
		return $chosen;
	}
	$found = get_transient( 'om_builder_page_found' );
	if ( false === $found ) {
		$found = om_find_builder_page();
		set_transient( 'om_builder_page_found', $found, DAY_IN_SECONDS );
	}
	$found = (int) $found;
	return $found && 'publish' === get_post_status( $found ) ? $found : 0;
}

/**
 * A published page with the ring builder on it (one at /ring-builder/
 * first, then the most recently edited), or 0.
 */
function om_find_builder_page() {
	global $wpdb;
	$shortcode = '%' . $wpdb->esc_like( '[om_ring_builder' ) . '%';
	// phpcs:disable WordPress.DB.DirectDatabaseQuery -- a one-off lookup, cached in a transient.
	$id = (int) $wpdb->get_var(
		$wpdb->prepare(
			"SELECT p.ID FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = '_elementor_data'
			WHERE p.post_type = 'page' AND p.post_status = 'publish' AND ( m.meta_value LIKE %s OR m.meta_value LIKE %s )
			ORDER BY ( p.post_name = %s ) DESC, p.post_modified DESC LIMIT 1",
			'%' . $wpdb->esc_like( '"widgetType":"om_builder_widget"' ) . '%',
			$shortcode,
			'ring-builder'
		)
	);
	if ( ! $id ) {
		$id = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT ID FROM {$wpdb->posts} WHERE post_type = 'page' AND post_status = 'publish' AND post_content LIKE %s
				ORDER BY ( post_name = %s ) DESC, post_modified DESC LIMIT 1",
				$shortcode,
				'ring-builder'
			)
		);
	}
	// phpcs:enable
	return $id;
}

/**
 * URL of the ring builder page with builder state merged in, or '' when
 * there is no builder page (see om_builder_page_id()).
 *
 * @param array $state rb_setting, rb_metal, rb_color, rb_diamond, rb_start ...
 */
function om_builder_url( $state = array() ) {
	$page_id = om_builder_page_id();
	if ( ! $page_id ) {
		return '';
	}
	$args = array();
	foreach ( $state as $key => $value ) {
		if ( '' !== (string) $value ) {
			$args[ $key ] = rawurlencode( (string) $value );
		}
	}
	return add_query_arg( $args, get_permalink( $page_id ) );
}

/** Product lines whose products can be chosen as ring-builder settings. */
function om_builder_lines() {
	$lines = array_filter( array_map( 'sanitize_title', explode( ',', (string) get_option( 'om_builder_lines', 'engagement-rings' ) ) ) );
	return $lines ? $lines : array( 'engagement-rings' );
}

/**
 * Badges for a listing card: the admin's own labels by style number
 * ("85121-2: Best seller", one per line) and an automatic "New" for
 * designs Overnight Mountings added in the last N days, when the product
 * carries a creation date.
 *
 * @return string[] Badge labels.
 */
function om_card_badges( $product, $rules = '', $new_days = 0, $show_shape = false ) {
	$badges = array();
	$style  = strtoupper( (string) ( $product['style_number'] ?? '' ) );
	foreach ( preg_split( '/\r\n|\r|\n|;/', (string) $rules ) as $line ) {
		$parts = explode( ':', $line, 2 );
		if ( 2 === count( $parts ) && strtoupper( trim( $parts[0] ) ) === $style && '' !== trim( $parts[1] ) ) {
			$badges[] = trim( $parts[1] );
		}
	}
	if ( (int) $new_days > 0 ) {
		foreach ( array( 'created_at', 'createdAt', 'date_created', 'created', 'new_date' ) as $key ) {
			if ( ! empty( $product[ $key ] ) && is_string( $product[ $key ] ) ) {
				$time = strtotime( $product[ $key ] );
				if ( $time && time() - $time < (int) $new_days * DAY_IN_SECONDS ) {
					$badges[] = __( 'New', 'om-catalog' );
				}
				break;
			}
		}
	}
	// Centre-stone shape, from the single-stone line of the breakdown.
	if ( $show_shape ) {
		foreach ( (array) ( $product['stone_breakdown'] ?? array() ) as $stone ) {
			if ( ! empty( $stone['shape'] ) && 1 === (int) ( $stone['quantity'] ?? 0 ) ) {
				$badges[] = (string) $stone['shape'];
				break;
			}
		}
	}
	return array_slice( array_unique( $badges ), 0, 3 );
}

/** Make a site-relative URL ("/rings/?a=b") absolute. */
function om_absolute_url( $url ) {
	$url = (string) $url;
	if ( '' === $url || preg_match( '#^https?://#i', $url ) ) {
		return $url;
	}
	$home = wp_parse_url( home_url( '/' ) );
	return ( $home['scheme'] ?? 'https' ) . '://' . ( $home['host'] ?? '' ) . ( isset( $home['port'] ) ? ':' . $home['port'] : '' ) . '/' . ltrim( $url, '/' );
}
