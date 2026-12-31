<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Keyword search for the catalog.
 *
 * Overnight Mountings' API has no text search (only exact style numbers),
 * so each product line gets a small local index: style number, title,
 * carat/variant name and first image of every design, built by walking the
 * listing 500 products per call and cached for 12 hours. Searches and
 * as-you-type suggestions then run against that index without API calls.
 */
class OM_Search {

	/** Safety cap on how much of a line is indexed (API calls = cap / 500). */
	const MAX_INDEXED = 6000;

	/**
	 * Words that don't say which design is meant ("classic diamond bangle", "14k gold earrings"):
	 * every design is diamond jewelry made in every metal. Left out when other words remain.
	 */
	const GENERIC = array( 'a', 'an', 'and', 'the', 'of', 'for', 'with', 'in', 'on', 'my', 'her', 'his', 'diamond', 'classic', 'fine', 'jewelry', 'jewellery', 'piece', 'style', 'design', 'real', 'genuine', 'lady', 'ladies', 'woman', 'women', 'womens', 'gold', 'white', 'yellow', 'rose', 'platinum', 'silver', 'sterling', 'metal', 'karat', 'kt', '10k', '14k', '18k', '10kt', '14kt', '18kt', 'setting', 'mounting', 'semi', 'mount' );

	/** Words a line answers to besides its own name ("wedding ring" → wedding bands). */
	const LINE_WORDS = array(
		'engagement-rings' => array( 'bridal', 'proposal' ),
		'wedding-bands'    => array( 'ring' ),
	);

	/**
	 * Words people search with for a kind of design the catalog files under another name:
	 * the categories to try, in order (a colored stone or a birthstone is a "Color" design,
	 * a mother's ring holds birthstones).
	 */
	const ALIASES = array(
		'sapphire'   => array( 'color' ),
		'ruby'       => array( 'color' ),
		'emerald'    => array( 'color' ),
		'gemstone'   => array( 'color' ),
		'gem'        => array( 'color' ),
		'colored'    => array( 'color' ),
		'coloured'   => array( 'color' ),
		'colour'     => array( 'color' ),
		'birthstone' => array( 'mother', 'color' ),
		'huggy'      => array( 'huggie' ),
		'dangle'     => array( 'dangle', 'drop' ),
	);

	private static $instance = null;

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( 'wp_ajax_om_suggest', array( $this, 'handle_suggest' ) );
		add_shortcode( 'om_search', array( $this, 'shortcode' ) );
		add_action( 'wp_ajax_nopriv_om_suggest', array( $this, 'handle_suggest' ) );
		add_action( 'rest_api_init', array( $this, 'register_check_route' ) );
	}

	/**
	 * GET /wp-json/om-catalog/v1/search-check?q=…[&line=…][&word=…] (admins only, read only):
	 * what a search means in each line (the category or whole line a catalog page shows for it)
	 * and what the words find in designs' names; with word=, how many names hold that word.
	 */
	public function register_check_route() {
		register_rest_route(
			'om-catalog/v1',
			'/search-check',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'check' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
			)
		);
	}

	public static function check( WP_REST_Request $request ) {
		$q     = sanitize_text_field( (string) $request->get_param( 'q' ) );
		$word  = self::normalize( sanitize_text_field( (string) $request->get_param( 'word' ) ) );
		$only  = sanitize_title( (string) $request->get_param( 'line' ) );
		$lines = '' !== $only ? array( $only ) : array_diff( array_keys( OM_Shortcodes::line_labels() ), array( 'in-stock' ) );
		$out   = array( 'q' => $q, 'line_for' => '' !== $q ? self::line_for( $q ) : '', 'lines' => array() );
		foreach ( $lines as $line ) {
			$styles = self::categories( $line, true );
			$row    = array();
			if ( '' !== $q ) {
				$meant         = self::understand( $q, $line, $styles );
				$row['meant']  = $meant ? array(
					'all'      => $meant['all'],
					'category' => '' !== $meant['style'] ? (string) ( $styles[ $meant['style'] ] ?? $meant['style'] ) : '',
					'filter'   => $meant['style'],
				) : null;
				$hits          = self::search( $line, $q );
				$row['names']  = is_wp_error( $hits ) ? $hits->get_error_message() : count( $hits );
				$row['sample'] = is_wp_error( $hits ) ? array() : array_slice( wp_list_pluck( $hits, 'title' ), 0, 5 );
			}
			if ( '' !== $word ) {
				$index = self::get_index( $line );
				if ( is_wp_error( $index ) ) {
					$row['word'] = $index->get_error_message();
				} else {
					$with = array_values(
						array_filter(
							$index,
							static function ( $r ) use ( $word ) {
								return false !== strpos( self::normalize( $r['t'] . ' ' . $r['v'] ), $word );
							}
						)
					);
					$row['word']        = count( $with );
					$row['word_sample'] = array_slice( array_values( array_unique( wp_list_pluck( $with, 't' ) ) ), 0, 8 );
				}
			}
			$row['categories'] = count( $styles );
			$out['lines'][ $line ] = $row;
		}
		return rest_ensure_response( $out );
	}

	/**
	 * The line's search index: a list of [ s => style, t => title,
	 * v => variant, i => image URL ].
	 *
	 * @return array|WP_Error
	 */
	public static function get_index( $line ) {
		$key    = 'om_index_' . md5( $line );
		$cached = get_transient( $key );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		$done = self::continue_build( $line );
		if ( true === $done ) {
			$built = get_transient( $key );
			if ( is_array( $built ) ) {
				return $built;
			}
		}
		return is_wp_error( $done ) ? $done : new WP_Error( 'om_index_building', __( 'Search is warming up, please try again in a moment.', 'om-catalog' ) );
	}

	/** The line's index when it's built and saved, without building it (no call), else null. */
	public static function cached_index( $line ) {
		$cached = get_transient( 'om_index_' . md5( $line ) );
		return is_array( $cached ) ? $cached : null;
	}

	/** A new index for the line is part-way built (the background refresh carries on with it). */
	public static function building( $line ) {
		return is_array( get_transient( 'om_index_' . md5( $line ) . '_wip' ) );
	}

	/**
	 * Build (or rebuild) the line's index as far as this request's time for Overnight Mountings
	 * allows (see OM_API_Client::time_left()). Progress is kept, so the next search or background
	 * refresh carries on where this one stopped instead of starting again, and the current index
	 * stays in use until the new one is complete. A big line takes up to 12 calls of 500
	 * designs: in one request that can be longer than hosts allow (WP Engine stops requests at
	 * 60 seconds).
	 *
	 * @return true|false|WP_Error True when complete, false when not yet (or another request is
	 *                             building it), a WP_Error when Overnight Mountings said no.
	 */
	public static function continue_build( $line ) {
		$key = 'om_index_' . md5( $line );
		// Another request is building this index: don't walk the catalog twice at once.
		if ( get_transient( $key . '_lock' ) ) {
			return false;
		}
		set_transient( $key . '_lock', 1, MINUTE_IN_SECONDS );

		$wip = get_transient( $key . '_wip' );
		$wip = is_array( $wip ) && isset( $wip['offset'], $wip['index'] ) ? $wip : array( 'offset' => 0, 'index' => array() );
		$limit = 500;
		do {
			if ( OM_API_Client::time_left() < 8 ) {
				set_transient( $key . '_wip', $wip, 6 * HOUR_IN_SECONDS );
				delete_transient( $key . '_lock' );
				return false;
			}
			$page = OM_API_Client::get_products( $line, array( 'limit' => $limit, 'offset' => (int) $wip['offset'] ) );
			if ( is_wp_error( $page ) ) {
				set_transient( $key . '_wip', $wip, 6 * HOUR_IN_SECONDS );
				delete_transient( $key . '_lock' );
				return OM_API_Client::skipped( $page ) ? false : $page;
			}
			foreach ( (array) ( $page['products'] ?? array() ) as $product ) {
				if ( empty( $product['style_number'] ) ) {
					continue;
				}
				$wip['index'][] = array(
					's' => (string) $product['style_number'],
					't' => (string) ( $product['title'] ?? '' ),
					'v' => (string) ( $product['variant_name'] ?? '' ),
					// The photo a card shows (the default metal colour's).
					'i' => function_exists( 'om_card_images' ) ? (string) om_card_images( $product )[0] : ( ! empty( $product['images'][0] ) ? om_image_url( $product['images'][0] ) : '' ),
				);
			}
			$total          = (int) ( $page['total_count'] ?? 0 );
			$wip['offset'] += $limit;
		} while ( $wip['offset'] < $total && $wip['offset'] < self::MAX_INDEXED );

		set_transient( $key, $wip['index'], 12 * HOUR_IN_SECONDS );
		delete_transient( $key . '_wip' );
		delete_transient( $key . '_lock' );
		return true;
	}

	/** Lower-case, accent-free, single-spaced text for matching. */
	private static function normalize( $text ) {
		$text = strtolower( remove_accents( (string) $text ) );
		return trim( preg_replace( '/\s+/', ' ', $text ) );
	}

	/** The words of a text: letters, digits and the joins inside a word ("4-prong", "6x4", "1.5"). */
	private static function words( $text ) {
		$text = str_replace( array( "'", '’' ), '', self::normalize( $text ) );
		return array_values( array_filter( preg_split( '/[^a-z0-9.\-+]+/', $text ), 'strlen' ) );
	}

	/** The forms a word may take in a name: itself and its singular ("hoops" → "hoop", "huggies" → "huggie"). */
	private static function forms( $word ) {
		$forms = array( $word );
		$len   = strlen( $word );
		if ( $len > 3 && 's' === substr( $word, -1 ) && 'ss' !== substr( $word, -2 ) ) {
			$forms[] = substr( $word, 0, -1 );
			if ( preg_match( '/(ches|shes|sses|xes)$/', $word ) ) {
				$forms[] = substr( $word, 0, -2 );
			}
			if ( 'ies' === substr( $word, -3 ) ) {
				$forms[] = substr( $word, 0, -3 ) . 'y';
			}
		}
		return array_values( array_unique( $forms ) );
	}

	/** Does the word (or its singular) start one of these words? */
	private static function word_in( $word, $words ) {
		foreach ( self::forms( $word ) as $form ) {
			foreach ( $words as $w ) {
				if ( 0 === strpos( $w, $form ) ) {
					return true;
				}
			}
		}
		return false;
	}

	/** A search's words, without single letters and, when other words remain, without generic ones. */
	private static function query_words( $query ) {
		$words = array_values(
			array_filter(
				self::words( $query ),
				static function ( $w ) {
					return strlen( $w ) > 1 || ctype_digit( $w );
				}
			)
		);
		$specific = array_values(
			array_filter(
				$words,
				static function ( $w ) {
					return ! in_array( $w, self::GENERIC, true ) && ! in_array( rtrim( $w, 's' ), self::GENERIC, true );
				}
			)
		);
		return array( 'all' => $words, 'specific' => $specific );
	}

	/** The words a line answers to: its name's ("engagement", "ring") and LINE_WORDS'. */
	public static function line_words( $line ) {
		$labels = class_exists( 'OM_Shortcodes' ) ? OM_Shortcodes::line_labels() : array();
		$name   = self::words( ( $labels[ $line ] ?? '' ) . ' ' . str_replace( '-', ' ', (string) $line ) );
		$out    = array();
		foreach ( $name as $w ) {
			$out[] = self::forms( $w )[ count( self::forms( $w ) ) > 1 ? 1 : 0 ];
		}
		return array_values( array_unique( array_merge( $out, self::LINE_WORDS[ $line ] ?? array() ) ) );
	}

	/**
	 * Splits a search's words into those naming the line itself and the rest. Words like
	 * "diamond" and "gold" count as naming nothing in particular: when only they and the line's
	 * name are left, 'all' is true (the whole line is meant).
	 *
	 * @param array  $words From query_words().
	 * @return array [ rest => words still to match, own => line words found, all => bool ]
	 */
	private static function own_words( $words, $line ) {
		$line_words = self::line_words( $line );
		$rest       = array();
		$own        = array();
		foreach ( $words['specific'] as $w ) {
			$is_own = false;
			foreach ( self::forms( $w ) as $form ) {
				foreach ( $line_words as $lw ) {
					// "eng" while still typing counts as "engagement".
					if ( $form === $lw || ( strlen( $form ) >= 3 && 0 === strpos( $lw, $form ) ) ) {
						$is_own = true;
					}
				}
			}
			if ( $is_own ) {
				$own[] = $w;
			} else {
				$rest[] = $w;
			}
		}
		if ( ! $words['specific'] && $words['all'] ) {
			// Only generic words ("diamond", "gold"): they are all there is to go on.
			return array( 'rest' => array(), 'own' => array(), 'all' => true, 'generic' => $words['all'] );
		}
		return array( 'rest' => $rest, 'own' => $own, 'all' => ! $rest && $own, 'generic' => array() );
	}

	/**
	 * What a search means in a line, for a catalog page to show it as its own filters would:
	 * a category the search names ("hoops", "tennis bracelet", "love knot ring", "halo engagement
	 * ring"), a shape ("oval halo"), or the whole line ("engagement rings", "gold earrings").
	 *
	 * @param string $query   What was typed.
	 * @param string $line    The line.
	 * @param array  $styles  The line's categories [ style filter value => label ].
	 * @param array  $shapes  Shapes the page can filter by [ value => label ].
	 * @return array|null [ style, shape, all ] or null when the search is for words in names.
	 */
	public static function understand( $query, $line, $styles = array(), $shapes = array() ) {
		$split = self::own_words( self::query_words( self::normalize( $query ) ), $line );
		if ( $split['all'] ) {
			return array( 'style' => '', 'shape' => '', 'all' => true );
		}
		$rest  = $split['rest'];
		$shape = '';
		foreach ( (array) $shapes as $value => $label ) {
			$shape_words = self::words( $label );
			if ( $shape_words && count( array_intersect( $shape_words, $rest ) ) === count( $shape_words ) ) {
				$shape = (string) $value;
				$rest  = array_values( array_diff( $rest, $shape_words ) );
				break;
			}
		}
		if ( ! $rest ) {
			return '' !== $shape ? array( 'style' => '', 'shape' => $shape, 'all' => false ) : null;
		}
		$style = self::category_for( $rest, $styles );
		return '' !== $style ? array( 'style' => $style, 'shape' => $shape, 'all' => false ) : null;
	}

	/**
	 * The category whose name holds every one of the words (as names or their singulars, or by
	 * ALIASES): an exact name first, then the name with the fewest other words.
	 */
	private static function category_for( $words, $styles ) {
		$tries = array( $words );
		foreach ( $words as $i => $w ) {
			foreach ( self::forms( $w ) as $form ) {
				foreach ( self::ALIASES[ $form ] ?? array() as $alias ) {
					$swap       = $words;
					$swap[ $i ] = $alias;
					$tries[]    = $swap;
				}
			}
		}
		foreach ( $tries as $try ) {
			$best      = '';
			$best_cost = PHP_INT_MAX;
			foreach ( (array) $styles as $value => $label ) {
				foreach ( array_merge( array( (string) $label ), explode( ',', (string) $value ) ) as $name ) {
					$name_words = self::words( $name );
					if ( ! $name_words ) {
						continue;
					}
					foreach ( $try as $w ) {
						if ( ! self::word_in( $w, $name_words ) ) {
							continue 2;
						}
					}
					$cost = count( $name_words ) - count( $try );
					if ( $cost < $best_cost || ( $cost === $best_cost && strlen( (string) $label ) < strlen( (string) ( $styles[ $best ] ?? '' ) ) ) ) {
						$best      = (string) $value;
						$best_cost = $cost;
					}
				}
			}
			if ( '' !== $best ) {
				return $best;
			}
		}
		return '';
	}

	/**
	 * A line's categories as its catalog page's filters list them [ style filter value => label ],
	 * subcategories included under their own name ("In Line / Tennis" is "Tennis").
	 *
	 * @param bool $fetch Ask Overnight Mountings when they aren't known yet.
	 */
	public static function categories( $line, $fetch = false ) {
		$out = array();
		foreach ( OM_API_Client::get_line_collections( $line, $fetch ) as $group ) {
			foreach ( (array) $group['options'] as $value => $label ) {
				$pos           = strpos( (string) $label, ' / ' );
				$out[ $value ] = false !== $pos ? substr( (string) $label, $pos + 3 ) : (string) $label;
			}
		}
		return $out;
	}

	/**
	 * Of a page's lines, the one a search names ("halo engagement ring" → engagement rings): the
	 * line with the most of its name in the search, all of it there; else the only line with
	 * part of its name there ("anniversary band" → wedding bands). '' when none is named.
	 */
	public static function line_named( $query, $lines ) {
		$words = self::query_words( self::normalize( $query ) )['specific'];
		$best  = '';
		$most  = 0;
		$part  = array();
		foreach ( (array) $lines as $line ) {
			$labels = class_exists( 'OM_Shortcodes' ) ? OM_Shortcodes::line_labels() : array();
			$name   = self::words( $labels[ $line ] ?? str_replace( '-', ' ', (string) $line ) );
			if ( ! $name ) {
				continue;
			}
			$found = 0;
			foreach ( $name as $nw ) {
				foreach ( $words as $w ) {
					if ( in_array( $nw, self::forms( $w ), true ) || in_array( self::forms( $nw )[ count( self::forms( $nw ) ) > 1 ? 1 : 0 ], self::forms( $w ), true ) ) {
						$found++;
						break;
					}
				}
			}
			if ( $found === count( $name ) && $found > $most ) {
				$best = (string) $line;
				$most = $found;
			} elseif ( $found ) {
				$part[ (string) $line ] = $found;
			}
		}
		if ( '' === $best && $part ) {
			arsort( $part );
			$top = array_values( $part );
			if ( 1 === count( $part ) || $top[0] > $top[1] ) {
				$best = (string) key( $part );
			}
		}
		return $best;
	}

	/**
	 * The line a search belongs to among all lines: the one it names, else the only one with a
	 * category it names (only categories already known). '' when it could be several or any.
	 */
	public static function line_for( $query ) {
		static $memo = array();
		$key = strtolower( (string) $query );
		if ( isset( $memo[ $key ] ) ) {
			return $memo[ $key ];
		}
		$lines = array_diff( array_keys( class_exists( 'OM_Shortcodes' ) ? OM_Shortcodes::line_labels() : array() ), array( 'in-stock' ) );
		$line  = self::line_named( $query, $lines );
		if ( '' === $line ) {
			$with = array();
			foreach ( $lines as $candidate ) {
				$meant = self::understand( $query, $candidate, self::categories( $candidate ) );
				if ( $meant && '' !== $meant['style'] ) {
					$with[] = (string) $candidate;
				}
			}
			$line = 1 === count( $with ) ? $with[0] : '';
		}
		$memo[ $key ] = $line;
		return $line;
	}

	/**
	 * "Popular searches" for a search box: on a page of one line, those that belong to it (or
	 * could be any line's), so an earrings page suggests "Hoops" and not "Tennis bracelet".
	 *
	 * @param string[] $lines The box's lines.
	 */
	public static function popular_for( $lines ) {
		$all   = function_exists( 'om_popular_searches' ) ? om_popular_searches( 0 ) : array();
		$lines = array_values( array_filter( (array) $lines ) );
		if ( count( $lines ) !== 1 ) {
			return array_slice( $all, 0, 8 );
		}
		$own = array_filter(
			$all,
			static function ( $term ) use ( $lines ) {
				$line = self::line_for( $term );
				if ( '' !== $line ) {
					return $line === $lines[0];
				}
				// A search for no line in particular ("sapphire"): here if it means something here.
				return null !== self::understand( $term, $lines[0], self::categories( $lines[0] ) );
			}
		);
		return array_slice( array_values( $own ), 0, 8 );
	}

	/**
	 * Search a line. Every word must appear in the title, style number or
	 * variant; exact and leading style-number matches rank first, then
	 * title-start matches.
	 *
	 * @return array|WP_Error Products shaped like API listing items.
	 */
	public static function search( $line, $query ) {
		$query = self::normalize( $query );
		if ( '' === $query ) {
			return array();
		}
		$index = self::get_index( $line );
		if ( is_wp_error( $index ) ) {
			return $index;
		}

		// The words that must match: the line's own name ("engagement ring" in the engagement
		// line) and words like "diamond" or "14k gold" say nothing more; when that leaves nothing,
		// every design in the line answers.
		$words = self::own_words( self::query_words( $query ), $line )['rest'];
		$results = array();
		foreach ( $index as $row ) {
			$style = self::normalize( $row['s'] );
			$title = self::normalize( $row['t'] );
			$name  = self::words( $title . ' ' . self::normalize( $row['v'] ) );
			foreach ( $words as $word ) {
				// A word matches the start of a word in the name ("hoop" finds "Hoops", "men"
				// doesn't find "women"), or any part of the style number.
				if ( ! self::word_in( $word, $name ) && false === strpos( $style, $word ) ) {
					continue 2;
				}
			}
			if ( $style === $query ) {
				$score = 0;
			} elseif ( 0 === strpos( $style, $query ) ) {
				$score = 1;
			} elseif ( 0 === strpos( $title, $query ) ) {
				$score = 2;
			} else {
				$score = 3;
			}
			$results[] = array( $score, $row );
		}

		usort(
			$results,
			static function ( $a, $b ) {
				return $a[0] <=> $b[0] ?: strnatcasecmp( $a[1]['t'], $b[1]['t'] );
			}
		);

		return array_map(
			static function ( $hit ) {
				$row = $hit[1];
				return array(
					'style_number' => $row['s'],
					'title'        => $row['t'],
					'variant_name' => $row['v'],
					'images'       => $row['i'] ? array( $row['i'] ) : array(),
				);
			},
			$results
		);
	}

	/**
	 * As-you-type suggestions for a catalog block. The block's signed
	 * attributes decide which lines may be searched.
	 */
	public function handle_suggest() {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- public read-only endpoint.
		$json = isset( $_POST['atts'] ) ? (string) wp_unslash( $_POST['atts'] ) : '';
		$sig  = isset( $_POST['sig'] ) ? (string) wp_unslash( $_POST['sig'] ) : '';
		$line = isset( $_POST['line'] ) ? sanitize_title( wp_unslash( $_POST['line'] ) ) : '';
		$q    = isset( $_POST['q'] ) ? sanitize_text_field( wp_unslash( $_POST['q'] ) ) : '';
		// phpcs:enable

		if ( '' === $json || ! hash_equals( OM_Shortcodes::sign_atts( $json ), $sig ) ) {
			wp_send_json_error( array( 'message' => 'Invalid catalog block.' ), 400 );
		}
		$atts   = json_decode( $json, true );
		$atts   = is_array( $atts ) ? $atts : array();
		$prices = 'no' !== ( $atts['suggest_prices'] ?? 'yes' ) && om_markup_is_configured();
		$block  = array_values( array_filter( array_map( 'sanitize_title', explode( ',', (string) ( ! empty( $atts['lines'] ) ? $atts['lines'] : ( $atts['line'] ?? '' ) ) ) ) ) );
		$scope  = (string) ( $atts['search_scope'] ?? 'line' );
		if ( mb_strlen( $q ) < 2 ) {
			wp_send_json_success( array( 'items' => array() ) );
		}

		// One line (the one being browsed), as before.
		if ( 'line' === $scope ) {
			if ( ! in_array( $line, $block, true ) ) {
				wp_send_json_success( array( 'items' => array() ) );
			}
			$hits = self::search( $line, $q );
			if ( is_wp_error( $hits ) ) {
				wp_send_json_success( array( 'items' => array(), 'message' => $hits->get_error_message() ) );
			}
			$items = array();
			foreach ( array_slice( $hits, 0, 6 ) as $product ) {
				$items[] = self::item( $line, $product );
			}
			wp_send_json_success(
				array(
					'items'  => $items,
					'total'  => count( $hits ),
					// "From $X" is filled in right after, from the same
					// cached starting prices the listing cards use.
					'prices' => $prices,
				)
			);
		}

		// Several lines, grouped: this block's lines ("block") or every
		// product line Overnight Mountings has ("all").
		$lines  = 'all' === $scope ? array_keys( OM_Shortcodes::line_labels() ) : $block;
		$labels = OM_Shortcodes::line_labels();
		$result = self::search_lines( $lines, $q, 'all' === $scope && count( $lines ) > 4 ? 3 : 4 );
		$groups = array();
		foreach ( $result['groups'] as $group ) {
			$groups[] = array(
				'line'    => $group['line'],
				'label'   => $labels[ $group['line'] ] ?? ucwords( str_replace( '-', ' ', $group['line'] ) ),
				'total'   => $group['total'],
				'inBlock' => in_array( $group['line'], $block, true ),
				'items'   => array_map(
					static function ( $product ) use ( $group ) {
						return self::item( $group['line'], $product );
					},
					$group['items']
				),
			);
		}
		$results_page = ! empty( $atts['results_page'] ) ? get_permalink( (int) $atts['results_page'] ) : '';
		wp_send_json_success(
			array(
				'groups'     => $groups,
				'total'      => $result['total'],
				'prices'     => $prices,
				'warming'    => $result['pending'] > 0,
				'resultsUrl' => $results_page ? $results_page : '',
			)
		);
	}

	/** One suggestion, as the script shows it. */
	private static function item( $line, $product ) {
		return array(
			'title'   => $product['title'],
			'variant' => $product['variant_name'],
			'style'   => $product['style_number'],
			'image'   => $product['images'][0] ?? '',
			'url'     => om_product_url( $line, $product['style_number'] ),
			'line'    => $line,
		);
	}

	/**
	 * Search several lines and group the hits by line: best match first,
	 * then the lines with most results. Uses the cached indexes; a line
	 * whose index isn't built yet is built (at most one per request, so a
	 * cold site stays responsive) and reported as pending otherwise.
	 *
	 * @return array [ groups => [ line, total, items ], total, pending ]
	 */
	public static function search_lines( $lines, $query, $per_group = 4 ) {
		$groups  = array();
		$total   = 0;
		$pending = 0;
		$built   = 0;
		foreach ( array_unique( array_filter( (array) $lines ) ) as $line ) {
			if ( ! is_array( get_transient( 'om_index_' . md5( $line ) ) ) ) {
				if ( $built >= 1 ) {
					$pending++;
					continue;
				}
				$built++;
			}
			$hits = self::search( $line, $query );
			if ( is_wp_error( $hits ) ) {
				$pending++;
				continue;
			}
			if ( ! $hits ) {
				continue;
			}
			$exact    = 0 === strcasecmp( (string) $hits[0]['style_number'], trim( (string) $query ) );
			$groups[] = array(
				'line'  => $line,
				'total' => count( $hits ),
				'items' => array_slice( $hits, 0, $per_group ),
				'rank'  => $exact ? 0 : 1,
			);
			$total += count( $hits );
		}
		usort(
			$groups,
			static function ( $a, $b ) {
				return $a['rank'] <=> $b['rank'] ?: $b['total'] <=> $a['total'];
			}
		);
		return array(
			'groups'  => $groups,
			'total'   => $total,
			'pending' => $pending,
		);
	}

	/**
	 * [om_search] — a search box on its own (e.g. in the header) that
	 * searches every product line, or the lines given, with suggestions
	 * grouped by line. "See all" and Enter go to the results page: a page
	 * with an OM Product Catalog widget showing those lines.
	 *
	 * @param array $atts lines (comma list; empty = all), results_page (page
	 *                    ID; empty = Settings > Search), placeholder,
	 *                    suggest_prices (yes|no), button (yes|no),
	 *                    suggest_viewed (0-8).
	 */
	public function shortcode( $atts ) {
		return self::render_box( (array) $atts );
	}

	public static function render_box( $atts ) {
		$atts = shortcode_atts(
			array(
				'lines'          => '',
				'results_page'   => '',
				'placeholder'    => '',
				'suggest_prices' => 'yes',
				'button'         => 'yes',
				// Recently viewed designs shown when the box is empty (0 = off).
				'suggest_viewed' => 4,
			),
			$atts,
			'om_search'
		);
		wp_enqueue_style( 'om-catalog-css' );
		wp_enqueue_script( 'om-catalog-js' );

		$results = (int) ( '' !== (string) $atts['results_page'] ? $atts['results_page'] : get_option( 'om_search_results_page', 0 ) );
		$signed  = array(
			'lines'          => implode( ',', array_filter( array_map( 'sanitize_title', explode( ',', (string) $atts['lines'] ) ) ) ),
			'search_scope'   => '' === trim( (string) $atts['lines'] ) ? 'all' : 'block',
			'results_page'   => $results,
			'suggest_prices' => 'no' === $atts['suggest_prices'] ? 'no' : 'yes',
		);
		$json        = wp_json_encode( $signed );
		$action      = $results ? get_permalink( $results ) : '';
		$placeholder = '' !== trim( (string) $atts['placeholder'] ) ? $atts['placeholder'] : __( 'Search rings, bands, style numbers…', 'om-catalog' );
		$input_id    = 'om-q-' . wp_rand( 1000, 9999 );

		ob_start();
		?>
		<div class="om-catalog-wrap om-search-standalone<?php echo esc_attr( om_refined_class() ); ?>" data-om-atts="<?php echo esc_attr( $json ); ?>" data-om-sig="<?php echo esc_attr( OM_Shortcodes::sign_atts( $json ) ); ?>">
			<form class="om-search<?php echo 'no' === $atts['button'] ? ' om-search--no-button' : ''; ?>" role="search" action="<?php echo esc_url( $action ); ?>" method="get" data-om-line="" data-om-scope="<?php echo esc_attr( $signed['search_scope'] ); ?>" data-om-viewed="<?php echo esc_attr( (string) max( 0, min( 8, (int) $atts['suggest_viewed'] ) ) ); ?>"<?php echo 'no' !== $signed['suggest_prices'] && om_markup_is_configured() ? ' data-om-priced="1"' : ''; ?>>
				<input type="hidden" name="om_line" value="" class="om-search-line" disabled />
				<label class="screen-reader-text" for="<?php echo esc_attr( $input_id ); ?>"><?php esc_html_e( 'Search the catalog', 'om-catalog' ); ?></label>
				<span class="om-search-icon" aria-hidden="true"></span>
				<input id="<?php echo esc_attr( $input_id ); ?>" class="om-search-input" type="text" inputmode="search" name="om_q" placeholder="<?php echo esc_attr( $placeholder ); ?>" autocomplete="off" role="combobox" aria-expanded="false" aria-autocomplete="list" aria-controls="<?php echo esc_attr( $input_id ); ?>-list" enterkeyhint="search" />
				<button class="om-search-clear" type="button" aria-label="<?php esc_attr_e( 'Clear search', 'om-catalog' ); ?>" hidden></button>
				<?php if ( 'no' !== $atts['button'] ) : ?>
					<button class="om-search-submit" type="submit"><?php esc_html_e( 'Search', 'om-catalog' ); ?></button>
				<?php endif; ?>
				<ul class="om-suggest" id="<?php echo esc_attr( $input_id ); ?>-list" role="listbox" hidden></ul>
			</form>
		</div>
		<?php
		return ob_get_clean();
	}
}
