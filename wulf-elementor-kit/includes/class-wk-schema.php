<?php
/**
 * Business details for Google: JewelryStore structured data on the homepage, built from Wulf Kit ›
 * Settings (name, address, phone, opening hours, directions link) and a few optional extras (map pin,
 * price range, profiles elsewhere, a store photo). Google uses it to match the site to the shop in
 * search and on Maps; visitors don't see it. Left out when an SEO plugin already publishes local
 * business details, so Google never gets two versions. With Rank Math's schema on, the store joins
 * Rank Math's graph as the site's organization on every page, in place of a second entry.
 *
 * @package WulfKit
 */

defined( 'ABSPATH' ) || exit;

class WK_Schema {

	const DAYS = array( 'Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday' );

	public static function init() {
		add_action( 'wp_head', array( __CLASS__, 'print_store' ), 30 );
		add_filter( 'rank_math/json_ld', array( __CLASS__, 'rank_math' ), 99 );
		add_filter( 'rank_math/schema/add_global_entities', array( __CLASS__, 'global_entities' ) );
		add_filter( 'rank_math/json_ld', array( __CLASS__, 'catalog_page' ), 98 );
	}

	/**
	 * Rank Math adds its web site and web page entries (and the store, as their publisher) only to a
	 * page with a schema of its own, and pages here have none unless one is chosen. Every page gets
	 * them, as the home page and blog posts do.
	 */
	public static function global_entities( $add ) {
		return $add || is_page();
	}

	/** A page that shows the catalog's products is a collection of them. */
	public static function catalog_page( $data ) {
		if ( is_array( $data ) && 'WebPage' === ( $data['WebPage']['@type'] ?? '' ) && is_page() && self::has_catalog( get_queried_object_id() ) ) {
			$data['WebPage']['@type'] = 'CollectionPage';
		}
		return $data;
	}

	/** The page holds the OM catalog (its Elementor widget or its shortcode). */
	private static function has_catalog( $post_id ) {
		if ( ! $post_id ) {
			return false;
		}
		if ( false !== strpos( (string) get_post_meta( $post_id, '_elementor_data', true ), '"om_catalog_widget"' ) ) {
			return true;
		}
		$post = get_post( $post_id );
		return $post && has_shortcode( (string) $post->post_content, 'om_catalog' );
	}

	public static function print_store() {
		if ( ! is_front_page() || ! self::on() || self::rank_math_graph() ) {
			return;
		}
		echo '<script type="application/ld+json">' . wp_json_encode( self::store(), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . '</script>' . "\n";
	}

	/** Switched on in Settings, and no SEO plugin publishes local business details already. */
	public static function on() {
		return (bool) apply_filters( 'wk_store_schema', '1' === WK_Settings::get( 'schema' ) && '' === self::other() );
	}

	/** Rank Math prints its own schema graph (its Schema module is on). */
	public static function rank_math_graph() {
		return class_exists( '\RankMath\Helper' ) && method_exists( '\RankMath\Helper', 'is_module_active' ) && \RankMath\Helper::is_module_active( 'rich-snippet' );
	}

	/**
	 * Rank Math's graph with the store as the site's organization: the entry its web site, pages and
	 * posts point to as publisher keeps its @id, and takes the store's type and details. Rank Math's
	 * own logo and profiles are kept where the store has none.
	 */
	public static function rank_math( $data ) {
		if ( ! is_array( $data ) || ! self::on() ) {
			return $data;
		}
		$old   = isset( $data['publisher'] ) && is_array( $data['publisher'] ) ? $data['publisher'] : array();
		$store = self::store();
		unset( $store['@context'] );
		$store['@id'] = ! empty( $old['@id'] ) && is_string( $old['@id'] ) ? $old['@id'] : home_url( '/#organization' );
		if ( ! empty( $old['logo'] ) ) {
			$store['logo'] = $old['logo']; // An image entry other parts of the graph may point to.
		}
		$same = array_values( array_unique( array_merge( (array) ( $store['sameAs'] ?? array() ), (array) ( $old['sameAs'] ?? array() ) ) ) );
		if ( $same ) {
			$store['sameAs'] = $same;
		}
		// Rank Math writes every "&" as "&amp;", which breaks a link with two parts: one part, or none.
		if ( isset( $store['hasMap'] ) && false !== strpos( (string) $store['hasMap'], '&' ) ) {
			parse_str( (string) wp_parse_url( (string) $store['hasMap'], PHP_URL_QUERY ), $args );
			if ( ! empty( $args['query'] ) && is_string( $args['query'] ) ) {
				$store['hasMap'] = 'https://www.google.com/maps?q=' . rawurlencode( $args['query'] );
			} else {
				unset( $store['hasMap'] );
			}
		}
		$data['publisher'] = $store;
		return $data;
	}

	/** The SEO plugin that already publishes local business details, if any. */
	public static function other() {
		if ( class_exists( 'WPSEO_Local_Core' ) ) {
			return 'Yoast Local SEO';
		}
		if ( class_exists( '\RankMath\Helper' ) && method_exists( '\RankMath\Helper', 'is_module_active' ) && \RankMath\Helper::is_module_active( 'local-seo' ) ) {
			return 'Rank Math (Local SEO)';
		}
		return '';
	}

	/** The JewelryStore entry. The "visit requests" email stays private, so it is never included. */
	public static function store() {
		$s    = WK_Settings::all();
		$data = array(
			'@context' => 'https://schema.org',
			'@type'    => 'JewelryStore',
			'@id'      => home_url( '/#store' ),
			'name'     => $s['name'],
			'url'      => home_url( '/' ),
		);
		$tel = preg_replace( '/^tel:/', '', WK_Settings::tel() );
		if ( $tel ) {
			$data['telephone'] = $tel;
		}
		$address = self::address( $s['address'] );
		if ( $address ) {
			$data['address'] = $address;
		}
		$geo = self::geo( $s['geo'] );
		if ( $geo ) {
			$data['geo'] = $geo;
		}
		if ( $s['maps_url'] ) {
			$data['hasMap'] = $s['maps_url'];
		}
		$hours = self::hours( $s['hours'] );
		if ( $hours ) {
			$data['openingHoursSpecification'] = $hours;
		}
		$data['image'] = $s['store_img'] ? $s['store_img'] : WK_URL . 'assets/media/showroom.webp';
		$logo          = get_site_icon_url( 512 );
		if ( ! $logo && has_custom_logo() ) {
			$logo = wp_get_attachment_image_url( (int) get_theme_mod( 'custom_logo' ), 'full' );
		}
		if ( $logo ) {
			$data['logo'] = $logo;
		}
		if ( $s['price_range'] ) {
			$data['priceRange'] = $s['price_range'];
		}
		$same = self::profiles( $s['profiles'] );
		if ( $same ) {
			$data['sameAs'] = $same;
		}
		if ( '' !== (string) ( $s['founded'] ?? '' ) ) {
			$data['foundingDate'] = (string) $s['founded'];
		}
		if ( '' !== trim( (string) ( $s['founder'] ?? '' ) ) ) {
			$data['founder'] = array(
				'@type' => 'Person',
				'name'  => trim( (string) $s['founder'] ),
			);
		}
		$areas = array_values( array_filter( array_map( 'trim', explode( "\n", (string) ( $s['area_served'] ?? '' ) ) ) ) );
		if ( $areas ) {
			$data['areaServed'] = array_map(
				static function ( $area ) {
					return array(
						'@type' => 'Place',
						'name'  => $area,
					);
				},
				$areas
			);
		}
		return apply_filters( 'wk_store_schema_data', $data );
	}

	/** "10460 Broadway, Crown Point, IN 46307" in its parts (a US address); otherwise the whole line. */
	public static function address( $line ) {
		$line = trim( (string) $line );
		if ( '' === $line ) {
			return null;
		}
		if ( preg_match( '/^(.+?),\s*([^,]+?),\s*([A-Za-z]{2})\.?\s+(\d{5}(?:-\d{4})?)(?:\s*,\s*(?:USA?|United States))?$/', $line, $m ) ) {
			return array(
				'@type'           => 'PostalAddress',
				'streetAddress'   => $m[1],
				'addressLocality' => $m[2],
				'addressRegion'   => strtoupper( $m[3] ),
				'postalCode'      => $m[4],
				'addressCountry'  => 'US',
			);
		}
		return array( '@type' => 'PostalAddress', 'streetAddress' => $line );
	}

	/** "41.41672, -87.36543" (a pin copied from Google Maps) as coordinates. */
	public static function geo( $pin ) {
		if ( ! preg_match( '/^\s*(-?\d{1,2}(?:\.\d+)?)\s*,\s*(-?\d{1,3}(?:\.\d+)?)\s*$/', (string) $pin, $m ) ) {
			return null;
		}
		$lat = (float) $m[1];
		$lng = (float) $m[2];
		if ( abs( $lat ) > 90 || abs( $lng ) > 180 ) {
			return null;
		}
		return array( '@type' => 'GeoCoordinates', 'latitude' => $lat, 'longitude' => $lng );
	}

	/** Opening hours, the days with the same times grouped; closed days are left out. */
	public static function hours( $h ) {
		$groups = array();
		foreach ( array( 1, 2, 3, 4, 5, 6, 0 ) as $d ) {
			$row = isset( $h[ $d ] ) ? (array) $h[ $d ] : array();
			if ( ! empty( $row['closed'] ) || empty( $row['open'] ) || empty( $row['close'] ) ) {
				continue;
			}
			$open  = self::hm( $row['open'] );
			$close = self::hm( $row['close'] );
			$k     = $open . '-' . $close;
			if ( ! isset( $groups[ $k ] ) ) {
				$groups[ $k ] = array( '@type' => 'OpeningHoursSpecification', 'dayOfWeek' => array(), 'opens' => $open, 'closes' => $close );
			}
			$groups[ $k ]['dayOfWeek'][] = self::DAYS[ $d ];
		}
		return array_values( $groups );
	}

	/** Profile links, one per line; anything that isn't a web address is dropped. */
	public static function profiles( $text ) {
		$out = array();
		foreach ( preg_split( '/\s*[\r\n]+\s*/', trim( (string) $text ) ) as $url ) {
			if ( preg_match( '#^[a-z0-9-]+(?:\.[a-z0-9-]+)+(?:[/?\#]\S*)?$#i', $url ) ) {
				$url = 'https://' . $url; // "www.yelp.com/biz/…" without its https://
			}
			if ( ! preg_match( '#^https?://[^\s/?\#]+\.[a-z]{2,}(?:[/?\#]\S*)?$#i', $url ) ) {
				continue;
			}
			$url = esc_url_raw( $url, array( 'http', 'https' ) );
			if ( $url ) {
				$out[] = $url;
			}
		}
		return array_values( array_unique( $out ) );
	}

	private static function hm( $t ) {
		$p = array_map( 'intval', explode( ':', (string) $t ) ) + array( 0, 0 );
		return sprintf( '%02d:%02d', $p[0], $p[1] );
	}
}
