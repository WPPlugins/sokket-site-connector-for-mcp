<?php
/**
 * JSON-RPC 2.0 helpers.
 *
 * @package SOKKET
 */

namespace SOKKET\Rest;

defined( 'ABSPATH' ) || exit;

/**
 * Parses and builds JSON-RPC 2.0 messages.
 *
 * @since 1.0.0
 */
final class JsonRpc {

	// Standard JSON-RPC 2.0 error codes.
	const PARSE_ERROR      = -32700;
	const INVALID_REQUEST  = -32600;
	const METHOD_NOT_FOUND = -32601;
	const INVALID_PARAMS   = -32602;
	const INTERNAL_ERROR   = -32603;

	// Implementation-defined server error codes (reserved range -32000 to -32099).
	const UNAUTHORIZED = -32001;
	const FORBIDDEN    = -32003;

	/**
	 * Parse a raw request body into one message or a batch of messages.
	 *
	 * @since 1.0.0
	 *
	 * @param string $raw_body Raw JSON request body.
	 * @return array|\WP_Error Normalized message, list of messages (batch), or WP_Error.
	 */
	public static function parse( $raw_body ) {
		$data = json_decode( $raw_body, true );

		if ( null === $data || ! is_array( $data ) ) {
			return new \WP_Error( 'sokket_parse_error', 'Parse error', array( 'json_rpc_code' => self::PARSE_ERROR ) );
		}

		// A batch is a JSON array: sequential, integer-keyed.
		$is_batch = array() === $data || array_keys( $data ) === range( 0, count( $data ) - 1 );

		if ( ! $is_batch ) {
			return self::validate_message( $data );
		}

		if ( array() === $data ) {
			return new \WP_Error( 'sokket_invalid_request', 'Empty batch is not allowed', array( 'json_rpc_code' => self::INVALID_REQUEST ) );
		}

		$messages = array();
		foreach ( $data as $item ) {
			$messages[] = self::validate_message( $item );
		}

		return array( 'batch' => $messages );
	}

	/**
	 * Validate one decoded message.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $data Decoded message.
	 * @return array|\WP_Error Normalized message or WP_Error.
	 */
	private static function validate_message( $data ) {
		if ( ! is_array( $data ) || ! isset( $data['jsonrpc'] ) || '2.0' !== $data['jsonrpc'] ) {
			return new \WP_Error( 'sokket_invalid_request', 'Invalid Request', array( 'json_rpc_code' => self::INVALID_REQUEST ) );
		}

		if ( empty( $data['method'] ) || ! is_string( $data['method'] ) ) {
			return new \WP_Error( 'sokket_invalid_request', 'Missing or invalid method', array( 'json_rpc_code' => self::INVALID_REQUEST ) );
		}

		if ( array_key_exists( 'id', $data ) && ! is_string( $data['id'] ) && ! is_int( $data['id'] ) && ! is_float( $data['id'] ) ) {
			return new \WP_Error( 'sokket_invalid_request', 'Request id must be a string or number', array( 'json_rpc_code' => self::INVALID_REQUEST ) );
		}

		$message = array(
			'method' => $data['method'],
			'params' => isset( $data['params'] ) && is_array( $data['params'] ) ? $data['params'] : array(),
		);

		if ( array_key_exists( 'id', $data ) ) {
			$message['id'] = $data['id'];
		}

		return $message;
	}

	/**
	 * Whether a normalized message is a notification (has no id).
	 *
	 * @since 1.0.0
	 *
	 * @param array $message Normalized message.
	 * @return bool
	 */
	public static function is_notification( array $message ) {
		return ! array_key_exists( 'id', $message );
	}

	/**
	 * Build a success response object.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $id     Request id.
	 * @param mixed $result Result payload.
	 * @return array
	 */
	public static function success( $id, $result ) {
		return array(
			'jsonrpc' => '2.0',
			'id'      => $id,
			'result'  => $result,
		);
	}

	/**
	 * Build an error response object.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed  $id      Request id (null when unknown).
	 * @param int    $code    JSON-RPC error code.
	 * @param string $message Error message.
	 * @param mixed  $data    Optional additional data.
	 * @return array
	 */
	public static function error( $id, $code, $message, $data = null ) {
		$error = array(
			'code'    => (int) $code,
			'message' => $message,
		);

		if ( null !== $data ) {
			$error['data'] = $data;
		}

		return array(
			'jsonrpc' => '2.0',
			'id'      => $id,
			'error'   => $error,
		);
	}

	/**
	 * Convert a WP_Error carrying a json_rpc_code into an error response.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed     $id        Request id.
	 * @param \WP_Error $wp_error  Error with optional json_rpc_code data key.
	 * @return array
	 */
	public static function from_wp_error( $id, \WP_Error $wp_error ) {
		$data = $wp_error->get_error_data();
		$code = is_array( $data ) && isset( $data['json_rpc_code'] ) ? (int) $data['json_rpc_code'] : self::INTERNAL_ERROR;

		return self::error( $id, $code, $wp_error->get_error_message() );
	}
}
