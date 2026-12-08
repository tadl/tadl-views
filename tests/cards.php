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
use function TADL\Views\render_settings;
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

/** Return the anchor destination, or null if the rendered card image is unlinked. */
function image_destination( $settings ) {
	$html = render_settings( 0, $settings );
	check( is_string( $html ), 'Expected a rendered view.' );
	$document = new \DOMDocument();
	$document->loadHTML( $html );
	$images = $document->getElementsByTagName( 'img' );
	check( 1 === $images->length, 'Expected one card image.' );
	$xpath = new \DOMXPath( $document );
	$link  = $xpath->query( '//a[img]' )->item( 0 );
	return $link ? $link->getAttribute( 'href' ) : null;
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
		'field_label' => 'Button',
		'field_value' => $button,
	) + card_image( $page, $options );
	check( home_url( '/images/first.png' ) === $item['image'], 'Use the first content image as a fallback.' );
	check( '' === card_image( $page, array_merge( $options, array( 'content_image' => false ) ) )['image'], 'Content image fallback is opt-in.' );
	$html = render_items( array( $item ), $options );
	check( ! str_contains( $html, 'class="tadl-views__title"' ) && ! str_contains( $html, 'Button: ' ), 'Hide title and field label.' );
	check( str_contains( $html, 'role="list"' ) && str_contains( $html, 'alt="First"' ) && str_contains( $html, 'aria-label="Card image fixture"' ) && str_contains( $html, 'tadl-views__image--original' ), 'Preserve list semantics, authored alt text, the linked destination name and image aspect ratio.' );
	check( str_contains( $html, esc_url( $item['url'] ) ) && str_contains( $html, 'href="https://example.org/directory"' ), 'Image and button links use different destinations.' );
	$page_view = defaults(
		array(
			'post_type'     => 'page',
			'selection'     => 'picked',
			'selected_ids'  => (string) $id,
			'content_image' => true,
			'fields'        => array( array( 'key' => 'image' ) ),
		)
	);
	check( get_permalink( $id ) === image_destination( $page_view ), 'A page image without a separate title should link to its page.' );
	$page_view['fields'][] = array( 'key' => 'title' );
	check( null === image_destination( $page_view ), 'An ordinary page with a visible title should keep its logo unlinked by default.' );
	check( str_contains( render_settings( 0, $page_view ), 'alt="First"' ), 'A visible title must not hide informative image alternatives.' );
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

	$logo_grid    = array_merge(
		$options,
		array(
			'layout' => 'grid',
			'fields' => array(
				array( 'key' => 'image' ),
				array(
					'key'    => 'link',
					'format' => 'button',
				),
			),
		)
	);
	$layout_class = 'tadl-views--logo-buttons';
	check( str_contains( render_items( array( $item ), $logo_grid ), $layout_class ), 'An original image followed by a button should use shared grid rows.' );
	foreach ( array( 'image', 'url' ) as $missing ) {
		$incomplete             = $item;
		$incomplete[ $missing ] = '';
		$html                   = render_items( array( $incomplete ), $logo_grid );
		check( str_contains( $html, $layout_class ) && 1 === substr_count( $html, 'class="tadl-views__field"' ), 'A missing image or button should leave its grid slot empty.' );
	}
	$other_layouts = array(
		array( 'layout' => 'list' ),
		array( 'image_format' => 'crop' ),
		array( 'fields' => array_reverse( $logo_grid['fields'] ) ),
		array( 'fields' => array_merge( $logo_grid['fields'], array( array( 'key' => 'title' ) ) ) ),
	);
	foreach ( $other_layouts as $changes ) {
		check( ! str_contains( render_items( array( $item ), array_merge( $logo_grid, $changes ) ), $layout_class ), 'Lists, cropped images and other field arrangements should retain their regular layout.' );
	}
} finally {
	wp_delete_post( $id, true );
}

// Exercise the public resource field contract even when TADL EResources is not installed.
if ( ! post_type_exists( 'resource' ) ) {
	register_post_type(
		'resource',
		array(
			'public'       => true,
			'show_in_rest' => true,
			'supports'     => array( 'title', 'editor', 'custom-fields' ),
		)
	);
}
$meta = array(
	'type'         => 'string',
	'single'       => true,
	'show_in_rest' => true,
);
if ( ! registered_meta_key_exists( 'post', 'resource_url', 'resource' ) ) {
	register_post_meta( 'resource', 'resource_url', $meta );
}
$other_key = 'test_' . bin2hex( random_bytes( 4 ) ) . '_url';
register_post_meta( 'resource', $other_key, $meta );
$url      = 'https://example.org/atlas?source=library&lang=en';
$resource = wp_insert_post(
	array(
		'post_type'    => 'resource',
		'post_status'  => 'publish',
		'post_title'   => 'Sample atlas',
		'post_content' => '<img src="/atlas.png" alt="Atlas">',
		'meta_input'   => array(
			'resource_url' => $url,
			$other_key     => 'https://example.org/alternate',
			'_private_url' => 'https://example.org/private',
		),
	),
	true
);
check( $resource && ! is_wp_error( $resource ), 'Could not create the resource fixture.' );
try {
	$view = defaults(
		array(
			'post_type'     => 'resource',
			'selection'     => 'picked',
			'selected_ids'  => (string) $resource,
			'content_image' => true,
			'fields'        => array( array( 'key' => 'image' ) ),
		)
	);
	check( image_destination( $view ) === $url, 'Resource logos in existing views should open the provider.' );
	$view['fields'][] = array( 'key' => 'title' );
	check( image_destination( $view ) === $url, 'A visible title should not suppress the provider link.' );
	$new_url = 'https://example.org/new-provider';
	update_post_meta( $resource, 'resource_url', $new_url );
	check( image_destination( $view ) === $new_url, 'Editing the resource URL should update the logo.' );
	delete_post_meta( $resource, 'resource_url' );
	check( null === image_destination( $view ), 'A missing provider URL should leave the logo unlinked.' );
	$image_only           = $view;
	$image_only['fields'] = array( array( 'key' => 'image' ) );
	check( str_contains( render_settings( 0, $image_only ), 'alt="Atlas"' ), 'An image-only card should retain the authored text alternative.' );
	$image_only['fields'][0]['image_link'] = 'item';
	wp_update_post( array( 'ID' => $resource, 'post_content' => '<img src="/atlas.png" alt="">' ) );
	$html = render_settings( 0, $image_only );
	check( str_contains( $html, 'alt=""' ) && str_contains( $html, 'aria-label="Sample atlas"' ), 'An explicitly decorative image still needs a name for its link.' );

	$view['fields'][0]['image_link'] = 'item';
	check( get_permalink( $resource ) === image_destination( $view ), 'The explicit item link should work alongside a title.' );
	$view['fields'][0]['image_link'] = 'auto';
	check( null === image_destination( $view ), 'Automatic item linking should respect the visible title.' );
	array_pop( $view['fields'] );
	check( get_permalink( $resource ) === image_destination( $view ), 'Automatic item linking should use the permalink when the title is hidden.' );
	$view['fields'][0]['image_link'] = 'none';
	update_post_meta( $resource, 'resource_url', $url );
	check( null === image_destination( $view ), 'An explicitly unlinked logo should stay unlinked.' );
	$view['fields'][0]['image_link'] = 'meta:' . $other_key;
	check( 'https://example.org/alternate' === image_destination( $view ), 'The view should use its selected public URL field.' );
	update_post_meta( $resource, $other_key, '/relative-url' );
	check( null === image_destination( $view ), 'Malformed destinations should leave the logo unlinked.' );
	update_post_meta( $resource, $other_key, 'https://example.org/withdrawn' );
	unregister_post_meta( 'resource', $other_key );
	check( null === image_destination( $view ), 'A removed public field should leave the logo unlinked.' );
	$view['fields'][0]['image_link'] = 'meta:_private_url';
	check( null === image_destination( $view ), 'Protected fields must never supply image destinations.' );
} finally {
	wp_delete_post( $resource, true );
}
echo "Resource cards, shortcode buttons, image fallback and link destinations passed.\n";
