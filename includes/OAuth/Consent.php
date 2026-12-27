<?php
/**
 * OAuth 2.1 authorization endpoint and consent screen.
 *
 * @package SOKKET
 */

namespace SOKKET\OAuth;

use SOKKET\Auth\ToolModes;
use SOKKET\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Handles the authorization request: authenticates the WordPress user,
 * asks them to approve the connection, and issues an authorization code.
 *
 * This runs outside the REST API because it needs cookie authentication
 * and a rendered consent screen.
 *
 * @since 1.1.0
 */
class Consent {

	const NONCE_ACTION = 'sokket_oauth_consent';

	/**
	 * Client repository.
	 *
	 * @var ClientRepository
	 */
	private $clients;

	/**
	 * Token repository.
	 *
	 * @var TokenRepository
	 */
	private $tokens;

	/**
	 * Constructor.
	 *
	 * @param ClientRepository $clients Client repository.
	 * @param TokenRepository  $tokens  Token repository.
	 */
	public function __construct( ClientRepository $clients, TokenRepository $tokens ) {
		$this->clients = $clients;
		$this->tokens  = $tokens;
	}

	/**
	 * Hook the authorization endpoint.
	 *
	 * @since 1.1.0
	 * @return void
	 */
	public function register() {
		add_action( 'init', array( $this, 'maybe_handle' ), 0 );
	}

	/**
	 * Dispatch when the request targets the authorization endpoint.
	 *
	 * @since 1.1.0
	 * @return void
	 */
	public function maybe_handle() {
		$uri = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		if ( '' === $uri ) {
			return;
		}

		$path = wp_parse_url( $uri, PHP_URL_PATH );
		if ( ! is_string( $path ) || ! preg_match( '#/' . preg_quote( Discovery::AUTHORIZE_PATH, '#' ) . '/?$#', $path ) ) {
			return;
		}

		if ( ! Settings::is_enabled() || ! Settings::is_oauth_enabled() ) {
			$this->render_error( __( 'This site is not accepting OAuth connections.', 'sokket-site-connector-for-mcp' ) );
		}

		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : 'GET';

		if ( 'POST' === $method ) {
			$this->handle_decision();
		}

		$this->handle_request();
	}

	/**
	 * Read and validate the authorization request parameters.
	 *
	 * @since 1.1.0
	 *
	 * @param array $source Raw parameter source.
	 * @return array Normalized parameters.
	 */
	private function read_params( array $source ) {
		$get = function ( $key ) use ( $source ) {
			return isset( $source[ $key ] ) ? sanitize_text_field( wp_unslash( $source[ $key ] ) ) : '';
		};

		// Redirect URIs are compared byte-for-byte against the registered set,
		// so they are only stripped of control characters here. esc_url_raw()
		// would silently drop the custom schemes native clients register.
		$raw_uri = function ( $key ) use ( $source ) {
			if ( ! isset( $source[ $key ] ) || ! is_string( $source[ $key ] ) ) {
				return '';
			}

			return trim( preg_replace( '/[\x00-\x1F\x7F]/', '', wp_unslash( $source[ $key ] ) ) );
		};

		return array(
			'response_type'         => $get( 'response_type' ),
			'client_id'             => $get( 'client_id' ),
			'redirect_uri'          => $raw_uri( 'redirect_uri' ),
			'scope'                 => $get( 'scope' ),
			'state'                 => $get( 'state' ),
			'code_challenge'        => $get( 'code_challenge' ),
			'code_challenge_method' => $get( 'code_challenge_method' ),
			'resource'              => $raw_uri( 'resource' ),
		);
	}

	/**
	 * Validate the request, returning the client row or ending the response.
	 *
	 * Errors that cannot be attributed to a verified redirect URI are rendered
	 * on screen rather than redirected, as OAuth 2.1 requires.
	 *
	 * @since 1.1.0
	 *
	 * @param array $params Normalized parameters.
	 * @return array Client row.
	 */
	private function validate( array $params ) {
		if ( '' === $params['client_id'] ) {
			$this->render_error( __( 'Missing client_id.', 'sokket-site-connector-for-mcp' ) );
		}

		$client = $this->clients->get( $params['client_id'] );
		if ( ! $client ) {
			$this->render_error( __( 'Unknown client. It may have been removed by an administrator.', 'sokket-site-connector-for-mcp' ) );
		}

		if ( ! $this->clients->redirect_uri_allowed( $client, $params['redirect_uri'] ) ) {
			$this->render_error( __( 'The redirect URI does not match any registered for this client.', 'sokket-site-connector-for-mcp' ) );
		}

		// From here the redirect URI is trusted, so errors go back to the client.
		if ( 'code' !== $params['response_type'] ) {
			$this->redirect_error( $params, 'unsupported_response_type', 'Only the authorization code flow is supported.' );
		}

		if ( '' === $params['code_challenge'] || 'S256' !== $params['code_challenge_method'] ) {
			$this->redirect_error( $params, 'invalid_request', 'PKCE with S256 is required.' );
		}

		if ( '' !== $params['resource'] ) {
			$expected = untrailingslashit( Discovery::resource() );
			if ( untrailingslashit( $params['resource'] ) !== $expected ) {
				$this->redirect_error( $params, 'invalid_target', 'Unknown resource indicator.' );
			}
		}

		return $client;
	}

	/**
	 * Show the consent screen for a GET authorization request.
	 *
	 * @since 1.1.0
	 * @return void
	 */
	private function handle_request() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- OAuth authorization request parameters, validated below.
		$params = $this->read_params( $_GET );
		$client = $this->validate( $params );

		// Cookie authentication; sends the user to wp-login and back.
		if ( ! is_user_logged_in() ) {
			auth_redirect();
		}

		if ( ! $this->user_can_authorize() ) {
			$this->redirect_error( $params, 'access_denied', 'This account may not authorize MCP connections.' );
		}

		$this->render_consent( $client, $params );
	}

	/**
	 * Whether the current user may approve a connection.
	 *
	 * @since 1.1.0
	 * @return bool
	 */
	private function user_can_authorize() {
		/**
		 * Filters whether the current user may authorize an MCP connection.
		 *
		 * @since 1.1.0
		 *
		 * @param bool $can_authorize Whether authorization is permitted.
		 */
		return (bool) apply_filters( 'sokket_oauth_user_can_authorize', current_user_can( 'read' ) );
	}

	/**
	 * Process the approve/deny submission.
	 *
	 * @since 1.1.0
	 * @return void
	 */
	private function handle_decision() {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce checked immediately below.
		$post   = $_POST;
		$nonce  = isset( $post['sokket_nonce'] ) ? sanitize_text_field( wp_unslash( $post['sokket_nonce'] ) ) : '';
		$params = $this->read_params( $post );

		if ( ! wp_verify_nonce( $nonce, self::NONCE_ACTION ) ) {
			$this->render_error( __( 'This authorization form expired. Start the connection again from your client.', 'sokket-site-connector-for-mcp' ) );
		}

		if ( ! is_user_logged_in() || ! $this->user_can_authorize() ) {
			$this->render_error( __( 'You must be signed in to approve a connection.', 'sokket-site-connector-for-mcp' ) );
		}

		$this->validate( $params );

		$decision = isset( $post['sokket_decision'] ) ? sanitize_key( wp_unslash( $post['sokket_decision'] ) ) : 'deny';
		if ( 'approve' !== $decision ) {
			$this->redirect_error( $params, 'access_denied', 'The user declined the connection.' );
		}

		$level     = isset( $post['sokket_level'] ) ? sanitize_key( wp_unslash( $post['sokket_level'] ) ) : 'read';
		$read_only = ( 'full' !== $level );
		$scope     = $read_only
			? Discovery::SCOPE_READ
			: Discovery::SCOPE_READ . ' ' . Discovery::SCOPE_WRITE;

		// A client that asked only for read access cannot be upgraded here.
		if ( '' !== $params['scope'] && false === strpos( $params['scope'], Discovery::SCOPE_WRITE ) ) {
			$read_only = true;
			$scope     = Discovery::SCOPE_READ;
		}

		$code = $this->tokens->create_code(
			array(
				'client_id'    => $params['client_id'],
				'user_id'      => get_current_user_id(),
				'redirect_uri' => $params['redirect_uri'],
				'challenge'    => $params['code_challenge'],
				'scope'        => $scope,
				'read_only'    => $read_only,
				'resource'     => $params['resource'],
			)
		);

		if ( is_wp_error( $code ) ) {
			$this->redirect_error( $params, 'server_error', $code->get_error_message() );
		}

		$args = array( 'code' => $code );
		if ( '' !== $params['state'] ) {
			$args['state'] = $params['state'];
		}

		$this->redirect( add_query_arg( array_map( 'rawurlencode', $args ), $params['redirect_uri'] ) );
	}

	/**
	 * Redirect back to the client with an OAuth error.
	 *
	 * @since 1.1.0
	 *
	 * @param array  $params      Request parameters.
	 * @param string $error       OAuth error code.
	 * @param string $description Human-readable description.
	 * @return void
	 */
	private function redirect_error( array $params, $error, $description ) {
		$args = array(
			'error'             => $error,
			'error_description' => $description,
		);

		if ( '' !== $params['state'] ) {
			$args['state'] = $params['state'];
		}

		$this->redirect( add_query_arg( array_map( 'rawurlencode', $args ), $params['redirect_uri'] ) );
	}

	/**
	 * Send a redirect and stop.
	 *
	 * @since 1.1.0
	 *
	 * @param string $url Destination.
	 * @return void
	 */
	private function redirect( $url ) {
		// Redirect targets are validated against the client's registered URIs,
		// which may point off-site, so wp_redirect() is used deliberately.
		// phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- Destination is an exact-matched registered redirect URI.
		wp_redirect( $url, 302 );
		exit;
	}

	/**
	 * Render the consent screen.
	 *
	 * @since 1.1.0
	 *
	 * @param array $client Client row.
	 * @param array $params Request parameters.
	 * @return void
	 */
	private function render_consent( array $client, array $params ) {
		$user       = wp_get_current_user();
		$write_tool = ! ( '' !== $params['scope'] && false === strpos( $params['scope'], Discovery::SCOPE_WRITE ) );

		$this->page_open( __( 'Authorize connection', 'sokket-site-connector-for-mcp' ) );
		?>
		<h1><?php esc_html_e( 'Authorize connection', 'sokket-site-connector-for-mcp' ); ?></h1>

		<p class="sokket-lead">
			<?php
			printf(
				/* translators: 1: client application name, 2: site name. */
				esc_html__( '%1$s wants to connect to %2$s through the Model Context Protocol.', 'sokket-site-connector-for-mcp' ),
				'<strong>' . esc_html( $client['client_name'] ) . '</strong>',
				'<strong>' . esc_html( get_bloginfo( 'name' ) ) . '</strong>'
			);
			?>
		</p>

		<p class="sokket-user">
			<?php
			printf(
				/* translators: %s: WordPress username. */
				esc_html__( 'It will act as %s and can never exceed that account\'s permissions.', 'sokket-site-connector-for-mcp' ),
				'<strong>' . esc_html( $user->user_login ) . '</strong>'
			);
			?>
		</p>

		<form method="post" action="<?php echo esc_url( Discovery::authorize_url() ); ?>">
			<fieldset class="sokket-levels">
				<legend><?php esc_html_e( 'Access level', 'sokket-site-connector-for-mcp' ); ?></legend>

				<label>
					<input type="radio" name="sokket_level" value="read" checked="checked" />
					<span>
						<strong><?php esc_html_e( 'Read-only', 'sokket-site-connector-for-mcp' ); ?></strong>
						<em><?php esc_html_e( 'Browse posts, search content, and inspect site information. Nothing can be changed.', 'sokket-site-connector-for-mcp' ); ?></em>
					</span>
				</label>

				<?php if ( $write_tool ) : ?>
					<label>
						<input type="radio" name="sokket_level" value="full" />
						<span>
							<strong><?php esc_html_e( 'Full access', 'sokket-site-connector-for-mcp' ); ?></strong>
							<em><?php esc_html_e( 'Everything above, plus creating and updating posts and pages.', 'sokket-site-connector-for-mcp' ); ?></em>
							<?php if ( null !== ToolModes::of_client( $client ) ) : ?>
								<em><?php esc_html_e( 'Some changes, such as deleting, wait for an administrator’s approval.', 'sokket-site-connector-for-mcp' ); ?></em>
							<?php endif; ?>
						</span>
					</label>
				<?php endif; ?>
			</fieldset>

			<?php foreach ( $params as $key => $value ) : ?>
				<input type="hidden" name="<?php echo esc_attr( $key ); ?>" value="<?php echo esc_attr( $value ); ?>" />
			<?php endforeach; ?>
			<?php wp_nonce_field( self::NONCE_ACTION, 'sokket_nonce' ); ?>

			<div class="sokket-actions">
				<button type="submit" name="sokket_decision" value="approve" class="sokket-btn sokket-btn-primary">
					<?php esc_html_e( 'Approve', 'sokket-site-connector-for-mcp' ); ?>
				</button>
				<button type="submit" name="sokket_decision" value="deny" class="sokket-btn">
					<?php esc_html_e( 'Cancel', 'sokket-site-connector-for-mcp' ); ?>
				</button>
			</div>
		</form>

		<p class="sokket-foot">
			<?php esc_html_e( 'You can revoke this connection at any time from the MCP Connector settings.', 'sokket-site-connector-for-mcp' ); ?>
		</p>
		<?php
		$this->page_close();
	}

	/**
	 * Render a terminal error page.
	 *
	 * @since 1.1.0
	 *
	 * @param string $message Message to display.
	 * @return void
	 */
	private function render_error( $message ) {
		status_header( 400 );
		$this->page_open( __( 'Authorization failed', 'sokket-site-connector-for-mcp' ) );
		echo '<h1>' . esc_html__( 'Authorization failed', 'sokket-site-connector-for-mcp' ) . '</h1>';
		echo '<p class="sokket-lead">' . esc_html( $message ) . '</p>';
		$this->page_close();
	}

	/**
	 * Open a standalone HTML page.
	 *
	 * @since 1.1.0
	 *
	 * @param string $title Page title.
	 * @return void
	 */
	private function page_open( $title ) {
		nocache_headers();
		header( 'Content-Type: text/html; charset=utf-8' );
		?>
		<!DOCTYPE html>
		<html <?php language_attributes(); ?>>
		<head>
			<meta charset="<?php bloginfo( 'charset' ); ?>" />
			<meta name="viewport" content="width=device-width, initial-scale=1" />
			<meta name="robots" content="noindex, nofollow" />
			<title><?php echo esc_html( $title ); ?></title>
			<?php
			wp_enqueue_style(
				'sokket-consent',
				SOKKET_PLUGIN_URL . 'assets/css/consent.css',
				array(),
				SOKKET_VERSION
			);
			wp_style_add_data( 'sokket-consent', 'rtl', 'replace' );
			wp_print_styles( array( 'sokket-consent' ) );
			?>
		</head>
		<body class="sokket-consent">
		<main class="sokket-card">
		<?php
	}

	/**
	 * Close the standalone HTML page and stop.
	 *
	 * @since 1.1.0
	 * @return void
	 */
	private function page_close() {
		?>
		</main>
		</body>
		</html>
		<?php
		exit;
	}
}
