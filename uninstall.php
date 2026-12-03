<?php
/**
 * Uninstall: remove the plugin's options and cached orbital data.
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'satpasses_options' );
delete_option( 'satpasses_tles_last_good' );
delete_transient( 'satpasses_tles' );
