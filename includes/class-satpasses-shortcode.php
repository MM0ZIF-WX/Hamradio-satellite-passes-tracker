<?php
/**
 * The [sat_passes] shortcode.
 *
 * The server only supplies TLEs and settings. All pass maths runs in the
 * visitor's browser with satellite.js (SGP4), so the server does no
 * orbit propagation and the times shown use the visitor's own clock.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SatPasses_Shortcode {

	public static function init() {
		add_shortcode( 'sat_passes', array( __CLASS__, 'render' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register_assets' ) );
	}

	public static function register_assets() {
		wp_register_script(
			'satellite-js',
			'https://cdn.jsdelivr.net/npm/satellite.js@5.0.0/dist/satellite.min.js',
			array(),
			'5.0.0',
			true
		);
		wp_register_script(
			'sat-passes',
			SATPASSES_PLUGIN_URL . 'assets/js/sat-passes.js',
			array( 'satellite-js' ),
			SATPASSES_VERSION,
			true
		);
		wp_register_style(
			'sat-passes',
			SATPASSES_PLUGIN_URL . 'assets/css/sat-passes.css',
			array(),
			SATPASSES_VERSION
		);
	}

	/**
	 * @param array $atts Shortcode attributes: days, min_elev, sats (comma-separated NORAD IDs).
	 * @return string
	 */
	public static function render( $atts ) {
		$options = satpasses_get_options();

		$atts = shortcode_atts(
			array(
				'days'     => $options['days'],
				'min_elev' => $options['min_elev'],
				'sats'     => '',
			),
			$atts,
			'sat_passes'
		);

		$days     = max( 1, min( 7, (int) $atts['days'] ) );
		$min_elev = max( 0, min( 90, (int) $atts['min_elev'] ) );

		$only = array();
		if ( '' !== trim( (string) $atts['sats'] ) ) {
			foreach ( explode( ',', (string) $atts['sats'] ) as $part ) {
				$norad = (int) trim( $part );
				if ( $norad > 0 ) {
					$only[] = $norad;
				}
			}
		}

		$tle_data = SatPasses_TLE::get_tles();

		$sats = array();
		foreach ( $options['satellites'] as $sat ) {
			$norad = (int) $sat['norad'];
			if ( empty( $sat['enabled'] ) || $norad <= 0 ) {
				continue;
			}
			if ( ! empty( $only ) && ! in_array( $norad, $only, true ) ) {
				continue;
			}
			if ( empty( $tle_data['tles'][ $norad ] ) ) {
				continue;
			}
			$sats[] = array(
				'norad' => $norad,
				'name'  => (string) $sat['name'],
				'up'    => (string) $sat['up'],
				'down'  => (string) $sat['down'],
				'mode'  => (string) $sat['mode'],
				'notes' => (string) $sat['notes'],
				'tle1'  => $tle_data['tles'][ $norad ][0],
				'tle2'  => $tle_data['tles'][ $norad ][1],
			);
		}

		wp_enqueue_script( 'sat-passes' );
		wp_enqueue_style( 'sat-passes' );

		wp_localize_script(
			'sat-passes',
			'SatPassesData',
			array(
				'lat'         => (float) $options['lat'],
				'lon'         => (float) $options['lon'],
				'height_m'    => (float) $options['height_m'],
				'min_elev'    => $min_elev,
				'days'        => $days,
				'sats'        => $sats,
				'tle_fetched' => (int) $tle_data['fetched_at'],
				'tle_stale'   => ! empty( $tle_data['stale'] ),
				'tle_error'   => $tle_data['error'],
				'i18n'        => array(
					'loading'       => __( 'Working out the passes…', 'sat-passes' ),
					'no_lib'        => __( 'Could not load the orbit library (satellite.js). Check your connection and refresh.', 'sat-passes' ),
					'no_tle'        => __( 'No orbital data available right now. The TLE fetch failed and there is no saved copy.', 'sat-passes' ),
					'no_passes'     => __( 'No passes above %d° in the next %d days.', 'sat-passes' ),
					'next_pass'     => __( 'Next pass', 'sat-passes' ),
					'in_progress'   => __( 'Up now', 'sat-passes' ),
					'tle_line'      => __( 'Orbital data (TLE) from CelesTrak, fetched %s.', 'sat-passes' ),
					'tle_stale'     => __( 'Showing saved orbital data from %s — the latest fetch failed, so times may drift.', 'sat-passes' ),
					'aos'           => __( 'Rises', 'sat-passes' ),
					'tca'           => __( 'Highest', 'sat-passes' ),
					'los'           => __( 'Sets', 'sat-passes' ),
					'max_el'        => __( 'Max el.', 'sat-passes' ),
					'duration'      => __( 'Length', 'sat-passes' ),
					'direction'     => __( 'Direction', 'sat-passes' ),
					'up'            => __( 'Up', 'sat-passes' ),
					'down'          => __( 'Down', 'sat-passes' ),
					'local_time'    => __( 'Local time', 'sat-passes' ),
					'utc_time'      => __( 'UTC', 'sat-passes' ),
				),
			)
		);

		ob_start();
		?>
		<div class="satpasses" id="satpasses">
			<p class="satpasses-loading"><?php echo esc_html__( 'Working out the passes…', 'sat-passes' ); ?></p>
			<noscript><p><?php echo esc_html__( 'This predictor needs JavaScript — the pass maths runs in your browser.', 'sat-passes' ); ?></p></noscript>
		</div>
		<?php
		return ob_get_clean();
	}
}
