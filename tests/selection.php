<?php
/**
 * Check ordered selections against a disposable local WordPress installation.
 * Run: php tests/selection.php /path/to/wordpress/wp-load.php
 *
 * @package WP_Views
 */

namespace TADL\Views\Tests;

if ( 'cli' !== PHP_SAPI || empty( $argv[1] ) ) {
	exit( 1 );
}
require $argv[1];

use function TADL\Views\defaults;
use function TADL\Views\matching_selection;
use function TADL\Views\native_items;
use function TADL\Views\render_settings;
use function TADL\Views\sanitize_settings;
use function TADL\Views\selection_ids;
use function TADL\Views\selection_titles;

function expect( $condition, $message ) {
	if ( ! $condition ) {
		throw new \RuntimeException( $message );
	}
}

expect( function_exists( 'TADL\\Views\\selection_ids' ), 'Install and activate the candidate plugin before testing.' );
require_once WP_PLUGIN_DIR . '/tadl-views/includes/editor.php';
expect( selection_ids( " 9, 2\n5 9" ) === array( 9, 2, 5 ), 'Preserve the first occurrence and accept space or comma separators.' );
foreach ( array( '-5', '1,,2', '1.2', 'a5', '0', (string) PHP_INT_MAX . '0', str_repeat( '1 ', 251 ) ) as $input ) {
	expect( is_wp_error( selection_ids( $input ) ), 'Malformed and excessive lists must fail.' );
}

$prefix = 'selection-' . bin2hex( random_bytes( 4 ) );
$posts  = array();
try {
	foreach ( array( 'north', 'east', 'west', 'draft', 'protected', 'wrong-type', 'body-only' ) as $label ) {
		$id = wp_insert_post(
			array(
				'post_title'    => 'body-only' === $label ? 'Unrelated title' : $prefix . ' ' . $label,
				'post_content'  => $prefix,
				'post_type'     => 'wrong-type' === $label ? 'post' : 'page',
				'post_status'   => 'draft' === $label ? 'draft' : 'publish',
				'post_password' => 'protected' === $label ? $prefix : '',
			),
			true
		);
		expect( ! is_wp_error( $id ), 'Could not create the sample item.' );
		$posts[ $label ] = $id;
	}
	$config = array_merge(
		defaults(),
		array(
			'post_type'    => 'page',
			'selection'    => 'picked',
			'selected_ids' => implode( ' ', array( $posts['draft'], $posts['west'], $posts['protected'], $posts['wrong-type'], $posts['north'], $posts['east'] ) ),
			'limit'        => 2,
		)
	);
	$rows   = native_items( $config );
	expect( wp_list_pluck( $rows, 'title' ) === array( $prefix . ' west', $prefix . ' north' ), 'Preserve chosen order and apply the limit after excluding unavailable items.' );
	$key = $prefix . '-group';
	register_post_meta(
		'page',
		$key,
		array(
			'single'       => true,
			'type'         => 'string',
			'show_in_rest' => true,
		)
	);
	update_post_meta( $posts['east'], $key, 'one' );
	$rows = native_items(
		array_merge(
			$config,
			array(
				'meta_key'   => $key,
				'meta_value' => 'one',
			)
		)
	);
	expect( wp_list_pluck( $rows, 'title' ) === array( $prefix . ' east' ), 'Additional native filters must apply before the limit.' );
	foreach ( array( 'east', 'west', 'north', 'draft', 'protected', 'wrong-type' ) as $label ) {
		update_post_meta( $posts[ $label ], $key, 'featured' );
	}
	$automatic = array_merge(
		$config,
		array(
			'selection'  => 'all',
			'meta_key'   => $key,
			'meta_value' => 'featured',
			'orderby'    => 'title',
			'order'      => 'ASC',
		)
	);
	$matching  = matching_selection( $automatic );
	expect( array_column( $matching, 'id' ) === array( (string) $posts['east'], (string) $posts['north'] ), 'Arrange uses the current filters, sort, limit and public visibility.' );
	expect( array_column( $matching, 'title' ) === array( $prefix . ' east', $prefix . ' north' ), 'Arrange returns titles in display order.' );
	expect( array() === matching_selection( array_merge( $automatic, array( 'meta_value' => 'absent' ) ) ), 'No matches must stay empty.' );
	expect( is_wp_error( matching_selection( $config ) ) && is_wp_error( matching_selection( array_merge( $automatic, array( 'source' => 'remote-1' ) ) ) ), 'Only automatic WordPress views can initialize manual order from their query.' );
	expect( array() === native_items( array_merge( $config, array( 'selected_ids' => '' ) ) ), 'An empty selection must stay empty.' );
	expect( is_wp_error( native_items( array_merge( $config, array( 'selected_ids' => 'not a list' ) ) ) ), 'A malformed selection must never broaden the query.' );
	$titles = selection_titles(
		'page',
		array(
			's'              => $prefix,
			'search_columns' => array( 'post_title' ),
			'posts_per_page' => 20,
		)
	);
	expect( array_values( $titles ) === array( $prefix . ' east', $prefix . ' north', $prefix . ' west' ), 'Title lookup must only offer public, unprotected matches from the selected type.' );
	$eligible = array( $posts['north'], $posts['east'], $posts['west'] );
	for ( $number = 4; $number <= 55; $number++ ) {
		$id = wp_insert_post(
			array(
				'post_type'   => 'page',
				'post_title'  => $prefix . ' program ' . $number,
				'post_status' => 'publish',
			),
			true
		);
		expect( ! is_wp_error( $id ), 'Could not create sample selection.' );
		$posts[]    = $id;
		$eligible[] = $id;
	}
	$raw = array(
		'source'       => 'wordpress',
		'post_type'    => 'page',
		'selection'    => 'picked',
		'selected_ids' => implode( ',', array_merge( array( PHP_INT_MAX, $posts['draft'] ), array_slice( $eligible, 0, 11 ) ) ),
	);
	$all = sanitize_settings( $raw );
	expect( 0 === $all['limit'] && 11 === count( native_items( $all ) ), 'An uncapped selection shows all eleven eligible pages.' );
	$capped = sanitize_settings(
		array_merge(
			$raw,
			array(
				'picked_limit_mode' => 'limit',
				'limit'             => '10',
			)
		)
	);
	expect( 10 === count( native_items( $capped ) ), 'An explicit ten-card limit applies after excluding missing and draft picks.' );
	$legacy = defaults( array_merge( $raw, array( 'limit' => 7 ) ) );
	expect( 7 === count( native_items( $legacy ) ), 'An existing stored numeric limit still applies.' );
	$raw['selected_ids'] = implode( ',', $eligible );
	$all                 = sanitize_settings(
		array_merge(
			$raw,
			array(
				'picked_limit_mode' => 'all',
				'limit'             => '6',
			)
		)
	);
	expect( 55 === substr_count( render_settings( 0, $all ), '<li class="tadl-views__item">' ), 'Rendering all picks must pass fifty and ignore a hidden ordinary limit.' );
	$capped = sanitize_settings(
		array_merge(
			$raw,
			array(
				'picked_limit_mode' => 'limit',
				'limit'             => '53',
			)
		)
	);
	expect( 53 === count( native_items( $capped ) ), 'Explicit picked limits greater than fifty should work.' );
	expect(
		is_wp_error(
			sanitize_settings(
				array_merge(
					$raw,
					array(
						'picked_limit_mode' => 'limit',
						'limit'             => '0',
					)
				)
			)
		),
		'An invalid explicit cap cannot remove the limit.'
	);
	expect(
		6 === defaults()['limit'] && 50 === sanitize_settings(
			array(
				'source' => 'wordpress',
				'limit'  => '55',
			)
		)['limit'],
		'Ordinary automated selections keep their default and maximum.'
	);
	echo "Ordered selection, arranging current matches, explicit limits, public title lookup, and additional field filters passed.\n";
} finally {
	foreach ( $posts as $id ) {
		wp_delete_post( $id, true );
	}
}
