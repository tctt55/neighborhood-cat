<?php
/**
 * Database tables and the Cat Admin role.
 *
 *   ncat_cats     One row per cat (the reviewed, best-known description).
 *   ncat_reports  One row per form submission: what the neighbor saw (and, optionally, the address: Cat Admins only).
 *   ncat_photos   Photos (Media Library attachments) from reports, and which cat they show; the GPS read from them
 *                 (Cat Admins only) and whether the stored file has had its camera data removed (is_clean).
 *
 *   ncat_care     TNR and care log per cat (trapped, spay/neuter, vaccines, status changes...).
 *
 * Seen dates come from the reports linked to a cat, and "fixed" from the care log
 * and ear tip (joined, not copied).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'NCAT_DB_VERSION', '0.1.3' ); // 0.1.3: care log; cats.microchip, cats.born_on. // 0.1.1: reports.address. 0.1.2: phone location on reports; GPS, time and cleaned flag on photos.
define( 'NCAT_CAP', 'ncat_manage' ); // Review reports and edit cats.

/**
 * @param string $name cats|reports|photos.
 * @return string
 */
function ncat_table( $name ) {
	global $wpdb;
	return $wpdb->prefix . 'ncat_' . $name;
}

/** Create or update the tables and the role. */
function ncat_install() {
	global $wpdb;
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	$charset = $wpdb->get_charset_collate();
	$cats    = ncat_table( 'cats' );
	$reports = ncat_table( 'reports' );
	$photos  = ncat_table( 'photos' );
	$care    = ncat_table( 'care' );

	dbDelta(
		"CREATE TABLE {$cats} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  name varchar(100) NOT NULL DEFAULT '',
  status varchar(20) NOT NULL DEFAULT 'outdoor',
  sex varchar(10) NOT NULL DEFAULT 'unknown',
  ear_tip varchar(10) NOT NULL DEFAULT 'unknown',
  color varchar(20) NOT NULL DEFAULT '',
  pattern varchar(20) NOT NULL DEFAULT '',
  markings varchar(255) NOT NULL DEFAULT '',
  area varchar(50) NOT NULL DEFAULT '',
  microchip varchar(30) NOT NULL DEFAULT '',
  born_on date DEFAULT NULL,
  description text,
  notes text,
  photo_id bigint(20) unsigned DEFAULT NULL,
  is_public tinyint(1) NOT NULL DEFAULT 1,
  merged_into bigint(20) unsigned DEFAULT NULL,
  created_at datetime DEFAULT NULL,
  updated_at datetime DEFAULT NULL,
  PRIMARY KEY  (id),
  KEY status (status),
  KEY area (area)
) {$charset};"
	);
	dbDelta(
		"CREATE TABLE {$reports} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  status varchar(20) NOT NULL DEFAULT 'new',
  cat_id bigint(20) unsigned DEFAULT NULL,
  suggested_cat_id bigint(20) unsigned DEFAULT NULL,
  first_name varchar(100) NOT NULL DEFAULT '',
  last_name varchar(100) NOT NULL DEFAULT '',
  phone varchar(30) NOT NULL DEFAULT '',
  email varchar(100) NOT NULL DEFAULT '',
  seen_on date DEFAULT NULL,
  area varchar(50) NOT NULL DEFAULT '',
  address varchar(255) NOT NULL DEFAULT '',
  lat decimal(9,6) DEFAULT NULL,
  lng decimal(9,6) DEFAULT NULL,
  loc_accuracy int(11) DEFAULT NULL,
  name varchar(100) NOT NULL DEFAULT '',
  sex varchar(10) NOT NULL DEFAULT 'unknown',
  ear_tip varchar(10) NOT NULL DEFAULT 'unknown',
  color varchar(20) NOT NULL DEFAULT '',
  pattern varchar(20) NOT NULL DEFAULT '',
  markings varchar(255) NOT NULL DEFAULT '',
  comments text,
  urgent tinyint(1) NOT NULL DEFAULT 0,
  ip_hash varchar(64) NOT NULL DEFAULT '',
  review_note varchar(255) NOT NULL DEFAULT '',
  reviewed_by bigint(20) unsigned DEFAULT NULL,
  reviewed_at datetime DEFAULT NULL,
  created_at datetime DEFAULT NULL,
  PRIMARY KEY  (id),
  KEY status (status),
  KEY cat_id (cat_id),
  KEY ip_hash (ip_hash)
) {$charset};"
	);
	dbDelta(
		"CREATE TABLE {$photos} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  attachment_id bigint(20) unsigned NOT NULL,
  report_id bigint(20) unsigned DEFAULT NULL,
  cat_id bigint(20) unsigned DEFAULT NULL,
  lat decimal(9,6) DEFAULT NULL,
  lng decimal(9,6) DEFAULT NULL,
  taken_at datetime DEFAULT NULL,
  is_clean tinyint(1) NOT NULL DEFAULT 0,
  created_at datetime DEFAULT NULL,
  PRIMARY KEY  (id),
  KEY report_id (report_id),
  KEY cat_id (cat_id)
) {$charset};"
	);

	dbDelta(
		"CREATE TABLE {$care} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  cat_id bigint(20) unsigned NOT NULL,
  type varchar(20) NOT NULL,
  event_date date NOT NULL,
  clinic varchar(100) NOT NULL DEFAULT '',
  detail varchar(50) NOT NULL DEFAULT '',
  notes text,
  created_by bigint(20) unsigned DEFAULT NULL,
  created_at datetime DEFAULT NULL,
  PRIMARY KEY  (id),
  KEY cat_type (cat_id,type),
  KEY type_date (type,event_date)
) {$charset};"
	);

	ncat_install_role();
	update_option( 'ncat_db_version', NCAT_DB_VERSION );
}

/** Cat Admin: reviews reports and edits cats, nothing else. Site admins can too. */
function ncat_install_role() {
	if ( ! get_role( 'ncat_admin' ) ) {
		add_role(
			'ncat_admin',
			__( 'Cat Admin', 'neighborhood-cat' ),
			array(
				'read'         => true,
				'upload_files' => true,
				NCAT_CAP       => true,
			)
		);
	}
	$admin = get_role( 'administrator' );
	if ( $admin && ! $admin->has_cap( NCAT_CAP ) ) {
		$admin->add_cap( NCAT_CAP );
	}
}

/** Updating the plugin (no activation): bring the tables up to date. */
function ncat_maybe_upgrade() {
	if ( get_option( 'ncat_db_version' ) !== NCAT_DB_VERSION ) {
		ncat_install();
	}
}
add_action( 'plugins_loaded', 'ncat_maybe_upgrade' );
