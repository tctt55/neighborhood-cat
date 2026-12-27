<?php
/**
 * [ncat_report_form]: neighbors report a cat they've seen. Put it on any page.
 *
 * The form posts to the same page; a good report redirects back with
 * ?ncat_sent=1 (so a refresh doesn't send it twice), a bad one is shown
 * again with the problems.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Problems from this request's submission. */
$GLOBALS['ncat_form_errors'] = null;

/**
 * The page the form is on (the form posts to itself, so wp_get_referer() would be empty).
 *
 * @return string
 */
function ncat_form_page_url() {
	$url = wp_validate_redirect( (string) wp_get_raw_referer(), '' );
	if ( ! $url ) {
		$url = is_singular() ? get_permalink() : home_url( '/' );
	}
	return remove_query_arg( 'ncat_sent', strtok( $url, '#' ) );
}

/** Handle a submitted report early, before the page is drawn. */
function ncat_handle_report_post() {
	if ( empty( $_POST['ncat_report'] ) || 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
		return;
	}
	$errors = new WP_Error();
	if ( ! isset( $_POST['_ncat_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_ncat_nonce'] ) ), 'ncat_report' ) ) {
		$errors->add( 'nonce', __( 'The form expired. Please send it again.', 'neighborhood-cat' ) );
	}
	if ( ! empty( $_POST['ncat_website'] ) ) { // Honeypot: people never see this field.
		wp_safe_redirect( add_query_arg( 'ncat_sent', 1, ncat_form_page_url() ) );
		exit;
	}
	if ( ! $errors->has_errors() ) {
		$files  = isset( $_FILES['photos'] ) ? ncat_split_files( $_FILES['photos'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- checked in ncat_create_report().
		$result = ncat_create_report( wp_unslash( $_POST ), $files ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified above.
		if ( ! is_wp_error( $result ) ) {
			wp_safe_redirect( add_query_arg( 'ncat_sent', 1, ncat_form_page_url() ) . '#ncat-report' );
			exit;
		}
		$errors = $result;
	}
	$GLOBALS['ncat_form_errors'] = $errors;
}
add_action( 'template_redirect', 'ncat_handle_report_post' );

/**
 * A posted value (to refill the form after a problem).
 *
 * @param string $key     Field.
 * @param string $default Default.
 * @return string|array
 */
function ncat_posted( $key, $default = '' ) {
	if ( ! $GLOBALS['ncat_form_errors'] || ! isset( $_POST[ $key ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
		return $default;
	}
	$v = wp_unslash( $_POST[ $key ] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
	return is_array( $v ) ? array_map( 'sanitize_text_field', $v ) : sanitize_textarea_field( $v );
}

/**
 * Radio buttons.
 *
 * @param string $name    Field.
 * @param array  $choices key => label.
 * @param string $checked Current value.
 */
function ncat_radios( $name, $choices, $checked ) {
	foreach ( $choices as $k => $label ) {
		printf(
			'<label class="ncat-choice"><input type="radio" name="%1$s" value="%2$s"%3$s> %4$s</label>',
			esc_attr( $name ),
			esc_attr( $k ),
			checked( $checked, $k, false ),
			esc_html( $label )
		);
	}
}

/**
 * Select list.
 *
 * @param string $name     Field.
 * @param array  $choices  value => label.
 * @param string $selected Current value.
 * @param bool   $required Required.
 */
function ncat_select( $name, $choices, $selected, $required = false ) {
	printf( '<select id="ncat-%1$s" name="%1$s"%2$s><option value="">%3$s</option>', esc_attr( $name ), $required ? ' required' : '', esc_html__( 'Select…', 'neighborhood-cat' ) );
	foreach ( $choices as $k => $label ) {
		printf( '<option value="%1$s"%2$s>%3$s</option>', esc_attr( $k ), selected( $selected, $k, false ), esc_html( $label ) );
	}
	echo '</select>';
}

/**
 * The form.
 *
 * @return string HTML.
 */
function ncat_report_form_shortcode() {
	ob_start();
	echo '<div id="ncat-report" class="ncat-form-wrap">';
	if ( ! empty( $_GET['ncat_sent'] ) && ! $GLOBALS['ncat_form_errors'] ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		echo '<div class="ncat-notice ncat-ok"><p><strong>' . esc_html__( 'Thank you!', 'neighborhood-cat' ) . '</strong> ' . esc_html__( 'Your report was sent. A volunteer will look at it soon.', 'neighborhood-cat' ) . '</p>'
			. '<p><a href="' . esc_url( remove_query_arg( 'ncat_sent' ) . '#ncat-report' ) . '">' . esc_html__( 'Report another cat', 'neighborhood-cat' ) . '</a></p></div></div>';
		ncat_form_styles();
		return ob_get_clean();
	}
	$errors = $GLOBALS['ncat_form_errors'];
	if ( $errors && $errors->has_errors() ) {
		echo '<div class="ncat-notice ncat-error" role="alert"><p><strong>' . esc_html__( 'Please check the form:', 'neighborhood-cat' ) . '</strong></p><ul>';
		foreach ( $errors->get_error_messages() as $m ) {
			echo '<li>' . esc_html( $m ) . '</li>';
		}
		echo '</ul></div>';
	}
	$areas   = array_combine( ncat_areas(), ncat_areas() );
	$known   = array_filter(
		ncat_list_cats( array( 'public_only' => true ) ),
		function ( $c ) {
			return in_array( $c['status'], array( 'outdoor', 'missing' ), true );
		}
	);
	$picked  = (string) ncat_posted( 'cat_id', isset( $_GET['ncat_cat'] ) ? (string) absint( $_GET['ncat_cat'] ) : '' ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$marks   = (array) ncat_posted( 'markings', array() );
	?>
	<form method="post" enctype="multipart/form-data" class="ncat-form">
		<input type="hidden" name="ncat_report" value="1">
		<?php wp_nonce_field( 'ncat_report', '_ncat_nonce' ); ?>
		<p class="ncat-hp" aria-hidden="true"><label>Website <input type="text" name="ncat_website" tabindex="-1" autocomplete="off"></label></p>

		<fieldset>
			<legend><?php esc_html_e( 'About you', 'neighborhood-cat' ); ?></legend>
			<p class="ncat-note"><?php esc_html_e( 'Only our volunteers see your name and contact details.', 'neighborhood-cat' ); ?></p>
			<div class="ncat-row">
				<p><label for="ncat-first"><?php esc_html_e( 'First name', 'neighborhood-cat' ); ?> <span class="ncat-req">*</span></label>
					<input type="text" id="ncat-first" name="first_name" required maxlength="100" autocomplete="given-name" value="<?php echo esc_attr( ncat_posted( 'first_name' ) ); ?>"></p>
				<p><label for="ncat-last"><?php esc_html_e( 'Last name', 'neighborhood-cat' ); ?> <span class="ncat-req">*</span></label>
					<input type="text" id="ncat-last" name="last_name" required maxlength="100" autocomplete="family-name" value="<?php echo esc_attr( ncat_posted( 'last_name' ) ); ?>"></p>
			</div>
			<div class="ncat-row">
				<p><label for="ncat-email"><?php esc_html_e( 'Email', 'neighborhood-cat' ); ?> <span class="ncat-req">*</span></label>
					<input type="email" id="ncat-email" name="email" required maxlength="100" autocomplete="email" value="<?php echo esc_attr( ncat_posted( 'email' ) ); ?>"></p>
				<p><label for="ncat-phone"><?php esc_html_e( 'Phone', 'neighborhood-cat' ); ?></label>
					<input type="tel" id="ncat-phone" name="phone" maxlength="30" autocomplete="tel" value="<?php echo esc_attr( ncat_posted( 'phone' ) ); ?>"></p>
			</div>
		</fieldset>

		<fieldset>
			<legend><?php esc_html_e( 'The cat', 'neighborhood-cat' ); ?></legend>
			<div class="ncat-row">
				<p><label for="ncat-area"><?php esc_html_e( 'Where did you see it?', 'neighborhood-cat' ); ?> <span class="ncat-req">*</span></label>
					<?php ncat_select( 'area', $areas, ncat_posted( 'area' ), true ); ?></p>
				<p><label for="ncat-seen"><?php esc_html_e( 'When?', 'neighborhood-cat' ); ?></label>
					<input type="date" id="ncat-seen" name="seen_on" max="<?php echo esc_attr( wp_date( 'Y-m-d' ) ); ?>" value="<?php echo esc_attr( ncat_posted( 'seen_on', wp_date( 'Y-m-d' ) ) ); ?>"></p>
			</div>
			<p><label for="ncat-address"><?php esc_html_e( 'Address or nearest corner (optional)', 'neighborhood-cat' ); ?></label>
				<input type="text" id="ncat-address" name="address" maxlength="255" autocomplete="off" placeholder="<?php esc_attr_e( 'e.g. 1234 Branard St, or Branard & Mandell', 'neighborhood-cat' ); ?>" value="<?php echo esc_attr( ncat_posted( 'address' ) ); ?>">
				<small class="ncat-note"><?php esc_html_e( 'Helps volunteers find the cat. Only our volunteers see it: addresses are never shown on the website.', 'neighborhood-cat' ); ?></small></p>
			<div class="ncat-geo" hidden>
				<input type="hidden" name="lat" value="<?php echo esc_attr( ncat_posted( 'lat' ) ); ?>">
				<input type="hidden" name="lng" value="<?php echo esc_attr( ncat_posted( 'lng' ) ); ?>">
				<input type="hidden" name="loc_accuracy" value="<?php echo esc_attr( ncat_posted( 'loc_accuracy' ) ); ?>">
				<button type="button" class="ncat-geo-btn"><?php esc_html_e( 'Use my current location', 'neighborhood-cat' ); ?></button>
				<span class="ncat-geo-status" aria-live="polite"></span>
				<button type="button" class="ncat-geo-clear" hidden><?php esc_html_e( 'Remove', 'neighborhood-cat' ); ?></button>
				<small class="ncat-note"><?php esc_html_e( 'If you\'re where you saw the cat. Your phone will ask first; only our volunteers see it.', 'neighborhood-cat' ); ?></small>
			</div>

			<?php if ( $known ) : ?>
				<details class="ncat-known"<?php echo $picked ? ' open' : ''; ?>>
					<summary><?php esc_html_e( 'Is it one of the cats we already know? (optional)', 'neighborhood-cat' ); ?></summary>
					<p class="ncat-note"><?php esc_html_e( 'Pick it if you\'re fairly sure. Not sure? Leave this and just describe the cat below.', 'neighborhood-cat' ); ?></p>
					<div class="ncat-known-grid">
						<label class="ncat-known-cat"><input type="radio" name="cat_id" value=""<?php checked( '', $picked ); ?>> <span><?php esc_html_e( 'Not sure / a new cat', 'neighborhood-cat' ); ?></span></label>
						<?php foreach ( $known as $c ) : ?>
							<?php $pid = ncat_cat_photo_id( $c, true ); ?>
							<label class="ncat-known-cat" data-area="<?php echo esc_attr( $c['area'] ); ?>">
								<input type="radio" name="cat_id" value="<?php echo (int) $c['id']; ?>"<?php checked( (string) $c['id'], $picked ); ?>>
								<?php echo $pid ? wp_get_attachment_image( $pid, 'thumbnail', false, array( 'alt' => '' ) ) : '<span class="ncat-nophoto"></span>'; ?>
								<span><strong><?php echo esc_html( ncat_cat_name( $c ) ); ?></strong><br><?php echo esc_html( ncat_describe( $c ) ); ?><br><small><?php echo esc_html( $c['area'] ); ?></small></span>
							</label>
						<?php endforeach; ?>
					</div>
				</details>
			<?php endif; ?>

			<p><label for="ncat-name"><?php esc_html_e( 'Nickname, if you call it something', 'neighborhood-cat' ); ?></label>
				<input type="text" id="ncat-name" name="name" maxlength="100" value="<?php echo esc_attr( ncat_posted( 'name' ) ); ?>"></p>

			<div class="ncat-row">
				<div class="ncat-group"><span class="ncat-label"><?php esc_html_e( 'Sex', 'neighborhood-cat' ); ?></span>
					<?php ncat_radios( 'sex', ncat_sexes(), ncat_posted( 'sex', 'unknown' ) ); ?></div>
				<div class="ncat-group"><span class="ncat-label"><?php esc_html_e( 'Ear tip (clipped ear)', 'neighborhood-cat' ); ?></span>
					<?php ncat_radios( 'ear_tip', ncat_ear_tips(), ncat_posted( 'ear_tip', 'unknown' ) ); ?>
					<small class="ncat-note"><?php esc_html_e( 'A flat, clipped ear tip means the cat has been neutered.', 'neighborhood-cat' ); ?></small></div>
			</div>
			<div class="ncat-row">
				<p><label for="ncat-color"><?php esc_html_e( 'Main colour', 'neighborhood-cat' ); ?> <span class="ncat-req">*</span></label>
					<?php ncat_select( 'color', ncat_colors(), ncat_posted( 'color' ), true ); ?></p>
				<p><label for="ncat-pattern"><?php esc_html_e( 'Coat pattern', 'neighborhood-cat' ); ?></label>
					<?php ncat_select( 'pattern', ncat_patterns(), ncat_posted( 'pattern' ) ); ?></p>
			</div>
			<div class="ncat-group ncat-markings">
				<span class="ncat-label"><?php esc_html_e( 'White markings (tick all that apply)', 'neighborhood-cat' ); ?></span>
				<?php foreach ( ncat_markings() as $k => $label ) : ?>
					<label class="ncat-choice"><input type="checkbox" name="markings[]" value="<?php echo esc_attr( $k ); ?>"<?php checked( in_array( $k, $marks, true ) ); ?>> <?php echo esc_html( $label ); ?></label>
				<?php endforeach; ?>
			</div>

			<p><label for="ncat-photos"><?php esc_html_e( 'Photos', 'neighborhood-cat' ); ?> <span class="ncat-req">*</span></label>
				<input type="file" id="ncat-photos" name="photos[]" accept="image/*" multiple required>
				<small class="ncat-note">
					<?php
					/* translators: 1: max photos, 2: max MB */
					echo esc_html( sprintf( __( 'Up to %1$d photos, %2$d MB each. Clear photos of the face, ears and markings help us tell cats apart.', 'neighborhood-cat' ), NCAT_MAX_PHOTOS, NCAT_MAX_PHOTO_MB ) );
					?>
				</small></p>

			<p><label for="ncat-comments"><?php esc_html_e( 'Anything else?', 'neighborhood-cat' ); ?></label>
				<textarea id="ncat-comments" name="comments" rows="4" maxlength="5000"><?php echo esc_textarea( ncat_posted( 'comments' ) ); ?></textarea></p>

			<p class="ncat-urgent"><label><input type="checkbox" name="urgent" value="1"<?php checked( '1', ncat_posted( 'urgent' ) ); ?>> <?php esc_html_e( 'This cat needs help: it looks injured or sick, or has kittens.', 'neighborhood-cat' ); ?></label></p>
		</fieldset>

		<p><button type="submit" class="ncat-submit"><?php esc_html_e( 'Send report', 'neighborhood-cat' ); ?></button></p>
	</form>
	</div>
	<script>
	(function () {
		var f = document.querySelector('.ncat-form');
		if (!f) { return; }
		var pattern = f.querySelector('#ncat-pattern'), marks = f.querySelector('.ncat-markings');
		var area = f.querySelector('#ncat-area');
		function showMarks() { marks.hidden = !(pattern.value === 'tuxedo' || pattern.value === 'other'); }
		function filterKnown() {
			f.querySelectorAll('.ncat-known-cat[data-area]').forEach(function (el) {
				var input = el.querySelector('input');
				el.classList.toggle('ncat-other-area', !!area.value && el.dataset.area !== area.value && !input.checked);
			});
		}
		// Use my location: phones only allow it on https pages.
		var geo = f.querySelector('.ncat-geo');
		if (geo && navigator.geolocation && window.isSecureContext) {
			geo.hidden = false;
			var lat = geo.querySelector('[name=lat]'), lng = geo.querySelector('[name=lng]'), acc = geo.querySelector('[name=loc_accuracy]');
			var btn = geo.querySelector('.ncat-geo-btn'), clear = geo.querySelector('.ncat-geo-clear'), status = geo.querySelector('.ncat-geo-status');
			var txt = <?php echo wp_json_encode( array( 'finding' => __( 'Finding you…', 'neighborhood-cat' ), 'added' => __( 'Location added (within about %d m).', 'neighborhood-cat' ), 'failed' => __( 'Couldn\'t get your location. You can type an address instead.', 'neighborhood-cat' ) ) ); ?>;
			function shown() { var on = !!lat.value; clear.hidden = !on; btn.hidden = on; if (on) { status.textContent = txt.added.replace('%d', acc.value || '?'); } }
			btn.addEventListener('click', function () {
				status.textContent = txt.finding;
				navigator.geolocation.getCurrentPosition(function (p) {
					lat.value = p.coords.latitude.toFixed(6); lng.value = p.coords.longitude.toFixed(6); acc.value = Math.round(p.coords.accuracy); shown();
				}, function () { status.textContent = txt.failed; }, { enableHighAccuracy: true, timeout: 15000, maximumAge: 60000 });
			});
			clear.addEventListener('click', function () { lat.value = lng.value = acc.value = ''; status.textContent = ''; shown(); });
			shown();
		}
		pattern.addEventListener('change', showMarks);
		area.addEventListener('change', filterKnown);
		showMarks(); filterKnown();
	})();
	</script>
	<?php
	ncat_form_styles();
	return ob_get_clean();
}
add_shortcode( 'ncat_report_form', 'ncat_report_form_shortcode' );

/** Simple styles that sit well inside most themes. */
function ncat_form_styles() {
	static $done = false;
	if ( $done ) {
		return;
	}
	$done = true;
	?>
	<style>
	.ncat-form-wrap{max-width:720px}
	.ncat-form fieldset{border:1px solid #ddd;border-radius:6px;padding:12px 16px;margin:0 0 16px}
	.ncat-form legend{font-weight:600;padding:0 6px}
	.ncat-form label{display:block;font-weight:600;margin-bottom:4px}
	.ncat-form input[type=text],.ncat-form input[type=email],.ncat-form input[type=tel],.ncat-form input[type=date],.ncat-form select,.ncat-form textarea{width:100%;box-sizing:border-box;padding:8px;border:1px solid #bbb;border-radius:4px;font:inherit}
	.ncat-row{display:grid;grid-template-columns:1fr 1fr;gap:0 16px}
	@media (max-width:600px){.ncat-row{grid-template-columns:1fr}}
	.ncat-group{margin:0 0 1em}
	.ncat-label{display:block;font-weight:600;margin-bottom:4px}
	.ncat-form .ncat-choice{display:inline-block;font-weight:400;margin:0 14px 4px 0}
	.ncat-note{display:block;color:#666;font-size:.9em;margin:4px 0}
	.ncat-req{color:#b32d2e}
	.ncat-hp{position:absolute!important;left:-9999px;width:1px;height:1px;overflow:hidden}
	.ncat-urgent label{font-weight:400}
	.ncat-geo{margin:-6px 0 1em}
	.ncat-geo-status{margin:0 8px}
	.ncat-known{margin:0 0 1em;border:1px solid #e3e3e3;border-radius:6px;padding:8px 12px}
	.ncat-known summary{cursor:pointer;font-weight:600}
	.ncat-known-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(200px,1fr));gap:8px;margin-top:8px}
	.ncat-form .ncat-known-cat{display:flex;gap:8px;align-items:center;font-weight:400;border:1px solid #ddd;border-radius:6px;padding:6px;cursor:pointer}
	.ncat-known-cat img,.ncat-nophoto{width:56px;height:56px;object-fit:cover;border-radius:4px;background:#eee;flex:none}
	.ncat-known-cat.ncat-other-area{display:none}
	.ncat-notice{border-left:4px solid;padding:8px 14px;margin:0 0 16px;background:#f7f7f7}
	.ncat-ok{border-color:#00a32a}.ncat-error{border-color:#d63638}
	.ncat-submit{padding:10px 22px;font-size:1em;cursor:pointer}
	</style>
	<?php
}
