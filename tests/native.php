<?php
/**
 * Check native content queries against a disposable WordPress installation.
 *
 * Install and activate the candidate TADL Views ZIP first. If The Events Calendar
 * is active this exercises its event API and query hooks too.
 * Run: php tests/native.php /path/to/wordpress/wp-load.php
 *
 * @package WP_Views
 */

namespace TADL\Views\Tests;

if ( 'cli' !== PHP_SAPI || empty( $argv[1] ) ) {
	exit( 1 );
}
require $argv[1];
require_once ABSPATH . 'wp-admin/includes/user.php';

use function TADL\Views\defaults;
use function TADL\Views\display_field_value;
use function TADL\Views\native_items;
use function TADL\Views\public_fields;
use function TADL\Views\suggest_terms;

function expect( $condition, $message ) {
	if ( ! $condition ) {
		throw new \RuntimeException( $message );
	}
}

function term_suggestion_response( $request ) {
	$previous_get     = $_GET;
	$previous_request = $_REQUEST;
	$_GET             = $request;
	$_REQUEST         = $request;
	$ajax_die_handler  = static function () {
		return '__return_null';
	};
	add_filter( 'wp_doing_ajax', '__return_true' );
	add_filter( 'wp_die_ajax_handler', $ajax_die_handler );
	ob_start();
	try {
		suggest_terms();
		return json_decode( ob_get_contents(), true, 512, JSON_THROW_ON_ERROR );
	} finally {
		ob_end_clean();
		remove_filter( 'wp_die_ajax_handler', $ajax_die_handler );
		remove_filter( 'wp_doing_ajax', '__return_true' );
		$_GET     = $previous_get;
		$_REQUEST = $previous_request;
	}
}

expect( function_exists( 'TADL\\Views\\native_items' ), 'Activate the TADL Views ZIP on the test installation.' );
require_once WP_PLUGIN_DIR . '/tadl-views/includes/editor.php';
$prefix   = 'wpviews-' . bin2hex( random_bytes( 4 ) );
$post_ids = array();
$term_ids = array();
$editor   = 0;

if ( ! post_type_exists( 'tribe_events' ) ) {
	register_post_type(
		'tribe_events',
		array(
			'public'       => true,
			'show_in_rest' => true,
			'supports'     => array( 'title', 'custom-fields' ),
		)
	);
}
if ( ! taxonomy_exists( 'tribe_events_cat' ) ) {
	register_taxonomy(
		'tribe_events_cat',
		'tribe_events',
		array(
			'public'       => true,
			'hierarchical' => true,
		)
	);
}
$has_tec = function_exists( 'tribe_events' );
try {
	$parent = wp_insert_term( $prefix . ' Arts &amp; Crafts &mdash; Children&#039;s Events', 'tribe_events_cat', array( 'slug' => $prefix ) );
	expect( ! is_wp_error( $parent ), 'Could not create the fixture category.' );
	$term_ids[] = $parent['term_id'];
	$child      = wp_insert_term( $prefix . '-child', 'tribe_events_cat', array( 'parent' => $parent['term_id'] ) );
	expect( ! is_wp_error( $child ), 'Could not create the child category.' );
	$term_ids[] = $child['term_id'];

	$now    = current_datetime();
	$labels = array( 'later', 'today', 'yesterday', 'soon', 'child', 'protected', 'draft', 'private', 'fourth' );
	$dates  = array( '+3 days', 'today midnight', 'yesterday 23:59:59', '+1 day', '+1 day', '+1 day', '+1 day', '+1 day', '+4 days' );
	foreach ( $labels as $index => $label ) {
		$title  = $prefix . ' ' . $label;
		$date   = $now->modify( $dates[ $index ] );
		$status = in_array( $label, array( 'private', 'draft' ), true ) ? $label : 'publish';
		if ( $has_tec ) {
			$event = tribe_events()->set_args(
				array(
					'title'      => $title,
					'status'     => $status,
					'start_date' => $date->format( 'Y-m-d H:i:s' ),
					'end_date'   => $date->modify( '+1 hour' )->format( 'Y-m-d H:i:s' ),
					'timezone'   => wp_timezone_string(),
					'all_day'    => 'fourth' === $label,
				)
			)->create();
			expect( $event instanceof \WP_Post, 'The Events Calendar could not create a fixture event.' );
			$id = $event->ID;
		} else {
			$id = wp_insert_post(
				array(
					'post_type'   => 'tribe_events',
					'post_title'  => $title,
					'post_status' => $status,
				),
				true
			);
			expect( ! is_wp_error( $id ), 'Could not create a fixture event.' );
			update_post_meta( $id, '_EventStartDate', $date->format( 'Y-m-d H:i:s' ) );
		}
		$post_ids[] = $id;
		if ( 'protected' === $label ) {
			wp_update_post(
				array(
					'ID'            => $id,
					'post_password' => $prefix,
				)
			);
		}
		wp_set_object_terms( $id, (int) ( 'child' === $label ? $child['term_id'] : $parent['term_id'] ), 'tribe_events_cat' );
	}

	$settings = array_merge(
		defaults(),
		array(
			'post_type'        => 'tribe_events',
			'taxonomy'         => 'tribe_events_cat',
			'term_slug'        => $prefix,
			'meta_key'         => '_EventStartDate',
			'meta_compare'     => 'today',
			'orderby'          => 'meta_text',
			'sort_meta_key'    => '_EventStartDate',
			'order'            => 'ASC',
			'display_meta_key' => '_EventStartDate',
			'limit'            => 3,
		)
	);
	$rows     = native_items( $settings );
	expect( ! is_wp_error( $rows ), 'The Featured Events query returned an error.' );
	$expected = array( $prefix . ' today', $prefix . ' soon', $prefix . ' later' );
	expect( wp_list_pluck( $rows, 'title' ) === $expected, 'Expected the first three public exact-category events starting today, in date order.' );
	expect( '' !== $rows[0]['field_value'] && __( 'Event start date', 'wp-views' ) === $rows[0]['field_label'], 'Expected a public event start date.' );
	$weekday = array_merge( $settings, array( 'field_format' => 'weekday' ) );
	$event   = get_post( $post_ids[0] );
	$start   = $now->modify( '+3 days' )->getTimestamp();
	expect( wp_date( 'l, M jS, g:ia', $start ) === display_field_value( $event, '_EventStartDate', $weekday ), 'Expected a localized weekday, ordinal day and compact time.' );
	if ( $has_tec ) {
		$all_day = get_post( end( $post_ids ) );
		expect( tribe_event_is_all_day( $all_day->ID ), 'Expected an all-day fixture.' );
		expect( tribe_get_end_date( $all_day->ID, false, 'l, M jS' ) === display_field_value( $all_day, '_EventEndDate', $weekday ), 'An all-day event should use only the end date.' );
	}
	$rows = native_items( array_merge( $settings, array( 'meta_compare' => 'now' ) ) );
	expect( $prefix . ' soon' === $rows[0]['title'], 'Expected Now or later to skip the earlier event today.' );

	$audience = $prefix . '-audience';
	$rank     = $prefix . '-rank';
	if ( $has_tec ) {
		// TEC controls its own REST exposure. The site explicitly makes these fixture fields public.
		add_filter(
			'tadl_views_public_meta_keys',
			static function ( $keys, $post_type ) use ( $audience, $rank ) {
				return 'tribe_events' === $post_type ? array_merge( $keys, array( $audience, $rank ) ) : $keys;
			},
			10,
			2
		);
	}
	foreach ( array(
		$audience => 'string',
		$rank     => 'integer',
	) as $key => $type ) {
		register_post_meta(
			'tribe_events',
			$key,
			array(
				'type'         => $type,
				'show_in_rest' => true,
				'single'       => true,
			)
		);
	}
	foreach ( array( 2, 10, 1 ) as $index => $value ) {
		update_post_meta( $post_ids[ $index ], $rank, $value );
		update_post_meta( $post_ids[ $index ], $audience, 'family' );
	}
	$custom = array_merge(
		$settings,
		array(
			'meta_key'         => $audience,
			'meta_value'       => 'family',
			'meta_compare'     => 'equals',
			'orderby'          => 'meta_number',
			'sort_meta_key'    => $rank,
			'display_meta_key' => $rank,
		)
	);
	$rows   = native_items( $custom );
	expect( wp_list_pluck( $rows, 'field_value' ) === array( '1', '2', '10' ), 'Expected an equality filter, numeric ordering, and a scalar field value.' );
	$date_key = $prefix . '-date';
	$formats  = array_merge(
		$settings,
		array(
			'field_format'     => 'custom',
			'date_time_format' => 'Y-m-d H:i',
			'date_only_format' => 'd/m/Y',
		)
	);
	// Offset-bearing dates are instants, while bare dates use the site's calendar day.
	update_post_meta( $event->ID, $date_key, '2026-12-01T10:30:00-05:00' );
	expect( wp_date( 'Y-m-d H:i', strtotime( '2026-12-01T15:30:00Z' ) ) === display_field_value( $event, $date_key, $formats ), 'Expected a custom format in the site time zone.' );
	update_post_meta( $event->ID, $date_key, '2026-12-01' );
	expect( '01/12/2026' === display_field_value( $event, $date_key, $formats ), 'A date-only field should use the custom date-only pattern.' );
	foreach ( array( 'next Tuesday', '2026-02-30', '0' ) as $invalid_date ) {
		update_post_meta( $event->ID, $date_key, $invalid_date );
		expect( display_field_value( $event, $date_key, $formats ) === $invalid_date, 'Invalid dates and plain text should be preserved.' );
	}

	$view_id = wp_insert_post(
		array(
			'post_type'   => \TADL\Views\POST_TYPE,
			'post_title'  => $prefix,
			'post_status' => 'draft',
		),
		true
	);
	expect( ! is_wp_error( $view_id ), 'Could not create a test view.' );
	$post_ids[] = $view_id;
	update_post_meta( $view_id, \TADL\Views\META_KEY, $custom );
	$shortcode = sprintf( '[tadl_view id="%d"]', $view_id );
	expect( '' === do_shortcode( $shortcode ), 'Draft views must stay hidden.' );
	wp_update_post(
		array(
			'ID'          => $view_id,
			'post_status' => 'publish',
		)
	);
	expect( str_contains( do_shortcode( $shortcode ), $prefix . ' yesterday' ), 'A published view should embed its results.' );
	$legacy = $settings;
	unset( $legacy['show_field_label'], $legacy['field_format'], $legacy['date_time_format'], $legacy['date_only_format'] );
	update_post_meta( $view_id, \TADL\Views\META_KEY, $legacy );
	$label = __( 'Event start date', 'wp-views' ) . ': ';
	expect( str_contains( do_shortcode( $shortcode ), $label ), 'An existing view must retain its field label.' );
	update_post_meta( $view_id, \TADL\Views\META_KEY, array_merge( $weekday, array( 'show_field_label' => false ) ) );
	$public = do_shortcode( $shortcode );
	expect( ! str_contains( $public, $label ) && str_contains( $public, esc_html( wp_date( 'l, M jS, g:ia', $start ) ) ), 'The public view should show formatted dates without a label or colon.' );

	$all = public_fields( 'post' );
	expect( ! isset( $all['_EventStartDate'] ), 'The private key exception must be scoped to events.' );
	add_filter(
		'tadl_views_public_meta_keys',
		static function ( $keys ) {
			$keys[] = '_hidden_fixture';
			return $keys;
		}
	);
	expect( ! isset( public_fields( 'tribe_events' )['_hidden_fixture'] ), 'The public-fields hook must still exclude protected keys.' );
	expect( is_wp_error( native_items( array_merge( $settings, array( 'post_type' => 'absent_fixture' ) ) ) ), 'Missing sources must not broaden the query.' );
	expect( is_wp_error( native_items( array_merge( $settings, array( 'term_slug' => $prefix . '-missing' ) ) ) ), 'Missing terms must not broaden the query.' );
	expect( is_wp_error( native_items( array_merge( $settings, array( 'display_meta_key' => '_hidden_fixture' ) ) ) ), 'Private fields must never be displayed.' );

	$editor = wp_insert_user(
		array(
			'user_login' => $prefix,
			'user_pass'  => wp_generate_password( 32 ),
			'role'       => 'editor',
		)
	);
	expect( is_int( $editor ), 'Could not create the fixture editor.' );
	wp_set_current_user( $editor );
	$response = term_suggestion_response(
		array(
			'nonce'     => wp_create_nonce( 'tadl_views_terms' ),
			'post_type' => 'tribe_events',
			'taxonomy'  => 'tribe_events_cat',
			'search'    => $prefix,
		)
	);
	expect( true === $response['success'] && $prefix . " Arts & Crafts — Children's Events" === $response['data'][ $prefix ], 'Term suggestions should return plain labels keyed by their original slugs.' );
	expect( $prefix . '-child' === $response['data'][ $prefix . '-child' ], 'Plain term labels should be preserved.' );

	echo 'Native query and term suggestion checks passed' . ( $has_tec ? ' with The Events Calendar.' : ' with a registered event type.' ) . PHP_EOL;
} finally {
	if ( is_int( $editor ) && $editor > 0 ) {
		wp_set_current_user( 0 );
		wp_delete_user( $editor );
	}
	foreach ( $post_ids as $id ) {
		wp_delete_post( $id, true );
	}
	foreach ( array_reverse( $term_ids ) as $id ) {
		wp_delete_term( $id, 'tribe_events_cat' );
	}
}
