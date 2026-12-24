<?php
/**
 * Search results in the kit's look: a title banner, the search box (with results while typing), the
 * catalog's designs by product line, shop links, pages, the blog's posts with page numbers, and the
 * booking strip.
 *
 * @package WulfKit
 */

defined( 'ABSPATH' ) || exit;

WK_Search::record();
get_header();
?>
<main id="content" class="wk-page-main wk-search-page">
	<?php
	WK_Search::banner();
	WK_Search::body();
	WK_Search::posts_html();
	WK_Site::widget( 'wk-cta', array( 'layout' => 'card' ), 'wksr3' );
	?>
</main>
<?php
get_footer();
