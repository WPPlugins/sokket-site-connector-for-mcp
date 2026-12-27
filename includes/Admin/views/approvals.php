<?php
/**
 * Approvals page: calls that wait for a decision.
 *
 * @package SOKKET
 *
 * @var array $connection_labels Connection key => name.
 */

defined( 'ABSPATH' ) || exit;

/**
 * Renders the waiting calls.
 *
 * @since 1.9.0
 *
 * @param array $connection_labels Connection key => name.
 */
do_action( 'sokket_render_approvals', $connection_labels );
