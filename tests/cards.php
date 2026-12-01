<?php
/**
 * Check resource card fields in a local WordPress test installation.
 *
 * @package WP_Views
 */

namespace TADL\Views\Tests;

use function TADL\Views\card_image;
use function TADL\Views\defaults;
use function TADL\Views\display_fields;
use function TADL\Views\field_button;
use function TADL\Views\render_items;
use const TADL\Views\PAGE_BUTTON;

if ( 'cli' !== PHP_SAPI || empty( $argv[1] ) ) {
	exit( 1 );
}
require $argv[1];

function check( $condition, $message ) {
	if ( ! $condition ) {
		throw new \RuntimeException( $message );
	}
}

// Use the installed Shortcodes Ultimate renderer when available.
if ( ! shortcode_exists( 'su_button' ) ) {
	add_shortcode(
		'su_button',
		static function ( $atts, $content ) {
			return '<a class="su-button" href="' . esc_url( $atts['url'] ) . '">' . esc_html( $content ) . '</a>';
		}
	);
}
check( isset( display_fields( 'page', array() )[ PAGE_BUTTON ] ), 'The page editor should offer the public button.' );
check( ! isset( display_fields( 'post', array() )[ PAGE_BUTTON ] ), 'The page-specific option should only appear for pages.' );
$button = '[su_button url="https://example.org/directory"]Browse resources[/su_button]';
$markup = field_button( $button );
check( str_contains( $markup, 'href="https://example.org/directory"' ) && str_contains( $markup, 'Browse resources' ), 'Render a button with its own destination.' );
foreach ( array( null, array( 'value' ), 'Plain text', '[caption]Other field[/caption]', '[su_button][caption]Caption[/caption][/su_button]' ) as $unsupported ) {
	check( '' === field_button( $unsupported ), 'Only a single button with a plain caption is supported.' );
}

$options = array_merge(
	defaults(),
	array(
		'show_title'       => false,
		'show_image'       => true,
		'content_image'    => true,
		'image_format'     => 'original',
		'show_field_label' => false,
		'display_meta_key' => PAGE_BUTTON,
	)
);
$id      = wp_insert_post(
	array(
		'post_type'    => 'page',
		'post_status'  => 'publish',
		'post_title'   => 'Card image fixture',
		'post_content' => '<p><img src="/images/first.png" alt="First"><img src="/images/second.png" alt="Second"></p>',
	),
	true
);
check( $id && ! is_wp_error( $id ), 'Could not create a fixture page.' );
try {
	$page = get_post( $id );
	$item = array(
		'title'       => $page->post_title,
		'url'         => get_permalink( $page ),
		'image'       => card_image( $page, $options ),
		'field_label' => 'Button',
		'field_value' => $button,
	);
	check( home_url( '/images/first.png' ) === $item['image'], 'Use the first content image as a fallback.' );
	check( '' === card_image( $page, array_merge( $options, array( 'content_image' => false ) ) ), 'Content image fallback is opt-in.' );
	$html = render_items( array( $item ), $options );
	check( ! str_contains( $html, 'class="tadl-views__title"' ) && ! str_contains( $html, 'Button: ' ), 'Hide title and field label.' );
	check( str_contains( $html, 'alt="Card image fixture"' ) && str_contains( $html, 'tadl-views__image--original' ), 'Label the linked image and preserve its aspect ratio.' );
	check( str_contains( $html, esc_url( $item['url'] ) ) && str_contains( $html, 'href="https://example.org/directory"' ), 'Image and button links use different destinations.' );
	$grid = array_merge( $options, array( 'layout' => 'grid' ) );
	unset( $grid['grid_columns'] );
	check( str_contains( render_items( array( $item ), $grid ), '--tadl-views-columns:3"' ), 'Existing grids should still have three columns.' );
	foreach ( array( 1, 3, 6, '4' ) as $columns ) {
		$grid['grid_columns'] = $columns;
		check( str_contains( render_items( array( $item ), $grid ), '--tadl-views-columns:' . $columns . '"' ), 'Use the selected grid columns.' );
	}
	$grid['grid_columns'] = '3; color:red';
	check( str_contains( render_items( array( $item ), $grid ), '--tadl-views-columns:3"' ), 'Invalid saved columns should fall back to three.' );
	check( ! str_contains( $html, '--tadl-views-columns' ), 'List layout should not apply grid column settings.' );
} finally {
	wp_delete_post( $id, true );
}
echo "Resource cards, shortcode buttons, image fallback and link destinations passed.\n";
