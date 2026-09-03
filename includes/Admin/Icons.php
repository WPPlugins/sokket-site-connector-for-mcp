<?php
/**
 * Inline SVG icons for the admin UI.
 *
 * @package SOKKET
 */

namespace SOKKET\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * Stroke-based 24x24 icons that inherit currentColor.
 *
 * Kept as a static class rather than procedural helpers so the plugin stays
 * autoloader-only (PSR-4) with no functions file to include.
 *
 * @since 1.1.0
 */
final class Icons {

	/**
	 * Icon path data, keyed by name.
	 *
	 * @since 1.1.0
	 * @return array<string,string>
	 */
	private static function paths() {
		return array(
			'plug'        => '<path d="M9 2v6"/><path d="M15 2v6"/><path d="M6 8h12v3a6 6 0 0 1-6 6 6 6 0 0 1-6-6z"/><path d="M12 17v5"/>',
			'activity'    => '<path d="M22 12h-4l-3 9L9 3l-3 9H2"/>',
			'link'        => '<path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71"/><path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71"/>',
			'key'         => '<path d="M21 2l-2 2"/><path d="M15.5 8.5L19 5"/><circle cx="8.5" cy="15.5" r="5.5"/><path d="M12.4 11.6L19 5l2 2-2 2 2 2-3 3-2-2"/>',
			'shield'      => '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><path d="M9 12l2 2 4-4"/>',
			'settings'    => '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"/>',
			'help'        => '<circle cx="12" cy="12" r="9"/><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"/><line x1="12" y1="17" x2="12.01" y2="17"/>',
			'book'        => '<path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"/>',
			'box'         => '<path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/><polyline points="3.27 6.96 12 12.01 20.73 6.96"/><line x1="12" y1="22.08" x2="12" y2="12"/>',
			'arrow-right' => '<line x1="5" y1="12" x2="19" y2="12"/><path d="M12 5l7 7-7 7"/>',
			'check'       => '<path d="M20 6L9 17l-5-5"/>',
			'tool'        => '<path d="M14.7 6.3a4 4 0 0 1 5 5l-9.3 9.3a2.1 2.1 0 0 1-3-3l9.3-9.3z"/><path d="M9 4a3 3 0 0 0-3 3l-3 3 4 4"/>',
		);
	}

	/**
	 * Render an inline SVG icon.
	 *
	 * @since 1.1.0
	 *
	 * @param string $name Icon name.
	 * @return string SVG markup, or an empty string when the name is unknown.
	 */
	public static function get( $name ) {
		$paths = self::paths();

		if ( ! isset( $paths[ $name ] ) ) {
			return '';
		}

		return '<svg class="sokket-icon sokket-icon--' . esc_attr( $name ) . '" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $paths[ $name ] . '</svg>';
	}

	/**
	 * Allowed HTML for passing icon markup through wp_kses().
	 *
	 * @since 1.1.0
	 * @return array
	 */
	public static function kses() {
		$attrs = array(
			'class'           => true,
			'width'           => true,
			'height'          => true,
			'viewbox'         => true,
			'fill'            => true,
			'stroke'          => true,
			'stroke-width'    => true,
			'stroke-linecap'  => true,
			'stroke-linejoin' => true,
			'aria-hidden'     => true,
			'focusable'       => true,
		);

		return array(
			'svg'      => $attrs,
			'g'        => $attrs,
			'path'     => array(
				'd'    => true,
				'fill' => true,
			),
			'circle'   => array(
				'cx'   => true,
				'cy'   => true,
				'r'    => true,
				'fill' => true,
			),
			'rect'     => array(
				'x'      => true,
				'y'      => true,
				'width'  => true,
				'height' => true,
				'rx'     => true,
				'fill'   => true,
			),
			'line'     => array(
				'x1' => true,
				'y1' => true,
				'x2' => true,
				'y2' => true,
			),
			'polyline' => array( 'points' => true ),
			'polygon'  => array( 'points' => true ),
		);
	}
}
