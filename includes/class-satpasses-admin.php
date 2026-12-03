<?php
/**
 * Settings > Satellite Passes.
 *
 * Location, prediction window, TLE source and the satellite table
 * (enabled, name, NORAD ID, uplink, downlink, mode, notes). One blank
 * row is always offered so a satellite can be added; it only predicts
 * if its NORAD ID appears in the CelesTrak amateur feed.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SatPasses_Admin {

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'settings' ) );
		add_action( 'admin_post_satpasses_refresh_tles', array( __CLASS__, 'refresh_tles' ) );
	}

	public static function menu() {
		add_options_page(
			__( 'Satellite Passes', 'sat-passes' ),
			__( 'Satellite Passes', 'sat-passes' ),
			'manage_options',
			'sat-passes',
			array( __CLASS__, 'page' )
		);
	}

	public static function settings() {
		register_setting(
			'satpasses_options',
			'satpasses_options',
			array( 'sanitize_callback' => array( __CLASS__, 'sanitize' ) )
		);

		add_settings_section(
			'satpasses_location',
			__( 'Station location', 'sat-passes' ),
			'__return_false',
			'sat-passes'
		);
		add_settings_field( 'satpasses_lat', __( 'Latitude', 'sat-passes' ), array( __CLASS__, 'field_lat' ), 'sat-passes', 'satpasses_location' );
		add_settings_field( 'satpasses_lon', __( 'Longitude', 'sat-passes' ), array( __CLASS__, 'field_lon' ), 'sat-passes', 'satpasses_location' );
		add_settings_field( 'satpasses_height', __( 'Height above sea level (m)', 'sat-passes' ), array( __CLASS__, 'field_height' ), 'sat-passes', 'satpasses_location' );

		add_settings_section(
			'satpasses_prediction',
			__( 'Prediction', 'sat-passes' ),
			'__return_false',
			'sat-passes'
		);
		add_settings_field( 'satpasses_min_elev', __( 'Minimum elevation (°)', 'sat-passes' ), array( __CLASS__, 'field_min_elev' ), 'sat-passes', 'satpasses_prediction' );
		add_settings_field( 'satpasses_days', __( 'Days ahead', 'sat-passes' ), array( __CLASS__, 'field_days' ), 'sat-passes', 'satpasses_prediction' );

		add_settings_section(
			'satpasses_tle',
			__( 'Orbital data', 'sat-passes' ),
			'__return_false',
			'sat-passes'
		);
		add_settings_field( 'satpasses_tle_url', __( 'TLE feed URL', 'sat-passes' ), array( __CLASS__, 'field_tle_url' ), 'sat-passes', 'satpasses_tle' );

		add_settings_section(
			'satpasses_sats',
			__( 'Satellites', 'sat-passes' ),
			'__return_false',
			'sat-passes'
		);
		add_settings_field( 'satpasses_sat_table', __( 'Tracked satellites', 'sat-passes' ), array( __CLASS__, 'field_sat_table' ), 'sat-passes', 'satpasses_sats' );
	}

	public static function sanitize( $input ) {
		$defaults = satpasses_default_options();
		$out      = $defaults;

		if ( ! is_array( $input ) ) {
			return $out;
		}

		$out['lat']      = isset( $input['lat'] ) ? max( -90, min( 90, (float) $input['lat'] ) ) : $defaults['lat'];
		$out['lon']      = isset( $input['lon'] ) ? max( -180, min( 180, (float) $input['lon'] ) ) : $defaults['lon'];
		$out['height_m'] = isset( $input['height_m'] ) ? max( 0, min( 9000, (float) $input['height_m'] ) ) : $defaults['height_m'];
		$out['min_elev'] = isset( $input['min_elev'] ) ? max( 0, min( 90, (int) $input['min_elev'] ) ) : $defaults['min_elev'];
		$out['days']     = isset( $input['days'] ) ? max( 1, min( 7, (int) $input['days'] ) ) : $defaults['days'];
		$out['tle_url']  = isset( $input['tle_url'] ) ? esc_url_raw( trim( (string) $input['tle_url'] ) ) : $defaults['tle_url'];
		if ( '' === $out['tle_url'] ) {
			$out['tle_url'] = $defaults['tle_url'];
		}

		$sats = array();
		if ( isset( $input['satellites'] ) && is_array( $input['satellites'] ) ) {
			foreach ( $input['satellites'] as $row ) {
				if ( ! is_array( $row ) ) {
					continue;
				}
				$norad = isset( $row['norad'] ) ? (int) $row['norad'] : 0;
				$name  = isset( $row['name'] ) ? sanitize_text_field( (string) $row['name'] ) : '';
				if ( $norad <= 0 || '' === $name ) {
					continue;
				}
				$sats[] = array(
					'norad'   => $norad,
					'name'    => $name,
					'up'      => isset( $row['up'] ) ? sanitize_text_field( (string) $row['up'] ) : '',
					'down'    => isset( $row['down'] ) ? sanitize_text_field( (string) $row['down'] ) : '',
					'mode'    => isset( $row['mode'] ) ? sanitize_text_field( (string) $row['mode'] ) : '',
					'notes'   => isset( $row['notes'] ) ? sanitize_text_field( (string) $row['notes'] ) : '',
					'enabled' => ! empty( $row['enabled'] ),
				);
			}
		}
		$out['satellites'] = ! empty( $sats ) ? $sats : $defaults['satellites'];

		return $out;
	}

	public static function refresh_tles() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'sat-passes' ) );
		}
		check_admin_referer( 'satpasses_refresh_tles' );
		$result = SatPasses_TLE::refresh();
		$args   = array(
			'page'            => 'sat-passes',
			'satpasses_msg'   => ! empty( $result['tles'] ) ? 'refreshed' : 'failed',
			'satpasses_count' => count( $result['tles'] ),
		);
		wp_safe_redirect( add_query_arg( $args, admin_url( 'options-general.php' ) ) );
		exit;
	}

	public static function page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$msg = isset( $_GET['satpasses_msg'] ) ? sanitize_key( wp_unslash( $_GET['satpasses_msg'] ) ) : '';
		if ( 'refreshed' === $msg ) {
			$count = isset( $_GET['satpasses_count'] ) ? (int) $_GET['satpasses_count'] : 0;
			printf(
				'<div class="notice notice-success is-dismissible"><p>%s</p></div>',
				esc_html( sprintf( __( 'Orbital data refreshed — %d satellite(s) found.', 'sat-passes' ), $count ) )
			);
		} elseif ( 'failed' === $msg ) {
			echo '<div class="notice notice-error is-dismissible"><p>' . esc_html__( 'The TLE fetch failed. The saved copy (if any) is still in use.', 'sat-passes' ) . '</p></div>';
		}

		$tle_data = SatPasses_TLE::get_tles();
		?>
		<div class="wrap">
			<h1><?php echo esc_html__( 'Satellite Passes', 'sat-passes' ); ?></h1>
			<p><?php echo esc_html__( 'Use the shortcode [sat_passes] on any page or post. Add days="3" min_elev="10" or sats="25544,27607" to override the defaults for one page.', 'sat-passes' ); ?></p>
			<p>
				<?php
				if ( ! empty( $tle_data['tles'] ) ) {
					printf(
						/* translators: 1: number of satellites, 2: date/time of the fetch. */
						esc_html__( 'Orbital data: %1$d satellite(s), fetched %2$s.', 'sat-passes' ),
						count( $tle_data['tles'] ),
						esc_html( $tle_data['fetched_at'] ? wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $tle_data['fetched_at'] ) : __( 'never', 'sat-passes' ) )
					);
					if ( ! empty( $tle_data['stale'] ) ) {
						echo ' ' . esc_html__( 'This is saved data — the latest fetch failed.', 'sat-passes' );
					}
				} else {
					echo esc_html__( 'No orbital data yet.', 'sat-passes' );
				}
				?>
				<a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=satpasses_refresh_tles' ), 'satpasses_refresh_tles' ) ); ?>"><?php echo esc_html__( 'Refresh orbital data now', 'sat-passes' ); ?></a>
			</p>
			<form method="post" action="options.php">
				<?php
				settings_fields( 'satpasses_options' );
				do_settings_sections( 'sat-passes' );
				submit_button();
				?>
			</form>
		</div>
		<?php
	}

	// --- Field renderers ---

	private static function options() {
		return satpasses_get_options();
	}

	public static function field_lat() {
		$o = self::options();
		printf( '<input type="number" step="0.01" min="-90" max="90" name="satpasses_options[lat]" value="%s" />', esc_attr( $o['lat'] ) );
	}

	public static function field_lon() {
		$o = self::options();
		printf( '<input type="number" step="0.01" min="-180" max="180" name="satpasses_options[lon]" value="%s" />', esc_attr( $o['lon'] ) );
	}

	public static function field_height() {
		$o = self::options();
		printf( '<input type="number" step="1" min="0" max="9000" name="satpasses_options[height_m]" value="%s" />', esc_attr( $o['height_m'] ) );
	}

	public static function field_min_elev() {
		$o = self::options();
		printf( '<input type="number" step="1" min="0" max="90" name="satpasses_options[min_elev]" value="%d" />', (int) $o['min_elev'] );
		echo '<p class="description">' . esc_html__( 'Passes below this elevation are not shown. 10° is a good default for a rooftop antenna.', 'sat-passes' ) . '</p>';
	}

	public static function field_days() {
		$o = self::options();
		printf( '<input type="number" step="1" min="1" max="7" name="satpasses_options[days]" value="%d" />', (int) $o['days'] );
	}

	public static function field_tle_url() {
		$o = self::options();
		printf( '<input type="url" class="regular-text" name="satpasses_options[tle_url]" value="%s" />', esc_attr( $o['tle_url'] ) );
		echo '<p class="description">' . esc_html__( 'CelesTrak amateur catalogue. TLEs are cached for 6 hours.', 'sat-passes' ) . '</p>';
	}

	public static function field_sat_table() {
		$o    = self::options();
		$rows = $o['satellites'];
		$rows[] = array(
			'norad'   => '',
			'name'    => '',
			'up'      => '',
			'down'    => '',
			'mode'    => '',
			'notes'   => '',
			'enabled' => false,
		);
		?>
		<table class="widefat fixed" style="max-width: 900px;">
			<thead><tr>
				<th style="width: 40px;"><?php echo esc_html__( 'On', 'sat-passes' ); ?></th>
				<th><?php echo esc_html__( 'Name', 'sat-passes' ); ?></th>
				<th><?php echo esc_html__( 'NORAD', 'sat-passes' ); ?></th>
				<th><?php echo esc_html__( 'Uplink MHz', 'sat-passes' ); ?></th>
				<th><?php echo esc_html__( 'Downlink MHz', 'sat-passes' ); ?></th>
				<th><?php echo esc_html__( 'Mode', 'sat-passes' ); ?></th>
				<th><?php echo esc_html__( 'Notes', 'sat-passes' ); ?></th>
			</tr></thead>
			<tbody>
			<?php foreach ( $rows as $i => $row ) : ?>
				<tr>
					<td><input type="checkbox" name="satpasses_options[satellites][<?php echo (int) $i; ?>][enabled]" value="1" <?php checked( ! empty( $row['enabled'] ) ); ?> /></td>
					<td><input type="text" name="satpasses_options[satellites][<?php echo (int) $i; ?>][name]" value="<?php echo esc_attr( $row['name'] ); ?>" /></td>
					<td><input type="number" step="1" min="0" style="width: 90px;" name="satpasses_options[satellites][<?php echo (int) $i; ?>][norad]" value="<?php echo esc_attr( $row['norad'] ); ?>" /></td>
					<td><input type="text" name="satpasses_options[satellites][<?php echo (int) $i; ?>][up]" value="<?php echo esc_attr( $row['up'] ); ?>" /></td>
					<td><input type="text" name="satpasses_options[satellites][<?php echo (int) $i; ?>][down]" value="<?php echo esc_attr( $row['down'] ); ?>" /></td>
					<td><input type="text" name="satpasses_options[satellites][<?php echo (int) $i; ?>][mode]" value="<?php echo esc_attr( $row['mode'] ); ?>" /></td>
					<td><input type="text" class="large-text" name="satpasses_options[satellites][<?php echo (int) $i; ?>][notes]" value="<?php echo esc_attr( $row['notes'] ); ?>" /></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<p class="description"><?php echo esc_html__( 'Leave the last row blank to ignore it. A satellite only predicts if its NORAD ID is in the CelesTrak amateur feed.', 'sat-passes' ); ?></p>
		<?php
	}
}
