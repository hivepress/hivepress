<?php
// Exit if accessed directly.
defined( 'ABSPATH' ) || exit;
?>
<div class="hp-pagination"<?php if ( isset( $render_settings ) ) : ?> data-render="<?php echo esc_attr( wp_json_encode( $render_settings ) ); ?>"<?php endif; ?>>
	<?php
	echo hivepress()->helper->encode_shortcodes( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Pagination HTML escaped by WordPress, brackets encoded to prevent running shortcodes.
		get_the_posts_pagination(
			[
				'prev_text' => '<i class="hp-icon hp-icon--rtl fas fa-chevron-left"></i>',
				'next_text' => '<i class="hp-icon hp-icon--rtl fas fa-chevron-right"></i>',
			]
		)
	);
	?>
</div>
