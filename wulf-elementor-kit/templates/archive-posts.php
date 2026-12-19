<?php
/**
 * A category or tag page in the kit's look (Wulf Kit › Settings › Blog posts): a title banner, the
 * posts as cards with page numbers, and the booking strip.
 *
 * @package WulfKit
 */

defined( 'ABSPATH' ) || exit;

get_header();
?>
<main id="content" class="wk-page-main wk-archive-page">
	<?php
	WK_Site::archive_banner();
	WK_Site::archive_list();
	?>
</main>
<?php
get_footer();
