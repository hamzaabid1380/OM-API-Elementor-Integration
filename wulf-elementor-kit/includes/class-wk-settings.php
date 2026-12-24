<?php
/**
 * Site-wide kit settings: business details, opening hours, brand colors and fonts, site header/footer, reviews.
 * Widgets read these as their defaults, so a phone number or an hour changes everywhere at once.
 *
 * @package WulfKit
 */

defined( 'ABSPATH' ) || exit;

class WK_Settings {

	const OPTION = 'wk_settings';

	/** @var array|null */
	private static $cache = null;

	public static function defaults() {
		return array(
			'name'          => 'Wulf Diamond Jewelers',
			'phone'         => '(219) 247-7082',
			'phone2'        => '(219) 400-7817',
			// What the second number is for ("Buying gold & diamonds"), shown before it in the footer.
			'phone2_label'  => '',
			'email'         => '',
			'address'       => '10460 Broadway, Crown Point, IN 46307',
			'address_note'  => 'Crown Village · serving all of Lake County',
			'maps_url'      => 'https://www.google.com/maps/search/?api=1&query=Wulf+Diamond+Jewelers+10460+Broadway+Crown+Point+IN+46307',
			// The map in the Visit sections (a section can choose its own in Elementor).
			'visit_map'     => 'google',
			'map_zoom'      => '16',
			'schema'        => '1',
			'geo'           => '',
			'price_range'   => '',
			// For Google: the year the business began, its founder, and the towns it serves.
			'founded'       => '1971',
			'founder'       => 'Tom Moriarty',
			'area_served'   => "Crown Point, IN\nMerrillville, IN\nSchererville, IN\nValparaiso, IN\nLake County, IN",
			'profiles'      => '',
			'store_img'     => '',
			'owner_img'     => '',
			'timezone'      => 'America/Chicago',
			'hours'         => array(
				0 => array( 'closed' => '1', 'open' => '10:00', 'close' => '16:00' ),
				1 => array( 'closed' => '', 'open' => '10:00', 'close' => '18:00' ),
				2 => array( 'closed' => '', 'open' => '10:00', 'close' => '18:00' ),
				3 => array( 'closed' => '', 'open' => '10:00', 'close' => '18:00' ),
				4 => array( 'closed' => '', 'open' => '10:00', 'close' => '18:00' ),
				5 => array( 'closed' => '', 'open' => '10:00', 'close' => '18:00' ),
				6 => array( 'closed' => '', 'open' => '10:00', 'close' => '17:00' ),
			),
			'c_bg'          => '#ffffff',
			'c_ivory'       => '#f7f5f1',
			'c_line'        => '#e7e4de',
			'c_ink'         => '#0f1217',
			'c_text'        => '#262a31',
			'c_sub'         => '#5a5f67',
			'c_night'       => '#0b0e14',
			'c_gold'        => '#d6b97f',
			'c_gold_deep'   => '#b8955a',
			'c_gold_ink'    => '#7a5b24',
			'c_gold_hd'     => '#a27d39',
			'font_serif'    => 'Fraunces',
			'font_sans'     => 'Manrope',
			'google_fonts'  => '1',
			'calm_all'      => '',
			'look'          => 'night',
			'corners'       => 'auto',
			'frames'        => 'case',
			'day_header'    => 'black',
			'cut_size'      => 'medium',
			'mark'          => 'WULF ◆ 1971',
			// The spotlight on page banners: where (shop pages, every banner, off) and how (dark showroom, warm light, the
			// original gold spotlight of 1.26, or none).
			'spot_where'    => 'shop',
			'spot_look'     => 'dark',
			'turn_speed'    => '0.6',
			'radius'        => '10',
			'max_width'     => '1240',
			'tray'          => '1',
			'actbar'        => '1',
			'book_pill'     => '1',
			'assistant_home' => '1',
			'act_call'      => 'Call',
			'act_book'      => 'Book a free consultation',
			'act_dir'       => 'Directions',
			'act_text'      => 'Text',
			// A number that takes text messages: the phone bar then shows Call · Text · Book.
			'sms'           => '',
			// Returning visitors with saved designs get a slim reminder.
			'welcome'       => '1',
			'book_url'      => '#visit',
			'book_panel'    => '1',
			'book_style'    => 'popup',
			'book_img'      => '',
			'book_points'   => "Free, no obligation\nGIA-certified jeweler\nIndependent since 1971",
			'book_title'    => 'Book your free consultation',
			'book_sub'      => 'Free, no obligation. We\'ll confirm by call or text.',
			'book_topics'   => "Engagement ring | Any inspiration photos you love\nWedding bands | Your engagement ring, so we can match it\nCustom design | Sketches, photos or a family stone\nRepair | The piece that needs work\nAppraisal | The piece and any grading reports\nSelling | The pieces you want to sell and a photo ID",
			'book_done'     => 'We\'ll confirm your visit on {day} ({time}) by {pref} within one business day.',
			// After a booking request, open the Thank You page (where the ad and analytics tags count bookings).
			'book_thanks'   => '1',
			'track'         => '1',
			// Tracking code the kit puts on every page: a Tag Manager container, and a GA4 property not in it.
			'gtm_id'        => '',
			'ga4_id'        => '',
			// Next to the Book buttons: the rating, a short matching review, the promises.
			'assure'        => '1',
			'g_rating'      => '',
			'g_count'       => '',
			'g_url'         => 'https://share.google/ZIKvRTnr9JcbLdgex',
			'g_quotes'      => '',
			'g_live_quotes' => '1',
			'promises'      => "GIA-certified jeweler\nFree cleaning & inspection\nRepairs done in-house\nIndependent since 1971",
			'promises_url'  => '',
			'to_om_leads'   => '1',
			'header_tpl'    => '',
			'footer_tpl'    => '',
			// Another reviews plugin's shortcode: every Reviews section shows that plugin's widget.
			'reviews_shortcode' => '',
			'featurable_id' => '',
			'google_key'    => '',
			'google_place'  => '',
			'reviews_hours' => '12',
			'om_media'      => 'https://overnightmountings.s3.amazonaws.com/',
			// The full brand films with sound ("Watch the film"), from the Media Library or any link.
			'film_motion'   => '',
			'film_suitcase' => '',
			// A page shown (with a 404 status) when an address doesn't exist; empty uses the theme's.
			'not_found_page' => '',
			// Blog posts in the kit's look: a title banner, the article, a booking strip and related posts.
			'post_layout'   => '1',
			// The order of the blog's topic links: category slugs, those listed first; empty is most posts first.
			'blog_topics'   => '',
			// Wulf Kit › Settings over the REST API (administrators only), for setting a site up remotely.
			'remote_setup'  => '1',
		);
	}

	public static function all() {
		if ( null === self::$cache ) {
			$saved       = get_option( self::OPTION, array() );
			self::$cache = self::merge( self::defaults(), is_array( $saved ) ? $saved : array() );
		}
		return self::$cache;
	}

	public static function get( $key, $fallback = '' ) {
		$all = self::all();
		return isset( $all[ $key ] ) && '' !== $all[ $key ] ? $all[ $key ] : $fallback;
	}

	private static function merge( $def, $saved ) {
		foreach ( $saved as $k => $v ) {
			if ( isset( $def[ $k ] ) && is_array( $def[ $k ] ) && is_array( $v ) ) {
				$def[ $k ] = self::merge( $def[ $k ], $v );
			} elseif ( array_key_exists( $k, $def ) ) {
				$def[ $k ] = $v;
			}
		}
		return $def;
	}

	/** Booking topics from the settings textarea: [ [ topic, what to bring ], ... ]. */
	public static function book_topics() {
		$out = array();
		foreach ( preg_split( '/\r\n|\r|\n/', (string) self::get( 'book_topics' ) ) as $line ) {
			$p = array_map( 'trim', explode( '|', $line, 2 ) );
			if ( '' !== $p[0] ) {
				$out[] = array( $p[0], $p[1] ?? '' );
			}
		}
		return $out;
	}

	/** "(219) 247-7082" -> "tel:+12192477082". */
	public static function tel( $phone = null ) {
		$d = preg_replace( '/\D+/', '', null === $phone ? self::get( 'phone' ) : $phone );
		if ( 10 === strlen( $d ) ) {
			$d = '1' . $d;
		}
		return $d ? 'tel:+' . $d : '';
	}

	/** The number for texts as an "sms:" link, or '' when none is set. */
	public static function sms() {
		$t = self::tel( (string) self::get( 'sms' ) );
		return '' === trim( (string) self::get( 'sms' ) ) || '' === $t ? '' : 'sms:' . substr( $t, 4 );
	}

	/** Hours as [day => [openHour, closeHour]] (null when closed), for the script. */
	public static function hours_for_js() {
		$out = array();
		foreach ( self::get( 'hours' ) as $d => $h ) {
			if ( ! empty( $h['closed'] ) ) {
				$out[ (int) $d ] = null;
				continue;
			}
			$out[ (int) $d ] = array( self::to_hour( $h['open'] ), self::to_hour( $h['close'] ) );
		}
		ksort( $out );
		return array_values( $out + array_fill( 0, 7, null ) );
	}

	private static function to_hour( $hm ) {
		$p = explode( ':', (string) $hm );
		return round( (int) $p[0] + ( isset( $p[1] ) ? (int) $p[1] / 60 : 0 ), 3 );
	}

	/** "10 am", "5:30 pm". */
	public static function hfmt( $hm ) {
		$p = explode( ':', (string) $hm );
		$h = (int) $p[0];
		$m = isset( $p[1] ) ? (int) $p[1] : 0;
		$s = ( $h % 12 ? $h % 12 : 12 ) . ( $m ? ':' . str_pad( (string) $m, 2, '0', STR_PAD_LEFT ) : '' );
		return $s . ( $h >= 12 ? ' pm' : ' am' );
	}

	/** One-line summary like "Mon–Fri 10–6 · Sat 10–5". */
	public static function hours_summary() {
		$days  = array( 1 => 'Mon', 2 => 'Tue', 3 => 'Wed', 4 => 'Thu', 5 => 'Fri', 6 => 'Sat', 0 => 'Sun' );
		$h     = self::get( 'hours' );
		$short = static function ( $hm ) {
			$p = explode( ':', (string) $hm );
			$x = (int) $p[0] % 12 ? (int) $p[0] % 12 : 12;
			return $x . ( ! empty( $p[1] ) && '00' !== $p[1] ? ':' . $p[1] : '' );
		};
		$groups = array();
		foreach ( $days as $d => $label ) {
			$key = empty( $h[ $d ]['closed'] ) ? $short( $h[ $d ]['open'] ) . '–' . $short( $h[ $d ]['close'] ) : '';
			if ( '' === $key ) {
				continue;
			}
			$last = count( $groups ) - 1;
			if ( $last >= 0 && $groups[ $last ]['key'] === $key && $groups[ $last ]['to'] === self::prev( $d ) ) {
				$groups[ $last ]['to'] = $d;
				$groups[ $last ]['to_l'] = $label;
			} else {
				$groups[] = array( 'key' => $key, 'from_l' => $label, 'to' => $d, 'to_l' => $label );
			}
		}
		$parts = array();
		foreach ( $groups as $g ) {
			$parts[] = ( $g['from_l'] === $g['to_l'] ? $g['from_l'] : $g['from_l'] . '–' . $g['to_l'] ) . ' ' . $g['key'];
		}
		return implode( ' · ', $parts );
	}

	private static function prev( $d ) {
		return 1 === $d ? -1 : ( 0 === $d ? 6 : $d - 1 );
	}

	/* ---------- Admin page ---------- */

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register' ) );
		add_action( 'init', array( __CLASS__, 'upgrade' ), 5 );
		add_action( 'add_option_' . self::OPTION, array( __CLASS__, 'flush' ) );
		add_action( 'update_option_' . self::OPTION, array( __CLASS__, 'flush' ) );
	}

	/** Forget the settings read so far (they were just saved). */
	public static function flush() {
		self::$cache = null;
	}

	/** One-time updates of saved settings when an old default wording was kept. */
	public static function upgrade() {
		$done = (string) get_option( 'wk_settings_rev', '' );
		if ( version_compare( $done ? $done : '0', '1.9.0', '>=' ) ) {
			return;
		}
		$saved = get_option( self::OPTION, array() );
		if ( is_array( $saved ) && isset( $saved['act_book'] ) && 'Book a visit' === $saved['act_book'] ) {
			$saved['act_book'] = 'Book a free consultation';
			update_option( self::OPTION, $saved );
			self::$cache = null;
		}
		update_option( 'wk_settings_rev', '1.9.0', false );
	}

	public static function menu() {
		add_menu_page( __( 'Wulf Kit', 'wulf-kit' ), __( 'Wulf Kit', 'wulf-kit' ), 'manage_options', 'wulf-kit', array( __CLASS__, 'page' ), 'dashicons-star-filled', 58 );
		add_submenu_page( 'wulf-kit', __( 'Kit settings', 'wulf-kit' ), __( 'Settings', 'wulf-kit' ), 'manage_options', 'wulf-kit', array( __CLASS__, 'page' ) );
	}

	public static function register() {
		register_setting( 'wk_settings', self::OPTION, array( 'sanitize_callback' => array( __CLASS__, 'sanitize' ) ) );
	}

	/** Does this look like an API key (letters, digits, - and _ only, 20 to 128 of them)? */
	public static function api_key( $value ) {
		return (bool) preg_match( '/^[A-Za-z0-9_-]{20,128}$/', (string) $value );
	}

	public static function sanitize( $in ) {
		$def = self::defaults();
		$out = array();
		foreach ( $def as $k => $v ) {
			if ( 'hours' === $k ) {
				$out['hours'] = array();
				for ( $d = 0; $d < 7; $d++ ) {
					$row               = isset( $in['hours'][ $d ] ) ? (array) $in['hours'][ $d ] : array();
					$out['hours'][ $d ] = array(
						'closed' => empty( $row['closed'] ) ? '' : '1',
						'open'   => preg_match( '/^\d{1,2}:\d{2}$/', $row['open'] ?? '' ) ? $row['open'] : $v[ $d ]['open'],
						'close'  => preg_match( '/^\d{1,2}:\d{2}$/', $row['close'] ?? '' ) ? $row['close'] : $v[ $d ]['close'],
					);
				}
				continue;
			}
			$val = $in[ $k ] ?? '';
			if ( 0 === strpos( $k, 'c_' ) ) {
				$out[ $k ] = sanitize_hex_color( $val ) ? sanitize_hex_color( $val ) : $v;
			} elseif ( in_array( $k, array( 'maps_url', 'om_media', 'book_img', 'film_motion', 'film_suitcase', 'store_img', 'owner_img', 'g_url', 'promises_url' ), true ) ) {
				$out[ $k ] = esc_url_raw( $val );
			} elseif ( 'email' === $k ) {
				$out[ $k ] = sanitize_email( $val );
			} elseif ( 'turn_speed' === $k ) {
				$out[ $k ] = in_array( (string) $val, array( '0.5', '0.6', '0.75', '1' ), true ) ? (string) $val : $v;
			} elseif ( in_array( $k, array( 'google_fonts', 'tray', 'actbar', 'book_pill', 'assistant_home', 'to_om_leads', 'calm_all', 'book_panel', 'book_thanks', 'track', 'schema', 'assure', 'g_live_quotes', 'welcome', 'post_layout', 'remote_setup' ), true ) ) {
				$out[ $k ] = empty( $val ) ? '' : '1';
			} elseif ( 'visit_map' === $k ) {
				$out[ $k ] = in_array( (string) $val, array( 'google', 'drawn', 'none' ), true ) ? (string) $val : $v;
			} elseif ( 'map_zoom' === $k ) {
				$out[ $k ] = (string) max( 12, min( 19, (int) $val ? (int) $val : (int) $v ) );
			} elseif ( 'look' === $k ) {
				$out[ $k ] = in_array( (string) $val, array( 'night', 'day' ), true ) ? (string) $val : $v;
			} elseif ( 'corners' === $k ) {
				$out[ $k ] = in_array( (string) $val, array( 'auto', 'round', 'square', 'cut' ), true ) ? (string) $val : $v;
			} elseif ( 'frames' === $k ) {
				$out[ $k ] = in_array( (string) $val, array( 'case', 'edge' ), true ) ? (string) $val : $v;
			} elseif ( 'day_header' === $k ) {
				$out[ $k ] = in_array( (string) $val, array( 'black', 'light' ), true ) ? (string) $val : $v;
			} elseif ( 'cut_size' === $k ) {
				$out[ $k ] = in_array( (string) $val, array( 'small', 'medium', 'large' ), true ) ? (string) $val : $v;
			} elseif ( 'spot_where' === $k ) {
				$out[ $k ] = in_array( (string) $val, array( 'shop', 'all', 'off' ), true ) ? (string) $val : $v;
			} elseif ( 'spot_look' === $k ) {
				$out[ $k ] = in_array( (string) $val, array( 'dark', 'light', 'orig', 'none' ), true ) ? (string) $val : $v;
			} elseif ( 'book_style' === $k ) {
				$out[ $k ] = in_array( (string) $val, array( 'popup', 'drawer' ), true ) ? (string) $val : $v;
			} elseif ( 'g_rating' === $k ) {
				$r         = (float) str_replace( ',', '.', (string) $val );
				$out[ $k ] = $r >= 1 && $r <= 5 ? (string) round( $r, 1 ) : '';
			} elseif ( 'g_count' === $k ) {
				$n         = (int) preg_replace( '/\D+/', '', (string) $val );
				$out[ $k ] = $n > 0 ? (string) $n : '';
			} elseif ( 'gtm_id' === $k || 'ga4_id' === $k ) {
				$id        = strtoupper( trim( is_scalar( $val ) ? (string) $val : '' ) );
				$out[ $k ] = preg_match( 'gtm_id' === $k ? '/^GTM-[A-Z0-9]{4,12}$/' : '/^G-[A-Z0-9]{4,16}$/', $id ) ? $id : '';
			} elseif ( 'founded' === $k ) {
				$out[ $k ] = preg_match( '/^(1[6-9]|20)\d{2}$/', trim( (string) $val ) ) ? trim( (string) $val ) : '';
			} elseif ( 'not_found_page' === $k ) {
				$id        = absint( $val );
				$out[ $k ] = $id && 'page' === get_post_type( $id ) ? (string) $id : '';
			} elseif ( in_array( $k, array( 'book_topics', 'book_points', 'g_quotes', 'promises', 'area_served' ), true ) ) {
				$out[ $k ] = sanitize_textarea_field( $val );
			} elseif ( 'profiles' === $k ) {
				$out[ $k ] = implode( "\n", WK_Schema::profiles( is_scalar( $val ) ? (string) $val : '' ) );
			} elseif ( 'geo' === $k ) {
				$out[ $k ] = WK_Schema::geo( $val ) ? preg_replace( '/\s*,\s*/', ', ', trim( (string) $val ) ) : '';
			} elseif ( 'price_range' === $k ) {
				$out[ $k ] = mb_substr( sanitize_text_field( $val ), 0, 100 );
			} elseif ( 'google_key' === $k ) {
				$saved = (string) ( ( (array) get_option( self::OPTION, array() ) )['google_key'] ?? '' );
				$key   = trim( is_scalar( $val ) ? (string) $val : '' );
				if ( '' === $key && ! empty( $in['__form'] ) && empty( $in['google_key__remove'] ) ) {
					$key = $saved; // Left empty on the settings screen, which never shows the key: it stays.
				} elseif ( '' !== $key && ! self::api_key( $key ) ) {
					// Not an API key (a browser may have filled in a password here): the saved key stays.
					if ( ! empty( $in['__form'] ) ) {
						add_settings_error( self::OPTION, 'wk_google_key', __( 'That doesn\'t look like a Google API key, so the saved key was kept. A key has only letters, digits, - and _. Your other changes were saved.', 'wulf-kit' ) );
					}
					$key = self::api_key( $saved ) ? $saved : '';
				}
				$out[ $k ] = $key;
			} elseif ( 'blog_topics' === $k ) {
				$slugs     = array_filter( array_map( 'sanitize_title', preg_split( '/[\s,]+/', is_scalar( $val ) ? (string) $val : '' ) ) );
				$out[ $k ] = implode( ', ', array_unique( $slugs ) );
			} elseif ( 'featurable_id' === $k ) {
				$out[ $k ] = WK_Reviews::featurable_id( is_scalar( $val ) ? (string) $val : '' ); // Also from a pasted link or embed code.
			} elseif ( 'reviews_shortcode' === $k ) {
				$out[ $k ] = WK_Reviews::clean_shortcode( is_scalar( $val ) ? (string) $val : '' );
			} else {
				$out[ $k ] = sanitize_text_field( $val );
			}
		}
		// Saving fetches the reviews afresh on the next page view.
		WK_Reviews::forget();
		WK_Reviews::forget( $out );
		self::$cache = null;
		return $out;
	}

	private static function field( $key, $label, $type = 'text', $help = '', $opts = array() ) {
		$v    = self::get( $key );
		$name = self::OPTION . '[' . $key . ']';
		echo '<tr><th scope="row"><label for="wk-' . esc_attr( $key ) . '">' . esc_html( $label ) . '</label></th><td>';
		if ( 'check' === $type ) {
			echo '<label><input type="checkbox" id="wk-' . esc_attr( $key ) . '" name="' . esc_attr( $name ) . '" value="1"' . checked( '1', self::all()[ $key ], false ) . '> ' . esc_html( $help ) . '</label>';
			$help = '';
		} elseif ( 'color' === $type ) {
			echo '<input type="text" class="wk-color" id="wk-' . esc_attr( $key ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( $v ) . '" data-default-color="' . esc_attr( self::defaults()[ $key ] ) . '">';
		} elseif ( 'speed' === $type ) {
			$opts = array( '0.5' => __( 'Slow', 'wulf-kit' ), '0.6' => __( 'Relaxed (recommended)', 'wulf-kit' ), '0.75' => __( 'A little slower than normal', 'wulf-kit' ), '1' => __( 'Normal (as filmed)', 'wulf-kit' ) );
			echo '<select id="wk-' . esc_attr( $key ) . '" name="' . esc_attr( $name ) . '">';
			foreach ( $opts as $ov => $ol ) {
				echo '<option value="' . esc_attr( $ov ) . '"' . selected( $ov, (string) self::all()[ $key ], false ) . '>' . esc_html( $ol ) . '</option>';
			}
			echo '</select>';
		} elseif ( 'select' === $type ) {
			echo '<select id="wk-' . esc_attr( $key ) . '" name="' . esc_attr( $name ) . '">';
			foreach ( $opts as $ov => $ol ) {
				echo '<option value="' . esc_attr( $ov ) . '"' . selected( (string) $ov, (string) self::all()[ $key ], false ) . '>' . esc_html( $ol ) . '</option>';
			}
			echo '</select>';
		} elseif ( 'textarea' === $type ) {
			echo '<textarea class="large-text" rows="' . (int) ( $opts['rows'] ?? 7 ) . '" id="wk-' . esc_attr( $key ) . '" name="' . esc_attr( $name ) . '">' . esc_textarea( self::all()[ $key ] ) . '</textarea>';
		} elseif ( 'template' === $type ) {
			$posts = get_posts( array( 'post_type' => 'elementor_library', 'numberposts' => 100, 'post_status' => 'publish' ) );
			echo '<select id="wk-' . esc_attr( $key ) . '" name="' . esc_attr( $name ) . '"><option value="">' . esc_html__( '— Use the theme\'s own —', 'wulf-kit' ) . '</option>';
			foreach ( $posts as $p ) {
				echo '<option value="' . (int) $p->ID . '"' . selected( (string) $p->ID, (string) self::all()[ $key ], false ) . '>' . esc_html( $p->post_title ) . '</option>';
			}
			echo '</select>';
		} elseif ( 'page' === $type ) {
			$pages = get_posts( array( 'post_type' => 'page', 'numberposts' => 300, 'post_status' => array( 'publish', 'draft', 'private' ), 'orderby' => 'title', 'order' => 'ASC' ) );
			echo '<select id="wk-' . esc_attr( $key ) . '" name="' . esc_attr( $name ) . '"><option value="">' . esc_html( $opts['none'] ?? __( '— None —', 'wulf-kit' ) ) . '</option>';
			foreach ( $pages as $p ) {
				$state = 'publish' === $p->post_status ? '' : ' (' . $p->post_status . ')';
				echo '<option value="' . (int) $p->ID . '"' . selected( (string) $p->ID, (string) self::all()[ $key ], false ) . '>' . esc_html( ( '' !== $p->post_title ? $p->post_title : '#' . $p->ID ) . $state ) . '</option>';
			}
			echo '</select>';
		} elseif ( 'video' === $type ) {
			// A link, with a button to pick (or upload) the video in the Media Library.
			echo '<div class="wk-media-row"><input type="url" class="regular-text code" id="wk-' . esc_attr( $key ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( self::all()[ $key ] ) . '" placeholder="https://"> ';
			echo '<button type="button" class="button wk-media-pick" data-for="wk-' . esc_attr( $key ) . '" data-title="' . esc_attr( $label ) . '">' . esc_html__( 'Choose from Media Library', 'wulf-kit' ) . '</button> ';
			echo '<button type="button" class="button-link wk-media-clear" data-for="wk-' . esc_attr( $key ) . '"' . ( '' === (string) self::all()[ $key ] ? ' hidden' : '' ) . '>' . esc_html__( 'Remove', 'wulf-kit' ) . '</button></div>';
		} elseif ( 'password' === $type ) {
			// A saved key is never printed back into the page, and "new-password" stops browsers filling in a login here.
			$saved = (string) self::all()[ $key ];
			$hint  = '';
			if ( '' !== $saved ) {
				/* translators: %s: the last four characters of the saved key. */
				$hint  = self::api_key( $saved ) ? sprintf( __( 'Saved: ends in %s', 'wulf-kit' ), substr( $saved, -4 ) ) : __( 'A key is saved', 'wulf-kit' );
				$help .= ' ' . __( 'The saved key isn\'t shown here: leave the field empty to keep it.', 'wulf-kit' );
			}
			echo '<input type="password" class="regular-text" id="wk-' . esc_attr( $key ) . '" name="' . esc_attr( $name ) . '" value="" autocomplete="new-password" spellcheck="false" data-lpignore="true" data-1p-ignore="true"' . ( '' !== $hint ? ' placeholder="' . esc_attr( $hint ) . '"' : '' ) . '>';
			if ( '' !== $saved ) {
				echo ' <label><input type="checkbox" name="' . esc_attr( self::OPTION . '[' . $key . '__remove]' ) . '" value="1"> ' . esc_html__( 'Remove the saved key', 'wulf-kit' ) . '</label>';
			}
		} else {
			echo '<input type="' . esc_attr( $type ) . '" class="regular-text" id="wk-' . esc_attr( $key ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( self::all()[ $key ] ) . '" autocomplete="off" data-lpignore="true" data-1p-ignore="true">';
		}
		if ( $help ) {
			echo '<p class="description">' . wp_kses_post( $help ) . '</p>';
		}
		echo '</td></tr>';
	}

	public static function page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		wp_enqueue_style( 'wp-color-picker' );
		wp_enqueue_script( 'wp-color-picker' );
		wp_enqueue_media();
		$days = array( 1 => __( 'Monday', 'wulf-kit' ), 2 => __( 'Tuesday', 'wulf-kit' ), 3 => __( 'Wednesday', 'wulf-kit' ), 4 => __( 'Thursday', 'wulf-kit' ), 5 => __( 'Friday', 'wulf-kit' ), 6 => __( 'Saturday', 'wulf-kit' ), 0 => __( 'Sunday', 'wulf-kit' ) );
		$h    = self::get( 'hours' );
		?>
		<div class="wrap wk-admin">
			<h1><?php esc_html_e( 'Wulf Kit settings', 'wulf-kit' ); ?></h1>
			<?php settings_errors(); // "Settings saved.", or why a value wasn't saved. ?>
			<p><?php esc_html_e( 'These are used by every Wulf widget, so a change here updates the whole site. Each widget can still override colors and text in Elementor.', 'wulf-kit' ); ?></p>
			<form method="post" action="options.php">
				<?php settings_fields( 'wk_settings' ); ?>
				<input type="hidden" name="<?php echo esc_attr( self::OPTION ); ?>[__form]" value="1">
				<h2><?php esc_html_e( 'Your business', 'wulf-kit' ); ?></h2>
				<table class="form-table" role="presentation">
					<?php
					self::field( 'name', __( 'Business name', 'wulf-kit' ) );
					self::field( 'phone', __( 'Main phone', 'wulf-kit' ) );
					self::field( 'phone2', __( 'Second phone', 'wulf-kit' ), 'text', __( 'Shown in the footer. Leave empty to hide.', 'wulf-kit' ) );
					self::field( 'phone2_label', __( 'What the second phone is for', 'wulf-kit' ), 'text', __( 'Optional, like "Buying gold & diamonds". Shown before the number in the footer, so visitors know which number to call.', 'wulf-kit' ) );
					self::field( 'address', __( 'Address', 'wulf-kit' ), 'text', __( 'Street, town, state and ZIP, with commas between them (10460 Broadway, Crown Point, IN 46307): Google reads the parts in that order.', 'wulf-kit' ) );
					self::field( 'address_note', __( 'Under the address', 'wulf-kit' ) );
					self::field( 'maps_url', __( 'Directions link', 'wulf-kit' ), 'url' );
					self::field( 'owner_img', __( 'Photo of Cullen', 'wulf-kit' ), 'url', __( 'Optional link to a photo of the owner (in the Media Library, copy the file URL). It replaces the kit\'s photo of Cullen with the showroom behind him wherever a section shows it, like "A different kind of jeweler" and "We come to you". Empty uses that photo. A section with its own photo chosen in Elementor keeps it.', 'wulf-kit' ) );
					self::field( 'visit_map', __( 'Map in the Visit sections', 'wulf-kit' ), 'select', __( 'The live Google map shows the real streets and places around the shop, with your pin; visitors can move and zoom it. The drawn map is a simple illustration that opens Google Maps. A Visit section can still choose its own in Elementor (Showroom › Map).', 'wulf-kit' ), array( 'google' => __( 'Live Google map', 'wulf-kit' ), 'drawn' => __( 'Simple drawn map', 'wulf-kit' ), 'none' => __( 'No map', 'wulf-kit' ) ) );
					self::field( 'map_zoom', __( 'Map zoom', 'wulf-kit' ), 'number', __( 'For the live map, from 12 (more of the town) to 19 (closest). 16 shows the streets around the shop.', 'wulf-kit' ) );
					self::field( 'email', __( 'Visit requests go to', 'wulf-kit' ), 'email', __( 'Empty uses the site admin email.', 'wulf-kit' ) );
					self::field( 'to_om_leads', __( 'Send to your CRM', 'wulf-kit' ), 'check', __( 'Also pass visit requests and sign-ups to the OM Catalog plugin\'s lead sending (GoHighLevel / webhook), when that plugin is active.', 'wulf-kit' ) );
					?>
				</table>

				<h2><?php esc_html_e( 'Opening hours', 'wulf-kit' ); ?></h2>
				<p><?php esc_html_e( 'Drives "Open today until 6 pm", the day bar and the hours list.', 'wulf-kit' ); ?></p>
				<table class="form-table" role="presentation">
					<?php foreach ( $days as $d => $label ) : ?>
						<tr><th scope="row"><?php echo esc_html( $label ); ?></th><td>
							<label><input type="checkbox" name="<?php echo esc_attr( self::OPTION ); ?>[hours][<?php echo (int) $d; ?>][closed]" value="1" <?php checked( '1', $h[ $d ]['closed'] ); ?>> <?php esc_html_e( 'Closed', 'wulf-kit' ); ?></label>
							&nbsp; <input type="time" name="<?php echo esc_attr( self::OPTION ); ?>[hours][<?php echo (int) $d; ?>][open]" value="<?php echo esc_attr( $h[ $d ]['open'] ); ?>" aria-label="<?php echo esc_attr( $label . ' opens' ); ?>">
							– <input type="time" name="<?php echo esc_attr( self::OPTION ); ?>[hours][<?php echo (int) $d; ?>][close]" value="<?php echo esc_attr( $h[ $d ]['close'] ); ?>" aria-label="<?php echo esc_attr( $label . ' closes' ); ?>">
						</td></tr>
					<?php endforeach; ?>
					<?php self::field( 'timezone', __( 'Time zone', 'wulf-kit' ), 'text', __( 'For example America/Chicago.', 'wulf-kit' ) ); ?>
				</table>

				<h2 id="wk-google-business"><?php esc_html_e( 'Business details for Google', 'wulf-kit' ); ?></h2>
				<p><?php esc_html_e( 'Google uses these to match your site to your shop in search and on Maps: the name, address, main phone and opening hours above, plus anything you add here. They go into the homepage as structured data (a JewelryStore entry) that visitors don\'t see. The email for visit requests stays private.', 'wulf-kit' ); ?></p>
				<table class="form-table" role="presentation">
					<?php
					$other = WK_Schema::other();
					self::field( 'schema', __( 'Business details', 'wulf-kit' ), 'check', __( 'Add your business details to the homepage for Google', 'wulf-kit' ) );
					if ( $other ) {
						/* translators: %s: an SEO plugin's name */
						echo '<tr><th></th><td><p class="description">' . esc_html( sprintf( __( 'Left out for now: %s already publishes your business details, and Google should get only one version.', 'wulf-kit' ), $other ) ) . '</p></td></tr>';
					}
					self::field( 'geo', __( 'Map pin', 'wulf-kit' ), 'text', __( 'Optional. Latitude and longitude, like 41.41672, -87.36543. In Google Maps, right-click your pin: the numbers at the top of the menu copy them.', 'wulf-kit' ) );
					self::field( 'price_range', __( 'Price range', 'wulf-kit' ), 'text', __( 'Optional, like $$$ or $500 to $25,000.', 'wulf-kit' ) );
					self::field( 'founded', __( 'Year founded', 'wulf-kit' ), 'text', __( 'Optional, like 1971.', 'wulf-kit' ) );
					self::field( 'founder', __( 'Founder', 'wulf-kit' ), 'text', __( 'Optional. The person who started the business.', 'wulf-kit' ) );
					self::field( 'area_served', __( 'Towns you serve', 'wulf-kit' ), 'textarea', __( 'Optional. One per line, like Crown Point, IN.', 'wulf-kit' ), array( 'rows' => 5 ) );
					self::field( 'profiles', __( 'Your profiles elsewhere', 'wulf-kit' ), 'textarea', __( 'Optional. One link per line: your Google Business Profile, Facebook, Instagram, Yelp, The Knot…', 'wulf-kit' ), array( 'rows' => 4 ) );
					self::field( 'store_img', __( 'Store photo', 'wulf-kit' ), 'url', __( 'Optional link to a photo of the showroom or the storefront. Empty uses the showroom photo that comes with the kit.', 'wulf-kit' ) );
					?>
					<tr><th scope="row"><?php esc_html_e( 'What Google gets', 'wulf-kit' ); ?></th><td>
						<details><summary><?php esc_html_e( 'Show', 'wulf-kit' ); ?></summary>
							<pre class="wk-schema-preview"><?php echo esc_html( wp_json_encode( WK_Schema::store(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) ); ?></pre>
						</details>
						<p class="description">
							<?php
							/* translators: %s: link to Google's Rich Results Test for the homepage */
							echo wp_kses_post( sprintf( __( 'Once the site is live, %s checks it the way Google reads it.', 'wulf-kit' ), '<a href="' . esc_url( 'https://search.google.com/test/rich-results?url=' . rawurlencode( home_url( '/' ) ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'Google\'s Rich Results Test', 'wulf-kit' ) . '</a>' ) );
							?>
						</p>
					</td></tr>
				</table>

				<h2><?php esc_html_e( 'Brand colors and fonts', 'wulf-kit' ); ?></h2>
				<table class="form-table" role="presentation">
					<?php
					self::field( 'c_gold', __( 'Gold (accent)', 'wulf-kit' ), 'color' );
					self::field( 'c_gold_deep', __( 'Deep gold (lines, active)', 'wulf-kit' ), 'color' );
					self::field( 'c_gold_ink', __( 'Gold text on light', 'wulf-kit' ), 'color', __( 'Small gold text and links on light backgrounds; dark enough to read at a small size.', 'wulf-kit' ) );
					self::field( 'c_gold_hd', __( 'Gold words in headings', 'wulf-kit' ), 'color', __( 'The gold *words* in titles on light backgrounds. Large text can be a brighter gold and still read well.', 'wulf-kit' ) );
					self::field( 'c_ink', __( 'Ink (headings, dark buttons)', 'wulf-kit' ), 'color' );
					self::field( 'c_text', __( 'Body text', 'wulf-kit' ), 'color' );
					self::field( 'c_sub', __( 'Secondary text', 'wulf-kit' ), 'color' );
					self::field( 'c_night', __( 'Dark sections', 'wulf-kit' ), 'color' );
					self::field( 'c_ivory', __( 'Ivory sections', 'wulf-kit' ), 'color' );
					self::field( 'c_line', __( 'Lines and borders', 'wulf-kit' ), 'color' );
					self::field( 'c_bg', __( 'Page background', 'wulf-kit' ), 'color' );
					self::field( 'font_serif', __( 'Heading font', 'wulf-kit' ) );
					self::field( 'font_sans', __( 'Body font', 'wulf-kit' ) );
					self::field( 'google_fonts', __( 'Load from Google Fonts', 'wulf-kit' ), 'check', __( 'Turn off if your theme or Elementor already loads these fonts.', 'wulf-kit' ) );
					self::field( 'calm_all', __( 'Calmer look everywhere', 'wulf-kit' ), 'check', __( 'Use the quieter style of "Home (simpler)" on every page: fewer boxes and small labels, gold italics only in the hero, slightly larger text.', 'wulf-kit' ) );
					self::field( 'look', __( 'Look', 'wulf-kit' ), 'select', __( 'Daylight: warm paper and white instead of the dark header, hero and footer, ink buttons, gold kept for small accents, a hallmark stamp in the hero and a fine line in white, yellow and rose gold under the big headlines. One page can choose its own look in Elementor (Page settings › Wulf look); "Home (daylight)" in the page library uses Daylight. To switch the whole site with its homepage in one go, use Wulf Kit › Design sets.', 'wulf-kit' ), array( 'night' => __( 'Night (dark header, hero and footer)', 'wulf-kit' ), 'day' => __( 'Daylight', 'wulf-kit' ) ) );
					self::field( 'corners', __( 'Corners', 'wulf-kit' ), 'select', __( 'The shape of buttons, cards, fields and frames. Cut corners are cut away like a step-cut diamond and go with the Daylight look (on Night pages they show square); dots, metal swatches and faces stay round either way. Automatic: rounded with the Night look, square with Daylight. Square and cut corners also reach the shop (OM Catalog): its buttons, fields and cards turn square, and with cut corners its product pictures and main buttons are cut too.', 'wulf-kit' ), array( 'auto' => __( 'Automatic', 'wulf-kit' ), 'round' => __( 'Rounded', 'wulf-kit' ), 'square' => __( 'Square', 'wulf-kit' ), 'cut' => __( 'Cut, like a step-cut diamond', 'wulf-kit' ) ) );
					self::field( 'cut_size', __( 'Cut size', 'wulf-kit' ), 'select', __( 'How deep the cut corners go, on buttons, cards, photos, the films\' cases and the shop\'s pictures alike. Medium is the usual; Large is the size they had before version 1.32.', 'wulf-kit' ), array( 'small' => __( 'Small', 'wulf-kit' ), 'medium' => __( 'Medium', 'wulf-kit' ), 'large' => __( 'Large', 'wulf-kit' ) ) );
					self::field( 'day_header', __( 'Header in Daylight', 'wulf-kit' ), 'select', __( 'Black: the header bar and the top strip above it stay black, with a fine gold line under them, as in the Brand film design set; menus still open on white. Light: white with a hairline, as in the Daylight sets. Colours set in the header\'s own Style tab still win. The Night look keeps its own dark header.', 'wulf-kit' ), array( 'black' => __( 'Black', 'wulf-kit' ), 'light' => __( 'Light', 'wulf-kit' ) ) );
					self::field( 'frames', __( 'Banner pictures', 'wulf-kit' ), 'select', __( 'How the picture of a page banner is framed in the Daylight look. Display case: fine gold corner marks with square corners, step-cut lines around it with cut corners, as on Home (daylight). Film case: a fine metal edge in white, yellow and rose gold that follows the corners, as around the films of Home (brand film). The Brand film design set uses the film case.', 'wulf-kit' ), array( 'case' => __( 'Display case', 'wulf-kit' ), 'edge' => __( 'Film case (fine metal edge)', 'wulf-kit' ) ) );
					self::field( 'spot_where', __( 'Spotlight on page banners', 'wulf-kit' ), 'select', __( 'A warm light shining down from a lamp at the top of the page banners, onto the piece when there is one, with a few motes of dust drifting in it. Shop pages: pages that show the OM Catalog\'s catalog or video highlights, and the shop pages of the page library. None: plain banners, as before the spotlight. A banner can choose its own in Elementor (Banner › Picture › Spotlight).', 'wulf-kit' ), array( 'shop' => __( 'Shop pages', 'wulf-kit' ), 'all' => __( 'Every page banner', 'wulf-kit' ), 'off' => __( 'None', 'wulf-kit' ) ) );
					self::field( 'spot_look', __( 'Spotlight look', 'wulf-kit' ), 'select', __( 'Dark showroom: the banner turns a warm near-black, with a gold main button, and the light shows best. Warm light: the same light on warm paper, keeping the banner light. Original gold spotlight: the first one, a bright cone with gold edges over warm paper (a gold beam on a dark banner), a pool of light at its foot and now and then a small glint. None: plain banners.', 'wulf-kit' ), array( 'dark' => __( 'Dark showroom', 'wulf-kit' ), 'light' => __( 'Warm light', 'wulf-kit' ), 'orig' => __( 'Original gold spotlight', 'wulf-kit' ), 'none' => __( 'None (plain banners)', 'wulf-kit' ) ) );
					self::field( 'mark', __( 'Hallmark stamp', 'wulf-kit' ), 'text', __( 'The small stamp before the hero\'s label in the Daylight look, like the mark inside a ring. Leave empty for none.', 'wulf-kit' ) );
					self::field( 'turn_speed', __( '360° videos turn', 'wulf-kit' ), 'speed', __( 'How fast the turning ring videos play everywhere on the site.', 'wulf-kit' ) );
					self::field( 'radius', __( 'Corner radius (px)', 'wulf-kit' ), 'number' );
					self::field( 'max_width', __( 'Content width (px)', 'wulf-kit' ), 'number' );
					?>
				</table>

				<h2><?php esc_html_e( 'Site-wide pieces', 'wulf-kit' ); ?></h2>
				<table class="form-table" role="presentation">
					<?php
					self::field( 'header_tpl', __( 'Site header', 'wulf-kit' ), 'template', __( 'An Elementor template (Templates › Saved Templates) shown at the top of every page instead of the theme header. The importer creates "Wulf · Header" for you.', 'wulf-kit' ) );
					self::field( 'footer_tpl', __( 'Site footer', 'wulf-kit' ), 'template', __( 'Shown at the bottom of every page instead of the theme footer.', 'wulf-kit' ) );
					self::field( 'not_found_page', __( 'Page not found', 'wulf-kit' ), 'page', __( 'Shown when an address doesn\'t exist, still as a real "not found" (404) so search engines drop the address. The page can stay a draft: it is never shown at its own address. Empty uses the theme\'s.', 'wulf-kit' ), array( 'none' => __( '— The theme\'s own —', 'wulf-kit' ) ) );
					self::field( 'post_layout', __( 'Blog posts', 'wulf-kit' ), 'check', __( 'Show blog posts in the kit\'s look: a title banner, the article, a booking strip and three related posts. Posts built in Elementor keep their own layout. Category and tag pages take the same look, 12 posts to a page.', 'wulf-kit' ) );
					self::field( 'blog_topics', __( 'Blog topic order', 'wulf-kit' ), 'text', __( 'The order of the topic links above the blog\'s posts (the Journal widget\'s "Topic links", and category pages): category slugs separated by commas, e.g. engagement-ring, diamonds, gift-ideas. Topics listed come first, in this order; any other topic with posts follows, most posts first. Empty: most posts first.', 'wulf-kit' ) );
					self::field( 'tray', __( 'Saved pieces tray', 'wulf-kit' ), 'check', __( 'Visitors can save pieces with the heart and bring them to their visit. With the OM Catalog plugin\'s Saved designs on (Settings › OM Catalog › Look & feel), the hearts save into its list, the same one as on catalog pages, and the header button opens its Saved panel.', 'wulf-kit' ) );
					self::field( 'actbar', __( 'Phone action bar', 'wulf-kit' ), 'check', __( 'Call / Book / Directions bar at the bottom of the screen on phones.', 'wulf-kit' ) );
					self::field( 'sms', __( 'Text messages go to', 'wulf-kit' ), 'text', __( 'Optional. A number that can receive text messages, like your business texting number. Filled in, the phone bar shows Call · Text · Book (a tap opens the visitor\'s messages app, addressed to you). Empty, it shows Call · Book · Directions.', 'wulf-kit' ) );
					self::field( 'book_pill', __( 'Booking button on computers', 'wulf-kit' ), 'check', __( 'After the first screen, a slim bar at the bottom with today\'s hours, "Book a free consultation" and your phone number. It steps aside near the booking form and the footer, and visitors can close it.', 'wulf-kit' ) );
					self::field( 'welcome', __( 'Welcome back', 'wulf-kit' ), 'check', __( 'Visitors who come back with saved designs see a slim reminder at the bottom of the screen: "Welcome back · Your 3 saved designs", with their pictures, View and Book a viewing. Once per visit, from a second visit on; closing it hides it for a week.', 'wulf-kit' ) );
					self::field( 'assistant_home', __( 'Jeweler assistant on the homepage', 'wulf-kit' ), 'check', __( 'Shows the "Ask our jeweler" chat from the OM Catalog plugin on your homepage (and on homepage versions from the page library), with its starter question. The chat itself is switched on and set up in Settings › OM Catalog › AI assistant.', 'wulf-kit' ) );
					self::field( 'act_call', __( 'Action bar: call label', 'wulf-kit' ) );
					self::field( 'act_book', __( 'Action bar: book label', 'wulf-kit' ) );
					self::field( 'act_dir', __( 'Action bar: directions label', 'wulf-kit' ) );
					self::field( 'act_text', __( 'Action bar: text label', 'wulf-kit' ) );
					self::field( 'book_url', __( 'Booking link', 'wulf-kit' ), 'text', __( 'Where "Book a free consultation" buttons go. Leave it as #visit: buttons then jump to the visit form on the same page, or open the Free Consultation page\'s form when the page has none. Or paste any full link.', 'wulf-kit' ) );
					?>
				</table>

				<h2><?php esc_html_e( 'Booking & conversions', 'wulf-kit' ); ?></h2>
				<p><?php esc_html_e( 'Every "Book" button on the site can open one short booking panel: what it\'s about, a day and time, then name and phone. Requests arrive by email (and in your CRM when that is on), with the piece the visitor was looking at.', 'wulf-kit' ); ?></p>
				<?php if ( class_exists( 'OM_Booking' ) ) : ?>
					<p>
						<?php
						$cal = WK_Plugin::booking_calendar();
						echo esc_html( $cal ? ( 'both' === $cal['mode'] ? __( 'Your SimplyBook calendar is on: the panel and the visit form show it beside this booking form, as two tabs.', 'wulf-kit' ) : __( 'Your SimplyBook calendar is on: the panel and the visit form show it instead of this booking form.', 'wulf-kit' ) ) : __( 'To show your SimplyBook booking calendar instead of this form, or beside it as two tabs, choose it in the OM Catalog settings.', 'wulf-kit' ) );
						?>
						<a href="<?php echo esc_url( admin_url( 'options-general.php?page=om-catalog-settings#inquiries' ) ); ?>"><?php esc_html_e( 'Settings › OM Catalog › Inquiries', 'wulf-kit' ); ?></a>
					</p>
				<?php endif; ?>
				<table class="form-table" role="presentation">
					<?php
					self::field( 'book_panel', __( 'Booking panel', 'wulf-kit' ), 'check', __( '"Book" buttons open the booking panel on the same page (recommended). Untick to jump to the visit form instead.', 'wulf-kit' ) );
					self::field( 'book_style', __( 'How it opens', 'wulf-kit' ), 'select', __( 'The popup sits in the middle of the screen with a showroom picture beside the form on wide screens. The side panel slides in from the right.', 'wulf-kit' ), array( 'popup' => __( 'Popup in the middle of the screen (recommended)', 'wulf-kit' ), 'drawer' => __( 'Panel that slides in from the side', 'wulf-kit' ) ) );
					self::field( 'book_img', __( 'Popup picture', 'wulf-kit' ), 'url', __( 'Link to a picture shown beside the form in the popup (copy it from the Media Library). Leave empty for the showroom photo.', 'wulf-kit' ) );
					self::field( 'book_points', __( 'Popup reassurance points', 'wulf-kit' ), 'textarea', __( 'One per line, shown on the picture with a check mark. Keep them short and true.', 'wulf-kit' ) );
					self::field( 'book_title', __( 'Panel title', 'wulf-kit' ) );
					self::field( 'book_sub', __( 'Under the title', 'wulf-kit' ) );
					self::field( 'book_topics', __( 'Topics', 'wulf-kit' ), 'textarea', __( 'One per line. After a | you can add what to bring, shown on the thank-you screen. For example: <code>Repair | The piece that needs work</code>', 'wulf-kit' ) );
					self::field( 'book_done', __( 'Thank-you message', 'wulf-kit' ), 'text', __( '{name}, {day}, {time} and {pref} are filled in.', 'wulf-kit' ) );
					self::field( 'book_thanks', __( 'After a booking request', 'wulf-kit' ), 'check', __( 'Open the Thank You page (address /thank-you/) and show the visitor\'s details there, so Google Ads, Google Analytics and other tags that count a booking on that page keep counting. Untick to show the thank-you message in place. Nothing changes while there is no published Thank You page.', 'wulf-kit' ) );
					self::field( 'track', __( 'Measure clicks and bookings', 'wulf-kit' ), 'check', __( 'Send button clicks, booking steps and booking requests to the Google Analytics, Google Tag Manager or Meta pixel already on your site. Nothing is sent when none is installed. Add <code>?wk_debug_events=1</code> to any page address to see them in the browser console.', 'wulf-kit' ) );
					self::field( 'gtm_id', __( 'Google Tag Manager', 'wulf-kit' ), 'text', __( 'Container ID, like GTM-XXXXXXX. Its code goes on every page, but not in the Elementor editor. Leave it empty on a staging copy, so test visits stay out of your reports.', 'wulf-kit' ) );
					self::field( 'ga4_id', __( 'Google Analytics 4', 'wulf-kit' ), 'text', __( 'Only for a GA4 property that Tag Manager doesn\'t already load: its measurement ID, like G-XXXXXXXXXX.', 'wulf-kit' ) );
					?>
				</table>

				<h2 id="wk-proof"><?php esc_html_e( 'Reviews and promises by the Book buttons', 'wulf-kit' ); ?></h2>
				<p style="max-width: 820px;"><?php esc_html_e( 'Where visitors decide, a short line of proof: your Google rating, one short review that matches what they are booking, and your promises. It shows in the booking window, under the visit form\'s button, in a slim strip along page banners, under the buttons of call-to-action sections, and on product pages (with OM Catalog 1.47 or later). A section can turn it off in Elementor.', 'wulf-kit' ); ?></p>
				<?php
				$wk_proof = WK_Proof::status();
				echo '<div class="notice notice-' . ( 'ok' === $wk_proof['state'] ? 'success' : 'warning' ) . ' inline"><p>' . esc_html( $wk_proof['text'] ) . '</p></div>';
				?>
				<table class="form-table" role="presentation">
					<?php
					self::field( 'assure', __( 'Show by the Book buttons', 'wulf-kit' ), 'check', __( 'The rating, a short matching review and your promises', 'wulf-kit' ) );
					self::field( 'g_rating', __( 'Google rating', 'wulf-kit' ), 'text', __( 'Optional, like 4.9. Filled in with the number of reviews below, these show exactly as typed. Leave both empty to use live numbers: from Featurable or your Google key (Google reviews, below), or the ones Widgets for Google Reviews by Trustindex keeps for its widget.', 'wulf-kit' ) );
					self::field( 'g_count', __( 'Number of Google reviews', 'wulf-kit' ), 'text', __( 'Optional, like 712.', 'wulf-kit' ) );
					self::field( 'g_url', __( 'Link to your Google reviews', 'wulf-kit' ), 'url', __( 'Where the rating links to (a new tab). Empty uses the directions link.', 'wulf-kit' ) );
					self::field( 'g_quotes', __( 'Short reviews', 'wulf-kit' ), 'textarea', __( 'Optional. One per line: what it is about | the customer\'s words | their name. For example: <code>Engagement ring | They showed us every diamond side by side and never rushed us. | Sarah M.</code> Real reviews only; shortening them is fine. The booking window shows the one that matches the topic a visitor picks (Engagement ring, Repair, Selling…), product pages one about that kind of jewelry; a review with nothing before the first | suits any page.', 'wulf-kit' ), array( 'rows' => 5 ) );
					self::field( 'g_live_quotes', __( 'Quote your Google reviews', 'wulf-kit' ), 'check', __( 'Also use the first sentence or two of your 5-star Google reviews (from Featurable, your Google key or Trustindex), matched to topics by their words', 'wulf-kit' ) );
					self::field( 'promises', __( 'Your promises', 'wulf-kit' ), 'textarea', __( 'One per line; three or four short ones read best. Only promises every customer gets. Each gets a small icon from its words (certified, cleaning, repair, warranty, upgrade, since…). The Our Promises page in the page library explains them in full.', 'wulf-kit' ), array( 'rows' => 5 ) );
					self::field( 'promises_url', __( 'Promises page', 'wulf-kit' ), 'url', __( 'Where "Our promises" at the end of the row links to. Empty uses the Our Promises page from Wulf Kit › Page library once it is published (nothing links there before).', 'wulf-kit' ) );
					?>
				</table>

				<h2 id="wk-google-reviews"><?php esc_html_e( 'Google reviews', 'wulf-kit' ); ?></h2>
				<p><?php esc_html_e( 'Optional. Two ways to show your live Google reviews: a reviews plugin you already use, whose widget then appears in every Reviews section (paste its shortcode below), or the kit\'s own review cards filled from your Google Business Profile (set the Reviews widget\'s "Reviews come from" to "Google, live"). The live rating in the hero and "Why Wulf" comes from Featurable or the Google key; the easiest way is free: Featurable reads the reviews from your Business Profile.', 'wulf-kit' ); ?></p>
				<?php
				$wk_code = (string) self::get( 'reviews_shortcode' );
				if ( '' !== $wk_code ) {
					if ( WK_Reviews::shortcode_ready( $wk_code ) ) {
						/* translators: %s: a shortcode, e.g. [trustindex no-registration=google] */
						$wk_msg = sprintf( __( 'Every Reviews section on the site shows %s under its title, in place of the kit\'s review cards. If that plugin shows nothing yet (not connected to your Google profile), a section shows the kit\'s own reviews instead.', 'wulf-kit' ), $wk_code );
					} else {
						/* translators: %s: a shortcode's name, e.g. [trustindex] */
						$wk_msg = sprintf( __( 'The plugin behind [%s] isn\'t active, so the Reviews sections show the kit\'s own reviews for now.', 'wulf-kit' ), WK_Reviews::shortcode_tag( $wk_code ) );
					}
					echo '<div class="notice notice-' . ( WK_Reviews::shortcode_ready( $wk_code ) ? 'success' : 'warning' ) . ' inline"><p>' . esc_html( $wk_msg ) . '</p></div>';
				}
				$wk_status = WK_Reviews::status();
				if ( $wk_status ) {
					echo '<div class="notice notice-' . ( 'ok' === $wk_status['state'] ? 'success' : 'warning' ) . ' inline"><p>' . esc_html( $wk_status['text'] ) . '</p></div>';
				}
				?>
				<table class="form-table" role="presentation">
					<?php
					self::field( 'reviews_shortcode', __( 'Reviews plugin shortcode', 'wulf-kit' ), 'text', __( 'Paste a reviews plugin\'s shortcode, like <code>[trustindex no-registration=google]</code> from Widgets for Google Reviews by Trustindex. Every Wulf Reviews section on the site then shows that plugin\'s reviews under its title and "Read all reviews on Google" link, in place of the kit\'s rating and review cards. Choose the layout and colors in the plugin\'s own settings (a light style suits the Reviews sections, which are light). Empty keeps the kit\'s own reviews.', 'wulf-kit' ) );
					self::field( 'featurable_id', __( 'Featurable widget ID (free)', 'wulf-kit' ), 'text', __( 'No Google key or card needed. 1. Sign up free at <a href="https://featurable.com" target="_blank" rel="noopener">featurable.com</a> with the Google account that manages your Business Profile. 2. Create a Google reviews widget for the shop. 3. Click Embed, then API, and copy the widget ID here (pasting the whole embed code works too). Featurable checks Google for new reviews about every two days.', 'wulf-kit' ) );
					self::field( 'google_key', __( 'Or: Google Places API key', 'wulf-kit' ), 'password', __( 'Only if you don\'t use Featurable (Featurable is used when both are filled in). Needs a Google Cloud billing account; Google shares up to 5 reviews and picks them.', 'wulf-kit' ) );
					self::field( 'google_place', __( 'Google Place ID', 'wulf-kit' ), 'text', __( 'With the API key: find it with Google\'s Place ID Finder.', 'wulf-kit' ) );
					self::field( 'reviews_hours', __( 'Refresh every (hours)', 'wulf-kit' ), 'number', __( 'How often the site asks for new reviews. Visitors always get a saved copy, so this doesn\'t slow pages down. Saving these settings asks again straight away.', 'wulf-kit' ) );
					?>
				</table>

				<h2 id="wk-films"><?php esc_html_e( 'Brand films', 'wulf-kit' ); ?></h2>
				<p class="description" style="max-width: 820px;"><?php esc_html_e( 'The short silent parts of your two films come with the kit and play in the "Brand film" and "Film chapters" sections. The full films with sound play when a visitor clicks "Watch the film": upload them once in Media › Add New, then choose them here. Until a film is chosen, its "Watch the film" buttons stay hidden.', 'wulf-kit' ); ?></p>
				<table class="form-table" role="presentation">
					<?php
					self::field( 'film_motion', __( 'Wulf Diamond Jewelers (1:15)', 'wulf-kit' ), 'video', __( 'The brand film: shapes, ring styles, fine jewelry, the ring builder and custom design. An MP4 file.', 'wulf-kit' ) );
					self::field( 'film_suitcase', __( 'The Suitcase (0:39)', 'wulf-kit' ), 'video', __( 'Your story since 1971. An MP4 file.', 'wulf-kit' ) );
					?>
				</table>

				<h2><?php esc_html_e( 'Remote setup', 'wulf-kit' ); ?></h2>
				<table class="form-table" role="presentation">
					<?php self::field( 'remote_setup', __( 'Setup over the REST API', 'wulf-kit' ), 'check', __( 'Lets an administrator (signed in, or with an application password) read and change these settings, choose the product page layout and permalinks, install new versions of this kit and the OM Catalog plugin, and clear the caches through the REST API (wulf-kit/v1/setup). Turn it off once the site is set up.', 'wulf-kit' ) ); ?>
				</table>

				<h2><?php esc_html_e( 'OM catalog media', 'wulf-kit' ); ?></h2>
				<table class="form-table" role="presentation">
					<?php self::field( 'om_media', __( 'OM media address', 'wulf-kit' ), 'url', __( 'Product widgets set to "OM style number" load photos and 360° videos from here.', 'wulf-kit' ) ); ?>
				</table>
				<?php submit_button(); ?>
			</form>
		</div>
		<style>.wk-admin .wk-schema-preview { max-width: 760px; max-height: 360px; overflow: auto; margin: 8px 0 0; padding: 12px 14px; border: 1px solid #dcdcde; background: #fff; font-size: 12px; line-height: 1.5; white-space: pre-wrap; }</style>
		<script>
		jQuery( function ( $ ) {
			$( '.wk-color' ).wpColorPicker();
			// Brand films: pick (or upload) a video in the Media Library and keep its address.
			$( '.wk-media-pick' ).on( 'click', function ( e ) {
				e.preventDefault();
				var btn = $( this ), input = $( '#' + btn.data( 'for' ) );
				if ( ! window.wp || ! wp.media ) { input.trigger( 'focus' ); return; }
				var frame = wp.media( { title: btn.data( 'title' ), library: { type: 'video' }, button: { text: <?php echo wp_json_encode( __( 'Use this video', 'wulf-kit' ) ); ?> }, multiple: false } );
				frame.on( 'select', function () {
					var file = frame.state().get( 'selection' ).first().toJSON();
					input.val( file.url ).trigger( 'change' );
				} );
				frame.open();
			} );
			$( '.wk-media-clear' ).on( 'click', function () { $( '#' + $( this ).data( 'for' ) ).val( '' ).trigger( 'change' ); } );
			$( '.wk-media-row input' ).on( 'change input', function () { $( this ).siblings( '.wk-media-clear' ).prop( 'hidden', ! this.value ); } );
		} );
		</script>
		<?php
	}
}
