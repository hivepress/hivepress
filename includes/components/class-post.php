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

		// Register post types.
		add_action( 'init', [ $this, 'register_post_types' ] );

		// Alter allowed HTML.
		add_filter( 'wp_kses_allowed_html', [ $this, 'alter_allowed_html' ], 10, 2 );

		if ( ! is_admin() ) {

			// Set password template.
			add_filter( 'hivepress/v1/blocks/template', [ $this, 'set_password_template' ] );
		}

		parent::__construct( $args );
	}

	/**
	 * Registers post types.
	 */
	public function register_post_types() {
		foreach ( hivepress()->get_config( 'post_types' ) as $type => $args ) {
			register_post_type( hp\prefix( $type ), $args );
		}
	}

	/**
	 * Alters allowed HTML.
	 *
	 * @param array        $tags Allowed tags.
	 * @param string|array $context Context name.
	 * @return array
	 */
	public function alter_allowed_html( $tags, $context ) {

		// Check context.
		if ( 'post' !== $context ) {
			return $tags;
		}

		// Check filter.
		if ( ! doing_filter( 'content_save_pre' ) && ! doing_filter( 'excerpt_save_pre' ) && ! doing_filter( 'sanitize_post_meta_footnotes' ) ) {
			return $tags;
		}

		// Check permissions.
		if ( current_user_can( 'unfiltered_html' ) ) {
			return $tags;
		}

		// @todo Prefix attributes to prevent possible conflicts with other plugins.
		foreach ( $tags as $tag => $attributes ) {
			if ( is_array( $attributes ) && ! empty( $attributes['data-*'] ) ) {

				// Remove script attributes, the length check fails for any value.
				foreach ( [ 'data-component', 'data-render' ] as $attribute ) {
					$tags[ $tag ][ $attribute ] = [
						'minlen' => 1,
						'maxlen' => 0,
					];
				}
			}
		}

		return $tags;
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
