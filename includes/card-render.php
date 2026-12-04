<?php
/**
 * Render ordered card fields for the public shortcode and the editor preview.
 *
 * @package WP_Views
 */

namespace TADL\Views;

defined( 'ABSPATH' ) || exit;

/** The caller has resolved the key against the current source's public field catalog. */
function card_scalar( $item, $key ) {
	if ( 'title' === $key ) {
		return (string) $item['title'];
	}
	if ( str_starts_with( $key, 'meta:' ) && isset( $item['post'] ) ) {
		$value = get_post_meta( $item['post']->ID, substr( $key, 5 ), true );
	} elseif ( str_starts_with( $key, 'source:' ) ) {
		$value = $item['fields'][ substr( $key, 7 ) ] ?? '';
	} else {
		return '';
	}
	return is_scalar( $value ) ? (string) $value : '';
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
	$url  = esc_url( $url, array( 'http', 'https' ) );
	$text = esc_html( $text );
	if ( 'button' === $row['format'] ) {
		$placement = 'full' === $row['button_width'] ? 'full' : $row['align'];
		$class     = 'wp-block-button__link wp-element-button tadl-views__button';
		$style     = '';
		if ( 'custom' === $row['button_style'] ) {
			$class     .= ' tadl-views__button--custom';
			$background = $row['button_background'];
			$hover_css  = '';
			if ( '' !== $row['button_hover_background'] || 100 !== $row['button_hover_opacity'] ) {
				$class     .= ' tadl-views__button--hover';
				$hover      = '' !== $row['button_hover_background'] ? $row['button_hover_background'] : $background;
				$hover_css  = sprintf( ';--tadl-button-hover-color:%s;--tadl-button-hover-opacity:%d%%', $hover, $row['button_hover_opacity'] );
				$background = 'var(--tadl-button-active-color,' . $background . ')';
			}
			// card_field_row() restricts style inputs to six-digit colors and bounded integers.
			$css   = sprintf(
				'background-color:%s;color:%s;border:%dpx solid %s;border-radius:%dpx;font-size:%dpx;line-height:%dpx;padding:%dpx %dpx',
				$background,
				$row['button_text_color'],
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
		return '<div class="wp-block-button tadl-views__button-wrap tadl-views__button-wrap--' . esc_attr( $placement ) . '"><a class="' . esc_attr( $class ) . '" href="' . $url . '"' . $style . '>' . $text . '</a></div>';
	}
	return '<a class="tadl-views__link" href="' . $url . '">' . $text . '</a>';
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
			$alt    = '' !== $link || ! $show_title ? $title : '';
			$markup = '<img class="tadl-views__image' . $class . '" src="' . $image . '" alt="' . esc_attr( $alt ) . '" loading="lazy" decoding="async" />';
			return '' === $link ? $markup : '<a href="' . $link . '">' . $markup . '</a>';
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
	return esc_html( format_card_value( $value, $row, $post, substr( $key, 5 ) ) );
}

function render_items( $items, $settings, $rows = null ) {
	if ( empty( $items ) ) {
		return '<p class="tadl-views-empty">' . esc_html__( 'No matching content.', 'wp-views' ) . '</p>';
	}
	$rows       = $rows ?? view_fields( $settings );
	$show_title = in_array( 'title', array_column( $rows, 'key' ), true );
	$columns    = 'grid' === $settings['layout'] ? sprintf( ' style="--tadl-views-columns:%d"', grid_columns( $settings['grid_columns'] ?? 3 ) ) : '';
	$classes    = 'tadl-views tadl-views--' . $settings['layout'];
	if ( 'grid' === $settings['layout'] && 'original' === $settings['image_format'] && 2 === count( $rows )
		&& 'image' === $rows[0]['key'] && 'button' === $rows[1]['format'] ) {
		$classes .= ' tadl-views--logo-buttons';
	}
	$html = '<ul class="' . esc_attr( $classes ) . '"' . $columns . '>';
	foreach ( $items as $item ) {
		$title = '' !== (string) $item['title'] ? $item['title'] : __( 'Untitled', 'wp-views' );
		$html .= '<li class="tadl-views__item">';
		foreach ( $rows as $row ) {
			$content = card_field_html( $item, $row, $settings, $title, $show_title );
			if ( '' !== $content ) {
				$label = '' === $row['label'] ? '' : '<span class="tadl-views__label">' . esc_html( $row['label'] . ': ' ) . '</span>';
				$html .= '<div class="tadl-views__field">' . $label . $content . '</div>';
			}
		}
		$html .= '</li>';
	}
	return $html . '</ul>';
}
