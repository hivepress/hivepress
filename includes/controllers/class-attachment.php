<?php
/**
 * Attachment controller.
 *
 * @package HivePress\Controllers
 */

namespace HivePress\Controllers;

use HivePress\Helpers as hp;
use HivePress\Models;

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit;

/**
 * Manages file attachments.
 */
final class Attachment extends Controller {

	/**
	 * Class constructor.
	 *
	 * @param array $args Controller arguments.
	 */
	public function __construct( $args = [] ) {
		$args = hp\merge_arrays(
			[
				'routes' => [
					'attachments_resource'     => [
						'path' => '/attachments',
						'rest' => true,
					],

					/**
					* @OA\Parameter(
					*     name="attachment_id",
					*     description="Attachment ID.",
					*     in="path",
					*     required=true,
					*     @OA\Schema(type="integer"),
					* ),
					* @OA\Get(
					*     path="/attachments/{attachment_id}",
					*     summary="Get an attachment",
					*     description="Gets an attachment with its file URL and the entry field it belongs to. Available only to users with the administrator or editor role.",
					*     tags={"Attachments"},
					*     @OA\Parameter(ref="#/components/parameters/attachment_id"),
					*     @OA\Response(
					*       response="200",
					*       description="Attachment details.",
					*       @OA\JsonContent(
					*         @OA\Property(
					*           property="data",
					*           type="object",
					*           @OA\Property(property="id", type="integer", description="Attachment ID."),
					*           @OA\Property(property="title", type="string", description="File title."),
					*           @OA\Property(property="alt_text", type="string", description="Alternative text of the image."),
					*           @OA\Property(property="mime_type", type="string", description="File type."),
					*           @OA\Property(property="sort_order", type="integer", description="Sort order."),
					*           @OA\Property(property="parent_model", type="string", description="Entry type."),
					*           @OA\Property(property="parent_field", type="string", description="Entry field name."),
					*           @OA\Property(property="parent", type="integer", description="Entry ID."),
					*           @OA\Property(property="user", type="integer", description="ID of the user who uploaded the file."),
					*           @OA\Property(property="url", type="string", description="File URL.")
					*         )
					*       )
					*     )
					* )
					*/
					'attachment_resource'      => [
						'base'   => 'attachments_resource',
						'path'   => '/(?P<attachment_id>\d+)',
						'method' => 'GET',
						'action' => [ $this, 'get_attachment' ],
						'rest'   => true,

						'mcp'    => [
							'label'       => hivepress()->translator->get_string( 'view_attachment' ),
							'description' => hivepress()->translator->get_string( 'returns_entry_details' ),
						],
					],

					/**
					 * @OA\Post(
					 *     path="/attachments",
					 *     summary="Upload an attachment",
					 *     description="Uploads a file and attaches it to a field of an entry, such as listing images or a profile image. The file is sent as multipart form data, while administrators can also provide the file URL instead. Users can upload files to their own entries that they can still edit, while administrators and editors can upload files to any entry. The allowed file formats, size and number of files depend on the field, and uploading to a single-file field replaces the current file.",
					 *     tags={"Attachments"},
					 *     @OA\RequestBody(
					 *       @OA\MediaType(
					 *         mediaType="multipart/form-data",
					 *         @OA\Schema(
					 *           required={"parent", "parent_model", "parent_field", "file"},
					 *           @OA\Property(property="parent", type="integer", description="Entry ID."),
					 *           @OA\Property(property="parent_model", type="string", description="Entry type (e.g. `listing` or `user`)."),
					 *           @OA\Property(property="parent_field", type="string", description="Entry field name (e.g. `images` or `image`)."),
					 *           @OA\Property(property="file", type="string", format="binary", description="File contents.")
					 *         )
					 *       ),
					 *       @OA\MediaType(
					 *         mediaType="application/json",
					 *         @OA\Schema(
					 *           required={"parent", "parent_model", "parent_field", "url"},
					 *           @OA\Property(property="parent", type="integer", description="Entry ID."),
					 *           @OA\Property(property="parent_model", type="string", description="Entry type (e.g. `listing` or `user`)."),
					 *           @OA\Property(property="parent_field", type="string", description="Entry field name (e.g. `images` or `image`)."),
					 *           @OA\Property(property="url", type="string", format="uri", description="File URL, available only to administrators.")
					 *         )
					 *       )
					 *     ),
					 *     @OA\Response(
					 *       response="201",
					 *       description="Attachment uploaded.",
					 *       @OA\JsonContent(
					 *         @OA\Property(
					 *           property="data",
					 *           type="object",
					 *           @OA\Property(property="id", type="integer", description="Attachment ID.")
					 *         )
					 *       )
					 *     )
					 * )
					 */
					'attachment_upload_action' => [
						'base'     => 'attachments_resource',
						'method'   => 'POST',
						'action'   => [ $this, 'upload_attachment' ],
						'throttle' => 50,
						'rest'     => true,

						'mcp'      => [
							'label'        => hivepress()->translator->get_string( 'upload_attachment' ),
							'description'  => __( 'Uploads a file from the URL and attaches it to the entry field.', 'hivepress' ),

							'input_schema' => [
								'properties' => [
									'parent'       => [
										'type'    => 'integer',
										'minimum' => 1,
									],

									'parent_model' => [
										'type' => 'string',
									],

									'parent_field' => [
										'type' => 'string',
									],

									'url'          => [
										'type'   => 'string',
										'format' => 'uri',
									],
								],

								'required'   => [ 'parent', 'parent_model', 'parent_field', 'url' ],
							],
						],
					],

					/**
					 * @OA\Post(
					 *     path="/attachments/{attachment_id}",
					 *     summary="Update an attachment",
					 *     description="Updates only the provided attachment fields, while other fields keep their values. Users can update only the `sort_order` field of attachments of their own entries that they can still edit, while administrators and editors can update any attachment and also its `title` and `alt_text` fields.",
					 *     tags={"Attachments"},
					 *     @OA\Parameter(ref="#/components/parameters/attachment_id"),
					 *     @OA\RequestBody(
					 *       @OA\JsonContent(
					 *         @OA\Property(property="sort_order", type="integer", minimum=0, description="Sort order, starting from 0."),
					 *         @OA\Property(property="title", type="string", description="File title, available only to administrators and editors."),
					 *         @OA\Property(property="alt_text", type="string", description="Alternative text of the image, available only to administrators and editors."),
					 *       ),
					 *     ),
					 *     @OA\Response(
					 *       response="200",
					 *       description="Attachment updated.",
					 *       @OA\JsonContent(
					 *         @OA\Property(
					 *           property="data",
					 *           type="object",
					 *           @OA\Property(property="id", type="integer", description="Attachment ID.")
					 *         )
					 *       )
					 *     )
					 * )
					 */
					'attachment_update_action' => [
						'base'     => 'attachment_resource',
						'method'   => 'POST',
						'action'   => [ $this, 'update_attachment' ],
						'throttle' => 100,
						'rest'     => true,

						'mcp'      => [
							'label'        => hivepress()->translator->get_string( 'update_attachment' ),
							'description'  => hivepress()->translator->get_string( 'updates_provided_fields' ),

							'input_schema' => [
								'properties' => [
									'sort_order' => [
										'type'    => 'integer',
										'minimum' => 0,
									],

									'title'      => [
										'type'      => 'string',
										'maxLength' => 256,
									],

									'alt_text'   => [
										'type'      => 'string',
										'maxLength' => 256,
									],
								],
							],
						],
					],

					/**
					 * @OA\Delete(
					 *     path="/attachments/{attachment_id}",
					 *     summary="Delete an attachment",
					 *     description="Permanently deletes an attachment. Users can delete attachments of their own entries that they can still edit, such as draft or published ones, while administrators and editors can delete any attachment. The only file of a required single-file field can't be deleted, upload a new file to replace it instead.",
					 *     tags={"Attachments"},
					 *     @OA\Parameter(ref="#/components/parameters/attachment_id"),
					 *     @OA\Response(response="204", description="Attachment deleted.")
					 * )
					 */
					'attachment_delete_action' => [
						'base'     => 'attachment_resource',
						'method'   => 'DELETE',
						'action'   => [ $this, 'delete_attachment' ],
						'throttle' => 50,
						'rest'     => true,

						'mcp'      => [
							'label'       => hivepress()->translator->get_string( 'delete_attachment' ),
							'description' => hivepress()->translator->get_string( 'deletes_entry_permanently' ),
						],
					],
				],
			],
			$args
		);

		parent::__construct( $args );
	}

	/**
	 * Gets attachment.
	 *
	 * @param WP_REST_Request $request API request.
	 * @return WP_Rest_Response
	 */
	public function get_attachment( $request ) {

		// Check authentication.
		if ( ! is_user_logged_in() ) {
			return hp\rest_error( 401 );
		}

		// Check permissions.
		if ( ! current_user_can( 'edit_others_posts' ) ) {
			return hp\rest_error( 403 );
		}

		// Get attachment.
		$attachment = Models\Attachment::query()->get_by_id( $request->get_param( 'attachment_id' ) );

		if ( empty( $attachment ) ) {
			return hp\rest_error( 404 );
		}

		// Get parent object.
		$parent = $attachment->get_parent();

		if ( empty( $parent ) ) {
			return hp\rest_error( 404 );
		}

		// Get parent field.
		$parent_field = hp\get_array_value( $parent->_get_fields(), $attachment->get_parent_field() );

		if ( empty( $parent_field ) || $parent_field::get_meta( 'name' ) !== 'attachment_upload' ) {
			return hp\rest_error( 404 );
		}

		// Check permissions.
		if ( ! hivepress()->attachment->is_manageable_parent( $parent ) ) {
			return hp\rest_error( 403 );
		}

		// Set response.
		$response = $attachment->serialize();

		// Set parent ID.
		$response['parent'] = $attachment->get_parent__id();

		unset( $response['parent__id'] );

		return hp\rest_response(
			200,
			array_merge(
				[ 'id' => $attachment->get_id() ],
				$response,
				[ 'url' => $attachment->get_url() ]
			)
		);
	}

	/**
	 * Uploads attachment.
	 *
	 * @param WP_REST_Request $request API request.
	 * @return WP_Rest_Response
	 */
	public function upload_attachment( $request ) {

		// Check authentication.
		if ( ! is_user_logged_in() ) {
			return hp\rest_error( 401 );
		}

		// Get parent model.
		$parent_model = hp\create_class_instance( '\HivePress\Models\\' . sanitize_key( $request->get_param( 'parent_model' ) ) );

		if ( empty( $parent_model ) ) {
			return hp\rest_error( 400 );
		}

		// Get parent object.
		$parent = $parent_model->query()->get_by_id( $request->get_param( 'parent' ) );

		if ( empty( $parent ) ) {
			return hp\rest_error( 400 );
		}

		// Get parent field.
		$parent_field = hp\get_array_value( $parent->_get_fields(), sanitize_key( $request->get_param( 'parent_field' ) ) );

		if ( empty( $parent_field ) || $parent_field::get_meta( 'name' ) !== 'attachment_upload' ) {
			return hp\rest_error( 400 );
		}

		// Check permissions.
		if ( ! hivepress()->attachment->is_manageable_parent( $parent ) && ! hivepress()->attachment->is_editable_parent( $parent, $parent_field->get_name() ) ) {
			return hp\rest_error( 403 );
		}

		// Get attachments.
		$attachments = Models\Attachment::query()->filter(
			[
				'parent_model' => $parent::_get_meta( 'name' ),
				'parent_field' => $parent_field->get_name(),
				'parent'       => $parent->get_id(),
			]
		)->get();

		// Check attachment limit.
		if ( $parent_field->is_multiple() && $attachments->count() >= $parent_field->get_max_files() ) {
			/* translators: %s: files number. */
			return hp\rest_error( 403, sprintf( esc_html__( 'Only up to %s files can be uploaded.', 'hivepress' ), number_format_i18n( $parent_field->get_max_files() ) ) );
		}

		// Get file.
		$file = null;

		require_once ABSPATH . 'wp-admin/includes/image.php';
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';

		if ( isset( $_FILES['file'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- REST API request; WordPress requires a valid REST nonce for cookie authentication, otherwise the user is not logged in.
			if ( ! is_string( hp\get_array_value( $_FILES['file'], 'tmp_name' ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- REST API request with WordPress REST nonce check; only the value type is checked.
				return hp\rest_error( 400 );
			}

			$file = $_FILES['file']; // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- REST API request with WordPress REST nonce check; the file type is validated by wp_check_filetype_and_ext() in is_valid_file() and by media_handle_upload().
		} elseif ( current_user_can( 'manage_options' ) && is_string( $request->get_param( 'url' ) ) ) {

			// Download file.
			$file_path = download_url( $request->get_param( 'url' ), 30 );

			if ( is_wp_error( $file_path ) ) {
				return hp\rest_error( 400, $file_path->get_error_messages() );
			}

			$file = [
				'name'     => sanitize_file_name( wp_basename( rawurldecode( (string) wp_parse_url( $request->get_param( 'url' ), PHP_URL_PATH ) ) ) ),
				'tmp_name' => $file_path,
				'size'     => filesize( $file_path ),
			];

			if ( ! $file['name'] ) {
				wp_delete_file( $file_path );

				return hp\rest_error( 400 );
			}
		}

		if ( ! $file ) {
			return hp\rest_error( 400 );
		}

		// Check file.
		$error = null;

		if ( $parent_field->get_formats() && ! hivepress()->attachment->is_valid_file( $file['tmp_name'], $file['name'], $parent_field->get_formats() ) ) {

			/* translators: %s: file extensions. */
			$error = sprintf( esc_html__( 'Only %s files are allowed.', 'hivepress' ), strtoupper( implode( ', ', $parent_field->get_formats() ) ) );
		} elseif ( $file['size'] > $parent_field->get_max_size() ) {

			/* translators: %s: file size. */
			$error = sprintf( esc_html__( 'The file size must not exceed %s.', 'hivepress' ), size_format( $parent_field->get_max_size() ) );
		}

		if ( $error ) {
			if ( ! isset( $_FILES['file'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- REST API request with WordPress REST nonce check.
				wp_delete_file( $file['tmp_name'] );
			}

			return hp\rest_error( 400, $error );
		}

		// Get file callback.
		$file_callback = null;

		if ( $parent_field->is_protected() ) {
			$file_callback = function ( $dir, $filename, $ext ) {
				if ( strlen( (string) $filename ) ) {

					/**
					 * Filters the attachment filename before the uploading.
					 *
					 * @hook hivepress/v1/models/attachment/filename
					 * @param {string} $filename Filename.
					 * @param {string} $ext File extension.
					 * @param {string} $path Directory path.
					 * @return {string} Filename.
					 */
					$filename = apply_filters( 'hivepress/v1/models/attachment/filename', $filename, $ext, $dir );
				}

				return $filename;
			};
		}

		// Get parent ID.
		$parent_id = 0;

		if ( $parent::_get_meta( 'type' ) === 'post' ) {
			$parent_id = $parent->get_id();
		}

		// Get upload overrides.
		$overrides = [
			'test_form'                => false,
			'unique_filename_callback' => $file_callback,
		];

		// Upload attachment.
		if ( isset( $_FILES['file'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- REST API request with WordPress REST nonce check.
			$attachment_id = media_handle_upload( 'file', $parent_id, [], $overrides );
		} else {
			$overrides_callback = function ( $args ) use ( $overrides ) {
				return array_merge( (array) $args, $overrides );
			};

			add_filter( 'wp_handle_sideload_overrides', $overrides_callback );

			$attachment_id = media_handle_sideload( $file, $parent_id );

			remove_filter( 'wp_handle_sideload_overrides', $overrides_callback );

			if ( is_wp_error( $attachment_id ) ) {
				wp_delete_file( $file['tmp_name'] );
			}
		}

		if ( is_wp_error( $attachment_id ) ) {
			return hp\rest_error( 400, $attachment_id->get_error_messages() );
		}

		// Get attachment.
		$attachment = Models\Attachment::query()->get_by_id( $attachment_id );

		// Update attachment.
		$attachment->fill(
			[
				'sort_order'   => $attachments->count(),
				'parent_model' => $parent::_get_meta( 'name' ),
				'parent_field' => $parent_field->get_name(),
				'parent'       => $parent->get_id(),
			]
		);

		if ( ! $attachment->save( [ 'sort_order', 'parent_model', 'parent_field', 'parent' ] ) ) {
			return hp\rest_error( 400, $attachment->_get_errors() );
		}

		if ( ! $parent_field->is_multiple() ) {

			// Delete attachments.
			$attachments->filter(
				[
					'id__not_in' => [ $attachment->get_id() ],
				]
			)->delete();

			// Update parent object.
			$parent->fill(
				[
					$parent_field->get_name() => $attachment->get_id(),
				]
			)->save( [ $parent_field->get_name() ] );
		} else {

			// Fire update action.
			do_action( 'hivepress/v1/models/' . $attachment->get_parent_model() . '/update_' . $attachment->get_parent_field(), $attachment->get_parent__id() );
		}

		// Render attachment.
		$data = [
			'id' => $attachment->get_id(),
		];

		if ( $request->get_param( 'render' ) ) {
			$data['html'] = $parent_field->render_attachment( $attachment );
		}

		return hp\rest_response( 201, $data );
	}

	/**
	 * Updates attachment.
	 *
	 * @param WP_REST_Request $request API request.
	 * @return WP_Rest_Response
	 */
	public function update_attachment( $request ) {

		// Check authentication.
		if ( ! is_user_logged_in() ) {
			return hp\rest_error( 401 );
		}

		// Get attachment.
		$attachment = Models\Attachment::query()->get_by_id( $request->get_param( 'attachment_id' ) );

		if ( empty( $attachment ) ) {
			return hp\rest_error( 404 );
		}

		// Get parent object.
		$parent = $attachment->get_parent();

		if ( empty( $parent ) ) {
			return hp\rest_error( 404 );
		}

		// Check permissions.
		$manageable = hivepress()->attachment->is_manageable_parent( $parent );

		if ( ! $manageable && ! hivepress()->attachment->is_editable_parent( $parent, $attachment->get_parent_field() ) ) {
			return hp\rest_error( 403 );
		}

		// Get parent field.
		$parent_field = hp\get_array_value( $parent->_get_fields(), $attachment->get_parent_field() );

		if ( empty( $parent_field ) || $parent_field::get_meta( 'name' ) !== 'attachment_upload' ) {
			return hp\rest_error( 404 );
		}

		// Get values.
		$values = array_intersect_key(
			$request->get_params(),
			array_flip( $manageable ? [ 'sort_order', 'title', 'alt_text' ] : [ 'sort_order' ] )
		);

		if ( ! $values ) {
			return hp\rest_error( 400 );
		}

		// Update attachment.
		if ( ! $attachment->fill( $values )->save( array_keys( $values ) ) ) {
			return hp\rest_error( 400, $attachment->_get_errors() );
		}

		// Fire update action.
		do_action( 'hivepress/v1/models/' . $attachment->get_parent_model() . '/update_' . $attachment->get_parent_field(), $attachment->get_parent__id() );

		return hp\rest_response(
			200,
			[
				'id' => $attachment->get_id(),
			]
		);
	}

	/**
	 * Deletes attachment.
	 *
	 * @param WP_REST_Request $request API request.
	 * @return WP_Rest_Response
	 */
	public function delete_attachment( $request ) {

		// Check authentication.
		if ( ! is_user_logged_in() ) {
			return hp\rest_error( 401 );
		}

		// Get attachment.
		$attachment = Models\Attachment::query()->get_by_id( $request->get_param( 'attachment_id' ) );

		if ( empty( $attachment ) ) {
			return hp\rest_error( 404 );
		}

		// Get parent object.
		$parent = $attachment->get_parent();

		if ( empty( $parent ) ) {
			return hp\rest_error( 404 );
		}

		// Check permissions.
		if ( ! hivepress()->attachment->is_manageable_parent( $parent ) && ! hivepress()->attachment->is_editable_parent( $parent, $attachment->get_parent_field() ) ) {
			return hp\rest_error( 403 );
		}

		// Get parent field.
		$parent_field = hp\get_array_value( $parent->_get_fields(), $attachment->get_parent_field() );

		if ( empty( $parent_field ) || $parent_field::get_meta( 'name' ) !== 'attachment_upload' ) {
			return hp\rest_error( 404 );
		}

		// Check requirements.
		if ( $parent_field->is_required() && ! $parent_field->is_multiple() ) {
			return hp\rest_error( 403, sprintf( hivepress()->translator->get_string( 'field_is_required' ), $parent_field->get_label( true ) ) );
		}

		// Delete attachment.
		if ( ! $attachment->delete() ) {
			return hp\rest_error( 400 );
		}

		// Fire update action.
		do_action( 'hivepress/v1/models/' . $attachment->get_parent_model() . '/update_' . $attachment->get_parent_field(), $attachment->get_parent__id() );

		return hp\rest_response( 204 );
	}
}
