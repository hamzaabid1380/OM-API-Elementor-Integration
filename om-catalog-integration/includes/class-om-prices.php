<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Each design's starting price, saved per product line, for the catalog's Price filter.
 *
 * Overnight Mountings' lists carry no prices: a design's price is a quote of its own (a card's
 * "From $X" is the quote for its default configuration). Grouping designs by price therefore needs
 * every design's quote in hand before anyone asks, so this keeps one saved list per line (wholesale
 * price and when it was asked). It fills three ways, none of which makes a visitor wait:
 * - every card price the site asks Overnight Mountings for anyway (catalog cards, search, compare),
 *   and a product page's own first price when the saved one is over 12 hours old (1.55);
 * - card prices saved in the last 12 hours, copied over without a call;
 * - the background refresh: up to PER_RUN quotes a run, GAP_MS apart, its own calls kept under
 *   CALLS_PER_MINUTE (the login's allowance is shared, and its size unknown) and all of the site's
 *   under OM_API_Client::BUSY_CALLS, the line with the
 *   fewest missing first so each line's filter can show as soon as that line is complete; after
 *   that, prices older than REFRESH are asked again.
 *
 * A line's Price filter shows once READY of its designs have an answer (filter
 * om_price_filter_ready), so a price group never leaves out a large share of the line. Designs
 * Overnight Mountings can't price belong to no group, as their cards show no price.
 */
class OM_Prices {

	/** Option name prefix; the line code follows (om_pmap_engagement-rings). */
	const OPTION = 'om_pmap_';

	/** The price groups each line's catalogs last showed: [ line => "0-500,500-1000,…" ]. */
	const SHOWN = 'om_pbands_shown';

	/**
	 * The page cache tag of the catalog pages whose filters can show this line's Price group
	 * (LiteSpeed's; the site's own prefix is added by LiteSpeed).
	 *
	 * @param string $line Product line code.
	 * @return string
	 */
	public static function cache_tag( $line ) {
		return 'om_pf_' . sanitize_key( (string) $line );
	}

	/**
	 * Tags the page being built as one showing this line's price filter, so a change to the
	 * line's groups empties just these pages from the page cache.
	 *
	 * @param string $line Product line code.
	 */
	public static function tag_page( $line ) {
		do_action( 'litespeed_tag_add', self::cache_tag( $line ) );
	}

	/** A price is asked again after this. */
	const REFRESH = 259200; // 3 days.

	/** A design Overnight Mountings gave no price for is asked again after this. */
	const RETRY = 86400; // 1 day.

	/** A saved price this recent stands in for a card's own (whose cache keeps 12 hours). */
	const CARD_AGE = 43200; // 12 hours.

	/** "No price" stands in for a card's own this long, as the card cache keeps it. */
	const NONE_AGE = 1800; // 30 minutes.

	/** Share of a line's designs with an answer before its Price filter shows. */
	const READY = 0.9;

	/** Quotes per background run, at most. */
	const PER_RUN = 20;

	/** This site's calls to Overnight Mountings in one minute, at most, while the list fills. */
	const CALLS_PER_MINUTE = 20;

	/** Pause between two quotes of a run, in milliseconds, so they never come as a burst. */
	const GAP_MS = 300;

	/** Price groups, in shown prices (after the markup): [ from, below ], below 0 = no top. */
	const BANDS = array(
		'0-500'      => array( 0, 500 ),
		'500-1000'   => array( 500, 1000 ),
		'1000-2000'  => array( 1000, 2000 ),
		'2000-3000'  => array( 2000, 3000 ),
		'3000-5000'  => array( 3000, 5000 ),
		'5000-10000' => array( 5000, 10000 ),
		'10000-'     => array( 10000, 0 ),
	);

	/** Saved lists read in this request, by line. */
	private static $maps = array();

	/** Answers learned in this request, saved at its end, by line. */
	private static $dirty = array();

	private static $hooked = false;

	/**
	 * Set while a price group's results are drawn: their cards show the saved price the group was
	 * picked by (up to a few days old) rather than asking again, so a card never contradicts the group.
	 */
	public static $band_view = false;

	/** Option name of a line's list. */
	private static function option( $line ) {
		return self::OPTION . sanitize_key( $line );
	}

	/**
	 * The line's saved list: [ STYLE => "price|time" ], price -1 when Overnight Mountings gave none.
	 * (Style numbers that look like numbers come back as integer keys: always look up with isset.)
	 */
	public static function map( $line ) {
		if ( ! isset( self::$maps[ $line ] ) ) {
			$saved               = get_option( self::option( $line ), array() );
			self::$maps[ $line ] = is_array( $saved ) ? $saved : array();
		}
		return self::$maps[ $line ];
	}

	private static function parse( $value ) {
		$bits = explode( '|', (string) $value, 2 );
		return array( (float) $bits[0], isset( $bits[1] ) ? (int) $bits[1] : 0 );
	}

	/**
	 * A design's saved answer: [ wholesale price (null: none), when asked ], or null when never asked.
	 */
	public static function get( $line, $style ) {
		$map = self::map( $line );
		$key = strtoupper( trim( (string) $style ) );
		if ( '' === $key || ! isset( $map[ $key ] ) ) {
			return null;
		}
		list( $price, $time ) = self::parse( $map[ $key ] );
		return array( $price < 0 ? null : $price, $time );
	}

	/**
	 * A saved answer recent enough to stand in for a card's own cached price: the price, null for
	 * "no price", false when there is none.
	 *
	 * @return float|null|false
	 */
	public static function card_price( $line, $style ) {
		$known = self::get( $line, $style );
		if ( ! $known ) {
			return false;
		}
		$age = time() - $known[1];
		if ( null === $known[0] ) {
			return $age < self::NONE_AGE ? null : false;
		}
		return $age < ( self::$band_view ? self::REFRESH + self::RETRY : self::CARD_AGE ) ? $known[0] : false;
	}

	/**
	 * Note Overnight Mountings' answer for a design (null: it gave no price). Saved when the request ends.
	 *
	 * @param int $when When it was asked (default now).
	 */
	public static function record( $line, $style, $price, $when = 0 ) {
		$line = sanitize_title( (string) $line );
		$key  = strtoupper( trim( (string) $style ) );
		if ( '' === $line || '' === $key || 'in-stock' === $line ) {
			return;
		}
		$value = ( null === $price ? '-1' : (string) round( (float) $price, 2 ) ) . '|' . ( $when ? (int) $when : time() );
		self::map( $line );
		self::$maps[ $line ][ $key ]  = $value;
		self::$dirty[ $line ][ $key ] = $value;
		if ( ! self::$hooked ) {
			self::$hooked = true;
			add_action( 'shutdown', array( __CLASS__, 'save' ) );
		}
	}

	/**
	 * A card price read from its 12-hour cache: into the list when the list has nothing newer. Its
	 * age isn't known, so it counts as 12 hours old.
	 */
	public static function learn( $line, $style, $price ) {
		$known = self::get( $line, $style );
		$when  = time() - self::CARD_AGE;
		if ( ! $known || $known[1] < $when ) {
			self::record( $line, $style, $price, $when );
		}
	}

	/** Write this request's answers, on top of whatever another request saved meanwhile. */
	public static function save() {
		foreach ( self::$dirty as $line => $changes ) {
			wp_cache_delete( self::option( $line ), 'options' );
			$saved = get_option( self::option( $line ), array() );
			$saved = is_array( $saved ) ? $saved : array();
			// Not array_merge(): it renumbers style numbers that look like numbers.
			foreach ( $changes as $key => $value ) {
				$saved[ $key ] = $value;
			}
			update_option( self::option( $line ), $saved, false );
			self::$maps[ $line ] = $saved;
		}
		self::$dirty = array();
	}

	/** Drop saved prices of designs the line no longer has. */
	private static function prune( $line, $styles ) {
		$map  = self::map( $line );
		$keep = array_flip( array_map( 'strtoupper', $styles ) );
		$gone = array_diff_key( $map, $keep );
		if ( ! $gone || count( $styles ) < 1 ) {
			return;
		}
		// A list that's come back much shorter than the saved prices is more likely a cut-short answer.
		if ( count( $gone ) > max( 50, (int) ( 0.25 * count( $map ) ) ) ) {
			return;
		}
		wp_cache_delete( self::option( $line ), 'options' );
		$saved = get_option( self::option( $line ), array() );
		$saved = is_array( $saved ) ? array_diff_key( $saved, $gone ) : array();
		update_option( self::option( $line ), $saved, false );
		self::$maps[ $line ] = $saved;
	}

	/** The price a card shows for a wholesale price: the markup, then whole dollars, as on the card. */
	public static function shown( $wholesale ) {
		return (float) round( round( (float) $wholesale * om_markup_multiplier(), 2 ) );
	}

	/**
	 * A price pick's range: one of the groups ("1000-2000": from $1,000, below $2,000) or any range
	 * of whole dollars from the slider or the Min/Max boxes ("750-2400": $750 up to and including
	 * $2,400; "5000-" has no top).
	 *
	 * @param string $key The pick, as in om_price.
	 * @return array|null [ from, top (0 = none), top included ], or null when it isn't a range.
	 */
	public static function range( $key ) {
		$key = (string) $key;
		if ( isset( self::BANDS[ $key ] ) ) {
			return array( self::BANDS[ $key ][0], self::BANDS[ $key ][1], false );
		}
		if ( ! preg_match( '/^(\d{1,7})-(\d{0,7})$/', $key, $m ) ) {
			return null;
		}
		$from = (int) $m[1];
		$top  = '' === $m[2] ? 0 : (int) $m[2];
		if ( $top && $top < $from ) {
			list( $from, $top ) = array( $top, $from );
		}
		if ( 0 === $from && 0 === $top ) {
			return null;
		}
		return array( $from, $top, true );
	}

	/** A price pick written one way ("750-2400", "5000-"), or '' when it isn't a range. */
	public static function key( $key ) {
		$range = self::range( $key );
		if ( null === $range ) {
			return '';
		}
		if ( ! $range[2] ) {
			return (string) $key;
		}
		return $range[0] . '-' . ( $range[1] ? $range[1] : '' );
	}

	/** A price pick's words: "Under $500", "$500 – $1,000", "$10,000 and up", "Up to $750". */
	public static function label( $band ) {
		$range = self::range( $band );
		if ( null === $range ) {
			return '';
		}
		list( $from, $top, $included ) = $range;
		if ( 0 === $from ) {
			return $included
				/* translators: %s: price. */
				? sprintf( __( 'Up to %s', 'om-catalog' ), om_format_price_short( $top ) )
				/* translators: %s: price. */
				: sprintf( __( 'Under %s', 'om-catalog' ), om_format_price_short( $top ) );
		}
		if ( 0 === $top ) {
			/* translators: %s: price. */
			return sprintf( __( '%s and up', 'om-catalog' ), om_format_price_short( $from ) );
		}
		/* translators: 1: lower price, 2: upper price. */
		return sprintf( __( '%1$s – %2$s', 'om-catalog' ), om_format_price_short( $from ), om_format_price_short( $top ) );
	}

	private static function in( $shown, $band ) {
		$range = self::range( $band );
		if ( null === $range ) {
			return true;
		}
		list( $from, $top, $included ) = $range;
		return $shown >= $from && ( 0 === $top || ( $included ? $shown <= $top : $shown < $top ) );
	}

	/** Steps of the price slider, from the line's lowest price to its highest. */
	const SLIDER_STEPS = 100;

	/** Bars drawn above the slider, each over the same number of steps. */
	const SLIDER_BARS = 25;

	/**
	 * What the price slider needs for a line: its lowest and highest shown starting price, rounded
	 * out to round amounts, and how many designs sit under each bar. The scale makes each step a
	 * fixed share more than the last, so the many cheaper designs get finer steps than the few
	 * very dear ones. Null until the line's price filter shows, or with fewer than two prices.
	 *
	 * @return array|null [ min, max, bars ].
	 */
	public static function slider( $line ) {
		if ( ! self::options( $line ) ) {
			return null;
		}
		$cache = 'om_pslide_' . md5( $line . '|' . om_markup_multiplier() );
		$data  = get_transient( $cache );
		if ( ! is_array( $data ) ) {
			$map    = self::map( $line );
			$prices = array();
			foreach ( (array) self::line_styles( $line ) as $style ) {
				$key = strtoupper( $style );
				if ( isset( $map[ $key ] ) ) {
					$price = self::parse( $map[ $key ] )[0];
					if ( $price >= 0 ) {
						$prices[] = self::shown( $price );
					}
				}
			}
			$data = array();
			if ( count( array_unique( $prices ) ) >= 2 ) {
				$min  = max( 10, self::round_amount( min( $prices ), false ) );
				$max  = max( $min * 2, self::round_amount( max( $prices ), true ) );
				$bars = array_fill( 0, self::SLIDER_BARS, 0 );
				foreach ( $prices as $price ) {
					$at = log( max( $min, $price ) / $min ) / log( $max / $min );
					$bars[ min( self::SLIDER_BARS - 1, max( 0, (int) floor( $at * self::SLIDER_BARS ) ) ) ]++;
				}
				$data = array(
					'min'  => (int) $min,
					'max'  => (int) $max,
					'bars' => $bars,
				);
			}
			set_transient( $cache, $data, 30 * MINUTE_IN_SECONDS );
		}
		return $data ? $data : null;
	}

	/** A price rounded down (or up) to a round amount for the slider's ends: $150, $1,000, $40,000. */
	private static function round_amount( $price, $up ) {
		$step = $price < 100 ? 10 : ( $price < 1000 ? 50 : ( $price < 10000 ? 500 : 5000 ) );
		return $up ? ceil( $price / $step ) * $step : floor( $price / $step ) * $step;
	}

	/** Where a price sits on the line's slider (0 to SLIDER_STEPS); the script uses the same scale. */
	public static function slider_pos( $slider, $price ) {
		if ( $price <= $slider['min'] ) {
			return 0;
		}
		if ( $price >= $slider['max'] ) {
			return self::SLIDER_STEPS;
		}
		return (int) max( 0, min( self::SLIDER_STEPS, round( self::SLIDER_STEPS * log( $price / $slider['min'] ) / log( $slider['max'] / $slider['min'] ) ) ) );
	}

	/** Style numbers of the line (from its saved search index), or null while it isn't built. */
	private static function line_styles( $line ) {
		$index = OM_Search::cached_index( $line );
		if ( null === $index ) {
			return null;
		}
		return array_values( array_unique( array_map( 'strval', wp_list_pluck( $index, 's' ) ) ) );
	}

	/**
	 * How far the line's list has come: designs, answered (a price or "none"), priced, oldest answer.
	 *
	 * @return array|null Null while the line's index isn't built.
	 */
	public static function coverage( $line ) {
		$styles = self::line_styles( $line );
		if ( null === $styles ) {
			return null;
		}
		$map    = self::map( $line );
		$out    = array( 'designs' => count( $styles ), 'answered' => 0, 'priced' => 0, 'oldest' => 0 );
		foreach ( $styles as $style ) {
			$key = strtoupper( $style );
			if ( ! isset( $map[ $key ] ) ) {
				continue;
			}
			list( $price, $time ) = self::parse( $map[ $key ] );
			$out['answered']++;
			if ( $price >= 0 ) {
				$out['priced']++;
			}
			$out['oldest'] = $out['oldest'] ? min( $out['oldest'], $time ) : $time;
		}
		return $out;
	}

	/**
	 * The line's price groups for the filter, [ band => words ], only those holding designs; empty
	 * until the line is READY (or prices aren't shown). Worked out at most every 30 minutes, or 5
	 * while the line isn't ready, so its filter shows soon after it is.
	 */
	public static function options( $line ) {
		if ( ! function_exists( 'om_markup_is_configured' ) || ! om_markup_is_configured() ) {
			return array();
		}
		$cache = 'om_pbands_' . md5( $line . '|' . om_markup_multiplier() );
		$bands = get_transient( $cache );
		if ( ! is_array( $bands ) ) {
			$bands    = array();
			$coverage = self::coverage( $line );
			$share    = $coverage && $coverage['designs'] ? $coverage['answered'] / $coverage['designs'] : 0;
			$ready    = (bool) apply_filters( 'om_price_filter_ready', $share >= self::READY, $line, $coverage );
			if ( $ready ) {
				$map   = self::map( $line );
				$count = array_fill_keys( array_keys( self::BANDS ), 0 );
				foreach ( (array) self::line_styles( $line ) as $style ) {
					$key = strtoupper( $style );
					if ( ! isset( $map[ $key ] ) ) {
						continue;
					}
					$price = self::parse( $map[ $key ] )[0];
					if ( $price < 0 ) {
						continue;
					}
					$shown = self::shown( $price );
					foreach ( array_keys( self::BANDS ) as $band ) {
						if ( self::in( $shown, $band ) ) {
							$count[ $band ]++;
							break;
						}
					}
				}
				$bands = array_keys( array_filter( $count ) );
			}
			set_transient( $cache, $bands, ( $ready ? 30 : 5 ) * MINUTE_IN_SECONDS );

			// The line's Price group just appeared, changed or went: this line's catalog pages kept in
			// the page cache still show the old filters, so only they are emptied (it happens rarely).
			$shown = get_option( self::SHOWN, array() );
			$shown = is_array( $shown ) ? $shown : array();
			$now   = implode( ',', $bands );
			if ( (string) ( $shown[ $line ] ?? '' ) !== $now ) {
				$shown[ $line ] = $now;
				update_option( self::SHOWN, $shown, false );
				do_action( 'litespeed_purge', self::cache_tag( $line ) );
				/**
				 * A line's price groups changed; other page caches can empty its catalog pages here.
				 *
				 * @param string   $line  Product line code.
				 * @param string[] $bands Its price groups now (empty when it shows none).
				 */
				do_action( 'om_price_groups_changed', $line, $bands );
			}
		}
		$out = array();
		foreach ( $bands as $band ) {
			if ( isset( self::BANDS[ $band ] ) ) {
				$out[ $band ] = self::label( $band );
			}
		}
		return $out;
	}

	/** The style numbers whose shown starting price is in the group, in the order given. */
	public static function in_band( $line, $styles, $band ) {
		if ( null === self::range( $band ) ) {
			return $styles;
		}
		$map = self::map( $line );
		$out = array();
		foreach ( $styles as $style ) {
			$key = strtoupper( (string) $style );
			if ( ! isset( $map[ $key ] ) ) {
				continue;
			}
			$price = self::parse( $map[ $key ] )[0];
			if ( $price >= 0 && self::in( self::shown( $price ), $band ) ) {
				$out[] = $style;
			}
		}
		return $out;
	}

	/** Search results (product records) kept to the price group. */
	public static function keep_band( $line, $products, $band ) {
		$keep = array_flip( array_map( 'strtoupper', self::in_band( $line, wp_list_pluck( $products, 'style_number' ), $band ) ) );
		return array_values(
			array_filter(
				$products,
				static function ( $product ) use ( $keep ) {
					return isset( $keep[ strtoupper( (string) ( $product['style_number'] ?? '' ) ) ] );
				}
			)
		);
	}

	/**
	 * Every design of the line that matches the listing's other choices, in the listing's order:
	 * the line's search index when nothing narrows it or it's sorted by style number (no call to
	 * Overnight Mountings), otherwise the listing itself in pages of 500, each saved like any
	 * listing page, up to 2,000 designs. "Most viewed" orders the result by this site's views.
	 *
	 * @param array  $args Listing arguments (filters and sort), as the grid asks.
	 * @param string $sort The grid's sort ('', newest, style, popular).
	 * @return string[]|WP_Error Style numbers.
	 */
	public static function candidates( $line, $args, $sort ) {
		unset( $args['limit'], $args['offset'] );
		$args    = array_filter( $args );
		$filters = array_diff_key( $args, array( 'sortBy' => 1, 'order' => 1 ) );
		$styles  = array();
		if ( ! $filters && in_array( $sort, array( '', 'popular', 'style' ), true ) ) {
			$index = OM_Search::get_index( $line );
			if ( is_wp_error( $index ) ) {
				return $index;
			}
			$styles = array_values( array_unique( array_map( 'strval', wp_list_pluck( $index, 's' ) ) ) );
			if ( 'style' === $sort ) {
				usort( $styles, 'strnatcasecmp' );
			}
		} else {
			$offset = 0;
			do {
				$page = OM_Shortcodes::fetch_listing( $line, $args + array( 'limit' => 500, 'offset' => $offset ) );
				if ( is_wp_error( $page ) ) {
					if ( ! $styles ) {
						return $page;
					}
					break;
				}
				foreach ( (array) ( $page['products'] ?? array() ) as $product ) {
					if ( ! empty( $product['style_number'] ) ) {
						$styles[] = (string) $product['style_number'];
					}
				}
				$total   = (int) ( $page['total_count'] ?? 0 );
				$offset += 500;
			} while ( $offset < $total && $offset < 2000 );
			$styles = array_values( array_unique( $styles ) );
		}
		if ( 'popular' === $sort && class_exists( 'OM_Engage' ) ) {
			$views = OM_Engage::views( $line );
			$rank  = array_flip( $styles );
			usort(
				$styles,
				static function ( $a, $b ) use ( $views, $rank ) {
					$va = $views[ strtoupper( $a ) ] ?? 0;
					$vb = $views[ strtoupper( $b ) ] ?? 0;
					return $vb <=> $va ?: $rank[ $a ] <=> $rank[ $b ];
				}
			);
		}
		return $styles;
	}

	/**
	 * Quotes the fill may ask this minute: $cap less the site's own calls this minute (background
	 * jobs, the admin, the REST API), and never past OM_API_Client's busy point for all calls.
	 */
	private static function room( $cap ) {
		$calls = OM_API_Client::this_minute();
		$busy  = OM_API_Client::budget()['busy'];
		return max( 0, min( (int) $cap - $calls['own'], $busy - $calls['n'] ) );
	}

	/** Time for another quote in this run, and Overnight Mountings still answering. */
	private static function may_ask() {
		return OM_API_Client::time_left() >= 4 && ! OM_API_Client::paused() && ! OM_API_Client::prices_paused();
	}

	/**
	 * Fill the lists: the designs the lines' lists don't have yet (the line with the fewest missing
	 * first), then the oldest answers again, while this run has time.
	 *
	 * @param string[] $lines Product lines with catalog pages in use.
	 * @param int      $max   Quotes to ask at most.
	 * @return array [ asked => quotes asked of Overnight Mountings, copied => card prices copied ].
	 */
	public static function fill( $lines, $max = self::PER_RUN ) {
		$done = array( 'asked' => 0, 'copied' => 0 );
		if ( ! function_exists( 'om_markup_is_configured' ) || ! om_markup_is_configured() ) {
			return $done;
		}
		// The login's allowance is shared (and its size unknown): this run stays inside a few calls a
		// minute for the site's own work, and stops where visitors' pages would start using saved
		// copies (OM_API_Client::BUSY_CALLS). Before 1.55 visitors' calls counted against the few, so
		// on a busy site the fill hardly ran and the saved prices grew old.
		$cap  = (int) apply_filters( 'om_price_fill_calls_per_minute', self::CALLS_PER_MINUTE );
		$max  = min( (int) apply_filters( 'om_price_fill_per_run', $max ), self::room( $cap ) );
		$now  = time();
		$work = array();
		foreach ( array_unique( array_map( 'sanitize_title', (array) $lines ) ) as $line ) {
			if ( '' === $line || 'in-stock' === $line ) {
				continue;
			}
			$styles = self::line_styles( $line );
			if ( ! $styles ) {
				continue;
			}
			self::prune( $line, $styles );
			$map     = self::map( $line );
			$missing = array();
			$stale   = array();
			foreach ( $styles as $style ) {
				$key = strtoupper( $style );
				if ( ! isset( $map[ $key ] ) ) {
					$missing[] = $style;
					continue;
				}
				list( $price, $time ) = self::parse( $map[ $key ] );
				if ( $now - $time > ( $price < 0 ? self::RETRY : self::REFRESH ) ) {
					$stale[] = array( $time, $style );
				}
			}
			$work[ $line ] = array( 'missing' => $missing, 'stale' => $stale );
		}

		// The line closest to complete first, so its filter can show soonest.
		uasort(
			$work,
			static function ( $a, $b ) {
				return count( $a['missing'] ) <=> count( $b['missing'] );
			}
		);
		$queue = array();
		foreach ( $work as $line => $w ) {
			foreach ( $w['missing'] as $style ) {
				$queue[] = array( $line, $style );
			}
		}
		$stale = array();
		foreach ( $work as $line => $w ) {
			foreach ( $w['stale'] as $row ) {
				$stale[] = array( $row[0], $line, $row[1] );
			}
		}
		usort(
			$stale,
			static function ( $a, $b ) {
				return $a[0] <=> $b[0];
			}
		);
		foreach ( $stale as $row ) {
			$queue[] = array( $row[1], $row[2] );
		}

		foreach ( $queue as $item ) {
			list( $line, $style ) = $item;
			// A card price saved in the last 12 hours answers without a call.
			$saved = OM_API_Client::saved_card_price( $line, $style );
			if ( false !== $saved ) {
				$known = self::get( $line, $style );
				if ( ! $known || $now - $known[1] > self::CARD_AGE ) {
					self::record( $line, $style, $saved, $now - self::CARD_AGE );
					$done['copied']++;
					continue;
				}
			}
			if ( $done['asked'] >= $max || ! self::may_ask() ) {
				break;
			}
			if ( $done['asked'] ) {
				usleep( self::GAP_MS * 1000 );
			}
			// Asks Overnight Mountings, caches the card price and notes the answer here (see get_card_price).
			OM_API_Client::get_card_price( $line, $style );
			$done['asked']++;
		}
		self::save();
		// Each line's groups worked out again when due, so a line's Price group turns on (and cached
		// pages are emptied) even if every catalog view meanwhile came from the page cache.
		foreach ( array_keys( $work ) as $line ) {
			self::options( $line );
		}
		return $done;
	}

	/** Lines whose lists to fill from the admin route: every line with a built search index. */
	public static function index_lines() {
		$out = array();
		foreach ( array_keys( OM_Shortcodes::line_labels() ) as $line ) {
			if ( 'in-stock' !== $line && null !== OM_Search::cached_index( $line ) ) {
				$out[] = $line;
			}
		}
		return $out;
	}

	/** Each line's progress, for the connection report. */
	public static function report() {
		$out = array();
		foreach ( self::index_lines() as $line ) {
			$c = self::coverage( $line );
			if ( ! $c ) {
				continue;
			}
			$out[ $line ] = array(
				'designs'  => $c['designs'],
				'answered' => $c['answered'],
				'priced'   => $c['priced'],
				'share'    => $c['designs'] ? round( $c['answered'] / $c['designs'], 3 ) : 0,
				'oldest'   => $c['oldest'] ? gmdate( 'Y-m-d H:i', $c['oldest'] ) . ' UTC' : null,
				'groups'   => array_keys( self::options( $line ) ),
			);
		}
		return $out;
	}

	public static function register_routes() {
		// POST /wp-json/om-catalog/v1/price-fill (admins): one fill run now, for every line with an index.
		register_rest_route(
			'om-catalog/v1',
			'/price-fill',
			array(
				'methods'             => 'POST',
				'callback'            => static function ( WP_REST_Request $request ) {
					OM_API_Client::set_time_budget( 25 );
					$max  = max( 1, min( self::CALLS_PER_MINUTE, (int) ( $request->get_param( 'max' ) ?: self::PER_RUN ) ) );
					$done = self::fill( self::index_lines(), $max );
					return rest_ensure_response(
						$done + array(
							'paused'        => OM_API_Client::paused(),
							'prices_paused' => OM_API_Client::prices_paused(),
							'calls'         => array_slice( OM_API_Client::calls(), 0, 3, true ),
							'lines'         => self::report(),
						)
					);
				},
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
			)
		);
	}
}

add_action( 'rest_api_init', array( 'OM_Prices', 'register_routes' ) );
