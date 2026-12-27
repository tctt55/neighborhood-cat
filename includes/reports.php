<?php
/**
 * Reports: what a neighbor saw, from the public form. A Cat Admin links each
 * one to a cat (an existing one, or a new one made from the report) or rejects it.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'NCAT_MAX_PHOTOS', 6 );
define( 'NCAT_MAX_PHOTO_MB', 10 );
define( 'NCAT_REPORTS_PER_HOUR', 5 ); // From one address.

/**
 * @param int $id Report.
 * @return array|null
 */
function ncat_get_report( $id ) {
	global $wpdb;
	$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . ncat_table( 'reports' ) . ' WHERE id = %d', $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	return $row ? $row : null;
}

/** @return int Reports waiting for review. */
function ncat_new_report_count() {
	global $wpdb;
	return (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . ncat_table( 'reports' ) . " WHERE status = 'new'" ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
}

/**
 * Reports, newest first.
 *
 * @param string $status new|linked|rejected|'' (all).
 * @param int    $cat_id Only this cat's.
 * @return array[]
 */
function ncat_list_reports( $status = 'new', $cat_id = 0 ) {
	global $wpdb;
	$where = array( '1=1' );
	$vals  = array();
	if ( $status ) {
		$where[] = 'status = %s';
		$vals[]  = $status;
	}
	if ( $cat_id ) {
		$where[] = 'cat_id = %d';
		$vals[]  = $cat_id;
	}
	$sql = 'SELECT * FROM ' . ncat_table( 'reports' ) . ' WHERE ' . implode( ' AND ', $where ) . ' ORDER BY urgent DESC, created_at DESC, id DESC';
	return (array) $wpdb->get_results( $vals ? $wpdb->prepare( $sql, $vals ) : $sql, ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
}

/** One-way hash of the visitor's address, for the hourly limit (the address itself is not kept). */
function ncat_ip_hash() {
	$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
	return hash( 'sha256', $ip . wp_salt( 'nonce' ) );
}

/**
 * Turn a multiple-file upload field into a list of single files.
 *
 * @param array $field $_FILES['photos'].
 * @return array[]
 */
function ncat_split_files( $field ) {
	$out = array();
	if ( empty( $field['name'] ) ) {
		return $out;
	}
	if ( ! is_array( $field['name'] ) ) {
		return UPLOAD_ERR_NO_FILE === (int) $field['error'] ? $out : array( $field );
	}
	foreach ( $field['name'] as $i => $name ) {
		if ( UPLOAD_ERR_NO_FILE === (int) $field['error'][ $i ] ) {
			continue;
		}
		$out[] = array(
			'name'     => $name,
			'type'     => $field['type'][ $i ],
			'tmp_name' => $field['tmp_name'][ $i ],
			'error'    => $field['error'][ $i ],
			'size'     => $field['size'][ $i ],
		);
	}
	return $out;
}

/** Does the report form need a photo? (Settings; off unless turned on, 0.1.4.) */
function ncat_require_photo() {
	return (bool) get_option( 'ncat_require_photo', 0 );
}

/**
 * Who sent a report, for the admin screens and emails (name and email are optional, 0.1.4).
 *
 * @param array $r Report.
 * @return string
 */
function ncat_reporter_name( $r ) {
	$name = trim( ( $r['first_name'] ?? '' ) . ' ' . ( $r['last_name'] ?? '' ) );
	return '' !== $name ? $name : __( 'No name given', 'neighborhood-cat' );
}

/**
 * Check the form and save a report with its photos.
 *
 * @param array $in    Form fields (unslashed).
 * @param array $files Single files from ncat_split_files().
 * @param array $opts  'store' => callable( $file ) returning an attachment ID or WP_Error (tests).
 * @return int|WP_Error Report ID, or the problems.
 */
function ncat_create_report( $in, $files, $opts = array() ) {
	global $wpdb;
	$errors = new WP_Error();

	$first = mb_substr( sanitize_text_field( $in['first_name'] ?? '' ), 0, 100 );
	$last  = mb_substr( sanitize_text_field( $in['last_name'] ?? '' ), 0, 100 );
	$email = sanitize_email( $in['email'] ?? '' );
	$phone = mb_substr( preg_replace( '/[^0-9+()\-. x]/', '', (string) ( $in['phone'] ?? '' ) ), 0, 30 );
	$desc  = ncat_clean_description( wp_slash( $in ) );
	$seen  = sanitize_text_field( $in['seen_on'] ?? '' );
	if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $seen ) || $seen > wp_date( 'Y-m-d' ) ) {
		$seen = wp_date( 'Y-m-d' );
	}

	// if ( '' === $first || '' === $last ) { ... 'Please enter your first and last name.' } (0.1.4: name and email are optional)
	// if ( ! is_email( $email ) ) { ... }
	if ( '' !== trim( (string) ( $in['email'] ?? '' ) ) && ! is_email( $email ) ) {
		$errors->add( 'email', __( 'That email address doesn\'t look right. Fix it, or leave it blank.', 'neighborhood-cat' ) );
	}
	if ( '' === $desc['area'] ) {
		$errors->add( 'area', __( 'Please choose where you saw the cat.', 'neighborhood-cat' ) );
	}
	if ( '' === $desc['color'] ) {
		$errors->add( 'color', __( 'Please choose the cat\'s main colour.', 'neighborhood-cat' ) );
	}
	// if ( ! $files ) { ... } (0.1.4: only when Settings asks for a photo)
	if ( ! $files ) {
		if ( ncat_require_photo() ) {
			$errors->add( 'photos', __( 'Please add at least one photo.', 'neighborhood-cat' ) );
		}
	} elseif ( count( $files ) > NCAT_MAX_PHOTOS ) {
		/* translators: %d: maximum photos */
		$errors->add( 'photos', sprintf( __( 'Please add no more than %d photos.', 'neighborhood-cat' ), NCAT_MAX_PHOTOS ) );
	}
	foreach ( $files as $f ) {
		$type = wp_check_filetype( $f['name'] );
		if ( (int) $f['error'] || ! $type['type'] || 0 !== strpos( $type['type'], 'image/' ) ) {
			/* translators: %s: file name */
			$errors->add( 'photos', sprintf( __( '%s is not a photo we can use (JPEG, PNG, GIF, WebP or HEIC).', 'neighborhood-cat' ), sanitize_file_name( $f['name'] ) ) );
		} elseif ( $f['size'] > NCAT_MAX_PHOTO_MB * MB_IN_BYTES ) {
			/* translators: 1: file name, 2: size limit */
			$errors->add( 'photos', sprintf( __( '%1$s is larger than %2$d MB.', 'neighborhood-cat' ), sanitize_file_name( $f['name'] ), NCAT_MAX_PHOTO_MB ) );
		}
	}
	$ip     = ncat_ip_hash();
	$recent = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . ncat_table( 'reports' ) . ' WHERE ip_hash = %s AND created_at > %s', $ip, wp_date( 'Y-m-d H:i:s', time() - HOUR_IN_SECONDS ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	if ( $recent >= NCAT_REPORTS_PER_HOUR ) {
		$errors->add( 'limit', __( 'Thank you! We\'ve received several reports from you in the last hour. Please try again a little later.', 'neighborhood-cat' ) );
	}
	if ( $errors->has_errors() ) {
		return $errors;
	}

	// "Use my location" on the form (optional).
	$lat = isset( $in['lat'] ) && is_numeric( $in['lat'] ) ? round( (float) $in['lat'], 6 ) : null;
	$lng = isset( $in['lng'] ) && is_numeric( $in['lng'] ) ? round( (float) $in['lng'], 6 ) : null;
	if ( null === $lat || null === $lng || abs( $lat ) > 90 || abs( $lng ) > 180 ) {
		$lat = null;
		$lng = null;
	}
	$acc = null !== $lat && isset( $in['loc_accuracy'] ) && is_numeric( $in['loc_accuracy'] ) ? min( 100000, max( 0, (int) $in['loc_accuracy'] ) ) : null;

	$suggest = isset( $in['cat_id'] ) ? absint( $in['cat_id'] ) : 0; // "This is one of these cats".
	$known   = $suggest ? ncat_get_cat( $suggest ) : null;
	$wpdb->insert(
		ncat_table( 'reports' ),
		$desc + array(
			'status'           => 'new',
			'suggested_cat_id' => $known && $known['is_public'] && 'merged' !== $known['status'] ? $suggest : null,
			'first_name'       => $first,
			'last_name'        => $last,
			'phone'            => $phone,
			'email'            => $email,
			'seen_on'          => $seen,
			'address'          => mb_substr( sanitize_text_field( $in['address'] ?? '' ), 0, 255 ),
			'lat'              => $lat,
			'lng'              => $lng,
			'loc_accuracy'     => $acc,
			'comments'         => mb_substr( sanitize_textarea_field( $in['comments'] ?? '' ), 0, 5000 ),
			'urgent'           => empty( $in['urgent'] ) ? 0 : 1,
			'ip_hash'          => $ip,
			'created_at'       => current_time( 'mysql' ),
		)
	);
	$report_id = (int) $wpdb->insert_id;

	$store = isset( $opts['store'] ) ? $opts['store'] : 'ncat_store_photo';
	// foreach ( $files as $f ) { (0.1.4: with each photo's GPS/date, read in the browser before it shrank the photo)
	$meta = isset( $in['photo_meta'] ) && is_array( $in['photo_meta'] ) ? array_values( $in['photo_meta'] ) : array();
	foreach ( array_values( $files ) as $i => $f ) {
		$att = call_user_func( $store, $f, $report_id );
		if ( is_wp_error( $att ) || ! $att ) {
			continue; // The report still counts; the review shows how many photos arrived.
		}
		$att = is_array( $att ) ? $att : array( 'id' => (int) $att );
		$att = ncat_photo_meta_fallback( $att, $meta[ $i ] ?? '' );
		$wpdb->insert(
			ncat_table( 'photos' ),
			array(
				'attachment_id' => (int) $att['id'],
				'report_id'     => $report_id,
				'lat'           => $att['lat'] ?? null,
				'lng'           => $att['lng'] ?? null,
				'taken_at'      => $att['taken_at'] ?? null,
				'is_clean'      => empty( $att['clean'] ) ? 0 : 1,
				'created_at'    => current_time( 'mysql' ),
			)
		);
	}
	do_action( 'ncat_report_created', $report_id );
	return $report_id;
}

/**
 * Where and when a photo was taken, as the browser read it before shrinking
 * the photo (a shrunk photo has no camera data of its own, 0.1.4). Used only
 * when the stored file had none.
 *
 * @param array        $att  Stored photo: id, lat, lng, taken_at, clean.
 * @param string|array $json JSON { lat, lng, taken } from the form.
 * @return array
 */
function ncat_photo_meta_fallback( $att, $json ) {
	$m = is_array( $json ) ? $json : json_decode( (string) $json, true ); // $in is already unslashed.
	if ( ! is_array( $m ) ) {
		return $att;
	}
	if ( empty( $att['lat'] ) && isset( $m['lat'], $m['lng'] ) && is_numeric( $m['lat'] ) && is_numeric( $m['lng'] ) ) {
		$lat = (float) $m['lat'];
		$lng = (float) $m['lng'];
		if ( $lat >= -90 && $lat <= 90 && $lng >= -180 && $lng <= 180 && ( 0.0 !== $lat || 0.0 !== $lng ) ) {
			$att['lat'] = round( $lat, 6 );
			$att['lng'] = round( $lng, 6 );
		}
	}
	if ( empty( $att['taken_at'] ) && ! empty( $m['taken'] ) && preg_match( '/^(\d{4})[:\-](\d{2})[:\-](\d{2})[ T](\d{2}):(\d{2}):(\d{2})/', (string) $m['taken'], $d ) && checkdate( (int) $d[2], (int) $d[3], (int) $d[1] ) ) {
		$att['taken_at'] = "{$d[1]}-{$d[2]}-{$d[3]} {$d[4]}:{$d[5]}:{$d[6]}";
	}
	return $att;
}

/**
 * Only the image sizes this plugin shows, for cat photos (0.1.4: saves the
 * server making a copy for every size the theme and other plugins add).
 *
 * @param array $sizes Sizes WordPress would make.
 * @return array
 */
function ncat_photo_sizes( $sizes ) {
	return array_intersect_key( $sizes, array_flip( array( 'thumbnail', 'medium', 'medium_large', 'large' ) ) );
}

/**
 * Save an uploaded photo to the Media Library: read where it was taken,
 * then remove the camera data from the file (ncat_clean_photo()).
 *
 * @param array $file      One file.
 * @param int   $report_id Report.
 * @return array|WP_Error { id, lat, lng, taken_at, clean }.
 */
function ncat_store_photo( $file, $report_id ) {
	require_once ABSPATH . 'wp-admin/includes/file.php';
	require_once ABSPATH . 'wp-admin/includes/media.php';
	require_once ABSPATH . 'wp-admin/includes/image.php';
	$up = wp_handle_upload( $file, array( 'test_form' => false, 'mimes' => array_filter( get_allowed_mime_types(), function ( $m ) { return 0 === strpos( $m, 'image/' ); } ) ) );
	if ( isset( $up['error'] ) ) {
		return new WP_Error( 'upload', $up['error'] );
	}
	$where = ncat_photo_location( $up['file'] );
	$clean = ncat_clean_photo( $up['file'], $up['type'] ); // Before WordPress makes the resized copies.
	$att = wp_insert_attachment(
		array(
			/* translators: %d: report ID */
			'post_title'     => sprintf( __( 'Cat report #%d', 'neighborhood-cat' ), $report_id ),
			'post_mime_type' => $up['type'],
			'post_status'    => 'inherit',
		),
		$up['file']
	);
	if ( is_wp_error( $att ) ) {
		return $att;
	}
	add_filter( 'intermediate_image_sizes_advanced', 'ncat_photo_sizes', 99 ); // 0.1.4.
	wp_update_attachment_metadata( $att, wp_generate_attachment_metadata( $att, $up['file'] ) );
	remove_filter( 'intermediate_image_sizes_advanced', 'ncat_photo_sizes', 99 );
	update_post_meta( $att, '_ncat_report', (int) $report_id );
	return $where + array(
		'id'    => (int) $att,
		'clean' => $clean,
	);
}

/**
 * Mark a report reviewed.
 *
 * @param int    $id     Report.
 * @param array  $fields Changes.
 */
function ncat_review_report( $id, $fields ) {
	global $wpdb;
	$wpdb->update(
		ncat_table( 'reports' ),
		$fields + array(
			'reviewed_by' => get_current_user_id(),
			'reviewed_at' => current_time( 'mysql' ),
		),
		array( 'id' => (int) $id )
	);
}

/**
 * Link a report to a cat: its photos go to the cat, and what the cat
 * didn't know yet is filled in from the report.
 *
 * @param int $report_id Report.
 * @param int $cat_id    Cat.
 * @return bool
 */
function ncat_link_report( $report_id, $cat_id ) {
	global $wpdb;
	$r   = ncat_get_report( $report_id );
	$cat = ncat_get_cat( $cat_id );
	if ( ! $r || ! $cat ) {
		return false;
	}
	if ( 'merged' === $cat['status'] && $cat['merged_into'] ) {
		$cat = ncat_get_cat( (int) $cat['merged_into'] ); // Follow a merge.
		if ( ! $cat ) {
			return false;
		}
	}
	$cat_id = (int) $cat['id'];
	ncat_review_report(
		$report_id,
		array(
			'status' => 'linked',
			'cat_id' => $cat_id,
		)
	);
	$wpdb->update( ncat_table( 'photos' ), array( 'cat_id' => $cat_id ), array( 'report_id' => (int) $report_id ) );
	$fill = ncat_fill_unknowns( $cat, $r );
	if ( $fill ) {
		$wpdb->update( ncat_table( 'cats' ), $fill + array( 'updated_at' => current_time( 'mysql' ) ), array( 'id' => $cat_id ) );
	}
	return true;
}

/**
 * Make a new cat from a report and link the report to it.
 *
 * @param int $report_id Report.
 * @return int Cat ID (0 if the report is gone).
 */
function ncat_report_new_cat( $report_id ) {
	$r = ncat_get_report( $report_id );
	if ( ! $r ) {
		return 0;
	}
	$in             = array_intersect_key( $r, array_flip( ncat_description_fields() ) );
	$in['markings'] = array_filter( explode( ',', $r['markings'] ) );
	$cat_id         = ncat_save_cat( wp_slash( $in ) + array( 'status' => 'outdoor' ) );
	ncat_link_report( $report_id, $cat_id );
	return $cat_id;
}

/**
 * Reject a report (spam, not a cat, a duplicate). Its photos stay with the report.
 *
 * @param int    $report_id Report.
 * @param string $note      Why.
 */
function ncat_reject_report( $report_id, $note = '' ) {
	global $wpdb;
	ncat_review_report(
		$report_id,
		array(
			'status'      => 'rejected',
			'cat_id'      => null,
			'review_note' => mb_substr( sanitize_text_field( $note ), 0, 255 ),
		)
	);
	$wpdb->update( ncat_table( 'photos' ), array( 'cat_id' => null ), array( 'report_id' => (int) $report_id ) );
}

/**
 * Send a report back to the queue (linked by mistake).
 *
 * @param int $report_id Report.
 */
function ncat_unlink_report( $report_id ) {
	global $wpdb;
	$wpdb->update(
		ncat_table( 'reports' ),
		array(
			'status'      => 'new',
			'cat_id'      => null,
			'review_note' => '',
			'reviewed_by' => null,
			'reviewed_at' => null,
		),
		array( 'id' => (int) $report_id )
	);
	$wpdb->update( ncat_table( 'photos' ), array( 'cat_id' => null ), array( 'report_id' => (int) $report_id ) );
}

/* ----- Emails ----- */

/** Who hears about new reports: Cat Admins, and the site admin address. */
function ncat_notify_emails() {
	$emails = array( get_option( 'admin_email' ) );
	foreach ( get_users( array( 'role' => 'ncat_admin', 'fields' => array( 'user_email' ) ) ) as $u ) {
		$emails[] = $u->user_email;
	}
	return array_values( array_unique( array_filter( $emails, 'is_email' ) ) );
}

/**
 * Email the Cat Admins (urgent reports say so in the subject) and thank the neighbor.
 *
 * @param int $report_id Report.
 */
function ncat_send_report_emails( $report_id ) {
	$r = ncat_get_report( $report_id );
	if ( ! $r ) {
		return;
	}
	$site = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
	$url  = admin_url( 'admin.php?page=ncat-review&report=' . (int) $report_id );
	/* translators: 1: area, 2: description */
	$what = sprintf( __( '%1$s: %2$s', 'neighborhood-cat' ), $r['area'], ncat_describe( $r ) );

	$subject = ( $r['urgent'] ? __( 'URGENT: ', 'neighborhood-cat' ) : '' ) . __( 'New cat report', 'neighborhood-cat' ) . ' - ' . $what;
	$body    = $what . "\n"
		. ( '' !== $r['name'] ? __( 'Name given:', 'neighborhood-cat' ) . ' ' . $r['name'] . "\n" : '' )
		. __( 'Seen:', 'neighborhood-cat' ) . ' ' . $r['seen_on'] . "\n"
		. ( '' !== $r['address'] ? __( 'Address:', 'neighborhood-cat' ) . ' ' . $r['address'] . "\n" : '' )
		. ( ( $pt = ncat_report_point( $r ) ) ? ( 'device' === $pt['source'] ? __( 'Location from their phone:', 'neighborhood-cat' ) : __( 'Location from the photo:', 'neighborhood-cat' ) ) . ' ' . ncat_map_url( $pt['lat'], $pt['lng'] ) . "\n" : '' )
		. ( $r['urgent'] ? __( 'Marked as needing help (injured, sick or kittens).', 'neighborhood-cat' ) . "\n" : '' )
		. ( '' !== trim( (string) $r['comments'] ) ? "\n" . $r['comments'] . "\n" : '' )
		// . "\n" . __( 'From:', ... ) . ' ' . $r['first_name'] . ' ' . $r['last_name'] . ' <' . $r['email'] . '>' ... (0.1.4: name and email optional)
		. "\n" . __( 'From:', 'neighborhood-cat' ) . ' ' . ncat_reporter_name( $r ) . ( '' !== $r['email'] ? ' <' . $r['email'] . '>' : '' ) . ( $r['phone'] ? ' ' . $r['phone'] : '' ) . "\n\n"
		. __( 'Review it:', 'neighborhood-cat' ) . ' ' . $url . "\n";
	// wp_mail( ncat_notify_emails(), $subject, $body, array( 'Reply-To: ' . $r['email'] ) );
	wp_mail( ncat_notify_emails(), $subject, $body, '' !== $r['email'] ? array( 'Reply-To: ' . $r['email'] ) : array() );

	if ( ! is_email( $r['email'] ) ) {
		return; // No address: no thank-you email.
	}
	/* translators: %s: site name */
	$thanks = sprintf( __( 'Thank you for your cat report - %s', 'neighborhood-cat' ), $site );
	// $body = sprintf( __( 'Hi %s,', 'neighborhood-cat' ), $r['first_name'] ) ...
	$body   = ( '' !== $r['first_name'] ? sprintf( /* translators: %s: first name */ __( 'Hi %s,', 'neighborhood-cat' ), $r['first_name'] ) : __( 'Hi,', 'neighborhood-cat' ) ) . "\n\n"
		. __( 'Thank you for telling us about this cat. A volunteer will look at your report soon.', 'neighborhood-cat' ) . "\n\n"
		. $what . "\n" . __( 'Seen:', 'neighborhood-cat' ) . ' ' . $r['seen_on'] . "\n";
	wp_mail( $r['email'], $thanks, $body );
}
add_action( 'ncat_report_created', 'ncat_send_report_emails' );
