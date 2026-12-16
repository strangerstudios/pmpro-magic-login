<?php
/**
 * Core passwordless magic login functionality.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Enqueue styles and scripts on login pages.
 *
 * Assets are enqueued early on recognized login pages and on demand for forms
 * rendered elsewhere, such as PMPro login widgets.
 *
 * @since 1.0
 *
 * @param bool $force Whether to enqueue assets outside a recognized login page.
 * @return void
 */
function pmpro_ml_enqueue_scripts( $force = false ) {
	if ( ! $force && function_exists( 'pmpro_is_login_page' ) && ! pmpro_is_login_page() ) {
		return;
	}

	if ( wp_script_is( 'pmpro-magic-login', 'enqueued' ) ) {
		return;
	}

	wp_enqueue_style(
		'pmpro-magic-login',
		PMPRO_MAGIC_LOGIN_URL . 'css/pmpro-magic-login.css',
		array(),
		PMPRO_MAGIC_LOGIN_VERSION
	);

	wp_enqueue_script(
		'pmpro-magic-login',
		PMPRO_MAGIC_LOGIN_URL . 'js/pmpro-magic-login.js',
		array( 'jquery' ),
		PMPRO_MAGIC_LOGIN_VERSION,
		true
	);

	$login_url = add_query_arg( array( 'action' => 'pmpro_magic_login' ), wp_login_url() );

	wp_localize_script( 'pmpro-magic-login', 'pmpro_magic_login_js', array( 'login_url' => $login_url ) );
}
add_action( 'login_enqueue_scripts', 'pmpro_ml_enqueue_scripts' );
add_action( 'wp_enqueue_scripts', 'pmpro_ml_enqueue_scripts' );

/**
 * Inject the "Email Me a Login Link" button into the login form.
 *
 * @since 1.0
 *
 * @return void
 */
function pmpro_ml_add_login_button() {
	pmpro_ml_enqueue_scripts( true );

	$button_class = 'pmpro_btn pmpro_btn-primary';
	if ( current_filter() === 'login_form' ) {
		$button_class = 'button button-primary button-hero';
	}

	$element_class = function_exists( 'pmpro_get_element_class' ) ? pmpro_get_element_class( $button_class ) : $button_class;
	?>
	<div id="pmpro-magic-login">
		<span class="pmpro-login-or-separator"></span>
		<button type="button" value="#" class="<?php echo esc_attr( $element_class ); ?>" id="pmpro-magic-login-button">
			<?php esc_html_e( 'Email Me a Login Link', 'pmpro-magic-login' ); ?>
		</button>
		<input type="hidden" name="pmpro_magic_login_nonce" id="pmpro_magic_login_nonce"
			value="<?php echo esc_attr( wp_create_nonce( 'pmpro_magic_login' ) ); ?>" />
	</div>
	<?php
}
add_action( 'login_form', 'pmpro_ml_add_login_button' );

/**
 * Inject the "Email Me a Login Link" button into forms built with wp_login_form().
 *
 * login_form_middle is a filter, so the button HTML must be returned rather
 * than echoed. Echoing here prints the button outside of the <form> element
 * and discards any content that other plugins added to the filter.
 *
 * @since 1.0.2
 *
 * @param string $content Content to display inside the login form. Default empty.
 * @return string $content Content to display inside the login form.
 */
function pmpro_ml_login_form_middle( $content ) {
	ob_start();
	pmpro_ml_add_login_button();
	return $content . ob_get_clean();
}
add_filter( 'login_form_middle', 'pmpro_ml_login_form_middle' );

/**
 * Handle the "pmpro_magic_login" action on wp-login.php.
 *
 * Validates the form, sends the email, and shows a confirmation message.
 * 
 * This uses the dynamic login_form_{$action} hook to show the message.
 *
 * @since 1.0
 *
 * @return void
 */
function pmpro_ml_handle_wp_login_submission() {
	if ( pmpro_ml_process_form_submission() === false ) {
		// Show why the request failed instead of wp-login.php's "password field is empty" error.
		// Other errors, such as a CAPTCHA or lockout notice from another plugin, are kept.
		add_filter( 'wp_login_errors', function( $errors ) {
			$errors->remove( 'empty_username' );
			$errors->remove( 'empty_password' );
			$errors->add( 'pmpro_magic_login_failed', '<strong>' . esc_html__( 'Error:', 'pmpro-magic-login' ) . '</strong> ' . esc_html__( 'Your login link request could not be processed. Please try again.', 'pmpro-magic-login' ) );
			return $errors;
		} );
		return;
	}

	add_filter( 'login_message', function() {
		return sprintf(
			'<p class="message">%s <a href="%s">%s</a></p>',
			esc_html__( "If an account exists for this email address, you'll receive a login link shortly. This link will expire in 15 minutes.", 'pmpro-magic-login' ),
			esc_url( wp_login_url() ),
			esc_html__( 'Click here to go back to login.', 'pmpro-magic-login' )
		);
	} );

	add_action( 'login_head', function() {
		?>
		<style>
			#loginform,
			#nav,
			#backtoblog,
			#login_error {
				display: none !important;
			}
		</style>
		<?php
	} );
}
add_action( 'login_form_pmpro_magic_login', 'pmpro_ml_handle_wp_login_submission' );

/**
 * Process a login link request from a frontend login form.
 *
 * The button posts to wp_login_url(), which PMPro points at its own login page, so
 * the request arrives here rather than at wp-login.php. This covers PMPro's login
 * forms and any other form built with wp_login_form(). It runs on template_redirect,
 * before any output, so pmpro_ml_set_browser_cookie() can still send its cookie.
 * The result is stored for pmpro_ml_handle_frontend_login_submission() to show.
 *
 * @since 1.0.3
 *
 * @return void
 */
function pmpro_ml_process_frontend_login_submission() {
	global $pmpro_ml_frontend_link_sent;

	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- nonce verified inside pmpro_ml_process_form_submission().
	if ( ! isset( $_REQUEST['action'] ) || 'pmpro_magic_login' !== $_REQUEST['action'] ) {
		return;
	}
	// phpcs:enable WordPress.Security.NonceVerification.Recommended

	$pmpro_ml_frontend_link_sent = pmpro_ml_process_form_submission();
}
add_action( 'template_redirect', 'pmpro_ml_process_frontend_login_submission' );

/**
 * Show the confirmation message after a login link request from a frontend login form.
 *
 * Injects a JS confirmation message in place of the form. The request itself is
 * processed earlier by pmpro_ml_process_frontend_login_submission().
 *
 * @since 1.0
 * @since 1.0.3 Only prints the message. The request is processed on template_redirect.
 *
 * @return void
 */
function pmpro_ml_handle_frontend_login_submission() {
	global $pmpro_ml_frontend_link_sent;

	if ( false === $pmpro_ml_frontend_link_sent ) {
		?>
		<script>
		jQuery(document).ready(function($) {
			$('.pmpro_card_content').first().prepend(
				'<div role="alert" class="pmpro_message pmpro_error" id="pmpro_magic_login_error">' +
				'<?php echo esc_js( __( 'Your login link request could not be processed. Please try again.', 'pmpro-magic-login' ) ); ?>' +
				'</div>'
			);
		});
		</script>
		<?php
	} elseif ( ! empty( $pmpro_ml_frontend_link_sent ) ) {
		$login_url = function_exists( 'pmpro_login_url' ) ? pmpro_login_url() : wp_login_url();
		?>
		<script>
		jQuery(document).ready(function($) {
			$('.pmpro_card_content #pmpro-magic-login').closest('form').remove();
			$('.pmpro_card_actions').remove();
			$('.pmpro_card_content').prepend(
				'<div class="pmpro_message" id="pmpro_magic_login_confirmation">' +
				'<?php echo esc_js( __( "If an account exists for this email address, you'll receive a login link shortly. This link will expire in 15 minutes.", 'pmpro-magic-login' ) ); ?> ' +
				'<a href="<?php echo esc_url( $login_url ); ?>">' +
				'<?php echo esc_js( __( 'Click here to go back to login.', 'pmpro-magic-login' ) ); ?>' +
				'</a></div>'
			);
		});
		</script>
		<?php
	}
}
add_action( 'wp_footer', 'pmpro_ml_handle_frontend_login_submission' );

/**
 * Validate the nonce, look up the user, generate a token, and send the email.
 *
 * @since 1.0
 *
 * @return bool True on success (or duplicate or rate-limited request), false if the nonce is missing or invalid.
 */
function pmpro_ml_process_form_submission() {
	if ( ! isset( $_REQUEST['pmpro_magic_login_nonce'] ) ) {
		return false;
	}

	if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_REQUEST['pmpro_magic_login_nonce'] ) ), 'pmpro_magic_login' ) ) {
		return false;
	}

	$login_input = isset( $_REQUEST['log'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['log'] ) ) : '';

	if ( is_email( $login_input ) ) {
		$user = get_user_by( 'email', sanitize_email( $login_input ) );
	} else {
		$user = get_user_by( 'login', $login_input );
	}

	$user_id = $user ? $user->ID : 0;
	if ( $user_id <= 0 ) {
		// Return true to avoid leaking whether the account exists.
		return true;
	}

	$nonce_value = sanitize_text_field( wp_unslash( $_REQUEST['pmpro_magic_login_nonce'] ) );

	// Prevent duplicate sends within the same 5-minute window.
	if ( get_transient( 'pmpro_ml_sent_' . $user_id ) === $nonce_value ) {
		return true;
	}

	// Rate limit: one email per user per 5 minutes.
	// Return true so the member sees the usual message and it isn't revealed whether the account exists.
	if ( get_transient( 'pmpro_ml_last_sent_' . $user_id ) ) {
		return true;
	}
	set_transient( 'pmpro_ml_last_sent_' . $user_id, time(), 5 * MINUTE_IN_SECONDS );

	// Generate token and build login link.
	$login_token = pmpro_login_generate_login_token( $user_id );

	// Remember this browser so the link logs in without a click when opened here.
	pmpro_ml_set_browser_cookie( $user_id );
	$redirect_to = pmpro_ml_get_redirect_to();
	$login_link  = add_query_arg( 'pmpro_magic_login_token', $login_token, home_url() );
	if ( ! empty( $redirect_to ) ) {
		$login_link = add_query_arg( 'redirect_to', rawurlencode( $redirect_to ), $login_link );
	}

	// Send email. This automatically supports older PMPro versions < 3.4.
	$email = new PMPro_Email_Template_Login_Link( $user, $login_link );
	$email->send();

	set_transient( 'pmpro_ml_sent_' . $user_id, $nonce_value, 5 * MINUTE_IN_SECONDS );

	return true;
}

/**
 * Generate a 30-character HMAC-SHA256 login token and store its hash in user meta.
 *
 * @since 1.0
 * @since 1.0.5 Only a SHA-256 hash of the token is stored, so the stored value can't be used to log in.
 *
 * @param int $user_id WordPress user ID.
 * @return string The generated token, or empty string on failure.
 */
function pmpro_login_generate_login_token( $user_id ) {
	if ( $user_id <= 0 ) {
		return '';
	}

	$code          = wp_generate_password( 20, false );
	$login_token   = substr( hash_hmac( 'sha256', $code, (string) $user_id ), 0, 30 );
	$login_expires = time() + ( 15 * MINUTE_IN_SECONDS );

	update_user_meta( $user_id, 'pmpro_magic_login_token', hash( 'sha256', $login_token ) );
	update_user_meta( $user_id, 'pmpro_magic_login_expires', $login_expires );

	return $login_token;
}

/**
 * Validate the login token, then either show the confirm page or log the user in.
 *
 * When the member opens the emailed link in the same browser they requested it from,
 * that browser carries the cookie set by pmpro_ml_set_browser_cookie() and the member
 * is logged in right away.
 *
 * Any other request that opens the link (a different browser or device, or an email
 * link scanner such as Microsoft Safe Links, which fetches every link in an email
 * before the member sees it) only gets a "Log In" button, and the token stays unused.
 * The token is used only when that button is submitted (a POST request). Scanners
 * don't carry the cookie or submit forms, so they can no longer use up the token.
 *
 * @since 1.0
 * @since 1.0.3 Opening the link without the requesting browser's cookie requires a button click (POST) to log in.
 *
 * @return void
 */
function pmpro_ml_authenticate_via_token() {
	if ( is_user_logged_in() ) {
		return;
	}

	$request_method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : 'GET';

	// phpcs:disable WordPress.Security.NonceVerification -- magic login tokens are self-authenticating; a nonce is not applicable here.
	if ( 'POST' === $request_method && isset( $_POST['pmpro_magic_login_token'] ) ) {
		$is_confirmed = true;
		$token        = sanitize_text_field( wp_unslash( $_POST['pmpro_magic_login_token'] ) );
	} elseif ( isset( $_GET['pmpro_magic_login_token'] ) ) {
		$is_confirmed = false; // Set to true below when this is the browser that requested the link.
		$token        = sanitize_text_field( wp_unslash( $_GET['pmpro_magic_login_token'] ) );
	} else {
		return;
	}
	// phpcs:enable WordPress.Security.NonceVerification

	// Tokens are always 30 lowercase hex characters. Reject anything else before the lookup.
	// WP_User_Query ignores an empty meta_value, so an empty token would otherwise match any user with a pending link.
	if ( ! preg_match( '/^[0-9a-f]{30}$/', $token ) ) {
		wp_die( esc_html__( 'Invalid login link.', 'pmpro-magic-login' ), '', array( 'response' => 403 ) );
	}

	// Only a hash of the token is stored, so look the user up by the hash.
	$token_hash = hash( 'sha256', $token );

	$user_query = new WP_User_Query( array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key,WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- querying by indexed token meta is required for token-based auth.
		'meta_key'    => 'pmpro_magic_login_token', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
		'meta_value'  => $token_hash, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
		'number'      => 1,
		'count_total' => false,
	) );

	$users = $user_query->get_results();
	if ( empty( $users ) ) {
		wp_die( esc_html__( 'Invalid login link.', 'pmpro-magic-login' ), '', array( 'response' => 403 ) );
	}

	$user    = $users[0];
	$user_id = $user->ID;

	// Confirm the stored hash matches exactly. The database comparison may ignore case or trailing spaces.
	if ( ! hash_equals( (string) get_user_meta( $user_id, 'pmpro_magic_login_token', true ), $token_hash ) ) {
		wp_die( esc_html__( 'Invalid login link.', 'pmpro-magic-login' ), '', array( 'response' => 403 ) );
	}

	$expires = (int) get_user_meta( $user_id, 'pmpro_magic_login_expires', true );
	if ( time() > $expires ) {
		delete_user_meta( $user_id, 'pmpro_magic_login_token' );
		delete_user_meta( $user_id, 'pmpro_magic_login_expires' );
		delete_user_meta( $user_id, 'pmpro_magic_login_browser' );
		delete_transient( 'pmpro_ml_last_sent_' . $user_id );
		wp_die( esc_html__( 'Login link has expired. Please request a new one.', 'pmpro-magic-login' ), '', array( 'response' => 410 ) );
	}

	// The browser that requested the link logs in on a plain GET, with no click.
	if ( ! $is_confirmed && 'GET' === $request_method && pmpro_ml_browser_cookie_matches( $user_id ) ) {
		$is_confirmed = true;
	}

	// Any other request that opens the link only shows the confirm button. The token is not used yet.
	if ( ! $is_confirmed ) {
		pmpro_ml_show_confirm_page( $token, pmpro_ml_get_redirect_to() );
	}

	// Authenticate the user.
	wp_set_auth_cookie( $user_id, true, is_ssl() );

	// Clean up the used token and the browser cookie.
	delete_user_meta( $user_id, 'pmpro_magic_login_token' );
	delete_user_meta( $user_id, 'pmpro_magic_login_expires' );
	delete_user_meta( $user_id, 'pmpro_magic_login_browser' );
	pmpro_ml_clear_browser_cookie();
	delete_transient( 'pmpro_ml_sent_' . $user_id );
	delete_transient( 'pmpro_ml_last_sent_' . $user_id );

	// Fire the standard wp_login action so 2FA/reCAPTCHA plugins can intercept.
	do_action( 'wp_login', $user->user_login, $user ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- intentionally firing the core wp_login action as part of the authentication flow.

	// Determine redirect destination.
	$redirect_to = pmpro_ml_get_redirect_to();

	if ( function_exists( 'pmpro_login_redirect' ) ) {
		$redirect_url = pmpro_login_redirect( $redirect_to, '', $user );
	} elseif ( ! empty( $redirect_to ) ) {
		$redirect_url = $redirect_to;
	} else {
		$redirect_url = admin_url();
	}

	// Match wp-login.php's single-site rule: users who can't edit posts go to their profile instead of the dashboard.
	// wp-login.php's form always sends redirect_to=/wp-admin/, so links requested there land here.
	if ( ( empty( $redirect_url ) || 'wp-admin/' === $redirect_url || admin_url() === $redirect_url ) && ! $user->has_cap( 'edit_posts' ) ) {
		$redirect_url = $user->has_cap( 'read' ) ? admin_url( 'profile.php' ) : home_url();
	}

	wp_safe_redirect( $redirect_url );
	exit;
}
add_action( 'init', 'pmpro_ml_authenticate_via_token' );

/**
 * Show the "Log In" confirm page for a valid login link, then exit.
 *
 * Uses wp_die() with a 200 status so the page works with any theme, the same way
 * WordPress shows its own "Are you sure?" confirm pages. wp_die() also sends
 * no-cache headers, so page caches don't store the page.
 *
 * @since 1.0.3
 *
 * @param string $token       The login token from the link.
 * @param string $redirect_to Where to send the member after logging in, if set.
 * @return void
 */
function pmpro_ml_show_confirm_page( $token, $redirect_to = '' ) {
	$title = __( 'Log In', 'pmpro-magic-login' );

	$message  = '<h1>' . esc_html( $title ) . '</h1>';
	$message .= '<p>' . esc_html__( 'Click the button below to finish logging in.', 'pmpro-magic-login' ) . '</p>';
	$message .= '<form method="post" action="' . esc_url( home_url( '/' ) ) . '">';
	$message .= '<input type="hidden" name="pmpro_magic_login_token" value="' . esc_attr( $token ) . '" />';
	if ( ! empty( $redirect_to ) ) {
		$message .= '<input type="hidden" name="redirect_to" value="' . esc_attr( $redirect_to ) . '" />';
	}
	$message .= '<p><button type="submit" class="button button-large">' . esc_html( $title ) . '</button></p>';
	$message .= '</form>';

	wp_die( $message, esc_html( $title ), array( 'response' => 200 ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- every part of $message is escaped above.
}

/**
 * Get the redirect_to value from the current request.
 *
 * Used when building the login link, on the confirm page, and after logging in,
 * so all three read it the same way. The confirm page sends it back in a hidden
 * field, so it is read from $_REQUEST to cover both GET and POST.
 *
 * @since 1.0.3
 *
 * @return string The sanitized redirect URL, or an empty string if not set.
 */
function pmpro_ml_get_redirect_to() {
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- redirect_to is a standard WP parameter; callers verify the nonce or token.
	$redirect_to = ( ! empty( $_REQUEST['redirect_to'] ) && is_string( $_REQUEST['redirect_to'] ) ) ? esc_url_raw( wp_unslash( $_REQUEST['redirect_to'] ) ) : '';
	// phpcs:enable WordPress.Security.NonceVerification.Recommended

	return $redirect_to;
}

/**
 * Remember the browser that requested a login link.
 *
 * Sets a random cookie in the requesting browser and stores a hash of it on the
 * user, so pmpro_ml_authenticate_via_token() can log the member in without a click
 * when they open the link in that same browser. The cookie expires with the link.
 *
 * Does nothing if output has already started, since the cookie can't be sent then.
 * The link still works; it just shows the confirm button.
 *
 * @since 1.0.3
 *
 * @param int $user_id WordPress user ID the login link was generated for.
 * @return void
 */
function pmpro_ml_set_browser_cookie( $user_id ) {
	if ( headers_sent() ) {
		delete_user_meta( $user_id, 'pmpro_magic_login_browser' );
		return;
	}

	$key     = bin2hex( random_bytes( 32 ) );
	$expires = (int) get_user_meta( $user_id, 'pmpro_magic_login_expires', true );

	update_user_meta( $user_id, 'pmpro_magic_login_browser', hash( 'sha256', $key ) );

	setcookie(
		PMPRO_MAGIC_LOGIN_BROWSER_COOKIE,
		$key,
		array(
			'expires'  => $expires,
			'path'     => COOKIEPATH,
			'domain'   => COOKIE_DOMAIN,
			'secure'   => is_ssl(),
			'httponly' => true,
			'samesite' => 'Lax', // Sent when the member clicks the link in their email.
		)
	);
}

/**
 * Check whether the current request comes from the browser that requested the user's login link.
 *
 * @since 1.0.3
 *
 * @param int $user_id WordPress user ID the login link belongs to.
 * @return bool
 */
function pmpro_ml_browser_cookie_matches( $user_id ) {
	if ( empty( $_COOKIE[ PMPRO_MAGIC_LOGIN_BROWSER_COOKIE ] ) ) {
		return false;
	}

	$stored_hash = (string) get_user_meta( $user_id, 'pmpro_magic_login_browser', true );
	if ( '' === $stored_hash ) {
		return false;
	}

	$key = sanitize_text_field( wp_unslash( $_COOKIE[ PMPRO_MAGIC_LOGIN_BROWSER_COOKIE ] ) );

	return hash_equals( $stored_hash, hash( 'sha256', $key ) );
}

/**
 * Remove the browser cookie once the login link has been used.
 *
 * @since 1.0.3
 *
 * @return void
 */
function pmpro_ml_clear_browser_cookie() {
	if ( headers_sent() || ! isset( $_COOKIE[ PMPRO_MAGIC_LOGIN_BROWSER_COOKIE ] ) ) {
		return;
	}

	setcookie(
		PMPRO_MAGIC_LOGIN_BROWSER_COOKIE,
		'',
		array(
			'expires'  => time() - YEAR_IN_SECONDS,
			'path'     => COOKIEPATH,
			'domain'   => COOKIE_DOMAIN,
			'secure'   => is_ssl(),
			'httponly' => true,
			'samesite' => 'Lax',
		)
	);
}

/**
 * Delete expired login tokens if there are any.
 *
 * Hooked to PMPro's quarter-hourly cron if available, otherwise uses the WP-Cron event registered on activation.
 *
 * @since 1.0
 *
 * @return void
 */
function pmpro_ml_cleanup_expired_tokens() {
	$user_query = new WP_User_Query( array(
		'meta_key'     => 'pmpro_magic_login_expires',
		'meta_value'   => time(),
		'meta_compare' => '<',
		'number'       => 50,
		'count_total'  => false,
	) );

	foreach ( $user_query->get_results() as $user ) {
		$uid = $user->ID;
		delete_user_meta( $uid, 'pmpro_magic_login_token' );
		delete_user_meta( $uid, 'pmpro_magic_login_expires' );
		delete_user_meta( $uid, 'pmpro_magic_login_browser' );
		delete_transient( 'pmpro_ml_sent_' . $uid );
		delete_transient( 'pmpro_ml_last_sent_' . $uid );
	}
}
add_action( 'pmpro_schedule_quarter_hourly', 'pmpro_ml_cleanup_expired_tokens' );

/**
 * Don't log login link emails.
 *
 * The email body holds a working login token, and the PMPro email log can be read by
 * any user with the pmpro_reports capability, not just admins.
 *
 * Runs late so a site that logs every email (a `__return_true` callback) can't turn it back on.
 *
 * @since 1.0.5
 *
 * @param bool  $should_log Whether to log this email.
 * @param array $email_data Basic email data, including the template slug.
 * @return bool
 */
function pmpro_ml_should_log_email( $should_log, $email_data ) {
	if ( ! empty( $email_data['template'] ) && 'login_link' === $email_data['template'] ) {
		return false;
	}
	return $should_log;
}
add_filter( 'pmpro_should_log_email', 'pmpro_ml_should_log_email', 99, 2 );

/**
 * Ignore the To, CC and BCC template settings for login link emails.
 *
 * A login link logs in whoever opens it, so it should only ever go to the account it is for.
 *
 * @since 1.0.5
 *
 * @return string An empty string, so PMPro sends to the account owner only.
 */
function pmpro_ml_ignore_login_link_recipients() {
	return '';
}
add_filter( 'pre_option_pmpro_email_login_link_to', 'pmpro_ml_ignore_login_link_recipients' );
add_filter( 'pre_option_pmpro_email_login_link_cc', 'pmpro_ml_ignore_login_link_recipients' );
add_filter( 'pre_option_pmpro_email_login_link_bcc', 'pmpro_ml_ignore_login_link_recipients' );

/**
 * Only let administrators save the Login Link email template.
 *
 * Other roles with the pmpro_emailtemplates capability could otherwise edit the body
 * to send the login link somewhere else (for example, in an image URL).
 *
 * This assumes PMPro's save_template_data AJAX request is the only way to save
 * email templates. If PMPro adds another way, this check will need to cover it too.
 *
 * @since 1.0.5
 *
 * @return void
 */
function pmpro_ml_restrict_login_link_template_save() {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only denies the request; PMPro checks the nonce before saving.
	$template = isset( $_REQUEST['template'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['template'] ) ) : '';
	if ( 'login_link' === $template && ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Only administrators can edit the Login Link email template.', 'pmpro-magic-login' ) );
	}
}
add_action( 'wp_ajax_pmpro_email_templates_save_template_data', 'pmpro_ml_restrict_login_link_template_save', 1 );

/**
 * Put the login link into the email body, then take it out of the email variables.
 *
 * PMPro adds the email header and footer after this runs, then fills in variables
 * again. With the login link no longer available as a variable, only the Login Link
 * template body (which only administrators can edit) can include it. In the header
 * and footer, the variable shows the regular login page URL, as in every other email.
 *
 * @since 1.0.5
 *
 * @param PMProEmail $email The email being sent.
 * @return PMProEmail
 */
function pmpro_ml_limit_login_link_to_email_body( $email ) {
	if ( empty( $email->template ) || 'login_link' !== $email->template || ! is_array( $email->data ) || empty( $email->data['login_link'] ) ) {
		return $email;
	}

	// PMPro has already filled in !!login_link!! in the body. Fill in {{ login_link }} here too.
	$login_link  = $email->data['login_link'];
	$email->body = preg_replace_callback(
		'/\{\{\s*login_link\s*\}\}/',
		function () use ( $login_link ) {
			return $login_link;
		},
		$email->body
	);

	$email->data['login_link'] = ! empty( $email->data['login_url'] ) ? $email->data['login_url'] : wp_login_url();

	// PMPro has also already filled in !!login_link!! in the subject. Keep the login link out of the subject.
	$email->subject = str_replace( $login_link, $email->data['login_link'], $email->subject );

	return $email;
}
add_filter( 'pmpro_email_filter', 'pmpro_ml_limit_login_link_to_email_body' );

/**
 * Mark the login link user meta as protected.
 *
 * WordPress and some plugins check this before showing or editing a user's meta.
 * PMPro's email variables don't, which is why only a hash of the token is stored.
 *
 * @since 1.0.5
 *
 * @param bool   $protected Whether the meta key is protected.
 * @param string $meta_key  The meta key.
 * @param string $meta_type The type of object the meta is for, such as post or user.
 * @return bool
 */
function pmpro_ml_is_protected_meta( $protected, $meta_key, $meta_type ) {
	if ( 'user' === $meta_type && in_array( $meta_key, array( 'pmpro_magic_login_token', 'pmpro_magic_login_expires', 'pmpro_magic_login_browser' ), true ) ) {
		return true;
	}
	return $protected;
}
add_filter( 'is_protected_meta', 'pmpro_ml_is_protected_meta', 10, 3 );

/**
 * Reset the Login Link email template once when updating to 1.0.5.
 *
 * Before 1.0.5, any role that could edit email templates could save the Login Link
 * template's subject, body and recipients. Those saved settings are removed so the
 * email goes back to its defaults. Administrators can customize it again.
 *
 * @since 1.0.5
 *
 * @return void
 */
function pmpro_ml_reset_login_link_template() {
	if ( get_option( 'pmpro_magic_login_template_reset' ) ) {
		return;
	}

	foreach ( array( 'subject', 'body', 'to', 'cc', 'bcc' ) as $setting ) {
		delete_option( 'pmpro_email_login_link_' . $setting );
	}
	delete_transient( 'pmproet_login_link' );

	update_option( 'pmpro_magic_login_template_reset', 1 );
}
add_action( 'init', 'pmpro_ml_reset_login_link_template' );
