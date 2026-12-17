<?php
/**
 * Settings update form.
 *
 * @package HivePress\Forms
 */

namespace HivePress\Forms;

use HivePress\Helpers as hp;

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit;

/**
 * Updates settings, except for the integration ones.
 */
class Settings_Update extends Form {

	/**
	 * Class constructor.
	 *
	 * @param array $args Form arguments.
	 */
	public function __construct( $args = [] ) {

		// Get fields.
		$fields = [];

		foreach ( hivepress()->get_config( 'settings' ) as $tab_name => $tab ) {
			if ( 'integrations' === $tab_name ) {
				continue;
			}

			foreach ( (array) hp\get_array_value( $tab, 'sections' ) as $section ) {
				foreach ( (array) hp\get_array_value( $section, 'fields' ) as $field_name => $field ) {

					// Set label.
					$field['label'] = implode( ' / ', array_filter( [ hp\get_array_value( $tab, 'title' ), hp\get_array_value( $section, 'title' ), hp\get_array_value( $field, 'label' ) ] ) );

					// Add field.
					$fields[ $field_name ] = $field;
				}
			}
		}

		$args = hp\merge_arrays(
			[
				'fields' => $fields,
			],
			$args
		);

		parent::__construct( $args );
	}
}
