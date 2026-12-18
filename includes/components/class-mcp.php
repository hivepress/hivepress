<?php
/**
 * MCP component.
 *
 * @package HivePress\Components
 */

namespace HivePress\Components;

use HivePress\Helpers as hp;

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit;

/**
 * Implements integration with MCP.
 */
final class MCP extends Component {

	/**
	 * Class constructor.
	 *
	 * @param array $args Component arguments.
	 */
	public function __construct( $args = [] ) {

		// Check MCP status.
		if ( ! function_exists( 'wp_register_ability' ) || ! get_option( 'hp_enable_mcp' ) ) {
			return;
		}

		// Register ability categories.
		add_action( 'wp_abilities_api_categories_init', [ $this, 'register_ability_categories' ] );

		// Register abilities.
		add_action( 'wp_abilities_api_init', [ $this, 'register_abilities' ] );

		// Add server instructions.
		add_filter( 'mcp_adapter_default_server_config', [ $this, 'add_server_instructions' ] );

		if ( is_admin() ) {

			// Add admin notices.
			add_filter( 'hivepress/v1/admin_notices', [ $this, 'add_admin_notices' ] );
		}

		parent::__construct( $args );
	}

	/**
	 * Gets ability input schema.
	 *
	 * @param string $route_name Route name.
	 * @param array  $args Ability arguments.
	 * @param string $method Route method.
	 * @return array
	 */
	protected function get_input_schema( $route_name, $args, $method ) {

		// Set schema defaults.
		$schema = [
			'type'       => 'object',
			'properties' => [],
			'required'   => [],
		];

		foreach ( (array) hp\get_array_value( $args, 'input_form' ) as $form_name ) {

			// Get form.
			$form = hp\create_class_instance( '\HivePress\Forms\\' . $form_name );

			if ( ! $form ) {
				continue;
			}

			// Get category attributes.
			// @todo remove when forms without a category contain only general fields.
			$model      = $form::get_meta( 'model' );
			$attributes = array_diff_key( hivepress()->attribute->get_attributes( $model ), hivepress()->attribute->get_attributes( $model, [] ) );

			// Add form fields.
			foreach ( $form->get_fields() as $field ) {
				$field_schema = $field->get_schema();

				if ( ! $field_schema || $field->is_disabled() || 'hidden' === $field->get_display_type() || isset( $attributes[ $field->get_name() ] ) || isset( $schema['properties'][ $field->get_name() ] ) ) {
					continue;
				}

				// @todo remove decoding when strings are unescaped at the source.
				$field_schema = array_merge(
					$field_schema,
					array_filter(
						[
							'title'       => wp_specialchars_decode( $field->get_label( $field->get_arg( 'placeholder' ) ), ENT_QUOTES ),
							'description' => wp_specialchars_decode( wp_strip_all_tags( trim( $field->get_description() . ' ' . hp\get_array_value( $field_schema, 'description' ) ) ), ENT_QUOTES ),
						]
					)
				);

				if ( $field->is_required() ) {
					if ( ! in_array( $method, [ 'GET', 'PATCH' ], true ) ) {
						$schema['required'][] = $field->get_name();
					}
				} else {

					// Allow empty value.
					$field_schema['type'] = array_merge( (array) $field_schema['type'], [ 'null' ] );

					if ( isset( $field_schema['enum'] ) ) {
						$field_schema['enum'][] = null;
					}
				}

				$schema['properties'][ $field->get_name() ] = $field_schema;
			}
		}

		// Add custom parameters.
		$custom_schema = hp\get_array_value( $args, 'input_schema' );

		if ( $custom_schema ) {
			$schema['properties'] = array_merge( $schema['properties'], (array) hp\get_array_value( $custom_schema, 'properties' ) );
			$schema['required']   = array_merge( $schema['required'], (array) hp\get_array_value( $custom_schema, 'required' ) );
		}

		// Add URL parameters.
		foreach ( hivepress()->router->get_url_params( $route_name, true ) as $param => $pattern ) {
			if ( '\d+' === $pattern ) {
				$schema['properties'][ $param ] = [
					'type'    => 'integer',
					'minimum' => 1,
				];
			} else {
				$schema['properties'][ $param ] = [
					'type'    => 'string',
					'pattern' => '^' . $pattern . '$',
				];
			}

			$schema['required'][] = $param;
		}

		$schema['required'] = array_values( array_unique( $schema['required'] ) );

		// Remove empty values.
		$schema = array_filter( $schema );

		// Allow empty input.
		$schema['default'] = [];

		return $schema;
	}

	/**
	 * Executes ability.
	 *
	 * @param string $route_name Route name.
	 * @param mixed  $input Ability input.
	 * @return mixed
	 */
	protected function execute_ability( $route_name, $input ) {
		$input = (array) $input;

		// Get route.
		$route = hivepress()->router->get_route( $route_name );

		// Get URL parameters.
		$url_params = array_intersect_key( $input, hivepress()->router->get_url_params( $route_name, true ) );

		// Create request.
		$request = \WP_REST_Request::from_url( hivepress()->router->get_url( $route_name, $url_params ) );

		if ( ! $request ) {
			return new \WP_Error( 'hivepress_mcp_invalid_route', get_status_header_desc( 404 ), [ 'status' => 404 ] );
		}

		$request->set_route( untrailingslashit( $request->get_route() ) );
		$request->set_method( hp\get_array_value( $route, 'method', 'GET' ) );

		// Set request parameters.
		$params = array_diff_key( $input, $url_params );

		if ( 'GET' === $request->get_method() ) {
			$request->set_query_params( array_merge( $request->get_query_params(), $params ) );
		} else {
			$request->set_body_params( $params );
		}

		// Get response.
		$response = rest_do_request( $request );
		$data     = $response->get_data();

		if ( $response->is_error() ) {

			// Get error messages.
			$messages = array_filter( array_column( (array) hp\get_array_value( hp\get_array_value( $data, 'error' ), 'errors' ), 'message' ), 'is_string' );

			if ( ! $messages ) {
				$messages = [ hp\get_array_value( $data, 'message', get_status_header_desc( $response->get_status() ) ) ];
			}

			// @todo remove decoding when strings are unescaped at the source.
			return new \WP_Error( 'hivepress_mcp_request_failed', wp_specialchars_decode( implode( ' ', $messages ), ENT_QUOTES ), [ 'status' => $response->get_status() ] );
		}

		return hp\get_array_value( $data, 'data', $data );
	}

	/**
	 * Registers ability categories.
	 */
	public function register_ability_categories() {
		wp_register_ability_category(
			'hivepress',
			[
				'label'       => hivepress()->get_name(),
				'description' => __( 'Abilities that retrieve or manage listings and other HivePress content.', 'hivepress' ),
			]
		);
	}

	/**
	 * Registers abilities.
	 */
	public function register_abilities() {
		foreach ( hivepress()->router->get_routes() as $route_name => $route ) {

			// Check route.
			if ( empty( $route['mcp'] ) || empty( $route['rest'] ) || ! isset( $route['action'] ) ) {
				continue;
			}

			// Get arguments.
			$args = is_array( $route['mcp'] ) ? $route['mcp'] : [];

			// Get method.
			$method = strtoupper( hp\get_array_value( $route, 'method', 'GET' ) );

			// Register ability.
			// @todo remove decoding when strings are unescaped at the source.
			wp_register_ability(
				'hivepress/' . str_replace( '_', '-', preg_replace( '/_(action|resource)$/', '', $route_name ) ),
				[
					'label'               => wp_specialchars_decode( hp\get_array_value( $args, 'label' ), ENT_QUOTES ),
					'description'         => wp_specialchars_decode( hp\get_array_value( $args, 'description' ), ENT_QUOTES ),
					'category'            => 'hivepress',
					'input_schema'        => $this->get_input_schema( $route_name, $args, $method ),

					'permission_callback' => function () {
						return current_user_can( 'edit_others_posts' );
					},

					'execute_callback'    => function ( $input = null ) use ( $route_name ) {
						return $this->execute_ability( $route_name, $input );
					},

					'meta'                => [
						'annotations' => [
							'readonly'    => 'GET' === $method,
							'destructive' => 'DELETE' === $method,
							'idempotent'  => 'POST' !== $method,
						],

						'mcp'         => [
							'public' => true,
						],
					],
				]
			);
		}
	}

	/**
	 * Adds server instructions.
	 *
	 * @param array $config Server configuration.
	 * @return array
	 */
	public function add_server_instructions( $config ) {
		if ( ! is_array( $config ) ) {
			return $config;
		}

		$config['server_description'] = trim( hp\get_array_value( $config, 'server_description', '' ) . "\n\n" . 'HivePress is a directory and marketplace plugin that turns this WordPress site into a listing website, such as a business directory, classifieds website, job board, real estate website or service marketplace, where vendors add and manage listings, while users search and view them. Its abilities manage the site\'s HivePress content and settings, and HivePress extensions may add abilities for other features, such as reviews, messages or bookings. Documentation: https://docs.hivepress.io/' );

		return $config;
	}

	/**
	 * Adds admin notices.
	 *
	 * @param array $notices Admin notices.
	 * @return array
	 */
	public function add_admin_notices( $notices ) {
		if ( ! hp\is_plugin_active( 'WP\MCP\Core\McpAdapter' ) ) {
			$notices['mcp_adapter_required'] = [
				'type'        => 'error',
				'text'        => sprintf( hivepress()->translator->get_string( 'plugin_required_for_feature' ), '<a href="https://wordpress.org/plugins/mcp-adapter/" target="_blank">MCP Adapter</a>', hivepress()->get_name() . ' MCP' ),
				'dismissible' => true,
			];
		}

		return $notices;
	}
}
