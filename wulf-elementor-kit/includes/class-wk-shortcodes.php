<?php
/**
 * Shop details typed once in Wulf Kit › Settings, for use inside text: an FAQ answer such as
 * "We're open [wk_hours]." stays right when the hours change, and the FAQ markup Google reads says
 * the same as the visit section and the business details.
 *
 * [wk_hours]                 Monday to Friday 10am–6pm and Saturday 10am–5pm, and closed Sunday
 * [wk_hours format="short"]  Mon–Fri 10–6 · Sat 10–5
 * [wk_address]               10460 Broadway, Crown Point, IN 46307
 * [wk_phone]                 the main phone, as a link to call it (link="no" for plain text)
 * [wk_phone line="2"]        the second phone
 *
 * @package WulfKit
 */

defined( 'ABSPATH' ) || exit;

class WK_Shortcodes {

	public static function init() {
		add_shortcode( 'wk_hours', array( __CLASS__, 'hours' ) );
		add_shortcode( 'wk_address', array( __CLASS__, 'address' ) );
		add_shortcode( 'wk_phone', array( __CLASS__, 'phone' ) );
	}

	/** The opening hours in words, from Settings. */
	public static function hours( $atts = array() ) {
		$atts = shortcode_atts( array( 'format' => 'words' ), (array) $atts, 'wk_hours' );
		if ( 'short' === $atts['format'] ) {
			return esc_html( WK_Settings::hours_summary() );
		}
		return esc_html( self::hours_words( WK_Settings::get( 'hours' ) ) );
	}

	/**
	 * "Monday to Friday 10am–6pm and Saturday 10am–5pm, and closed Sunday": days in a row with the
	 * same hours are joined, Monday first.
	 *
	 * @param array $h day (0 = Sunday) => [ closed, open, close ].
	 */
	public static function hours_words( $h ) {
		$names  = array( 1 => __( 'Monday', 'wulf-kit' ), 2 => __( 'Tuesday', 'wulf-kit' ), 3 => __( 'Wednesday', 'wulf-kit' ), 4 => __( 'Thursday', 'wulf-kit' ), 5 => __( 'Friday', 'wulf-kit' ), 6 => __( 'Saturday', 'wulf-kit' ), 0 => __( 'Sunday', 'wulf-kit' ) );
		$groups = array();
		$closed = array();
		$prev   = null;
		foreach ( $names as $d => $name ) {
			$row = isset( $h[ $d ] ) ? (array) $h[ $d ] : array( 'closed' => '1' );
			if ( ! empty( $row['closed'] ) || empty( $row['open'] ) || empty( $row['close'] ) ) {
				$closed[] = $name;
				$prev     = null;
				continue;
			}
			$span = self::time( $row['open'] ) . '–' . self::time( $row['close'] );
			$last = count( $groups ) - 1;
			if ( null !== $prev && $last >= 0 && $groups[ $last ]['span'] === $span ) {
				$groups[ $last ]['to'] = $name;
			} else {
				$groups[] = array( 'from' => $name, 'to' => $name, 'span' => $span );
			}
			$prev = $d;
		}
		$open = array();
		foreach ( $groups as $g ) {
			/* translators: 1: first day, 2: last day (Monday to Friday) */
			$days   = $g['from'] === $g['to'] ? $g['from'] : sprintf( __( '%1$s to %2$s', 'wulf-kit' ), $g['from'], $g['to'] );
			$open[] = $days . ' ' . $g['span'];
		}
		$out = self::join( $open );
		if ( $closed ) {
			/* translators: %s: the days the shop is closed, like Sunday */
			$shut = sprintf( __( 'closed %s', 'wulf-kit' ), self::join( $closed ) );
			$out  = '' === $out ? $shut : $out . ', ' . __( 'and', 'wulf-kit' ) . ' ' . $shut;
		}
		return $out;
	}

	/** "10:00" -> "10am", "17:30" -> "5:30pm". */
	private static function time( $hm ) {
		$p = explode( ':', (string) $hm );
		$h = (int) $p[0];
		$m = isset( $p[1] ) ? (int) $p[1] : 0;
		return ( $h % 12 ? $h % 12 : 12 ) . ( $m ? ':' . str_pad( (string) $m, 2, '0', STR_PAD_LEFT ) : '' ) . ( $h >= 12 ? 'pm' : 'am' );
	}

	/** "a", "a and b", "a, b and c". */
	private static function join( $list ) {
		$list = array_values( $list );
		if ( count( $list ) < 3 ) {
			return implode( ' ' . __( 'and', 'wulf-kit' ) . ' ', $list );
		}
		$last = array_pop( $list );
		return implode( ', ', $list ) . ' ' . __( 'and', 'wulf-kit' ) . ' ' . $last;
	}

	/** The address from Settings. */
	public static function address() {
		return esc_html( (string) WK_Settings::get( 'address' ) );
	}

	/** A phone from Settings, as a link to call it unless link="no". */
	public static function phone( $atts = array() ) {
		$atts  = shortcode_atts( array( 'line' => '1', 'link' => 'yes' ), (array) $atts, 'wk_phone' );
		$phone = trim( (string) WK_Settings::get( '2' === (string) $atts['line'] ? 'phone2' : 'phone' ) );
		if ( '' === $phone ) {
			return '';
		}
		if ( 'no' === $atts['link'] ) {
			return esc_html( $phone );
		}
		return '<a href="' . esc_attr( WK_Settings::tel( $phone ) ) . '">' . esc_html( $phone ) . '</a>';
	}
}
