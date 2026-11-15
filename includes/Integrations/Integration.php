<?php
/**
 * Integration base class.
 *
 * @package SOKKET
 */

namespace SOKKET\Integrations;

use SOKKET\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * A set of tools that exists only while another plugin is active.
 *
 * An integration registers tools only when its plugin is present, new enough,
 * and switched on in Settings → General. A client is never offered a tool
 * that has nowhere to run.
 *
 * Every call into the other plugin must go through NoOutbound::run(): this
 * plugin promises it makes no outbound requests, and that covers code it calls
 * in other plugins.
 *
 * @since 1.6.0
 */
abstract class Integration {

	/**
	 * Unique id, lowercase letters, digits, hyphens and underscores.
	 *
	 * @return string
	 */
	abstract public function id();

	/**
	 * Name shown to the admin.
	 *
	 * @return string
	 */
	abstract public function label();

	/**
	 * One sentence on what the tools let an agent do.
	 *
	 * @return string
	 */
	abstract public function description();

	/**
	 * Installed version of the other plugin, or '' when it is not active.
	 *
	 * @return string
	 */
	abstract public function installed_version();

	/**
	 * Tool definitions. Called only when the integration is enabled.
	 *
	 * @return array[]
	 */
	abstract public function definitions();

	/**
	 * Oldest supported version of the other plugin, or '' for any.
	 *
	 * @return string
	 */
	public function required_version() {
		return '';
	}

	/**
	 * Extra requirement beyond the version, as a message when it is not met.
	 *
	 * @return string Empty when met.
	 */
	public function unmet_requirement() {
		return '';
	}

	/**
	 * Whether the tools are on when the admin has never chosen.
	 *
	 * @return bool
	 */
	public function default_enabled() {
		return true;
	}

	/**
	 * Tool group labels this integration adds, key => label.
	 *
	 * @return array<string,string>
	 */
	public function group_labels() {
		return array();
	}

	/**
	 * Whether the other plugin is active and new enough.
	 *
	 * @return bool
	 */
	public function is_available() {
		return 'available' === $this->state();
	}

	/**
	 * Whether the integration's tools are registered.
	 *
	 * @return bool
	 */
	public function is_enabled() {
		if ( ! $this->is_available() ) {
			return false;
		}

		$choice = Settings::integration_choice( $this->id() );

		return null === $choice ? $this->default_enabled() : $choice;
	}

	/**
	 * State for the admin screens: `inactive`, `outdated`, `unmet` or `available`.
	 *
	 * @return string
	 */
	public function state() {
		$version = $this->installed_version();

		if ( '' === $version ) {
			return 'inactive';
		}

		$required = $this->required_version();

		if ( '' !== $required && version_compare( $version, $required, '<' ) ) {
			return 'outdated';
		}

		return '' === $this->unmet_requirement() ? 'available' : 'unmet';
	}

	/**
	 * Explanation of the state, for the admin screens.
	 *
	 * @return string
	 */
	public function state_message() {
		switch ( $this->state() ) {
			case 'inactive':
				return __( 'Plugin not active.', 'sokket-site-connector-for-mcp' );

			case 'outdated':
				return sprintf(
					/* translators: 1: required version, 2: installed version. */
					__( 'Needs version %1$s or later (installed: %2$s).', 'sokket-site-connector-for-mcp' ),
					$this->required_version(),
					$this->installed_version()
				);

			case 'unmet':
				return $this->unmet_requirement();
		}

		return $this->is_enabled()
			? __( 'Active.', 'sokket-site-connector-for-mcp' )
			: __( 'Available, switched off.', 'sokket-site-connector-for-mcp' );
	}
}
