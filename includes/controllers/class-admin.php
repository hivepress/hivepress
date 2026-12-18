<?php
/**
 * Admin controller.
 *
 * @package HivePress\Controllers
 */

namespace HivePress\Controllers;

use HivePress\Helpers as hp;
use HivePress\Forms;

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit;

/**
 * Manages WP admin.
 */
final class Admin extends Controller {

	/**
	 * Class constructor.
	 *
	 * @param array $args Controller arguments.
	 */
	public function __construct( $args = [] ) {
		$args = hp\merge_arrays(
			[
				'routes' => [
					'admin_base'                 => [
						'path' => '/admin',
					],

					'admin_notices_resource'     => [
						'base' => 'admin_base',
						'path' => '/notices',
						'rest' => true,
					],

					'admin_notice_resource'      => [
						'base' => 'admin_notices_resource',
						'path' => '/(?P<notice_name>[a-z0-9_]+)',
						'rest' => true,
					],

					'admin_notice_update_action' => [
						'base'   => 'admin_notice_resource',
						'method' => 'POST',
						'action' => [ $this, 'update_admin_notice' ],
						'rest'   => true,
					],

					'plugin_deactivate_action'   => [
						'base'   => 'admin_base',
						'path'   => '/deactivate-plugin',
						'method' => 'POST',
						'action' => [ $this, 'deactivate_plugin' ],
						'rest'   => true,
					],

					/**
					 * @OA\Get(
					 *     path="/settings",
					 *     summary="Get settings",
					 *     description="Gets the current values of HivePress settings, except for the integration settings. In addition to the default settings, the results also include settings added via HivePress extensions. Available only to users with the administrator role.",
					 *     tags={"Settings"},
					 *     @OA\Response(
					 *       response="200",
					 *       description="Setting values by name.",
					 *       @OA\JsonContent(
					 *         @OA\Property(
					 *           property="data",
					 *           type="object",
					 *           @OA\AdditionalProperties(description="Setting value.")
					 *         )
					 *       )
					 *     )
					 * )
					 */
					'settings_resource'          => [
						'path'   => '/settings',
						'method' => 'GET',
						'action' => [ $this, 'get_settings' ],
						'rest'   => true,

						'mcp'    => [
							'label'       => hivepress()->translator->get_string( 'settings' ),
							'description' => 'Gets the current HivePress settings, except integration settings such as API keys. Requires the administrator role.',
						],
					],

					/**
					 * @OA\Patch(
					 *     path="/settings",
					 *     summary="Update settings",
					 *     description="Updates the provided HivePress settings, while other settings keep their values. Integration and read-only settings can't be updated. Available only to users with the administrator role.",
					 *     tags={"Settings"},
					 *     @OA\RequestBody(
					 *       @OA\JsonContent(
					 *         type="object",
					 *         @OA\AdditionalProperties(description="Setting value.")
					 *       )
					 *     ),
					 *     @OA\Response(
					 *       response="200",
					 *       description="Updated setting values by name.",
					 *       @OA\JsonContent(
					 *         @OA\Property(
					 *           property="data",
					 *           type="object",
					 *           @OA\AdditionalProperties(description="Setting value.")
					 *         )
					 *       )
					 *     )
					 * )
					 */
					'settings_patch_action'      => [
						'base'   => 'settings_resource',
						'method' => 'PATCH',
						'action' => [ $this, 'update_settings' ],
						'rest'   => true,

						'mcp'    => [
							'label'       => __( 'Update Settings', 'hivepress' ),
							'description' => 'Updates only the provided HivePress settings, while other settings keep their values. Integration and read-only settings can\'t be changed, and if any value is invalid, nothing is saved. Requires the administrator role.',
							'input_form'  => 'settings_update',
						],
					],
				],
			],
			$args
		);

		parent::__construct( $args );
	}

	/**
	 * Updates admin notice.
	 *
	 * @param WP_REST_Request $request API request.
	 * @return WP_Rest_Response
	 */
	public function update_admin_notice( $request ) {

		// Check authentication.
		if ( ! is_user_logged_in() ) {
			return hp\rest_error( 401 );
		}

		// Check permissions.
		if ( ! current_user_can( 'manage_options' ) ) {
			return hp\rest_error( 403 );
		}

		// Get notice name.
		$notice_name = substr( sanitize_key( $request->get_param( 'notice_name' ) ), 0, 64 );

		if ( $notice_name && $request->get_param( 'dismissed' ) ) {

			// Update options.
			if ( 'hivepress_allow_tracking' === $request->get_param( 'option' ) ) {
				update_option( 'hp_hivepress_allow_tracking', 1 );
			}

			// Get notices.
			$dismissed_notices = array_filter( (array) get_option( 'hp_admin_dismissed_notices' ) );

			// Dismiss notice.
			$dismissed_notices[] = $notice_name;

			update_option( 'hp_admin_dismissed_notices', array_unique( $dismissed_notices ) );
		}

		return hp\rest_response(
			200,
			[
				'name' => $notice_name,
			]
		);
	}

	/**
	 * Deactivates HivePress plugin.
	 *
	 * @param WP_REST_Request $request API request.
	 * @return WP_Rest_Response
	 */
	public function deactivate_plugin( $request ) {

		// Check authentication.
		if ( ! is_user_logged_in() ) {
			return hp\rest_error( 401 );
		}

		// Check permissions.
		if ( ! current_user_can( 'deactivate_plugin', plugin_basename( HP_FILE ) ) ) {
			return hp\rest_error( 403 );
		}

		// Validate form.
		$form = ( new Forms\Plugin_Deactivate() )->set_values( $request->get_params() );

		if ( ! $form->validate() ) {
			return hp\rest_error( 400, $form->get_errors() );
		}

		if ( $form->get_value( 'reason' ) ) {

			// Send feedback.
			wp_remote_post(
				'https://hivepress.io/api/v1/feedback',
				[
					'body' => [
						'action'  => 'deactivate_plugin',
						'reason'  => $form->get_value( 'reason' ),
						'details' => $form->get_value( 'details' ),
					],
				]
			);
		}

		// Deactivate plugin.
		require_once ABSPATH . 'wp-admin/includes/plugin.php';

		deactivate_plugins( HP_FILE );

		return hp\rest_response( 200, [] );
	}

	/**
	 * Gets settings.
	 *
	 * @param WP_REST_Request $request API request.
	 * @return WP_Rest_Response
	 */
	public function get_settings( $request ) {

		// Check authentication.
		if ( ! is_user_logged_in() ) {
			return hp\rest_error( 401 );
		}

		// Check permissions.
		if ( ! current_user_can( 'manage_options' ) ) {
			return hp\rest_error( 403 );
		}

		// Get settings.
		$settings = [];

		foreach ( ( new Forms\Settings_Update() )->get_fields() as $field_name => $field ) {
			$settings[ $field_name ] = get_option( hp\prefix( $field_name ), $field->get_arg( 'default' ) );
		}

		return hp\rest_response( 200, $settings );
	}

	/**
	 * Updates settings.
	 *
	 * @param WP_REST_Request $request API request.
	 * @return WP_Rest_Response
	 */
	public function update_settings( $request ) {

		// Check authentication.
		if ( ! is_user_logged_in() ) {
			return hp\rest_error( 401 );
		}

		// Check permissions.
		if ( ! current_user_can( 'manage_options' ) ) {
			return hp\rest_error( 403 );
		}

		// Get fields.
		$fields = array_filter(
			array_intersect_key( ( new Forms\Settings_Update() )->get_fields(), $request->get_params() ),
			function( $field ) {
				return ! $field->get_arg( 'readonly' );
			}
		);

		if ( ! $fields ) {
			return hp\rest_error( 400 );
		}

		// Validate fields.
		$errors = [];

		foreach ( $fields as $field_name => $field ) {
			$field->set_value( $request->get_param( $field_name ) );

			if ( ! $field->validate() ) {
				$errors = array_merge( $errors, array_values( $field->get_errors() ) );
			}
		}

		if ( $errors ) {
			return hp\rest_error( 400, $errors );
		}

		// Update settings.
		$settings = [];

		foreach ( $fields as $field_name => $field ) {
			update_option( hp\prefix( $field_name ), $field->get_value() );

			$settings[ $field_name ] = get_option( hp\prefix( $field_name ) );
		}

		// Refresh permalinks.
		hivepress()->router->flush_rewrite_rules();

		return hp\rest_response( 200, $settings );
	}
}
