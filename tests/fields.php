<?php
/**
 * Check ordered fields in a published view on a disposable WordPress installation.
 * Run: php tests/fields.php /path/to/wordpress/wp-load.php
 *
 * @package WP_Views
 */

namespace TADL\Views\Tests;

use function TADL\Views\card_field_catalog;
use function TADL\Views\sanitize_view_fields;
use const TADL\Views\META_KEY;
use const TADL\Views\POST_TYPE;
use const TADL\Views\WP_SOURCE;

if ( 'cli' !== PHP_SAPI || empty( $argv[1] ) ) {
	exit( 1 );
}
require $argv[1];

function check( $condition, $message ) {
	if ( ! $condition ) {
		throw new \RuntimeException( $message );
	}
}

function in_order( $html, $strings ) {
	$offset = 0;
	foreach ( $strings as $string ) {
		$position = strpos( $html, $string, $offset );
		check( false !== $position, 'Missing or out of order: ' . $string );
		$offset = $position + strlen( $string );
	}
}

$post_ids = array();
$term_id  = 0;
$suffix   = bin2hex( random_bytes( 4 ) );
$key      = 'fixture_provider_' . $suffix;
$edit_key = 'fixture_editor_note_' . $suffix;
$label    = 'History collections ' . $suffix;
$provider = 'https://example.org/provider';

try {
	register_post_meta(
		'post',
		$edit_key,
		array(
			'type'         => 'string',
			'single'       => true,
			'show_in_rest' => array( 'schema' => array( 'context' => array( 'edit' ) ) ),
		)
	);
	register_post_meta(
		'post',
		$key,
		array(
			'type'         => 'string',
			'single'       => true,
			'show_in_rest' => true,
			'label'        => 'Provider URL',
		)
	);
	$catalog = card_field_catalog( WP_SOURCE, 'post' );
	foreach ( array( 'title', 'author', 'date', 'modified', 'excerpt', 'link', 'tax:category', 'meta:' . $key ) as $field ) {
		check( isset( $catalog[ $field ] ), 'Missing picker choice ' . $field );
	}
	check( ! isset( $catalog['meta:_edit_lock'] ), 'Protected metadata must stay out of the picker.' );
	check( ! isset( $catalog[ 'meta:' . $edit_key ] ), 'REST fields available only when editing must stay out of the picker.' );

	$term = wp_insert_term( $label, 'category' );
	check( ! is_wp_error( $term ), 'Could not create fixture category.' );
	$term_id = $term['term_id'];
	$title   = 'Sample collection ' . $suffix;
	$post_id = wp_insert_post(
		array(
			'post_title'   => $title,
			'post_excerpt' => 'A description for visitors.',
			'post_status'  => 'publish',
			'post_date'    => '2020-03-02 10:30:00',
			'meta_input'   => array(
				$key         => $provider,
				'_edit_lock' => 'guarded-fixture-value',
			),
		),
		true
	);
	check( $post_id && ! is_wp_error( $post_id ), 'Could not create fixture post.' );
	$post_ids[] = $post_id;
	wp_set_post_terms( $post_id, array( $term_id ), 'category' );

	$rows = array(
		array( 'key' => 'tax:category' ),
		array(
			'key'              => 'date',
			'format'           => 'custom',
			'date_time_format' => 'Y/m/d',
			'date_only_format' => 'Y/m/d',
		),
		array( 'key' => 'title' ),
		array(
			'key'             => 'meta:' . $key,
			'format'          => 'link',
			'link_text_field' => '',
			'link_text'       => 'Visit collection',
			'label'           => 'Provider',
		),
		array( 'key' => 'excerpt' ),
	);
	$rows = sanitize_view_fields( $rows, $catalog );
	check( ! is_wp_error( $rows ), 'Valid field settings must be accepted.' );
	$settings = array(
		'source'       => WP_SOURCE,
		'post_type'    => 'post',
		'selection'    => 'picked',
		'selected_ids' => (string) $post_id,
		'fields'       => $rows,
	);
	$view_id  = wp_insert_post(
		array(
			'post_type'   => POST_TYPE,
			'post_status' => 'publish',
			'post_title'  => 'Ordered fields fixture',
			'meta_input'  => array( META_KEY => $settings ),
		),
		true
	);
	check( $view_id && ! is_wp_error( $view_id ), 'Could not create fixture view.' );
	$post_ids[] = $view_id;
	$shortcode  = sprintf( '[tadl_view id="%d"]', $view_id );
	$html       = do_shortcode( $shortcode );
	in_order( $html, array( $label, '2020/03/02', $title, 'Provider', 'Visit collection', 'A description for visitors.' ) );
	check( str_contains( $html, 'href="' . $provider . '"' ), 'The provider link should point directly to the selected field.' );

	$settings['fields'][3]['format']          = 'button';
	$settings['fields'][3]['link_text_field'] = 'title';
	update_post_meta( $view_id, META_KEY, $settings );
	$html = do_shortcode( $shortcode );
	$dom  = new \DOMDocument();
	$dom->loadHTML( $html );
	$xpath  = new \DOMXPath( $dom );
	$button = $xpath->query( '//a[contains(@class,"tadl-views__button")]' )->item( 0 );
	check( $button && $button->getAttribute( 'href' ) === $provider && $xpath->evaluate( 'normalize-space(.)', $button ) === $title, 'A native button should link to its provider using the item title.' );
	check( ! $button->hasAttribute( 'style' ), 'Existing buttons should use the theme appearance.' );

	$settings['fields'][3]['button_width'] = 'full';
	update_post_meta( $view_id, META_KEY, $settings );
	check( str_contains( do_shortcode( $shortcode ), 'tadl-views__button-wrap--full' ), 'Theme buttons can span a card.' );
	$settings['fields'][3] += array(
		'button_style'        => 'custom',
		'button_background'   => '#123ABC',
		'button_text_color'   => '#ffffff',
		'button_border_color' => '#102030',
		'button_border_width' => '1',
		'button_radius'       => '0',
		'button_font_size'    => '18',
		'button_line_height'  => '32',
		'button_padding_y'    => '0',
		'button_padding_x'    => '12',
	);
	update_post_meta( $view_id, META_KEY, $settings );
	$html = do_shortcode( $shortcode );
	foreach ( array( 'tadl-views__button-wrap--full', 'background-color:#123abc', 'color:#ffffff', 'border:1px solid #102030', 'border-radius:0px', 'font-size:18px', 'line-height:32px', 'padding:0px 12px' ) as $style ) {
		check( str_contains( $html, $style ), 'Missing configured button style: ' . $style );
	}
	$settings['fields'][3]['button_hover_background'] = '#123456';
	$settings['fields'][3]['button_hover_opacity']    = '70';
	update_post_meta( $view_id, META_KEY, $settings );
	$html = do_shortcode( $shortcode );
	check( str_contains( $html, 'tadl-views__button--hover' ) && str_contains( $html, '--tadl-button-hover-color:#123456;--tadl-button-hover-opacity:70%' ), 'Custom hover values should survive saving and rendering.' );
	$settings['fields'][3]['button_background'] = '#ffffff;background-image:url(https://example.org/unwanted)';
	$settings['fields'][3]['button_radius']     = '-7';
	$settings['fields'][3]['button_padding_x']  = '1.4e2';
	update_post_meta( $view_id, META_KEY, $settings );
	$html = do_shortcode( $shortcode );
	check( ! str_contains( $html, 'unwanted' ) && str_contains( $html, 'border-radius:4px' ) && str_contains( $html, 'padding:0px 16px' ), 'Allow only supported colors and numeric ranges in styles.' );

	$settings['fields'][3]['link_text_field'] = 'meta:_edit_lock';
	update_post_meta( $view_id, META_KEY, $settings );
	check( ! str_contains( do_shortcode( $shortcode ), 'guarded-fixture-value' ), 'A protected field must never be used as a caption.' );

	update_post_meta( $post_id, $key, 'unsupported-relative-link' );
	$html = do_shortcode( $shortcode );
	check( str_contains( $html, $title ) && ! str_contains( $html, 'tadl-views__button' ), 'A bad destination must not produce a button or remove the card.' );

	$settings['fields'][] = array( 'key' => 'meta:_edit_lock' );
	update_post_meta( $view_id, META_KEY, $settings );
	check( ! str_contains( do_shortcode( $shortcode ), 'guarded-fixture-value' ), 'Forged field settings must never display protected data.' );

	unset( $settings['fields'] );
	$settings['show_title']   = true;
	$settings['show_excerpt'] = true;
	update_post_meta( $view_id, META_KEY, $settings );
	in_order( do_shortcode( $shortcode ), array( $title, 'A description for visitors.' ) );

	echo "Public field choices, order, independent formats, provider destinations and legacy views passed.\n";
} finally {
	foreach ( array_reverse( $post_ids ) as $id ) {
		wp_delete_post( $id, true );
	}
	if ( $term_id ) {
		wp_delete_term( $term_id, 'category' );
	}
	unregister_post_meta( 'post', $key );
	unregister_post_meta( 'post', $edit_key );
}
