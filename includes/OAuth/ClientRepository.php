<?php
/**
 * OAuth 2.1 client storage and dynamic client registration.
 *
 * @package SOKKET
 */

namespace SOKKET\OAuth;

use SOKKET\Auth\ToolModes;

defined( 'ABSPATH' ) || exit;

/**
 * Stores OAuth clients, whether self-registered (RFC 7591) or admin-created.
 *
 * @since 1.1.0
 */
class ClientRepository {

	const CLIENT_ID_PREFIX = 'sokket_c_';
	const SECRET_PREFIX    = 'sokket_cs_';
	const MAX_REDIRECTS    = 10;

	/**
	 * Clients table name (with prefix).
	 *
	 * @since 1.1.0
	 * @return string
	 */
	public static function table() {
		global $wpdb;

		return $wpdb->prefix . 'sokket_oauth_clients';
	}

	/**
	 * Register a client.
	 *
	 * @since 1.1.0
	 *
	 * @param array $args {
	 *     Client details.
	 *
	 *     @type string $client_name   Human-readable name.
	 *     @type array  $redirect_uris Allowed redirect URIs.
	 *     @type bool   $confidential  Whether to issue a client secret.
	 *     @type int    $created_by    User id that created it, 0 for self-registration.
	 * }
	 * @return array|\WP_Error Client record including the plaintext secret when confidential.
	 */
	public function create( array $args ) {
		global $wpdb;

		$name = isset( $args['client_name'] ) ? sanitize_text_field( $args['client_name'] ) : '';
		if ( '' === $name ) {
			$name = __( 'Unnamed client', 'sokket-site-connector-for-mcp' );
		}

		$uris = isset( $args['redirect_uris'] ) && is_array( $args['redirect_uris'] ) ? $args['redirect_uris'] : array();
		$uris = $this->sanitize_redirect_uris( $uris );

		if ( is_wp_error( $uris ) ) {
			return $uris;
		}

		$confidential = ! empty( $args['confidential'] );
		$client_id    = self::CLIENT_ID_PREFIX . bin2hex( random_bytes( 16 ) );
		$secret       = '';
		$secret_hash  = '';

		if ( $confidential ) {
			$secret      = self::SECRET_PREFIX . bin2hex( random_bytes( 32 ) );
			$secret_hash = hash( 'sha256', $secret );
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Custom OAuth table; no core API exists.
		$result = $wpdb->insert(
			self::table(),
			array(
				'client_id'          => $client_id,
				'client_secret_hash' => $secret_hash,
				'client_name'        => $name,
				'redirect_uris'      => wp_json_encode( $uris ),
				// No choice made yet: ToolModes has the defaults. Clients from before 1.9.0 hold null.
				'tool_modes'         => '{}',
				'is_confidential'    => $confidential ? 1 : 0,
				'created_by'         => isset( $args['created_by'] ) ? absint( $args['created_by'] ) : 0,
				'created_at'         => current_time( 'mysql', true ),
			),
			array( '%s', '%s', '%s', '%s', '%s', '%d', '%d', '%s' )
		);

		if ( false === $result ) {
			return new \WP_Error( 'sokket_client_create_failed', __( 'Failed to register the client.', 'sokket-site-connector-for-mcp' ) );
		}

		return array(
			'id'            => (int) $wpdb->insert_id,
			'client_id'     => $client_id,
			'client_secret' => $secret,
			'client_name'   => $name,
			'redirect_uris' => $uris,
			'confidential'  => $confidential,
		);
	}

	/**
	 * Validate and normalize a set of redirect URIs.
	 *
	 * OAuth 2.1 requires exact-match redirect URIs. Plaintext HTTP is refused
	 * except on loopback, which native clients need.
	 *
	 * @since 1.1.0
	 *
	 * @param array $uris Candidate URIs.
	 * @return array|\WP_Error
	 */
	private function sanitize_redirect_uris( array $uris ) {
		$clean = array();

		foreach ( $uris as $uri ) {
			if ( ! is_string( $uri ) || '' === trim( $uri ) ) {
				continue;
			}

			$uri   = trim( $uri );
			$parts = wp_parse_url( $uri );

			if ( ! is_array( $parts ) || empty( $parts['scheme'] ) ) {
				return new \WP_Error( 'sokket_invalid_redirect_uri', __( 'Redirect URIs must be absolute.', 'sokket-site-connector-for-mcp' ) );
			}

			// Fragments are never permitted on a redirect URI.
			if ( isset( $parts['fragment'] ) ) {
				return new \WP_Error( 'sokket_invalid_redirect_uri', __( 'Redirect URIs must not contain a fragment.', 'sokket-site-connector-for-mcp' ) );
			}

			$scheme = strtolower( $parts['scheme'] );
			$host   = isset( $parts['host'] ) ? strtolower( $parts['host'] ) : '';

			// Schemes that would turn a redirect into script execution.
			if ( in_array( $scheme, array( 'javascript', 'data', 'vbscript', 'file', 'about' ), true ) ) {
				return new \WP_Error( 'sokket_invalid_redirect_uri', __( 'That redirect URI scheme is not allowed.', 'sokket-site-connector-for-mcp' ) );
			}

			if ( 'http' === $scheme && ! in_array( $host, array( 'localhost', '127.0.0.1', '[::1]', '::1' ), true ) ) {
				return new \WP_Error( 'sokket_invalid_redirect_uri', __( 'Plaintext HTTP redirect URIs are only allowed on loopback addresses.', 'sokket-site-connector-for-mcp' ) );
			}

			$clean[] = $uri;

			if ( count( $clean ) >= self::MAX_REDIRECTS ) {
				break;
			}
		}

		if ( array() === $clean ) {
			return new \WP_Error( 'sokket_invalid_redirect_uri', __( 'At least one valid redirect URI is required.', 'sokket-site-connector-for-mcp' ) );
		}

		return array_values( array_unique( $clean ) );
	}

	/**
	 * Fetch a client by its public client id.
	 *
	 * @since 1.1.0
	 *
	 * @param string $client_id Client id.
	 * @return array|false
	 */
	public function get( $client_id ) {
		global $wpdb;

		if ( ! is_string( $client_id ) || '' === $client_id ) {
			return false;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom OAuth table.
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE client_id = %s', self::table(), $client_id ), ARRAY_A );

		if ( ! is_array( $row ) ) {
			return false;
		}

		$row['redirect_uris'] = json_decode( (string) $row['redirect_uris'], true );
		if ( ! is_array( $row['redirect_uris'] ) ) {
			$row['redirect_uris'] = array();
		}

		return $row;
	}

	/**
	 * Whether a redirect URI exactly matches one registered for the client.
	 *
	 * @since 1.1.0
	 *
	 * @param array  $client Client row.
	 * @param string $uri    Redirect URI from the request.
	 * @return bool
	 */
	public function redirect_uri_allowed( array $client, $uri ) {
		if ( ! is_string( $uri ) || '' === $uri ) {
			return false;
		}

		foreach ( $client['redirect_uris'] as $registered ) {
			if ( hash_equals( (string) $registered, $uri ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Verify a client secret against the stored hash.
	 *
	 * @since 1.1.0
	 *
	 * @param array  $client Client row.
	 * @param string $secret Presented secret.
	 * @return bool
	 */
	public function verify_secret( array $client, $secret ) {
		if ( empty( $client['client_secret_hash'] ) ) {
			return false;
		}

		if ( ! is_string( $secret ) || '' === $secret ) {
			return false;
		}

		return hash_equals( (string) $client['client_secret_hash'], hash( 'sha256', $secret ) );
	}

	/**
	 * Record that a client was used.
	 *
	 * @since 1.1.0
	 *
	 * @param string $client_id Client id.
	 * @return void
	 */
	public function touch( $client_id ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom OAuth table; throttled write.
		$wpdb->query(
			$wpdb->prepare(
				'UPDATE %i SET last_used_at = UTC_TIMESTAMP() WHERE client_id = %s AND (last_used_at IS NULL OR last_used_at < DATE_SUB(UTC_TIMESTAMP(), INTERVAL 5 MINUTE))',
				self::table(),
				$client_id
			)
		);
	}

	/**
	 * List clients for the admin screen.
	 *
	 * @since 1.1.0
	 * @return array
	 */
	public function all() {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom OAuth table; admin listing.
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY id DESC LIMIT 200', self::table() ), ARRAY_A );

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Set what a client may do with each write tool.
	 *
	 * @since 1.9.0
	 *
	 * @param int   $id    Row id.
	 * @param array $modes Tool name => mode, see ToolModes.
	 * @return bool
	 */
	public function update_modes( $id, array $modes ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom OAuth table.
		return false !== $wpdb->update( self::table(), array( 'tool_modes' => wp_json_encode( (object) ToolModes::sanitize( $modes ) ) ), array( 'id' => absint( $id ) ), array( '%s' ), array( '%d' ) );
	}

	/**
	 * Delete a client and every code and token issued to it.
	 *
	 * @since 1.1.0
	 *
	 * @param int $id Row id.
	 * @return bool
	 */
	public function delete( $id ) {
		global $wpdb;

		$id = absint( $id );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom OAuth table.
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT client_id FROM %i WHERE id = %d', self::table(), $id ), ARRAY_A );

		if ( ! is_array( $row ) ) {
			return false;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom OAuth table.
		$wpdb->delete( TokenRepository::tokens_table(), array( 'client_id' => $row['client_id'] ), array( '%s' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom OAuth table.
		$wpdb->delete( TokenRepository::codes_table(), array( 'client_id' => $row['client_id'] ), array( '%s' ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom OAuth table.
		return (bool) $wpdb->delete( self::table(), array( 'id' => $id ), array( '%d' ) );
	}
}
