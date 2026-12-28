<?php

namespace ZionBuilder\Account;

use ZionBuilder\Plugin;

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
	return;
}

/**
 * Connect flow: builds the dashboard /connect URL (authorization code + PKCE) and handles the callback.
 */
class Connect {
	const TRANSIENT_PREFIX = 'zionbuilder_connect_';
	const TRANSIENT_TTL    = 600;

	/**
	 * Account client.
	 *
	 * @var Account
	 */
	private $account = null;

	public function __construct( Account $account ) {
		$this->account = $account;

		add_action( 'admin_init', [ $this, 'maybe_handle_callback' ] );
	}

	/**
	 * Builds the dashboard connect URL and keeps the PKCE verifier and return URL in a short-lived transient.
	 *
	 * @param string $return_to Admin URL to return to after the callback.
	 * @param bool   $popup     Whether the connect flow runs in a popup window.
	 *
	 * @return string
	 */
	public function get_connect_url( $return_to = '', $popup = false ) {
		$return_to = $this->sanitize_return_to( $return_to );
		$popup     = (bool) $popup;
		$state     = wp_generate_password( 32, false );
		$verifier  = wp_generate_password( 64, false );
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- PKCE S256 code challenge is base64url encoded.
		$challenge = rtrim( strtr( base64_encode( hash( 'sha256', $verifier, true ) ), '+/', '-_' ), '=' );

		set_transient(
			$this->get_transient_key( $state ),
			[
				'state'     => $state,
				'verifier'  => $verifier,
				'return_to' => $return_to,
				'mode'      => $popup ? 'popup' : 'full',
			],
			self::TRANSIENT_TTL
		);

		$args = [
			'site_url'              => home_url(),
			'site_name'             => get_bloginfo( 'name' ),
			'return_url'            => rawurlencode( $this->get_callback_url( $popup ) ),
			'state'                 => $state,
			'code_challenge'        => $challenge,
			'code_challenge_method' => 'S256',
			'plugin_version'        => Plugin::instance()->get_version(),
			'pro_version'           => $this->get_pro_version(),
		];

		return add_query_arg( $args, trailingslashit( $this->account->get_account_url() ) . 'connect' );
	}

	/**
	 * Handles the dashboard redirect back to the site.
	 *
	 * The callback is recognised either by the zionbuilder-connect=callback flag or, when the dashboard (or an
	 * older callback URL) drops that flag, by code and state on the Zion Builder admin page.
	 *
	 * @return void
	 */
	public function maybe_handle_callback() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- The OAuth state is verified against the stored transient.
		$is_callback_flag = isset( $_GET['zionbuilder-connect'] ) && 'callback' === sanitize_text_field( wp_unslash( $_GET['zionbuilder-connect'] ) );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read only to identify the callback request; verified against the state transient below.
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- The OAuth code is verified by the token exchange below.
		$code = isset( $_GET['code'] ) ? sanitize_text_field( wp_unslash( $_GET['code'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- The OAuth state is verified against the stored transient below.
		$state = isset( $_GET['state'] ) ? sanitize_text_field( wp_unslash( $_GET['state'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Verified against the state transient below (dashboard cancel).
		$dashboard_error = isset( $_GET['error'] ) ? sanitize_key( wp_unslash( $_GET['error'] ) ) : '';

		$is_implicit_callback = Plugin::PLUGIN_SLUG === $page && '' !== $state && ( '' !== $code || '' !== $dashboard_error );

		if ( ! $is_callback_flag && ! $is_implicit_callback ) {
			return;
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			if ( $is_callback_flag ) {
				wp_die( esc_html__( 'You do not have permissions to connect this site.', 'zionbuilder' ) );
			}

			return;
		}

		$stored = false;

		if ( '' !== $state ) {
			$key    = $this->get_transient_key( $state );
			$stored = get_transient( $key );
			delete_transient( $key );
		}

		// Only a state that matches the transient stored for this user starts a token exchange; ignore other requests.
		if ( ! is_array( $stored ) || empty( $stored['state'] ) || empty( $stored['verifier'] ) || ! hash_equals( (string) $stored['state'], $state ) ) {
			return;
		}

		$return_to = $this->sanitize_return_to( '' );

		if ( ! empty( $stored['return_to'] ) ) {
			$return_to = $this->sanitize_return_to( $stored['return_to'] );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only check of the popup mode flag in the callback URL.
		$popup_requested = isset( $_GET['zionbuilder-connect-popup'] ) && '1' === sanitize_text_field( wp_unslash( $_GET['zionbuilder-connect-popup'] ) );
		$is_popup        = $popup_requested && isset( $stored['mode'] ) && 'popup' === $stored['mode'];

		// The dashboard cancelled the connection (error=access_denied&state=)
		if ( '' !== $dashboard_error ) {
			$this->finish( $is_popup, $return_to, 'error', $dashboard_error );
		}

		if ( '' === $code ) {
			$this->finish( $is_popup, $return_to, 'error', 'missing_code' );
		}

		$response = $this->account->request(
			'POST',
			'/v1/connect/token',
			[
				'code'          => $code,
				'code_verifier' => $stored['verifier'],
				'site_url'      => home_url(),
			],
			false
		);

		if ( is_wp_error( $response ) ) {
			$error_code = $response->get_error_code();

			if ( ! in_array( $error_code, [ 'invalid_grant', 'invalid_response' ], true ) ) {
				$error_code = 'token_exchange_failed';
			}

			$this->finish( $is_popup, $return_to, 'error', $error_code );
		}

		$token   = isset( $response['token'] ) ? (string) $response['token'] : '';
		$website = isset( $response['website'] ) && is_array( $response['website'] ) ? $response['website'] : [];
		$user    = isset( $response['user'] ) && is_array( $response['user'] ) ? $response['user'] : [];

		if ( '' === $token ) {
			$this->finish( $is_popup, $return_to, 'error', 'invalid_response' );
		}

		$this->account->set_connection(
			$token,
			isset( $website['id'] ) ? $website['id'] : '',
			isset( $user['email'] ) ? $user['email'] : '',
			isset( $user['name'] ) ? $user['name'] : ''
		);

		// A license the owner chose on the connect page comes with its key, once. Without Pro it waits for Pro here.
		$license = isset( $response['license'] ) && is_array( $response['license'] ) ? $response['license'] : [];
		if ( ! empty( $license['key'] ) ) {
			License::store_license_data( (string) $license['key'], $license );
		}

		// The same response carries the plan and beta setting, so connecting needs no other request.
		$this->account->heartbeat->store_plan( $this->account->sanitize_plan( isset( $response['plan'] ) ? $response['plan'] : null ) );
		$this->account->store_beta_updates( ! empty( $response['beta_updates'] ) );

		$this->finish( $is_popup, $return_to, 'success' );
	}

	/**
	 * Only same-host admin URLs are accepted as return targets.
	 *
	 * @param string $return_to
	 *
	 * @return string
	 */
	public function sanitize_return_to( $return_to ) {
		$default = admin_url( sprintf( 'admin.php?page=%s', Plugin::PLUGIN_SLUG ) );

		if ( ! is_string( $return_to ) || '' === trim( $return_to ) ) {
			return $default;
		}

		$return_to = esc_url_raw( $return_to );
		$parts     = wp_parse_url( $return_to );
		$home      = wp_parse_url( home_url() );

		if ( ! is_array( $parts ) || empty( $parts['host'] ) || ! is_array( $home ) || empty( $home['host'] ) ) {
			return $default;
		}

		if ( strtolower( $parts['host'] ) !== strtolower( $home['host'] ) ) {
			return $default;
		}

		if ( empty( $parts['scheme'] ) || ! in_array( strtolower( $parts['scheme'] ), [ 'http', 'https' ], true ) ) {
			return $default;
		}

		return $return_to;
	}

	/**
	 * Callback URL on this site (the dashboard redirects here with code and state).
	 *
	 * @param bool $popup Whether the connect flow runs in a popup window.
	 *
	 * @return string
	 */
	private function get_callback_url( $popup = false ) {
		$args = [
			'page'                => Plugin::PLUGIN_SLUG,
			'zionbuilder-connect' => 'callback',
		];

		if ( $popup ) {
			$args['zionbuilder-connect-popup'] = '1';
		}

		return add_query_arg(
			$args,
			admin_url( 'admin.php' )
		);
	}

	/**
	 * @return string
	 */
	private function get_pro_version() {
		return defined( 'ZIONBUILDER_PRO_VERSION' ) ? (string) ZIONBUILDER_PRO_VERSION : '';
	}

	/**
	 * @param string $state
	 *
	 * @return string
	 */
	private function get_transient_key( $state ) {
		return self::TRANSIENT_PREFIX . md5( get_current_user_id() . '|' . $state );
	}

	/**
	 * Finishes the callback: logs failures in debug mode, then renders the popup result page or redirects back.
	 *
	 * @param bool   $is_popup
	 * @param string $return_to
	 * @param string $status
	 * @param string $error
	 *
	 * @return void
	 */
	private function finish( $is_popup, $return_to, $status, $error = '' ) {
		if ( 'error' === $status && defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions -- Opt-in debug logging; only the error code is logged, no user data.
			error_log( sprintf( '[ZionBuilder account connect] %s', '' !== $error ? $error : 'unknown_error' ) );
		}

		if ( $is_popup ) {
			$this->render_popup_result( $return_to, $status, $error );
			exit;
		}

		$this->redirect_with_status( $return_to, $status, $error );
	}

	/**
	 * Minimal page shown in the popup: notifies the opener and closes itself.
	 *
	 * @param string $return_to
	 * @param string $status
	 * @param string $error
	 *
	 * @return void
	 */
	private function render_popup_result( $return_to, $status, $error = '' ) {
		$success = 'success' === $status;
		$title   = $success
			? __( 'Your site is connected to Zion Builder', 'zionbuilder' )
			: __( 'Your site could not be connected', 'zionbuilder' );
		$lead    = $success
			? __( 'Your Zion Builder account is linked to this WordPress site. You can close this window.', 'zionbuilder' )
			: $this->get_error_message( $error );
		// The account as the account endpoint reports it, so the opener needs no second request.
		$account_data = $success ? $this->account->get_data() : null;
		$payload      = wp_json_encode(
			[
				'type'    => 'zionbuilder-connect',
				'status'  => $success ? 'success' : 'error',
				'error'   => $success ? '' : $error,
				'account' => $account_data,
			],
			JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
		);
		$origin       = wp_json_encode(
			$this->get_site_origin(),
			JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
		);

		$site_name     = get_bloginfo( 'name' );
		$site_host     = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		$site_icon     = has_site_icon() ? get_site_icon_url( 64 ) : '';
		$account       = $success ? $this->account->get_user() : null;
		$account       = is_array( $account ) ? $account : [];
		$account_name  = isset( $account['name'] ) ? (string) $account['name'] : '';
		$account_email = isset( $account['email'] ) ? (string) $account['email'] : '';
		$account_label = '' !== $account_name ? $account_name : $account_email;
		$account_sub   = '' !== $account_name ? $account_email : '';
		$avatar        = $this->get_initial( $account_label );

		if ( ! $success ) {
			$account_label = __( 'No account connected', 'zionbuilder' );
			$account_sub   = '';
			$avatar        = '?';
		}

		$plan_line = $success ? $this->get_plan_summary( $this->account->get_plan() ) : '';

		if ( ! headers_sent() ) {
			nocache_headers();
			status_header( 200 );
			header( 'Content-Type: text/html; charset=utf-8' );
		}
		?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?php echo esc_html__( 'Zion Builder', 'zionbuilder' ); ?></title>
<style>
:root{color-scheme:light dark}
body{margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;box-sizing:border-box;padding:1rem;background:Canvas;color:CanvasText;font-family:system-ui,-apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif;-webkit-font-smoothing:antialiased}
.zb-connect-card{width:100%;max-width:26rem;box-sizing:border-box;padding:2rem;border:1px solid color-mix(in srgb,CanvasText 14%,transparent);border-radius:.75rem}
.zb-connect-card h1{margin:0 0 .5rem;font-family:ui-serif,Georgia,Cambria,"Times New Roman",serif;font-size:1.625rem;font-weight:500;line-height:1.2;text-align:center}
.zb-connect-lead{margin:0 0 1.5rem;font-size:.875rem;line-height:1.5;text-align:center;color:color-mix(in srgb,CanvasText 65%,transparent)}
.zb-connect-link{display:flex;align-items:center;gap:.5rem;padding:1rem;border:1px solid color-mix(in srgb,CanvasText 14%,transparent);border-radius:.5rem}
.zb-connect-party{display:flex;flex:1 1 0;flex-direction:column;align-items:center;gap:.25rem;min-width:0;text-align:center}
.zb-connect-mark{display:flex;align-items:center;justify-content:center;width:2.5rem;height:2.5rem;margin-bottom:.25rem;overflow:hidden;border-radius:9999px;background:color-mix(in srgb,CanvasText 10%,transparent);font-size:1rem;font-weight:600}
.zb-connect-mark img{width:100%;height:100%;object-fit:cover}
.zb-connect-name{max-width:100%;font-size:.875rem;font-weight:600;overflow-wrap:anywhere}
.zb-connect-muted{max-width:100%;font-size:.75rem;color:color-mix(in srgb,CanvasText 50%,transparent);overflow-wrap:anywhere}
.zb-connect-bridge{display:flex;flex:0 0 auto;align-items:center;gap:.375rem;width:4.5rem}
.zb-connect-line{flex:1 1 0;border-top:1px dashed color-mix(in srgb,CanvasText 30%,transparent)}
.zb-connect-icon{display:flex;flex:0 0 auto;align-items:center;justify-content:center;width:1.75rem;height:1.75rem;border:1px solid color-mix(in srgb,CanvasText 14%,transparent);border-radius:9999px}
.zb-connect-icon svg{width:.875rem;height:.875rem;fill:none;stroke:currentColor;stroke-width:2;stroke-linecap:round;stroke-linejoin:round}
.zb-connect-plan{margin:1rem 0 0;font-size:.875rem;line-height:1.5;text-align:center}
.zb-connect-divider{height:0;margin:1.5rem 0;border:0;border-top:1px solid color-mix(in srgb,CanvasText 14%,transparent)}
.zb-connect-primary{display:block;width:100%;box-sizing:border-box;padding:.625rem 1rem;border:0;border-radius:.375rem;background:CanvasText;color:Canvas;font:inherit;font-size:.875rem;font-weight:500;text-align:center;cursor:pointer}
.zb-connect-primary:hover{opacity:.9}
.zb-connect-secondary{display:block;margin-top:.5rem;padding:.5rem;font-size:.875rem;text-align:center;text-decoration:none;color:color-mix(in srgb,CanvasText 65%,transparent);cursor:pointer}
.zb-connect-secondary:not([hidden]){display:block}
.zb-connect-secondary:hover{color:CanvasText}
.zb-connect-primary:focus-visible,.zb-connect-secondary:focus-visible{outline:2px solid CanvasText;outline-offset:2px}
.zb-connect-footer{margin:1.5rem 0 0;font-size:.75rem;text-align:center;color:color-mix(in srgb,CanvasText 50%,transparent)}
</style>
</head>
<body>
<main class="zb-connect-card">
<h1><?php echo esc_html( $title ); ?></h1>
<p class="zb-connect-lead"><?php echo esc_html( $lead ); ?></p>
<div class="zb-connect-link">
	<div class="zb-connect-party">
		<span class="zb-connect-mark">
			<?php if ( '' !== $site_icon ) : ?>
				<img src="<?php echo esc_url( $site_icon ); ?>" alt="">
			<?php else : ?>
				<?php echo esc_html( $this->get_initial( $site_name ) ); ?>
			<?php endif; ?>
		</span>
		<span class="zb-connect-name"><?php echo esc_html( $site_name ); ?></span>
		<?php if ( '' !== $site_host ) : ?>
			<span class="zb-connect-muted"><?php echo esc_html( $site_host ); ?></span>
		<?php endif; ?>
	</div>
	<span class="zb-connect-bridge" aria-hidden="true">
		<span class="zb-connect-line"></span>
		<span class="zb-connect-icon"><svg viewBox="0 0 24 24"><path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71"/><path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71"/></svg></span>
		<span class="zb-connect-line"></span>
	</span>
	<div class="zb-connect-party">
		<span class="zb-connect-mark"><?php echo esc_html( $avatar ); ?></span>
		<span class="zb-connect-name"><?php echo esc_html( $account_label ); ?></span>
		<?php if ( '' !== $account_sub ) : ?>
			<span class="zb-connect-muted"><?php echo esc_html( $account_sub ); ?></span>
		<?php endif; ?>
	</div>
</div>
		<?php if ( '' !== $plan_line ) : ?>
		<p class="zb-connect-plan"><?php echo esc_html( $plan_line ); ?></p>
		<?php endif; ?>
<hr class="zb-connect-divider">
<button type="button" class="zb-connect-primary" id="zb-connect-close"><?php echo esc_html__( 'Close window', 'zionbuilder' ); ?></button>
<a class="zb-connect-secondary" id="zb-connect-back" href="<?php echo esc_url( $return_to ); ?>" hidden><?php echo esc_html__( 'Return to your site', 'zionbuilder' ); ?></a>
<p class="zb-connect-footer">&copy; <?php echo esc_html( wp_date( 'Y' ) ); ?> Zion Builder</p>
</main>
<script>
(function () {
	var payload = <?php echo $payload; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON encoded with HEX flags. ?>;
	var targetOrigin = <?php echo $origin; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON encoded with HEX flags. ?>;
	var backLink = document.getElementById('zb-connect-back');
	var closeButton = document.getElementById('zb-connect-close');

	if (closeButton) {
		closeButton.addEventListener('click', function () {
			window.close();
		});
	}

	if (window.opener && !window.opener.closed) {
		try {
			window.opener.postMessage(payload, targetOrigin);
		} catch (error) {}
		window.setTimeout(function () {
			window.close();
		}, 400);
		return;
	}

	if (backLink) {
		backLink.hidden = false;
	}
})();
</script>
</body>
</html>
		<?php
	}

	/**
	 * One-line summary of the plan that is activated for this site (empty when there is no plan).
	 *
	 * @param array|null $plan
	 *
	 * @return string
	 */
	private function get_plan_summary( $plan ) {
		if ( ! is_array( $plan ) || empty( $plan['name'] ) ) {
			return '';
		}

		$name      = (string) $plan['name'];
		$expires   = isset( $plan['expires'] ) ? (string) $plan['expires'] : '';
		$timestamp = '' !== $expires ? strtotime( $expires ) : false;

		if ( false === $timestamp ) {
			/* translators: %s: Plan name, e.g. Zion Builder Pro. */
			return sprintf( __( '%s is activated on this site.', 'zionbuilder' ), $name );
		}

		/* translators: 1: Plan name, e.g. Zion Builder Pro. 2: Expiry date. */
		return sprintf( __( '%1$s is activated on this site until %2$s.', 'zionbuilder' ), $name, date_i18n( get_option( 'date_format' ), $timestamp ) );
	}

	/**
	 * First letter of a name or email, uppercased, used as a placeholder avatar.
	 *
	 * @param string $text
	 *
	 * @return string
	 */
	private function get_initial( $text ) {
		if ( '' === $text ) {
			return '?';
		}

		$first = function_exists( 'mb_substr' ) ? mb_substr( $text, 0, 1 ) : substr( $text, 0, 1 );

		return function_exists( 'mb_strtoupper' ) ? mb_strtoupper( $first ) : strtoupper( $first );
	}

	/**
	 * Human-readable message for a connect error code (shown in the popup result page).
	 *
	 * @param string $error
	 *
	 * @return string
	 */
	private function get_error_message( $error ) {
		switch ( $error ) {
			case 'access_denied':
				return __( 'The connection was cancelled in your Zion Builder account.', 'zionbuilder' );
			case 'invalid_state':
				return __( 'The sign-in session has expired. Please try again.', 'zionbuilder' );
			case 'missing_code':
				return __( 'The sign-in did not return an authorization code. Please try again.', 'zionbuilder' );
			case 'invalid_grant':
				return __( 'The authorization code is invalid or has expired. Please try again.', 'zionbuilder' );
			case 'token_exchange_failed':
				return __( 'The website could not complete the connection to your Zion Builder account. Please try again.', 'zionbuilder' );
			case 'invalid_response':
				return __( 'The server returned an unexpected response. Please try again.', 'zionbuilder' );
			default:
				return __( 'The website could not be connected to your account. Please try again.', 'zionbuilder' );
		}
	}

	/**
	 * Origin of this WordPress site (scheme, host and port), used as targetOrigin for the opener message.
	 *
	 * @return string
	 */
	private function get_site_origin() {
		$parts = wp_parse_url( home_url() );

		if ( ! is_array( $parts ) || empty( $parts['scheme'] ) || empty( $parts['host'] ) ) {
			return '';
		}

		$origin = $parts['scheme'] . '://' . $parts['host'];

		if ( ! empty( $parts['port'] ) ) {
			$origin .= ':' . $parts['port'];
		}

		return $origin;
	}

	/**
	 * Redirects back to the stored return URL with the connect result in the query string.
	 *
	 * @param string $return_to
	 * @param string $status
	 * @param string $error
	 *
	 * @return void
	 */
	private function redirect_with_status( $return_to, $status, $error = '' ) {
		$parts = explode( '#', $return_to, 2 );
		// Drop the one-time code and state so reloading the clean return URL does not repeat the exchange.
		$url = remove_query_arg( [ 'code', 'state' ], $parts[0] );
		$url = add_query_arg(
			[
				'zionbuilder-connect'       => $status,
				'zionbuilder-connect-error' => '' !== $error ? $error : false,
			],
			$url
		);

		if ( isset( $parts[1] ) ) {
			$url .= '#' . $parts[1];
		}

		wp_safe_redirect( $url );
		exit;
	}
}
