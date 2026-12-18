<?php
/**
 * MCP button field.
 *
 * @package HivePress\Fields
 */

namespace HivePress\Fields;

use HivePress\Helpers as hp;

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit;

/**
 * MCP button.
 */
class MCP_Button extends Button {

	/**
	 * Class constructor.
	 *
	 * @param array $args Field arguments.
	 */
	public function __construct( $args = [] ) {
		$args = hp\merge_arrays(
			[
				'display_type' => 'button',
				'caption'      => esc_html__( 'Generate Credentials', 'hivepress' ),
			],
			$args
		);

		parent::__construct( $args );
	}

	/**
	 * Bootstraps field properties.
	 */
	protected function boot() {

		// Set attributes.
		$this->attributes = hp\merge_arrays(
			$this->attributes,
			[
				'data-component' => 'mcp-button',
				'data-url'       => rest_url( 'wp/v2/users/me/application-passwords' ),
				'data-name'      => hivepress()->get_name() . ' MCP',
				'data-login'     => wp_get_current_user()->user_login,
			]
		);

		parent::boot();
	}
}
