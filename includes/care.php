<?php
/**
 * TNR and care: a dated log per cat (trapped, spay/neuter, vaccines,
 * microchip, vet visits, returned, status changes).
 *
 * Whether a cat is fixed is worked out (a spay/neuter entry, or an ear tip
 * seen), not typed in separately.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** @return array type => label */
function ncat_care_types() {
	return array(
		'trapped'     => __( 'Trapped', 'neighborhood-cat' ),
		'spay_neuter' => __( 'Spayed / neutered', 'neighborhood-cat' ),
		'rabies'      => __( 'Rabies vaccine', 'neighborhood-cat' ),
		'fvrcp'       => __( 'FVRCP vaccine', 'neighborhood-cat' ),
		'microchip'   => __( 'Microchipped', 'neighborhood-cat' ),
		'vet_visit'   => __( 'Vet visit', 'neighborhood-cat' ),
		'returned'    => __( 'Returned outdoors', 'neighborhood-cat' ),
		'other'       => __( 'Other', 'neighborhood-cat' ),
		'status'      => __( 'Status changed', 'neighborhood-cat' ), // Logged by the plugin.
	);
}

/**
 * Add a care entry.
 *
 * @param int    $cat_id Cat.
 * @param string $type   From ncat_care_types().
 * @param string $date   Y-m-d.
 * @param array  $extra  clinic, notes, detail.
 * @return int Entry ID, 0 if refused.
 */
function ncat_add_care( $cat_id, $type, $date, $extra = array() ) {
	global $wpdb;
	if ( ! isset( ncat_care_types()[ $type ] ) || ! ncat_get_cat( $cat_id ) ) {
		return 0;
	}
	if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $date ) ) {
		$date = wp_date( 'Y-m-d' );
	}
	$wpdb->insert(
		ncat_table( 'care' ),
		array(
			'cat_id'     => (int) $cat_id,
			'type'       => $type,
			'event_date' => $date,
			'clinic'     => mb_substr( sanitize_text_field( $extra['clinic'] ?? '' ), 0, 100 ),
			'detail'     => mb_substr( sanitize_text_field( $extra['detail'] ?? '' ), 0, 50 ),
			'notes'      => mb_substr( sanitize_textarea_field( $extra['notes'] ?? '' ), 0, 2000 ),
			'created_by' => get_current_user_id() ? get_current_user_id() : null,
			'created_at' => current_time( 'mysql' ),
		)
	);
	return (int) $wpdb->insert_id;
}

/**
 * A cat's care log, newest first.
 *
 * @param int $cat_id Cat.
 * @return array[]
 */
function ncat_care_log( $cat_id ) {
	global $wpdb;
	return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . ncat_table( 'care' ) . ' WHERE cat_id = %d ORDER BY event_date DESC, id DESC', $cat_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
}

/**
 * Delete a care entry.
 *
 * @param int $id Entry.
 * @return int The cat it belonged to (0 if none).
 */
function ncat_delete_care( $id ) {
	global $wpdb;
	$cat = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT cat_id FROM ' . ncat_table( 'care' ) . ' WHERE id = %d', $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	$wpdb->delete( ncat_table( 'care' ), array( 'id' => (int) $id ) );
	return $cat;
}

/**
 * SQL that is true when cat alias c is fixed.
 *
 * @return string
 */
function ncat_fixed_sql() {
	return "(c.ear_tip IN ('left','right') OR EXISTS (SELECT 1 FROM " . ncat_table( 'care' ) . " k WHERE k.cat_id = c.id AND k.type = 'spay_neuter'))";
}

/**
 * Is the cat spayed/neutered (as far as we know)?
 *
 * @param array $cat Cat row.
 * @return bool
 */
function ncat_is_fixed( $cat ) {
	global $wpdb;
	if ( in_array( $cat['ear_tip'], array( 'left', 'right' ), true ) ) {
		return true;
	}
	return (bool) $wpdb->get_var( $wpdb->prepare( 'SELECT 1 FROM ' . ncat_table( 'care' ) . " WHERE cat_id = %d AND type = 'spay_neuter' LIMIT 1", $cat['id'] ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
}

/** How long a rabies vaccine lasts (Cats > Settings), in years. */
function ncat_rabies_years() {
	$y = (int) get_option( 'ncat_rabies_years', 1 );
	return in_array( $y, array( 1, 3 ), true ) ? $y : 1;
}

/**
 * When the next rabies vaccine is due.
 *
 * @param int $cat_id Cat.
 * @return string|null Y-m-d, or null if never vaccinated here.
 */
function ncat_rabies_due( $cat_id ) {
	global $wpdb;
	$last = $wpdb->get_var( $wpdb->prepare( 'SELECT MAX(event_date) FROM ' . ncat_table( 'care' ) . " WHERE cat_id = %d AND type = 'rabies'", $cat_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	return $last ? gmdate( 'Y-m-d', strtotime( $last . ' +' . ncat_rabies_years() . ' year' ) ) : null;
}

/**
 * Outdoor cats that aren't fixed, most recently seen first, with their latest
 * report's address (for trappers).
 *
 * @param string $area Only this area.
 * @return array[] Cat rows with reports, last_seen, last_address, last_lat, last_lng, last_report_id, trapped_on.
 */
function ncat_needs_tnr( $area = '' ) {
	global $wpdb;
	$c     = ncat_table( 'cats' );
	$r     = ncat_table( 'reports' );
	$k     = ncat_table( 'care' );
	$where = "c.status IN ('outdoor','missing') AND NOT " . ncat_fixed_sql();
	$vals  = array();
	if ( '' !== $area ) {
		$where .= ' AND c.area = %s';
		$vals[] = $area;
	}
	$sql = "SELECT c.*,
			( SELECT COUNT(*) FROM {$r} r WHERE r.cat_id = c.id AND r.status = 'linked' ) AS reports,
			( SELECT MAX(r.seen_on) FROM {$r} r WHERE r.cat_id = c.id AND r.status = 'linked' ) AS last_seen,
			( SELECT r.id FROM {$r} r WHERE r.cat_id = c.id AND r.status = 'linked' ORDER BY r.seen_on DESC, r.id DESC LIMIT 1 ) AS last_report_id,
			( SELECT MAX(k.event_date) FROM {$k} k WHERE k.cat_id = c.id AND k.type = 'trapped' ) AS trapped_on
		FROM {$c} c WHERE {$where}
		ORDER BY last_seen IS NULL, last_seen DESC, c.id DESC";
	$rows = (array) $wpdb->get_results( $vals ? $wpdb->prepare( $sql, $vals ) : $sql, ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	// Where to look: the latest report that has an address or a location.
	foreach ( $rows as &$row ) {
		$row['last_address'] = '';
		$row['last_point']   = null;
		foreach ( ncat_list_reports( 'linked', (int) $row['id'] ) as $rep ) {
			$pt = ncat_report_point( $rep );
			if ( '' !== $rep['address'] || $pt ) {
				$row['last_address'] = $rep['address'];
				$row['last_point']   = $pt;
				break;
			}
		}
	}
	unset( $row );
	return $rows;
}

/**
 * Numbers for the dashboard.
 *
 * @param int $year Year for "this year".
 * @return array
 */
function ncat_dashboard_numbers( $year ) {
	global $wpdb;
	$c     = ncat_table( 'cats' );
	$k     = ncat_table( 'care' );
	$r     = ncat_table( 'reports' );
	$fixed = ncat_fixed_sql();
	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$out = array(
		'outdoor'       => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$c} c WHERE c.status = 'outdoor'" ),
		'outdoor_fixed' => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$c} c WHERE c.status = 'outdoor' AND {$fixed}" ),
		'known'         => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$c} c WHERE c.status IN ('outdoor','missing','in_care','adoptable')" ),
		'in_care'       => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$c} c WHERE c.status IN ('in_care','adoptable')" ),
		'needs_tnr'     => count( ncat_needs_tnr() ),
		'new_reports'   => ncat_new_report_count(),
		'year'          => array(
			'fixed'    => (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(DISTINCT cat_id) FROM {$k} WHERE type = 'spay_neuter' AND YEAR(event_date) = %d", $year ) ),
			'trapped'  => (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(DISTINCT cat_id) FROM {$k} WHERE type = 'trapped' AND YEAR(event_date) = %d", $year ) ),
			'adopted'  => (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(DISTINCT cat_id) FROM {$k} WHERE type = 'status' AND detail = 'adopted' AND YEAR(event_date) = %d", $year ) ),
			'new_cats' => (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$c} WHERE status <> 'merged' AND YEAR(created_at) = %d", $year ) ),
			'reports'  => (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$r} WHERE status = 'linked' AND YEAR(seen_on) = %d", $year ) ),
		),
	);
	// By area (outdoor cats).
	$out['areas'] = (array) $wpdb->get_results( "SELECT c.area, COUNT(*) AS cats, SUM({$fixed}) AS fixed FROM {$c} c WHERE c.status = 'outdoor' GROUP BY c.area ORDER BY cats DESC, c.area", ARRAY_A );
	// Last 12 months.
	$months = array();
	for ( $i = 11; $i >= 0; $i-- ) {
		$ym            = wp_date( 'Y-m', strtotime( wp_date( 'Y-m-01' ) . " -{$i} month" ) );
		$months[ $ym ] = array(
			'new_cats' => 0,
			'reports'  => 0,
			'fixed'    => 0,
		);
	}
	$from = array_key_first( $months ) . '-01';
	foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT DATE_FORMAT(created_at, '%%Y-%%m') m, COUNT(*) n FROM {$c} WHERE status <> 'merged' AND created_at >= %s GROUP BY m", $from ), ARRAY_A ) as $row ) {
		if ( isset( $months[ $row['m'] ] ) ) {
			$months[ $row['m'] ]['new_cats'] = (int) $row['n'];
		}
	}
	foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT DATE_FORMAT(seen_on, '%%Y-%%m') m, COUNT(*) n FROM {$r} WHERE status = 'linked' AND seen_on >= %s GROUP BY m", $from ), ARRAY_A ) as $row ) {
		if ( isset( $months[ $row['m'] ] ) ) {
			$months[ $row['m'] ]['reports'] = (int) $row['n'];
		}
	}
	foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT DATE_FORMAT(event_date, '%%Y-%%m') m, COUNT(DISTINCT cat_id) n FROM {$k} WHERE type = 'spay_neuter' AND event_date >= %s GROUP BY m", $from ), ARRAY_A ) as $row ) {
		if ( isset( $months[ $row['m'] ] ) ) {
			$months[ $row['m'] ]['fixed'] = (int) $row['n'];
		}
	}
	$out['months'] = $months;
	// Rabies due within 30 days (or overdue), for cats we look after.
	$due = array();
	$soon = gmdate( 'Y-m-d', strtotime( wp_date( 'Y-m-d' ) . ' +30 day' ) );
	// "SELECT c.*, MAX(k.event_date) ... GROUP BY c.id" (0.1.1; refused by MariaDB / ONLY_FULL_GROUP_BY hosts).
	foreach ( $wpdb->get_results( "SELECT c.*, kr.last_rabies FROM {$c} c JOIN (SELECT cat_id, MAX(event_date) AS last_rabies FROM {$k} WHERE type = 'rabies' GROUP BY cat_id) kr ON kr.cat_id = c.id WHERE c.status IN ('outdoor','in_care','adoptable','missing')", ARRAY_A ) as $row ) {
		$row['due'] = gmdate( 'Y-m-d', strtotime( $row['last_rabies'] . ' +' . ncat_rabies_years() . ' year' ) );
		if ( $row['due'] <= $soon ) {
			$due[] = $row;
		}
	}
	usort(
		$due,
		function ( $a, $b ) {
			return strcmp( $a['due'], $b['due'] );
		}
	);
	$out['rabies_due'] = $due;
	// phpcs:enable
	return $out;
}
