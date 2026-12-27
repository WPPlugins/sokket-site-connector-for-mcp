<?php
/**
 * Stops a rehearsed call.
 *
 * @package SOKKET
 */

namespace SOKKET\Approvals;

defined( 'ABSPATH' ) || exit;

/**
 * Thrown when a rehearsed call is about to change something.
 *
 * @since 1.9.0
 */
final class Halt extends \Exception {}
