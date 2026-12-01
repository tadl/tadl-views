<?php
/**
 * Card images and the Shortcodes Ultimate button field.
 *
 * @package WP_Views
 */

namespace TADL\Views;

defined( 'ABSPATH' ) || exit;

// A display-only choice. The underlying page meta is never exposed for filtering or as raw text.
const PAGE_BUTTON = '@page_button';

function display_fields( $type, $fields ) {
	if ( 'page' === $type && shortcode_exists( 'su_button' ) ) {
		$fields[ PAGE_BUTTON ] = __( 'Shortcode button (shortcode)', 'wp-views' );
	}
	return $fields;
}

/** Render one button with a plain label, without running other shortcodes from post meta. */
function field_button( $value ) {
	if ( ! is_string( $value ) || strlen( $value ) > 8192 || ! shortcode_exists( 'su_button' ) ) {
		return '';
	}
	if ( ! preg_match( '/^' . get_shortcode_regex( array( 'su_button' ) ) . '$/sD', trim( $value ), $match ) ||
		'' !== $match[1] || '' !== $match[6] || '' === trim( $match[5] ?? '' ) ) {
		return '';
	}
	// Shortcodes Ultimate expands nested shortcodes in both attributes and the button label.
	if ( strpbrk( $match[3] . $match[5], '[]{}\\<>' ) !== false ) {
		return '';
	}
	return wp_kses_post( do_shortcode( $match[0] ) );
}

function card_image( $post, $settings ) {
	if ( ! $settings['show_image'] ) {
		return '';
	}
	$size = 'original' === $settings['image_format'] ? 'medium' : 'medium_large';
	$url  = get_the_post_thumbnail_url( $post, $size );
	if ( $url || ! $settings['content_image'] ) {
		return $url ? $url : '';
	}
	$tags = new \WP_HTML_Tag_Processor( $post->post_content );
	while ( $tags->next_tag( 'img' ) ) {
		$src = $tags->get_attribute( 'src' );
		if ( is_string( $src ) && '' !== trim( $src ) ) {
			$url = item_url( \WP_Http::make_absolute_url( $src, get_permalink( $post ) ) );
			if ( '' !== $url ) {
				return $url;
			}
		}
	}
	return '';
}
