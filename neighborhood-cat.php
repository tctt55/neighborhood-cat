<?php
/**
 * Plugin Name:       Neighborhood Cat
 * Description:       Feral cat tracking: neighbors report cats they see, Cat Admins review the reports and keep one record per cat.
 * Version:           0.1.4
 * Author:            Thomas Thompson
 * Text Domain:       neighborhood-cat
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Keep in step with "Version:" in the header above.
define( 'NCAT_VERSION', '0.1.4' );
define( 'NCAT_PATH', plugin_dir_path( __FILE__ ) );
define( 'NCAT_URL', plugin_dir_url( __FILE__ ) );

/*
 * Updates (0.1.3): WordPress checks GitHub releases of tctt55/neighborhood-cat
 * and offers "Update now" on the Plugins screen when a release has a higher
 * version. Each release needs the plugin zip (made by build.ps1) attached.
 * The library is the same one TroopPress uses; it copes with both loading it.
 */
if ( is_readable( NCAT_PATH . 'vendor/plugin-update-checker/plugin-update-checker.php' ) ) {
	require_once NCAT_PATH . 'vendor/plugin-update-checker/plugin-update-checker.php';
	$ncat_update_checker = YahnisElsts\PluginUpdateChecker\v6\PucFactory::buildUpdateChecker(
		'https://github.com/tctt55/neighborhood-cat/',
		__FILE__,
		'neighborhood-cat'
	);
	$ncat_update_checker->getVcsApi()->enableReleaseAssets( '/neighborhood-cat.*\.zip($|[?&#])/i' );
}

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
