<?php
/**
 * Post password page template.
 *
 * @package HivePress\Templates
 */

namespace HivePress\Templates;

use HivePress\Helpers as hp;

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit;

/**
 * Password form page of a password-protected post.
 */
class Post_Password_Page extends Page_Narrow {

	/**
	 * Class constructor.
	 *
	 * @param array $args Template arguments.
	 */
	public function __construct( $args = [] ) {
		$args = hp\merge_trees(
			[
				'blocks' => [
					'page_title'   => [
						'context' => [
							'page_title' => get_the_title(),
						],
					],

					'page_content' => [
						'blocks' => [
							'post_password_form' => [
								'type'     => 'callback',
								'callback' => 'get_the_password_form',
								'return'   => true,
								'_order'   => 10,
							],
						],
					],
				],
			],
			$args
		);

		parent::__construct( $args );
	}
}
