<?php
/**
 * Cats > Dashboard, Cats > Needs TNR, and the Care card on each cat's page.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function ncat_tnr_menu() {
	add_submenu_page( 'ncat-review', __( 'Cat dashboard', 'neighborhood-cat' ), __( 'Dashboard', 'neighborhood-cat' ), NCAT_CAP, 'ncat-dashboard', 'ncat_render_dashboard', 1 );
	$n = count( ncat_needs_tnr() );
	add_submenu_page( 'ncat-review', __( 'Needs TNR', 'neighborhood-cat' ), __( 'Needs TNR', 'neighborhood-cat' ) . ( $n ? ' <span class="count">(' . (int) $n . ')</span>' : '' ), NCAT_CAP, 'ncat-tnr', 'ncat_render_needs_tnr', 3 );
}
add_action( 'admin_menu', 'ncat_tnr_menu', 11 );

/* ----- Dashboard ----- */

function ncat_render_dashboard() {
	if ( ! current_user_can( NCAT_CAP ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to access this page.', 'neighborhood-cat' ), 403 );
	}
	ncat_admin_styles();
	ncat_tnr_styles();
	$year = (int) wp_date( 'Y' );
	$n    = ncat_dashboard_numbers( $year );
	$pct  = $n['outdoor'] ? round( 100 * $n['outdoor_fixed'] / $n['outdoor'] ) : 0;
	?>
	<div class="wrap ncat-admin">
		<h1><?php esc_html_e( 'Cat dashboard', 'neighborhood-cat' ); ?></h1>
		<div class="ncat-stats">
			<div class="ncat-stat">
				<span class="ncat-stat-n"><?php echo $n['outdoor'] ? (int) $pct . '%' : '—'; ?></span>
				<span><?php esc_html_e( 'of outdoor cats fixed', 'neighborhood-cat' ); ?></span>
				<span class="ncat-muted">
					<?php
					/* translators: 1: fixed, 2: outdoor cats */
					echo esc_html( sprintf( __( '%1$d of %2$d', 'neighborhood-cat' ), $n['outdoor_fixed'], $n['outdoor'] ) );
					?>
				</span>
				<span class="ncat-meter" aria-hidden="true"><span style="width:<?php echo (int) $pct; ?>%"></span></span>
			</div>
			<a class="ncat-stat" href="<?php echo esc_url( ncat_admin_url( 'ncat-tnr' ) ); ?>">
				<span class="ncat-stat-n"><?php echo (int) $n['needs_tnr']; ?></span>
				<span><?php esc_html_e( 'need TNR', 'neighborhood-cat' ); ?></span>
				<span class="ncat-muted"><?php esc_html_e( 'outdoor, not fixed', 'neighborhood-cat' ); ?></span>
			</a>
			<a class="ncat-stat" href="<?php echo esc_url( ncat_admin_url( 'ncat-review' ) ); ?>">
				<span class="ncat-stat-n"><?php echo (int) $n['new_reports']; ?></span>
				<span><?php esc_html_e( 'reports to review', 'neighborhood-cat' ); ?></span>
			</a>
			<a class="ncat-stat" href="<?php echo esc_url( ncat_admin_url( 'ncat-cats' ) ); ?>">
				<span class="ncat-stat-n"><?php echo (int) $n['known']; ?></span>
				<span><?php esc_html_e( 'cats we know', 'neighborhood-cat' ); ?></span>
				<span class="ncat-muted">
					<?php
					/* translators: %d: cats in care or up for adoption */
					echo esc_html( sprintf( __( '%d in care or up for adoption', 'neighborhood-cat' ), $n['in_care'] ) );
					?>
				</span>
			</a>
		</div>

		<div class="ncat-cols">
			<div class="ncat-card">
				<h2>
					<?php
					/* translators: %d: year */
					echo esc_html( sprintf( __( 'In %d', 'neighborhood-cat' ), $year ) );
					?>
				</h2>
				<table class="ncat-facts">
					<tr><th scope="row"><?php esc_html_e( 'Cats fixed', 'neighborhood-cat' ); ?></th><td><?php echo (int) $n['year']['fixed']; ?></td></tr>
					<tr><th scope="row"><?php esc_html_e( 'Cats trapped', 'neighborhood-cat' ); ?></th><td><?php echo (int) $n['year']['trapped']; ?></td></tr>
					<tr><th scope="row"><?php esc_html_e( 'Adopted', 'neighborhood-cat' ); ?></th><td><?php echo (int) $n['year']['adopted']; ?></td></tr>
					<tr><th scope="row"><?php esc_html_e( 'New cats', 'neighborhood-cat' ); ?></th><td><?php echo (int) $n['year']['new_cats']; ?></td></tr>
					<tr><th scope="row"><?php esc_html_e( 'Sightings', 'neighborhood-cat' ); ?></th><td><?php echo (int) $n['year']['reports']; ?></td></tr>
				</table>

				<h2><?php esc_html_e( 'Last 12 months', 'neighborhood-cat' ); ?></h2>
				<table class="widefat striped ncat-months">
					<thead><tr><th><?php esc_html_e( 'Month', 'neighborhood-cat' ); ?></th><th class="num"><?php esc_html_e( 'New cats', 'neighborhood-cat' ); ?></th><th class="num"><?php esc_html_e( 'Sightings', 'neighborhood-cat' ); ?></th><th class="num"><?php esc_html_e( 'Fixed', 'neighborhood-cat' ); ?></th></tr></thead>
					<tbody>
					<?php foreach ( array_reverse( $n['months'], true ) as $ym => $m ) : ?>
						<tr><td><?php echo esc_html( wp_date( 'M Y', strtotime( $ym . '-15' ) ) ); ?></td><td class="num"><?php echo (int) $m['new_cats'] ?: '·'; ?></td><td class="num"><?php echo (int) $m['reports'] ?: '·'; ?></td><td class="num"><?php echo (int) $m['fixed'] ?: '·'; ?></td></tr>
					<?php endforeach; ?>
					</tbody>
				</table>
			</div>

			<div class="ncat-card">
				<h2><?php esc_html_e( 'Outdoor cats by area', 'neighborhood-cat' ); ?></h2>
				<?php if ( ! $n['areas'] ) : ?>
					<p class="ncat-muted"><?php esc_html_e( 'No outdoor cats yet.', 'neighborhood-cat' ); ?></p>
				<?php else : ?>
					<table class="widefat striped">
						<thead><tr><th><?php esc_html_e( 'Area', 'neighborhood-cat' ); ?></th><th class="num"><?php esc_html_e( 'Cats', 'neighborhood-cat' ); ?></th><th class="num"><?php esc_html_e( 'Fixed', 'neighborhood-cat' ); ?></th><th class="num"><?php esc_html_e( 'Not fixed', 'neighborhood-cat' ); ?></th></tr></thead>
						<tbody>
						<?php foreach ( $n['areas'] as $a ) : ?>
							<?php $left = (int) $a['cats'] - (int) $a['fixed']; ?>
							<tr>
								<td><?php echo esc_html( '' !== $a['area'] ? $a['area'] : __( '(no area)', 'neighborhood-cat' ) ); ?></td>
								<td class="num"><a href="<?php echo esc_url( ncat_admin_url( 'ncat-cats', array( 'area' => $a['area'], 'status' => 'outdoor' ) ) ); ?>"><?php echo (int) $a['cats']; ?></a></td>
								<td class="num"><?php echo (int) $a['fixed']; ?></td>
								<td class="num"><?php echo $left ? '<a href="' . esc_url( ncat_admin_url( 'ncat-tnr', array( 'area' => $a['area'] ) ) ) . '"><strong>' . (int) $left . '</strong></a>' : '0'; ?></td>
							</tr>
						<?php endforeach; ?>
						</tbody>
					</table>
				<?php endif; ?>

				<h2><?php esc_html_e( 'Rabies vaccine due', 'neighborhood-cat' ); ?></h2>
				<?php if ( ! $n['rabies_due'] ) : ?>
					<p class="ncat-muted"><?php esc_html_e( 'None in the next 30 days.', 'neighborhood-cat' ); ?></p>
				<?php else : ?>
					<ul class="ncat-due">
						<?php foreach ( $n['rabies_due'] as $c ) : ?>
							<?php $late = $c['due'] < wp_date( 'Y-m-d' ); ?>
							<li><a href="<?php echo esc_url( ncat_admin_url( 'ncat-cats', array( 'cat' => (int) $c['id'] ) ) . '#ncat-care' ); ?>"><?php echo esc_html( ncat_cat_name( $c ) ); ?></a>
								<span class="<?php echo $late ? 'ncat-warn' : 'ncat-muted'; ?>">
									<?php
									/* translators: %s: date */
									echo esc_html( sprintf( $late ? __( 'overdue since %s', 'neighborhood-cat' ) : __( 'due %s', 'neighborhood-cat' ), wp_date( 'M j, Y', strtotime( $c['due'] ) ) ) );
									?>
								</span></li>
						<?php endforeach; ?>
					</ul>
				<?php endif; ?>
			</div>
		</div>
	</div>
	<?php
}

/* ----- Needs TNR ----- */

function ncat_render_needs_tnr() {
	if ( ! current_user_can( NCAT_CAP ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to access this page.', 'neighborhood-cat' ), 403 );
	}
	ncat_admin_styles();
	ncat_tnr_styles();
	$area = isset( $_GET['area'] ) ? sanitize_text_field( wp_unslash( $_GET['area'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$cats = ncat_needs_tnr( $area );
	$seen = array_filter(
		$cats,
		function ( $c ) {
			return 'none' === $c['ear_tip'];
		}
	);
	$check = array_filter(
		$cats,
		function ( $c ) {
			return 'none' !== $c['ear_tip'];
		}
	);
	?>
	<div class="wrap ncat-admin">
		<h1 class="wp-heading-inline"><?php esc_html_e( 'Needs TNR', 'neighborhood-cat' ); ?></h1>
		<button type="button" class="page-title-action ncat-noprint" onclick="window.print()"><?php esc_html_e( 'Print', 'neighborhood-cat' ); ?></button>
		<hr class="wp-header-end">
		<p class="ncat-muted"><?php esc_html_e( 'Outdoor and missing cats with no spay/neuter on record and no ear tip seen, most recently seen first. Record trapping and surgery on each cat\'s page (Care).', 'neighborhood-cat' ); ?></p>
		<form method="get" class="ncat-filters ncat-noprint">
			<input type="hidden" name="page" value="ncat-tnr">
			<select name="area" onchange="this.form.submit()"><option value=""><?php esc_html_e( 'All areas', 'neighborhood-cat' ); ?></option>
				<?php foreach ( ncat_areas() as $a ) : ?><option<?php selected( $area, $a ); ?>><?php echo esc_html( $a ); ?></option><?php endforeach; ?>
			</select>
			<noscript><button class="button"><?php esc_html_e( 'Filter', 'neighborhood-cat' ); ?></button></noscript>
		</form>
		<?php if ( ! $cats ) : ?>
			<p><?php esc_html_e( 'None! Every outdoor cat we know of is fixed.', 'neighborhood-cat' ); ?></p>
		<?php endif; ?>
		<?php
		$groups = array(
			array( __( 'Seen without an ear tip', 'neighborhood-cat' ), $seen ),
			array( __( 'Ear not checked yet', 'neighborhood-cat' ), $check ),
		);
		foreach ( $groups as $g ) :
			if ( ! $g[1] ) {
				continue;
			}
			?>
			<h2><?php echo esc_html( $g[0] ); ?> <span class="ncat-muted">(<?php echo count( $g[1] ); ?>)</span></h2>
			<table class="widefat striped ncat-table">
				<thead><tr>
					<th class="ncat-col-photo"></th>
					<th><?php esc_html_e( 'Cat', 'neighborhood-cat' ); ?></th>
					<th><?php esc_html_e( 'Area', 'neighborhood-cat' ); ?></th>
					<th><?php esc_html_e( 'Where to look', 'neighborhood-cat' ); ?></th>
					<th><?php esc_html_e( 'Last seen', 'neighborhood-cat' ); ?></th>
					<th class="num"><?php esc_html_e( 'Sightings', 'neighborhood-cat' ); ?></th>
					<th><?php esc_html_e( 'Trapped', 'neighborhood-cat' ); ?></th>
				</tr></thead>
				<tbody>
				<?php foreach ( $g[1] as $c ) : ?>
					<tr>
						<td><?php echo ncat_thumb( ncat_cat_photo_id( $c ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td>
						<td><a class="row-title" href="<?php echo esc_url( ncat_admin_url( 'ncat-cats', array( 'cat' => (int) $c['id'] ) ) . '#ncat-care' ); ?>"><?php echo esc_html( ncat_cat_name( $c ) ); ?></a>
							<?php if ( 'missing' === $c['status'] ) : ?><span class="ncat-badge"><?php esc_html_e( 'Missing', 'neighborhood-cat' ); ?></span><?php endif; ?>
							<br><span class="ncat-muted"><?php echo esc_html( ncat_describe( $c ) ); ?></span></td>
						<td><?php echo esc_html( $c['area'] ); ?></td>
						<td>
							<?php echo esc_html( $c['last_address'] ); ?>
							<?php if ( $c['last_point'] ) : ?>
								<?php echo '' !== $c['last_address'] ? ' · ' : ''; ?><a class="ncat-noprint" href="<?php echo esc_url( ncat_map_url( $c['last_point']['lat'], $c['last_point']['lng'] ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Map', 'neighborhood-cat' ); ?></a>
							<?php elseif ( '' !== $c['last_address'] ) : ?>
								· <a class="ncat-noprint" href="<?php echo esc_url( 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode( $c['last_address'] . ', Houston, TX' ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Map', 'neighborhood-cat' ); ?></a>
							<?php endif; ?>
						</td>
						<td><?php echo esc_html( $c['last_seen'] ? wp_date( 'M j, Y', strtotime( $c['last_seen'] ) ) : '—' ); ?></td>
						<td class="num"><?php echo (int) $c['reports']; ?></td>
						<td><?php echo esc_html( $c['trapped_on'] ? wp_date( 'M j', strtotime( $c['trapped_on'] ) ) : '' ); ?></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		<?php endforeach; ?>
	</div>
	<?php
}

/* ----- Care card (cat page) ----- */

/**
 * The care log and the form to add to it.
 *
 * @param array $c Cat.
 */
function ncat_render_care_card( $c ) {
	$log     = ncat_care_log( (int) $c['id'] );
	$types   = ncat_care_types();
	$due     = ncat_rabies_due( (int) $c['id'] );
	$fixed   = ncat_is_fixed( $c );
	$clinics = ncat_known_clinics();
	ncat_tnr_styles();
	?>
	<div class="ncat-card" id="ncat-care">
		<h2><?php esc_html_e( 'Care', 'neighborhood-cat' ); ?>
			<span class="ncat-badge <?php echo $fixed ? 'ncat-st-linked' : 'ncat-urgent'; ?>"><?php echo esc_html( $fixed ? __( 'Fixed', 'neighborhood-cat' ) : __( 'Not fixed', 'neighborhood-cat' ) ); ?></span>
			<?php if ( $due ) : ?>
				<span class="ncat-badge <?php echo $due < wp_date( 'Y-m-d' ) ? 'ncat-urgent' : ''; ?>">
					<?php
					/* translators: %s: date */
					echo esc_html( sprintf( __( 'Rabies due %s', 'neighborhood-cat' ), wp_date( 'M j, Y', strtotime( $due ) ) ) );
					?>
				</span>
			<?php endif; ?>
		</h2>
		<?php if ( ! $fixed && 'unknown' === $c['ear_tip'] ) : ?>
			<p class="ncat-muted"><?php esc_html_e( 'Not known to be fixed: no spay/neuter on record and no ear tip seen yet.', 'neighborhood-cat' ); ?></p>
		<?php endif; ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="ncat-care-add">
			<input type="hidden" name="action" value="ncat_add_care">
			<input type="hidden" name="cat" value="<?php echo (int) $c['id']; ?>">
			<?php wp_nonce_field( 'ncat_cat_' . (int) $c['id'] ); ?>
			<select name="type" aria-label="<?php esc_attr_e( 'What', 'neighborhood-cat' ); ?>" required>
				<?php foreach ( $types as $k => $label ) : ?>
					<?php if ( 'status' !== $k ) : ?><option value="<?php echo esc_attr( $k ); ?>"><?php echo esc_html( $label ); ?></option><?php endif; ?>
				<?php endforeach; ?>
			</select>
			<input type="date" name="event_date" value="<?php echo esc_attr( wp_date( 'Y-m-d' ) ); ?>" max="<?php echo esc_attr( wp_date( 'Y-m-d' ) ); ?>" aria-label="<?php esc_attr_e( 'Date', 'neighborhood-cat' ); ?>" required>
			<input type="text" name="clinic" list="ncat-clinics" maxlength="100" placeholder="<?php esc_attr_e( 'Clinic / who', 'neighborhood-cat' ); ?>" aria-label="<?php esc_attr_e( 'Clinic', 'neighborhood-cat' ); ?>">
			<datalist id="ncat-clinics"><?php foreach ( $clinics as $cl ) : ?><option value="<?php echo esc_attr( $cl ); ?>"></option><?php endforeach; ?></datalist>
			<input type="text" name="notes" maxlength="2000" placeholder="<?php esc_attr_e( 'Notes', 'neighborhood-cat' ); ?>" aria-label="<?php esc_attr_e( 'Notes', 'neighborhood-cat' ); ?>" class="ncat-care-notes">
			<label class="ncat-tip-set" hidden><?php esc_html_e( 'Ear tipped:', 'neighborhood-cat' ); ?>
				<select name="ear_tip"><option value=""><?php esc_html_e( 'leave as is', 'neighborhood-cat' ); ?></option><option value="left"><?php esc_html_e( 'Left', 'neighborhood-cat' ); ?></option><option value="right"><?php esc_html_e( 'Right', 'neighborhood-cat' ); ?></option></select></label>
			<button class="button button-primary"><?php esc_html_e( 'Add', 'neighborhood-cat' ); ?></button>
		</form>
		<script>
		(function () {
			var f = document.querySelector('.ncat-care-add'), t = f.querySelector('[name=type]'), tip = f.querySelector('.ncat-tip-set');
			function show() { tip.hidden = t.value !== 'spay_neuter'; }
			t.addEventListener('change', show); show();
		})();
		</script>
		<?php if ( ! $log ) : ?>
			<p class="ncat-muted"><?php esc_html_e( 'Nothing recorded yet.', 'neighborhood-cat' ); ?></p>
		<?php else : ?>
			<table class="widefat striped ncat-care-log">
				<tbody>
				<?php foreach ( $log as $e ) : ?>
					<tr>
						<td class="ncat-nowrap"><?php echo esc_html( wp_date( 'M j, Y', strtotime( $e['event_date'] ) ) ); ?></td>
						<td><strong><?php echo esc_html( ncat_label( $types, $e['type'] ) ); ?></strong>
							<?php if ( '' !== $e['clinic'] ) : ?><span class="ncat-muted"> · <?php echo esc_html( $e['clinic'] ); ?></span><?php endif; ?>
							<?php if ( '' !== trim( (string) $e['notes'] ) ) : ?><br><?php echo esc_html( $e['notes'] ); ?><?php endif; ?>
						</td>
						<td class="ncat-nowrap">
							<?php $who = $e['created_by'] ? get_userdata( (int) $e['created_by'] ) : null; ?>
							<span class="ncat-muted"><?php echo esc_html( $who ? $who->display_name : '' ); ?></span>
							<?php if ( 'status' !== $e['type'] ) : ?>
								<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="ncat-inline-del" onsubmit="return confirm(<?php echo esc_attr( wp_json_encode( __( 'Delete this entry?', 'neighborhood-cat' ) ) ); ?>);">
									<input type="hidden" name="action" value="ncat_delete_care">
									<input type="hidden" name="cat" value="<?php echo (int) $c['id']; ?>">
									<input type="hidden" name="entry" value="<?php echo (int) $e['id']; ?>">
									<?php wp_nonce_field( 'ncat_cat_' . (int) $c['id'] ); ?>
									<button class="button-link ncat-del"><?php esc_html_e( 'Delete', 'neighborhood-cat' ); ?></button>
								</form>
							<?php endif; ?>
						</td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>
	</div>
	<?php
}

/** Clinic names used before (for the suggestion list). */
function ncat_known_clinics() {
	global $wpdb;
	return (array) $wpdb->get_col( 'SELECT clinic FROM ' . ncat_table( 'care' ) . " WHERE clinic <> '' GROUP BY clinic ORDER BY COUNT(*) DESC, clinic LIMIT 30" ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
}

function ncat_handle_add_care() {
	$id = isset( $_POST['cat'] ) ? absint( $_POST['cat'] ) : 0;
	ncat_check( 'ncat_cat_' . $id );
	$type = isset( $_POST['type'] ) ? sanitize_key( $_POST['type'] ) : '';
	if ( 'status' === $type ) {
		$type = '';
	}
	$entry = ncat_add_care(
		$id,
		$type,
		isset( $_POST['event_date'] ) ? sanitize_text_field( wp_unslash( $_POST['event_date'] ) ) : '',
		array(
			'clinic' => isset( $_POST['clinic'] ) ? wp_unslash( $_POST['clinic'] ) : '', // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized in ncat_add_care().
			'notes'  => isset( $_POST['notes'] ) ? wp_unslash( $_POST['notes'] ) : '', // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized in ncat_add_care().
		)
	);
	if ( ! $entry ) {
		ncat_back( ncat_admin_url( 'ncat-cats', array( 'cat' => $id ) ) . '#ncat-care', __( 'Could not add that.', 'neighborhood-cat' ), 'error' );
	}
	// Surgery usually comes with an ear tip.
	$tip = isset( $_POST['ear_tip'] ) ? sanitize_key( $_POST['ear_tip'] ) : '';
	if ( 'spay_neuter' === $type && in_array( $tip, array( 'left', 'right' ), true ) ) {
		global $wpdb;
		$wpdb->update( ncat_table( 'cats' ), array( 'ear_tip' => $tip, 'updated_at' => current_time( 'mysql' ) ), array( 'id' => $id ) );
	}
	ncat_back( ncat_admin_url( 'ncat-cats', array( 'cat' => $id ) ) . '#ncat-care', __( 'Added to the care log.', 'neighborhood-cat' ) );
}
add_action( 'admin_post_ncat_add_care', 'ncat_handle_add_care' );

function ncat_handle_delete_care() {
	$id = isset( $_POST['cat'] ) ? absint( $_POST['cat'] ) : 0;
	ncat_check( 'ncat_cat_' . $id );
	$entry = isset( $_POST['entry'] ) ? absint( $_POST['entry'] ) : 0;
	global $wpdb;
	$row = $wpdb->get_row( $wpdb->prepare( 'SELECT cat_id, type FROM ' . ncat_table( 'care' ) . ' WHERE id = %d', $entry ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	if ( $row && (int) $row['cat_id'] === $id && 'status' !== $row['type'] ) {
		ncat_delete_care( $entry );
	}
	ncat_back( ncat_admin_url( 'ncat-cats', array( 'cat' => $id ) ) . '#ncat-care', __( 'Deleted.', 'neighborhood-cat' ) );
}
add_action( 'admin_post_ncat_delete_care', 'ncat_handle_delete_care' );

function ncat_tnr_styles() {
	static $done = false;
	if ( $done ) {
		return;
	}
	$done = true;
	?>
	<style>
	.ncat-stats{display:flex;gap:12px;flex-wrap:wrap;margin:16px 0}
	.ncat-stat{background:#fff;border:1px solid #dcdcde;border-radius:4px;padding:12px 16px;min-width:170px;display:flex;flex-direction:column;gap:2px;color:#1d2327;text-decoration:none}
	a.ncat-stat:hover{border-color:#2271b1}
	.ncat-stat-n{font-size:30px;font-weight:600;line-height:1.2}
	.ncat-meter{display:block;height:6px;background:#f0f0f1;border-radius:3px;margin-top:6px;overflow:hidden}
	.ncat-meter span{display:block;height:100%;background:#00a32a}
	.ncat-months td,.ncat-months th{padding:4px 10px}
	.ncat-admin .num{text-align:right}
	.ncat-due{margin:0}
	.ncat-care-add{display:flex;gap:6px;flex-wrap:wrap;align-items:center;margin:8px 0 12px}
	.ncat-care-notes{flex:1;min-width:160px}
	.ncat-care-log td{vertical-align:top}
	.ncat-nowrap{white-space:nowrap}
	.ncat-inline-del{display:inline;margin-left:8px}
	.ncat-del{color:#b32d2e!important}
	@media print{
		#adminmenumain,#wpadminbar,#wpfooter,.ncat-noprint,.notice{display:none!important}
		#wpcontent{margin-left:0!important}
		.ncat-table td img.ncat-img{width:48px;height:48px}
	}
	</style>
	<?php
}
