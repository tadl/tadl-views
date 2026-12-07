<?php
/**
 * Discover and normalize the display fields available to each source.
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
		return array( 'image' => '' );
	}
	$size = 'original' === $settings['image_format'] ? 'medium' : 'medium_large';
	$url  = get_the_post_thumbnail_url( $post, $size );
	if ( $url ) {
		$id  = get_post_thumbnail_id( $post );
		$alt = metadata_exists( 'post', $id, '_wp_attachment_image_alt' ) ? get_post_meta( $id, '_wp_attachment_image_alt', true ) : null;
		return array( 'image' => $url, 'image_alt' => is_string( $alt ) ? trim( wp_strip_all_tags( $alt ) ) : null );
	}
	if ( $settings['content_image'] ) {
		$tags = new \WP_HTML_Tag_Processor( $post->post_content );
		while ( $tags->next_tag( 'img' ) ) {
			$src = $tags->get_attribute( 'src' );
			if ( is_string( $src ) && '' !== trim( $src ) ) {
				$url = item_url( \WP_Http::make_absolute_url( $src, get_permalink( $post ) ) );
				if ( '' !== $url ) {
					$alt = $tags->get_attribute( 'alt' );
					return array( 'image' => $url, 'image_alt' => is_string( $alt ) ? trim( $alt ) : null );
				}
			}
		}
	}
	return array( 'image' => '' );
}

const MAX_CARD_FIELDS = 32;

/** The picker and renderer use the same source-specific allowlist. */
function card_field_catalog( $source, $post_type ) {
	$native  = WP_SOURCE === $source;
	$catalog = array(
		'title'   => array(
			'label' => __( 'Title', 'wp-views' ),
			'kind'  => 'title',
		),
		'image'   => array(
			'label' => $native ? __( 'Featured image', 'wp-views' ) : __( 'Image', 'wp-views' ),
			'kind'  => 'image',
		),
		'excerpt' => array(
			'label' => __( 'Excerpt', 'wp-views' ),
			'kind'  => 'excerpt',
		),
		'date'    => array(
			'label' => $native ? __( 'Published date', 'wp-views' ) : __( 'Date', 'wp-views' ),
			'kind'  => 'date',
		),
		'link'    => array(
			'label' => $native ? __( 'Read more link', 'wp-views' ) : __( 'Item link', 'wp-views' ),
			'kind'  => 'link',
		),
	);
	if ( ! $native ) {
		$mapped = external_mapped_fields( $source );
		foreach ( $catalog as $key => $entry ) {
			if ( ! in_array( 'link' === $key ? 'url' : $key, $mapped, true ) ) {
				unset( $catalog[ $key ] );
			}
		}
		foreach ( external_display_fields( $source ) as $id => $label ) {
			$catalog[ 'source:' . $id ] = array(
				'label' => $label,
				'kind'  => 'meta',
			);
		}
		if ( isset( $catalog['image'] ) ) {
			$catalog['image'] += image_link_options( $catalog );
		}
		return $catalog;
	}

	if ( ! isset( content_types()[ $post_type ] ) ) {
		return array();
	}
	if ( post_type_supports( $post_type, 'editor' ) ) {
		$catalog['body'] = array(
			'label' => __( 'Body', 'wp-views' ),
			'kind'  => 'body',
		);
	}
	$catalog['modified'] = array(
		'label' => __( 'Modified date', 'wp-views' ),
		'kind'  => 'date',
	);
	$catalog['author']   = array(
		'label' => __( 'Author', 'wp-views' ),
		'kind'  => 'text',
	);
	foreach ( taxonomies( $post_type ) as $slug => $taxonomy ) {
		$catalog[ 'tax:' . $slug ] = array(
			'label' => $taxonomy->label,
			'kind'  => 'terms',
		);
	}

	$registered = array_merge( get_registered_meta_keys( 'post' ), get_registered_meta_keys( 'post', $post_type ) );
	foreach ( public_fields( $post_type ) as $key => $label ) {
		$entry = array(
			'label' => $label,
			'kind'  => 'meta',
		);
		$rest  = $registered[ $key ]['show_in_rest'] ?? array();
		if ( str_ends_with( $key, '_url' ) || ( is_array( $rest ) && 'uri' === ( $rest['schema']['format'] ?? '' ) ) ) {
			$entry['default_link'] = true;
		}
		$catalog[ 'meta:' . $key ] = $entry;
	}
	if ( 'page' === $post_type && shortcode_exists( 'su_button' ) ) {
		$catalog['page_button'] = array(
			'label' => __( 'Shortcode button (shortcode)', 'wp-views' ),
			'kind'  => 'button',
		);
	}
	$catalog['image'] += image_link_options( $catalog, $post_type );
	return $catalog;
}

function image_link_options( $catalog, $post_type = '' ) {
	$targets = array( 'none' => __( 'No link', 'wp-views' ) );
	$default = 'none';
	if ( isset( $catalog['link'] ) ) {
		$targets['auto'] = __( 'Item link when title is hidden', 'wp-views' );
		$targets['item'] = '' === $post_type ? __( 'Item link', 'wp-views' ) : __( 'Item page', 'wp-views' );
		$default         = 'auto';
	}
	foreach ( $catalog as $key => $field ) {
		// Custom source mappings have no declared type. Validate their URL on each item.
		if ( ! empty( $field['default_link'] ) || str_starts_with( $key, 'source:' ) ) {
			$targets[ $key ] = $field['label'];
		}
	}
	if ( 'resource' === $post_type && isset( $targets['meta:resource_url'] ) ) {
		$targets['item'] = __( 'Resource page', 'wp-views' );
		$default         = 'meta:resource_url';
	}
	return array(
		'link_targets'   => $targets,
		'default_target' => $default,
	);
}

function button_color_options() {
	return array(
		'button_background'       => array( __( 'Background color', 'wp-views' ), '#32373c' ),
		'button_text_color'       => array( __( 'Text color', 'wp-views' ), '#ffffff' ),
		'button_border_color'     => array( __( 'Border color', 'wp-views' ), '#32373c' ),
		'button_hover_background' => array( __( 'Hover background color', 'wp-views' ), '' ),
	);
}

/** Numeric controls share their defaults and bounds with the form and validator. */
function button_number_options() {
	return array(
		'button_font_size'     => array( __( 'Font size (px)', 'wp-views' ), 16, 8, 96 ),
		'button_line_height'   => array( __( 'Line height (px)', 'wp-views' ), 24, 8, 160 ),
		'button_padding_y'     => array( __( 'Vertical padding (px)', 'wp-views' ), 6, 0, 96 ),
		'button_padding_x'     => array( __( 'Horizontal padding (px)', 'wp-views' ), 16, 0, 96 ),
		'button_border_width'  => array( __( 'Border width (px)', 'wp-views' ), 0, 0, 12 ),
		'button_radius'        => array( __( 'Corner radius (px)', 'wp-views' ), 4, 0, 500 ),
		'button_hover_opacity' => array( __( 'Hover opacity (%)', 'wp-views' ), 100, 0, 100 ),
	);
}

function button_settings( $row ) {
	$clean = array(
		'align'        => in_array( $row['align'] ?? '', array( 'center', 'end' ), true ) ? $row['align'] : 'start',
		'button_width' => 'full' === ( $row['button_width'] ?? '' ) ? 'full' : 'fit',
		'button_style' => 'custom' === ( $row['button_style'] ?? '' ) ? 'custom' : 'theme',
	);
	if ( 'custom' === $clean['button_style'] ) {
		foreach ( button_color_options() as $key => list( , $default ) ) {
			$value         = $row[ $key ] ?? '';
			$clean[ $key ] = is_string( $value ) && preg_match( '/^#[a-f0-9]{6}$/iD', $value ) ? strtolower( $value ) : $default;
		}
		foreach ( button_number_options() as $key => list( , $default, $min, $max ) ) {
			$value         = filter_var( $row[ $key ] ?? '', FILTER_VALIDATE_INT );
			$clean[ $key ] = false !== $value && $value >= $min && $value <= $max ? $value : $default;
		}
	}
	return $clean;
}

function card_field_row( $key, $row = array() ) {
	$clean = array( 'key' => $key );
	foreach ( array( 'label', 'link_text', 'date_time_format', 'date_only_format' ) as $option ) {
		$text             = $row[ $option ] ?? '';
		$clean[ $option ] = is_string( $text ) ? wp_html_excerpt( sanitize_text_field( $text ), 100, '' ) : '';
	}
	$formats         = array( 'auto', 'text', 'date', 'datetime', 'weekday', 'custom', 'link', 'button', 'shortcode' );
	$clean['format'] = in_array( $row['format'] ?? '', $formats, true ) ? $row['format'] : 'auto';
	if ( 'body' === $key ) {
		$clean['format']         = 'auto';
		$clean['text_alignment'] = 'center' === ( $row['text_alignment'] ?? '' ) ? 'center' : 'default';
	} elseif ( 'button' === $clean['format'] ) {
		$clean += button_settings( $row );
	}
	return $clean;
}

/** Validate again at display time because post types, fields and source mappings may change. */
function sanitize_view_fields( $rows, $catalog ) {
	$clean = array();
	foreach ( array_slice( is_array( $rows ) ? $rows : array(), 0, MAX_CARD_FIELDS ) as $row ) {
		$key = $row['key'] ?? null;
		if ( is_string( $key ) && isset( $catalog[ $key ] ) && ! isset( $clean[ $key ] ) ) {
			$clean[ $key ] = card_field_row( $key, $row );
			if ( 'image' === $key ) {
				$target                      = $row['image_link'] ?? $catalog['image']['default_target'];
				$clean[ $key ]['image_link'] = is_string( $target ) && isset( $catalog['image']['link_targets'][ $target ] ) ? $target : 'none';
			}
			$caption = $row['link_text_field'] ?? '';
			if ( is_string( $caption ) && isset( $catalog[ $caption ] ) && in_array( $catalog[ $caption ]['kind'], array( 'title', 'meta' ), true ) ) {
				$clean[ $key ]['link_text_field'] = $caption;
			}
		}
	}
	return array_values( $clean );
}

/** Reproduce the old image, title, custom field, excerpt order until the view is edited. */
function view_fields( $settings ) {
	$catalog = card_field_catalog( $settings['source'], $settings['post_type'] );
	if ( array_key_exists( 'fields', $settings ) ) {
		return sanitize_view_fields( $settings['fields'], $catalog );
	}

	$rows = array();
	if ( $settings['show_image'] ) {
		$rows[] = card_field_row( 'image' ) + array( 'image_link' => $catalog['image']['default_target'] ?? 'none' );
	}
	if ( $settings['show_title'] ) {
		$rows[] = card_field_row( 'title' );
	}
	$key = $settings['display_meta_key'];
	if ( WP_SOURCE === $settings['source'] && '' !== $key ) {
		$id     = PAGE_BUTTON === $key ? 'page_button' : 'meta:' . $key;
		$label  = PAGE_BUTTON === $key ? __( 'Button', 'wp-views' ) : ( $catalog[ $id ]['label'] ?? '' );
		$rows[] = card_field_row(
			$id,
			array(
				'label'            => $settings['show_field_label'] ? $label : '',
				'format'           => $settings['field_format'],
				'date_time_format' => $settings['date_time_format'],
				'date_only_format' => $settings['date_only_format'],
			)
		);
	}
	if ( $settings['show_excerpt'] ) {
		$rows[] = card_field_row( 'excerpt' );
	}
	return $rows;
}
