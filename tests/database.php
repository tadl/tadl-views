<?php
/**
 * Exercise the database adapter against a local WordPress database.
 * Run: php tests/database.php /path/to/wordpress/wp-load.php
 *
 * @package WP_Views
 */

namespace TADL\Views\Tests;

if ( 'cli' !== PHP_SAPI ) {
	exit;
}
if ( 2 !== $argc || ! is_file( $argv[1] ) ) {
	fwrite( STDERR, "Usage: php tests/database.php /path/to/wordpress/wp-load.php\n" );
	exit( 1 );
}
require $argv[1];

if ( ! function_exists( 'TADL\\Views\\database_items' ) ) {
	require dirname( __DIR__ ) . '/includes/database.php';
}
if ( ! function_exists( 'TADL\\Views\\normalize_item' ) ) {
	require dirname( __DIR__ ) . '/includes/sources.php';
}

function check( $condition, $message ) {
	if ( ! $condition ) {
		throw new \RuntimeException( $message );
	}
}

global $wpdb;
$table = 'tadl_views_test_' . bin2hex( random_bytes( 6 ) );
check(
	false !== $wpdb->query( $wpdb->prepare( 'CREATE TEMPORARY TABLE %i (caption VARCHAR(100), starts VARCHAR(24), description VARCHAR(100))', $table ) ),
	'Could not create a connection-local test table.'
);

add_filter(
	'tadl_views_database_sources',
	static function () use ( $table, $wpdb ) {
		$source = array(
			'label'          => 'Program directory',
			'table'          => $table,
			'columns'        => array(
				'title'     => 'caption',
				'date'      => 'starts',
				'image_alt' => 'description',
			),
			'display_fields' => array(
				'program' => array(
					'label'  => 'Program name',
					'column' => 'caption',
				),
			),
			'connection'     => $wpdb,
		);
		return array(
			'programs'   => $source,
			'no_title'   => array_merge( $source, array( 'columns' => array( 'date' => 'starts' ) ) ),
			'bad_table'  => array_merge( $source, array( 'table' => '' ) ),
			'bad_column' => array_merge( $source, array( 'columns' => array( 'title' => 'unknown field' ) ) ),
			'bad_extra'  => array_merge(
				$source,
				array(
					'display_fields' => array(
						'program' => array(
							'label'  => 'Program',
							'column' => 'caption AS other',
						),
					),
				)
			),
			'no_db'      => array_merge( $source, array( 'connection' => null ) ),
			'missing'    => array_merge( $source, array( 'table' => $table . '_missing' ) ),
		);
	}
);

check( array_keys( \TADL\Views\database_sources() ) === array( 'programs', 'missing' ), 'Only sources with valid tables and field mappings should be registered.' );
check( array() === \TADL\Views\database_items( 'programs', 4, 'title', 'ASC' ), 'Empty tables should return an empty list.' );
$programs = array(
	'Orchard' => '2026-03-01',
	'Cedar'   => '2026-04-01',
	'Beacon'  => '2026-04-01',
);
foreach ( $programs as $caption => $starts ) {
	$description = 'Beacon' === $caption ? 'Lighthouse on a headland' : '';
	check( false !== $wpdb->insert( $table, compact( 'caption', 'starts', 'description' ) ), 'Could not insert fixture.' );
}
$items = \TADL\Views\database_items( 'programs', 2, 'date', 'DESC' );
check( array_column( $items, 'title' ) === array( 'Beacon', 'Cedar' ), 'Date sort, title tie-break and limit should select two rows.' );
check( '2026-04-01' === $items[0]['date'] && '' === $items[0]['url'], 'Mapped dates and absent optional fields should normalize.' );
check( 'Lighthouse on a headland' === $items[0]['image_alt'] && '' === $items[1]['image_alt'], 'Mapped image descriptions should distinguish informative and decorative images.' );
check( array( 'program' => 'Beacon' ) === $items[0]['fields'], 'Map only explicitly configured display columns.' );
check( array( 'program' => 'Program name' ) === \TADL\Views\external_display_fields( 'db-programs' ), 'The view builder should offer the configured label.' );
check( is_wp_error( \TADL\Views\database_items( 'unknown', 3, 'title', 'ASC' ) ), 'An unregistered source should fail.' );
$error = \TADL\Views\database_items( 'missing', 3, 'title', 'ASC' );
check( is_wp_error( $error ) && false === strpos( $error->get_error_message(), $table ), 'Unavailable tables should return a generic error.' );
for ( $i = 0; $i < 50; ++$i ) {
	check( false !== $wpdb->insert( $table, array( 'caption' => 'Extra ' . $i ) ), 'Could not insert limit fixture.' );
}
check( 50 === count( \TADL\Views\database_items( 'programs', 1000, 'title', 'ASC' ) ), 'The database read should cap results at 50.' );
echo "Database source registration, selection, sorting, limits, empty states and errors passed.\n";
