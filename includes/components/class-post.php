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

		// Restrict REST access.
		add_filter( 'rest_request_before_callbacks', [ $this, 'restrict_rest_access' ], 10, 3 );

		// Restrict XML-RPC access.
		add_filter( 'xmlrpc_allow_post_type_writes', [ $this, 'restrict_xmlrpc_access' ], 10, 2 );

		// Alter allowed HTML.
		add_filter( 'wp_kses_allowed_html', [ $this, 'alter_allowed_html' ], 10, 2 );

		// Sanitize embed HTML.
		add_filter( 'embed_oembed_html', [ $this, 'sanitize_embed_html' ], 10, 4 );

		if ( ! is_admin() ) {

			// Set password template.
			add_filter( 'hivepress/v1/blocks/template', [ $this, 'set_password_template' ] );
		}

		parent::__construct( $args );
	}

	/**
	 * Gets term IDs.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $taxonomy Taxonomy name.
	 * @return mixed
	 */
	public function get_term_ids( $post_id, $taxonomy ) {

		// Get cached terms.
		$terms = get_object_term_cache( $post_id, $taxonomy );

		if ( false === $terms && taxonomy_exists( $taxonomy ) ) {

			// Update term cache.
			update_object_term_cache( $post_id, get_taxonomy( $taxonomy )->object_type );

			$terms = get_object_term_cache( $post_id, $taxonomy );
		}

		if ( is_array( $terms ) ) {
			return wp_list_pluck( $terms, 'term_id' );
		}

		return wp_get_post_terms( $post_id, $taxonomy, [ 'fields' => 'ids' ] );
	}

	/**
	 * Registers post types.
	 */
	public function register_post_types() {
		foreach ( hivepress()->get_config( 'post_types' ) as $type => $args ) {
			if ( isset( $args['_capability'] ) ) {

				// Set capabilities.
				$args['capabilities'] = array_fill_keys(
					[
						'edit_post',
						'read_post',
						'delete_post',
						'edit_posts',
						'edit_others_posts',
						'delete_posts',
						'publish_posts',
						'read_private_posts',
					],
					$args['_capability']
				);

				$args['map_meta_cap'] = false;

				unset( $args['_capability'] );
			}

			register_post_type( hp\prefix( $type ), $args );
		}
	}

	/**
	 * Restricts REST access.
	 *
	 * @param mixed           $response Response.
	 * @param array           $handler Route handler.
	 * @param WP_REST_Request $request REST request.
	 * @return mixed
	 */
	public function restrict_rest_access( $response, $handler, $request ) {
		foreach ( array_keys( hivepress()->get_config( 'post_types' ) ) as $type ) {

			// Get post type.
			$post_type = get_post_type_object( hp\prefix( $type ) );

			if ( ! $post_type || $post_type->public || ! $post_type->show_in_rest ) {
				continue;
			}

			// Get route.
			$route = '/' . ( empty( $post_type->rest_namespace ) ? 'wp/v2' : $post_type->rest_namespace ) . '/' . ( empty( $post_type->rest_base ) ? $post_type->name : $post_type->rest_base );

			if ( ! current_user_can( $post_type->cap->edit_posts ) && preg_match( '@^' . preg_quote( $route, '@' ) . '(/|$)@i', $request->get_route() ) ) {
				return new \WP_Error( 'rest_forbidden', '', [ 'status' => 403 ] );
			}
		}

		return $response;
	}

	/**
	 * Restricts XML-RPC access.
	 *
	 * @param bool         $allowed Whether writes are allowed.
	 * @param WP_Post_Type $post_type Post type object.
	 * @return bool
	 */
	public function restrict_xmlrpc_access( $allowed, $post_type ) {
		if ( in_array( $post_type->name, hp\prefix( array_keys( hivepress()->get_config( 'post_types' ) ) ), true ) ) {
			return false;
		}

		return $allowed;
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

		// Check request.
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : 'get';

		if ( in_array( $method, [ 'get', 'head' ], true ) && ! wp_doing_ajax() && ! hp\is_rest() && ! doing_filter( 'content_save_pre' ) && ! doing_filter( 'excerpt_save_pre' ) && ! doing_filter( 'sanitize_post_meta_footnotes' ) ) {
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
	 * Sanitizes embed HTML.
	 *
	 * @param string $html Embed HTML.
	 * @param string $url Embed URL.
	 * @param array  $attributes Embed attributes.
	 * @param int    $post_id Post ID.
	 * @return string
	 */
	public function sanitize_embed_html( $html, $url = '', $attributes = [], $post_id = null ) {

		// Check context.
		$is_field = has_filter( 'embed_oembed_html', 'HivePress\Helpers\strip_html_comments' );

		if ( ! $is_field && ( ! $post_id || strpos( (string) get_post_type( $post_id ), 'hp_' ) !== 0 ) ) {
			return $html;
		}

		// Check provider.
		if ( $url && ! _wp_oembed_get_object()->get_provider( $url, [ 'discover' => false ] ) && wp_parse_url( $url, PHP_URL_HOST ) !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
			return $GLOBALS['wp_embed']->maybe_make_link( $url );
		}

		if ( ! $is_field ) {
			$html = hp\encode_shortcodes( hp\strip_html_comments( $html ) );
		}

		return $html;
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
