<?php
/**
 * Plugin Name:       Neighborhood Cat
 * Description:       Feral cat tracking: neighbors report cats they see, Cat Admins review the reports and keep one record per cat.
 * Version:           0.1.1
 * Author:            Thomas Thompson
 * Text Domain:       neighborhood-cat
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Keep in step with "Version:" in the header above.
define( 'NCAT_VERSION', '0.1.1' );
define( 'NCAT_PATH', plugin_dir_path( __FILE__ ) );
define( 'NCAT_URL', plugin_dir_url( __FILE__ ) );

require_once NCAT_PATH . 'includes/install.php';  // Tables, Cat Admin role.
require_once NCAT_PATH . 'includes/choices.php';  // Areas, colours, statuses...
require_once NCAT_PATH . 'includes/cats.php';     // Cat records, photos, merging.
require_once NCAT_PATH . 'includes/reports.php';  // Reports from the public form.
require_once NCAT_PATH . 'includes/photo-location.php'; // Photo GPS read, then removed from the files.
require_once NCAT_PATH . 'includes/care.php';     // TNR and care log, Needs TNR, dashboard numbers.
require_once NCAT_PATH . 'public/report-form.php'; // [ncat_report_form].
require_once NCAT_PATH . 'public/cats.php';        // [ncat_cats]: the cat list and each cat's page.

if ( is_admin() ) {
	require_once NCAT_PATH . 'admin/admin.php';
	require_once NCAT_PATH . 'admin/tnr.php'; // Dashboard, Needs TNR, care log.
}

register_activation_hook( __FILE__, 'ncat_install' );
