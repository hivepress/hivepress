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

		if ( is_admin() ) {

			// Add admin notices.
			add_filter( 'hivepress/v1/admin_notices', [ $this, 'add_admin_notices' ] );
		}

		parent::__construct( $args );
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
				'type' => 'error',
				'text' => sprintf( hivepress()->translator->get_string( 'plugin_required_for_feature' ), '<a href="https://wordpress.org/plugins/mcp-adapter/" target="_blank">MCP Adapter</a>', 'HivePress MCP' ),
			];
		}

		return $notices;
	}
}
