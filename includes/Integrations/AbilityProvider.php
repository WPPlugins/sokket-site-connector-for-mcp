<?php
/**
 * WordPress Abilities API bridge.
 *
 * @package SOKKET
 */

namespace SOKKET\Integrations;

defined( 'ABSPATH' ) || exit;

/**
 * Exposes the abilities one plugin registers as MCP tools.
 *
 * WordPress 6.9 added the Abilities API, and plugins use it to describe what
 * an agent may do on their behalf: WooCommerce registers product and order
 * abilities, Yoast SEO its SEO data. Each ability carries a JSON schema, a
 * permission callback, and readonly/destructive annotations. Only abilities
 * their plugin marked `meta.mcp.public` are bridged.
 *
 * One provider per namespace (`woocommerce/…`, `yoast-seo/…`), on by default
 * like every integration and switchable in Settings. Consent comes from the
 * token allowlist (nothing is ticked on a bearer token until the admin ticks
 * it), the `sensitive` flag on order tools, and each ability's own permission
 * callback, which WP_Ability::execute() runs inside the outer capability.
 *
 * @since 1.6.0
 */
final class AbilityProvider extends Integration {

	/**
	 * Ability namespace, e.g. `woocommerce`.
	 *
	 * @var string
	 */
	private $ns;

	/**
	 * Abilities in this namespace, keyed by name.
	 *
	 * @var \WP_Ability[]
	 */
	private $abilities;

	/**
	 * Constructor.
	 *
	 * @param string        $ns        Namespace.
	 * @param \WP_Ability[] $abilities Abilities in it.
	 */
	public function __construct( $ns, array $abilities ) {
		$this->ns        = $ns;
		$this->abilities = $abilities;
	}

	/**
	 * One provider per namespace that has public MCP abilities.
	 *
	 * @since 1.6.0
	 * @return AbilityProvider[]
	 */
	public static function discover() {
		// The registry refuses to be read before init.
		if ( ! function_exists( 'wp_get_abilities' ) || ! did_action( 'init' ) ) {
			return array();
		}

		$by_namespace = array();

		foreach ( wp_get_abilities() as $ability ) {
			if ( ! $ability instanceof \WP_Ability ) {
				continue;
			}

			$mcp = $ability->get_meta_item( 'mcp', array() );

			if ( ! is_array( $mcp ) || empty( $mcp['public'] ) || ( isset( $mcp['type'] ) && 'tool' !== $mcp['type'] ) ) {
				continue;
			}

			$name = $ability->get_name();
			$ns   = sanitize_key( (string) strtok( $name, '/' ) );

			// Core's own abilities overlap the built-in site tools.
			if ( '' === $ns || 'core' === $ns ) {
				continue;
			}

			$by_namespace[ $ns ][ $name ] = $ability;
		}

		$providers = array();

		foreach ( $by_namespace as $ns => $abilities ) {
			$providers[] = new self( $ns, $abilities );
		}

		return $providers;
	}

	/**
	 * {@inheritDoc}
	 */
	public function id() {
		return 'abilities-' . $this->ns;
	}

	/**
	 * The namespace this provider bridges.
	 *
	 * @return string
	 */
	public function ability_namespace() {
		return $this->ns;
	}

	/**
	 * Display name of the plugin behind the namespace.
	 *
	 * @return string
	 */
	private function plugin_name() {
		$known = array(
			'woocommerce' => 'WooCommerce',
			'yoast-seo'   => 'Yoast SEO',
		);

		return isset( $known[ $this->ns ] ) ? $known[ $this->ns ] : ucwords( str_replace( array( '-', '_' ), ' ', $this->ns ) );
	}

	/**
	 * {@inheritDoc}
	 */
	public function label() {
		/* translators: %s: plugin name, for example "WooCommerce". */
		return sprintf( __( '%s abilities', 'sokket-site-connector-for-mcp' ), $this->plugin_name() );
	}

	/**
	 * {@inheritDoc}
	 */
	public function description() {
		return sprintf(
			/* translators: %d: number of tools. */
			_n(
				'%d tool the plugin publishes through the WordPress Abilities API. It runs the plugin’s own code and permission checks.',
				'%d tools the plugin publishes through the WordPress Abilities API. They run the plugin’s own code and permission checks.',
				count( $this->abilities ),
				'sokket-site-connector-for-mcp'
			),
			count( $this->abilities )
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function installed_version() {
		return empty( $this->abilities ) ? '' : (string) get_bloginfo( 'version' );
	}

	/**
	 * Tool group these abilities go in. WooCommerce abilities share the
	 * group of the native WooCommerce tools.
	 *
	 * @return string
	 */
	private function group() {
		return sanitize_key( $this->ns );
	}

	/**
	 * {@inheritDoc}
	 */
	public function group_labels() {
		return array( $this->group() => $this->plugin_name() );
	}

	/**
	 * MCP tool name for an ability: `woocommerce/products-query` → `woocommerce_products_query`.
	 *
	 * @param string $ability_name Ability name.
	 * @return string
	 */
	public static function tool_name( $ability_name ) {
		return substr( (string) preg_replace( '/[^a-z0-9_]/', '_', strtolower( (string) $ability_name ) ), 0, 64 );
	}

	/**
	 * {@inheritDoc}
	 */
	public function definitions() {
		$definitions = array();

		foreach ( $this->abilities as $name => $ability ) {
			$annotations = $ability->get_meta_item( 'annotations', array() );
			$annotations = is_array( $annotations ) ? $annotations : array();
			$schema      = $ability->get_input_schema();
			$wrapped     = ! empty( $schema ) && ( ! isset( $schema['type'] ) || 'object' !== $schema['type'] );

			if ( $wrapped ) {
				$schema = array(
					'type'       => 'object',
					'properties' => array( 'input' => $schema ),
				);
			}

			$definition = array(
				'name'           => self::tool_name( $name ),
				'description'    => trim( rtrim( $ability->get_label(), '.' ) . '. ' . $ability->get_description() ) . ' ' . sprintf(
					/* translators: %s: ability name, for example "woocommerce/products-query". */
					__( '(Provided by the %s ability.)', 'sokket-site-connector-for-mcp' ),
					$name
				),
				'capability'     => $this->capability( $name ),
				// A missing annotation counts as a write: the safe default.
				'is_write'       => ! ( isset( $annotations['readonly'] ) && true === $annotations['readonly'] ),
				'is_destructive' => ! empty( $annotations['destructive'] ),
				'sensitive'      => $this->is_sensitive( $name ),
				'group'          => $this->group(),
				'callback'       => function ( array $args ) use ( $name, $wrapped ) {
					return self::call( $name, $wrapped ? ( isset( $args['input'] ) ? $args['input'] : null ) : $args );
				},
				'validate'       => function ( array $args ) use ( $name, $wrapped ) {
					return self::validate( $name, $wrapped ? ( isset( $args['input'] ) ? $args['input'] : null ) : $args );
				},
			);

			if ( ! empty( $schema ) ) {
				$definition['input_schema'] = $schema;
			}

			$definitions[] = $definition;
		}

		return $definitions;
	}

	/**
	 * Outer capability gate for an ability.
	 *
	 * @param string $ability_name Ability name.
	 * @return string
	 */
	private function capability( $ability_name ) {
		$capability = 'woocommerce' === $this->ns ? 'manage_woocommerce' : 'manage_options';

		/**
		 * Filters the capability a connected user needs before a bridged ability is offered.
		 *
		 * This is only the outer gate. The ability's own permission callback
		 * still runs on every call.
		 *
		 * @since 1.6.0
		 *
		 * @param string $capability   Capability. `manage_woocommerce` for WooCommerce, `manage_options` otherwise.
		 * @param string $ability_name Ability name.
		 */
		$capability = apply_filters( 'sokket_ability_capability', $capability, $ability_name );

		return is_string( $capability ) && '' !== $capability ? $capability : 'manage_options';
	}

	/**
	 * Whether an ability returns personal data.
	 *
	 * @param string $ability_name Ability name.
	 * @return bool
	 */
	private function is_sensitive( $ability_name ) {
		$sensitive = (bool) preg_match( '#^woocommerce/(orders?|customers?|refunds?|coupons?)[-/]#', $ability_name );

		/**
		 * Filters whether a bridged ability is marked as returning personal data.
		 *
		 * Sensitive tools are never pre-checked in the token allowlist and are
		 * not reached through a full-access grant unless Settings allows it.
		 *
		 * @since 1.6.0
		 *
		 * @param bool   $sensitive    Whether the ability is sensitive. True for WooCommerce orders, customers, refunds and coupons.
		 * @param string $ability_name Ability name.
		 */
		return (bool) apply_filters( 'sokket_ability_is_sensitive', $sensitive, $ability_name );
	}

	/**
	 * Check the input and the ability's own permissions, without running it.
	 *
	 * @since 1.9.0
	 *
	 * @param string $ability_name Ability name.
	 * @param mixed  $input        Input.
	 * @return true|\WP_Error
	 */
	private static function validate( $ability_name, $input ) {
		$ability = wp_get_ability( $ability_name );

		if ( ! $ability ) {
			return new \WP_Error( 'sokket_ability_missing', __( 'The ability behind this tool is no longer registered.', 'sokket-site-connector-for-mcp' ) );
		}

		$input = $ability->normalize_input( self::input( $ability, $input ) );
		$valid = is_wp_error( $input ) ? $input : $ability->validate_input( $input );

		if ( is_wp_error( $valid ) ) {
			return $valid;
		}

		$allowed = NoOutbound::run(
			static function () use ( $ability, $input ) {
				return $ability->check_permissions( $input );
			}
		);

		if ( is_wp_error( $allowed ) ) {
			return $allowed;
		}

		return $allowed ? true : new \WP_Error( 'sokket_ability_forbidden', __( 'The connected user may not do this.', 'sokket-site-connector-for-mcp' ) );
	}

	/**
	 * Input in the form an ability expects.
	 *
	 * @param \WP_Ability $ability Ability.
	 * @param mixed       $input   Input.
	 * @return mixed
	 */
	private static function input( $ability, $input ) {
		// Null makes WordPress use the schema's default. Without a default it would fail validation as "not an object".
		if ( array() === $input ) {
			$schema = $ability->get_input_schema();

			if ( empty( $schema ) || array_key_exists( 'default', $schema ) ) {
				return null;
			}
		}

		return $input;
	}

	/**
	 * Run an ability.
	 *
	 * @param string $ability_name Ability name.
	 * @param mixed  $input        Input.
	 * @return array|\WP_Error
	 */
	private static function call( $ability_name, $input ) {
		$ability = wp_get_ability( $ability_name );

		if ( ! $ability ) {
			return new \WP_Error( 'sokket_ability_missing', __( 'The ability behind this tool is no longer registered.', 'sokket-site-connector-for-mcp' ) );
		}

		$input = self::input( $ability, $input );

		$result = NoOutbound::run(
			function () use ( $ability, $input ) {
				return $ability->execute( $input );
			}
		);

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$result = json_decode( (string) wp_json_encode( $result ), true );

		return is_array( $result ) && ! wp_is_numeric_array( $result ) ? $result : array( 'result' => $result );
	}
}
