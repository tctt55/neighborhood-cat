<?php
/**
 * Photo locations: read the GPS a phone wrote into a photo (kept on the
 * report, for Cat Admins), then remove it and the rest of the camera data
 * from the stored file, because uploaded files can be opened by anyone who
 * has their address.
 *
 * WordPress keeps EXIF in the resized copies it makes with Imagick, so the
 * original is cleaned before WordPress makes them.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A GPS value ("29/1, 44/1, 3012/100", or an array of those) as decimal degrees.
 *
 * @param mixed  $dms Degrees, minutes, seconds.
 * @param string $ref N, S, E or W.
 * @return float|null
 */
function ncat_gps_decimal( $dms, $ref ) {
	if ( is_string( $dms ) ) {
		$dms = array_map( 'trim', explode( ',', $dms ) );
	}
	if ( ! is_array( $dms ) || count( $dms ) < 2 ) {
		return null;
	}
	$parts = array();
	foreach ( array_slice( array_values( $dms ), 0, 3 ) as $p ) {
		$p = (string) $p;
		if ( false !== strpos( $p, '/' ) ) {
			list( $n, $d ) = array_map( 'floatval', explode( '/', $p, 2 ) );
			$parts[]       = $d ? $n / $d : 0.0;
		} else {
			$parts[] = (float) $p;
		}
	}
	$value = $parts[0] + ( $parts[1] ?? 0 ) / 60 + ( $parts[2] ?? 0 ) / 3600;
	if ( in_array( strtoupper( trim( (string) $ref ) ), array( 'S', 'W' ), true ) ) {
		$value = -$value;
	}
	return round( $value, 6 );
}

/**
 * Where and when a photo was taken, from its camera data.
 *
 * @param string $file Path.
 * @return array { lat, lng, taken_at } (each may be null).
 */
function ncat_photo_location( $file ) {
	$out  = array(
		'lat'      => null,
		'lng'      => null,
		'taken_at' => null,
	);
	$tags = array();
	// Imagick reads every format it can open (HEIC too); exif_read_data reads JPEG and TIFF.
	if ( class_exists( 'Imagick' ) ) {
		try {
			$im = new Imagick();
			$im->pingImage( $file );
			foreach ( $im->getImageProperties( 'exif:*' ) as $k => $v ) {
				$tags[ substr( $k, 5 ) ] = $v;
			}
			$im->clear();
		} catch ( Exception $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch -- try exif_read_data.
		}
	}
	if ( ! isset( $tags['GPSLatitude'] ) && function_exists( 'exif_read_data' ) ) {
		$exif = @exif_read_data( $file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- unreadable files just have no location.
		if ( is_array( $exif ) ) {
			$tags = $exif + $tags;
		}
	}
	if ( isset( $tags['GPSLatitude'], $tags['GPSLongitude'] ) ) {
		$lat = ncat_gps_decimal( $tags['GPSLatitude'], $tags['GPSLatitudeRef'] ?? 'N' );
		$lng = ncat_gps_decimal( $tags['GPSLongitude'], $tags['GPSLongitudeRef'] ?? 'E' );
		if ( null !== $lat && null !== $lng && abs( $lat ) <= 90 && abs( $lng ) <= 180 && ( $lat || $lng ) ) {
			$out['lat'] = $lat;
			$out['lng'] = $lng;
		}
	}
	if ( ! empty( $tags['DateTimeOriginal'] ) && preg_match( '/^(\d{4}):(\d{2}):(\d{2}) (\d{2}:\d{2}:\d{2})/', (string) $tags['DateTimeOriginal'], $m ) ) {
		$out['taken_at'] = "{$m[1]}-{$m[2]}-{$m[3]} {$m[4]}";
	}
	return $out;
}

/**
 * Remove the camera data (GPS included) from a stored photo, keeping it the
 * right way up. HEIC photos become JPEG (browsers can't show HEIC anyway).
 *
 * @param string $file Path (may change, for HEIC).
 * @param string $type MIME type (may change).
 * @return bool True when the file no longer has camera data.
 */
function ncat_clean_photo( &$file, &$type ) {
	if ( class_exists( 'Imagick' ) ) {
		try {
			$im = new Imagick( $file );
			ncat_imagick_upright( $im );
			$icc = null;
			try {
				$icc = $im->getImageProfile( 'icc' ); // Keep the colour profile (iPhone photos look dull without it).
			} catch ( Exception $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch -- none.
			}
			$im->stripImage();
			if ( $icc ) {
				$im->profileImage( 'icc', $icc );
			}
			if ( in_array( $type, array( 'image/heic', 'image/heif', 'image/heic-sequence', 'image/heif-sequence' ), true ) ) {
				$im->setImageFormat( 'jpeg' );
				$im->setImageCompressionQuality( 85 );
				$jpg = preg_replace( '/\.hei[cf]$/i', '', $file ) . '.jpg';
				$jpg = dirname( $jpg ) . '/' . wp_unique_filename( dirname( $jpg ), basename( $jpg ) );
				$im->writeImage( $jpg );
				wp_delete_file( $file );
				$file = $jpg;
				$type = 'image/jpeg';
			} else {
				$im->writeImage( $file );
			}
			$im->clear();
			return true;
		} catch ( Exception $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch -- try GD.
		}
	}
	// GD drops all camera data when it saves.
	$load = array(
		'image/jpeg' => 'imagecreatefromjpeg',
		'image/png'  => 'imagecreatefrompng',
		'image/webp' => 'imagecreatefromwebp',
		'image/gif'  => 'imagecreatefromgif',
	);
	if ( ! isset( $load[ $type ] ) || ! function_exists( $load[ $type ] ) ) {
		return false;
	}
	$img = @call_user_func( $load[ $type ], $file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
	if ( ! $img ) {
		return false;
	}
	if ( 'image/jpeg' === $type && function_exists( 'exif_read_data' ) ) {
		$exif = @exif_read_data( $file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		$turn = array( 3 => 180, 6 => -90, 8 => 90 );
		if ( ! empty( $exif['Orientation'] ) && isset( $turn[ (int) $exif['Orientation'] ] ) ) {
			$img = imagerotate( $img, $turn[ (int) $exif['Orientation'] ], 0 );
		}
	}
	if ( 'image/png' === $type || 'image/webp' === $type ) {
		imagesavealpha( $img, true );
	}
	switch ( $type ) {
		case 'image/jpeg':
			$ok = imagejpeg( $img, $file, 88 );
			break;
		case 'image/png':
			$ok = imagepng( $img, $file );
			break;
		case 'image/webp':
			$ok = imagewebp( $img, $file, 88 );
			break;
		default:
			$ok = imagegif( $img, $file );
	}
	imagedestroy( $img );
	return (bool) $ok;
}

/**
 * Turn an image the way its camera data says, and mark it upright.
 *
 * @param Imagick $im Image.
 */
function ncat_imagick_upright( $im ) {
	switch ( $im->getImageOrientation() ) {
		case Imagick::ORIENTATION_TOPRIGHT:
			$im->flopImage();
			break;
		case Imagick::ORIENTATION_BOTTOMRIGHT:
			$im->rotateImage( '#000', 180 );
			break;
		case Imagick::ORIENTATION_BOTTOMLEFT:
			$im->flipImage();
			break;
		case Imagick::ORIENTATION_LEFTTOP:
			$im->transposeImage();
			break;
		case Imagick::ORIENTATION_RIGHTTOP:
			$im->rotateImage( '#000', 90 );
			break;
		case Imagick::ORIENTATION_RIGHTBOTTOM:
			$im->transverseImage();
			break;
		case Imagick::ORIENTATION_LEFTBOTTOM:
			$im->rotateImage( '#000', -90 );
			break;
	}
	$im->setImageOrientation( Imagick::ORIENTATION_TOPLEFT );
}

/**
 * Google Maps link for a point.
 *
 * @param float $lat Latitude.
 * @param float $lng Longitude.
 * @return string
 */
function ncat_map_url( $lat, $lng ) {
	return 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode( round( (float) $lat, 6 ) . ',' . round( (float) $lng, 6 ) );
}

/**
 * Where a report says the cat was: the phone's location, else the first photo with GPS.
 *
 * @param array $r Report row.
 * @return array|null { lat, lng, source: device|photo, accuracy }
 */
function ncat_report_point( $r ) {
	if ( null !== $r['lat'] && null !== $r['lng'] ) {
		return array(
			'lat'      => (float) $r['lat'],
			'lng'      => (float) $r['lng'],
			'source'   => 'device',
			'accuracy' => null !== $r['loc_accuracy'] ? (int) $r['loc_accuracy'] : null,
		);
	}
	foreach ( ncat_photos( 'report', (int) $r['id'] ) as $p ) {
		if ( null !== $p['lat'] && null !== $p['lng'] ) {
			return array(
				'lat'      => (float) $p['lat'],
				'lng'      => (float) $p['lng'],
				'source'   => 'photo',
				'accuracy' => null,
			);
		}
	}
	return null;
}
