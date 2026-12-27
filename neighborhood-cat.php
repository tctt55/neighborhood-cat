<?php
/**
 * Plugin Name:       Neighborhood Cat
 * Description:       Feral Cat tracking database
 * Version:           0.1.0
 * Author:            Thomas Thompson
 * Text Domain:       neighborhood-cat
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Keep in step with "Version:" in the header above.
define( 'NCAT_VERSION', '0.1.0' );
define( 'NCAT_PATH', plugin_dir_path( __FILE__ ) );
define( 'NCAT_URL', plugin_dir_url( __FILE__ ) );
