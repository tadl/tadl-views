<?php
/**
 * Read public records from tables or SQL views registered by site code.
 *
 * @package WP_Views
 */

namespace TADL\Views;

defined( 'ABSPATH' ) || exit;

/**
 * Site code chooses public rows in the underlying table or SQL view and maps
 * the display fields. A source may supply its own read-only wpdb connection.
 */
function database_sources() {
	global $wpdb;

	$definitions = apply_filters( 'tadl_views_database_sources', array() );
	$sources     = array();
	if ( ! is_array( $definitions ) ) {
		return $sources;
	}

	foreach ( $definitions as $key => $source ) {
		if ( ! is_string( $key ) || '' === $key || sanitize_key( $key ) !== $key || ! is_array( $source ) ) {
			continue;
		}
		$label      = $source['label'] ?? '';
		$table      = $source['table'] ?? '';
		$columns    = $source['columns'] ?? array();
		$connection = array_key_exists( 'connection', $source ) ? $source['connection'] : $wpdb;
		if ( ! is_string( $label ) || '' === trim( $label ) || ! database_identifier( $table )
			|| ! is_array( $columns ) || ! isset( $columns['title'] ) || ! ( $connection instanceof \wpdb ) ) {
			continue;
		}
		foreach ( $columns as $field => $column ) {
			if ( ! in_array( $field, array( 'title', 'url', 'excerpt', 'date', 'image' ), true ) || ! database_identifier( $column ) ) {
				continue 2;
			}
		}
		$sources[ $key ] = compact( 'label', 'table', 'columns', 'connection' );
	}
	return $sources;
}

function database_identifier( $name ) {
	return is_string( $name ) && preg_match( '/^[a-zA-Z_][a-zA-Z0-9_]{0,63}$/D', $name );
}

/**
 * Return at most 50 items, sorted by a mapped column. SQL fragments are fixed
 * here; every identifier is passed separately through wpdb's %i placeholder.
 */
function database_items( $key, $limit, $orderby, $order ) {
	$sources = database_sources();
	if ( ! is_string( $key ) || ! isset( $sources[ $key ] ) ) {
		return new \WP_Error( 'tadl_views_missing_source', __( 'The database source is unavailable.', 'wp-views' ) );
	}

	$source     = $sources[ $key ];
	$connection = $source['connection'];
	$columns    = $source['columns'];
	$fields     = array();
	$args       = array();
	foreach ( $columns as $alias => $column ) {
		$fields[] = '%i AS %i';
		$args[]   = $column;
		$args[]   = $alias;
	}

	$sort   = 'date' === $orderby && isset( $columns['date'] ) ? 'date' : 'title';
	$sql    = 'SELECT ' . implode( ', ', $fields ) . ' FROM %i ORDER BY %i';
	$sql   .= 'DESC' === strtoupper( $order ) ? ' DESC' : ' ASC';
	$args[] = $source['table'];
	$args[] = $columns[ $sort ];
	if ( 'date' === $sort ) {
		$sql   .= ', %i ASC';
		$args[] = $columns['title'];
	}
	$sql   .= ' LIMIT %d';
	$args[] = max( 1, min( 50, (int) $limit ) );

	$previous = $connection->suppress_errors( true );
	try {
		$rows = $connection->get_results( $connection->prepare( $sql, $args ), ARRAY_A );
		if ( '' !== $connection->last_error || ! is_array( $rows ) ) {
			return new \WP_Error( 'tadl_views_database_read', __( 'The database source could not be read.', 'wp-views' ) );
		}
	} finally {
		$connection->suppress_errors( $previous );
	}

	$items = array();
	foreach ( $rows as $row ) {
		$item = normalize_item( $row );
		if ( '' !== $item['title'] ) {
			$items[] = $item;
		}
	}
	return $items;
}
