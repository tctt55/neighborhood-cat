<?php
/**
 * Cats menu (Cat Admins and site admins):
 *
 *   admin.php?page=ncat-review              Reports waiting for review (tabs: New, Linked, Rejected)
 *   admin.php?page=ncat-review&report=N     One report: link to a cat, make a new cat, or reject
 *   admin.php?page=ncat-cats                All cats
 *   admin.php?page=ncat-cats&cat=N          One cat: details, photos, reports, merge
 *   admin.php?page=ncat-settings            Areas
 *
 * Changes post to admin-post.php (action ncat_*) and come back with a notice.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function ncat_admin_menu() {
	$count = ncat_new_report_count();
	$badge = $count ? ' <span class="awaiting-mod">' . (int) $count . '</span>' : '';
	add_menu_page( __( 'Cats', 'neighborhood-cat' ), __( 'Cats', 'neighborhood-cat' ) . $badge, NCAT_CAP, 'ncat-review', 'ncat_render_review', 'dashicons-pets', 26 );
	add_submenu_page( 'ncat-review', __( 'Review reports', 'neighborhood-cat' ), __( 'Review', 'neighborhood-cat' ) . $badge, NCAT_CAP, 'ncat-review', 'ncat_render_review' );
	add_submenu_page( 'ncat-review', __( 'All cats', 'neighborhood-cat' ), __( 'All cats', 'neighborhood-cat' ), NCAT_CAP, 'ncat-cats', 'ncat_render_cats' );
	add_submenu_page( 'ncat-review', __( 'Cat settings', 'neighborhood-cat' ), __( 'Settings', 'neighborhood-cat' ), NCAT_CAP, 'ncat-settings', 'ncat_render_settings' );
}
add_action( 'admin_menu', 'ncat_admin_menu' );

/**
 * @param string $page ncat-review|ncat-cats|ncat-settings.
 * @param array  $args Query args.
 * @return string
 */
function ncat_admin_url( $page, $args = array() ) {
	return add_query_arg( $args, admin_url( 'admin.php?page=' . $page ) );
}

/**
 * Back to a page with a notice.
 *
 * @param string $url  Where.
 * @param string $msg  Notice.
 * @param string $type success|error|warning.
 */
function ncat_back( $url, $msg, $type = 'success' ) {
	set_transient(
		'ncat_notice_' . get_current_user_id(),
		array(
			'msg'  => $msg,
			'type' => $type,
		),
		60
	);
	wp_safe_redirect( $url );
	exit;
}

function ncat_admin_notice() {
	$n = get_transient( 'ncat_notice_' . get_current_user_id() );
	if ( $n ) {
		delete_transient( 'ncat_notice_' . get_current_user_id() );
		printf( '<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>', esc_attr( $n['type'] ), wp_kses( $n['msg'], array( 'a' => array( 'href' => array() ) ) ) );
	}
}

/**
 * Check rights and nonce for a change.
 *
 * @param string $action Nonce action.
 */
function ncat_check( $action ) {
	if ( ! current_user_can( NCAT_CAP ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'neighborhood-cat' ), 403 );
	}
	check_admin_referer( $action );
}

/**
 * Small photo.
 *
 * @param int    $att  Attachment.
 * @param string $size Size.
 * @return string HTML.
 */
function ncat_thumb( $att, $size = 'thumbnail' ) {
	if ( ! $att ) {
		return '<span class="ncat-nophoto" aria-hidden="true"></span>';
	}
	$full = wp_get_attachment_image_url( $att, 'large' );
	return '<a href="' . esc_url( $full ) . '" target="_blank" rel="noopener">' . wp_get_attachment_image( $att, $size, false, array( 'class' => 'ncat-img' ) ) . '</a>';
}

/**
 * Description table rows for a cat or report.
 *
 * @param array $r Row.
 */
function ncat_facts( $r ) {
	$rows = array(
		__( 'Area', 'neighborhood-cat' )     => $r['area'],
		__( 'Colour', 'neighborhood-cat' )   => ncat_label( ncat_colors(), $r['color'] ),
		__( 'Pattern', 'neighborhood-cat' )  => ncat_label( ncat_patterns(), $r['pattern'] ),
		__( 'Markings', 'neighborhood-cat' ) => ncat_markings_text( $r['markings'] ),
		__( 'Sex', 'neighborhood-cat' )      => ncat_label( ncat_sexes(), $r['sex'] ),
		__( 'Ear tip', 'neighborhood-cat' )  => ncat_label( ncat_ear_tips(), $r['ear_tip'] ),
	);
	foreach ( $rows as $label => $value ) {
		if ( '' !== (string) $value ) {
			echo '<tr><th scope="row">' . esc_html( $label ) . '</th><td>' . esc_html( $value ) . '</td></tr>';
		}
	}
}

/* ----- Review ----- */

function ncat_render_review() {
	if ( ! current_user_can( NCAT_CAP ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to access this page.', 'neighborhood-cat' ), 403 );
	}
	ncat_admin_styles();
	echo '<div class="wrap ncat-admin">';
	$id = isset( $_GET['report'] ) ? absint( $_GET['report'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	if ( $id ) {
		ncat_render_report( $id );
	} else {
		ncat_render_report_list();
	}
	echo '</div>';
}

function ncat_render_report_list() {
	$status   = isset( $_GET['status'] ) ? sanitize_key( $_GET['status'] ) : 'new'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$statuses = ncat_report_statuses();
	if ( ! isset( $statuses[ $status ] ) ) {
		$status = 'new';
	}
	$reports = ncat_list_reports( $status );
	echo '<h1>' . esc_html__( 'Review reports', 'neighborhood-cat' ) . '</h1>';
	ncat_admin_notice();
	echo '<nav class="nav-tab-wrapper">';
	foreach ( $statuses as $k => $label ) {
		$n = 'new' === $k ? ncat_new_report_count() : 0;
		printf( '<a class="nav-tab%1$s" href="%2$s">%3$s%4$s</a>', $k === $status ? ' nav-tab-active' : '', esc_url( ncat_admin_url( 'ncat-review', array( 'status' => $k ) ) ), esc_html( $label ), $n ? ' <span class="count">(' . (int) $n . ')</span>' : '' );
	}
	echo '</nav>';
	if ( ! $reports ) {
		echo '<p>' . esc_html( 'new' === $status ? __( 'No reports waiting. Nice work!', 'neighborhood-cat' ) : __( 'None.', 'neighborhood-cat' ) ) . '</p>';
		ncat_render_form_tip();
		return;
	}
	?>
	<table class="widefat striped ncat-table">
		<thead><tr>
			<th class="ncat-col-photo"></th>
			<th><?php esc_html_e( 'Cat', 'neighborhood-cat' ); ?></th>
			<th><?php esc_html_e( 'Area', 'neighborhood-cat' ); ?></th>
			<th><?php esc_html_e( 'Seen', 'neighborhood-cat' ); ?></th>
			<th><?php esc_html_e( 'From', 'neighborhood-cat' ); ?></th>
			<th><?php echo esc_html( 'linked' === $status ? __( 'Linked to', 'neighborhood-cat' ) : ( 'rejected' === $status ? __( 'Why', 'neighborhood-cat' ) : __( 'Sent', 'neighborhood-cat' ) ) ); ?></th>
		</tr></thead>
		<tbody>
		<?php foreach ( $reports as $r ) : ?>
			<?php
			$photos = ncat_photos( 'report', (int) $r['id'] );
			$url    = ncat_admin_url( 'ncat-review', array( 'report' => (int) $r['id'] ) );
			?>
			<tr>
				<td><?php echo ncat_thumb( $photos ? (int) $photos[0]['attachment_id'] : 0 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td>
				<td>
					<a class="row-title" href="<?php echo esc_url( $url ); ?>"><?php echo esc_html( '' !== $r['name'] ? $r['name'] : ncat_describe( $r ) ); ?></a>
					<?php if ( $r['urgent'] ) : ?><span class="ncat-badge ncat-urgent"><?php esc_html_e( 'Needs help', 'neighborhood-cat' ); ?></span><?php endif; ?>
					<?php if ( '' !== $r['name'] ) : ?><br><span class="ncat-muted"><?php echo esc_html( ncat_describe( $r ) ); ?></span><?php endif; ?>
					<?php if ( $r['suggested_cat_id'] && 'new' === $r['status'] ) : ?><br><span class="ncat-muted"><?php esc_html_e( 'Neighbor picked a known cat', 'neighborhood-cat' ); ?></span><?php endif; ?>
				</td>
				<td><?php echo esc_html( $r['area'] ); ?></td>
				<td><?php echo esc_html( $r['seen_on'] ? wp_date( 'M j, Y', strtotime( $r['seen_on'] ) ) : '' ); ?></td>
				<td><?php echo esc_html( ncat_reporter_name( $r ) ); ?></td>
				<td>
					<?php
					if ( 'linked' === $status && $r['cat_id'] ) {
						$c = ncat_get_cat( (int) $r['cat_id'] );
						echo $c ? '<a href="' . esc_url( ncat_admin_url( 'ncat-cats', array( 'cat' => (int) $c['id'] ) ) ) . '">' . esc_html( ncat_cat_name( $c ) ) . '</a>' : '';
					} elseif ( 'rejected' === $status ) {
						echo esc_html( $r['review_note'] );
					} else {
						echo esc_html( mysql2date( 'M j, g:i a', $r['created_at'] ) );
					}
					?>
				</td>
			</tr>
		<?php endforeach; ?>
		</tbody>
	</table>
	<?php
}

/** Where the public form goes. */
function ncat_render_form_tip() {
	echo '<p class="ncat-muted">' . wp_kses_post( __( 'Neighbors send reports with the form: put the shortcode <code>[ncat_report_form]</code> on a page.', 'neighborhood-cat' ) ) . '</p>';
}

/**
 * One report.
 *
 * @param int $id Report.
 */
function ncat_render_report( $id ) {
	$r = ncat_get_report( $id );
	echo '<p><a href="' . esc_url( ncat_admin_url( 'ncat-review' ) ) . '">' . esc_html__( '← Reports', 'neighborhood-cat' ) . '</a></p>';
	if ( ! $r ) {
		echo '<div class="notice notice-error"><p>' . esc_html__( 'Report not found.', 'neighborhood-cat' ) . '</p></div>';
		return;
	}
	$photos   = ncat_photos( 'report', $id );
	$statuses = ncat_report_statuses();
	/* translators: %d: report ID */
	echo '<h1>' . esc_html( sprintf( __( 'Report #%d', 'neighborhood-cat' ), $id ) ) . ' <span class="ncat-badge ncat-st-' . esc_attr( $r['status'] ) . '">' . esc_html( ncat_label( $statuses, $r['status'] ) ) . '</span></h1>';
	ncat_admin_notice();
	?>
	<div class="ncat-cols">
		<div class="ncat-card">
			<?php if ( $r['urgent'] ) : ?>
				<p class="ncat-alert"><?php esc_html_e( 'Marked as needing help: injured, sick, or has kittens.', 'neighborhood-cat' ); ?></p>
			<?php endif; ?>
			<h2><?php echo esc_html( '' !== $r['name'] ? $r['name'] : ncat_describe( $r ) ); ?></h2>
			<div class="ncat-photos">
				<?php
				foreach ( $photos as $p ) {
					echo '<figure class="ncat-fig">' . ncat_thumb( (int) $p['attachment_id'], 'medium' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
					$cap = array();
					if ( $p['taken_at'] ) {
						/* translators: %s: date and time */
						$cap[] = esc_html( sprintf( __( 'Taken %s', 'neighborhood-cat' ), mysql2date( 'M j, g:i a', $p['taken_at'] ) ) );
					}
					if ( null !== $p['lat'] ) {
						$cap[] = '<a href="' . esc_url( ncat_map_url( $p['lat'], $p['lng'] ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'Photo GPS', 'neighborhood-cat' ) . '</a>';
					}
					if ( ! (int) $p['is_clean'] ) {
						$cap[] = '<span class="ncat-warn">' . esc_html__( 'Camera data not removed: keep private', 'neighborhood-cat' ) . '</span>';
					}
					echo $cap ? '<figcaption>' . implode( ' · ', $cap ) . '</figcaption>' : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
					echo '</figure>';
				}
				if ( ! $photos ) {
					echo '<p class="ncat-muted">' . esc_html__( 'No photos came through.', 'neighborhood-cat' ) . '</p>';
				}
				?>
			</div>
			<table class="ncat-facts">
				<tr><th scope="row"><?php esc_html_e( 'Seen', 'neighborhood-cat' ); ?></th><td><?php echo esc_html( $r['seen_on'] ? wp_date( 'l, M j, Y', strtotime( $r['seen_on'] ) ) : '' ); ?></td></tr>
				<?php if ( '' !== $r['address'] ) : ?>
					<tr><th scope="row"><?php esc_html_e( 'Address', 'neighborhood-cat' ); ?></th><td><?php echo esc_html( $r['address'] ); ?>
						· <a href="<?php echo esc_url( 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode( $r['address'] . ', Houston, TX' ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Map', 'neighborhood-cat' ); ?></a></td></tr>
				<?php endif; ?>
				<?php $pt = ncat_report_point( $r ); ?>
				<?php if ( $pt ) : ?>
					<tr><th scope="row"><?php esc_html_e( 'Location', 'neighborhood-cat' ); ?></th><td>
						<a href="<?php echo esc_url( ncat_map_url( $pt['lat'], $pt['lng'] ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Map', 'neighborhood-cat' ); ?></a>
						<span class="ncat-muted">
						<?php
						if ( 'device' === $pt['source'] ) {
							/* translators: %s: accuracy in metres */
							echo esc_html( null !== $pt['accuracy'] ? sprintf( __( 'from their phone, within about %s m', 'neighborhood-cat' ), number_format_i18n( $pt['accuracy'] ) ) : __( 'from their phone', 'neighborhood-cat' ) );
						} else {
							esc_html_e( 'from the photo\'s GPS', 'neighborhood-cat' );
						}
						?>
						</span></td></tr>
				<?php endif; ?>
				<?php ncat_facts( $r ); ?>
				<?php if ( '' !== trim( (string) $r['comments'] ) ) : ?>
					<tr><th scope="row"><?php esc_html_e( 'Comments', 'neighborhood-cat' ); ?></th><td><?php echo nl2br( esc_html( $r['comments'] ) ); ?></td></tr>
				<?php endif; ?>
				<tr><th scope="row"><?php esc_html_e( 'From', 'neighborhood-cat' ); ?></th><td><?php echo esc_html( ncat_reporter_name( $r ) ); ?><br>
					<?php if ( '' !== $r['email'] ) : ?><a href="mailto:<?php echo esc_attr( $r['email'] ); ?>"><?php echo esc_html( $r['email'] ); ?></a><?php else : ?><span class="ncat-muted"><?php esc_html_e( 'No email given', 'neighborhood-cat' ); ?></span><?php endif; ?><?php echo $r['phone'] ? ' · ' . esc_html( $r['phone'] ) : ''; ?></td></tr>
				<tr><th scope="row"><?php esc_html_e( 'Sent', 'neighborhood-cat' ); ?></th><td><?php echo esc_html( mysql2date( 'M j, Y g:i a', $r['created_at'] ) ); ?></td></tr>
				<?php if ( $r['reviewed_at'] ) : ?>
					<?php $who = get_userdata( (int) $r['reviewed_by'] ); ?>
					<tr><th scope="row"><?php esc_html_e( 'Reviewed', 'neighborhood-cat' ); ?></th><td><?php echo esc_html( mysql2date( 'M j, Y g:i a', $r['reviewed_at'] ) . ( $who ? ' · ' . $who->display_name : '' ) . ( '' !== $r['review_note'] ? ' · ' . $r['review_note'] : '' ) ); ?></td></tr>
				<?php endif; ?>
			</table>
		</div>

		<div class="ncat-card">
			<?php if ( 'new' !== $r['status'] ) : ?>
				<?php if ( 'linked' === $r['status'] && $r['cat_id'] && ( $c = ncat_get_cat( (int) $r['cat_id'] ) ) ) : // phpcs:ignore Generic.CodeAnalysis.AssignmentInCondition.Found ?>
					<h2><?php esc_html_e( 'Linked to', 'neighborhood-cat' ); ?></h2>
					<?php ncat_cat_choice( $c, null, false ); ?>
				<?php endif; ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="ncat_unlink">
					<input type="hidden" name="report" value="<?php echo (int) $id; ?>">
					<?php wp_nonce_field( 'ncat_report_' . $id ); ?>
					<p><button class="button"><?php esc_html_e( 'Send back to review', 'neighborhood-cat' ); ?></button></p>
				</form>
			<?php else : ?>
				<h2><?php esc_html_e( 'Which cat is this?', 'neighborhood-cat' ); ?></h2>
				<?php
				$suggest = ncat_suggest_cats( $r );
				$picked  = $r['suggested_cat_id'] ? ncat_get_cat( (int) $r['suggested_cat_id'] ) : null;
				if ( $picked ) {
					echo '<p><strong>' . esc_html__( 'The neighbor picked:', 'neighborhood-cat' ) . '</strong></p>';
					ncat_cat_choice( $picked, $id );
					$suggest = array_filter(
						$suggest,
						function ( $c ) use ( $picked ) {
							return (int) $c['id'] !== (int) $picked['id'];
						}
					);
				}
				if ( $suggest ) {
					echo '<p><strong>' . esc_html__( 'Cats that look similar:', 'neighborhood-cat' ) . '</strong></p>';
					foreach ( $suggest as $c ) {
						ncat_cat_choice( $c, $id );
					}
				} elseif ( ! $picked ) {
					echo '<p class="ncat-muted">' . esc_html__( 'No known cats look like this one.', 'neighborhood-cat' ) . '</p>';
				}
				$all = ncat_list_cats();
				?>
				<?php if ( $all ) : ?>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="ncat-inline">
						<input type="hidden" name="action" value="ncat_link">
						<input type="hidden" name="report" value="<?php echo (int) $id; ?>">
						<?php wp_nonce_field( 'ncat_report_' . $id ); ?>
						<label for="ncat-any"><?php esc_html_e( 'Another cat:', 'neighborhood-cat' ); ?></label>
						<select id="ncat-any" name="cat" required>
							<option value=""><?php esc_html_e( 'Choose…', 'neighborhood-cat' ); ?></option>
							<?php foreach ( $all as $c ) : ?>
								<option value="<?php echo (int) $c['id']; ?>"><?php echo esc_html( ncat_cat_name( $c ) . ' – ' . ncat_describe( $c ) . ( $c['area'] ? ' (' . $c['area'] . ')' : '' ) ); ?></option>
							<?php endforeach; ?>
						</select>
						<button class="button"><?php esc_html_e( 'Link', 'neighborhood-cat' ); ?></button>
					</form>
				<?php endif; ?>
				<hr>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="ncat_new_cat">
					<input type="hidden" name="report" value="<?php echo (int) $id; ?>">
					<?php wp_nonce_field( 'ncat_report_' . $id ); ?>
					<p><button class="button button-primary"><?php esc_html_e( 'It\'s a new cat: add it', 'neighborhood-cat' ); ?></button>
					<span class="ncat-muted"><?php esc_html_e( 'Makes a cat record from this report.', 'neighborhood-cat' ); ?></span></p>
				</form>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="ncat-inline">
					<input type="hidden" name="action" value="ncat_reject">
					<input type="hidden" name="report" value="<?php echo (int) $id; ?>">
					<?php wp_nonce_field( 'ncat_report_' . $id ); ?>
					<label for="ncat-why"><?php esc_html_e( 'Or reject it:', 'neighborhood-cat' ); ?></label>
					<input type="text" id="ncat-why" name="note" maxlength="255" placeholder="<?php esc_attr_e( 'Why (spam, not a cat, sent twice...)', 'neighborhood-cat' ); ?>">
					<button class="button"><?php esc_html_e( 'Reject', 'neighborhood-cat' ); ?></button>
				</form>
			<?php endif; ?>
		</div>
	</div>
	<?php
}

/**
 * A cat to choose, with a Link button.
 *
 * @param array    $c         Cat (from ncat_list_cats(), or a row).
 * @param int|null $report_id Report to link, null for no button.
 * @param bool     $button    Show the button.
 */
function ncat_cat_choice( $c, $report_id, $button = true ) {
	?>
	<div class="ncat-choice-cat">
		<?php echo ncat_thumb( ncat_cat_photo_id( $c ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
		<div>
			<a href="<?php echo esc_url( ncat_admin_url( 'ncat-cats', array( 'cat' => (int) $c['id'] ) ) ); ?>"><strong><?php echo esc_html( ncat_cat_name( $c ) ); ?></strong></a>
			<span class="ncat-muted">#<?php echo (int) $c['id']; ?></span><br>
			<?php echo esc_html( ncat_describe( $c ) ); ?><?php echo $c['area'] ? ' · ' . esc_html( $c['area'] ) : ''; ?>
			<?php if ( ! empty( $c['last_seen'] ) ) : ?>
				<br><span class="ncat-muted">
				<?php
				/* translators: 1: date, 2: number of reports */
				echo esc_html( sprintf( _n( 'Last seen %1$s · %2$d report', 'Last seen %1$s · %2$d reports', (int) $c['reports'], 'neighborhood-cat' ), wp_date( 'M j, Y', strtotime( $c['last_seen'] ) ), (int) $c['reports'] ) );
				?>
				</span>
			<?php endif; ?>
			<?php if ( ! empty( $c['why'] ) ) : ?>
				<br><span class="ncat-muted"><?php echo esc_html( __( 'Matches:', 'neighborhood-cat' ) . ' ' . implode( ', ', $c['why'] ) ); ?></span>
			<?php endif; ?>
		</div>
		<?php if ( $button && $report_id ) : ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="ncat_link">
				<input type="hidden" name="report" value="<?php echo (int) $report_id; ?>">
				<input type="hidden" name="cat" value="<?php echo (int) $c['id']; ?>">
				<?php wp_nonce_field( 'ncat_report_' . $report_id ); ?>
				<button class="button"><?php esc_html_e( 'This cat', 'neighborhood-cat' ); ?></button>
			</form>
		<?php endif; ?>
	</div>
	<?php
}

/** After a review action: the next new report, or the list. */
function ncat_next_report_url() {
	$next = ncat_list_reports( 'new' );
	return $next ? ncat_admin_url( 'ncat-review', array( 'report' => (int) $next[0]['id'] ) ) : ncat_admin_url( 'ncat-review' );
}

function ncat_handle_link() {
	$id = isset( $_POST['report'] ) ? absint( $_POST['report'] ) : 0;
	ncat_check( 'ncat_report_' . $id );
	$cat = isset( $_POST['cat'] ) ? absint( $_POST['cat'] ) : 0;
	if ( ! ncat_link_report( $id, $cat ) ) {
		ncat_back( ncat_admin_url( 'ncat-review', array( 'report' => $id ) ), __( 'Could not link the report.', 'neighborhood-cat' ), 'error' );
	}
	$r = ncat_get_report( $id );
	$c = ncat_get_cat( (int) $r['cat_id'] );
	/* translators: 1: report ID, 2: link to the cat */
	ncat_back( ncat_next_report_url(), sprintf( __( 'Report #%1$d linked to %2$s.', 'neighborhood-cat' ), $id, '<a href="' . esc_url( ncat_admin_url( 'ncat-cats', array( 'cat' => (int) $c['id'] ) ) ) . '">' . esc_html( ncat_cat_name( $c ) ) . '</a>' ) );
}
add_action( 'admin_post_ncat_link', 'ncat_handle_link' );

function ncat_handle_new_cat() {
	$id = isset( $_POST['report'] ) ? absint( $_POST['report'] ) : 0;
	ncat_check( 'ncat_report_' . $id );
	$cat = ncat_report_new_cat( $id );
	if ( ! $cat ) {
		ncat_back( ncat_admin_url( 'ncat-review' ), __( 'Report not found.', 'neighborhood-cat' ), 'error' );
	}
	$c = ncat_get_cat( $cat );
	/* translators: 1: link to the new cat */
	ncat_back( ncat_next_report_url(), sprintf( __( 'Added %1$s. Give it a name and check the details when you have a moment.', 'neighborhood-cat' ), '<a href="' . esc_url( ncat_admin_url( 'ncat-cats', array( 'cat' => $cat ) ) ) . '">' . esc_html( ncat_cat_name( $c ) ) . '</a>' ) );
}
add_action( 'admin_post_ncat_new_cat', 'ncat_handle_new_cat' );

function ncat_handle_reject() {
	$id = isset( $_POST['report'] ) ? absint( $_POST['report'] ) : 0;
	ncat_check( 'ncat_report_' . $id );
	ncat_reject_report( $id, isset( $_POST['note'] ) ? wp_unslash( $_POST['note'] ) : '' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized there.
	/* translators: %d: report ID */
	ncat_back( ncat_next_report_url(), sprintf( __( 'Report #%d rejected.', 'neighborhood-cat' ), $id ) );
}
add_action( 'admin_post_ncat_reject', 'ncat_handle_reject' );

function ncat_handle_unlink() {
	$id = isset( $_POST['report'] ) ? absint( $_POST['report'] ) : 0;
	ncat_check( 'ncat_report_' . $id );
	ncat_unlink_report( $id );
	ncat_back( ncat_admin_url( 'ncat-review', array( 'report' => $id ) ), __( 'Back in the review queue.', 'neighborhood-cat' ) );
}
add_action( 'admin_post_ncat_unlink', 'ncat_handle_unlink' );

/* ----- Cats ----- */

function ncat_render_cats() {
	if ( ! current_user_can( NCAT_CAP ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to access this page.', 'neighborhood-cat' ), 403 );
	}
	ncat_admin_styles();
	echo '<div class="wrap ncat-admin">';
	$id = isset( $_GET['cat'] ) ? absint( $_GET['cat'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	if ( $id || ( isset( $_GET['cat'] ) && 'new' === $_GET['cat'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		ncat_render_cat( $id );
	} else {
		ncat_render_cat_list();
	}
	echo '</div>';
}

function ncat_render_cat_list() {
	// phpcs:disable WordPress.Security.NonceVerification.Recommended
	$f = array(
		'status' => isset( $_GET['status'] ) ? sanitize_key( $_GET['status'] ) : '',
		'area'   => isset( $_GET['area'] ) ? sanitize_text_field( wp_unslash( $_GET['area'] ) ) : '',
		's'      => isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '',
		'unfixed' => ! empty( $_GET['unfixed'] ),
	);
	// phpcs:enable
	$cats     = ncat_list_cats( $f );
	$statuses = ncat_statuses();
	unset( $statuses['merged'] );
	echo '<h1 class="wp-heading-inline">' . esc_html__( 'All cats', 'neighborhood-cat' ) . '</h1>';
	echo '<a class="page-title-action" href="' . esc_url( ncat_admin_url( 'ncat-cats', array( 'cat' => 'new' ) ) ) . '">' . esc_html__( 'Add cat', 'neighborhood-cat' ) . '</a>';
	echo '<hr class="wp-header-end">';
	ncat_admin_notice();
	?>
	<form method="get" class="ncat-filters">
		<input type="hidden" name="page" value="ncat-cats">
		<select name="status"><option value=""><?php esc_html_e( 'Any status', 'neighborhood-cat' ); ?></option>
			<?php foreach ( $statuses as $k => $label ) : ?><option value="<?php echo esc_attr( $k ); ?>"<?php selected( $f['status'], $k ); ?>><?php echo esc_html( $label ); ?></option><?php endforeach; ?>
		</select>
		<select name="area"><option value=""><?php esc_html_e( 'Any area', 'neighborhood-cat' ); ?></option>
			<?php foreach ( ncat_areas() as $a ) : ?><option<?php selected( $f['area'], $a ); ?>><?php echo esc_html( $a ); ?></option><?php endforeach; ?>
		</select>
		<label><input type="checkbox" name="unfixed" value="1"<?php checked( $f['unfixed'] ); ?>> <?php esc_html_e( 'Not fixed', 'neighborhood-cat' ); ?></label>
		<input type="search" name="s" value="<?php echo esc_attr( $f['s'] ); ?>" placeholder="<?php esc_attr_e( 'Name or #', 'neighborhood-cat' ); ?>">
		<button class="button"><?php esc_html_e( 'Filter', 'neighborhood-cat' ); ?></button>
		<span class="ncat-muted">
			<?php
			/* translators: %d: number of cats */
			echo esc_html( sprintf( _n( '%d cat', '%d cats', count( $cats ), 'neighborhood-cat' ), count( $cats ) ) );
			?>
		</span>
	</form>
	<?php if ( ! $cats ) : ?>
		<p><?php esc_html_e( 'No cats yet. They are added from reports under Review, or with Add cat.', 'neighborhood-cat' ); ?></p>
		<?php return; ?>
	<?php endif; ?>
	<table class="widefat striped ncat-table">
		<thead><tr>
			<th class="ncat-col-photo"></th>
			<th><?php esc_html_e( 'Cat', 'neighborhood-cat' ); ?></th>
			<th><?php esc_html_e( 'Area', 'neighborhood-cat' ); ?></th>
			<th><?php esc_html_e( 'Status', 'neighborhood-cat' ); ?></th>
			<th><?php esc_html_e( 'Fixed', 'neighborhood-cat' ); ?></th>
			<th><?php esc_html_e( 'Last seen', 'neighborhood-cat' ); ?></th>
			<th class="num"><?php esc_html_e( 'Reports', 'neighborhood-cat' ); ?></th>
		</tr></thead>
		<tbody>
		<?php foreach ( $cats as $c ) : ?>
			<tr>
				<td><?php echo ncat_thumb( ncat_cat_photo_id( $c ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td>
				<td><a class="row-title" href="<?php echo esc_url( ncat_admin_url( 'ncat-cats', array( 'cat' => (int) $c['id'] ) ) ); ?>"><?php echo esc_html( ncat_cat_name( $c ) ); ?></a>
					<?php if ( ! (int) $c['is_public'] ) : ?><span class="ncat-badge"><?php esc_html_e( 'Hidden', 'neighborhood-cat' ); ?></span><?php endif; ?>
					<br><span class="ncat-muted"><?php echo esc_html( ncat_describe( $c ) ); ?></span></td>
				<td><?php echo esc_html( $c['area'] ); ?></td>
				<td><span class="ncat-badge ncat-st-<?php echo esc_attr( $c['status'] ); ?>"><?php echo esc_html( ncat_label( ncat_statuses(), $c['status'] ) ); ?></span></td>
				<td><?php echo (int) $c['fixed'] ? '✓' : '<span class="ncat-warn">' . esc_html__( 'No', 'neighborhood-cat' ) . '</span>'; ?></td>
				<td><?php echo esc_html( $c['last_seen'] ? wp_date( 'M j, Y', strtotime( $c['last_seen'] ) ) : '—' ); ?></td>
				<td class="num"><?php echo (int) $c['reports']; ?></td>
			</tr>
		<?php endforeach; ?>
		</tbody>
	</table>
	<?php
}

/**
 * One cat (or a new one).
 *
 * @param int $id Cat, 0 for new.
 */
function ncat_render_cat( $id ) {
	$is_new = isset( $_GET['cat'] ) && 'new' === $_GET['cat']; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$c      = $is_new ? null : ncat_get_cat( $id );
	echo '<p><a href="' . esc_url( ncat_admin_url( 'ncat-cats' ) ) . '">' . esc_html__( '← All cats', 'neighborhood-cat' ) . '</a></p>';
	if ( ! $is_new && ! $c ) {
		echo '<div class="notice notice-error"><p>' . esc_html__( 'Cat not found.', 'neighborhood-cat' ) . '</p></div>';
		return;
	}
	if ( $c && 'merged' === $c['status'] ) {
		$into = ncat_get_cat( (int) $c['merged_into'] );
		/* translators: %s: link to the other cat */
		echo '<div class="notice notice-info"><p>' . wp_kses_post( sprintf( __( 'This cat was merged into %s.', 'neighborhood-cat' ), $into ? '<a href="' . esc_url( ncat_admin_url( 'ncat-cats', array( 'cat' => (int) $into['id'] ) ) ) . '">' . esc_html( ncat_cat_name( $into ) ) . '</a>' : '#' . (int) $c['merged_into'] ) ) . '</p></div>';
		return;
	}
	$c = $c ? $c : array(
		'id'          => 0,
		'name'        => '',
		'status'      => 'outdoor',
		'sex'         => 'unknown',
		'ear_tip'     => 'unknown',
		'color'       => '',
		'pattern'     => '',
		'markings'    => '',
		'area'        => '',
		'description' => '',
		'notes'       => '',
		'photo_id'    => null,
		'is_public'   => 1,
		'microchip'   => '',
		'born_on'     => null,
	);
	$photos   = $c['id'] ? ncat_photos( 'cat', (int) $c['id'] ) : array();
	$main     = $c['id'] ? ncat_cat_photo_id( $c ) : 0;
	$marks    = array_filter( explode( ',', $c['markings'] ) );
	$statuses = ncat_statuses();
	unset( $statuses['merged'] );
	echo '<h1 class="wp-heading-inline">' . esc_html( $c['id'] ? ncat_cat_name( $c ) : __( 'Add cat', 'neighborhood-cat' ) ) . ( $c['id'] ? ' <span class="ncat-muted">#' . (int) $c['id'] . '</span>' : '' ) . '</h1>';
	if ( $c['id'] && (int) $c['is_public'] && ncat_cat_url( (int) $c['id'] ) ) {
		echo ' <a class="page-title-action" href="' . esc_url( ncat_cat_url( (int) $c['id'] ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'View on site', 'neighborhood-cat' ) . '</a>';
	}
	echo '<hr class="wp-header-end">';
	ncat_admin_notice();
	?>
	<div class="ncat-cols">
		<div class="ncat-card">
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="ncat_save_cat">
				<input type="hidden" name="cat" value="<?php echo (int) $c['id']; ?>">
				<?php wp_nonce_field( 'ncat_cat_' . (int) $c['id'] ); ?>
				<table class="form-table" role="presentation">
					<tr><th scope="row"><label for="ncat-name"><?php esc_html_e( 'Name', 'neighborhood-cat' ); ?></label></th>
						<td><input type="text" id="ncat-name" name="name" class="regular-text" maxlength="100" value="<?php echo esc_attr( $c['name'] ); ?>"></td></tr>
					<tr><th scope="row"><label for="ncat-status"><?php esc_html_e( 'Status', 'neighborhood-cat' ); ?></label></th>
						<td><select id="ncat-status" name="status"><?php foreach ( $statuses as $k => $label ) : ?><option value="<?php echo esc_attr( $k ); ?>"<?php selected( $c['status'], $k ); ?>><?php echo esc_html( $label ); ?></option><?php endforeach; ?></select></td></tr>
					<tr><th scope="row"><label for="ncat-area"><?php esc_html_e( 'Area', 'neighborhood-cat' ); ?></label></th>
						<td><select id="ncat-area" name="area"><option value=""><?php esc_html_e( '—', 'neighborhood-cat' ); ?></option><?php foreach ( ncat_areas() as $a ) : ?><option<?php selected( $c['area'], $a ); ?>><?php echo esc_html( $a ); ?></option><?php endforeach; ?></select></td></tr>
					<tr><th scope="row"><label for="ncat-color"><?php esc_html_e( 'Colour', 'neighborhood-cat' ); ?></label></th>
						<td><select id="ncat-color" name="color"><option value=""><?php esc_html_e( '—', 'neighborhood-cat' ); ?></option><?php foreach ( ncat_colors() as $k => $label ) : ?><option value="<?php echo esc_attr( $k ); ?>"<?php selected( $c['color'], $k ); ?>><?php echo esc_html( $label ); ?></option><?php endforeach; ?></select>
						<select name="pattern" aria-label="<?php esc_attr_e( 'Pattern', 'neighborhood-cat' ); ?>"><option value=""><?php esc_html_e( '— pattern —', 'neighborhood-cat' ); ?></option><?php foreach ( ncat_patterns() as $k => $label ) : ?><option value="<?php echo esc_attr( $k ); ?>"<?php selected( $c['pattern'], $k ); ?>><?php echo esc_html( $label ); ?></option><?php endforeach; ?></select></td></tr>
					<tr><th scope="row"><?php esc_html_e( 'White markings', 'neighborhood-cat' ); ?></th>
						<td><?php foreach ( ncat_markings() as $k => $label ) : ?><label class="ncat-check"><input type="checkbox" name="markings[]" value="<?php echo esc_attr( $k ); ?>"<?php checked( in_array( $k, $marks, true ) ); ?>> <?php echo esc_html( $label ); ?></label><?php endforeach; ?></td></tr>
					<tr><th scope="row"><?php esc_html_e( 'Sex', 'neighborhood-cat' ); ?></th>
						<td><?php foreach ( ncat_sexes() as $k => $label ) : ?><label class="ncat-check"><input type="radio" name="sex" value="<?php echo esc_attr( $k ); ?>"<?php checked( $c['sex'], $k ); ?>> <?php echo esc_html( $label ); ?></label><?php endforeach; ?></td></tr>
					<tr><th scope="row"><?php esc_html_e( 'Ear tip', 'neighborhood-cat' ); ?></th>
						<td><?php foreach ( ncat_ear_tips() as $k => $label ) : ?><label class="ncat-check"><input type="radio" name="ear_tip" value="<?php echo esc_attr( $k ); ?>"<?php checked( $c['ear_tip'], $k ); ?>> <?php echo esc_html( $label ); ?></label><?php endforeach; ?></td></tr>
					<tr><th scope="row"><label for="ncat-chip"><?php esc_html_e( 'Microchip', 'neighborhood-cat' ); ?></label></th>
						<td><input type="text" id="ncat-chip" name="microchip" class="regular-text code" maxlength="30" value="<?php echo esc_attr( (string) ( $c['microchip'] ?? '' ) ); ?>"></td></tr>
					<tr><th scope="row"><label for="ncat-born"><?php esc_html_e( 'Born (about)', 'neighborhood-cat' ); ?></label></th>
						<td><input type="date" id="ncat-born" name="born_on" value="<?php echo esc_attr( (string) ( $c['born_on'] ?? '' ) ); ?>" max="<?php echo esc_attr( wp_date( 'Y-m-d' ) ); ?>">
						<?php if ( ! empty( $c['born_on'] ) ) : ?><span class="ncat-muted"><?php echo esc_html( ncat_age_text( $c['born_on'] ) ); ?></span><?php endif; ?>
						<p class="description"><?php esc_html_e( 'A guess is fine (the vet\'s estimate). Used for age on adoption pages.', 'neighborhood-cat' ); ?></p></td></tr>
					<tr><th scope="row"><label for="ncat-desc"><?php esc_html_e( 'Description', 'neighborhood-cat' ); ?></label></th>
						<td><textarea id="ncat-desc" name="description" rows="4" class="large-text"><?php echo esc_textarea( (string) $c['description'] ); ?></textarea>
						<p class="description"><?php esc_html_e( 'Shown to visitors: personality, how to recognise it.', 'neighborhood-cat' ); ?></p></td></tr>
					<tr><th scope="row"><label for="ncat-notes"><?php esc_html_e( 'Private notes', 'neighborhood-cat' ); ?></label></th>
						<td><textarea id="ncat-notes" name="notes" rows="4" class="large-text"><?php echo esc_textarea( (string) $c['notes'] ); ?></textarea>
						<p class="description"><?php esc_html_e( 'Cat Admins only: feeding spots, vet details, who to call.', 'neighborhood-cat' ); ?></p></td></tr>
					<tr><th scope="row"><?php esc_html_e( 'Public', 'neighborhood-cat' ); ?></th>
						<td><label><input type="checkbox" name="is_public" value="1"<?php checked( (int) $c['is_public'] ); ?>> <?php esc_html_e( 'Show this cat to visitors', 'neighborhood-cat' ); ?></label></td></tr>
					<?php if ( $photos ) : ?>
						<tr><th scope="row"><?php esc_html_e( 'Main photo', 'neighborhood-cat' ); ?></th>
							<td class="ncat-pick-photo">
								<?php foreach ( $photos as $p ) : ?>
									<label><input type="radio" name="photo_id" value="<?php echo (int) $p['attachment_id']; ?>"<?php checked( $main, (int) $p['attachment_id'] ); ?>> <?php echo wp_get_attachment_image( (int) $p['attachment_id'], 'thumbnail' ); ?></label>
								<?php endforeach; ?>
							</td></tr>
					<?php endif; ?>
				</table>
				<?php submit_button( $c['id'] ? __( 'Save cat', 'neighborhood-cat' ) : __( 'Add cat', 'neighborhood-cat' ) ); ?>
			</form>
		</div>

		<?php if ( $c['id'] ) : ?>
			<div class="ncat-side">
			<?php ncat_render_care_card( $c ); // admin/tnr.php. ?>
			<div class="ncat-card">
				<h2><?php esc_html_e( 'Reports', 'neighborhood-cat' ); ?></h2>
				<?php $reports = ncat_list_reports( 'linked', (int) $c['id'] ); ?>
				<?php if ( ! $reports ) : ?>
					<p class="ncat-muted"><?php esc_html_e( 'No reports linked yet.', 'neighborhood-cat' ); ?></p>
				<?php else : ?>
					<ul class="ncat-report-list">
						<?php foreach ( $reports as $r ) : ?>
							<?php $rp = ncat_photos( 'report', (int) $r['id'] ); ?>
							<li><?php echo ncat_thumb( $rp ? (int) $rp[0]['attachment_id'] : 0 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
								<div><a href="<?php echo esc_url( ncat_admin_url( 'ncat-review', array( 'report' => (int) $r['id'] ) ) ); ?>"><?php echo esc_html( wp_date( 'M j, Y', strtotime( $r['seen_on'] ) ) . ' · ' . $r['area'] . ( '' !== $r['address'] ? ' · ' . $r['address'] : '' ) ); ?></a>
									<?php if ( $r['urgent'] ) : ?><span class="ncat-badge ncat-urgent"><?php esc_html_e( 'Needs help', 'neighborhood-cat' ); ?></span><?php endif; ?>
									<br><span class="ncat-muted"><?php echo esc_html( ncat_reporter_name( $r ) ); ?><?php echo '' !== trim( (string) $r['comments'] ) ? ' · ' . esc_html( wp_trim_words( $r['comments'], 16 ) ) : ''; ?></span></div></li>
						<?php endforeach; ?>
					</ul>
				<?php endif; ?>

				<h2><?php esc_html_e( 'Merge', 'neighborhood-cat' ); ?></h2>
				<p class="ncat-muted"><?php esc_html_e( 'Two records for the same cat? Merge the other one into this one: its reports, photos and care history move here.', 'neighborhood-cat' ); ?></p>
				<?php $look = ncat_suggest_cats( $c, 4, (int) $c['id'] ); ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="ncat-inline" onsubmit="return confirm(<?php echo esc_attr( wp_json_encode( __( 'Merge that cat into this one? Its reports and photos move here.', 'neighborhood-cat' ) ) ); ?>);">
					<input type="hidden" name="action" value="ncat_merge">
					<input type="hidden" name="cat" value="<?php echo (int) $c['id']; ?>">
					<?php wp_nonce_field( 'ncat_cat_' . (int) $c['id'] ); ?>
					<select name="from" required>
						<option value=""><?php esc_html_e( 'Choose a cat…', 'neighborhood-cat' ); ?></option>
						<?php if ( $look ) : ?>
							<optgroup label="<?php esc_attr_e( 'Look similar', 'neighborhood-cat' ); ?>">
								<?php foreach ( $look as $o ) : ?><option value="<?php echo (int) $o['id']; ?>"><?php echo esc_html( ncat_cat_name( $o ) . ' – ' . ncat_describe( $o ) ); ?></option><?php endforeach; ?>
							</optgroup>
						<?php endif; ?>
						<optgroup label="<?php esc_attr_e( 'All cats', 'neighborhood-cat' ); ?>">
							<?php foreach ( ncat_list_cats() as $o ) : ?>
								<?php if ( (int) $o['id'] !== (int) $c['id'] ) : ?><option value="<?php echo (int) $o['id']; ?>"><?php echo esc_html( ncat_cat_name( $o ) . ' – ' . ncat_describe( $o ) ); ?></option><?php endif; ?>
							<?php endforeach; ?>
						</optgroup>
					</select>
					<button class="button"><?php esc_html_e( 'Merge into this cat', 'neighborhood-cat' ); ?></button>
				</form>
			</div>
			</div>
		<?php endif; ?>
	</div>
	<?php
}

function ncat_handle_save_cat() {
	$id = isset( $_POST['cat'] ) ? absint( $_POST['cat'] ) : 0;
	ncat_check( 'ncat_cat_' . $id );
	if ( $id && ! ncat_get_cat( $id ) ) {
		ncat_back( ncat_admin_url( 'ncat-cats' ), __( 'Cat not found.', 'neighborhood-cat' ), 'error' );
	}
	$in              = $_POST; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- cleaned in ncat_save_cat().
	$in['is_public'] = empty( $_POST['is_public'] ) ? 0 : 1;
	if ( ! isset( $in['markings'] ) ) {
		$in['markings'] = array();
	}
	$id = ncat_save_cat( $in, $id );
	ncat_back( ncat_admin_url( 'ncat-cats', array( 'cat' => $id ) ), __( 'Saved.', 'neighborhood-cat' ) );
}
add_action( 'admin_post_ncat_save_cat', 'ncat_handle_save_cat' );

function ncat_handle_merge() {
	$id = isset( $_POST['cat'] ) ? absint( $_POST['cat'] ) : 0;
	ncat_check( 'ncat_cat_' . $id );
	$from = isset( $_POST['from'] ) ? absint( $_POST['from'] ) : 0;
	$a    = ncat_get_cat( $from );
	if ( ! ncat_merge_cats( $from, $id ) ) {
		ncat_back( ncat_admin_url( 'ncat-cats', array( 'cat' => $id ) ), __( 'Could not merge those cats.', 'neighborhood-cat' ), 'error' );
	}
	/* translators: %s: cat name */
	ncat_back( ncat_admin_url( 'ncat-cats', array( 'cat' => $id ) ), sprintf( __( 'Merged %s into this cat.', 'neighborhood-cat' ), esc_html( ncat_cat_name( $a ) ) ) );
}
add_action( 'admin_post_ncat_merge', 'ncat_handle_merge' );

/* ----- Settings ----- */

function ncat_render_settings() {
	if ( ! current_user_can( NCAT_CAP ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to access this page.', 'neighborhood-cat' ), 403 );
	}
	echo '<div class="wrap"><h1>' . esc_html__( 'Cat settings', 'neighborhood-cat' ) . '</h1>';
	ncat_admin_notice();
	?>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="ncat_settings">
		<?php wp_nonce_field( 'ncat_settings' ); ?>
		<table class="form-table" role="presentation">
			<tr><th scope="row"><label for="ncat-areas"><?php esc_html_e( 'Areas', 'neighborhood-cat' ); ?></label></th>
				<td><textarea id="ncat-areas" name="areas" rows="12" class="large-text code"><?php echo esc_textarea( implode( "\n", ncat_areas() ) ); ?></textarea>
				<p class="description"><?php esc_html_e( 'One per line, in the order the form lists them. Renaming an area doesn\'t change cats and reports already saved with the old name.', 'neighborhood-cat' ); ?></p></td></tr>
			<?php
			$page_rows = array(
				'report' => array( __( 'Report form page', 'neighborhood-cat' ), 'ncat_report_form', __( 'Neighbors report cats here. New reports are emailed to the site admin address and every Cat Admin.', 'neighborhood-cat' ) ),
				'cats'   => array( __( 'Cat list page', 'neighborhood-cat' ), 'ncat_cats', __( 'Visitors browse the cats here; each cat\'s page is this page with ?ncat_cat= on the end.', 'neighborhood-cat' ) ),
			);
			foreach ( $page_rows as $which => $row ) :
				$chosen = (int) get_option( 'ncat_' . $which . '_page' );
				$found  = ncat_find_page( $row[1] );
				?>
				<tr><th scope="row"><label for="ncat-page-<?php echo esc_attr( $which ); ?>"><?php echo esc_html( $row[0] ); ?></label></th>
					<td><?php
					wp_dropdown_pages(
						array(
							'name'              => 'page_' . esc_attr( $which ),
							'id'                => 'ncat-page-' . esc_attr( $which ),
							'selected'          => $chosen,
							'show_option_none'  => $found ? sprintf( /* translators: %s: page title */ __( 'Automatic (%s)', 'neighborhood-cat' ), get_the_title( $found ) ) : __( 'Automatic (none found yet)', 'neighborhood-cat' ),
							'option_none_value' => 0,
						)
					);
					?>
					<p class="description"><?php echo esc_html( $row[2] ); ?> <?php /* translators: %s: shortcode */ echo wp_kses_post( sprintf( __( 'Put %s on the page.', 'neighborhood-cat' ), '<code>[' . $row[1] . ']</code>' ) ); ?>
					<?php if ( ncat_page_url( $which ) ) : ?><a href="<?php echo esc_url( ncat_page_url( $which ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'View', 'neighborhood-cat' ); ?></a><?php endif; ?></p></td></tr>
			<?php endforeach; ?>
			<tr><th scope="row"><?php esc_html_e( 'Report form', 'neighborhood-cat' ); ?></th>
				<td><label><input type="checkbox" name="require_photo" value="1"<?php checked( ncat_require_photo() ); ?>> <?php esc_html_e( 'Require at least one photo', 'neighborhood-cat' ); ?></label>
				<p class="description"><?php esc_html_e( 'Off: neighbors can send a report without a photo. Name and email are always optional.', 'neighborhood-cat' ); ?></p></td></tr>
			<tr><th scope="row"><?php esc_html_e( 'Spam check', 'neighborhood-cat' ); ?></th>
				<td>
					<?php $ts = ncat_turnstile_status(); // 0.1.5. ?>
					<?php if ( 'missing' === $ts ) : ?>
						<p class="description"><?php esc_html_e( 'Install and activate "Simple CAPTCHA Alternative with Cloudflare Turnstile" to add Cloudflare Turnstile to the report form. Until then the form uses its hidden spam trap and an hourly limit.', 'neighborhood-cat' ); ?></p>
					<?php elseif ( 'nokeys' === $ts ) : ?>
						<p class="description"><?php esc_html_e( 'The Turnstile plugin is active but has no site key and secret key yet. Enter them in Settings › Cloudflare Turnstile; until then the report form doesn\'t use it.', 'neighborhood-cat' ); ?></p>
					<?php else : ?>
						<label><input type="checkbox" name="turnstile" value="1"<?php checked( 'on' === $ts ); ?>> <?php esc_html_e( 'Use Cloudflare Turnstile on the report form', 'neighborhood-cat' ); ?></label>
						<p class="description"><?php esc_html_e( 'From the Simple CAPTCHA Alternative with Cloudflare Turnstile plugin; its settings (theme, size, who skips the check) apply.', 'neighborhood-cat' ); ?></p>
					<?php endif; ?>
				</td></tr>			<tr><th scope="row"><label for="ncat-rabies"><?php esc_html_e( 'Rabies vaccine lasts', 'neighborhood-cat' ); ?></label></th>
				<td><select id="ncat-rabies" name="rabies_years"><option value="1"<?php selected( ncat_rabies_years(), 1 ); ?>><?php esc_html_e( '1 year', 'neighborhood-cat' ); ?></option><option value="3"<?php selected( ncat_rabies_years(), 3 ); ?>><?php esc_html_e( '3 years', 'neighborhood-cat' ); ?></option></select>
				<p class="description"><?php esc_html_e( 'For "Rabies due" on cats and the dashboard. Ask your clinic which vaccine they give.', 'neighborhood-cat' ); ?></p></td></tr>
			<tr><th scope="row"><?php esc_html_e( 'Cat Admins', 'neighborhood-cat' ); ?></th>
				<td><?php
				$admins = get_users( array( 'role' => 'ncat_admin' ) );
				echo $admins ? esc_html( implode( ', ', wp_list_pluck( $admins, 'display_name' ) ) ) : esc_html__( 'None yet.', 'neighborhood-cat' );
				?>
				<p class="description"><?php echo wp_kses_post( sprintf( /* translators: %s: Users screen link */ __( 'Give someone the "Cat Admin" role under <a href="%s">Users</a>: they can review reports and edit cats, but not change the rest of the site.', 'neighborhood-cat' ), esc_url( admin_url( 'users.php' ) ) ) ); ?></p></td></tr>
		</table>
		<?php submit_button(); ?>
	</form>
	</div>
	<?php
}

function ncat_handle_settings() {
	ncat_check( 'ncat_settings' );
	$lines = preg_split( '/\r\n|\r|\n/', (string) wp_unslash( $_POST['areas'] ?? '' ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each line sanitized below.
	$areas = array_values( array_unique( array_filter( array_map( function ( $a ) { return mb_substr( sanitize_text_field( $a ), 0, 50 ); }, $lines ), 'strlen' ) ) );
	update_option( 'ncat_areas', array_slice( $areas, 0, 100 ) );
	update_option( 'ncat_require_photo', empty( $_POST['require_photo'] ) ? 0 : 1 ); // 0.1.4.
	if ( in_array( ncat_turnstile_status(), array( 'on', 'off' ), true ) ) { // Only when the box was shown (0.1.5).
		update_option( 'ncat_turnstile', empty( $_POST['turnstile'] ) ? 0 : 1 );
	}
	update_option( 'ncat_rabies_years', isset( $_POST['rabies_years'] ) && 3 === absint( $_POST['rabies_years'] ) ? 3 : 1 );
	foreach ( array( 'report', 'cats' ) as $which ) {
		$page = isset( $_POST[ 'page_' . $which ] ) ? absint( $_POST[ 'page_' . $which ] ) : 0;
		update_option( 'ncat_' . $which . '_page', $page && 'page' === get_post_type( $page ) ? $page : 0 );
	}
	ncat_back( ncat_admin_url( 'ncat-settings' ), __( 'Settings saved.', 'neighborhood-cat' ) );
}
add_action( 'admin_post_ncat_settings', 'ncat_handle_settings' );

/* ----- Styles ----- */

function ncat_admin_styles() {
	?>
	<style>
	.ncat-admin .ncat-cols{display:grid;grid-template-columns:minmax(0,1.2fr) minmax(0,1fr);gap:16px;align-items:start}
	@media (max-width:1100px){.ncat-admin .ncat-cols{grid-template-columns:1fr}}
	.ncat-card{background:#fff;border:1px solid #dcdcde;border-radius:4px;padding:4px 16px 12px}
	.ncat-photos{display:flex;flex-wrap:wrap;gap:8px;margin:8px 0}
	.ncat-photos img{max-width:220px;height:auto;border-radius:4px}
	.ncat-img{border-radius:4px;display:block}
	.ncat-table .ncat-col-photo{width:64px}
	.ncat-table td img.ncat-img{width:56px;height:56px;object-fit:cover}
	.ncat-nophoto{display:block;width:56px;height:56px;background:#f0f0f1;border-radius:4px}
	.ncat-facts th{text-align:left;padding:3px 12px 3px 0;vertical-align:top;color:#50575e;font-weight:600;white-space:nowrap}
	.ncat-facts td{padding:3px 0}
	.ncat-muted{color:#646970}
	.ncat-side{display:flex;flex-direction:column;gap:16px}
	.ncat-fig{margin:0;max-width:220px}
	.ncat-fig figcaption{font-size:12px;color:#646970;margin-top:2px}
	.ncat-warn{color:#b32d2e}
	.ncat-badge{display:inline-block;padding:1px 8px;border-radius:10px;font-size:12px;font-weight:400;background:#f0f0f1;color:#50575e;vertical-align:middle}
	.ncat-urgent,.ncat-st-new{background:#fcf0f1;color:#b32d2e}
	.ncat-st-linked,.ncat-st-outdoor{background:#edfaef;color:#00663a}
	.ncat-st-adoptable{background:#fef8ee;color:#8a5a00}
	.ncat-alert{background:#fcf0f1;border-left:4px solid #d63638;padding:8px 12px;margin:12px 0 0}
	.ncat-choice-cat{display:flex;gap:10px;align-items:center;border:1px solid #dcdcde;border-radius:4px;padding:8px;margin:0 0 8px}
	.ncat-choice-cat img.ncat-img{width:64px;height:64px;object-fit:cover}
	.ncat-choice-cat > div{flex:1}
	.ncat-inline{display:flex;gap:8px;align-items:center;flex-wrap:wrap;margin:8px 0}
	.ncat-inline select{max-width:360px}
	.ncat-check{margin-right:14px;display:inline-block}
	.ncat-pick-photo label{display:inline-block;margin:0 8px 8px 0;text-align:center}
	.ncat-pick-photo img{display:block;width:80px;height:80px;object-fit:cover;border-radius:4px;margin-top:4px}
	.ncat-report-list{margin:0}
	.ncat-report-list li{display:flex;gap:10px;align-items:center;margin:0 0 8px}
	.ncat-filters{margin:12px 0;display:flex;gap:6px;align-items:center;flex-wrap:wrap}
	</style>
	<?php
}
