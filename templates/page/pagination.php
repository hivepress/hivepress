<?php
// Exit if accessed directly.
defined( 'ABSPATH' ) || exit;
?>
<div class="hp-pagination"<?php if ( isset( $render_settings ) ) : ?> data-render="<?php echo hivepress()->helper->esc_json( wp_json_encode( $render_settings ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON escaped for the attribute by esc_json(). ?>"<?php endif; ?>>
	<?php
	the_posts_pagination(
		[
			'prev_text' => '<i class="hp-icon hp-icon--rtl fas fa-chevron-left"></i>',
			'next_text' => '<i class="hp-icon hp-icon--rtl fas fa-chevron-right"></i>',
		]
	);
	?>
</div>
