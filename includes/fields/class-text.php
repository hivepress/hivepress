<?php
/**
 * Text field.
 *
 * @package HivePress\Fields
 */

namespace HivePress\Fields;

use HivePress\Helpers as hp;

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit;

/**
 * Text.
 */
class Text extends Field {

	/**
	 * Field placeholder.
	 *
	 * @var string
	 */
	protected $placeholder;

	/**
	 * Minimum text length.
	 *
	 * @var int
	 */
	protected $min_length;

	/**
	 * Maximum text length.
	 *
	 * @var int
	 */
	protected $max_length;

	/**
	 * Regex pattern.
	 *
	 * @var string
	 */
	protected $pattern;

	/**
	 * Allow HTML?
	 *
	 * @var mixed
	 */
	protected $html = false;

	/**
	 * Escape text with slashes?
	 *
	 * @var bool
	 */
	protected $slash = false;

	/**
	 * Make text read-only?
	 *
	 * @var bool
	 */
	protected $readonly = false;

	/**
	 * Class initializer.
	 *
	 * @param array $meta Class meta values.
	 */
	public static function init( $meta = [] ) {
		$meta = hp\merge_arrays(
			[
				'label'       => esc_html__( 'Text', 'hivepress' ),
				'filterable'  => true,
				'sortable'    => true,
				'prefillable' => true,

				'settings'    => [
					'placeholder' => [
						'label'      => esc_html__( 'Placeholder', 'hivepress' ),
						'type'       => 'text',
						'max_length' => 256,
						'_order'     => 100,
					],

					'min_length'  => [
						'label'     => esc_html__( 'Minimum Length', 'hivepress' ),
						'type'      => 'number',
						'min_value' => 0,
						'_order'    => 110,
					],

					'max_length'  => [
						'label'     => esc_html__( 'Maximum Length', 'hivepress' ),
						'type'      => 'number',
						'min_value' => 1,
						'_order'    => 120,
					],

					'pattern'     => [
						'label'       => esc_html__( 'Regex Pattern', 'hivepress' ),
						'description' => esc_html__( 'Set a regular expression pattern to validate the field value.', 'hivepress' ),
						'type'        => 'regex',
						'max_length'  => 256,
						'_order'      => 130,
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
		$attributes = [];

		// Set placeholder.
		if ( ! is_null( $this->placeholder ) ) {
			$attributes['placeholder'] = $this->placeholder;
		}

		// Set minimum length.
		if ( ! is_null( $this->min_length ) ) {
			$attributes['minlength'] = $this->min_length;
		}

		// Set maximum length.
		if ( ! is_null( $this->max_length ) ) {
			$attributes['maxlength'] = $this->max_length;
		}

		// Set regex pattern.
		if ( ! is_null( $this->pattern ) ) {
			$attributes['pattern'] = $this->pattern;
		}

		// Set readonly flag.
		if ( $this->readonly ) {
			$attributes['readonly'] = true;
			$attributes['title']    = hivepress()->translator->get_string( 'click_to_copy' );

			$this->statuses['optional'] = null;
		}

		// Set disabled flag.
		if ( $this->disabled ) {
			$attributes['disabled'] = true;
		}

		// Set required flag.
		if ( $this->required ) {
			$attributes['required'] = true;
		}

		$this->attributes = hp\merge_arrays( $this->attributes, $attributes );

		parent::boot();
	}

	/**
	 * Adds SQL filter.
	 */
	protected function add_filter() {
		parent::add_filter();

		$this->filter['operator'] = 'LIKE';
	}

	/**
	 * Gets JSON schema.
	 *
	 * @return array|null
	 */
	public function get_schema() {
		if ( $this->readonly ) {
			return null;
		}

		return array_filter(
			[
				'type'      => 'string',
				'minLength' => absint( $this->min_length ),
				'maxLength' => absint( $this->max_length ),
				'pattern'   => is_null( $this->pattern ) ? null : '^' . $this->pattern . '$',
			]
		);
	}

	/**
	 * Normalizes field value.
	 */
	protected function normalize() {
		parent::normalize();

		if ( ! is_null( $this->value ) && ! is_scalar( $this->value ) ) {
			$this->value = null;
		}

		if ( ! is_null( $this->value ) ) {
			$this->value = trim( wp_unslash( $this->value ) );

			if ( $this->slash ) {
				$this->value = wp_slash( $this->value );
			}
		}
	}

	/**
	 * Sanitizes field value.
	 */
	protected function sanitize() {
		if ( empty( $this->html ) ) {
			$this->value = hp\encode_shortcodes( sanitize_text_field( $this->value ) );
		} elseif ( is_array( $this->html ) ) {
			$this->value = hp\strip_html_comments( wp_kses( $this->value, $this->html ) );
		} else {
			$tags = wp_kses_allowed_html( 'post' );

			foreach ( $tags as $tag => $attributes ) {
				if ( is_array( $attributes ) ) {
					unset( $tags[ $tag ]['data-*'] );
				}
			}

			$this->value = hp\strip_html_comments( wp_kses( $this->value, $tags ) );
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
		if ( empty( $this->html ) && is_scalar( $value ) ) {
			$value = esc_html( $value );
		}

		return $value;
	}

	/**
	 * Validates field value.
	 *
	 * @return bool
	 */
	public function validate() {
		if ( parent::validate() && ! is_null( $this->value ) ) {
			$length = mb_strlen( $this->slash ? wp_unslash( $this->value ) : $this->value );

			if ( ! is_null( $this->min_length ) && $length < $this->min_length ) {
				$this->add_errors( sprintf( hivepress()->translator->get_string( 'field_shorter_than_n_characters' ), $this->get_label( true ), number_format_i18n( $this->min_length ) ) );
			}

			if ( ! is_null( $this->max_length ) && $length > $this->max_length ) {
				$this->add_errors( sprintf( hivepress()->translator->get_string( 'field_longer_than_n_characters' ), $this->get_label( true ), number_format_i18n( $this->max_length ) ) );
			}

			if ( ! is_null( $this->pattern ) && ! preg_match( '/^' . $this->pattern . '$/', $this->value ) ) {
				$this->add_errors( sprintf( hivepress()->translator->get_string( 'field_contains_invalid_value' ), $this->get_label( true ) ) );
			}
		}

		return empty( $this->errors );
	}

	/**
	 * Renders field HTML.
	 *
	 * @return string
	 */
	public function render() {
		return '<input type="' . esc_attr( $this->display_type ) . '" name="' . esc_attr( $this->name ) . '" value="' . esc_attr( $this->value ) . '" ' . hp\html_attributes( $this->attributes ) . '>';
	}
}
