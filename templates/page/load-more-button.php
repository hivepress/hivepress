<?php
// Exit if accessed directly.
defined( 'ABSPATH' ) || exit;

global $wp_query;

$next_url = get_next_posts_page_link( $wp_query->max_num_pages );

if ( $next_url ) :
	?>
	<div class="hp-pagination">
		<a href="<?php echo esc_url( hivepress()->helper->encode_shortcodes( $next_url, true ) ); ?>" class="button"<?php if ( isset( $render_settings ) ) : ?> data-render="<?php echo esc_attr( wp_json_encode( $render_settings ) ); ?>"<?php endif; ?>><?php echo esc_html( hivepress()->translator->get_string( 'load_more' ) ); ?></a>
	</div>
	<?php
endif;
