<?php
/**
 * Fetches two-line element sets from CelesTrak and caches them.
 *
 * The full amateur catalogue is fetched and only the NORAD IDs in the
 * plugin's satellite list are kept. A 6-hour transient holds the fresh
 * copy; the last good fetch is kept in an option as a fallback so a
 * failed fetch never leaves the shortcode with nothing.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SatPasses_TLE {

	const TRANSIENT_KEY = 'satpasses_tles';
	const OPTION_KEY    = 'satpasses_tles_last_good';
	const CACHE_SECONDS = 6 * HOUR_IN_SECONDS;

	/**
	 * @param bool $force Ignore the transient and fetch now.
	 * @return array { tles: [norad => [line1, line2]], fetched_at: int, stale: bool, error: string|null }
	 */
	public static function get_tles( $force = false ) {
		if ( ! $force ) {
			$cached = get_transient( self::TRANSIENT_KEY );
			if ( is_array( $cached ) && ! empty( $cached['tles'] ) ) {
				$cached['stale'] = false;
				$cached['error'] = null;
				return $cached;
			}
		}

		$options = satpasses_get_options();
		$wanted  = array();
		foreach ( $options['satellites'] as $sat ) {
			if ( ! empty( $sat['enabled'] ) && ! empty( $sat['norad'] ) ) {
				$wanted[] = (int) $sat['norad'];
			}
		}

		$result = self::fetch( $options['tle_url'], $wanted );

		if ( ! empty( $result['tles'] ) ) {
			$result['fetched_at'] = time();
			$result['stale']      = false;
			set_transient( self::TRANSIENT_KEY, $result, self::CACHE_SECONDS );
			update_option( self::OPTION_KEY, $result, false );
			return $result;
		}

		// Fetch failed or found none of our satellites: fall back to last good.
		$last = get_option( self::OPTION_KEY, array() );
		if ( is_array( $last ) && ! empty( $last['tles'] ) ) {
			$last['stale'] = true;
			$last['error'] = $result['error'];
			return $last;
		}

		$result['fetched_at'] = 0;
		$result['stale']      = true;
		return $result;
	}

	public static function refresh() {
		delete_transient( self::TRANSIENT_KEY );
		return self::get_tles( true );
	}

	/**
	 * @param string $url    CelesTrak TLE URL.
	 * @param int[]  $wanted NORAD catalogue numbers to keep.
	 * @return array { tles: [norad => [line1, line2]], error: string|null }
	 */
	public static function fetch( $url, $wanted ) {
		$out = array(
			'tles'  => array(),
			'error' => null,
		);

		if ( empty( $wanted ) ) {
			$out['error'] = __( 'No satellites are enabled.', 'sat-passes' );
			return $out;
		}

		$response = wp_remote_get(
			$url,
			array(
				'timeout'    => 20,
				'user-agent' => 'Satellite Pass Predictor/' . SATPASSES_VERSION . ' (WordPress; https://mm0zif.radio/)',
			)
		);

		if ( is_wp_error( $response ) ) {
			$out['error'] = $response->get_error_message();
			return $out;
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( 200 !== $code ) {
			$out['error'] = sprintf(
				/* translators: %d: HTTP status code. */
				__( 'CelesTrak returned HTTP %d.', 'sat-passes' ),
				$code
			);
			return $out;
		}

		$out['tles'] = self::parse( wp_remote_retrieve_body( $response ), $wanted );

		if ( empty( $out['tles'] ) ) {
			$out['error'] = __( 'CelesTrak answered, but none of the enabled satellites were in the reply.', 'sat-passes' );
		}

		return $out;
	}

	/**
	 * Parse a 3-line TLE file, keeping only the wanted NORAD IDs.
	 * Tolerates CRLF, blank lines and stray whitespace.
	 *
	 * @param string $body   Raw TLE text.
	 * @param int[]  $wanted NORAD catalogue numbers to keep.
	 * @return array [norad => [line1, line2]]
	 */
	public static function parse( $body, $wanted ) {
		$wanted = array_map( 'intval', (array) $wanted );
		$lines  = preg_split( "/\r\n|\r|\n/", (string) $body );
		$lines  = array_values( array_filter( array_map( 'trim', $lines ), 'strlen' ) );

		$found = array();
		$count = count( $lines );
		for ( $i = 0; $i + 2 < $count; $i += 3 ) {
			$line1 = $lines[ $i + 1 ];
			$line2 = $lines[ $i + 2 ];
			if ( '1 ' !== substr( $line1, 0, 2 ) || '2 ' !== substr( $line2, 0, 2 ) ) {
				continue;
			}
			$norad = (int) substr( $line1, 2, 5 );
			if ( in_array( $norad, $wanted, true ) ) {
				$found[ $norad ] = array( $line1, $line2 );
			}
		}
		return $found;
	}
}
