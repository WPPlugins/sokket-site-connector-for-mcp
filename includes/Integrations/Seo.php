<?php
/**
 * SEO plugin integration.
 *
 * @package SOKKET
 */

namespace SOKKET\Integrations;

use SOKKET\Tools\SeoTools;

defined( 'ABSPATH' ) || exit;

/**
 * Meta description and focus keyword through Yoast SEO, Rank Math or SEOPress.
 *
 * The tools themselves live in SeoTools, unchanged since 1.2.0; this class
 * only puts them behind the integration switch and on the dashboard.
 *
 * @since 1.6.0
 */
final class Seo extends Integration {

	/**
	 * {@inheritDoc}
	 */
	public function id() {
		return 'seo';
	}

	/**
	 * {@inheritDoc}
	 */
	public function label() {
		$adapter = SeoTools::active_adapter();

		return $adapter ? $adapter['label'] : __( 'SEO plugin (Yoast SEO, Rank Math or SEOPress)', 'sokket-site-connector-for-mcp' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function description() {
		return __( 'Read and write the meta description and focus keyword of posts and pages.', 'sokket-site-connector-for-mcp' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function installed_version() {
		$adapter = SeoTools::active_adapter();

		return $adapter ? (string) constant( $adapter['constant'] ) : '';
	}

	/**
	 * {@inheritDoc}
	 */
	public function definitions() {
		return SeoTools::definitions();
	}
}
