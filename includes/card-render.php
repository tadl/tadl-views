<?php
/**
 * Render ordered card fields for the public shortcode and the editor preview.
 *
 * @package WP_Views
 */

namespace TADL\Views;

defined( 'ABSPATH' ) || exit;

function card_meta_post( $item, $key ) {
	return isset( $item['occurrence'] ) && isset( event_date_fields()[ $key ] ) ? $item['occurrence'] : $item['post'];
}

/** The caller has resolved the key against the current source's public field catalog. */
function card_scalar( $item, $key ) {
	if ( 'title' === $key ) {
		return (string) $item['title'];
	}
	if ( str_starts_with( $key, 'meta:' ) && isset( $item['post'] ) ) {
		$meta_key = substr( $key, 5 );
		$value    = get_post_meta( card_meta_post( $item, $meta_key )->ID, $meta_key, true );
	} elseif ( str_starts_with( $key, 'source:' ) ) {
		$value = $item['fields'][ substr( $key, 7 ) ] ?? '';
	} else {
		return '';
	}
	return is_scalar( $value ) ? (string) $value : '';
}

/** WCAG relative luminance, including the extremes of a translucent button's backdrop. */
function button_luminance( $color, $opacity = 1, $backdrop = 0 ) {
	$channels = sscanf( $color, '#%2x%2x%2x' );
	$linear   = array_map(
		static function ( $channel ) use ( $opacity, $backdrop ) {
			$value = $opacity * ( $channel / 255 ) + ( 1 - $opacity ) * $backdrop;
			return $value <= 0.04045 ? $value / 12.92 : ( ( $value + 0.055 ) / 1.055 ) ** 2.4;
		},
		$channels
	);
	return 0.2126 * $linear[0] + 0.7152 * $linear[1] + 0.0722 * $linear[2];
}

function button_text_color( $text, $background ) {
	$foreground = button_luminance( $text ) + 0.05;
	$fill       = button_luminance( $background ) + 0.05;
	if ( max( $foreground, $fill ) / min( $foreground, $fill ) >= 4.5 ) {
		return $text;
	}
	return $fill / 0.05 >= 1.05 / $fill ? '#000000' : '#ffffff';
}

function button_hover_opacity( $text, $background, $opacity ) {
	if ( 100 === $opacity ) {
		return $opacity;
	}
	$alpha = $opacity / 100;
	// A theme can place the button on any background. Preserve fading only when
	// the darkest possible light color contrasts with the lightest dark color.
	$contrast = max(
		( button_luminance( $text, $alpha ) + 0.05 ) / ( button_luminance( $background, $alpha, 1 ) + 0.05 ),
		( button_luminance( $background, $alpha ) + 0.05 ) / ( button_luminance( $text, $alpha, 1 ) + 0.05 )
	);
	return $contrast >= 4.5 ? $opacity : 100;
}

function card_link( $value, $row, $item, $title ) {
	$url = item_url( $value );
	if ( '' === $url ) {
		return '';
	}
	$text = card_scalar( $item, $row['link_text_field'] ?? '' );
	if ( '' === trim( $text ) ) {
		$text = '' === $row['link_text'] ? $title : $row['link_text'];
	}
	$text = trim( $text );
	$name = '';
	if ( $text !== $title ) {
		/* translators: 1: visible link text, 2: title of the item linked to. */
		$name = ' aria-label="' . esc_attr( sprintf( __( '%1$s: %2$s', 'wp-views' ), $text, $title ) ) . '"';
	}
	$url  = esc_url( $url, array( 'http', 'https' ) );
	$text = esc_html( $text );
	if ( 'button' === $row['format'] ) {
		$placement = 'full' === $row['button_width'] ? 'full' : $row['align'];
		$class     = 'wp-block-button__link wp-element-button tadl-views__button';
		$style     = '';
		if ( 'custom' === $row['button_style'] ) {
			$class     .= ' tadl-views__button--custom';
			$background = $row['button_background'];
			$foreground = button_text_color( $row['button_text_color'], $background );
			$hover_css  = '';
			if ( '' !== $row['button_hover_background'] || 100 !== $row['button_hover_opacity'] ) {
				$class     .= ' tadl-views__button--hover';
				$hover      = '' !== $row['button_hover_background'] ? $row['button_hover_background'] : $background;
				$hover_text = button_text_color( $row['button_text_color'], $hover );
				$opacity    = button_hover_opacity( $hover_text, $hover, $row['button_hover_opacity'] );
				$hover_css  = sprintf( ';--tadl-button-hover-color:%s;--tadl-button-hover-text:%s;--tadl-button-hover-opacity:%d%%', $hover, $hover_text, $opacity );
				$background = 'var(--tadl-button-active-color,' . $background . ')';
				$foreground = 'var(--tadl-button-active-text,' . $foreground . ')';
			}
			// card_field_row() restricts style inputs to six-digit colors and bounded integers.
			$css   = sprintf(
				'background-color:%s;color:%s;border:%dpx solid %s;border-radius:%dpx;font-size:%dpx;line-height:max(1.5em,%dpx);padding:%dpx min(%dpx,15%%)',
				$background,
				$foreground,
				$row['button_border_width'],
				$row['button_border_color'],
				$row['button_radius'],
				$row['button_font_size'],
				$row['button_line_height'],
				$row['button_padding_y'],
				$row['button_padding_x']
			);
			$style = ' style="' . esc_attr( $css . $hover_css ) . '"';
		}
		return '<div class="wp-block-button tadl-views__button-wrap tadl-views__button-wrap--' . esc_attr( $placement ) . '"><a class="' . esc_attr( $class ) . '" href="' . $url . '"' . $name . $style . '>' . $text . '</a></div>';
	}
	return '<a class="tadl-views__link" href="' . $url . '"' . $name . '>' . $text . '</a>';
}

function card_terms( $post, $taxonomy ) {
	$terms = get_the_terms( $post, $taxonomy );
	if ( ! $terms || is_wp_error( $terms ) ) {
		return '';
	}
	$links = array();
	foreach ( $terms as $term ) {
		$name    = esc_html( $term->name );
		$url     = get_term_link( $term );
		$links[] = is_wp_error( $url ) ? $name : '<a href="' . esc_url( $url, array( 'http', 'https' ) ) . '">' . $name . '</a>';
	}
	return implode( ', ', $links );
}

function card_body( $item_post, $row ) {
	if ( ! $item_post || 'publish' !== $item_post->post_status || '' !== $item_post->post_password || ! is_post_publicly_viewable( $item_post ) ) {
		return '';
	}
	$content = $item_post->post_content;
	if ( has_blocks( $content ) ) {
		// Render blocks in the item's context without running page-level content filters.
		global $post;
		$previous_post = $post;
		$post          = $item_post;
		// Template blocks can render other posts, including unpublished items in the admin preview.
		$skip_template_and_shortcode = static function ( $markup, $block ) {
			return in_array( $block['blockName'], array( 'core/post-content', 'core/query', 'core/post-template', 'core/shortcode' ), true ) ? '' : $markup;
		};
		add_filter( 'pre_render_block', $skip_template_and_shortcode, 10, 2 );
		try {
			$html = '';
			foreach ( parse_blocks( $content ) as $block ) {
				$html .= render_block( $block );
			}
		} finally {
			remove_filter( 'pre_render_block', $skip_template_and_shortcode );
			$post = $previous_post;
		}
		$content = strip_shortcodes( $html );
	} else {
		$content = wpautop( strip_shortcodes( $content ) );
	}
	$content = trim( wp_kses_post( $content ) );
	if ( '' === $content ) {
		return '';
	}
	$class = 'tadl-views__body' . ( 'center' === $row['text_alignment'] ? ' tadl-views__body--center' : '' );
	return '<div class="' . esc_attr( $class ) . '">' . $content . '</div>';
}

/** Resolve the selected image target independently of the title and button fields. */
function card_image_link( $item, $target, $show_title ) {
	switch ( $target ) {
		case 'auto':
			return $show_title ? '' : $item['url'];
		case 'item':
			return $item['url'];
		case 'none':
			return '';
		default:
			return item_url( card_scalar( $item, $target ) );
	}
}

/** Each branch returns escaped text or markup appropriate to its field. */
function card_field_html( $item, $row, $settings, $title, $show_title ) {
	$key  = $row['key'];
	$post = $item['post'] ?? null;
	switch ( $key ) {
		case 'title':
			$url = esc_url( $item['url'], array( 'http', 'https' ) );
			return '' === $url ? '<span class="tadl-views__title">' . esc_html( $title ) . '</span>'
				: '<a class="tadl-views__title" href="' . $url . '">' . esc_html( $title ) . '</a>';
		case 'image':
			$image = esc_url( $item['image'] ?? '', array( 'http', 'https' ) );
			if ( '' === $image ) {
				return '';
			}
			$link   = esc_url( card_image_link( $item, $row['image_link'], $show_title ), array( 'http', 'https' ) );
			$class  = 'original' === $settings['image_format'] ? ' tadl-views__image--original' : '';
			$alt    = $item['image_alt'] ?? ( '' !== $link || ! $show_title ? $title : '' );
			$name   = '';
			if ( '' !== $link ) {
				$name = ' aria-label="' . esc_attr( $title ) . '"';
			}
			$markup = '<img class="tadl-views__image' . $class . '" src="' . $image . '" alt="' . esc_attr( $alt ) . '" loading="lazy" decoding="async" />';
			return '' === $link ? $markup : '<a class="tadl-views__image-link" href="' . $link . '"' . $name . '>' . $markup . '</a>';
		case 'excerpt':
			$excerpt = wp_trim_words( wp_strip_all_tags( $item['excerpt'] ?? '' ), 36, '…' );
			return '' !== $excerpt ? '<p class="tadl-views__excerpt">' . esc_html( $excerpt ) . '</p>' : '';
		case 'body':
			return card_body( $post, $row );
		case 'link':
			return card_link( $item['url'], $row, $item, $title );
		case 'author':
			return $post ? esc_html( get_the_author_meta( 'display_name', $post->post_author ) ) : '';
		case 'date':
		case 'modified':
			if ( $post ) {
				$date  = get_post_datetime( $post, 'modified' === $key ? 'modified' : 'date' );
				$value = $date ? $date->format( DATE_ATOM ) : '';
			} else {
				$value = $item['date'] ?? '';
			}
			return esc_html( format_card_value( $value, $row, null, '', true ) );
		case 'page_button':
			return field_button( $post ? get_post_meta( $post->ID, 'shortcode', true ) : ( $item['field_value'] ?? '' ) );
	}
	if ( str_starts_with( $key, 'tax:' ) ) {
		return $post ? card_terms( $post, substr( $key, 4 ) ) : '';
	}

	$value = card_scalar( $item, $key );
	if ( 'link' === $row['format'] || 'button' === $row['format'] ) {
		return card_link( $value, $row, $item, $title );
	}
	if ( $post && 'shortcode' === $row['format'] ) {
		return field_button( $value );
	}
	$meta_key = substr( $key, 5 );
	return esc_html( format_card_value( $value, $row, $post ? card_meta_post( $item, $meta_key ) : null, $meta_key ) );
}

function render_items( $items, $settings, $rows = null ) {
	$rows       = $rows ?? view_fields( $settings );
	$show_title = in_array( 'title', array_column( $rows, 'key' ), true );
	$columns    = 'grid' === $settings['layout'] ? sprintf( ' style="--tadl-views-columns:%d"', grid_columns( $settings['grid_columns'] ?? 3 ) ) : '';
	$classes    = 'tadl-views tadl-views--' . $settings['layout'];
	if ( 'grid' === $settings['layout'] && 'original' === $settings['image_format'] && 2 === count( $rows )
		&& 'image' === $rows[0]['key'] && 'button' === $rows[1]['format'] ) {
		$classes .= ' tadl-views--logo-buttons';
	}
	$html = '';
	foreach ( $items as $item ) {
		$title = '' !== (string) $item['title'] ? $item['title'] : __( 'Untitled', 'wp-views' );
		$fields = '';
		foreach ( $rows as $row ) {
			$content = card_field_html( $item, $row, $settings, $title, $show_title );
			if ( '' !== $content ) {
				$label = '' === $row['label'] ? '' : '<span class="tadl-views__label">' . esc_html( $row['label'] . ': ' ) . '</span>';
				$fields .= '<div class="tadl-views__field">' . $label . $content . '</div>';
			}
		}
		if ( '' !== $fields ) {
			$html .= '<li class="tadl-views__item">' . $fields . '</li>';
		}
	}
	if ( '' === $html ) {
		return '<p class="tadl-views-empty">' . esc_html__( 'No matching content.', 'wp-views' ) . '</p>';
	}
	// Safari can omit CSS-styled lists from the accessibility tree.
	return '<ul role="list" class="' . esc_attr( $classes ) . '"' . $columns . '>' . $html . '</ul>';
}
