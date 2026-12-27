<?php
/**
 * Cat records: reading, saving, photos, merging and match suggestions.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** The description fields a cat and a report share. */
function ncat_description_fields() {
	return array( 'name', 'sex', 'ear_tip', 'color', 'pattern', 'markings', 'area' );
}

/**
 * @param int $id Cat.
 * @return array|null
 */
function ncat_get_cat( $id ) {
	global $wpdb;
	$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . ncat_table( 'cats' ) . ' WHERE id = %d', $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	return $row ? $row : null;
}

/**
 * A cat's name for lists: nickname, or "Cat #12".
 *
 * @param array $c Cat row.
 * @return string
 */
function ncat_cat_name( $c ) {
	/* translators: %d: cat ID */
	return '' !== trim( (string) $c['name'] ) ? $c['name'] : sprintf( __( 'Cat #%d', 'neighborhood-cat' ), (int) $c['id'] );
}

/**
 * Clean the editable fields of a cat or report.
 *
 * @param array $in Raw input.
 * @return array
 */
function ncat_clean_description( $in ) {
	$pick = function ( $list, $key, $default ) use ( $in ) {
		$v = isset( $in[ $key ] ) ? sanitize_key( $in[ $key ] ) : '';
		return isset( $list[ $v ] ) ? $v : $default;
	};
	$area = isset( $in['area'] ) ? sanitize_text_field( wp_unslash( $in['area'] ) ) : '';
	return array(
		'name'     => isset( $in['name'] ) ? mb_substr( sanitize_text_field( wp_unslash( $in['name'] ) ), 0, 100 ) : '',
		'sex'      => $pick( ncat_sexes(), 'sex', 'unknown' ),
		'ear_tip'  => $pick( ncat_ear_tips(), 'ear_tip', 'unknown' ),
		'color'    => $pick( ncat_colors(), 'color', '' ),
		'pattern'  => $pick( ncat_patterns(), 'pattern', '' ),
		'markings' => ncat_clean_markings( $in['markings'] ?? array() ),
		'area'     => in_array( $area, ncat_areas(), true ) ? $area : '',
	);
}

/**
 * Add or update a cat.
 *
 * @param array $data Fields (description fields, status, description, notes, is_public, photo_id).
 * @param int   $id   Cat to update, 0 to add.
 * @return int Cat ID.
 */
function ncat_save_cat( $data, $id = 0 ) {
	global $wpdb;
	$row = ncat_clean_description( $data );
	if ( isset( $data['status'] ) && isset( ncat_statuses()[ $data['status'] ] ) && 'merged' !== $data['status'] ) {
		$row['status'] = $data['status'];
	}
	foreach ( array( 'description', 'notes' ) as $k ) {
		if ( isset( $data[ $k ] ) ) {
			$row[ $k ] = sanitize_textarea_field( wp_unslash( $data[ $k ] ) );
		}
	}
	if ( isset( $data['is_public'] ) ) {
		$row['is_public'] = $data['is_public'] ? 1 : 0;
	}
	if ( isset( $data['microchip'] ) ) {
		$row['microchip'] = mb_substr( preg_replace( '/[^0-9A-Za-z]/', '', (string) $data['microchip'] ), 0, 30 );
	}
	if ( isset( $data['born_on'] ) ) {
		$row['born_on'] = preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $data['born_on'] ) ? $data['born_on'] : null;
	}
	if ( isset( $data['photo_id'] ) ) {
		$row['photo_id'] = absint( $data['photo_id'] ) ? absint( $data['photo_id'] ) : null;
	}
	$now               = current_time( 'mysql' );
	$row['updated_at'] = $now;
	if ( $id ) {
		$before = ncat_get_cat( $id );
		$wpdb->update( ncat_table( 'cats' ), $row, array( 'id' => (int) $id ) );
		if ( $before && isset( $row['status'] ) && $row['status'] !== $before['status'] && function_exists( 'ncat_add_care' ) ) {
			$st = ncat_statuses();
			ncat_add_care( (int) $id, 'status', wp_date( 'Y-m-d' ), array( 'detail' => $row['status'], 'notes' => ncat_label( $st, $before['status'] ) . ' → ' . ncat_label( $st, $row['status'] ) ) );
		}
		return (int) $id;
	}
	$row['created_at'] = $now;
	$wpdb->insert( ncat_table( 'cats' ), $row );
	return (int) $wpdb->insert_id;
}

/**
 * Cats, with how often and when they were seen (from linked reports).
 *
 * @param array $args status, statuses (list), area, s (search), unfixed, public_only, include_merged.
 * @return array[]
 */
function ncat_list_cats( $args = array() ) {
	global $wpdb;
	$c     = ncat_table( 'cats' );
	$r     = ncat_table( 'reports' );
	$where = array( '1=1' );
	$vals  = array();
	if ( empty( $args['include_merged'] ) ) {
		$where[] = "c.status <> 'merged'";
	}
	if ( ! empty( $args['status'] ) ) {
		$where[] = 'c.status = %s';
		$vals[]  = $args['status'];
	}
	if ( ! empty( $args['statuses'] ) ) {
		$where[] = 'c.status IN (' . implode( ',', array_fill( 0, count( $args['statuses'] ), '%s' ) ) . ')';
		$vals    = array_merge( $vals, array_values( $args['statuses'] ) );
	}
	if ( ! empty( $args['area'] ) ) {
		$where[] = 'c.area = %s';
		$vals[]  = $args['area'];
	}
	if ( ! empty( $args['s'] ) ) {
		$like    = '%' . $wpdb->esc_like( $args['s'] ) . '%';
		$where[] = '(c.name LIKE %s OR c.description LIKE %s OR c.id = %d)';
		array_push( $vals, $like, $like, (int) $args['s'] );
	}
	if ( ! empty( $args['unfixed'] ) ) {
		$where[] = 'NOT ' . ncat_fixed_sql();
	}
	if ( ! empty( $args['public_only'] ) ) {
		$where[] = 'c.is_public = 1';
	}
	// $sql = "SELECT c.*, COUNT(r.id) AS reports, ... FROM {$c} c LEFT JOIN {$r} r ON ... GROUP BY c.id ..." (0.1.1: refused by
	// MariaDB / ONLY_FULL_GROUP_BY hosts, so the list came back empty). The reports are totalled first, then joined.
	$sql = "SELECT c.*, COALESCE(s.reports, 0) AS reports, s.last_seen, s.first_seen, " . ncat_fixed_sql() . " AS fixed
		FROM {$c} c
		LEFT JOIN (SELECT cat_id, COUNT(*) AS reports, MAX(seen_on) AS last_seen, MIN(seen_on) AS first_seen FROM {$r} WHERE status = 'linked' GROUP BY cat_id) s ON s.cat_id = c.id
		WHERE " . implode( ' AND ', $where ) . '
		ORDER BY s.last_seen IS NULL, s.last_seen DESC, c.id DESC';
	// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	return (array) $wpdb->get_results( $vals ? $wpdb->prepare( $sql, $vals ) : $sql, ARRAY_A );
}

/**
 * How often and when a cat was seen (its linked reports).
 *
 * @param int $id Cat.
 * @return array { reports, first_seen, last_seen }
 */
function ncat_cat_stats( $id ) {
	global $wpdb;
	$row = $wpdb->get_row( $wpdb->prepare( 'SELECT COUNT(*) AS reports, MIN(seen_on) AS first_seen, MAX(seen_on) AS last_seen FROM ' . ncat_table( 'reports' ) . " WHERE cat_id = %d AND status = 'linked'", $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	return $row ? $row : array( 'reports' => 0, 'first_seen' => null, 'last_seen' => null );
}

/**
 * Photos of a cat or a report, oldest first.
 *
 * @param string $by     cat|report.
 * @param int    $id     ID.
 * @param bool   $public Only photos whose camera data was removed (safe to show visitors).
 * @return array[] Photo rows.
 */
function ncat_photos( $by, $id, $public = false ) {
	global $wpdb;
	$col = 'cat' === $by ? 'cat_id' : 'report_id';
	return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . ncat_table( 'photos' ) . " WHERE {$col} = %d" . ( $public ? ' AND is_clean = 1' : '' ) . ' ORDER BY id', $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
}

/**
 * The cat's main photo (chosen, else its first).
 *
 * @param array $cat    Cat row.
 * @param bool  $public For visitors: only photos whose camera data was removed.
 * @return int Attachment ID, 0 if none.
 */
function ncat_cat_photo_id( $cat, $public = false ) {
	$photos = ncat_photos( 'cat', (int) $cat['id'], $public );
	$ids    = array_map( 'intval', wp_list_pluck( $photos, 'attachment_id' ) );
	if ( ! empty( $cat['photo_id'] ) && wp_attachment_is_image( (int) $cat['photo_id'] ) && ( ! $public || in_array( (int) $cat['photo_id'], $ids, true ) ) ) {
		return (int) $cat['photo_id'];
	}
	return $ids ? $ids[0] : 0;
}

/**
 * Merge one cat into another: its reports, photos and care log move, and it is kept
 * (status "merged", pointing at the other) so old links still lead somewhere.
 *
 * @param int $from Cat that goes away.
 * @param int $into Cat that stays.
 * @return bool
 */
function ncat_merge_cats( $from, $into ) {
	global $wpdb;
	$from = (int) $from;
	$into = (int) $into;
	$a    = ncat_get_cat( $from );
	$b    = ncat_get_cat( $into );
	if ( ! $a || ! $b || $from === $into || 'merged' === $a['status'] || 'merged' === $b['status'] ) {
		return false;
	}
	$wpdb->update( ncat_table( 'reports' ), array( 'cat_id' => $into ), array( 'cat_id' => $from ) );
	$wpdb->update( ncat_table( 'photos' ), array( 'cat_id' => $into ), array( 'cat_id' => $from ) );
	$wpdb->update( ncat_table( 'care' ), array( 'cat_id' => $into ), array( 'cat_id' => $from ) );
	if ( '' === (string) $b['microchip'] && '' !== (string) $a['microchip'] ) {
		$wpdb->update( ncat_table( 'cats' ), array( 'microchip' => $a['microchip'] ), array( 'id' => $into ) );
	}
	// Fill what the staying cat doesn't know yet.
	$fill = ncat_fill_unknowns( $b, $a );
	$note = trim( (string) $b['notes'] . "\n" . sprintf( /* translators: 1: cat name, 2: date */ __( 'Merged %1$s into this cat on %2$s.', 'neighborhood-cat' ), ncat_cat_name( $a ), wp_date( 'M j, Y' ) ) . ( '' !== trim( (string) $a['notes'] ) ? "\n" . $a['notes'] : '' ) );
	$wpdb->update( ncat_table( 'cats' ), $fill + array( 'notes' => $note, 'updated_at' => current_time( 'mysql' ) ), array( 'id' => $into ) );
	$wpdb->update(
		ncat_table( 'cats' ),
		array(
			'status'      => 'merged',
			'merged_into' => $into,
			'is_public'   => 0,
			'updated_at'  => current_time( 'mysql' ),
		),
		array( 'id' => $from )
	);
	return true;
}

/**
 * Description fields the cat doesn't know that the other record does.
 *
 * @param array $cat   Cat row.
 * @param array $other Report or cat row.
 * @return array Fields to update.
 */
function ncat_fill_unknowns( $cat, $other ) {
	$out = array();
	foreach ( ncat_description_fields() as $f ) {
		$mine   = (string) $cat[ $f ];
		$theirs = (string) $other[ $f ];
		if ( ( '' === $mine || 'unknown' === $mine ) && '' !== $theirs && 'unknown' !== $theirs ) {
			$out[ $f ] = $theirs;
		}
	}
	// Ear tip: a cat once seen without a tip may have been neutered since.
	if ( 'none' === $cat['ear_tip'] && in_array( $other['ear_tip'], array( 'left', 'right' ), true ) ) {
		$out['ear_tip'] = $other['ear_tip'];
	}
	return $out;
}

/**
 * Cats that look like a report (or another cat), best first.
 *
 * @param array $r       Report or cat row.
 * @param int   $limit   How many.
 * @param int   $exclude Cat to leave out (the cat itself).
 * @return array[] Cat rows with 'score' and 'why'.
 */
function ncat_suggest_cats( $r, $limit = 6, $exclude = 0 ) {
	$out = array();
	foreach ( ncat_list_cats() as $c ) {
		if ( (int) $c['id'] === (int) $exclude ) {
			continue;
		}
		$score = 0;
		$why   = array();
		if ( '' !== $r['area'] && $c['area'] === $r['area'] ) {
			$score += 3;
			$why[]  = __( 'same area', 'neighborhood-cat' );
		}
		if ( '' !== $r['color'] && $c['color'] === $r['color'] ) {
			$score += 3;
			$why[]  = __( 'colour', 'neighborhood-cat' );
		} elseif ( '' !== $r['color'] && '' !== $c['color'] ) {
			$score -= 3;
		}
		if ( '' !== $r['pattern'] && $c['pattern'] === $r['pattern'] ) {
			$score += 2;
			$why[]  = __( 'pattern', 'neighborhood-cat' );
		} elseif ( '' !== $r['pattern'] && '' !== $c['pattern'] ) {
			$score -= 2;
		}
		if ( 'unknown' !== $r['sex'] && 'unknown' !== $c['sex'] ) {
			$score += $c['sex'] === $r['sex'] ? 1 : -3;
		}
		if ( in_array( $r['ear_tip'], array( 'left', 'right' ), true ) && in_array( $c['ear_tip'], array( 'left', 'right' ), true ) ) {
			if ( $c['ear_tip'] === $r['ear_tip'] ) {
				$score += 2;
				$why[]  = __( 'ear tip', 'neighborhood-cat' );
			} else {
				$score -= 4;
			}
		}
		if ( '' !== trim( (string) $r['name'] ) && 0 === strcasecmp( trim( $r['name'] ), trim( (string) $c['name'] ) ) ) {
			$score += 4;
			$why[]  = __( 'name', 'neighborhood-cat' );
		}
		if ( $score >= 3 ) {
			$c['score'] = $score;
			$c['why']   = $why;
			$out[]      = $c;
		}
	}
	usort(
		$out,
		function ( $a, $b ) {
			return $b['score'] <=> $a['score'] ?: strcmp( (string) $b['last_seen'], (string) $a['last_seen'] );
		}
	);
	return array_slice( $out, 0, $limit );
}
