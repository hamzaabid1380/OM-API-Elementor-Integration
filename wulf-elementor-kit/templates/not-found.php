<?php
/**
 * "Page not found": the page chosen in Wulf Kit › Settings, sent with a 404 status.
 *
 * @package WulfKit
 */

defined( 'ABSPATH' ) || exit;

get_header();
?>
<main id="content" class="wk-page-main wk-not-found">
	<?php echo \Elementor\Plugin::$instance->frontend->get_builder_content_for_display( WK_Site::not_found_page(), true ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Elementor's own output. ?>
</main>
<?php
get_footer();
