<?php
/**
 * Exercise public API and feed mapping using a local WordPress installation.
 * Run: php tests/sources.php /path/to/wordpress/wp-load.php
 *
 * @package WP_Views
 */

namespace TADL\Views\Tests;

if ( 'cli' !== PHP_SAPI ) {
	exit;
}
if ( 2 !== $argc || ! is_file( $argv[1] ) ) {
	fwrite( STDERR, "Usage: php tests/sources.php /path/to/wordpress/wp-load.php\n" );
	exit( 1 );
}
require $argv[1];

if ( ! function_exists( 'TADL\\Views\\json_items' ) ) {
	require dirname( __DIR__ ) . '/includes/sources.php';
}

function check( $condition, $message ) {
	if ( ! $condition ) {
		throw new \RuntimeException( $message );
	}
}

$config     = array(
	'kind'       => 'json',
	'url'        => 'https://example.org/api/public/' . wp_generate_uuid4(),
	'items_path' => 'data.records',
	'fields'     => array(
		'title'   => 'name',
		'url'     => 'links.0',
		'excerpt' => 'summary',
	),
);
$body       = '{"data":{"records":[{"name":"Science &amp; art","links":["https://example.org/programs"],"summary":"<p>All ages</p>","image":{"alt":"A leaf and a beaker"}},{"name":"Second","image":{"alt":""}},{"other":"No title"}]}}';
$extra_form = array(
	'kind'        => 'json',
	'url'         => $config['url'],
	'fields'      => array( 'title' => 'name' ),
	'extra_id'    => array( '', '', '' ),
	'extra_label' => array( 'Audience', 'Provider', '' ),
	'extra_path'  => array( 'summary', 'links.0', '' ),
);
$parsed     = \TADL\Views\parse_source_form( $extra_form );
check( ! is_wp_error( $parsed ) && 2 === count( $parsed['display_fields'] ), 'Parse labeled JSON fields, skipping empty editor rows.' );
$keys             = array_keys( $parsed['display_fields'] );
$rows_with_fields = \TADL\Views\json_items( $body, $config + array( 'display_fields' => $parsed['display_fields'] ) );
check( array( 'All ages', 'https://example.org/programs' ) === array_values( $rows_with_fields[0]['fields'] ), 'Normalize only the two approved paths for display.' );
check( array( '', '' ) === array_values( $rows_with_fields[1]['fields'] ), 'Missing scalar values stay empty.' );
$extra_form['extra_id']       = array_merge( $keys, array( '' ) );
$extra_form['extra_label'][0] = 'Who can attend';
check( array_keys( \TADL\Views\parse_source_form( $extra_form )['display_fields'] ) === $keys, 'Renaming a source field preserves its saved views.' );
$extra_form['extra_path'][0] = 'broken path';
check( is_wp_error( \TADL\Views\parse_source_form( $extra_form ) ), 'Reject invalid display paths.' );
$id = wp_insert_post(
	array(
		'post_title'  => 'Mapped JSON fixture',
		'post_type'   => 'tadl_view_source',
		'post_status' => 'publish',
	)
);
try {
	update_post_meta( $id, '_tadl_view_source', $parsed );
	check( array( 'title' ) === \TADL\Views\external_mapped_fields( 'remote-' . $id ), 'Offer only standard fields mapped for the source.' );
	check( array( 'Audience', 'Provider' ) === array_values( \TADL\Views\external_display_fields( 'remote-' . $id ) ), 'Offer each named public display field in the editor.' );
	check( ! isset( \TADL\Views\card_field_catalog( 'remote-' . $id, '' )['body'] ), 'The Body field should only be available for native WordPress content.' );
} finally {
	wp_delete_post( $id, true );
}
$rows = \TADL\Views\json_items( $body, $config );
check( array_column( $rows, 'title' ) === array( 'Science & art', 'Second' ), 'Map nested JSON and skip rows missing a title.' );
check( 'All ages' === $rows[0]['excerpt'] && 'https://example.org/programs' === $rows[0]['url'], 'Map plain text and array indices.' );
check( '' === $rows[1]['url'], 'Optional fields can be absent.' );
check( null === $rows[0]['image_alt'], 'Keep image descriptions unset for legacy mappings.' );
$config['fields']['image_alt'] = 'image.alt';
$rows = \TADL\Views\json_items( $body, $config );
check( 'A leaf and a beaker' === $rows[0]['image_alt'] && '' === $rows[1]['image_alt'], 'Keep both authored and explicitly empty alternatives mapped from JSON.' );
check( array() === \TADL\Views\json_items( '{"data":{"records":[]}}', $config ), 'An empty array is a valid source.' );
foreach ( array( '{}', '{', '{"data":{"records":{}}}', '{"data":{"records":[{"bad":"mapping"}]}}' ) as $invalid ) {
	check( is_wp_error( \TADL\Views\json_items( $invalid, $config ) ), 'Invalid lists and missing required mappings should be reported.' );
}
$many = wp_json_encode( array_fill( 0, 300, array( 'name' => 'Sample' ) ) );
check( 250 === count( \TADL\Views\json_items( $many, array_merge( $config, array( 'items_path' => '' ) ) ) ), 'Only examine the first 250 records.' );

$rss  = '<rss version="2.0"><channel><item><title>Rocks</title><link>https://example.org/rocks</link><description><![CDATA[<p>Geology</p>]]></description><pubDate>Mon, 9 Mar 2026 12:00:00 GMT</pubDate><enclosure type="image/png" url="https://example.org/rocks.png"/></item></channel></rss>';
$item = \TADL\Views\feed_items( $rss )[0];
check( 'Rocks' === $item['title'] && 'Geology' === $item['excerpt'] && 'https://example.org/rocks.png' === $item['image'], 'Read RSS text and image enclosures.' );
$atom = '<a:feed xmlns:a="http://www.w3.org/2005/Atom"><a:entry><a:title>Story time</a:title><a:link rel="self" href="https://example.org/self"/><a:link href="https://example.org/story"/><a:updated>2026-03-09T12:00:00Z</a:updated><a:summary>Read together</a:summary></a:entry></a:feed>';
$item = \TADL\Views\feed_items( $atom )[0];
check( 'https://example.org/story' === $item['url'] && '2026-03-09T12:00:00Z' === $item['date'] && 'Read together' === $item['excerpt'], 'Read Atom entries, alternate links and date fallback.' );
check( is_wp_error( \TADL\Views\feed_items( '<html/>' ) ), 'Report unsupported feed formats.' );
check( '' === \TADL\Views\valid_endpoint( 'http://example.org/api' ) && '' === \TADL\Views\valid_endpoint( 'https://user@example.org/api' ), 'Only public HTTPS endpoint URLs can be configured.' );

// Exercise WordPress HTTP and transient integration with a deterministic response.
$id     = wp_insert_post( array( 'post_title' => 'Refresh fixture', 'post_type' => 'tadl_view_source', 'post_status' => 'publish' ) );
update_post_meta( $id, '_tadl_view_source', $config );
$key    = 'tadl_views_data_' . $id;
$hook   = \TADL\Views\REFRESH_HOOK;
$calls  = 0;
$failed = false;
$respond = static function ( $pre, $args, $url ) use ( &$calls, &$failed, $config, &$body, $id ) {
	if ( $config['url'] !== $url ) {
		return $pre;
	}
	++$calls;
	if ( 1 === $calls ) {
		check( is_wp_error( \TADL\Views\remote_items( $id, $config ) ) && 1 === $calls, 'A concurrent cold reader cannot start another fetch.' );
	}
	if ( $failed ) {
		return new \WP_Error( 'timeout', 'Synthetic timeout.' );
	}
	check( true === $args['reject_unsafe_urls'] && 0 === $args['redirection'], 'Use the safe WordPress transport and final endpoint.' );
	return array(
		'body'     => $body,
		'response' => array( 'code' => 200 ),
	);
};
add_filter( 'pre_http_request', $respond, 10, 3 );
try {
	check( \TADL\Views\remote_items( $id, $config ) === $rows, 'Parse API response through the HTTP client.' );
	check( \TADL\Views\remote_items( $id, $config ) === $rows && 1 === $calls, 'Reuse a previously fetched response.' );
	$cached = get_transient( $key );
	$cached['refresh'] = time() - 1;
	set_transient( $key, $cached, HOUR_IN_SECONDS );
	$failed = true;
	check( \TADL\Views\remote_items( $id, $config ) === $rows && \TADL\Views\remote_items( $id, $config ) === $rows && 1 === $calls, 'Stale reads must not wait for the network.' );
	check( 1 === wp_clear_scheduled_hook( $hook, array( $id ) ), 'Only one background refresh should be pending.' );
	do_action( $hook, $id );
	$retry = get_transient( $key );
	check( 2 === $calls && $retry['items'] === $rows && $retry['expires'] === $cached['expires'], 'Keep good data on failure without extending the stale window.' );
	do_action( $hook, $id );
	check( 2 === $calls, 'Respect the retry delay.' );
	$failed = false;
	$body   = '{"data":{"records":[{"name":"Recovered"}]}}';
	check( 'Recovered' === \TADL\Views\refresh_source( $id, true )[0]['title'] && 3 === $calls, 'Manual refresh recovers immediately.' );
	$cached['expires'] = time() - 1;
	set_transient( $key, $cached, MINUTE_IN_SECONDS );
	$failed = true;
	check( is_wp_error( \TADL\Views\remote_items( $id, $config ) ) && 4 === $calls, 'Do not extend expired results after failure.' );
	update_post_meta( $id, '_tadl_view_source', $parsed );
	check( false === get_transient( $key ), 'Changing source mappings invalidates data.' );
	wp_schedule_single_event( time(), $hook, array( $id ) );
	wp_update_post( array( 'ID' => $id, 'post_status' => 'draft' ) );
	do_action( $hook, $id );
	check( ! wp_next_scheduled( $hook, array( $id ) ) && 4 === $calls, 'Unpublishing cancels work and a delayed job cannot request the old source.' );
} finally {
	remove_filter( 'pre_http_request', $respond, 10 );
	wp_delete_post( $id, true );
	delete_transient( $key );
}
echo "JSON mapping, RSS and Atom, public endpoint validation, fetch and caching passed.\n";
