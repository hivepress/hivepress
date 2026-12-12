<?php
/**
 * Attachment upload field.
 *
 * @package HivePress\Fields
 */

namespace HivePress\Fields;

use HivePress\Helpers as hp;
use HivePress\Models;

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit;

/**
 * Attachment upload.
 */
class Attachment_Upload extends Field {

	/**
	 * Button caption.
	 *
	 * @var string
	 */
	protected $caption;

	/**
	 * Allowed file formats.
	 *
	 * @var array
	 */
	protected $formats = [];

	/**
	 * Allow multiple files?
	 *
	 * @var bool
	 */
	protected $multiple = false;

	/**
	 * Maximum number of files.
	 *
	 * @var int
	 */
	protected $max_files = 1;

	/**
	 * Maximum file size in megabytes.
	 *
	 * @var int
	 */
	protected $max_size;

	/**
	 * Prevent direct URL access?
	 *
	 * @var bool
	 */
	protected $protected = false;

	/**
	 * Class initializer.
	 *
	 * @param array $meta Class meta values.
	 */
	public static function init( $meta = [] ) {
		$meta = hp\merge_arrays(
			[
				'label'    => esc_html__( 'Attachment', 'hivepress' ),

				'settings' => [
					'caption'   => [
						'label'      => esc_html__( 'Caption', 'hivepress' ),
						'type'       => 'text',
						'max_length' => 256,
						'_order'     => 100,
					],

					'formats'   => [
						'label'    => esc_html__( 'File Types', 'hivepress' ),
						'type'     => 'select',
						'options'  => 'mime_types',
						'multiple' => true,
						'_order'   => 110,
					],

					'max_size'  => [
						'label'       => esc_html__( 'Maximum File Size (MB)', 'hivepress' ),
						'description' => esc_html__( 'Leave blank to use the maximum size allowed by the server.', 'hivepress' ),
						'type'        => 'number',
						'min_value'   => 1,
						'_order'      => 115,
					],

					'protected' => [
						'label'       => esc_html_x( 'Protected', 'attachment', 'hivepress' ),
						'caption'     => esc_html__( 'Protect files from direct access', 'hivepress' ),
						'description' => esc_html__( 'Check this option to add a random, hard-to-guess string to uploaded file names.', 'hivepress' ),
						'type'        => 'checkbox',
						'_order'      => 120,
					],

					'multiple'  => [
						'label'   => esc_html_x( 'Multiple', 'selection', 'hivepress' ),
						'caption' => esc_html__( 'Allow multiple selection', 'hivepress' ),
						'type'    => 'checkbox',
						'_order'  => 130,
					],

					'max_files' => [
						'label'     => esc_html__( 'Maximum Files', 'hivepress' ),
						'type'      => 'number',
						'required'  => true,
						'default'   => 1,
						'min_value' => 1,
						'max_value' => 10,
						'_context'  => 'edit',
						'_parent'   => 'edit_field_multiple',
						'_order'    => 140,
					],
				],
			],
			$meta
		);

		parent::init( $meta );
	}

	/**
	 * Class constructor.
	 *
	 * @param array $args Field arguments.
	 */
	public function __construct( $args = [] ) {
		$args = hp\merge_arrays(
			$args,
			[
				'disabled' => true,
			]
		);

		parent::__construct( $args );
	}

	/**
	 * Bootstraps field properties.
	 */
	protected function boot() {

		// Set caption.
		if ( is_null( $this->caption ) ) {
			if ( $this->multiple ) {
				$this->caption = esc_html__( 'Select Files', 'hivepress' );
			} else {
				$this->caption = esc_html__( 'Select File', 'hivepress' );
			}
		}

		// Set required flag.
		if ( $this->required ) {

			// @todo remove when available for all fields.
			$this->attributes['data-required'] = 'true';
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
			$urls = array_filter(
				array_map(
					function( $attachment_id ) {
						return wp_get_attachment_url( $attachment_id );
					},
					(array) $this->value
				)
			);

			if ( $urls ) {
				$urls = implode( ', ', $urls );

				if ( strpos( $this->display_template, '<a ' ) === false && strpos( $this->display_template, '<img ' ) === false && ! hp\has_shortcode( $this->display_template ) ) {
					$urls = str_replace( '<a ', '<a target="_blank" ', make_clickable( $urls ) );
				}

				return $urls;
			}
		}
	}

	/**
	 * Sets allowed file formats.
	 *
	 * @param array $formats File formats.
	 */
	final protected function set_formats( $formats ) {
		if ( is_array( $formats ) ) {
			foreach ( $formats as $format ) {
				$this->formats = array_merge( $this->formats, explode( '|', $format ) );
			}
		}
	}

	/**
	 * Gets allowed file formats.
	 *
	 * @return array
	 */
	final public function get_formats() {
		return $this->formats;
	}

	/**
	 * Checks if multiple files are allowed.
	 *
	 * @return bool
	 */
	final public function is_multiple() {
		return $this->multiple;
	}

	/**
	 * Gets the maximum allowed number of files.
	 *
	 * @return int
	 */
	final public function get_max_files() {
		return $this->max_files;
	}

	/**
	 * Gets the maximum allowed file size in bytes.
	 *
	 * @return int
	 */
	final public function get_max_size() {
		$max_size = (int) $this->max_size * MB_IN_BYTES;

		return $max_size > 0 ? min( $max_size, wp_max_upload_size() ) : wp_max_upload_size();
	}

	/**
	 * Checks if attachment is protected.
	 *
	 * @return bool
	 */
	final public function is_protected() {
		return $this->protected;
	}

	/**
	 * Normalizes field value.
	 */
	protected function normalize() {
		parent::normalize();

		if ( $this->multiple && ! is_null( $this->value ) ) {
			if ( [] !== $this->value ) {
				$this->value = (array) $this->value;
			} else {
				$this->value = null;
			}
		} elseif ( ! $this->multiple && is_array( $this->value ) ) {
			if ( $this->value ) {
				$this->value = hp\get_first_array_value( $this->value );
			} else {
				$this->value = null;
			}
		}
	}

	/**
	 * Sanitizes field value.
	 */
	protected function sanitize() {
		if ( $this->multiple ) {
			$this->value = array_filter( array_map( 'absint', $this->value ) );
		} else {
			$this->value = absint( $this->value );
		}

		if ( empty( $this->value ) ) {
			$this->value = null;
		}
	}

	/**
	 * Validates field value.
	 *
	 * @return bool
	 */
	public function validate() {
		if ( parent::validate() && ! is_null( $this->value ) ) {
			$attachment_ids = Models\Attachment::query()->filter(
				[
					'id__in' => (array) $this->value,
				]
			)->get_ids();

			if ( count( $attachment_ids ) !== count( (array) $this->value ) ) {

				// @todo replace temporary fix.
				$this->value = $attachment_ids;

				if ( ! $this->multiple ) {
					$this->value = hp\get_first_array_value( $this->value );
				}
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
		$output = '<div ' . hp\html_attributes( $this->attributes ) . '>';

		// Get ID.
		$id = $this->name . '_' . uniqid();

		// Render attachments.
		$output .= '<div class="hp-row" ' . ( $this->multiple ? 'data-component="sortable"' : '' ) . '>';

		if ( ! is_null( $this->value ) ) {

			// Get attachments.
			$attachments = Models\Attachment::query()->filter(
				[
					'id__in' => (array) $this->value,
				]
			)->order( 'id__in' )
			->get();

			// Render attachments.
			$parents = [];

			foreach ( $attachments as $attachment ) {

				// Check permissions.
				if ( ! current_user_can( 'edit_post', $attachment->get_id() ) ) {
					$parent_key = $attachment->get_parent_model() . '_' . $attachment->get_parent__id();

					if ( ! isset( $parents[ $parent_key ] ) ) {
						$parent = $attachment->get_parent();

						$parents[ $parent_key ] = $parent && hivepress()->attachment->is_editable_parent( $parent );
					}

					if ( ! $parents[ $parent_key ] ) {
						continue;
					}
				}

				// Render attachment.
				$output .= $this->render_attachment( $attachment );
			}
		}

		$output .= '</div>';

		// Render error messages.
		$output .= '<div class="hp-form__messages hp-form__messages--error" data-component="messages"></div>';

		// Render upload button.
		$output .= '<label for="' . esc_attr( $id ) . '">';

		$output .= ( new Button(
			[
				'label' => $this->caption,
			]
		) )->render();

		// Render upload field.
		$output .= ( new File(
			[
				'name'       => $this->name,
				'multiple'   => $this->multiple,
				'formats'    => $this->formats,
				'disabled'   => true,

				'attributes' => [
					'id'             => $id,
					'data-component' => 'file-upload',
					'data-name'      => hp\unprefix( $this->name ),
					'data-url'       => esc_url( hivepress()->router->get_url( 'attachment_upload_action' ) ),
					'data-max-size'  => $this->get_max_size(),
					'data-max-files' => $this->multiple ? $this->max_files : '',

					'data-messages'  => wp_json_encode(
						[
							/* translators: %s: file size. */
							'max_size'  => sprintf( esc_html__( 'The file size must not exceed %s.', 'hivepress' ), size_format( $this->get_max_size() ) ),
							/* translators: %s: files number. */
							'max_files' => sprintf( esc_html__( 'Only up to %s files can be uploaded.', 'hivepress' ), number_format_i18n( $this->max_files ) ),
						]
					),
				],
			]
		) )->render();

		$output .= '</label>';
		$output .= '</div>';

		return $output;
	}

	/**
	 * Renders attachment preview.
	 *
	 * @param object $attachment Attachment object.
	 * @return string
	 */
	public function render_attachment( $attachment ) {
		$output = '<div class="hp-col-sm-2 hp-col-xs-4" data-url="' . esc_url( hivepress()->router->get_url( 'attachment_update_action', [ 'attachment_id' => $attachment->get_id() ] ) ) . '">';

		// Render attachment.
		if ( strpos( $attachment->get_mime_type(), 'image/' ) === 0 ) {
			$output .= wp_get_attachment_image( $attachment->get_id(), 'thumbnail' );

			$output .= '<a href="' . esc_url( $attachment->get_url() ) . '" target="_blank" title="' . esc_attr__( 'Download', 'hivepress' ) . '" class="hp-field__button hp-field__button--download"><i class="hp-icon fas fa-arrow-down"></i></a>';
		} else {
			$output .= '<div><a href="' . esc_url( $attachment->get_url() ) . '" target="_blank" title="' . esc_attr__( 'Download', 'hivepress' ) . '">' . esc_html( $attachment->get_name() ) . '</a></div>';
		}

		// Render delete button.
		$output .= '<a href="#" title="' . esc_attr( hivepress()->translator->get_string( 'delete' ) ) . '" class="hp-field__button hp-field__button--delete" data-component="file-delete" data-url="' . esc_url( hivepress()->router->get_url( 'attachment_delete_action', [ 'attachment_id' => $attachment->get_id() ] ) ) . '"><i class="hp-icon fas fa-times"></i></a>';

		$output .= '</div>';

		return $output;
	}
}
