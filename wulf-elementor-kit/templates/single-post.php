<?php
/**
 * A blog post in the kit's look (Wulf Kit › Settings › Blog posts): a title banner, the article, a
 * booking strip and more posts from the same category.
 *
 * @package WulfKit
 */

defined( 'ABSPATH' ) || exit;

get_header();
while ( have_posts() ) :
	the_post();
	$wk_post = get_post();
	?>
	<main id="content" class="wk-page-main wk-post-page">
		<?php WK_Site::post_banner( $wk_post ); ?>
		<div class="wk wk-prose wk-post" data-wk="prose">
			<section class="sec wk-post-sec">
				<div class="wrap">
					<article id="post-<?php the_ID(); ?>" class="prose wk-post-body">
						<?php
						the_content();
						wp_link_pages();
						?>
					</article>
					<?php
					$wk_tags = get_the_tags();
					if ( $wk_tags ) {
						echo '<p class="wk-post-tags">';
						foreach ( $wk_tags as $wk_tag ) {
							echo '<a href="' . esc_url( get_tag_link( $wk_tag ) ) . '">' . esc_html( $wk_tag->name ) . '</a>';
						}
						echo '</p>';
					}
					?>
				</div>
			</section>
		</div>
		<?php WK_Site::post_after( $wk_post ); ?>
	</main>
	<?php
endwhile;
get_footer();
