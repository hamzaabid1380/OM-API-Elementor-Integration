<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Handles authentication and all requests to the Overnight Mountings
 * Product Catalog API. Credentials come from the admin settings page,
 * never hard-coded.
 */
class OM_API_Client {

	const AUTH_URL = 'https://auth.overnightmountings.com/oauth/token';
	const API_BASE = 'https://api.overnightmountings.com/api/v1/';
	const TOKEN_TRANSIENT = 'om_catalog_access_token';
	const AUTH_FAIL_TRANSIENT = 'om_catalog_auth_failed';
	const LINES_TRANSIENT = 'om_catalog_product_lines';

	/**
	 * Quotes are a snapshot of a daily metal-market price, so identical
	 * configurations are reused for a few minutes. This keeps repeated
	 * dropdown changes (and anyone hammering the public quote endpoint)
	 * from turning into one OM API call each.
	 */
	const QUOTE_CACHE_SECONDS = 300;

	/**
	 * Last good answers, kept a week and served when OM's API can't be
	 * reached (sign-in failing, an outage), so the catalog stays up.
	 * Prices (quotations) and diamonds are never served from it.
	 */
	const BACKUP_PREFIX  = 'om_bak_';
	const BACKUP_SECONDS = 7 * DAY_IN_SECONDS;

	/** Health of the connection: last success, last problem (option). */
	const STATUS_OPTION = 'om_api_status';

	/**
	 * Time limits. Hosts stop a request that runs too long (WP Engine after 60 seconds, with a
	 * "504" error) and every waiting request holds one of the server's few PHP workers, so:
	 * one call waits at most CALL_TIMEOUT seconds, one page or request waits on Overnight
	 * Mountings at most REQUEST_BUDGET seconds in all (counted from its first call; jobs set
	 * their own with set_time_budget()), and once OM doesn't answer, no calls are made for
	 * PAUSE_SECONDS: pages use the last saved copy straight away instead of each waiting again.
	 */
	const CALL_TIMEOUT    = 15;
	const REQUEST_BUDGET  = 20;
	const PAUSE_SECONDS   = 120;
	const PAUSE_TRANSIENT = 'om_api_pause';
	/** "Too many requests" waits this long unless OM says how long (its Retry-After header); OM asks for a minute. */
	const BUSY_SECONDS = 60;
	/** When OM's pricing is down, price lookups alone wait this long; products and lists go on. */
	const PRICE_PAUSE_SECONDS   = 60;
	const PRICE_PAUSE_TRANSIENT = 'om_api_pause_prices';
	/** A piece OM's pricing can't answer for (a 5xx for that piece alone) is left alone this long. */
	const PIECE_PAUSE_SECONDS = 600;
	/** Pieces whose pricing failed lately (line|style => at, until, code, message). */
	const PRICE_FAILS_OPTION = 'om_api_price_fails';
	/**
	 * This many different pieces failing within PRICE_OUTAGE_WINDOW seconds, with no price going
	 * through in between, means OM's pricing is down.
	 */
	const PRICE_OUTAGE_PIECES = 3;
	const PRICE_OUTAGE_WINDOW = 120;
	/** When a price lookup last went through: OM's pricing is up. */
	const PRICE_OK_TRANSIENT = 'om_api_price_ok';
	/** A combination OM can't make is answered from memory this long instead of asked again. */
	const REJECTED_QUOTE_SECONDS = 600;
	/** The last combination OM couldn't make (not a connection problem), for the connection report. */
	const REJECTED_OPTION = 'om_api_rejected';

	/** When this request stops waiting on OM (microtime; 0 = from its first call). */
	private static $deadline = 0.0;

	/** Calls to Overnight Mountings per minute, the last hour (see calls()). */
	const CALLS_OPTION = 'om_api_calls';

	/** This request's calls to Overnight Mountings, written once when it ends (null until the first). */
	private static $made = null;

	/**
	 * Forget the cached token and any cached auth failure. Called when the
	 * credentials are saved, so new credentials take effect immediately.
	 */
	public static function clear_auth_cache() {
		delete_transient( self::TOKEN_TRANSIENT );
		delete_transient( self::AUTH_FAIL_TRANSIENT );
		self::resume();
	}

	/**
	 * How long this request (or the job running in it) may wait on Overnight Mountings in all,
	 * from now. Calls past it are skipped: listings use their saved copy, prices wait for the
	 * next visit.
	 */
	public static function set_time_budget( $seconds ) {
		self::$deadline = microtime( true ) + max( 1.0, (float) $seconds );
	}

	/** Seconds this request may still wait on Overnight Mountings. */
	public static function time_left() {
		if ( ! self::$deadline ) {
			self::$deadline = microtime( true ) + max( 1.0, (float) apply_filters( 'om_api_time_budget', self::REQUEST_BUDGET ) );
		}
		return self::$deadline - microtime( true );
	}

	/** Overnight Mountings didn't answer a moment ago: no calls until the pause ends. */
	public static function paused() {
		return false !== get_transient( self::PAUSE_TRANSIENT );
	}

	/** Calls may go out again (Test connection, new credentials). */
	public static function resume() {
		delete_transient( self::PAUSE_TRANSIENT );
	}

	private static function pause( $why, $seconds = self::PAUSE_SECONDS ) {
		set_transient( self::PAUSE_TRANSIENT, mb_substr( (string) $why, 0, 200 ), max( 30, min( 300, (int) $seconds ) ) );
	}

	/** Price lookups wait a while (OM's pricing is down); products and lists go on. */
	private static function pause_prices( $why, $seconds = self::PRICE_PAUSE_SECONDS ) {
		set_transient( self::PRICE_PAUSE_TRANSIENT, mb_substr( (string) $why, 0, 200 ), max( 30, min( 300, (int) $seconds ) ) );
	}

	/**
	 * A price lookup OM's pricing couldn't answer (a 5xx, after the retry its API guide asks for). It is
	 * often that one piece, again and again ("no price can be computed for 'L0368R-EM-2.75'") while
	 * other pieces price fine, so that piece alone waits PIECE_PAUSE_SECONDS. Several different
	 * pieces failing within PRICE_OUTAGE_WINDOW with no price going through in between is OM's
	 * pricing down: all price lookups wait. (Several broken pieces opened in a row, say by a crawler,
	 * aren't an outage while other prices still go through.)
	 */
	private static function price_failed( $path, $query, $code, $message ) {
		$now   = time();
		$fails = self::price_fails();
		$fails[ self::piece_key( $path, $query ) ] = array(
			'at'      => $now,
			'until'   => $now + self::PIECE_PAUSE_SECONDS,
			'code'    => (int) $code,
			'message' => mb_substr( $message, 0, 300 ),
		);
		update_option( self::PRICE_FAILS_OPTION, $fails, false );
		$since  = max( $now - self::PRICE_OUTAGE_WINDOW - 1, (int) get_transient( self::PRICE_OK_TRANSIENT ) );
		$lately = 0;
		foreach ( $fails as $fail ) {
			if ( (int) $fail['at'] > $since ) {
				$lately++;
			}
		}
		if ( $lately >= self::PRICE_OUTAGE_PIECES ) {
			self::pause_prices( sprintf( 'HTTP %d on %d pieces', $code, $lately ) );
			/* translators: 1: number of pieces, 2: Overnight Mountings' message. */
			self::note_problem( $path, sprintf( __( 'Overnight Mountings’ pricing failed for %1$d pieces within two minutes: %2$s', 'om-catalog' ), $lately, $message ), $code );
		}
	}

	/**
	 * Notes that OM's pricing is up (see price_failed()): at most every 10 seconds, but always when a
	 * piece failed since the last note, so a failure is never counted as after a later success.
	 */
	private static function price_went_through() {
		$ok    = (int) get_transient( self::PRICE_OK_TRANSIENT );
		$fresh = time() - $ok >= 10;
		if ( ! $fresh ) {
			foreach ( self::price_fails() as $fail ) {
				if ( (int) $fail['at'] >= $ok ) {
					$fresh = true;
					break;
				}
			}
		}
		if ( $fresh ) {
			set_transient( self::PRICE_OK_TRANSIENT, time(), DAY_IN_SECONDS );
		}
	}

	/** Pieces whose pricing failed and which still wait (line|style => at, until, code, message). */
	public static function price_fails() {
		$fails = get_option( self::PRICE_FAILS_OPTION, array() );
		$fails = is_array( $fails ) ? $fails : array();
		foreach ( $fails as $key => $fail ) {
			if ( ! is_array( $fail ) || (int) ( $fail['until'] ?? 0 ) <= time() ) {
				unset( $fails[ $key ] );
			}
		}
		return $fails;
	}

	/** "engagement-rings|L0368R-EM-2.75" for a price lookup. */
	private static function piece_key( $path, $query ) {
		$line = preg_replace( '#^products/([^/]+)/quotation$#', '$1', (string) $path );
		return $line . '|' . (string) ( ( (array) $query )['styleNumber'] ?? '' );
	}

	/** Price lookups are waiting (see pause_prices()). */
	public static function prices_paused() {
		return false !== get_transient( self::PRICE_PAUSE_TRANSIENT );
	}

	/** A price lookup (a quote), as opposed to a product, list or sign-in call. */
	private static function is_price_call( $path ) {
		return false !== strpos( (string) $path, 'quotation' );
	}

	/** The seconds OM asks to wait (its Retry-After header), or $default. */
	private static function retry_after( $response, $default ) {
		$after = is_wp_error( $response ) ? '' : trim( (string) wp_remote_retrieve_header( $response, 'retry-after' ) );
		if ( '' !== $after && ctype_digit( $after ) ) {
			return (int) $after;
		}
		if ( '' !== $after && false !== strtotime( $after ) ) {
			return max( 0, strtotime( $after ) - time() );
		}
		return $default;
	}

	/** A call this plugin skipped itself (paused, or out of time), as opposed to an answer from OM. */
	public static function skipped( $error ) {
		return is_wp_error( $error ) && in_array( $error->get_error_code(), array( 'om_api_paused', 'om_api_time' ), true );
	}

	/** Why a call was skipped, or false when it may go out, with the seconds it may take. */
	private static function gate( $path = '', $query = array() ) {
		if ( self::is_price_call( $path ) && self::prices_paused() ) {
			return new WP_Error( 'om_api_paused', __( 'Overnight Mountings’ pricing is down, so price lookups wait a minute.', 'om-catalog' ), array( 'status' => 0 ) );
		}
		if ( self::is_price_call( $path ) && isset( self::price_fails()[ self::piece_key( $path, $query ) ] ) ) {
			return new WP_Error( 'om_api_paused', __( 'Overnight Mountings couldn’t price this piece a few minutes ago, so it’s tried again later.', 'om-catalog' ), array( 'status' => 0 ) );
		}
		if ( self::paused() ) {
			return new WP_Error( 'om_api_paused', __( 'Overnight Mountings didn’t answer a moment ago, so calls wait a couple of minutes and the last saved copy is used.', 'om-catalog' ), array( 'status' => 0 ) );
		}
		if ( self::time_left() < 2 ) {
			return new WP_Error( 'om_api_time', __( 'This request already waited long enough on Overnight Mountings; the rest waits for the next visit.', 'om-catalog' ), array( 'status' => 0 ) );
		}
		return false;
	}

	/** The time one call may take now: CALL_TIMEOUT, or less when this request's time is nearly up. */
	private static function call_timeout() {
		return max( 1.0, min( (float) self::CALL_TIMEOUT, self::time_left() ) );
	}

	/**
	 * A call that got no answer (cut off, network down) or a server error: pause calls, unless it
	 * was this request's own short time limit that cut it off.
	 */
	private static function note_no_answer( $why, $timeout, $started ) {
		$cut_short = $timeout < self::CALL_TIMEOUT && microtime( true ) - $started >= $timeout - 0.5;
		if ( ! $cut_short ) {
			self::pause( $why );
		}
	}

	/**
	 * Delete every transient this plugin created (token, listings, product
	 * details, quotes, taxonomy). Used by the "Clear cache" admin action.
	 *
	 * @return int Number of cache entries removed.
	 */
	public static function clear_all_caches() {
		global $wpdb;
		$names = $wpdb->get_col(
			"SELECT option_name FROM {$wpdb->options}
			WHERE option_name LIKE '\\_transient\\_om\\_%'
			AND option_name NOT LIKE '\\_transient\\_om\\_bak\\_%'"
		);
		$count = 0;
		foreach ( $names as $name ) {
			if ( delete_transient( substr( $name, strlen( '_transient_' ) ) ) ) {
				$count++;
			}
		}
		return $count;
	}

	/**
	 * Get a valid access token, using the cached one if still fresh.
	 *
	 * @return string|WP_Error
	 */
	public static function get_token() {
		$cached = get_transient( self::TOKEN_TRANSIENT );
		if ( $cached ) {
			return $cached;
		}

		// A recent auth failure is cached briefly so misconfigured credentials
		// don't hammer OM's auth endpoint on every page view.
		$recent_failure = get_transient( self::AUTH_FAIL_TRANSIENT );
		if ( $recent_failure ) {
			return new WP_Error( 'om_auth_failed', $recent_failure );
		}

		$client_id     = get_option( 'om_client_id' );
		$client_secret = get_option( 'om_client_secret' );

		if ( empty( $client_id ) || empty( $client_secret ) ) {
			return new WP_Error( 'om_missing_credentials', __( 'Overnight Mountings API credentials are not set. Go to Settings > OM Catalog to add them.', 'om-catalog' ) );
		}

		$skip = self::gate();
		if ( $skip ) {
			return $skip;
		}
		$timeout  = self::call_timeout();
		$started  = microtime( true );
		$response = wp_remote_post(
			self::AUTH_URL,
			array(
				'timeout'    => $timeout,
				'user-agent' => self::user_agent(),
				'headers'    => array(
					'Content-Type' => 'application/x-www-form-urlencoded',
				),
				'body'    => array(
					'grant_type'    => 'client_credentials',
					'client_id'     => $client_id,
					'client_secret' => $client_secret,
				),
			)
		);
		self::count_call( 'sign-in', $response );

		if ( is_wp_error( $response ) ) {
			self::note_no_answer( $response->get_error_message(), $timeout, $started );
			return $response;
		}

		$code = wp_remote_retrieve_response_code( $response );
		$body = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( (int) $code >= 500 || 429 === (int) $code ) {
			// OM's sign-in is down or busy: an outage, not wrong credentials.
			self::pause( 'sign-in HTTP ' . (int) $code );
			return new WP_Error( 'om_api_error', sprintf( 'Overnight Mountings sign-in is not answering right now (HTTP %d).', (int) $code ), array( 'status' => (int) $code ) );
		}

		if ( 200 !== (int) $code || empty( $body['access_token'] ) ) {
			$message = self::auth_error_message( (int) $code, is_array( $body ) ? $body : array(), (string) wp_remote_retrieve_body( $response ) ) . self::firewall_details( $response );
			set_transient( self::AUTH_FAIL_TRANSIENT, $message, 5 * MINUTE_IN_SECONDS );
			self::note_problem( 'sign-in', $message, (int) $code );
			return new WP_Error( 'om_auth_failed', $message );
		}

		$expires_in = isset( $body['expires_in'] ) ? (int) $body['expires_in'] : 3600;
		// Cache for slightly less than the real expiry so we never use a stale token.
		$cache_seconds = max( 60, $expires_in - 120 );

		set_transient( self::TOKEN_TRANSIENT, $body['access_token'], $cache_seconds );

		return $body['access_token'];
	}

	/**
	 * What the sign-in answer means, in words: OM's own reason when it
	 * gives one, the HTTP status, and the usual cause.
	 */
	private static function auth_error_message( $code, $body, $raw ) {
		$reason = '';
		foreach ( array( 'error_description', 'message', 'error' ) as $key ) {
			if ( ! empty( $body[ $key ] ) && is_string( $body[ $key ] ) ) {
				$reason = $body[ $key ];
				break;
			}
		}
		if ( '' === $reason && ! empty( $body['error']['message'] ) && is_string( $body['error']['message'] ) ) {
			$reason = $body['error']['message'];
		}
		$html = '' === $reason && false !== stripos( $raw, '<html' );
		if ( '' === $reason && ! $html ) {
			$reason = mb_substr( trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( $raw ) ) ), 0, 160 );
		}
		if ( in_array( $code, array( 400, 401 ), true ) ) {
			$hint = 'Overnight Mountings did not accept the Client ID / Client Secret. Check them under Settings › OM Catalog › Connection, or ask OM whether they were changed or the account was paused.';
		} elseif ( 403 === $code ) {
			$hint = 'Overnight Mountings refused this server. Their firewall may be blocking your host — ask OM to allow your server\'s IP address.';
		} elseif ( 429 === $code ) {
			$hint = 'Too many sign-in attempts; Overnight Mountings is rate-limiting. It clears by itself.';
		} elseif ( $code >= 500 ) {
			$hint = 'Overnight Mountings\' sign-in service is having a problem on their side. It usually clears by itself.';
		} elseif ( 200 === $code ) {
			$hint = 'Overnight Mountings answered without an access token.';
		} else {
			$hint = 'Unexpected answer from Overnight Mountings\' sign-in service.';
		}
		if ( $html ) {
			$hint .= ' (A web page came back instead of the sign-in service — often a firewall or maintenance page.)';
		}
		/* translators: 1: HTTP status, 2: explanation, 3: OM's own reason. */
		return trim( sprintf( 'Sign-in failed (HTTP %1$d). %2$s%3$s', $code, $hint, '' !== $reason ? ' OM says: "' . $reason . '"' : '' ) );
	}

	/** Names the plugin and the site in OM's logs. */
	private static function user_agent() {
		return 'OM-Catalog-Integration/' . ( defined( 'OM_CATALOG_VERSION' ) ? OM_CATALOG_VERSION : '1' ) . ' (WordPress; ' . home_url( '/' ) . ')';
	}

	/**
	 * What OM's support needs to trace a blocked request: the firewall's
	 * name, its request ID and the blocking page's title.
	 */
	private static function firewall_details( $response ) {
		$bits   = array();
		$server = (string) wp_remote_retrieve_header( $response, 'server' );
		if ( '' !== $server ) {
			$bits[] = 'Server: ' . $server;
		}
		foreach ( array( 'cf-ray' => 'Cloudflare Ray ID', 'x-amz-cf-id' => 'CloudFront ID', 'x-request-id' => 'Request ID', 'x-iinfo' => 'Incapsula ID', 'x-sucuri-id' => 'Sucuri ID' ) as $header => $label ) {
			$value = (string) wp_remote_retrieve_header( $response, $header );
			if ( '' !== $value ) {
				$bits[] = $label . ': ' . mb_substr( $value, 0, 80 );
			}
		}
		if ( preg_match( '#<title[^>]*>(.*?)</title>#is', (string) wp_remote_retrieve_body( $response ), $m ) ) {
			$title = trim( wp_strip_all_tags( html_entity_decode( $m[1], ENT_QUOTES ) ) );
			if ( '' !== $title ) {
				$bits[] = 'Page: "' . mb_substr( $title, 0, 100 ) . '"';
			}
		}
		$bits[] = 'Time: ' . gmdate( 'Y-m-d H:i' ) . ' UTC';
		return ' [' . implode( ' · ', $bits ) . ']';
	}

	/** Remember the last problem (for Settings and the admin notice). */
	public static function note_problem( $what, $message, $code = 0 ) {
		$status            = (array) get_option( self::STATUS_OPTION, array() );
		$status['err_at']  = time();
		$status['err_msg'] = mb_substr( (string) $message, 0, 400 );
		$status['err_on']  = (string) $what;
		$status['err_code'] = (int) $code;
		update_option( self::STATUS_OPTION, $status, false );
	}

	/** Remember the last good call (written at most every 5 minutes). */
	private static function note_success() {
		$status = (array) get_option( self::STATUS_OPTION, array() );
		if ( empty( $status['ok_at'] ) || time() - (int) $status['ok_at'] > 300 || ( ! empty( $status['err_at'] ) && (int) $status['err_at'] > (int) $status['ok_at'] ) ) {
			$status['ok_at'] = time();
			update_option( self::STATUS_OPTION, $status, false );
		}
	}

	/** The connection's health: [ ok_at, err_at, err_msg, err_on, err_code, failing ]. */
	public static function status() {
		$s            = (array) get_option( self::STATUS_OPTION, array() );
		$s['ok_at']   = (int) ( $s['ok_at'] ?? 0 );
		$s['err_at']  = (int) ( $s['err_at'] ?? 0 );
		$s['failing'] = $s['err_at'] > $s['ok_at'];
		return $s;
	}

	/**
	 * Make an authenticated GET request to the catalog API. When OM can't
	 * be reached, the last good answer for the same request is used (never
	 * for prices or diamonds).
	 */
	public static function request( $path, $query = array() ) {
		$key    = self::BACKUP_PREFIX . md5( $path . '|' . wp_json_encode( $query ) );
		$backup = false === strpos( $path, 'quotation' ) && false === strpos( $path, 'diamonds' );
		$result = self::request_live( $path, $query );
		if ( ! is_wp_error( $result ) ) {
			$result = self::tidy_products( $result );
			self::note_success();
			if ( $backup ) {
				set_transient( $key, $result, self::BACKUP_SECONDS );
			}
			return $result;
		}
		$status = (int) ( $result->get_error_data()['status'] ?? 0 );
		// A real "no such thing" (404) is an answer, not an outage.
		if ( 404 !== $status && 'om_missing_credentials' !== $result->get_error_code() ) {
			// Skipped calls (paused, out of time) aren't new problems: the one that started the pause was noted.
			if ( self::is_price_call( $path ) && in_array( $status, array( 400, 422 ), true ) ) {
				// OM rejected the choice priced (say, the Platinum color with a gold metal): the
				// connection is fine, so no "calls are failing" notice; the report still shows it.
				update_option(
					self::REJECTED_OPTION,
					array(
						'at'      => time(),
						'on'      => (string) $path,
						'message' => mb_substr( $result->get_error_message(), 0, 300 ),
						'asked'   => array_intersect_key( (array) $query, array_flip( array( 'styleNumber', 'metal', 'color', 'level', 'quality' ) ) ),
					),
					false
				);
			} elseif ( self::is_price_call( $path ) && $status >= 500 ) {
				// One piece OM can't price (see price_failed()) isn't a connection problem.
			} elseif ( 'om_auth_failed' !== $result->get_error_code() && ! self::skipped( $result ) ) {
				self::note_problem( $path, $result->get_error_message(), $status );
			}
			if ( $backup ) {
				$saved = get_transient( $key );
				if ( false !== $saved ) {
					return self::tidy_products( $saved );
				}
			}
		}
		// Nothing to show in its place: the page built now lacks some catalog data, so page caches keep
		// it only briefly. A page that shows the "unavailable" message instead isn't kept at all (see
		// om_public_error_message() and the product page's 503).
		if ( om_is_outage( $result ) ) {
			om_short_page_cache( 300 );
		}
		return $result;
	}

	/**
	 * Tidies what the catalog sends about its products, once, for every page that shows them. A name
	 * that reads as plural for one piece ("Solitaire Bezel Engagement Rings") is made singular, and a
	 * description that is only a label in capitals ("ENGAGEMENT RING") is dropped, so the page, the
	 * search description and the product data don't show it as the piece's description.
	 */
	public static function tidy_products( $result ) {
		if ( ! is_array( $result ) || empty( $result['products'] ) || ! is_array( $result['products'] ) ) {
			return $result;
		}
		foreach ( $result['products'] as $i => $product ) {
			if ( ! is_array( $product ) ) {
				continue;
			}
			if ( isset( $product['title'] ) && is_string( $product['title'] ) ) {
				$result['products'][ $i ]['title'] = self::singular_title( $product['title'] );
			}
			if ( isset( $product['description'] ) && is_string( $product['description'] ) && self::is_label( $product['description'] ) ) {
				$result['products'][ $i ]['description'] = '';
			}
		}
		return $result;
	}

	/** "Solitaire Bezel Engagement Rings" → "Solitaire Bezel Engagement Ring". Earrings, sets and pairs keep their plural. */
	public static function singular_title( $title ) {
		if ( preg_match( '/\bsets?\b|\bpairs?\b|\btrio\b|\bduo\b|&|\band\b/i', $title ) ) {
			return $title;
		}
		return (string) preg_replace( '/\b(Engagement Ring|Wedding Ring|Wedding Band|Anniversary Band|Eternity Band|Band|Ring|Bracelet|Pendant|Necklace)s(\s*)$/i', '$1$2', $title );
	}

	/** A few words in capitals and no sentence ("ENGAGEMENT RING"): a label, not a description. */
	public static function is_label( $text ) {
		$text = trim( (string) preg_replace( '/\s+/', ' ', wp_strip_all_tags( (string) $text ) ) );
		return '' !== $text && str_word_count( $text ) <= 4 && strtoupper( $text ) === $text && ! preg_match( '/[.!?]/', $text );
	}

	/**
	 * One live GET to the catalog API.
	 *
	 * @param string $path        Path relative to API_BASE, e.g. 'products/metadata'.
	 * @param array  $query       Query string args.
	 * @param bool   $retry_auth  Internal flag to allow one retry after a 401.
	 * @param bool   $retry_503   Internal flag to allow one retry after a 503
	 *                            (the pricing system can be briefly unreachable).
	 * @return array|WP_Error Decoded JSON body, or WP_Error.
	 */
	private static function request_live( $path, $query = array(), $retry_auth = true, $retry_503 = true ) {
		$token = self::get_token();
		if ( is_wp_error( $token ) ) {
			return $token;
		}
		$skip = self::gate( $path, $query );
		if ( $skip ) {
			return $skip;
		}

		$url = self::API_BASE . ltrim( $path, '/' );
		if ( ! empty( $query ) ) {
			// http_build_query() URL-encodes values; real filter values contain
			// spaces and ampersands ("Hidden Halo", "Clip & Ship"), which
			// add_query_arg() would pass through raw and corrupt the request.
			// The separator is explicit: some hosts set arg_separator.output
			// to "&amp;", which http_build_query() would otherwise use.
			$url .= '?' . http_build_query( $query, '', '&' );
		}

		$timeout  = self::call_timeout();
		$started  = microtime( true );
		$response = wp_remote_get(
			$url,
			array(
				'timeout'    => $timeout,
				'user-agent' => self::user_agent(),
				'headers'    => array(
					'Authorization' => 'Bearer ' . $token,
				),
			)
		);
		self::count_call( $path, $response );

		if ( is_wp_error( $response ) ) {
			self::note_no_answer( $response->get_error_message(), $timeout, $started );
			return $response;
		}

		$code = wp_remote_retrieve_response_code( $response );

		// Token expired mid-cache-life: clear it and retry once with a fresh one.
		if ( 401 === (int) $code && $retry_auth ) {
			delete_transient( self::TOKEN_TRANSIENT );
			return self::request_live( $path, $query, false, $retry_503 );
		}

		// Per the API guide, a 503 means the pricing system was briefly
		// unreachable and should be retried (once, when there's time for it).
		if ( 503 === (int) $code && $retry_503 && self::time_left() > 5 ) {
			return self::request_live( $path, $query, $retry_auth, false );
		}

		// Overloaded: "too many requests" counts every call on the login, so all calls wait as long as OM
		// asks (a minute, it says). Down: all calls wait, except when a price lookup fails, which is
		// often that one piece (see price_failed() below).
		if ( 429 === (int) $code ) {
			self::pause( 'HTTP 429 on ' . $path, self::retry_after( $response, self::BUSY_SECONDS ) );
		} elseif ( (int) $code >= 500 && ! self::is_price_call( $path ) ) {
			self::pause( 'HTTP ' . (int) $code . ' on ' . $path );
		}

		$body = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( $code < 200 || $code >= 300 ) {
			$message = isset( $body['error']['message'] ) ? $body['error']['message'] : 'Overnight Mountings API error (' . $code . ').';
			if ( $code >= 500 && self::is_price_call( $path ) ) {
				self::price_failed( $path, $query, (int) $code, (string) $message );
			}
			return new WP_Error( 'om_api_error', $message, array( 'status' => $code ) );
		}

		return $body;
	}

	/** Notes one call to Overnight Mountings (and whether it said "too many requests") for calls(). */
	private static function count_call( $path, $response ) {
		if ( null === self::$made ) {
			self::$made = array( 'n' => 0, 'prices' => 0, 'busy' => 0, 'down' => 0 );
			add_action( 'shutdown', array( __CLASS__, 'save_calls' ) );
		}
		self::$made['n']++;
		if ( false !== strpos( (string) $path, 'quotation' ) ) {
			self::$made['prices']++;
		}
		$code = is_wp_error( $response ) ? 0 : (int) wp_remote_retrieve_response_code( $response );
		if ( 429 === $code ) {
			self::$made['busy']++;
		} elseif ( $code >= 500 ) {
			self::$made['down']++;
		}
	}

	/**
	 * Adds this request's calls to the minute it ends in (one write per request that made calls). On a
	 * busy site several requests end at once, so the write only lands if nobody wrote in between;
	 * otherwise it reads the counts again and retries, and no request's calls are lost.
	 */
	public static function save_calls() {
		if ( empty( self::$made['n'] ) ) {
			return;
		}
		global $wpdb;
		$made       = self::$made;
		$by         = 'by ' . self::caller();
		self::$made = array( 'n' => 0, 'prices' => 0, 'busy' => 0, 'down' => 0 );
		$minute     = (int) ( floor( time() / 60 ) * 60 );
		for ( $try = 0; $try < 5; $try++ ) {
			$old = self::calls_raw();
			$all = null === $old ? array() : maybe_unserialize( $old );
			$all = is_array( $all ) ? $all : array();
			foreach ( array_keys( $all ) as $m ) {
				if ( (int) $m <= $minute - HOUR_IN_SECONDS ) {
					unset( $all[ $m ] );
				}
			}
			$row = isset( $all[ $minute ] ) && is_array( $all[ $minute ] ) ? $all[ $minute ] : array();
			foreach ( $made as $k => $v ) {
				$row[ $k ] = (int) ( $row[ $k ] ?? 0 ) + (int) $v;
			}
			$row[ $by ]     = (int) ( $row[ $by ] ?? 0 ) + (int) $made['n'];
			$all[ $minute ] = $row;
			if ( null === $old ) {
				add_option( self::CALLS_OPTION, $all, '', false );
				break;
			}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- a compare-and-swap; the options API has none.
			if ( $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value = %s", maybe_serialize( $all ), self::CALLS_OPTION, $old ) ) ) {
				break;
			}
		}
		wp_cache_delete( self::CALLS_OPTION, 'options' );
	}

	/** Calls this request has made so far (counted with the others when it ends). */
	public static function made_here() {
		return null === self::$made ? 0 : (int) self::$made['n'];
	}

	/** The stored counts as saved, read past any object cache (null when none yet). */
	private static function calls_raw() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- read past the object cache, see save_calls().
		return $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s LIMIT 1", self::CALLS_OPTION ) );
	}

	/**
	 * What made this request: a background job, the admin, AJAX, the REST API, a crawler (by the
	 * name in its user agent; nothing else of it is kept) or a page view.
	 */
	private static function caller() {
		if ( wp_doing_cron() ) {
			return 'cron';
		}
		if ( wp_doing_ajax() ) {
			return 'ajax';
		}
		if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
			return 'rest';
		}
		if ( is_admin() ) {
			return 'admin';
		}
		$ua = isset( $_SERVER['HTTP_USER_AGENT'] ) ? strtolower( (string) wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- only matched.
		if ( '' === $ua ) {
			return 'crawler (no name)';
		}
		if ( preg_match( '/([a-z0-9._-]*(?:bot|crawler|spider|slurp|scraper|fetcher))\b/', $ua, $m ) || preg_match( '/\b(curl|wget|python|go-http-client|java|okhttp|headlesschrome|httpclient|scrapy|node-fetch|axios|lighthouse)\b/', $ua, $m ) ) {
			return 'crawler ' . substr( $m[1], 0, 30 );
		}
		return 'page view';
	}

	/**
	 * Calls made to Overnight Mountings per minute, the last hour, newest first: "n" calls, of them
	 * "prices" price quotes and "busy" answered "too many requests", and "by …" what made them.
	 * Approximate: requests that end at the same moment can each miss the other's count.
	 */
	public static function calls() {
		$raw = self::calls_raw();
		$all = null === $raw ? array() : maybe_unserialize( $raw );
		$all = is_array( $all ) ? $all : array();
		krsort( $all );
		$out = array();
		foreach ( $all as $m => $row ) {
			if ( (int) $m > time() - HOUR_IN_SECONDS && is_array( $row ) ) {
				$out[ gmdate( 'H:i', (int) $m ) . ' UTC' ] = $row;
			}
		}
		return $out;
	}

	/** Product line codes + names, e.g. engagement-rings, wedding-bands. */
	public static function get_product_lines() {
		return self::request( 'products/metadata' );
	}

	/**
	 * Active product lines as [ code => name ], from OM's own list.
	 *
	 * Front-end callers pass $fetch = false and only ever read the cache, so
	 * a visitor's page view never waits on this call; wp-admin (the settings
	 * page, the Elementor editor) passes true and refreshes it. Returns an
	 * empty array when nothing is cached yet or the API is unavailable.
	 *
	 * @param bool $fetch Call the API when the cache is empty.
	 * @return array
	 */
	public static function get_product_lines_map( $fetch = false ) {
		$cached = get_transient( self::LINES_TRANSIENT );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		if ( 'none' === $cached || ! $fetch ) {
			return array();
		}

		$result = self::get_product_lines();
		$lines  = array();
		if ( ! is_wp_error( $result ) && ! empty( $result['products'] ) && is_array( $result['products'] ) ) {
			foreach ( $result['products'] as $line ) {
				$code = sanitize_title( (string) ( $line['code'] ?? '' ) );
				if ( '' !== $code ) {
					$lines[ $code ] = (string) ( $line['name'] ?? $code );
				}
			}
		}

		if ( empty( $lines ) ) {
			set_transient( self::LINES_TRANSIENT, 'none', 10 * MINUTE_IN_SECONDS );
			return array();
		}

		set_transient( self::LINES_TRANSIENT, $lines, 12 * HOUR_IN_SECONDS );
		return $lines;
	}

	/** List/search products for one line. $args supports style, shape, color, level, styleNumber, limit, offset, etc. */
	public static function get_products( $product_line, $args = array() ) {
		return self::request( 'products/' . $product_line, $args );
	}

	/**
	 * Fetch a single product's full detail by exact style number.
	 *
	 * parentsOnly=false is required: listings hide color/size variants by
	 * default, so a variant style number (linked from "Other Sizes / Carats")
	 * would otherwise come back empty. Results are cached briefly since
	 * product detail carries no pricing.
	 */
	public static function get_product_by_style( $product_line, $style_number ) {
		$cache_key = 'om_product_' . md5( $product_line . '|' . $style_number );
		$cached    = get_transient( $cache_key );
		if ( false !== $cached ) {
			return $cached;
		}

		$result = self::request(
			'products/' . $product_line,
			array(
				'styleNumber' => $style_number,
				'parentsOnly' => 'false',
				'limit'       => 1,
			)
		);

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		if ( empty( $result['products'][0] ) ) {
			return new WP_Error( 'om_not_found', __( 'Product not found.', 'om-catalog' ) );
		}

		$cache_minutes = max( 1, (int) get_option( 'om_listing_cache_minutes', 15 ) );
		set_transient( $cache_key, $result['products'][0], $cache_minutes * MINUTE_IN_SECONDS );

		return $result['products'][0];
	}

	/**
	 * Get a live wholesale quote for a configuration. Identical configurations are reused for
	 * QUOTE_CACHE_SECONDS, and one OM can't make for REJECTED_QUOTE_SECONDS; outages aren't kept.
	 *
	 * Without $keep the configuration is priced exactly as given. With it (a visitor's own choice on
	 * the product page: 'metal' or 'color' for the option just changed, '' for another), a
	 * combination OM doesn't make is priced as the nearest one it does, and the quote then carries
	 * 'om_asked' (the metal and color asked) beside the metal and color OM priced.
	 */
	public static function get_quotation( $product_line, $args, $keep = null ) {
		$args = (array) $args;
		if ( null === $keep ) {
			return self::quote_once( $product_line, $args );
		}
		$args  = self::valid_choice( $args, $keep );
		$quote = self::quote_once( $product_line, $args );
		if ( ! self::cannot_make( $quote ) ) {
			return $quote;
		}
		// OM can't make this combination ("10 KT cannot be manufactured in Rose"): price the nearest one
		// it makes, keeping the option the visitor just chose and letting OM pick the other.
		$near = $args;
		if ( 'color' === $keep && isset( $near['metal'] ) ) {
			unset( $near['metal'] );
		} elseif ( isset( $near['color'] ) ) {
			unset( $near['color'] );
		} else {
			return $quote;
		}
		$alt = self::quote_once( $product_line, $near );
		if ( is_wp_error( $alt ) || ! isset( $alt['price'] ) ) {
			return $quote;
		}
		$alt['om_asked'] = array_intersect_key( $args, array_flip( array( 'metal', 'color' ) ) );
		return $alt;
	}

	/** One price lookup, from memory when OM priced (5 minutes) or couldn't make (10 minutes) the same choice. */
	private static function quote_once( $product_line, $args ) {
		ksort( $args );
		$cache_key = 'om_quote_' . md5( $product_line . '|' . wp_json_encode( $args ) );
		$cached    = get_transient( $cache_key );
		if ( is_array( $cached ) && isset( $cached['om_rejected'] ) ) {
			return new WP_Error( 'om_api_error', (string) $cached['om_rejected'], array( 'status' => (int) ( $cached['status'] ?? 400 ) ) );
		}
		if ( is_array( $cached ) ) {
			return $cached;
		}

		$quote = self::request( 'products/' . $product_line . '/quotation', $args );
		if ( ! is_wp_error( $quote ) && isset( $quote['price'] ) ) {
			set_transient( $cache_key, $quote, self::QUOTE_CACHE_SECONDS );
			self::price_went_through();
		} elseif ( self::cannot_make( $quote ) || self::error_status( $quote ) === 404 ) {
			set_transient( $cache_key, array( 'om_rejected' => $quote->get_error_message(), 'status' => self::error_status( $quote ) ), self::REJECTED_QUOTE_SECONDS );
		}
		return $quote;
	}

	/** OM's HTTP status in an error from request(), or 0. */
	private static function error_status( $error ) {
		$data = is_wp_error( $error ) ? $error->get_error_data() : null;
		return is_array( $data ) ? (int) ( $data['status'] ?? 0 ) : 0;
	}

	/** OM answered that it can't make the combination asked (400/422), as opposed to an outage. */
	private static function cannot_make( $quote ) {
		return in_array( self::error_status( $quote ), array( 400, 422 ), true );
	}

	/**
	 * A visitor's choice put in a form OM prices, as OM answers:
	 * - the colors Platinum, Palladium and Silver need that metal ("Platinum color requires Platinum
	 *   metal", "Silver color is only available with Silver metal"): picked as a color, the metal
	 *   follows; another metal picked leaves the color for OM to choose;
	 * - the metals Platinum and Palladium come only in their own color (OM prices any other color
	 *   as that one): another color picked on them leaves the metal for OM to choose, its usual gold;
	 * - Silver comes in White, Yellow and Rose too, at their own prices: those go to OM as they are.
	 * $keep is the option the visitor just changed ('metal' or 'color'), or '' when not known.
	 */
	public static function valid_choice( $args, $keep = '' ) {
		$metal = trim( (string) ( $args['metal'] ?? '' ) );
		$color = trim( (string) ( $args['color'] ?? '' ) );
		if ( '' === $metal || '' === $color || 0 === strcasecmp( $metal, $color ) ) {
			return $args;
		}
		if ( in_array( strtolower( $color ), array( 'platinum', 'palladium', 'silver' ), true ) ) {
			if ( 'color' === $keep ) {
				// Silver picked as the color: Silver metal, still in Silver (OM's own pick for Silver metal is White).
				$args['metal'] = $color;
			} else {
				unset( $args['color'] );
			}
		} elseif ( in_array( strtolower( $metal ), array( 'platinum', 'palladium' ), true ) ) {
			if ( 'color' === $keep ) {
				unset( $args['metal'] );
			} else {
				unset( $args['color'] );
			}
		}
		return $args;
	}

	/** The last combination OM couldn't make (time, call, its message, the choice asked), or null. */
	public static function rejected() {
		$r = get_option( self::REJECTED_OPTION, null );
		return is_array( $r ) ? $r : null;
	}

	/** Navigation taxonomy (collections/categories) for one product line. */
	public static function get_line_metadata( $product_line ) {
		return self::request( 'products/' . $product_line . '/metadata' );
	}

	/**
	 * The line's taxonomy flattened into Elementor grouped-select options:
	 * [ [ 'label' => collection name, 'options' => [ style-value => label ] ], ... ]
	 *
	 * The option VALUE is the category's search_values joined with commas —
	 * exactly what the products endpoint's `style` filter accepts (a category
	 * like "Multi Row and Pave" searches as "Multi Row,Pave"). Subcategories
	 * become their own options. Cached 12 hours; a failed fetch is cached
	 * briefly so a missing key doesn't hammer the API from the editor.
	 *
	 * @param string $product_line Line code.
	 * @param bool   $fetch        Call the API when the cache is empty. The
	 *                             Elementor widget passes false on the front
	 *                             end, where the dropdown options are unused.
	 */
	public static function get_line_collections( $product_line, $fetch = true ) {
		$cache_key = 'om_line_collections_' . md5( $product_line );
		$cached    = get_transient( $cache_key );
		if ( false !== $cached ) {
			return is_array( $cached ) ? $cached : array();
		}
		if ( ! $fetch ) {
			return array();
		}

		$meta = self::get_line_metadata( $product_line );

		if ( self::skipped( $meta ) ) {
			return array();
		}
		if ( is_wp_error( $meta ) || empty( $meta['collections'] ) || ! is_array( $meta['collections'] ) ) {
			set_transient( $cache_key, 'none', 10 * MINUTE_IN_SECONDS );
			return array();
		}

		$groups = array();
		foreach ( $meta['collections'] as $collection ) {
			$options = array();
			foreach ( (array) ( $collection['categories'] ?? array() ) as $category ) {
				$cat_name  = (string) ( $category['name'] ?? '' );
				$cat_value = implode( ',', (array) ( $category['search_values'] ?? array() ) );
				if ( '' !== $cat_value && '' !== $cat_name ) {
					$options[ $cat_value ] = $cat_name;
				}
				foreach ( (array) ( $category['subcategories'] ?? array() ) as $sub ) {
					$sub_name  = (string) ( $sub['name'] ?? '' );
					$sub_value = implode( ',', (array) ( $sub['search_values'] ?? array() ) );
					if ( '' !== $sub_value && '' !== $sub_name ) {
						$options[ $sub_value ] = $cat_name . ' / ' . $sub_name;
					}
				}
			}
			if ( ! empty( $options ) ) {
				$groups[] = array(
					'label'   => (string) ( $collection['name'] ?? '' ),
					'options' => $options,
				);
			}
		}

		set_transient( $cache_key, $groups, 12 * HOUR_IN_SECONDS );

		return $groups;
	}

	/**
	 * Top-level categories of a line as a flat [ style-value => label ] map,
	 * for the visitor-facing filter bar. Subcategory options carry a " / " in
	 * their label (see get_line_collections) and are skipped to keep the bar
	 * short.
	 */
	public static function get_line_filter_options( $product_line, $fetch = true ) {
		$out = array();
		foreach ( self::get_line_collections( $product_line, $fetch ) as $group ) {
			foreach ( $group['options'] as $value => $label ) {
				if ( false !== strpos( $label, ' / ' ) ) {
					continue;
				}
				// Two collections can share a category name ("Hidden Halo"
				// exists in Bridal Rings and Peg Heads) — qualify duplicates.
				if ( in_array( $label, $out, true ) ) {
					$label .= ' (' . $group['label'] . ')';
				}
				$out[ $value ] = $label;
			}
		}
		return $out;
	}

	/**
	 * The card's price when it's already known (false = not known yet, null = none), without
	 * calling OM: catalog pages print it straight away and only ask for the rest.
	 *
	 * @return float|null|false
	 */
	public static function cached_card_price( $product_line, $style_number ) {
		$saved = self::saved_card_price( $product_line, $style_number );
		if ( false === $saved && class_exists( 'OM_Prices' ) ) {
			// The Price filter's list asked lately (the background refresh asks for every design).
			return OM_Prices::card_price( $product_line, $style_number );
		}
		return $saved;
	}

	/**
	 * The card price in its own 12-hour cache only (false = not there, null = no price).
	 *
	 * @return float|null|false
	 */
	public static function saved_card_price( $product_line, $style_number ) {
		$cached = get_transient( 'om_cardprice_' . md5( $product_line . '|' . $style_number ) );
		if ( false === $cached ) {
			return false;
		}
		return 'none' === $cached ? null : (float) $cached;
	}

	/**
	 * Starting price of a product in its default configuration, for listing
	 * cards ("From $1,188"). Cached for 12 hours — it is an indication, the
	 * product page always re-quotes live.
	 *
	 * @return float|null Wholesale price, or null when unavailable.
	 */
	public static function get_card_price( $product_line, $style_number ) {
		$cache_key = 'om_cardprice_' . md5( $product_line . '|' . $style_number );
		$cached    = get_transient( $cache_key );
		$prices    = class_exists( 'OM_Prices' );
		if ( false !== $cached ) {
			$price = 'none' === $cached ? null : (float) $cached;
			if ( $prices ) {
				// The Price filter's list learns it too, when it has nothing newer.
				OM_Prices::learn( $product_line, $style_number, $price );
			}
			return $price;
		}
		$quote = self::request( 'products/' . $product_line . '/quotation', array( 'styleNumber' => $style_number ) );
		if ( self::skipped( $quote ) ) {
			// Not asked this time (OM paused, or this request's time is up): the next visit asks.
			return null;
		}
		if ( is_wp_error( $quote ) || ! isset( $quote['price'] ) ) {
			// Remember "no price" briefly so a broken product isn't re-quoted on every view.
			set_transient( $cache_key, 'none', 30 * MINUTE_IN_SECONDS );
			if ( $prices ) {
				OM_Prices::record( $product_line, $style_number, null );
			}
			return null;
		}
		set_transient( $cache_key, (float) $quote['price'], 12 * HOUR_IN_SECONDS );
		if ( $prices ) {
			OM_Prices::record( $product_line, $style_number, (float) $quote['price'] );
		}
		return (float) $quote['price'];
	}

	/**
	 * Search loose diamonds (GET /products/diamonds). Results are cached
	 * for 10 minutes per query; the diamond catalog changes during the day.
	 *
	 * @param array $args origin, shape, color, clarity, cut, lab, carat,
	 *                    cost, sort_by, order, limit, offset, lot_number...
	 * @return array|WP_Error
	 */
	public static function search_diamonds( $args ) {
		ksort( $args );
		$cache_key = 'om_diamonds_' . md5( wp_json_encode( $args ) );
		$cached    = get_transient( $cache_key );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		$result = self::request( 'products/diamonds', $args );
		if ( ! is_wp_error( $result ) ) {
			set_transient( $cache_key, $result, 10 * MINUTE_IN_SECONDS );
		}
		return $result;
	}

	/**
	 * One diamond by its lot number. The API's lot_number filter is a
	 * partial match, so the exact stone is picked from the results.
	 *
	 * @return array|WP_Error
	 */
	public static function get_diamond( $lot_number ) {
		$lot_number = trim( (string) $lot_number );
		if ( '' === $lot_number ) {
			return new WP_Error( 'om_not_found', __( 'Diamond not found.', 'om-catalog' ) );
		}
		$result = self::search_diamonds( array( 'lot_number' => $lot_number, 'limit' => 20 ) );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		foreach ( (array) ( $result['diamonds'] ?? array() ) as $diamond ) {
			if ( isset( $diamond['lot_number'] ) && 0 === strcasecmp( (string) $diamond['lot_number'], $lot_number ) ) {
				return $diamond;
			}
		}
		return new WP_Error( 'om_not_found', __( 'This diamond is no longer available.', 'om-catalog' ) );
	}
}
