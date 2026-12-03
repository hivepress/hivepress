<?php
/**
 * Post component.
 *
 * @package HivePress\Components
 */

namespace HivePress\Components;

use HivePress\Helpers as hp;

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit;

/**
 * Handles posts.
 */
final class Post extends Component {

	/**
	 * Class constructor.
	 *
	 * @param array $args Component arguments.
	 */
	public function __construct( $args = [] ) {
		if ( ! is_admin() ) {

			// Set password template.
			add_filter( 'hivepress/v1/blocks/template', [ $this, 'set_password_template' ] );
		}

		parent::__construct( $args );
	}

	/**
	 * Sets password template.
	 *
	 * @param array $args Block arguments.
	 * @return array
	 */
	public function set_password_template( $args ) {

		// Check template.
		if ( ! preg_match( '/^([a-z0-9_]+)_view_page$/', (string) hp\get_array_value( $args, 'template' ), $matches ) ) {
			return $args;
		}

		// Check post.
		if ( ! is_singular( hp\prefix( $matches[1] ) ) || ! post_password_required( get_queried_object() ) ) {
			return $args;
		}

		// Set template.
		$args['template'] = 'post_password_page';

		return $args;
	}
}
