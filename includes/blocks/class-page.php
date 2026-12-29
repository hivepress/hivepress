<?php
/**
 * Page block.
 *
 * @package HivePress\Blocks
 */

namespace HivePress\Blocks;

use HivePress\Helpers as hp;

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit;

/**
 * Renders a page.
 */
class Page extends Container {

	/**
	 * Is renderable by itself (without outer HTML)?
	 *
	 * @var bool
	 */
	protected $renderable = false;

	/**
	 * Bootstraps block properties.
	 */
	protected function boot() {

		// Set attributes.
		$this->attributes = hp\merge_arrays(
			$this->attributes,
			[
				'class' => [ 'hp-page', 'site-main' ],
			]
		);

		if ( $this->renderable && get_option( 'hp_enable_ajax_search' ) ) {
			$this->attributes['data-block'] = $this->name;
		}

		parent::boot();
	}

	/**
	 * Renders block HTML.
	 *
	 * @return string
	 */
	public function render() {
		$output = '';

		// Check render mode.
		$is_render = $this->renderable && get_option( 'hp_enable_ajax_search' ) && hp\get_array_value( $_GET, '_render' ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only switches the page output format, nothing is saved.

		if ( $is_render ) {

			// Remove render parameter.
			unset( $_GET['_render'], $_REQUEST['_render'] );

			if ( isset( $_SERVER['REQUEST_URI'] ) ) {
				$_SERVER['REQUEST_URI'] = remove_query_arg( '_render', $_SERVER['REQUEST_URI'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Only removes the render parameter, the URI is used as is by WordPress.
			}

			// Disable caching.
			if ( ! headers_sent() ) {
				nocache_headers();

				header( 'X-Robots-Tag: noindex' );
			}

			if ( ! defined( 'DONOTCACHEPAGE' ) ) {
				define( 'DONOTCACHEPAGE', true );
			}

			// Set page title.
			$this->attributes['data-title'] = wp_get_document_title();
		} elseif ( ! hivepress()->template->is_block_template() ) {

			// Render header.
			ob_start();

			get_header();
			$output .= ob_get_contents();

			ob_end_clean();
		}

		// Query posts.
		$query = hivepress()->request->get_context( 'post_query' );

		if ( $query ) {
			$query['hp_main'] = true;

			if ( is_page() ) {
				$query['hp_archive'] = true;
			}

			query_posts( $query ); // phpcs:ignore WordPress.WP.DiscouragedFunctions.query_posts_query_posts -- Runs on HivePress pages only, to set the main query required for theme templates and conditional tags.
		}

		// Render content.
		$content = parent::render();

		if ( $is_render ) {
			return $content;
		}

		if ( hivepress()->template->is_block_template() ) {

			// Reset query.
			if ( $query ) {
				wp_reset_query(); // phpcs:ignore WordPress.WP.DiscouragedFunctions.wp_reset_query_wp_reset_query -- Restores the main query replaced by query_posts().
			}

			// Set block content.
			hivepress()->request->set_context( 'block_content', $content );

			return $output;
		}

		switch ( get_template() ) {
			case 'twentyseventeen':
				$content = '<div class="wrap"><div class="content-area">' . $content . '</div></div>';

				break;

			case 'twentytwenty':
				$content = '<div class="post-inner"><div class="section-inner">' . $content . '</div></div>';

				break;

			case 'twentytwentyone':
				$content = '<div class="wide-max-width">' . $content . '</div>';

				break;

			case 'twentynineteen':
			case 'popularfx':
			case 'go':
				$content = '<div class="entry"><div class="entry-content">' . $content . '</div></div>';

				break;

			case 'astra':
				$content = '<div id="primary" class="content-area primary"><div class="ast-article-single">' . $content . '</div></div>';

				break;

			case 'inspiro':
				$content = '<div id="primary" class="content-area primary">' . $content . '</div>';

				break;

			case 'oceanwp':
			case 'neve':
				$content = '<div id="content-wrap" class="container single-page-container clr">' . $content . '</div>';

				break;

			case 'kadence':
				$content = '<div id="primary" class="content-area"><div class="content-container site-container">' . $content . '</div></div>';

				break;

			case 'blocksy':
				$content = '<div class="ct-container" data-vertical-spacing="top:bottom">' . $content . '</div>';

				break;

			case 'generatepress':
				break;

			default:
				$content = '<div class="content-area">' . $content . '</div>';

				break;
		}

		$output .= $content;

		// Render footer.
		ob_start();

		get_footer();
		$output .= ob_get_contents();

		ob_end_clean();

		return $output;
	}
}
