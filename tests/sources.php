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

$config = array(
	'kind'       => 'json',
	'url'        => 'https://example.org/api/public/' . wp_generate_uuid4(),
	'items_path' => 'data.records',
	'fields'     => array(
		'title'   => 'name',
		'url'     => 'links.0',
		'excerpt' => 'summary',
	),
);
$body   = '{"data":{"records":[{"name":"Science &amp; art","links":["https://example.org/programs"],"summary":"<p>All ages</p>"},{"name":"Second"},{"other":"No title"}]}}';
$rows   = \TADL\Views\json_items( $body, $config );
check( array_column( $rows, 'title' ) === array( 'Science & art', 'Second' ), 'Map nested JSON and skip rows missing a title.' );
check( 'All ages' === $rows[0]['excerpt'] && 'https://example.org/programs' === $rows[0]['url'], 'Map plain text and array indices.' );
check( '' === $rows[1]['url'], 'Optional fields can be absent.' );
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
$calls   = 0;
$respond = static function ( $pre, $args, $url ) use ( &$calls, $config, $body ) {
	if ( $config['url'] !== $url ) {
		return $pre;
	}
	++$calls;
	check( true === $args['reject_unsafe_urls'] && 0 === $args['redirection'], 'Use the safe WordPress transport and final endpoint.' );
	return array(
		'body'     => $body,
		'response' => array( 'code' => 200 ),
	);
};
add_filter( 'pre_http_request', $respond, 10, 3 );
try {
	check( \TADL\Views\remote_items( $config ) === $rows, 'Parse API response through the HTTP client.' );
	check( \TADL\Views\remote_items( $config ) === $rows && 1 === $calls, 'Reuse a previously fetched response.' );
} finally {
	remove_filter( 'pre_http_request', $respond, 10 );
	delete_transient( 'tadl_views_v1_' . md5( wp_json_encode( $config ) ) );
}
echo "JSON mapping, RSS and Atom, public endpoint validation, fetch and caching passed.\n";
