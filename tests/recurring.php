<?php
/**
 * Check recurring Events Calendar Pro results on a disposable WordPress site.
 * Run: php tests/recurring.php /path/to/wordpress/wp-load.php
 *
 * @package WP_Views
 */

namespace TADL\Views\Tests;

use TEC\Events\Custom_Tables\V1\WP_Query\Custom_Tables_Query;
use function TADL\Views\defaults;
use function TADL\Views\native_items;
use function TADL\Views\render_settings;

if ( 'cli' !== PHP_SAPI || empty( $argv[1] ) ) {
	exit( 1 );
}
require $argv[1];

function expect( $condition, $message ) {
	if ( ! $condition ) {
		throw new \RuntimeException( $message );
	}
}

expect( function_exists( 'TADL\\Views\\native_items' ), 'Activate TADL Views on the disposable site.' );
expect( is_callable( array( Custom_Tables_Query::class, 'recurring_occurrences_supported' ) ) && Custom_Tables_Query::recurring_occurrences_supported(), 'Activate Events Calendar Pro with recurring occurrence support.' );

$prefix    = 'tadl-views-recurring-' . bin2hex( random_bytes( 4 ) );
$post_ids  = array();
$term_ids  = array();
$series_id = 0;
$today     = current_datetime()->setTime( 0, 0 );
$tomorrow  = $today->modify( '+1 day' );

try {
	$category = wp_insert_term( $prefix, 'tribe_events_cat' );
	expect( ! is_wp_error( $category ), 'Could not create the featured category.' );
	$term_ids[] = (int) $category['term_id'];
	$child      = wp_insert_term( $prefix . '-child', 'tribe_events_cat', array( 'parent' => $term_ids[0] ) );
	expect( ! is_wp_error( $child ), 'Could not create the child category.' );
	$term_ids[] = (int) $child['term_id'];

	$fixtures = array(
		'recurring'  => array( $today->modify( '-1 day' ), 7, $term_ids[0] ),
		'one-off'    => array( $tomorrow->setTime( 12, 0 ), 0, $term_ids[0] ),
		'child-only' => array( $today->modify( '-1 day' ), 7, $term_ids[1] ),
		'finished'   => array( $today->modify( '-5 days' ), 2, $term_ids[0] ),
	);
	foreach ( $fixtures as $name => list( $start, $count, $term ) ) {
		$args = array(
			'title'      => $prefix . ' ' . $name,
			'status'     => 'publish',
			'start_date' => $start->format( 'Y-m-d H:i:s' ),
			'end_date'   => $start->modify( '+1 hour' )->format( 'Y-m-d H:i:s' ),
			'timezone'   => wp_timezone_string(),
		);
		if ( $count ) {
			$args['recurrence'] = 'RRULE:FREQ=DAILY;COUNT=' . $count;
		}
		if ( $series_id ) {
			$args['series'] = $series_id;
		}
		$event = tribe_events()->set_args( $args )->create();
		expect( $event instanceof \WP_Post, 'Could not create ' . $name . '.' );
		$post_ids[ $name ] = $event->ID;
		expect( ! is_wp_error( wp_set_object_terms( $event->ID, $term, 'tribe_events_cat' ) ), 'Could not categorize ' . $name . '.' );
		if ( 'recurring' === $name ) {
			$series = tec_event_series( $event->ID );
			expect( $series instanceof \WP_Post, 'The recurring fixture must belong to a Series.' );
			$series_id = $series->ID;
		}
	}
	expect( tribe_is_recurring_event( $post_ids['recurring'] ), 'The recurring fixture must have generated occurrences.' );
	expect( $series_id === ( tec_event_series( $post_ids['one-off'] )->ID ?? 0 ), 'The single event fixture must be in the same Series.' );

	$settings = defaults(
		array(
			'post_type'     => 'tribe_events',
			'taxonomy'      => 'tribe_events_cat',
			'term_slug'     => $prefix,
			'meta_key'      => '_EventStartDate',
			'meta_compare'  => 'today',
			'sort_meta_key' => '_EventStartDate',
			'orderby'       => 'meta_text',
			'order'         => 'ASC',
			'limit'         => 2,
			'fields'        => array(
				array( 'key' => 'title' ),
				array( 'key' => 'meta:_EventStartDate', 'format' => 'custom', 'date_time_format' => 'Y-m-d H:i' ),
				array( 'key' => 'meta:_EventEndDate', 'format' => 'custom', 'date_time_format' => 'Y-m-d H:i' ),
			),
		)
	);
	$expected = array( $prefix . ' recurring', $prefix . ' one-off' );
	$items    = native_items( $settings );
	expect( is_array( $items ) && $expected === wp_list_pluck( $items, 'title' ), 'Expected the first qualifying occurrence to sort before the one-off, with one card per event post and exact-category matching.' );
	expect( str_contains( $items[0]['url'], '/' . $today->format( 'Y-m-d' ) . '/' ), 'Today or later should link to today’s occurrence.' );

	$settings['meta_compare'] = 'now';
	$items                    = native_items( $settings );
	expect( $expected === wp_list_pluck( $items, 'title' ), 'Expected Now or later to fill the same two card slots.' );
	expect( str_contains( $items[0]['url'], '/' . $tomorrow->format( 'Y-m-d' ) . '/' ), 'Now or later should link to tomorrow’s occurrence.' );
	$html = render_settings( 0, $settings );
	foreach ( array( esc_url( $items[0]['url'] ), $tomorrow->format( 'Y-m-d H:i' ), $tomorrow->modify( '+1 hour' )->format( 'Y-m-d H:i' ) ) as $value ) {
		expect( is_string( $html ) && str_contains( $html, $value ), 'The card must show the occurrence link and matching start and end times.' );
	}

	$settings['meta_key'] = '_EventEndDate';
	$settings['order']    = 'DESC';
	$items               = native_items( $settings );
	expect( array_reverse( $expected ) === wp_list_pluck( $items, 'title' ), 'End-date filtering should still sort by the qualifying occurrence’s start date.' );

	$settings['selection']    = 'picked';
	$settings['selected_ids'] = implode( ',', array( $post_ids['one-off'], $post_ids['finished'], $post_ids['recurring'] ) );
	$items                    = native_items( $settings );
	expect( array_reverse( $expected ) === wp_list_pluck( $items, 'title' ), 'Picked event IDs should retain their order and skip ineligible events.' );

	echo "Recurring event view checks passed.\n";
} finally {
	foreach ( $post_ids as $post_id ) {
		wp_delete_post( $post_id, true );
	}
	if ( $series_id ) {
		wp_delete_post( $series_id, true );
	}
	foreach ( array_reverse( $term_ids ) as $term_id ) {
		wp_delete_term( $term_id, 'tribe_events_cat' );
	}
}
