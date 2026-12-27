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

/**
 * Print a page script in the footer (0.1.4). Inside a shortcode, WordPress's
 * content filters turn && into &#038;&#038;, which broke every script in the
 * form and the cat list; the footer is outside those filters.
 *
 * @param string $html <script>...</script>.
 */
function ncat_footer_script( $html ) {
	// if ( did_action( 'wp_footer' ) || ! did_action( 'wp_head' ) ) { (block themes draw the content before wp_head)
	if ( did_action( 'wp_footer' ) ) {
		echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- our own script. (Footer already printed.)
		return;
	}
	$GLOBALS['ncat_footer_scripts'][] = $html;
}

/** The scripts collected by ncat_footer_script(). */
function ncat_print_footer_scripts() {
	foreach ( (array) ( $GLOBALS['ncat_footer_scripts'] ?? array() ) as $html ) {
		echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- our own script.
	}
	$GLOBALS['ncat_footer_scripts'] = array();
}
add_action( 'wp_footer', 'ncat_print_footer_scripts', 20 );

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

/* ----- Cloudflare Turnstile (0.1.5), from the "Simple CAPTCHA Alternative with Cloudflare Turnstile" plugin ----- */

/**
 * Turnstile status: on, off (turned off in our Settings), missing (plugin not
 * active) or nokeys (plugin active, its site and secret keys not entered).
 *
 * @return string
 */
function ncat_turnstile_status() {
	if ( ! function_exists( 'cfturnstile_field_show' ) || ! function_exists( 'cfturnstile_check' ) ) {
		return 'missing';
	}
	if ( '' === trim( (string) get_option( 'cfturnstile_key' ) ) || '' === trim( (string) get_option( 'cfturnstile_secret' ) ) ) {
		return 'nokeys'; // Its check would refuse every report.
	}
	return get_option( 'ncat_turnstile', 1 ) ? 'on' : 'off';
}

/** The widget, above the Send button (the plugin's own settings: theme, size, whitelist...). */
function ncat_turnstile_widget() {
	if ( 'on' === ncat_turnstile_status() ) {
		echo '<div class="ncat-turnstile">';
		cfturnstile_field_show( '.ncat-submit', '', 'ncat-report', '-ncat' );
		echo '</div>';
	}
}

/**
 * Did the visitor pass Turnstile? (Always true when it isn't on.)
 *
 * @return bool
 */
function ncat_turnstile_passes() {
	if ( 'on' !== ncat_turnstile_status() ) {
		return true;
	}
	$check = cfturnstile_check( '', 'ncat-report' );
	return ! empty( $check['success'] );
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
	if ( ! $errors->has_errors() && ! ncat_turnstile_passes() ) { // 0.1.5.
		$errors->add( 'turnstile', __( 'Please complete the "verify you are human" check above the Send button, then send again.', 'neighborhood-cat' ) );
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
			<?php /* 0.1.4: name and email optional (were required). */ ?>
			<legend><?php esc_html_e( 'About you (optional)', 'neighborhood-cat' ); ?></legend>
			<p class="ncat-note"><?php esc_html_e( 'Leave your details if you\'d like us to be able to reach you. Only our volunteers see them.', 'neighborhood-cat' ); ?></p>
			<div class="ncat-row">
				<p><label for="ncat-first"><?php esc_html_e( 'First name', 'neighborhood-cat' ); ?></label>
					<input type="text" id="ncat-first" name="first_name" maxlength="100" autocomplete="given-name" value="<?php echo esc_attr( ncat_posted( 'first_name' ) ); ?>"></p>
				<p><label for="ncat-last"><?php esc_html_e( 'Last name', 'neighborhood-cat' ); ?></label>
					<input type="text" id="ncat-last" name="last_name" maxlength="100" autocomplete="family-name" value="<?php echo esc_attr( ncat_posted( 'last_name' ) ); ?>"></p>
			</div>
			<div class="ncat-row">
				<p><label for="ncat-email"><?php esc_html_e( 'Email', 'neighborhood-cat' ); ?></label>
					<input type="email" id="ncat-email" name="email" maxlength="100" autocomplete="email" value="<?php echo esc_attr( ncat_posted( 'email' ) ); ?>"></p>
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
							<?php
							$pid = ncat_cat_photo_id( $c, true );
							// 0.1.4: tapping the photo opens the cat's photos large (full screen on phones).
							$big = array();
							if ( $pid ) {
								$big[] = (string) wp_get_attachment_image_url( $pid, 'large' );
								foreach ( ncat_photos( 'cat', (int) $c['id'], true ) as $ph ) {
									if ( (int) $ph['attachment_id'] !== $pid ) {
										$big[] = (string) wp_get_attachment_image_url( (int) $ph['attachment_id'], 'large' );
									}
								}
								$big = array_values( array_filter( $big ) );
							}
							?>
							<label class="ncat-known-cat" data-area="<?php echo esc_attr( $c['area'] ); ?>">
								<input type="radio" name="cat_id" value="<?php echo (int) $c['id']; ?>"<?php checked( (string) $c['id'], $picked ); ?>>
								<?php // echo $pid ? wp_get_attachment_image( $pid, 'thumbnail', false, array( 'alt' => '' ) ) : '<span class="ncat-nophoto"></span>'; (before 0.1.4) ?>
								<?php if ( $big ) : ?>
									<button type="button" class="ncat-zoom" data-photos="<?php echo esc_attr( wp_json_encode( $big ) ); ?>" data-name="<?php echo esc_attr( ncat_cat_name( $c ) ); ?>" data-desc="<?php echo esc_attr( ncat_describe( $c ) . ' · ' . $c['area'] ); ?>" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: cat name */ __( 'See larger photos of %s', 'neighborhood-cat' ), ncat_cat_name( $c ) ) ); ?>">
										<?php echo wp_get_attachment_image( $pid, 'thumbnail', false, array( 'alt' => '' ) ); ?>
									</button>
								<?php else : ?>
									<span class="ncat-nophoto"></span>
								<?php endif; ?>
								<span><strong><?php echo esc_html( ncat_cat_name( $c ) ); ?></strong><br><?php echo esc_html( ncat_describe( $c ) ); ?><br><small><?php echo esc_html( $c['area'] ); ?></small></span>
							</label>
						<?php endforeach; ?>
					</div>
					<p class="ncat-note"><?php esc_html_e( 'Tap a photo to see it larger.', 'neighborhood-cat' ); ?></p>
				</details>
				<dialog class="ncat-viewer" aria-label="<?php esc_attr_e( 'Cat photos', 'neighborhood-cat' ); ?>">
					<div class="ncat-viewer-in">
						<button type="button" class="ncat-viewer-close" aria-label="<?php esc_attr_e( 'Close', 'neighborhood-cat' ); ?>">&times;</button>
						<img class="ncat-viewer-main" src="" alt="">
						<div class="ncat-viewer-thumbs"></div>
						<div class="ncat-viewer-info"><strong class="ncat-viewer-name"></strong> <span class="ncat-viewer-desc"></span></div>
						<div class="ncat-viewer-actions">
							<button type="button" class="ncat-viewer-pick"><?php esc_html_e( 'Yes, this is the cat', 'neighborhood-cat' ); ?></button>
							<button type="button" class="ncat-viewer-back"><?php esc_html_e( 'Back', 'neighborhood-cat' ); ?></button>
						</div>
					</div>
				</dialog>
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

			<?php // Photos required only when Settings says so (0.1.4). ?>
			<p><label for="ncat-photos"><?php echo esc_html( ncat_require_photo() ? __( 'Photos', 'neighborhood-cat' ) : __( 'Photos (optional)', 'neighborhood-cat' ) ); ?><?php echo ncat_require_photo() ? ' <span class="ncat-req">*</span>' : ''; ?></label>
				<input type="file" id="ncat-photos" name="photos[]" accept="image/*" multiple<?php echo ncat_require_photo() ? ' required' : ''; ?>>
				<small class="ncat-note">
					<?php
					/* translators: 1: max photos, 2: max MB */
					echo esc_html( sprintf( __( 'Up to %1$d photos, %2$d MB each. Clear photos of the face, ears and markings help us tell cats apart.', 'neighborhood-cat' ), NCAT_MAX_PHOTOS, NCAT_MAX_PHOTO_MB ) );
					?>
				</small></p>
			<div class="ncat-previews" aria-live="polite"></div><?php // 0.1.4: chosen photos, shrunk in the browser before sending. ?>

			<p><label for="ncat-comments"><?php esc_html_e( 'Anything else?', 'neighborhood-cat' ); ?></label>
				<textarea id="ncat-comments" name="comments" rows="4" maxlength="5000"><?php echo esc_textarea( ncat_posted( 'comments' ) ); ?></textarea></p>

			<p class="ncat-urgent"><label><input type="checkbox" name="urgent" value="1"<?php checked( '1', ncat_posted( 'urgent' ) ); ?>> <?php esc_html_e( 'This cat needs help: it looks injured or sick, or has kittens.', 'neighborhood-cat' ); ?></label></p>
		</fieldset>

		<?php ncat_turnstile_widget(); ?>
		<p><button type="submit" class="ncat-submit"><?php esc_html_e( 'Send report', 'neighborhood-cat' ); ?></button></p>
		<div class="ncat-progress" hidden><progress max="100" value="0"></progress> <span class="ncat-progress-text" role="status"></span></div>
	</form>
	</div>
	<?php ob_start(); // The script goes to the footer (ncat_footer_script()). ?>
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
		// Known cats: the photo opens a viewer (0.1.4); the rest of the card picks the cat.
		var viewer = f.parentNode.querySelector('.ncat-viewer');
		if (viewer && viewer.showModal) {
			var vMain = viewer.querySelector('.ncat-viewer-main'), vThumbs = viewer.querySelector('.ncat-viewer-thumbs');
			var vName = viewer.querySelector('.ncat-viewer-name'), vDesc = viewer.querySelector('.ncat-viewer-desc'), vRadio = null;
			function vShow(src) {
				vMain.src = src;
				vThumbs.querySelectorAll('img').forEach(function (t) { t.classList.toggle('on', t.dataset.src === src); });
			}
			f.querySelectorAll('.ncat-zoom').forEach(function (z) {
				z.addEventListener('click', function (e) {
					e.preventDefault(); e.stopPropagation(); // Don't pick the cat just by looking.
					var photos = JSON.parse(z.dataset.photos || '[]');
					vRadio = z.closest('.ncat-known-cat').querySelector('input');
					vName.textContent = z.dataset.name; vDesc.textContent = z.dataset.desc;
					vMain.alt = z.dataset.name;
					vThumbs.innerHTML = '';
					if (photos.length > 1) {
						photos.forEach(function (src) {
							var t = document.createElement('img'); t.src = src; t.dataset.src = src; t.alt = '';
							t.addEventListener('click', function () { vShow(src); });
							vThumbs.appendChild(t);
						});
					}
					vShow(photos[0]);
					viewer.showModal();
				});
			});
			viewer.querySelector('.ncat-viewer-pick').addEventListener('click', function () {
				if (vRadio) { vRadio.checked = true; vRadio.dispatchEvent(new Event('change', { bubbles: true })); }
				viewer.close();
			});
			viewer.querySelector('.ncat-viewer-close').addEventListener('click', function () { viewer.close(); });
			viewer.querySelector('.ncat-viewer-back').addEventListener('click', function () { viewer.close(); });
			viewer.addEventListener('click', function (e) { if (e.target === viewer) { viewer.close(); } }); // Tap outside.
		}
		// Photos (0.1.4): read each photo's GPS/date, shrink it to about 2000 px, show a
		// preview, then send the form with a progress bar. Without these browser
		// features the form posts normally.
		var input = f.querySelector('#ncat-photos'), previews = f.querySelector('.ncat-previews');
		var sendBtn = f.querySelector('.ncat-submit'), prog = f.querySelector('.ncat-progress');
		var MAX = <?php echo (int) NCAT_MAX_PHOTOS; ?>, MAXB = <?php echo (int) NCAT_MAX_PHOTO_MB; ?> * 1048576, EDGE = 2000;
		var needPhoto = <?php echo ncat_require_photo() ? 'true' : 'false'; ?>;
		var t = <?php echo wp_json_encode( array( 'preparing' => __( 'Getting it ready…', 'neighborhood-cat' ), 'remove' => __( 'Remove this photo', 'neighborhood-cat' ), 'toobig' => __( 'Too large to send', 'neighborhood-cat' ), 'max' => sprintf( /* translators: %d: max photos */ __( 'Only the first %d photos will be sent.', 'neighborhood-cat' ), NCAT_MAX_PHOTOS ), 'need' => __( 'Please add at least one photo.', 'neighborhood-cat' ), 'uploading' => __( 'Sending photos… %d%', 'neighborhood-cat' ), 'sending' => __( 'Sending…', 'neighborhood-cat' ), 'saving' => __( 'Saving your report…', 'neighborhood-cat' ), 'failed' => __( 'Couldn\'t send. Check your connection and try again.', 'neighborhood-cat' ) ) ); ?>;
		var chosen = [], busy = false;
		var enhanced = !!(input && previews && window.FormData && window.XMLHttpRequest && window.DataView && Blob.prototype.arrayBuffer);

		// Where and when the photo was taken, from its EXIF (JPEG only).
		function readExif(file) {
			return file.slice(0, 131072).arrayBuffer().then(function (buf) {
				var v = new DataView(buf);
				if (v.byteLength < 4 || v.getUint16(0) !== 0xFFD8) { return {}; }
				var o = 2;
				while (o + 10 < v.byteLength) {
					var m = v.getUint16(o), len = v.getUint16(o + 2);
					if (m === 0xFFE1 && v.getUint32(o + 4) === 0x45786966) { return tiff(v, o + 10); }
					if ((m & 0xFF00) !== 0xFF00) { break; }
					o += 2 + len;
				}
				return {};
			}).catch(function () { return {}; });
		}
		function tiff(v, t0) {
			var le = v.getUint16(t0) === 0x4949;
			function u16(p) { return v.getUint16(p, le); }
			function u32(p) { return v.getUint32(p, le); }
			function ifd(p) {
				var out = {};
				if (p + 2 > v.byteLength) { return out; }
				for (var i = 0, n = u16(p); i < n; i++) {
					var e = p + 2 + i * 12;
					if (e + 12 > v.byteLength) { break; }
					out[u16(e)] = { type: u16(e + 2), count: u32(e + 4), off: e + 8 };
				}
				return out;
			}
			function val(en) {
				if (!en) { return null; }
				var size = { 1: 1, 2: 1, 3: 2, 4: 4, 5: 8, 7: 1, 9: 4, 10: 8 }[en.type] || 1;
				var p = size * en.count > 4 ? t0 + u32(en.off) : en.off, i;
				if (en.type === 2) { var s = ''; for (i = 0; i < en.count - 1 && p + i < v.byteLength; i++) { s += String.fromCharCode(v.getUint8(p + i)); } return s; }
				if (en.type === 5) { var a = []; for (i = 0; i < en.count && p + i * 8 + 8 <= v.byteLength; i++) { var d = u32(p + i * 8 + 4); a.push(d ? u32(p + i * 8) / d : 0); } return a; }
				return null;
			}
			var r = {}, i0 = ifd(t0 + u32(t0 + 4));
			if (i0[0x8769]) { r.taken = val(ifd(t0 + u32(i0[0x8769].off))[0x9003]); }
			if (i0[0x8825]) {
				var g = ifd(t0 + u32(i0[0x8825].off)), la = val(g[2]), lo = val(g[4]);
				if (la && lo && la.length === 3 && lo.length === 3) {
					var lat = la[0] + la[1] / 60 + la[2] / 3600, lng = lo[0] + lo[1] / 60 + lo[2] / 3600;
					if ((val(g[1]) || 'N').charAt(0) === 'S') { lat = -lat; }
					if ((val(g[3]) || 'E').charAt(0) === 'W') { lng = -lng; }
					r.lat = +lat.toFixed(6); r.lng = +lng.toFixed(6);
				}
			}
			return r;
		}
		// A smaller JPEG (about 2000 px on the long side); the original if it can't be read (e.g. HEIC on a computer).
		function shrink(file) {
			if (!window.createImageBitmap || !/^image\/(jpeg|png|webp)$/.test(file.type)) { return Promise.resolve(file); }
			return createImageBitmap(file, { imageOrientation: 'from-image' }).then(function (bmp) {
				var s = Math.min(1, EDGE / Math.max(bmp.width, bmp.height));
				if (s === 1 && file.size < 1500000) { return file; }
				var c = document.createElement('canvas');
				c.width = Math.round(bmp.width * s); c.height = Math.round(bmp.height * s);
				c.getContext('2d').drawImage(bmp, 0, 0, c.width, c.height);
				return new Promise(function (res) {
					c.toBlob(function (b) { res(b && b.size < file.size ? b : file); }, 'image/jpeg', 0.85);
				});
			}).catch(function () { return file; });
		}
		function addPhoto(file) {
			var tile = document.createElement('div'), img = document.createElement('img'), x = document.createElement('button'), note = document.createElement('span');
			tile.className = 'ncat-prev'; note.className = 'ncat-prev-note'; note.textContent = t.preparing;
			x.type = 'button'; x.className = 'ncat-prev-x'; x.setAttribute('aria-label', t.remove); x.innerHTML = '&times;';
			img.alt = ''; img.onerror = function () { img.replaceWith(Object.assign(document.createElement('span'), { className: 'ncat-prev-name', textContent: file.name })); };
			tile.append(img, x, note); previews.appendChild(tile);
			var item = { name: file.name, blob: file, meta: {}, tile: tile };
			item.ready = Promise.all([readExif(file), shrink(file)]).then(function (r) {
				item.meta = r[0]; item.blob = r[1];
				if (item.blob !== file) { item.name = file.name.replace(/\.[^.]+$/, '') + '.jpg'; }
				img.src = URL.createObjectURL(item.blob);
				if (item.blob.size > MAXB) { item.bad = true; tile.classList.add('ncat-prev-bad'); note.textContent = t.toobig; } else { note.textContent = Math.max(1, Math.round(item.blob.size / 1024)) + ' KB'; }
			});
			x.addEventListener('click', function () { chosen.splice(chosen.indexOf(item), 1); tile.remove(); });
			chosen.push(item);
		}
		if (enhanced) {
			input.removeAttribute('required'); // Checked on Send instead (the input empties after each pick).
			input.addEventListener('change', function () {
				var files = Array.prototype.slice.call(input.files);
				var room = MAX - chosen.length;
				files.slice(0, Math.max(0, room)).forEach(addPhoto);
				if (files.length > room) { alert(t.max); }
				input.value = ''; // So more can be added, or the same one again.
			});
			f.addEventListener('submit', function (e) {
				e.preventDefault(); // Fires only once the browser's own checks pass.
				if (busy) { return; }
				var send = chosen.filter(function (c) { return !c.bad; });
				if (needPhoto && !send.length) { alert(t.need); input.focus(); return; }
				busy = true; sendBtn.disabled = true; prog.hidden = false;
				var bar = prog.querySelector('progress'), label = prog.querySelector('.ncat-progress-text');
				bar.removeAttribute('value'); label.textContent = t.preparing;
				Promise.all(send.map(function (c) { return c.ready; })).then(function () {
					var fd = new FormData(f);
					fd.delete('photos[]');
					send.forEach(function (c, i) { fd.append('photos[]', c.blob, c.name); fd.append('photo_meta[' + i + ']', JSON.stringify(c.meta || {})); });
					var xhr = new XMLHttpRequest();
					xhr.open('POST', location.href.split('#')[0]);
					xhr.upload.onprogress = function (ev) {
						if (ev.lengthComputable) { var pc = Math.round(ev.loaded / ev.total * 100); bar.value = pc; label.textContent = send.length ? t.uploading.replace('%d', pc) : t.sending; }
					};
					xhr.upload.onload = function () { bar.removeAttribute('value'); label.textContent = t.saving; };
					xhr.onload = function () {
						if (/[?&]ncat_sent=1/.test(xhr.responseURL || '')) { location.href = xhr.responseURL + '#ncat-report'; return; }
						document.open(); document.write(xhr.responseText); document.close(); // The form again, with what to fix.
					};
					xhr.onerror = function () { busy = false; sendBtn.disabled = false; bar.value = 0; label.textContent = t.failed; };
					xhr.send(fd);
				});
			});
		}
		pattern.addEventListener('change', showMarks);
		area.addEventListener('change', filterKnown);
		showMarks(); filterKnown();
	})();
	</script>
	<?php
	ncat_footer_script( ob_get_clean() );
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
	/* Photo viewer (0.1.4): large on desktop, full screen on phones. */
	.ncat-form .ncat-zoom{position:relative;flex:none;display:block;padding:0!important;margin:0!important;border:0!important;background:none!important;box-shadow:none!important;cursor:zoom-in;line-height:0;border-radius:4px}
	.ncat-form .ncat-zoom::after{content:"";position:absolute;right:3px;bottom:3px;width:16px;height:16px;border-radius:50%;background:rgba(0,0,0,.6) url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 16 16'%3E%3Ccircle cx='7' cy='7' r='4' fill='none' stroke='white' stroke-width='1.6'/%3E%3Cpath d='M10 10l3 3' stroke='white' stroke-width='1.6'/%3E%3C/svg%3E") center/12px no-repeat}
	.ncat-viewer{border:0;padding:0;border-radius:8px;width:min(900px,92vw);max-width:92vw;max-height:92vh;background:#fff;color:#222;overflow:auto}
	.ncat-viewer::backdrop{background:rgba(0,0,0,.8)}
	.ncat-viewer,.ncat-viewer *{box-sizing:border-box}
	.ncat-viewer-in{position:relative;display:flex;flex-direction:column;gap:10px;padding:12px}
	.ncat-viewer-in > *{min-width:0}
	.ncat-viewer-main{display:block;width:100%;max-width:100%;height:auto!important;max-height:70vh;object-fit:contain;background:#111;border-radius:4px}
	.ncat-viewer-thumbs{display:flex;gap:6px;overflow-x:auto}
	.ncat-viewer-thumbs img{width:64px;height:64px!important;object-fit:cover;border-radius:4px;cursor:pointer;opacity:.6;flex:none}
	.ncat-viewer-thumbs img.on{opacity:1;outline:2px solid #2271b1}
	.ncat-viewer-actions{display:flex;gap:8px;flex-wrap:wrap}
	.ncat-viewer-actions button{padding:10px 18px;font-size:1em;cursor:pointer}
	.ncat-viewer-close{position:absolute;top:16px;right:16px;z-index:1;width:40px;height:40px;border-radius:50%!important;border:0!important;background:rgba(0,0,0,.65)!important;color:#fff!important;font-size:26px!important;line-height:1!important;padding:0!important;cursor:pointer}
	@media (max-width:600px){
		.ncat-viewer{width:100%;max-width:100%;height:100%;max-height:100%;margin:0;border-radius:0;background:#000;color:#fff}
		.ncat-viewer-in{min-height:100%;box-sizing:border-box;justify-content:center;padding:10px}
		.ncat-viewer-main{max-height:calc(100dvh - 190px);border-radius:0}
		.ncat-viewer-actions button{flex:1}
	}
	.ncat-notice{border-left:4px solid;padding:8px 14px;margin:0 0 16px;background:#f7f7f7}
	.ncat-ok{border-color:#00a32a}.ncat-error{border-color:#d63638}
	.ncat-submit{padding:10px 22px;font-size:1em;cursor:pointer}
	.ncat-turnstile{margin:0 0 8px}
	/* Chosen photos and the sending bar (0.1.4). */
	.ncat-previews{display:flex;flex-wrap:wrap;gap:8px;margin:-4px 0 12px}
	.ncat-prev{position:relative;width:96px;text-align:center;font-size:.8em;color:#666}
	.ncat-prev img,.ncat-prev-name{display:block;width:96px;height:96px!important;object-fit:cover;border-radius:6px;background:#eee;overflow:hidden;word-break:break-all;font-size:.8em;line-height:1.2}
	.ncat-prev-bad img{opacity:.4}.ncat-prev-bad .ncat-prev-note{color:#b32d2e}
	.ncat-form .ncat-prev-x{position:absolute;top:4px;right:4px;width:26px;height:26px;border-radius:50%!important;border:0!important;padding:0!important;background:rgba(0,0,0,.65)!important;color:#fff!important;font-size:18px!important;line-height:1!important;cursor:pointer}
	.ncat-progress{display:flex;align-items:center;gap:10px;margin:-6px 0 12px}
	.ncat-progress progress{width:200px;max-width:50%;height:12px}
	.ncat-submit[disabled]{opacity:.6;cursor:wait}
	</style>
	<?php
}
