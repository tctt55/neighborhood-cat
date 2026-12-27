<?php
/**
 * [ncat_cats]: the neighborhood's cats for visitors. The same page shows one
 * cat with ?ncat_cat=N (not ?cat=, which WordPress uses for categories).
 *
 * Only cats marked public, only photos whose camera data was removed, and
 * never addresses, locations, private notes or who reported them.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Statuses on the list by default; adopted and deceased cats are behind a link. */
function ncat_public_statuses() {
	return array( 'outdoor', 'missing', 'in_care', 'adoptable' );
}

/** Adopted and remembered. */
function ncat_past_statuses() {
	return array( 'adopted', 'deceased' );
}

/**
 * The published page that holds a shortcode (Cats > Settings can choose it).
 *
 * @param string $which report|cats.
 * @return string URL, '' if none.
 */
function ncat_page_url( $which ) {
	$id = (int) get_option( 'ncat_' . $which . '_page' );
	if ( ! $id || 'publish' !== get_post_status( $id ) ) {
		$id = ncat_find_page( 'report' === $which ? 'ncat_report_form' : 'ncat_cats' );
	}
	return $id ? get_permalink( $id ) : '';
}

/**
 * First published page with a shortcode.
 *
 * @param string $shortcode Tag.
 * @return int Page ID, 0 if none.
 */
function ncat_find_page( $shortcode ) {
	global $wpdb;
	return (int) $wpdb->get_var( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'page' AND post_status = 'publish' AND post_content LIKE %s ORDER BY ID LIMIT 1", '%[' . $wpdb->esc_like( $shortcode ) . '%' ) );
}

/**
 * A cat's page.
 *
 * @param int $id Cat.
 * @return string
 */
function ncat_cat_url( $id ) {
	$base = ncat_page_url( 'cats' );
	return $base ? add_query_arg( 'ncat_cat', (int) $id, $base ) : '';
}

/** The cat asked for on this page, if any. */
function ncat_requested_cat() {
	return isset( $_GET['ncat_cat'] ) ? absint( $_GET['ncat_cat'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
}

/**
 * A cat visitors may see (follows a merge), or null.
 *
 * @param int $id Cat.
 * @return array|null
 */
function ncat_public_cat( $id ) {
	$c = ncat_get_cat( $id );
	for ( $i = 0; $c && 'merged' === $c['status'] && $c['merged_into'] && $i < 5; $i++ ) {
		$c = ncat_get_cat( (int) $c['merged_into'] );
	}
	if ( ! $c || 'merged' === $c['status'] || ! (int) $c['is_public'] ) {
		return null;
	}
	return $c;
}

/**
 * Ear tip in words for visitors.
 *
 * @param array $c Cat.
 * @return string
 */
function ncat_public_ear_tip( $c ) {
	if ( in_array( $c['ear_tip'], array( 'left', 'right' ), true ) ) {
		return __( 'Ear tipped (neutered)', 'neighborhood-cat' );
	}
	if ( function_exists( 'ncat_is_fixed' ) && ncat_is_fixed( $c ) ) {
		return __( 'Neutered', 'neighborhood-cat' ); // On record, no ear tip.
	}
	return 'none' === $c['ear_tip'] ? __( 'Not ear tipped yet', 'neighborhood-cat' ) : '';
}

/**
 * Status in words for visitors ('' for plain outdoor cats).
 *
 * @param string $status Status.
 * @return string
 */
function ncat_public_status( $status ) {
	$words = array(
		'missing'   => __( 'Missing: have you seen me?', 'neighborhood-cat' ),
		'in_care'   => __( 'In care', 'neighborhood-cat' ),
		'adoptable' => __( 'Looking for a home', 'neighborhood-cat' ),
		'adopted'   => __( 'Adopted', 'neighborhood-cat' ),
		'deceased'  => __( 'In memory', 'neighborhood-cat' ),
	);
	return $words[ $status ] ?? '';
}

/** The browser title on a cat's page. */
function ncat_document_title( $parts ) {
	$id = ncat_requested_cat();
	if ( $id && is_singular() && has_shortcode( (string) get_post_field( 'post_content', get_queried_object_id() ), 'ncat_cats' ) ) {
		$c = ncat_public_cat( $id );
		if ( $c ) {
			$parts['title'] = ncat_cat_name( $c ) . ' – ' . $parts['title'];
		}
	}
	return $parts;
}
add_filter( 'document_title_parts', 'ncat_document_title' );

/**
 * The shortcode.
 *
 * @return string HTML.
 */
function ncat_cats_shortcode() {
	ob_start();
	$id = ncat_requested_cat();
	echo '<div class="ncat-public">';
	if ( $id ) {
		ncat_render_public_cat( $id );
	} else {
		ncat_render_public_list();
	}
	echo '</div>';
	ncat_public_styles();
	return ob_get_clean();
}
add_shortcode( 'ncat_cats', 'ncat_cats_shortcode' );

function ncat_render_public_list() {
	$past     = ! empty( $_GET['ncat_past'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$cats     = ncat_list_cats(
		array(
			'public_only' => true,
			'statuses'    => $past ? ncat_past_statuses() : ncat_public_statuses(),
		)
	);
	$report   = ncat_page_url( 'report' );
	$here     = remove_query_arg( array( 'ncat_cat', 'ncat_past' ) );
	$areas    = array_values( array_unique( array_filter( wp_list_pluck( $cats, 'area' ) ) ) );
	$colors   = array_intersect_key( ncat_colors(), array_flip( wp_list_pluck( $cats, 'color' ) ) );
	sort( $areas );
	?>
	<div class="ncat-list-head">
		<p>
			<?php if ( $past ) : ?>
				<a href="<?php echo esc_url( $here ); ?>"><?php esc_html_e( '← Cats in the neighborhood', 'neighborhood-cat' ); ?></a>
			<?php else : ?>
				<?php
				/* translators: %d: number of cats */
				echo esc_html( sprintf( _n( '%d cat in the neighborhood.', '%d cats in the neighborhood.', count( $cats ), 'neighborhood-cat' ), count( $cats ) ) );
				?>
				<?php if ( $report ) : ?>
					<a href="<?php echo esc_url( $report ); ?>"><?php esc_html_e( 'Seen a cat that isn\'t here? Tell us.', 'neighborhood-cat' ); ?></a>
				<?php endif; ?>
			<?php endif; ?>
		</p>
	</div>
	<?php if ( count( $cats ) > 6 ) : ?>
		<div class="ncat-filter" hidden>
			<label class="ncat-sr" for="ncat-f-name"><?php esc_html_e( 'Name', 'neighborhood-cat' ); ?></label>
			<input type="search" id="ncat-f-name" placeholder="<?php esc_attr_e( 'Search by name…', 'neighborhood-cat' ); ?>">
			<label class="ncat-sr" for="ncat-f-area"><?php esc_html_e( 'Area', 'neighborhood-cat' ); ?></label>
			<select id="ncat-f-area"><option value=""><?php esc_html_e( 'All areas', 'neighborhood-cat' ); ?></option><?php foreach ( $areas as $a ) : ?><option><?php echo esc_html( $a ); ?></option><?php endforeach; ?></select>
			<label class="ncat-sr" for="ncat-f-color"><?php esc_html_e( 'Colour', 'neighborhood-cat' ); ?></label>
			<select id="ncat-f-color"><option value=""><?php esc_html_e( 'All colours', 'neighborhood-cat' ); ?></option><?php foreach ( $colors as $k => $label ) : ?><option value="<?php echo esc_attr( $k ); ?>"><?php echo esc_html( $label ); ?></option><?php endforeach; ?></select>
		</div>
	<?php endif; ?>
	<?php if ( ! $cats ) : ?>
		<p><?php echo esc_html( $past ? __( 'None yet.', 'neighborhood-cat' ) : __( 'No cats to show yet.', 'neighborhood-cat' ) ); ?></p>
	<?php else : ?>
		<ul class="ncat-grid">
			<?php foreach ( $cats as $c ) : ?>
				<?php
				$pid    = ncat_cat_photo_id( $c, true );
				$status = ncat_public_status( $c['status'] );
				?>
				<li class="ncat-tile" data-name="<?php echo esc_attr( strtolower( ncat_cat_name( $c ) ) ); ?>" data-area="<?php echo esc_attr( $c['area'] ); ?>" data-color="<?php echo esc_attr( $c['color'] ); ?>">
					<a href="<?php echo esc_url( add_query_arg( 'ncat_cat', (int) $c['id'], $here ) ); ?>">
						<?php echo $pid ? wp_get_attachment_image( $pid, 'medium', false, array( 'alt' => ncat_cat_name( $c ), 'loading' => 'lazy' ) ) : '<span class="ncat-tile-nophoto" aria-hidden="true"></span>'; ?>
						<?php if ( $status ) : ?><span class="ncat-tag ncat-tag-<?php echo esc_attr( $c['status'] ); ?>"><?php echo esc_html( $status ); ?></span><?php endif; ?>
						<strong><?php echo esc_html( ncat_cat_name( $c ) ); ?></strong>
						<span class="ncat-tile-sub"><?php echo esc_html( ncat_describe( $c ) ); ?></span>
						<span class="ncat-tile-sub">
							<?php
							echo esc_html( $c['area'] );
							if ( $c['last_seen'] && ! $past ) {
								/* translators: %s: date */
								echo esc_html( ( $c['area'] ? ' · ' : '' ) . sprintf( __( 'seen %s', 'neighborhood-cat' ), wp_date( 'M j', strtotime( $c['last_seen'] ) ) ) );
							}
							?>
						</span>
					</a>
				</li>
			<?php endforeach; ?>
		</ul>
		<p class="ncat-none-match" hidden><?php esc_html_e( 'No cats match.', 'neighborhood-cat' ); ?></p>
	<?php endif; ?>
	<?php if ( ! $past ) : ?>
		<p class="ncat-past-link"><a href="<?php echo esc_url( add_query_arg( 'ncat_past', 1, $here ) ); ?>"><?php esc_html_e( 'Adopted and remembered cats', 'neighborhood-cat' ); ?></a></p>
	<?php endif; ?>
	<?php ob_start(); // To the footer: see ncat_footer_script(). ?>
	<script>
	(function () {
		var box = document.querySelector('.ncat-filter');
		if (!box) { return; }
		box.hidden = false;
		var name = box.querySelector('#ncat-f-name'), area = box.querySelector('#ncat-f-area'), color = box.querySelector('#ncat-f-color');
		var none = document.querySelector('.ncat-none-match');
		function run() {
			var q = name.value.trim().toLowerCase(), shown = 0;
			document.querySelectorAll('.ncat-tile').forEach(function (t) {
				var ok = (!q || t.dataset.name.indexOf(q) !== -1) && (!area.value || t.dataset.area === area.value) && (!color.value || t.dataset.color === color.value);
				t.hidden = !ok; if (ok) { shown++; }
			});
			none.hidden = shown > 0;
		}
		[name, area, color].forEach(function (el) { el.addEventListener('input', run); el.addEventListener('change', run); });
	})();
	</script>
	<?php
	ncat_footer_script( ob_get_clean() );
}

/**
 * One cat.
 *
 * @param int $id Cat.
 */
function ncat_render_public_cat( $id ) {
	$list = remove_query_arg( array( 'ncat_cat', 'ncat_past' ) );
	$c    = ncat_public_cat( $id );
	echo '<p class="ncat-back"><a href="' . esc_url( $list ) . '">' . esc_html__( '← All cats', 'neighborhood-cat' ) . '</a></p>';
	if ( ! $c ) {
		echo '<p>' . esc_html__( 'We couldn\'t find that cat.', 'neighborhood-cat' ) . '</p>';
		return;
	}
	$photos = ncat_photos( 'cat', (int) $c['id'], true );
	$main   = ncat_cat_photo_id( $c, true );
	// Main photo first.
	usort(
		$photos,
		function ( $a, $b ) use ( $main ) {
			return ( (int) $b['attachment_id'] === $main ) <=> ( (int) $a['attachment_id'] === $main );
		}
	);
	$stats  = ncat_cat_stats( (int) $c['id'] );
	$status = ncat_public_status( $c['status'] );
	$report = ncat_page_url( 'report' );
	$facts  = array(
		__( 'Colour', 'neighborhood-cat' )         => trim( ncat_label( ncat_colors(), $c['color'] ) . ( $c['pattern'] ? ', ' . strtolower( ncat_label( ncat_patterns(), $c['pattern'] ) ) : '' ), ', ' ),
		__( 'White markings', 'neighborhood-cat' ) => ncat_markings_text( $c['markings'] ),
		__( 'Sex', 'neighborhood-cat' )            => 'unknown' !== $c['sex'] ? ncat_label( ncat_sexes(), $c['sex'] ) : '',
		__( 'Age', 'neighborhood-cat' )            => ! empty( $c['born_on'] ) ? ucfirst( ncat_age_text( $c['born_on'] ) ) : '',
		__( 'Ear', 'neighborhood-cat' )            => ncat_public_ear_tip( $c ),
		__( 'Usually around', 'neighborhood-cat' ) => $c['area'],
	);
	?>
	<article class="ncat-cat">
		<h2 class="ncat-cat-name"><?php echo esc_html( ncat_cat_name( $c ) ); ?>
			<?php if ( $status ) : ?><span class="ncat-tag ncat-tag-<?php echo esc_attr( $c['status'] ); ?>"><?php echo esc_html( $status ); ?></span><?php endif; ?>
		</h2>
		<?php if ( $photos ) : ?>
			<div class="ncat-gallery">
				<?php foreach ( $photos as $i => $p ) : ?>
					<a href="<?php echo esc_url( wp_get_attachment_image_url( (int) $p['attachment_id'], 'large' ) ); ?>" target="_blank" rel="noopener" class="<?php echo 0 === $i ? 'ncat-gallery-main' : ''; ?>">
						<?php echo wp_get_attachment_image( (int) $p['attachment_id'], 0 === $i ? 'large' : 'medium', false, array( 'alt' => ncat_cat_name( $c ), 'loading' => 0 === $i ? 'eager' : 'lazy' ) ); ?>
					</a>
				<?php endforeach; ?>
			</div>
		<?php endif; ?>
		<?php if ( '' !== trim( (string) $c['description'] ) ) : ?>
			<div class="ncat-cat-desc"><?php echo wp_kses_post( wpautop( esc_html( $c['description'] ) ) ); ?></div>
		<?php endif; ?>
		<table class="ncat-cat-facts">
			<?php foreach ( $facts as $label => $value ) : ?>
				<?php if ( '' !== (string) $value ) : ?>
					<tr><th scope="row"><?php echo esc_html( $label ); ?></th><td><?php echo esc_html( $value ); ?></td></tr>
				<?php endif; ?>
			<?php endforeach; ?>
			<?php if ( $stats['last_seen'] ) : ?>
				<tr><th scope="row"><?php esc_html_e( 'Seen', 'neighborhood-cat' ); ?></th><td>
					<?php
					/* translators: 1: number of sightings, 2: first date, 3: last date */
					echo esc_html( sprintf( _n( '%1$d sighting, %3$s', '%1$d sightings, %2$s to %3$s', (int) $stats['reports'], 'neighborhood-cat' ), (int) $stats['reports'], wp_date( 'M j, Y', strtotime( $stats['first_seen'] ) ), wp_date( 'M j, Y', strtotime( $stats['last_seen'] ) ) ) );
					?>
				</td></tr>
			<?php endif; ?>
		</table>
		<?php if ( $report && in_array( $c['status'], array( 'outdoor', 'missing' ), true ) ) : ?>
			<p class="ncat-cat-cta"><a class="ncat-button" href="<?php echo esc_url( add_query_arg( 'ncat_cat', (int) $c['id'], $report ) . '#ncat-report' ); ?>"><?php esc_html_e( 'I\'ve seen this cat', 'neighborhood-cat' ); ?></a>
				<small><?php esc_html_e( 'Your sighting helps volunteers keep track of it.', 'neighborhood-cat' ); ?></small></p>
		<?php endif; ?>
	</article>
	<?php
}

/** Styles for the list and cat pages. */
function ncat_public_styles() {
	static $done = false;
	if ( $done ) {
		return;
	}
	$done = true;
	?>
	<style>
	.ncat-public .ncat-sr{position:absolute;left:-9999px}
	.ncat-filter{display:flex;gap:8px;flex-wrap:wrap;margin:0 0 16px}
	.ncat-filter input,.ncat-filter select{padding:6px 8px;border:1px solid #bbb;border-radius:4px;font:inherit}
	.ncat-grid{list-style:none;margin:0 0 16px;padding:0;display:grid;grid-template-columns:repeat(auto-fill,minmax(180px,1fr));gap:16px}
	.ncat-tile a{display:flex;flex-direction:column;gap:2px;text-decoration:none;color:inherit;position:relative}
	.ncat-public .ncat-tile img,.ncat-tile-nophoto{width:100%;height:auto;aspect-ratio:1/1;object-fit:cover;border-radius:8px;background:#eee;display:block;margin-bottom:6px}
	.ncat-tile a:hover strong,.ncat-tile a:focus strong{text-decoration:underline}
	.ncat-tile-sub{font-size:.9em;color:#666}
	.ncat-tile .ncat-tag{position:absolute;top:8px;left:8px}
	.ncat-tag{display:inline-block;font-size:.75rem;font-weight:600;padding:2px 8px;border-radius:10px;background:#f0f0f0;color:#333;vertical-align:middle}
	.ncat-tag-missing{background:#d63638;color:#fff}
	.ncat-tag-adoptable{background:#f0b849;color:#1d2327}
	.ncat-tag-adopted{background:#00a32a;color:#fff}
	.ncat-tag-deceased{background:#50575e;color:#fff}
	.ncat-tag-in_care{background:#2271b1;color:#fff}
	.ncat-cat-name .ncat-tag{font-size:.8rem;margin-left:8px}
	.ncat-gallery{display:grid;grid-template-columns:repeat(auto-fill,minmax(140px,1fr));gap:8px;margin:0 0 16px}
	.ncat-public .ncat-gallery img{width:100%;height:auto;aspect-ratio:1/1;object-fit:cover;border-radius:8px;display:block}
	.ncat-gallery .ncat-gallery-main{grid-column:1/-1}
	.ncat-public .ncat-gallery .ncat-gallery-main img{aspect-ratio:auto;max-height:520px;object-fit:contain;background:#f4f4f4}
	.ncat-cat-facts{border-collapse:collapse;margin:0 0 16px}
	.ncat-public .ncat-cat-facts th{text-align:left;padding:4px 16px 4px 0;color:#555;font-weight:600;vertical-align:top;white-space:nowrap;border:0}
	.ncat-public .ncat-cat-facts td{text-align:left;padding:4px 0;border:0}
	.ncat-public a.ncat-button{display:inline-block;padding:10px 20px!important;border-radius:6px;background:#1d2327!important;color:#fff!important;text-decoration:none!important;font-weight:600}
	.ncat-public a.ncat-button:hover,.ncat-public a.ncat-button:focus{background:#3c434a!important}
	.ncat-cat-cta small{display:block;color:#666;margin-top:6px}
	</style>
	<?php
}
