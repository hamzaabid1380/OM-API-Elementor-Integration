<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once OM_CATALOG_DIR . 'includes/functions-pricing.php';

/**
 * Render the product-detail block (gallery + details) for one product.
 * Shared by the built-in single-product template and the "OM Single
 * Product" Elementor widget, so the markup — and the JavaScript hooks for
 * live price re-quoting and the gallery — stays identical everywhere.
 *
 * @param array  $product      Product record from the API.
 * @param string $product_line Line code, e.g. engagement-rings.
 * @param string $style_number The product's style number.
 * @param array  $args         show_* booleans to hide sections.
 * @return string HTML.
 */
function om_render_product_detail( $product, $product_line, $style_number, $args = array() ) {
	$args = wp_parse_args(
		$args,
		array(
			'show_gallery'        => true,
			'show_line_label'     => true,
			'show_title'          => true,
			'show_meta'           => true,
			// "Save" (heart) next to the title.
			'show_save'           => true,
			// "Drop a hint" under the buttons (Settings > Look & feel).
			'show_hint'           => true,
			'show_price'          => true,
			'show_description'    => true,
			'show_options'        => true,
			'show_stones'         => true,
			'show_variants'       => true,
			// auto = live price when a markup is set and OM returns one;
			// never = always show the fallback instead (no quote call).
			'price_display'       => 'auto',
			// What stands in for the price when none is shown:
			// text (e.g. "Call for pricing"), buttons (the buttons move
			// into the price spot) or none.
			'price_fallback'      => 'text',
			'price_placeholder'   => '',
			'price_link'          => '',
			'price_link_external' => false,
			'price_link_nofollow' => false,
			// Buttons: [ 'text', 'url', 'style' (solid|outline|text),
			// 'external', 'nofollow', 'show' (always|no_price|with_price),
			// 'icon_html', 'icon_position' (before|after), 'class' ]
			'buttons'             => array(),
			// Where the buttons sit: price (right under it),
			// after_options, after_description.
			'buttons_position'    => 'price',
			'buttons_layout'      => 'inline',
			// Ring builder: "Select this setting" on builder product lines.
			'show_builder'        => true,
			'builder_text'        => '',
			// Where it sits: 'price' (the first thing under the price) or
			// 'after_options'. The chosen metal/colour go with it either way.
			'builder_position'    => 'price',
			// "Inquire about this piece" form (or the booking calendar).
			'show_inquiry'        => true,
			'inquiry_heading'     => '',
			'inquiry_open'        => false,
			// Where it sits: 'buttons' (right under the buttons), 'end'
			// (after the details) or '' (Settings > OM Catalog > Inquiries).
			'inquiry_position'    => '',
			// Extra OM_Inquiry::render_form() options (intro, button, field
			// toggles, labels, custom_form...).
			'inquiry_options'     => array(),
			// How metal / colour / level / quality are chosen:
			// swatches (colour circles + pills), pills, dropdowns.
			'options_style'       => 'swatches',
			// Description, stone details and specifications as collapsible
			// sections (accordion) or always open (open).
			'details_style'       => 'accordion',
			'show_specs'          => true,
			// Ring size picker + size guide, on the lines in Settings.
			'show_size'           => true,
			'show_size_guide'     => true,
			// Phones: price + main button stay pinned to the bottom.
			'sticky_bar'          => true,
			// Wide screens: the gallery stays in view while details scroll.
			'sticky_gallery'      => true,
			// Quick view: compact version (no inquiry, links to the page).
			'compact'             => false,
			// "← Back to results": shown by the script when the visitor came
			// from a listing this visit; back_text overrides "Back to …".
			'back_link'           => false,
			'back_text'           => '',
			// Product videos: thumb (a tile in the gallery + "Watch
			// video" button) or first (the video leads, playing muted).
			'video_mode'          => 'first',
			// More gallery options, see om_render_gallery() (autoplay,
			// sound, fullscreen, watch_button, watch_text, video_label,
			// thumbs, zoom, lightbox, follow).
			'gallery'             => array(),
			// Quick view: the link to the full page.
			'full_link_text'      => '',
			// Open with the options in the URL (?om_metal=18 KT&om_color=Rose),
			// which is how a carat switch keeps the visitor's choices.
			'read_selection'      => true,
			// Short promises under the price ("Free resizing | …"); null =
			// Settings > Look & feel, '' = none.
			'trust_line'          => null,
			// Page design: modern (framed panels, cards, motion) or classic.
			// refined (builds on modern), modern or classic; '' = Settings.
			'design'              => '',
		)
	);
	$chosen  = '' !== (string) $args['design'] ? (string) $args['design'] : om_design();
	$design  = 'classic' === $chosen ? 'classic' : 'modern';
	$refined = 'refined' === $chosen;

	$default_metal   = $product['default_metal'] ?? '';
	$default_color   = $product['default_color'] ?? '';
	$default_level   = $product['default_level'] ?? '';
	$default_quality = $product['default_quality'] ?? '';
	if ( $args['read_selection'] ) {
		foreach ( array( 'metal' => 'metals', 'color' => 'colors', 'level' => 'levels', 'quality' => 'qualities' ) as $opt => $list ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only; checked against the product's own options.
			$wanted = isset( $_GET[ 'om_' . $opt ] ) ? sanitize_text_field( wp_unslash( $_GET[ 'om_' . $opt ] ) ) : '';
			if ( '' !== $wanted && in_array( $wanted, array_map( 'strval', (array) ( $product[ $list ] ?? array() ) ), true ) ) {
				${'default_' . $opt} = $wanted;
			}
		}
	}
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
	$selected_size = $args['read_selection'] && isset( $_GET['om_size'] ) && is_numeric( $_GET['om_size'] ) ? (float) $_GET['om_size'] : 0;
	$title           = (string) ( $product['title'] ?? $style_number );

	// ---- Price ----
	$price_text   = '';
	$price_reason = ''; // Why no price is shown (admins only).
	$can_requote  = false;

	if ( $args['show_price'] && 'never' !== $args['price_display'] ) {
		if ( ! om_markup_is_configured() ) {
			$price_reason = __( 'no pricing markup is set yet. Add one under Settings > OM Catalog > Pricing Markup.', 'om-catalog' );
		} else {
			$can_requote = true;
			$quote_args  = array_filter(
				array(
					'styleNumber' => $style_number,
					'metal'       => $default_metal,
					'color'       => $default_color,
					'level'       => $default_level,
					'quality'     => $default_quality,
				)
			);
			// The design's own default choice (not one from the address): a saved price can stand in
			// for crawlers and in a busy minute (see OM_API_Client::get_default_quotation()).
			$own_default = (string) $default_metal === (string) ( $product['default_metal'] ?? '' )
				&& (string) $default_color === (string) ( $product['default_color'] ?? '' )
				&& (string) $default_level === (string) ( $product['default_level'] ?? '' )
				&& (string) $default_quality === (string) ( $product['default_quality'] ?? '' );
			$quote       = $own_default
				? OM_API_Client::get_default_quotation( $product_line, $style_number, $quote_args )
				: OM_API_Client::get_quotation( $product_line, $quote_args );
			if ( ! is_wp_error( $quote ) && isset( $quote['price'] ) ) {
				$price_text = om_format_price( om_apply_markup( floatval( $quote['price'] ) ) );
			} else {
				$price_reason = is_wp_error( $quote )
					/* translators: %s: API error message. */
					? sprintf( __( 'Overnight Mountings returned an error for the default configuration: %s', 'om-catalog' ), $quote->get_error_message() )
					: __( 'Overnight Mountings returned no price for the default configuration.', 'om-catalog' );
			}
		}
	}
	$has_price = '' !== $price_text;

	$placeholder = '' !== trim( (string) $args['price_placeholder'] ) ? $args['price_placeholder'] : om_price_placeholder();
	$price_link  = '' !== trim( (string) $args['price_link'] ) ? $args['price_link'] : (string) get_option( 'om_price_link', '' );

	// Buttons that should currently be visible, and where they go.
	$buttons           = array_values( array_filter( (array) $args['buttons'], static function ( $b ) { return ! empty( $b['text'] ); } ) );
	$buttons_in_price  = $buttons && ! $has_price && 'buttons' === $args['price_fallback'];
	$buttons_position  = $buttons_in_price ? 'price' : $args['buttons_position'];
	$buttons_html      = $buttons ? om_render_action_buttons( $buttons, $has_price, $args['buttons_layout'] ) : '';
	// "Drop a hint": right under the buttons, wherever they sit.
	$hint_html = $args['show_hint'] && class_exists( 'OM_Hint' ) ? OM_Hint::button( $product_line, $style_number, (string) ( $product['title'] ?? $style_number ), ! empty( $product['images'][0] ) ? om_image_url( $product['images'][0] ) : '' ) : '';
	if ( '' !== $hint_html ) {
		if ( '' !== $buttons_html ) {
			$buttons_html .= $hint_html;
			$hint_html     = '';
		}
	}
	// Proof right under the buttons, from other plugins (the Wulf kit: the shop's Google rating, a
	// short review about this kind of jewelry, its promises). Without buttons it follows the price.
	$assure_html = $args['compact'] ? '' : (string) apply_filters( 'om_product_assurance', '', $product_line, $style_number );
	if ( '' !== $assure_html && '' !== $buttons_html ) {
		$buttons_html .= $assure_html;
		$assure_html   = '';
	}

	// Ring builder button: only for the builder's product lines, when a
	// builder page is set. Carries a diamond the customer already chose.
	$builder_url = '';
	if ( $args['show_builder'] && in_array( $product_line, om_builder_lines(), true ) ) {
		$rb_diamond  = isset( $_GET['rb_diamond'] ) ? sanitize_text_field( wp_unslash( $_GET['rb_diamond'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
		$builder_url = om_builder_url(
			array(
				'rb_setting' => $product_line . ':' . $style_number,
				'rb_diamond' => $rb_diamond,
			)
		);
	}
	$builder_html = '';
	if ( $builder_url ) {
		$builder_html = sprintf(
			'<div class="om-actions om-actions--builder"><a class="om-btn om-btn--solid om-builder-btn" href="%s" data-om-builder="%s">%s</a></div>',
			esc_url( $builder_url ),
			esc_url( $builder_url ),
			esc_html( '' !== trim( (string) $args['builder_text'] ) ? $args['builder_text'] : __( 'Select this setting', 'om-catalog' ) )
		);
	} elseif ( $args['show_builder'] && ! $args['compact'] && in_array( $product_line, om_builder_lines(), true ) && (int) get_option( 'om_builder_page', 0 ) >= 0 && current_user_can( 'manage_options' ) ) {
		// No page has the ring builder: tell admins, where the button would be.
		$builder_html = '<p class="om-admin-note"><strong>' . esc_html__( 'Only admins see this:', 'om-catalog' ) . '</strong> ' . esc_html__( '"Select this setting" is hidden because no published page has the ring builder. Add the OM Ring Builder widget to a page, or choose one under Settings > OM Catalog > Ring builder.', 'om-catalog' ) . '</p>';
	}

	// The inquiry form or booking calendar: right under the buttons (where
	// visitors decide to get in touch) or after the details.
	$inquiry_html = '';
	$inquiry_top  = false;
	if ( $args['show_inquiry'] && ! $args['compact'] ) {
		$inquiry_top  = 'buttons' === OM_Booking::product_position( (string) $args['inquiry_position'] );
		$inquiry_html = '<div id="om-inquiry" class="om-product-inquiry' . ( $inquiry_top ? ' om-product-inquiry--top' : '' ) . '">'
			. OM_Inquiry::render_form(
				(array) $args['inquiry_options'] + array(
					'title'   => $title,
					'style'   => $style_number,
					'line'    => $product_line,
					'url'     => om_product_url( $product_line, $style_number ),
					'price'   => $price_text,
					'heading' => '' !== trim( (string) $args['inquiry_heading'] ) ? $args['inquiry_heading'] : __( 'Inquire about this piece', 'om-catalog' ),
					'open'    => (bool) $args['inquiry_open'],
					'place'   => 'product',
				)
			)
			. '</div>';
	}

	ob_start();
	if ( $args['back_link'] ) {
		printf(
			'<nav class="om-back" aria-label="%s" data-om-back-text="%s" hidden><a class="om-back-link" href="#"><span class="om-back-arrow" aria-hidden="true"></span><span class="om-back-label">%s</span></a><span class="om-back-filters"></span></nav>',
			esc_attr__( 'Back to results', 'om-catalog' ),
			esc_attr( (string) $args['back_text'] ),
			esc_html__( 'Back to results', 'om-catalog' )
		);
	}
	?>
	<div class="om-product-wrap om-design-<?php echo esc_attr( $design ); ?><?php echo $refined ? ' om-design-refined om-refined' : ''; ?><?php echo $args['sticky_gallery'] ? ' om-sticky-gallery' : ''; ?><?php echo $args['compact'] ? ' om-product-wrap--compact' : ''; ?>"
		data-line="<?php echo esc_attr( $product_line ); ?>"
		data-style="<?php echo esc_attr( $style_number ); ?>"
		data-priced="<?php echo $can_requote ? '1' : '0'; ?>"
		data-om-recent-item="<?php echo esc_attr( wp_json_encode( array( 'u' => om_product_url( $product_line, $style_number ), 'l' => $product_line, 't' => $title, 'v' => (string) ( $product['variant_name'] ?? '' ), 's' => $style_number, 'i' => ! empty( $product['images'][0] ) ? om_image_url( $product['images'][0] ) : '' ) ) ); ?>">

		<?php
		if ( $args['show_gallery'] ) {
			echo om_render_gallery( $product, $title, array( 'video_mode' => $args['video_mode'], 'color' => $default_color, 'line' => $product_line ) + (array) $args['gallery'] ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in the renderer.
		}
		?>

		<div class="om-product-details">
			<?php if ( $args['show_line_label'] ) : ?>
				<?php
				// Links to the page that lists the line (the breadcrumb's middle step), when one does.
				$line_name = ucwords( str_replace( '-', ' ', $product_line ) );
				$line_page = class_exists( 'OM_SEO' ) ? OM_SEO::line_page( $product_line ) : null;
				?>
				<p class="om-line-label"><?php if ( $line_page ) : ?><a href="<?php echo esc_url( $line_page['url'] ); ?>"><?php echo esc_html( $line_name ); ?></a><?php else : ?><?php echo esc_html( $line_name ); ?><?php endif; ?></p>
			<?php endif; ?>

			<?php
			$save_html = $args['show_save'] && class_exists( 'OM_Saved' ) ? OM_Saved::button( $product_line, $style_number, $title, ! empty( $product['images'][0] ) ? om_image_url( $product['images'][0] ) : '', om_product_url( $product_line, $style_number ), 'om-save-toggle--page' ) : '';
			?>
			<?php if ( $args['show_title'] ) : ?>
				<?php if ( '' !== $save_html ) : ?>
					<div class="om-title-row"><h1 class="om-product-title"><?php echo esc_html( $title ); ?></h1><?php echo $save_html; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in the helper. ?></div>
				<?php else : ?>
					<h1 class="om-product-title"><?php echo esc_html( $title ); ?></h1>
				<?php endif; ?>
			<?php elseif ( '' !== $save_html ) : ?>
				<div class="om-title-row"><?php echo $save_html; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in the helper. ?></div>
			<?php endif; ?>

			<?php if ( $args['show_meta'] ) : ?>
				<p class="om-style-meta">
					<?php if ( ! empty( $product['variant_name'] ) ) : ?>
						<span class="om-variant-name"><?php echo esc_html( $product['variant_name'] ); ?></span>
						<span class="om-meta-sep">&middot;</span>
					<?php endif; ?>
					<span class="om-style-number"><?php echo esc_html( 'Style ' . $style_number ); ?></span>
					<button type="button" class="om-copy-style" data-om-copy="<?php echo esc_attr( $style_number ); ?>" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: style number. */ __( 'Copy style number %s', 'om-catalog' ), $style_number ) ); ?>"><span class="om-copy-icon" aria-hidden="true"></span><span class="om-copy-done" aria-live="polite"></span></button>
				</p>
			<?php endif; ?>

			<?php if ( $args['show_price'] ) : ?>
				<?php
				// The fallback is always rendered (hidden while a price shows)
				// so the script can swap to it if a re-quote fails.
				$fallback_html = '';
				if ( 'text' === $args['price_fallback'] ) {
					$fallback_html = '' !== $price_link
						? sprintf(
							'<a class="om-price-link" href="%s"%s%s>%s</a>',
							esc_url( $price_link ),
							$args['price_link_external'] ? ' target="_blank"' : '',
							( $args['price_link_external'] || $args['price_link_nofollow'] ) ? ' rel="' . esc_attr( trim( ( $args['price_link_external'] ? 'noopener ' : '' ) . ( $args['price_link_nofollow'] ? 'nofollow' : '' ) ) ) . '"' : '',
							esc_html( $placeholder )
						)
						: '<span class="om-price-text">' . esc_html( $placeholder ) . '</span>';
				}
				$show_slot = $has_price || '' !== $fallback_html || $buttons_in_price;
				?>
				<?php if ( $show_slot ) : ?>
					<div class="om-price<?php echo $has_price ? '' : ' is-fallback'; ?>" aria-live="polite">
						<?php if ( $can_requote ) : ?>
							<span class="om-price-amount"<?php echo $has_price ? '' : ' hidden'; ?>><?php echo esc_html( $price_text ); ?></span>
							<?php if ( $has_price && $args['show_options'] && ! $args['compact'] ) : ?>
								<span class="om-price-note"><?php esc_html_e( 'Updates with your choices', 'om-catalog' ); ?></span>
							<?php endif; ?>
						<?php endif; ?>
						<?php if ( '' !== $fallback_html ) : ?>
							<span class="om-price-fallback"<?php echo $has_price ? ' hidden' : ''; ?>><?php echo $fallback_html; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped above. ?></span>
						<?php endif; ?>
					</div>
				<?php endif; ?>

				<?php
				$trust = null === $args['trust_line'] ? (string) get_option( 'om_trust_line', '' ) : (string) $args['trust_line'];
				$trust = array_filter( array_map( 'trim', explode( '|', $trust ) ), 'strlen' );
				?>
				<?php if ( $trust ) : ?>
					<ul class="om-trust">
						<?php foreach ( array_slice( $trust, 0, 5 ) as $promise ) : ?>
							<li><?php echo esc_html( $promise ); ?></li>
						<?php endforeach; ?>
					</ul>
				<?php endif; ?>

				<?php if ( ! $has_price && '' !== $price_reason && 'never' !== $args['price_display'] && current_user_can( 'manage_options' ) ) : ?>
					<p class="om-admin-note"><strong><?php esc_html_e( 'Only admins see this:', 'om-catalog' ); ?></strong> <?php echo esc_html( sprintf( /* translators: %s: reason. */ __( 'no price is shown because %s', 'om-catalog' ), lcfirst( $price_reason ) ) ); ?></p>
				<?php endif; ?>
			<?php endif; ?>

			<?php
			if ( 'after_options' !== $args['builder_position'] ) {
				echo $builder_html; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped above.
			}
			if ( 'price' === $buttons_position ) {
				echo $buttons_html; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in om_render_action_buttons().
			}
			// No buttons on this page: the hint line follows the price.
			echo $hint_html; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in OM_Hint::button().
			echo $assure_html; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped by the plugin that adds it.
			if ( $inquiry_top && ( 'price' === $buttons_position || '' === $buttons_html ) ) {
				echo $inquiry_html; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in the renderer.
				$inquiry_html = '';
			}
			?>

			<?php
			// ---- Options: metal, colour, level, quality, carat, ring size ----
			$size_lines = array_filter( array_map( 'trim', explode( ',', (string) get_option( 'om_size_lines', 'engagement-rings,wedding-bands,fashion-rings' ) ) ) );
			$show_size  = $args['show_size'] && in_array( $product_line, $size_lines, true );
			$variants   = ( $args['show_variants'] && ! empty( $product['product_variants'] ) && count( $product['product_variants'] ) > 1 ) ? $product['product_variants'] : array();
			// One link per carat: colour variants of the same size (their own
			// style numbers at OM) would otherwise repeat "1 ct".
			if ( $variants ) {
				$by_name = array();
				foreach ( $variants as $variant ) {
					if ( empty( $variant['style_number'] ) ) {
						continue;
					}
					$name = strtolower( trim( (string) ( $variant['variant_name'] ?? $variant['style_number'] ) ) );
					if ( ! isset( $by_name[ $name ] ) || $variant['style_number'] === $style_number ) {
						$by_name[ $name ] = $variant;
					}
				}
				$variants = count( $by_name ) > 1 ? array_values( $by_name ) : array();
			}
			?>
			<?php if ( $args['show_options'] || $variants || $show_size ) : ?>
				<div class="om-options-form om-options--<?php echo esc_attr( $args['options_style'] ); ?>" data-om-options>
					<?php
					if ( $args['show_options'] ) {
						$groups = array(
							'metal'   => array( __( 'Metal', 'om-catalog' ), (array) ( $product['metals'] ?? array() ), $default_metal ),
							'color'   => array( __( 'Color', 'om-catalog' ), (array) ( $product['colors'] ?? array() ), $default_color ),
							'level'   => array( __( 'Setting', 'om-catalog' ), (array) ( $product['levels'] ?? array() ), $default_level ),
							'quality' => array( __( 'Diamond quality', 'om-catalog' ), (array) ( $product['qualities'] ?? array() ), $default_quality ),
						);
						foreach ( $groups as $name => $def ) {
							if ( $def[1] ) {
								echo om_render_option_group( $name, $def[0], $def[1], $def[2], $args['options_style'] ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in the renderer.
							}
						}
					}
					?>
					<?php if ( $variants ) : ?>
						<div class="om-opt om-opt--variants">
							<p class="om-opt-label"><span class="om-opt-name"><?php esc_html_e( 'Carat', 'om-catalog' ); ?></span><?php if ( ! empty( $product['variant_name'] ) ) : ?><span class="om-opt-sep">: </span><span class="om-opt-current"><?php echo esc_html( $product['variant_name'] ); ?></span><?php endif; ?></p>
							<div class="om-variants">
								<?php foreach ( $variants as $variant ) :
									if ( empty( $variant['style_number'] ) ) {
										continue;
									}
									$is_current = ( $variant['style_number'] === $style_number );
									?>
									<a class="om-variant-link<?php echo $is_current ? ' is-current' : ''; ?>" data-om-keep-options data-om-line="<?php echo esc_attr( $product_line ); ?>" data-om-style="<?php echo esc_attr( $variant['style_number'] ); ?>"
										<?php echo $is_current ? 'aria-current="page"' : ''; ?>
										href="<?php echo esc_url( om_product_url( $product_line, $variant['style_number'] ) ); ?>">
										<?php echo esc_html( ! empty( $variant['variant_name'] ) ? $variant['variant_name'] : $variant['style_number'] ); ?>
									</a>
								<?php endforeach; ?>
							</div>
						</div>
					<?php endif; ?>
					<?php if ( $show_size ) : ?>
						<div class="om-opt om-opt--size" data-om-opt="finger_size" data-om-label="<?php esc_attr_e( 'Ring size', 'om-catalog' ); ?>">
							<div class="om-opt-head">
								<label class="om-opt-label" for="om-size-<?php echo esc_attr( sanitize_title( $style_number ) ); ?>"><?php esc_html_e( 'Ring size', 'om-catalog' ); ?></label>
								<?php if ( $args['show_size_guide'] ) : ?>
									<button type="button" class="om-size-guide-link" data-om-size-guide><?php esc_html_e( 'Size guide', 'om-catalog' ); ?></button>
								<?php endif; ?>
							</div>
							<select id="om-size-<?php echo esc_attr( sanitize_title( $style_number ) ); ?>" name="finger_size" class="om-option">
								<option value=""><?php esc_html_e( 'Select your size', 'om-catalog' ); ?></option>
								<?php for ( $size = 3; $size <= 13; $size += 0.5 ) : ?>
									<option value="<?php echo esc_attr( $size ); ?>"<?php selected( $selected_size, $size ); ?>><?php echo esc_html( $size ); ?></option>
								<?php endfor; ?>
								<option value="unsure"><?php esc_html_e( 'Not sure — help me find it', 'om-catalog' ); ?></option>
							</select>
						</div>
					<?php endif; ?>
				</div>
			<?php endif; ?>

			<?php
			if ( 'after_options' === $args['builder_position'] ) {
				echo $builder_html; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped above.
			}
			if ( 'after_options' === $buttons_position ) {
				echo $buttons_html; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in om_render_action_buttons().
				if ( $inquiry_top ) {
					echo $inquiry_html; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in the renderer.
					$inquiry_html = '';
				}
			}
			?>

			<?php
			// ---- Details: description, stone details, specifications ----
			$sections = array();
			if ( $args['show_description'] && ! empty( $product['description'] ) ) {
				$sections['description'] = array( __( 'Description', 'om-catalog' ), '<div class="om-description">' . wp_kses_post( wpautop( $product['description'] ) ) . '</div>' );
			}
			if ( $args['show_stones'] && ! empty( $product['stone_breakdown'] ) ) {
				$rows = '';
				foreach ( $product['stone_breakdown'] as $stone ) {
					$rows .= '<tr><th scope="row">' . esc_html( trim( ( $stone['quantity'] ?? '' ) . ' × ' . ( $stone['shape'] ?? '' ) . ' ' . ( $stone['type'] ?? '' ) ) ) . '</th><td>' . esc_html( isset( $stone['carat'] ) ? $stone['carat'] . ' ct' : '' ) . '</td><td>' . esc_html( $stone['dimension'] ?? '' ) . '</td></tr>';
				}
				$sections['stones'] = array( __( 'Stone details', 'om-catalog' ), '<table class="om-stone-table">' . $rows . '</table>' );
			}
			if ( $args['show_specs'] ) {
				$specs = array_filter(
					array(
						__( 'Style number', 'om-catalog' )     => $style_number,
						__( 'Collection', 'om-catalog' )       => ucwords( str_replace( '-', ' ', $product_line ) ),
						__( 'Carat', 'om-catalog' )            => (string) ( $product['variant_name'] ?? '' ),
						__( 'Available metals', 'om-catalog' ) => implode( ', ', (array) ( $product['metals'] ?? array() ) ),
						__( 'Metal colors', 'om-catalog' )    => implode( ', ', (array) ( $product['colors'] ?? array() ) ),
					),
					'strlen'
				);
				$list = '';
				foreach ( $specs as $label => $value ) {
					$list .= '<div><dt>' . esc_html( $label ) . '</dt><dd>' . esc_html( $value ) . '</dd></div>';
				}
				$sections['specs'] = array( __( 'Specifications', 'om-catalog' ), '<dl class="om-specs">' . $list . '</dl>' );
			}
			if ( $args['compact'] ) {
				$sections = array_intersect_key( $sections, array( 'description' => 1 ) );
			}
			?>
			<?php if ( $sections ) : ?>
				<div class="om-details om-details--<?php echo esc_attr( $args['details_style'] ); ?>">
					<?php
					$first = true;
					foreach ( $sections as $key => $section ) {
						if ( 'accordion' === $args['details_style'] ) {
							// The description starts open; the rest folded.
							printf(
								'<details class="om-acc om-acc--%1$s"%2$s><summary class="om-acc-title">%3$s</summary><div class="om-acc-body">%4$s</div></details>',
								esc_attr( $key ),
								( $first && 'description' === $key ) ? ' open' : '',
								esc_html( $section[0] ),
								$section[1] // phpcs:ignore WordPress.Security.EscapeOutput -- escaped above.
							);
						} else {
							printf( '<section class="om-acc om-acc--%1$s is-static"><h2 class="om-acc-title">%2$s</h2><div class="om-acc-body">%3$s</div></section>', esc_attr( $key ), esc_html( $section[0] ), $section[1] ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped above.
						}
						$first = false;
					}
					?>
				</div>
			<?php endif; ?>

			<?php
			if ( 'after_description' === $buttons_position ) {
				echo $buttons_html; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in om_render_action_buttons().
			}
			?>

			<?php if ( $args['compact'] ) : ?>
				<a class="om-qv-full" data-om-keep-options href="<?php echo esc_url( om_product_url( $product_line, $style_number ) ); ?>"><?php echo esc_html( '' !== trim( (string) $args['full_link_text'] ) ? $args['full_link_text'] : __( 'View full details', 'om-catalog' ) ); ?> &rarr;</a>
			<?php endif; ?>

			<?php
			// At the end of the details (or the buttons came last).
			echo $inquiry_html; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in the renderer.
			?>

			<?php if ( $args['sticky_bar'] && ! $args['compact'] ) : ?>
				<div class="om-sticky-bar" hidden aria-hidden="true">
					<div class="om-sticky-info">
						<span class="om-sticky-title"><?php echo esc_html( $title ); ?></span>
						<span class="om-sticky-price"><?php echo esc_html( $has_price ? $price_text : '' ); ?></span>
					</div>
					<?php $calendar_only = $args['show_inquiry'] && 'booking' === OM_Booking::mode( 'product', (string) ( ( (array) $args['inquiry_options'] )['booking'] ?? '' ) ); ?>
					<button type="button" class="om-sticky-cta"><?php echo esc_html( $builder_url ? ( '' !== trim( (string) $args['builder_text'] ) ? $args['builder_text'] : __( 'Select this setting', 'om-catalog' ) ) : ( $calendar_only ? __( 'Book now', 'om-catalog' ) : __( 'Inquire', 'om-catalog' ) ) ); ?></button>
				</div>
			<?php endif; ?>

			<?php
			if ( $show_size && $args['show_size_guide'] ) {
				om_print_size_guide();
			}
			?>
		</div>
	</div>
	<?php
	return ob_get_clean();
}

/**
 * Resolve an entry of a product's videos[] to a URL (string or
 * {url|video_url|src|href}).
 */
function om_video_url( $video ) {
	if ( is_string( $video ) ) {
		return $video;
	}
	if ( is_array( $video ) ) {
		foreach ( array( 'url', 'video_url', 'src', 'href' ) as $key ) {
			if ( ! empty( $video[ $key ] ) && is_string( $video[ $key ] ) ) {
				return $video[ $key ];
			}
		}
	}
	return '';
}

/** array_is_list() for PHP < 8.1. */
function om_is_list( $value ) {
	return is_array( $value ) && array_keys( $value ) === range( 0, count( $value ) - 1 ) || array() === $value;
}

/**
 * Words that mark a photo/video file as showing one metal colour, e.g.
 * 83295-P-YG-1.jpg or ring_rose_side.png. Colours OM adds later are
 * matched by their own name.
 *
 * @return array colour => tokens.
 */
function om_color_tokens( $colors ) {
	$known = array(
		'white'  => array( 'white', 'wht', 'wg', 'w', 'platinum', 'plat', 'pt' ),
		'yellow' => array( 'yellow', 'yel', 'yg', 'y' ),
		'rose'   => array( 'rose', 'pink', 'rg', 'pg', 'r' ),
	);
	$out = array();
	foreach ( (array) $colors as $color ) {
		$color = (string) $color;
		$key   = strtolower( trim( $color ) );
		if ( '' === $key ) {
			continue;
		}
		$out[ $color ] = $known[ $key ] ?? array_filter( preg_split( '/[^a-z0-9]+/', $key ) );
	}
	return $out;
}

/** Which of $colors a photo/video entry shows ('' = not colour-specific). */
function om_media_entry_color( $entry, $url, $tokens ) {
	// An explicit colour on the entry wins.
	if ( is_array( $entry ) ) {
		foreach ( array( 'color', 'colour', 'metal_color', 'metalColor', 'metal_colour' ) as $key ) {
			if ( ! empty( $entry[ $key ] ) && is_string( $entry[ $key ] ) ) {
				foreach ( array_keys( $tokens ) as $color ) {
					if ( 0 === strcasecmp( $color, trim( $entry[ $key ] ) ) ) {
						return $color;
					}
				}
			}
		}
	}
	$name  = strtolower( (string) pathinfo( (string) wp_parse_url( $url, PHP_URL_PATH ), PATHINFO_FILENAME ) );
	$words = array_filter( preg_split( '/[^a-z0-9]+/', $name ) );
	// Also read codes glued to numbers: 14KY, 18kw, W1, YG2, 2Y (a style
	// suffix) -> y, w, w, yg, y.
	foreach ( $words as $word ) {
		$bare = preg_replace( '/^\d+k?|\d+$/', '', $word );
		if ( '' !== $bare && $bare !== $word ) {
			$words[] = $bare;
		}
	}
	$found = array();
	foreach ( $tokens as $color => $list ) {
		if ( array_intersect( $list, $words ) ) {
			$found[] = $color;
		}
	}
	// One colour only; a name matching several says nothing reliable.
	return 1 === count( $found ) ? $found[0] : '';
}

/**
 * A product's photos and videos, each tagged with the metal colour it
 * shows when OM's data makes that clear: an explicit color on the entry,
 * images grouped by colour ({"White": [...], "Yellow": [...]}), or file
 * names (…-YG-1.jpg). Tags are kept only when at least two colours are
 * told apart; otherwise everything is treated as neutral.
 *
 * @return array [ 'images' => [ [url, color] ], 'videos' => [ [url, color] ], 'by_color' => bool ]
 */
function om_product_media( $product, $extra = array() ) {
	$colors = (array) ( $product['colors'] ?? array() );
	$tokens = om_color_tokens( $colors );
	$images = array();

	$raw = $product['images'] ?? array();
	foreach ( array( 'images_by_color', 'imagesByColor', 'color_images', 'colorImages' ) as $key ) {
		if ( empty( $raw ) && ! empty( $product[ $key ] ) && is_array( $product[ $key ] ) ) {
			$raw = $product[ $key ];
		}
	}
	$raw = (array) $raw;
	if ( $raw && ! om_is_list( $raw ) ) {
		// Grouped by colour.
		foreach ( $raw as $group => $list ) {
			$match = '';
			foreach ( array_keys( $tokens ) as $color ) {
				if ( 0 === strcasecmp( $color, trim( (string) $group ) ) ) {
					$match = $color;
				}
			}
			foreach ( (array) ( is_array( $list ) && om_is_list( $list ) ? $list : array( $list ) ) as $entry ) {
				$url = om_image_url( $entry );
				if ( '' !== $url ) {
					$images[] = array( 'url' => $url, 'color' => $match );
				}
			}
		}
	} else {
		foreach ( $raw as $entry ) {
			$url = om_image_url( $entry );
			if ( '' !== $url ) {
				$images[] = array( 'url' => $url, 'color' => $tokens ? om_media_entry_color( $entry, $url, $tokens ) : '' );
			}
		}
	}

	$videos = array();
	foreach ( om_product_videos( $product ) as $url ) {
		$videos[] = array( 'url' => $url, 'color' => $tokens ? om_media_entry_color( $url, $url, $tokens ) : '' );
	}

	// Photos of the colour variants (separate designs at OM): the parent's
	// own untagged photos then show its default colour.
	if ( $extra ) {
		$default = (string) ( $product['default_color'] ?? '' );
		foreach ( $images as &$image ) {
			if ( '' === $image['color'] && '' !== $default ) {
				$image['color'] = $default;
			}
		}
		unset( $image );
		$known = wp_list_pluck( $images, 'url' );
		foreach ( $extra as $entry ) {
			if ( ! in_array( $entry['url'], $known, true ) ) {
				$images[] = $entry;
				$known[]  = $entry['url'];
			}
		}
	}

	$seen = array_unique( array_filter( wp_list_pluck( $images, 'color' ) ) );
	$by_color = count( $seen ) >= 2;
	if ( ! $by_color ) {
		foreach ( $images as &$image ) {
			$image['color'] = '';
		}
		unset( $image );
	}
	if ( count( array_unique( array_filter( wp_list_pluck( $videos, 'color' ) ) ) ) < 2 ) {
		foreach ( $videos as &$video ) {
			$video['color'] = '';
		}
		unset( $video );
	}

	return array(
		'images'   => array_slice( $images, 0, 36 ),
		'videos'   => array_slice( $videos, 0, 6 ),
		'by_color' => $by_color,
	);
}

/**
 * Photos of a product's metal-colour variants. At Overnight Mountings a
 * colour is often its own design (style number) — hidden from listings by
 * parentsOnly — with its own photos, while the product itself only has its
 * default colour's. This looks the variants up (one cached call) and tags
 * each variant's photos with its colour. Variants in the default colour
 * (e.g. carat sizes) are ignored.
 *
 * @return array[] [ url, color ] entries, [] when there are none.
 */
function om_colour_variant_images( $product, $line ) {
	$colors  = (array) ( $product['colors'] ?? array() );
	$default = (string) ( $product['default_color'] ?? '' );
	$parent  = strtoupper( (string) ( $product['style_number'] ?? '' ) );
	$tokens  = om_color_tokens( $colors );
	if ( '' === (string) $line || count( $tokens ) < 2 ) {
		return array();
	}
	$hints = array();
	foreach ( (array) ( $product['product_variants'] ?? array() ) as $variant ) {
		$sn = is_array( $variant ) ? (string) ( $variant['style_number'] ?? '' ) : '';
		if ( '' === $sn || strtoupper( $sn ) === $parent ) {
			continue;
		}
		// A colour on the variant, in its name ("Yellow Gold") or in its
		// style number's suffix (…-Y, …2Y).
		$hints[ $sn ] = om_media_entry_color( $variant, trim( ( $variant['variant_name'] ?? '' ) . ' ' . $sn ), $tokens );
	}
	if ( ! $hints ) {
		return array();
	}
	$styles = array_slice( array_keys( $hints ), 0, 24 );
	$key    = 'om_varmedia_' . md5( $line . '|' . $parent . '|' . implode( ',', $styles ) );
	$cached = get_transient( $key );
	if ( is_array( $cached ) ) {
		return $cached;
	}
	$result  = OM_API_Client::get_products( $line, array( 'styleNumber' => implode( ',', $styles ), 'parentsOnly' => 'false', 'limit' => 50 ) );
	$entries = array();
	foreach ( is_wp_error( $result ) ? array() : (array) ( $result['products'] ?? array() ) as $variant ) {
		$sn     = (string) ( $variant['style_number'] ?? '' );
		$vcols  = (array) ( $variant['colors'] ?? array() );
		$colour = $hints[ $sn ] ?? '';
		if ( '' === $colour ) {
			$colour = 1 === count( $vcols ) ? (string) reset( $vcols ) : (string) ( $variant['default_color'] ?? '' );
		}
		// Only real colour variants, in a colour this product offers.
		$match = '';
		foreach ( array_keys( $tokens ) as $offered ) {
			if ( 0 === strcasecmp( $offered, $colour ) ) {
				$match = $offered;
			}
		}
		if ( '' === $match || 0 === strcasecmp( $match, $default ) ) {
			continue;
		}
		foreach ( array_slice( (array) ( $variant['images'] ?? array() ), 0, 8 ) as $image ) {
			$url = om_image_url( $image );
			if ( '' !== $url ) {
				$entries[] = array( 'url' => $url, 'color' => $match );
			}
		}
	}
	set_transient( $key, $entries, ( is_wp_error( $result ) ? 10 : 12 * 60 ) * MINUTE_IN_SECONDS );
	return $entries;
}

/** Media entries for one colour: that colour's plus the neutral ones, colour first. */
function om_media_for_color( $entries, $color ) {
	if ( '' === (string) $color ) {
		return $entries;
	}
	$own     = array_filter( $entries, static function ( $e ) use ( $color ) { return 0 === strcasecmp( $e['color'], $color ); } );
	$neutral = array_filter( $entries, static function ( $e ) { return '' === $e['color']; } );
	return $own ? array_values( array_merge( $own, $neutral ) ) : $entries;
}

/**
 * The two photos a listing card shows (main + hover), in the colour the
 * visitor filtered by, else the product's default colour.
 *
 * @return string[] [ main, hover ]
 */
function om_card_images( $product, $color = '' ) {
	$media = om_product_media( $product );
	$list  = $media['images'];
	if ( $media['by_color'] ) {
		$want = '' !== (string) $color ? $color : (string) ( $product['default_color'] ?? '' );
		// A filter like "White,Yellow": the first that has photos.
		foreach ( array_map( 'trim', explode( ',', $want ) ) as $one ) {
			$picked = om_media_for_color( $list, $one );
			if ( $picked !== $list || '' === $one ) {
				$list = $picked;
				break;
			}
		}
	}
	return array( $list[0]['url'] ?? '', $list[1]['url'] ?? '' );
}

/**
 * Product gallery: large image (click to open the lightbox, hover to zoom
 * on desktop), a filmstrip of angles and any videos. Videos play in place:
 * files (mp4/webm/mov) in a <video>, anything else (YouTube, Vimeo, a
 * 360° viewer) in an iframe.
 *
 * @param array        $product
 * @param string       $title
 * @param array|string $opts    Options (or, as before, just the video mode):
 *   video_mode   first|thumb     autoplay   bool (video first: play on load)
 *   sound        bool (toggle)   fullscreen bool (expand button)
 *   watch_button bool            watch_text string
 *   video_label  string (thumb)  thumbs     left|bottom|none
 *   zoom         bool            lightbox   bool
 *   follow       bool (photos follow the selected metal colour)
 *   color        string (colour selected when the page opens)
 */
function om_render_gallery( $product, $title, $opts = array() ) {
	if ( is_string( $opts ) ) {
		$opts = array( 'video_mode' => $opts );
	}
	$o = wp_parse_args(
		$opts,
		array(
			'video_mode'   => 'thumb',
			'autoplay'     => true,
			'sound'        => true,
			'fullscreen'   => true,
			'watch_button' => true,
			'watch_text'   => '',
			'video_label'  => '',
			'thumbs'       => 'left',
			'zoom'         => true,
			'lightbox'     => true,
			'follow'       => true,
			'color'        => '',
			'line'         => '',
		)
	);

	$media  = om_product_media( $product, $o['follow'] ? om_colour_variant_images( $product, $o['line'] ) : array() );
	$follow = $o['follow'] && $media['by_color'];
	$color  = $follow ? (string) ( '' !== $o['color'] ? $o['color'] : ( $product['default_color'] ?? '' ) ) : '';

	if ( ! $media['images'] && ! $media['videos'] ) {
		return '';
	}

	// What shows first: the selected colour's photos/videos (others are
	// in the filmstrip, hidden until their colour is picked).
	$vis_images = $color ? om_media_for_color( $media['images'], $color ) : $media['images'];
	$vis_videos = $color ? om_media_for_color( $media['videos'], $color ) : $media['videos'];
	$shown      = static function ( $entry ) use ( $color ) {
		return '' === $color || '' === $entry['color'] || 0 === strcasecmp( $entry['color'], $color );
	};
	$main_image  = $vis_images[0]['url'] ?? '';
	$main_video  = $vis_videos[0]['url'] ?? '';
	$video_first = '' !== $main_video && ( 'first' === $o['video_mode'] || '' === $main_image );
	$poster      = $main_image;
	$watch_text  = '' !== trim( (string) $o['watch_text'] ) ? $o['watch_text'] : __( 'Watch video', 'om-catalog' );
	$video_label = '' !== trim( (string) $o['video_label'] ) ? $o['video_label'] : __( 'Video', 'om-catalog' );
	$thumbs_pos  = in_array( $o['thumbs'], array( 'left', 'bottom', 'none' ), true ) ? $o['thumbs'] : 'left';

	$classes = 'om-product-gallery om-thumbs-' . $thumbs_pos
		. ( $media['videos'] ? ' has-video' : '' )
		. ( $video_first ? ' is-video-first' : '' )
		. ( $o['zoom'] ? '' : ' om-no-zoom' );
	$data    = ( $o['lightbox'] ? '' : ' data-om-no-lightbox' )
		. ( $o['sound'] ? '' : ' data-om-no-sound' )
		. ( $o['autoplay'] ? '' : ' data-om-no-autoplay' )
		. ( $follow ? ' data-om-follow' : '' );

	ob_start();
	?>
	<div class="<?php echo esc_attr( $classes ); ?>" data-om-gallery<?php echo $data; // phpcs:ignore WordPress.Security.EscapeOutput -- fixed strings. ?>>
		<div class="om-main-media">
			<?php if ( '' !== $main_image ) : ?>
				<button type="button" class="om-zoom" aria-label="<?php esc_attr_e( 'Enlarge image', 'om-catalog' ); ?>"<?php echo $video_first ? ' hidden' : ''; ?>>
					<img class="om-main-image" src="<?php echo esc_url( $main_image ); ?>" alt="<?php echo esc_attr( $title ); ?>" fetchpriority="high" />
				</button>
			<?php endif; ?>
			<div class="om-main-video"<?php echo $video_first ? '' : ' hidden'; ?>>
				<?php if ( $video_first ) : ?>
					<?php echo om_video_embed( $main_video, $title, (bool) $o['autoplay'], $poster, true ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in the renderer. ?>
				<?php endif; ?>
			</div>
			<?php if ( $media['videos'] && $o['fullscreen'] && $o['lightbox'] ) : ?>
				<button type="button" class="om-media-expand" aria-label="<?php esc_attr_e( 'Full screen', 'om-catalog' ); ?>"<?php echo $video_first ? '' : ' hidden'; ?>><span aria-hidden="true"></span></button>
			<?php endif; ?>
			<?php $count = count( array_filter( $media['images'], $shown ) ) + count( array_filter( $media['videos'], $shown ) ); ?>
			<?php if ( $count > 1 ) : ?>
				<span class="om-media-count" aria-hidden="true"><span class="om-media-index">1</span> / <span class="om-media-total"><?php echo (int) $count; ?></span></span>
			<?php endif; ?>
			<?php if ( $media['videos'] && $media['images'] && $o['watch_button'] ) : ?>
				<button type="button" class="om-watch-video"<?php echo $video_first ? ' hidden' : ''; ?>><span class="om-watch-icon" aria-hidden="true"></span><span class="om-watch-text"><?php echo esc_html( $watch_text ); ?></span></button>
			<?php endif; ?>
		</div>
		<?php
		// Admins only: why photos don't follow the metal colour, with the
		// names OM uses, so the matching can be tuned to the real data.
		if ( $o['follow'] && ! $follow && count( (array) ( $product['colors'] ?? array() ) ) > 1 && current_user_can( 'manage_options' ) ) {
			$names = array();
			foreach ( array_slice( (array) ( $product['images'] ?? array() ), 0, 3 ) as $img ) {
				$names[] = is_array( $img ) ? wp_json_encode( $img ) : basename( (string) wp_parse_url( om_image_url( $img ), PHP_URL_PATH ) );
			}
			$variants = array();
			foreach ( array_slice( (array) ( $product['product_variants'] ?? array() ), 0, 4 ) as $variant ) {
				$variants[] = is_array( $variant ) ? trim( ( $variant['style_number'] ?? '' ) . ' ' . ( $variant['variant_name'] ?? '' ) ) : '';
			}
			printf(
				'<p class="om-admin-note om-admin-note--media"><strong>%s</strong> %s <br /><small>%s %s<br />%s %s</small></p>',
				esc_html__( 'Only admins see this:', 'om-catalog' ),
				esc_html__( 'the photos don\'t switch with the metal color because Overnight Mountings\' data for this design doesn\'t tell the colors apart.', 'om-catalog' ),
				esc_html__( 'Image names:', 'om-catalog' ),
				esc_html( implode( ' | ', $names ) ),
				esc_html__( 'Variants:', 'om-catalog' ),
				esc_html( $variants ? implode( ' | ', array_filter( $variants ) ) : '—' )
			);
		}
		?>
		<?php if ( count( $media['images'] ) + count( $media['videos'] ) > 1 ) : ?>
			<div class="om-thumbs" role="group" aria-label="<?php esc_attr_e( 'Pictures and videos', 'om-catalog' ); ?>"<?php echo 'none' === $thumbs_pos ? ' hidden' : ''; ?>>
				<?php
				$video_thumbs = '';
				foreach ( $media['videos'] as $entry ) {
					$video_thumbs .= sprintf(
						'<button type="button" class="om-thumb-btn om-thumb--video%1$s" data-video="%2$s"%6$s%7$s aria-label="%3$s">%4$s<span class="om-play" aria-hidden="true"></span><span class="om-thumb-label">%5$s</span></button>',
						( $video_first && $entry['url'] === $main_video ) ? ' is-active' : '',
						esc_attr( om_video_embed( $entry['url'], $title, true, $poster ) ),
						esc_attr__( 'Play video', 'om-catalog' ),
						$poster ? '<img class="om-thumb" src="' . esc_url( $poster ) . '" alt="" loading="lazy" decoding="async" />' : '',
						esc_html( $video_label ),
						'' !== $entry['color'] ? ' data-om-color="' . esc_attr( $entry['color'] ) . '"' : '',
						$shown( $entry ) ? '' : ' hidden'
					);
				}
				if ( $video_first ) {
					echo $video_thumbs; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped above.
				}
				$n = 0;
				foreach ( $media['images'] as $entry ) :
					$n++;
					$url = $entry['url'];
					?>
					<button type="button" class="om-thumb-btn<?php echo ( ! $video_first && $url === $main_image ) ? ' is-active' : ''; ?>" data-full="<?php echo esc_url( $url ); ?>"<?php echo '' !== $entry['color'] ? ' data-om-color="' . esc_attr( $entry['color'] ) . '"' : ''; ?><?php echo $shown( $entry ) ? '' : ' hidden'; ?> aria-label="<?php echo esc_attr( sprintf( /* translators: %d: image number. */ __( 'View image %d', 'om-catalog' ), $n ) ); ?>">
						<img class="om-thumb" src="<?php echo esc_url( $url ); ?>" alt="" loading="lazy" decoding="async" />
					</button>
					<?php
				endforeach;
				if ( ! $video_first ) {
					echo $video_thumbs; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped above.
				}
				?>
			</div>
		<?php endif; ?>
	</div>
	<?php
	return ob_get_clean();
}

/**
 * Card media attributes for a product's video: the file to preview on
 * hover / when centred on screen, and a class for the play badge.
 *
 * @return array [ extra class, extra attributes ] for .om-card-image.
 */
function om_card_video_attrs( $product, $enabled = true ) {
	if ( ! $enabled ) {
		return array( '', '' );
	}
	$videos = om_product_videos( $product );
	if ( ! $videos ) {
		return array( '', '' );
	}
	foreach ( $videos as $url ) {
		if ( om_is_video_file( $url ) ) {
			return array( ' has-video', ' data-om-video="' . esc_url( $url ) . '"' );
		}
	}
	// Only an embed (YouTube, 360 viewer...): badge it, no inline preview.
	return array( ' has-video', '' );
}

/** Is this a video file the browser can play itself (vs. an embed page)? */
function om_is_video_file( $url ) {
	return (bool) preg_match( '/\.(mp4|webm|mov|m4v)$/', strtolower( (string) wp_parse_url( $url, PHP_URL_PATH ) ) );
}

/**
 * Player markup for one video URL.
 *
 * Files (mp4/webm/mov) play in a <video>: with $autoplay, muted, looping
 * and inline (browsers only allow muted autoplay), showing the poster
 * until the first frame arrives. With $defer the file isn't fetched
 * while the page loads: the poster shows, and the script starts the
 * video once the page has loaded and while it is in view (the supplier's
 * 360° files are often over 10 MB). YouTube / Vimeo links become their
 * embed players (muted autoplay + loop when asked); any other link (e.g.
 * a 360° viewer page) loads in an iframe as it is.
 */
function om_video_embed( $url, $title = '', $autoplay = false, $poster = '', $defer = false ) {
	if ( om_is_video_file( $url ) ) {
		$defer = $defer && $autoplay;
		return sprintf(
			'<video class="om-video" src="%1$s"%2$s playsinline muted loop %3$s preload="%4$s" aria-label="%5$s"></video>',
			esc_url( $url ),
			$poster ? ' poster="' . esc_url( $poster ) . '"' : '',
			$defer ? 'data-om-play-later' : ( $autoplay ? 'autoplay' : 'controls' ),
			$defer ? 'none' : ( $autoplay ? 'auto' : 'metadata' ),
			// The supplier's films are silent turns of the piece, so the name says what they show: it is their
			// text alternative (WCAG 1.2.1).
			/* translators: %s: product name */
			esc_attr( '' !== $title ? sprintf( __( '%s, turning to show every side', 'om-catalog' ), $title ) : '' )
		);
	}
	if ( preg_match( '#(?:youtube\.com/watch\?v=|youtu\.be/|youtube\.com/embed/)([\w-]{6,})#', $url, $m ) ) {
		$url = 'https://www.youtube-nocookie.com/embed/' . $m[1] . ( $autoplay ? '?autoplay=1&mute=1&loop=1&playlist=' . $m[1] . '&playsinline=1&rel=0&modestbranding=1' : '?rel=0' );
	} elseif ( preg_match( '#vimeo\.com/(?:video/)?(\d+)#', $url, $m ) ) {
		$url = 'https://player.vimeo.com/video/' . $m[1] . ( $autoplay ? '?autoplay=1&muted=1&loop=1&background=0' : '' );
	}
	return '<iframe class="om-video" src="' . esc_url( $url ) . '" title="' . esc_attr( $title ) . '" allow="autoplay; fullscreen; picture-in-picture" allowfullscreen loading="lazy"></iframe>';
}

/**
 * Render the product-page buttons. Every button is printed; ones whose
 * "show" rule doesn't match the current price state start hidden, so the
 * script can flip them if a re-quote succeeds or fails.
 *
 * @param array  $buttons   See om_render_product_detail().
 * @param bool   $has_price Is a price currently shown?
 * @param string $layout    inline|stacked.
 * @return string HTML.
 */
function om_render_action_buttons( $buttons, $has_price, $layout = 'inline' ) {
	$html = '';
	foreach ( $buttons as $btn ) {
		$style = in_array( $btn['style'] ?? 'solid', array( 'solid', 'outline', 'gold', 'text' ), true ) ? $btn['style'] : 'solid';
		$show  = in_array( $btn['show'] ?? 'always', array( 'always', 'no_price', 'with_price' ), true ) ? $btn['show'] : 'always';
		$rel   = trim( ( ! empty( $btn['external'] ) ? 'noopener ' : '' ) . ( ! empty( $btn['nofollow'] ) ? 'nofollow' : '' ) );
		$hide  = ( 'no_price' === $show && $has_price ) || ( 'with_price' === $show && ! $has_price );

		$icon      = ! empty( $btn['icon_html'] ) ? '<span class="om-btn-icon" aria-hidden="true">' . $btn['icon_html'] . '</span>' : '';
		$icon_last = 'after' === ( $btn['icon_position'] ?? 'before' );

		$html .= sprintf(
			'<a class="om-btn om-btn--%1$s%2$s" href="%3$s" data-om-show="%4$s"%5$s%6$s%7$s>%8$s<span class="om-btn-text">%9$s</span>%10$s</a>',
			esc_attr( $style ),
			! empty( $btn['class'] ) ? ' ' . esc_attr( $btn['class'] ) : '',
			esc_url( ! empty( $btn['url'] ) ? $btn['url'] : '#' ),
			esc_attr( $show ),
			! empty( $btn['external'] ) ? ' target="_blank"' : '',
			$rel ? ' rel="' . esc_attr( $rel ) . '"' : '',
			$hide ? ' hidden' : '',
			$icon_last ? '' : $icon, // Icon markup comes from Elementor's icon renderer.
			esc_html( $btn['text'] ),
			$icon_last ? $icon : ''
		);
	}
	if ( '' === $html ) {
		return '';
	}
	return '<div class="om-actions om-actions--' . esc_attr( 'stacked' === $layout ? 'stacked' : 'inline' ) . '">' . $html . '</div>';
}


/** Colour names we can draw as a swatch. */
function om_swatch_class( $value ) {
	$v = strtolower( (string) $value );
	foreach ( array( 'rose', 'yellow', 'white', 'platinum', 'black', 'two', 'tri' ) as $known ) {
		if ( false !== strpos( $v, $known ) ) {
			return 'om-swatch--' . ( 'two' === $known || 'tri' === $known ? 'multi' : $known );
		}
	}
	return 'om-swatch--other';
}

/**
 * One product option (metal, colour, level, quality) as swatches, pills
 * or a dropdown. Swatch/pill styles are radio buttons, so they stay
 * keyboard- and screen-reader-friendly.
 */
function om_render_option_group( $name, $label, $values, $default, $style ) {
	$values = array_values( array_filter( array_map( 'strval', (array) $values ), 'strlen' ) );
	if ( ! $values ) {
		return '';
	}
	if ( ! in_array( $default, $values, true ) ) {
		$default = $values[0];
	}
	$uid = 'om-opt-' . $name . '-' . wp_rand( 1000, 9999 );

	if ( 'dropdowns' === $style ) {
		$html = '<div class="om-opt om-opt--select" data-om-opt="' . esc_attr( $name ) . '" data-om-label="' . esc_attr( $label ) . '"><label class="om-opt-label" for="' . esc_attr( $uid ) . '">' . esc_html( $label ) . '</label><select id="' . esc_attr( $uid ) . '" name="' . esc_attr( $name ) . '" class="om-option">';
		foreach ( $values as $value ) {
			$html .= '<option value="' . esc_attr( $value ) . '"' . selected( $value, $default, false ) . '>' . esc_html( $value ) . '</option>';
		}
		return $html . '</select></div>';
	}

	$as_swatch = 'swatches' === $style && 'color' === $name;
	$html      = '<fieldset class="om-opt om-opt--' . ( $as_swatch ? 'swatches' : 'pills' ) . '" data-om-opt="' . esc_attr( $name ) . '" data-om-label="' . esc_attr( $label ) . '"><legend class="om-opt-label"><span class="om-opt-name">' . esc_html( $label ) . '</span><span class="om-opt-sep">: </span><span class="om-opt-current">' . esc_html( $default ) . '</span></legend><div class="om-opt-choices">';
	foreach ( $values as $value ) {
		$inner = $as_swatch
			? '<span class="om-swatch ' . esc_attr( om_swatch_class( $value ) ) . '" aria-hidden="true"></span><span class="om-visually-hidden">' . esc_html( $value ) . '</span>'
			: '<span class="om-pill-text">' . esc_html( $value ) . '</span>';
		$html .= '<label class="om-choice-' . ( $as_swatch ? 'swatch' : 'pill' ) . '"' . ( $as_swatch ? ' title="' . esc_attr( $value ) . '"' : '' ) . '><input type="radio" class="om-option" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '"' . checked( $value, $default, false ) . ' />' . $inner . '</label>';
	}
	return $html . '</div></fieldset>';
}

/**
 * Ring size guide dialog, printed once per page: how to measure, a size
 * chart, and a printable sizer drawn at true size in millimetres.
 */
function om_print_size_guide() {
	static $done = false;
	if ( $done ) {
		return;
	}
	$done = true;

	$sizes = array();
	for ( $us = 3; $us <= 13; $us += 0.5 ) {
		// US ring size to inside diameter: 11.63 mm + 0.8128 mm per size.
		$diameter = 11.63 + 0.8128 * $us;
		$sizes[]  = array( $us, $diameter, $diameter * M_PI );
	}
	$custom = trim( (string) get_option( 'om_size_guide_note', '' ) );
	?>
	<dialog class="om-size-guide" aria-labelledby="om-size-guide-title">
		<div class="om-sg-inner">
			<button type="button" class="om-sg-close" aria-label="<?php esc_attr_e( 'Close', 'om-catalog' ); ?>">&times;</button>
			<h2 id="om-size-guide-title" class="om-sg-title"><?php esc_html_e( 'Find your ring size', 'om-catalog' ); ?></h2>
			<?php if ( '' !== $custom ) : ?>
				<p class="om-sg-note"><?php echo esc_html( $custom ); ?></p>
			<?php endif; ?>
			<div class="om-sg-methods">
				<div>
					<h3><?php esc_html_e( 'Measure a ring you own', 'om-catalog' ); ?></h3>
					<p><?php esc_html_e( 'Place a ring that fits the right finger on the circles below (print at 100%, no scaling) and pick the circle that matches its inside edge. Or measure the inside diameter in millimetres and find it in the chart.', 'om-catalog' ); ?></p>
				</div>
				<div>
					<h3><?php esc_html_e( 'Measure your finger', 'om-catalog' ); ?></h3>
					<p><?php esc_html_e( 'Wrap a strip of paper around the base of your finger, mark where it overlaps and measure the length in millimetres: that is the circumference. Measure at the end of the day, when fingers are largest.', 'om-catalog' ); ?></p>
				</div>
			</div>
			<div class="om-sg-grid">
				<table class="om-sg-table">
					<thead><tr><th><?php esc_html_e( 'US size', 'om-catalog' ); ?></th><th><?php esc_html_e( 'Diameter', 'om-catalog' ); ?></th><th><?php esc_html_e( 'Circumference', 'om-catalog' ); ?></th></tr></thead>
					<tbody>
						<?php foreach ( $sizes as $row ) : ?>
							<tr><td><?php echo esc_html( $row[0] ); ?></td><td><?php echo esc_html( number_format( $row[1], 1 ) ); ?> mm</td><td><?php echo esc_html( number_format( $row[2], 1 ) ); ?> mm</td></tr>
						<?php endforeach; ?>
					</tbody>
				</table>
				<div class="om-sg-sizer">
					<p class="om-sg-sizer-title"><?php esc_html_e( 'Printable sizer', 'om-catalog' ); ?></p>
					<div class="om-sg-circles">
						<?php foreach ( $sizes as $row ) : ?>
							<?php if ( floor( $row[0] ) == $row[0] ) : // phpcs:ignore Universal.Operators.StrictComparisons -- whole sizes only. ?>
								<div class="om-sg-circle"><span style="width:<?php echo esc_attr( number_format( $row[1], 2, '.', '' ) ); ?>mm;height:<?php echo esc_attr( number_format( $row[1], 2, '.', '' ) ); ?>mm"></span><em><?php echo esc_html( $row[0] ); ?></em></div>
							<?php endif; ?>
						<?php endforeach; ?>
					</div>
					<button type="button" class="om-sg-print"><?php esc_html_e( 'Print the sizer', 'om-catalog' ); ?></button>
					<p class="om-sg-small"><?php esc_html_e( 'Check the print: the ruler below should measure exactly 50 mm.', 'om-catalog' ); ?></p>
					<div class="om-sg-ruler" aria-hidden="true"></div>
				</div>
			</div>
		</div>
	</dialog>
	<?php
}


/** Product fields that may hold video links. */
function om_video_keys() {
	return array( 'videos', 'video', 'video_url', 'video_urls', 'videoUrl', 'videoUrls' );
}

/**
 * Every video URL a product carries, whatever the field is called and
 * whether it holds a string, a list of strings or a list of objects.
 *
 * @return string[]
 */
function om_product_videos( $product ) {
	$urls = array();
	foreach ( om_video_keys() as $key ) {
		if ( empty( $product[ $key ] ) ) {
			continue;
		}
		$value = $product[ $key ];
		$list  = ( is_array( $value ) && ! isset( $value['url'] ) && ! isset( $value['video_url'] ) && ! isset( $value['src'] ) ) ? $value : array( $value );
		foreach ( $list as $entry ) {
			$url = om_video_url( $entry );
			if ( '' !== $url && preg_match( '#^https?://#i', $url ) ) {
				$urls[] = $url;
			}
		}
	}
	return array_values( array_unique( $urls ) );
}

/**
 * Card display options shared by the listing grid and the related rows,
 * from shortcode / widget attributes. Unknown values fall back.
 *
 * @return array
 */
function om_card_options( $atts ) {
	$pick = static function ( $value, $allowed, $default ) {
		return in_array( (string) $value, $allowed, true ) ? (string) $value : $default;
	};
	return array(
		'quick_view'       => 'yes' === ( $atts['quick_view'] ?? '' ),
		'qv_text'          => trim( (string) ( $atts['qv_text'] ?? '' ) ),
		'qv_style'         => $pick( $atts['qv_style'] ?? '', array( 'bar', 'button', 'icon' ), 'bar' ),
		'qv_mobile'        => 'yes' === ( $atts['qv_mobile'] ?? '' ),
		'video_badge'      => $pick( $atts['video_badge'] ?? '', array( 'icon', 'label', 'none' ), 'icon' ),
		'video_badge_text' => trim( (string) ( $atts['video_badge_text'] ?? '' ) ),
		'video_badge_pos'  => $pick( $atts['video_badge_pos'] ?? '', array( 'tr', 'tl', 'br', 'bl' ), 'tr' ),
		'video_preview'    => 'no' !== ( $atts['card_video'] ?? 'yes' ),
		// Card hover for this widget; '' = Settings default.
		'hover'            => $pick( $atts['card_hover'] ?? '', array( 'lift', 'zoom', 'none' ), '' ),
		'compare'          => 'yes' === ( $atts['compare'] ?? '' ),
		// Heart (Saved designs); on unless the widget turns it off.
		'save'             => 'no' !== ( $atts['save'] ?? 'yes' ) && class_exists( 'OM_Saved' ) && OM_Saved::enabled(),
	);
}

/**
 * Quick view pop-up settings, as the data-om-qv-opts attribute the script
 * sends along when a card's Quick view is opened.
 */
function om_quick_view_attr( $atts ) {
	$parts = array_filter( array_map( 'trim', explode( ',', (string) ( $atts['qv_parts'] ?? 'price,options,description,meta,builder' ) ) ) );
	$opts  = array(
		'parts' => implode( ',', $parts ),
		'video' => 'thumb' === ( $atts['qv_video'] ?? '' ) ? 'thumb' : 'first',
		'thumbs' => in_array( $atts['qv_thumbs'] ?? '', array( 'bottom', 'none' ), true ) ? $atts['qv_thumbs'] : 'left',
		'link'  => mb_substr( trim( (string) ( $atts['qv_link_text'] ?? '' ) ), 0, 60 ),
	);
	return ' data-om-qv-opts="' . esc_attr( wp_json_encode( $opts ) ) . '"';
}

/**
 * One product card for a grid or row.
 *
 * @param array  $product Listing record.
 * @param string $line    Product line code.
 * @param array  $o       link, prices (bool), badges (string[]), color
 *                        (photos in this metal colour), color_images
 *                        (bool: carry each colour's photos so the script
 *                        can switch them), after (HTML under the card
 *                        body, inside the cell), plus om_card_options().
 * @return string HTML.
 */
/**
 * A card's "From $X" line. A price already saved (12 hours) is printed straight away; only an
 * unknown one is left for the browser to ask for (each of those asks is a full request to the
 * server, several per catalog page, so printing the known ones saves most of them).
 */
function om_card_price_html( $line, $style_number, $now = true ) {
	$known = $now && class_exists( 'OM_API_Client' ) ? OM_API_Client::cached_card_price( $line, $style_number ) : false;
	if ( false === $known ) {
		return '<p class="om-card-price" data-om-style="' . esc_attr( $style_number ) . '"><span class="om-card-price-skeleton" aria-hidden="true"></span></p>';
	}
	/* translators: %s: price. */
	$text = null === $known ? '' : sprintf( __( 'From %s', 'om-catalog' ), om_format_price_short( om_apply_markup( $known ) ) );
	return '<p class="om-card-price is-loaded" data-om-style="' . esc_attr( $style_number ) . '">' . esc_html( $text ) . '</p>';
}

function om_render_card( $product, $line, $o ) {
	$o = wp_parse_args(
		$o,
		om_card_options( array() ) + array(
			'link'   => '',
			'prices' => false,
			// Print a price already known (saved) in the page, so the browser only asks for the rest.
			'price_now' => true,
			'badges'  => array(),
			'color'   => '',
			'compare' => false,
			'save'    => false,
			'color_images' => false,
			'after'   => '',
		)
	);
	$style_number = (string) ( $product['style_number'] ?? '' );
	$title        = (string) ( $product['title'] ?? $style_number );
	list( $image, $hover ) = om_card_images( $product, $o['color'] );
	$link = '' !== $o['link'] ? $o['link'] : om_product_url( $line, $style_number );

	$video_class = '';
	$video_attr  = '';
	if ( 'none' !== $o['video_badge'] || $o['video_preview'] ) {
		list( $video_class, $video_attr ) = om_card_video_attrs( $product );
		if ( ! $o['video_preview'] ) {
			$video_attr = '';
		}
	}
	$badge_text = '' !== $o['video_badge_text'] ? $o['video_badge_text'] : __( 'Video', 'om-catalog' );

	// Each metal colour's photos, for rows that follow the colour picked
	// on the product page (e.g. "Complete the set").
	$color_attr = '';
	if ( $o['color_images'] && om_product_media( $product )['by_color'] ) {
		$map = array();
		foreach ( (array) ( $product['colors'] ?? array() ) as $one ) {
			$pair = om_card_images( $product, (string) $one );
			if ( $pair[0] ) {
				$map[ (string) $one ] = $pair;
			}
		}
		if ( count( array_unique( wp_list_pluck( $map, 0 ) ) ) > 1 ) {
			$color_attr = ' data-om-imgs="' . esc_attr( wp_json_encode( $map ) ) . '"';
		}
	}

	ob_start();
	?>
	<div class="om-card-cell om-hover-<?php echo esc_attr( '' !== $o['hover'] ? $o['hover'] : om_card_hover_style() ); ?><?php echo $o['qv_mobile'] ? ' om-qv-mobile' : ''; ?><?php echo '' !== $o['after'] ? ' has-after' : ''; ?>"<?php echo $color_attr; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped above. ?>>
		<a class="om-card" href="<?php echo esc_url( $link ); ?>">
			<div class="om-card-image<?php echo $hover ? ' has-hover' : ''; ?><?php echo esc_attr( $video_class ); ?>"<?php echo $video_attr; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in om_card_video_attrs(). ?>>
				<?php if ( $video_class && 'none' !== $o['video_badge'] ) : ?>
					<span class="om-card-play om-card-play--<?php echo esc_attr( $o['video_badge'] ); ?> om-card-play--<?php echo esc_attr( $o['video_badge_pos'] ); ?>"<?php echo 'icon' === $o['video_badge'] ? ' role="img" aria-label="' . esc_attr( $badge_text ) . '"' : ''; ?>><?php echo 'label' === $o['video_badge'] ? '<span class="om-card-play-text">' . esc_html( $badge_text ) . '</span>' : ''; ?></span>
				<?php endif; ?>
				<?php if ( $image ) : ?>
					<?php // The card's link already says the name (its title below), so the photo has an empty alt: a repeated name is a WCAG failure for IBM's checker. Search engines read the name from the product page's own photo. ?>
					<img src="<?php echo esc_url( $image ); ?>" alt="" aria-hidden="true" loading="lazy" decoding="async" />
				<?php endif; ?>
				<?php if ( $hover ) : ?>
					<img class="om-card-hover" src="<?php echo esc_url( $hover ); ?>" alt="" loading="lazy" decoding="async" aria-hidden="true" />
				<?php endif; ?>
			</div>
			<div class="om-card-body">
				<h3 class="om-card-title"><?php echo esc_html( $title ); ?></h3>
				<?php if ( ! empty( $product['variant_name'] ) ) : ?>
					<p class="om-card-variant"><?php echo esc_html( $product['variant_name'] ); ?></p>
				<?php endif; ?>
				<?php
				// Refined design: the carat and any badges beyond the first, as
				// one quiet line ("2 ct · Staff pick"); the photo keeps one badge.
				$sub = array();
				if ( ! empty( $product['variant_name'] ) ) {
					$sub[] = (string) $product['variant_name'];
				}
				foreach ( array_slice( (array) $o['badges'], 1 ) as $extra ) {
					$sub[] = is_array( $extra ) ? (string) ( $extra[0] ?? '' ) : (string) $extra;
				}
				$sub = array_filter( $sub, 'strlen' );
				?>
				<?php if ( $sub ) : ?>
					<p class="om-card-sub"><?php echo esc_html( implode( ' · ', $sub ) ); ?></p>
				<?php endif; ?>
				<?php if ( $o['prices'] ) : ?>
					<?php echo om_card_price_html( $line, $style_number, $o['price_now'] ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in the function. ?>
				<?php endif; ?>
			</div>
		</a>
		<?php if ( $o['badges'] ) : ?>
			<?php // Outside the card link, so a badge can itself be a link (a quick filter). ?>
			<span class="om-badges">
				<?php
				foreach ( $o['badges'] as $badge ) {
					list( $label, $href ) = is_array( $badge ) ? array_pad( $badge, 2, '' ) : array( (string) $badge, '' );
					$class = 'om-badge om-badge--' . sanitize_title( $label );
					if ( '' !== $href ) {
						/* translators: %s: badge, e.g. Oval. */
						printf( '<a class="%s om-badge--link" href="%s"%s title="%s">%s</a>', esc_attr( $class ), esc_url( $href ), class_exists( 'OM_Shortcodes' ) ? OM_Shortcodes::rel( $href ) : '', esc_attr( sprintf( __( 'Show all: %s', 'om-catalog' ), $label ) ), esc_html( $label ) ); // phpcs:ignore WordPress.Security.EscapeOutput -- rel is a fixed attribute.
					} else {
						printf( '<span class="%s">%s</span>', esc_attr( $class ), esc_html( $label ) );
					}
				}
				?>
			</span>
		<?php endif; ?>
		<?php if ( $o['save'] ) : ?>
			<?php echo OM_Saved::button( $line, $style_number, $title, (string) $image, $link, 'om-save-toggle--card' ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in the helper. ?>
		<?php endif; ?>
		<?php if ( $o['compare'] ) : ?>
			<button type="button" class="om-compare-toggle" aria-pressed="false" data-om-compare="<?php echo esc_attr( wp_json_encode( array( 'l' => $line, 's' => $style_number, 't' => $title, 'i' => $image, 'u' => $link ) ) ); ?>"><span class="om-compare-box" aria-hidden="true"></span><?php esc_html_e( 'Compare', 'om-catalog' ); ?><span class="om-visually-hidden"> <?php echo esc_html( $title ); ?></span></button>
		<?php endif; ?>
		<?php if ( $o['quick_view'] ) : ?>
			<?php $qv_text = '' !== $o['qv_text'] ? $o['qv_text'] : __( 'Quick view', 'om-catalog' ); ?>
			<span class="om-qv-slot om-qv-slot--<?php echo esc_attr( $o['qv_style'] ); ?>"><button type="button" class="om-qv-btn om-qv-btn--<?php echo esc_attr( $o['qv_style'] ); ?>" data-om-qv-line="<?php echo esc_attr( $line ); ?>" data-om-qv-style="<?php echo esc_attr( $style_number ); ?>" aria-label="<?php echo esc_attr( sprintf( /* translators: 1: button text, 2: product. */ __( '%1$s: %2$s', 'om-catalog' ), $qv_text, $title ) ); ?>"><?php echo 'icon' === $o['qv_style'] ? '<span class="om-qv-icon" aria-hidden="true"></span>' : esc_html( $qv_text ); ?></button></span>
		<?php endif; ?>
		<?php if ( '' !== $o['after'] ) : ?>
			<div class="om-card-after"><?php echo $o['after']; // phpcs:ignore WordPress.Security.EscapeOutput -- built escaped by the caller. ?></div>
		<?php endif; ?>
	</div>
	<?php
	return ob_get_clean();
}

/** Card hover style from Settings > Look & feel: lift, zoom or none. */
function om_card_hover_style() {
	$style = (string) get_option( 'om_card_hover', 'lift' );
	return in_array( $style, array( 'lift', 'zoom', 'none' ), true ) ? $style : 'lift';
}

/**
 * "True size" button data for a diamond: shape, carat and face-up length
 * and width in mm (from the API's length/width, or its "7.30 x 7.34 x 4.52"
 * measurement). Returns '' when there's nothing to draw.
 */
function om_true_size_button( $d, $text = '' ) {
	if ( '0' === get_option( 'om_true_size', '1' ) ) {
		return '';
	}
	$shape = (string) ( $d['shape'] ?? '' );
	$carat = isset( $d['carat'] ) ? (float) $d['carat'] : 0;
	$l     = isset( $d['length'] ) ? (float) $d['length'] : 0;
	$w     = isset( $d['width'] ) ? (float) $d['width'] : 0;
	if ( ( ! $l || ! $w ) && ! empty( $d['measurement'] ) && preg_match( '/([\d.]+)\s*[x×]\s*([\d.]+)/i', (string) $d['measurement'], $m ) ) {
		$l = (float) $m[1];
		$w = (float) $m[2];
	}
	if ( $l && $w && $w > $l ) {
		list( $l, $w ) = array( $w, $l );
	}
	if ( '' === $shape || ( ! $carat && ! $l ) ) {
		return '';
	}
	$data = array(
		's' => $shape,
		'c' => round( $carat, 2 ),
		'l' => round( $l, 2 ),
		'w' => round( $w, 2 ),
		't' => class_exists( 'OM_Diamonds' ) ? OM_Diamonds::describe( $d ) : $shape,
	);
	return sprintf(
		'<button type="button" class="om-ts-open" data-om-ts="%s" aria-haspopup="dialog"><span class="om-ts-icon" aria-hidden="true"></span>%s</button>',
		esc_attr( wp_json_encode( $data ) ),
		esc_html( '' !== $text ? $text : __( 'True size', 'om-catalog' ) )
	);
}
