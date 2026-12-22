<?php
/**
 * Textarea field.
 *
 * @package HivePress\Fields
 */

namespace HivePress\Fields;

use HivePress\Helpers as hp;

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit;

/**
 * Multi-line text.
 */
class Textarea extends Text {

	/**
	 * Enable TinyMCE editor?
	 *
	 * @var mixed
	 */
	protected $editor = false;

	/**
	 * Class initializer.
	 *
	 * @param array $meta Class meta values.
	 */
	public static function init( $meta = [] ) {
		$meta = hp\merge_arrays(
			[
				'label'      => esc_html__( 'Textarea', 'hivepress' ),
				'filterable' => false,
				'sortable'   => false,

				'settings'   => [
					'pattern' => null,

					'editor'  => [
						'label'   => esc_html__( 'Formatting', 'hivepress' ),
						'caption' => esc_html__( 'Allow HTML formatting', 'hivepress' ),
						'type'    => 'checkbox',
						'_order'  => 140,
					],
				],
			],
			$meta
		);

		parent::init( $meta );
	}

	/**
	 * Bootstraps field properties.
	 */
	protected function boot() {
		if ( $this->editor ) {

			// Set HTML flag.
			if ( empty( $this->html ) ) {
				$this->html = true;
			}

			// Set editor settings.
			if ( ! is_array( $this->editor ) ) {
				$this->editor = [
					'toolbar1'    => implode(
						',',
						[
							'bold',
							'italic',
							'underline',
							'strikethrough',
							'bullist',
							'numlist',
						]
					),
					'toolbar2'    => '',
					'toolbar3'    => '',
					'toolbar4'    => '',
					'elementpath' => false,
					'wpautop'     => true,
				];
			}
		}

		parent::boot();
	}

	/**
	 * Gets field value for display.
	 *
	 * @return mixed
	 */
	public function get_display_value() {
		if ( ! is_null( $this->value ) ) {

			// @todo ensure it runs before rendering template.
			wp_enqueue_style( 'wp-block-embed' );

			// Sanitize embeds.
			add_filter( 'embed_oembed_html', 'HivePress\Helpers\strip_html_comments' );
			add_filter( 'embed_oembed_html', 'HivePress\Helpers\encode_shortcodes' );
			add_filter( 'embed_oembed_discover', '__return_false', 1000 );

			$output = make_clickable( apply_filters( 'the_content', empty( $this->html ) ? esc_html( $this->value ) : $this->value ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core WordPress hook, applies the default content formatting.

			remove_filter( 'embed_oembed_html', 'HivePress\Helpers\strip_html_comments' );
			remove_filter( 'embed_oembed_html', 'HivePress\Helpers\encode_shortcodes' );
			remove_filter( 'embed_oembed_discover', '__return_false', 1000 );

			return $output;
		}
	}

	/**
	 * Escapes field value for display.
	 *
	 * @param mixed $value Field value.
	 * @param bool  $raw Is raw value?
	 * @return mixed
	 */
	protected function escape_display_value( $value, $raw = false ) {
		if ( ! $raw ) {
			return $value;
		}

		return parent::escape_display_value( $value, $raw );
	}

	/**
	 * Sanitizes field value.
	 */
	protected function sanitize() {
		if ( empty( $this->html ) ) {
			$this->value = hp\encode_shortcodes( sanitize_textarea_field( $this->value ) );
		} else {
			parent::sanitize();

			if ( true === $this->get_arg( 'editor' ) ) {
				$this->value = hp\encode_shortcodes( $this->value );
			}
		}
	}

	/**
	 * Renders field HTML.
	 *
	 * @return string
	 */
	public function render() {
		$output = '';

		if ( $this->editor ) {
			ob_start();

			// Render editor.
			wp_editor(
				(string) $this->value,
				$this->name,
				[
					'textarea_rows' => 5,
					'media_buttons' => false,
					'quicktags'     => false,
					'tinymce'       => $this->editor,
				]
			);

			$output .= ob_get_contents();

			ob_end_clean();
		} else {

			// Render textarea.
			$output .= '<textarea name="' . esc_attr( $this->name ) . '" ' . hp\html_attributes( $this->attributes ) . '>' . esc_textarea( html_entity_decode( is_null( $this->value ) ? '' : $this->value ) ) . '</textarea>';
		}

		return $output;
	}
}
