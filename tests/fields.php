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

$post_ids       = array();
$term_id        = 0;
$suffix         = bin2hex( random_bytes( 4 ) );
$key            = 'fixture_provider_' . $suffix;
$edit_key       = 'fixture_editor_note_' . $suffix;
$label          = 'History collections ' . $suffix;
$provider       = 'https://example.org/provider';
$body_shortcode = 'fixture_body_' . $suffix;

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
	foreach ( array( 'title', 'author', 'date', 'modified', 'excerpt', 'body', 'link', 'tax:category', 'meta:' . $key ) as $field ) {
		check( isset( $catalog[ $field ] ), 'Missing picker choice ' . $field );
	}
	check( ! isset( $catalog['meta:_edit_lock'] ), 'Protected metadata must stay out of the picker.' );
	check( ! isset( $catalog[ 'meta:' . $edit_key ] ), 'REST fields available only when editing must stay out of the picker.' );

	foreach ( array( 'fixture_without_rest' => false, 'fixture_without_meta' => true ) as $type => $show_in_rest ) {
		register_post_type(
			$type,
			array(
				'public'       => true,
				'show_in_rest' => $show_in_rest,
				'supports'     => $show_in_rest ? array( 'title' ) : array( 'title', 'custom-fields' ),
			)
		);
		register_post_meta( $type, $key, array( 'type' => 'string', 'single' => true, 'show_in_rest' => true ) );
		check( ! isset( card_field_catalog( WP_SOURCE, $type )[ 'meta:' . $key ] ), 'Fields must not be inferred when the post type does not expose REST metadata.' );
	}
	$opt_in = static function ( $keys, $type ) use ( $key ) {
		return 'fixture_without_rest' === $type ? array_merge( $keys, array( $key ) ) : $keys;
	};
	add_filter( 'tadl_views_public_meta_keys', $opt_in, 10, 2 );
	try {
		check( isset( card_field_catalog( WP_SOURCE, 'fixture_without_rest' )[ 'meta:' . $key ] ), 'Sites must still be able to opt in an explicitly public field.' );
	} finally {
		remove_filter( 'tadl_views_public_meta_keys', $opt_in, 10 );
	}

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
	check( str_contains( $html, 'aria-label="Visit collection: ' . $title . '"' ), 'Generic captions should include the item title in the accessible name.' );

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
	foreach ( array( 'tadl-views__button-wrap--full', 'background-color:#123abc', 'color:#ffffff', 'border:1px solid #102030', 'border-radius:0px', 'font-size:18px', 'line-height:max(1.5em,32px)', 'padding:0px min(12px,15%)' ) as $style ) {
		check( str_contains( $html, $style ), 'Missing configured button style: ' . $style );
	}
	$settings['fields'][3]['button_hover_background'] = '#123456';
	$settings['fields'][3]['button_hover_opacity']    = '70';
	update_post_meta( $view_id, META_KEY, $settings );
	$html = do_shortcode( $shortcode );
	check( str_contains( $html, 'tadl-views__button--hover' ) && str_contains( $html, '--tadl-button-hover-color:#123456;--tadl-button-hover-text:#ffffff;--tadl-button-hover-opacity:100%' ), 'Hover fades without sufficient text contrast should render opaque.' );
	$settings['fields'][3]['button_background'] = '#eeeeee';
	$settings['fields'][3]['button_hover_opacity'] = '98';
	update_post_meta( $view_id, META_KEY, $settings );
	$html = do_shortcode( $shortcode );
	check( str_contains( $html, 'color:var(--tadl-button-active-text,#000000)' ) && str_contains( $html, '--tadl-button-hover-text:#ffffff;--tadl-button-hover-opacity:98%' ), 'Use a readable text fallback and preserve accessible hover fades.' );
	$settings['fields'][3]['button_background'] = '#ffffff;background-image:url(https://example.org/unwanted)';
	$settings['fields'][3]['button_radius']     = '-7';
	$settings['fields'][3]['button_padding_x']  = '1.4e2';
	update_post_meta( $view_id, META_KEY, $settings );
	$html = do_shortcode( $shortcode );
	check( ! str_contains( $html, 'unwanted' ) && str_contains( $html, 'border-radius:4px' ) && str_contains( $html, 'padding:0px min(16px,15%)' ), 'Allow only supported colors and numeric ranges in styles.' );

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

	$shortcode_calls = 0;
	add_shortcode(
		$body_shortcode,
		static function () use ( &$shortcode_calls ) {
			++$shortcode_calls;
			return 'Fixture shortcode output';
		}
	);
	$body_content  = '<!-- wp:paragraph --><p>Explore the yearbooks. ';
	$body_content .= str_repeat( 'This collection includes digitized material from the local archive. ', 5 );
	$body_content .= '<strong>Library access is free.</strong></p><!-- /wp:paragraph -->';
	$body_content .= '<!-- wp:list --><ul class="wp-block-list"><!-- wp:list-item --><li>Browse by school</li><!-- /wp:list-item --></ul><!-- /wp:list -->';
	$body_content .= '<!--more--><!-- wp:paragraph --><p><a href="https://example.org/yearbooks">Open the complete collection</a> after signing in.</p><!-- /wp:paragraph -->';
	$body_content .= '<!-- wp:shortcode -->[' . $body_shortcode . ']<!-- /wp:shortcode -->';
	$body_content .= '<!-- wp:paragraph --><p>Sample note [' . $body_shortcode . '] below the link.</p><!-- /wp:paragraph -->';
	$body_content .= '<!-- wp:group --><div class="wp-block-group"><!-- wp:post-content /--></div><!-- /wp:group -->';
	$body_content .= '<!-- wp:query {"query":{"inherit":false,"postType":"post","perPage":1}} --><div class="wp-block-query"><!-- wp:post-template --><!-- wp:paragraph --><p>Fixture query loop output</p><!-- /wp:paragraph --><!-- /wp:post-template --></div><!-- /wp:query -->';
	check( $post_id === wp_update_post( array( 'ID' => $post_id, 'post_content' => $body_content ), true ), 'Could not save the body fixture.' );
	$settings['layout'] = 'grid';
	$settings['fields'] = sanitize_view_fields(
		array(
			array( 'key' => 'title' ),
			array(
				'key'            => 'body',
				'text_alignment' => 'center',
			),
		),
		$catalog
	);
	check( 'center' === $settings['fields'][1]['text_alignment'], 'Saving the Body field should preserve its alignment.' );
	update_post_meta( $view_id, META_KEY, $settings );
	$page_content = static function ( $content ) {
		return $content . '<p>Fixture page filter output</p>';
	};
	add_filter( 'the_content', $page_content );
	try {
		$html = do_shortcode( $shortcode );
	} finally {
		remove_filter( 'the_content', $page_content );
	}
	in_order(
		$html,
		array(
			$title,
			'tadl-views__body--center',
			'Explore the yearbooks.',
			'<strong>Library access is free.</strong>',
			'<li>Browse by school</li>',
			'<a href="https://example.org/yearbooks">Open the complete collection</a> after signing in.',
		)
	);
	check( 1 === preg_match( '/<p\b[^>]*>Explore the yearbooks\./', $html ), 'Body should keep the opening paragraph markup.' );
	check( ! str_contains( $html, '<!-- wp:' ) && ! str_contains( $html, 'tadl-views__excerpt' ), 'Body should render block content without an excerpt.' );
	check( 0 === $shortcode_calls && ! str_contains( $html, $body_shortcode ), 'Shortcodes in a Body field should be omitted without running them.' );
	check( ! str_contains( $html, '<p></p>' ), 'An omitted Shortcode block should not leave an empty paragraph.' );
	check( 1 === substr_count( $html, 'Explore the yearbooks.' ) && ! str_contains( $html, 'Fixture page filter output' ), 'A nested Post Content block must not duplicate the Body or run page content filters.' );
	check( ! str_contains( $html, 'Fixture query loop output' ), 'The Body must not render nested queries for other posts.' );

	foreach ( array( null, 'center; color:red' ) as $alignment ) {
		$settings['fields'][1]['text_alignment'] = $alignment;
		update_post_meta( $view_id, META_KEY, $settings );
		$html = do_shortcode( $shortcode );
		check( str_contains( $html, 'tadl-views__body' ) && ! str_contains( $html, 'tadl-views__body--center' ) && ! str_contains( $html, 'color:red' ), 'Missing or invalid Body alignment should use the default.' );
	}

	$classic_content = "Browse local yearbooks.\n\nNew volumes are added every summer.";
	check( $post_id === wp_update_post( array( 'ID' => $post_id, 'post_content' => $classic_content ), true ), 'Could not save the classic body fixture.' );
	in_order( do_shortcode( $shortcode ), array( '<p>Browse local yearbooks.</p>', '<p>New volumes are added every summer.</p>' ) );

	foreach ( array( array( 'post_password' => 'test-password' ), array( 'post_password' => '', 'post_status' => 'draft' ) ) as $visibility ) {
		check( $post_id === wp_update_post( array( 'ID' => $post_id ) + $visibility, true ), 'Could not change the body fixture visibility.' );
		check( ! str_contains( do_shortcode( $shortcode ), 'Browse local yearbooks.' ), 'Body must not expose password-protected or unpublished content.' );
	}

	echo "Public field choices, order, independent formats, provider destinations, full bodies, and legacy views passed.\n";
} finally {
	remove_shortcode( $body_shortcode );
	foreach ( array_reverse( $post_ids ) as $id ) {
		wp_delete_post( $id, true );
	}
	if ( $term_id ) {
		wp_delete_term( $term_id, 'category' );
	}
	unregister_post_meta( 'post', $key );
	unregister_post_meta( 'post', $edit_key );
}
