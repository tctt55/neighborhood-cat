<?php
/**
 * The lists the forms choose from. Areas can be changed under Cats > Settings.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Streets from the original Lynn Park form. */
function ncat_default_areas() {
	return array( 'West Alabama', 'Sul Ross', 'Branard', 'West Main', 'Whitman', 'Colquitt', 'Markham', 'Drexel (North of W Main)', 'Drexel (South of W Main)', 'Suffolk (North of W Main)', 'Suffolk (South of W Main)' );
}

/** @return string[] Area names. */
function ncat_areas() {
	$saved = get_option( 'ncat_areas' );
	return is_array( $saved ) && $saved ? $saved : ncat_default_areas();
}

/** @return array key => label */
function ncat_sexes() {
	return array(
		'male'    => __( 'Male', 'neighborhood-cat' ),
		'female'  => __( 'Female', 'neighborhood-cat' ),
		'unknown' => __( 'Unknown', 'neighborhood-cat' ),
	);
}

/** Ear tip: the clipped ear that shows a cat has been neutered (TNR). */
function ncat_ear_tips() {
	return array(
		'left'    => __( 'Left', 'neighborhood-cat' ),
		'right'   => __( 'Right', 'neighborhood-cat' ),
		'none'    => __( 'No visible clipping', 'neighborhood-cat' ),
		'unknown' => __( 'Couldn\'t see', 'neighborhood-cat' ),
	);
}

/** @return array key => label */
function ncat_colors() {
	return array(
		'black'  => __( 'Black', 'neighborhood-cat' ),
		'white'  => __( 'White', 'neighborhood-cat' ),
		'gray'   => __( 'Gray', 'neighborhood-cat' ),
		'brown'  => __( 'Brown', 'neighborhood-cat' ),
		'orange' => __( 'Orange', 'neighborhood-cat' ),
		'cream'  => __( 'Cream', 'neighborhood-cat' ),
		'calico' => __( 'Calico', 'neighborhood-cat' ),
	);
}

/** @return array key => label */
function ncat_patterns() {
	return array(
		'solid'  => __( 'Solid', 'neighborhood-cat' ),
		'tabby'  => __( 'Tabby', 'neighborhood-cat' ),
		'tuxedo' => __( 'Tuxedo', 'neighborhood-cat' ),
		'other'  => __( 'Other', 'neighborhood-cat' ),
	);
}

/** White markings (asked for tuxedo and other patterns). */
function ncat_markings() {
	return array(
		'chest'      => __( 'Chest', 'neighborhood-cat' ),
		'chin'       => __( 'Chin', 'neighborhood-cat' ),
		'belly'      => __( 'Belly', 'neighborhood-cat' ),
		'front_paws' => __( 'Front paws', 'neighborhood-cat' ),
		'rear_paws'  => __( 'Rear paws', 'neighborhood-cat' ),
		'face'       => __( 'Face', 'neighborhood-cat' ),
		'tail'       => __( 'Tail', 'neighborhood-cat' ),
	);
}

/** Where the cat is now. */
function ncat_statuses() {
	return array(
		'outdoor'   => __( 'Outdoor', 'neighborhood-cat' ),
		'in_care'   => __( 'In care', 'neighborhood-cat' ),
		'adoptable' => __( 'Adoptable', 'neighborhood-cat' ),
		'adopted'   => __( 'Adopted', 'neighborhood-cat' ),
		'missing'   => __( 'Missing', 'neighborhood-cat' ),
		'deceased'  => __( 'Deceased', 'neighborhood-cat' ),
		'merged'    => __( 'Merged', 'neighborhood-cat' ),
	);
}

/** A report's review state. */
function ncat_report_statuses() {
	return array(
		'new'      => __( 'New', 'neighborhood-cat' ),
		'linked'   => __( 'Linked', 'neighborhood-cat' ),
		'rejected' => __( 'Rejected', 'neighborhood-cat' ),
	);
}

/**
 * Label for a stored key.
 *
 * @param array  $list key => label.
 * @param string $key  Stored value.
 * @return string
 */
function ncat_label( $list, $key ) {
	return isset( $list[ $key ] ) ? $list[ $key ] : (string) $key;
}

/**
 * Markings as labels.
 *
 * @param string $csv Stored comma list.
 * @return string
 */
function ncat_markings_text( $csv ) {
	$all = ncat_markings();
	$out = array();
	foreach ( array_filter( explode( ',', (string) $csv ) ) as $k ) {
		$out[] = ncat_label( $all, $k );
	}
	return implode( ', ', $out );
}

/**
 * Clean a markings list to known keys.
 *
 * @param mixed $in Array of keys.
 * @return string Comma list.
 */
function ncat_clean_markings( $in ) {
	return implode( ',', array_values( array_intersect( array_keys( ncat_markings() ), array_map( 'sanitize_key', (array) $in ) ) ) );
}

/**
 * Age from a (guessed) birth date, e.g. "about 3 years" or "about 5 months".
 *
 * @param string $born Y-m-d.
 * @return string
 */
function ncat_age_text( $born ) {
	if ( ! $born ) {
		return '';
	}
	$d = ( new DateTime( $born ) )->diff( new DateTime( wp_date( 'Y-m-d' ) ) );
	if ( $d->y >= 1 ) {
		/* translators: %d: years */
		return sprintf( _n( 'about %d year old', 'about %d years old', $d->y, 'neighborhood-cat' ), $d->y );
	}
	$m = max( 1, $d->m );
	/* translators: %d: months */
	return sprintf( _n( 'about %d month old', 'about %d months old', $m, 'neighborhood-cat' ), $m );
}

/**
 * Short description, e.g. "Orange tabby, male, ear tip left".
 *
 * @param array $c Cat or report row.
 * @return string
 */
function ncat_describe( $c ) {
	$bits  = array();
	$coat  = trim( ( $c['color'] ? ncat_label( ncat_colors(), $c['color'] ) : '' ) . ' ' . ( $c['pattern'] ? strtolower( ncat_label( ncat_patterns(), $c['pattern'] ) ) : '' ) );
	$bits[] = $coat;
	if ( 'unknown' !== $c['sex'] ) {
		$bits[] = strtolower( ncat_label( ncat_sexes(), $c['sex'] ) );
	}
	if ( in_array( $c['ear_tip'], array( 'left', 'right' ), true ) ) {
		/* translators: %s: left or right */
		$bits[] = sprintf( __( 'ear tip %s', 'neighborhood-cat' ), strtolower( ncat_label( ncat_ear_tips(), $c['ear_tip'] ) ) );
	} elseif ( 'none' === $c['ear_tip'] ) {
		$bits[] = __( 'no ear tip', 'neighborhood-cat' );
	}
	return ucfirst( implode( ', ', array_filter( $bits ) ) );
}
