<?php
/**
 * Select one upcoming Events Calendar occurrence per event post.
 *
 * @package WP_Views
 */

namespace TADL\Views;

use TEC\Events\Custom_Tables\V1\Tables\Occurrences;
use TEC\Events_Pro\Custom_Tables\V1\Events\Provisional\ID_Generator;
use TEC\Events_Pro\Custom_Tables\V1\Models\Provisional_Post;

defined( 'ABSPATH' ) || exit;

function upcoming_event_posts( $args ) {
	$columns = array( '_EventStartDate' => 'start_date', '_EventEndDate' => 'end_date' );
	$filter  = $args['meta_query']['tadl_filter'];
	$column  = $columns[ $filter['key'] ] ?? '';
	if ( '' === $column || ! has_filter( 'tec_events_custom_tables_v1_occurrence_select_fields' )
		|| ! class_exists( Occurrences::class ) || ! class_exists( ID_Generator::class ) || ! class_exists( Provisional_Post::class ) ) {
		return ( new \WP_Query( $args ) )->posts;
	}

	// Keep the WordPress meta join for events without recurring occurrence data.
	$args['meta_query']['tadl_filter'] = array( 'key' => $filter['key'], 'compare' => 'EXISTS' );
	$query                            = new \WP_Query();
	$add_occurrence                   = static function ( $clauses, $running_query ) use ( $query, $columns, $column, $filter ) {
		if ( $running_query !== $query ) {
			return $clauses;
		}
		global $wpdb;
		$table         = Occurrences::table_name( true );
		$meta          = $query->meta_query->get_clauses();
		$date_alias    = $meta['tadl_filter']['alias'];
		$cutoff        = $filter['value'];
		$occurrence_at = 10 === strlen( $cutoff ) ? $cutoff . ' 00:00:00' : $cutoff;

		// Pick the earliest matching row before the post limit is applied. If every
		// occurrence has passed, pick an old row so the date filter rejects the post.
		$clauses['join'] .= $wpdb->prepare(
			" LEFT JOIN %i AS tadl_occurrence ON tadl_occurrence.occurrence_id = (
				SELECT candidate.occurrence_id FROM %i AS candidate
				WHERE candidate.post_id = {$wpdb->posts}.ID AND candidate.has_recurrence = 1
				ORDER BY (candidate.%i >= %s) DESC, candidate.start_date, candidate.occurrence_id
				LIMIT 1
			)",
			$table,
			$table,
			$column,
			$occurrence_at
		);
		$clauses['where'] .= $wpdb->prepare( ' AND COALESCE(tadl_occurrence.%i, %i.meta_value) >= %s', $column, $date_alias, $cutoff );
		$clauses['fields'] .= ', tadl_occurrence.occurrence_id AS tadl_views_occurrence_id';

		$event_sort_values = array();
		foreach ( $meta as $clause ) {
			if ( isset( $columns[ $clause['key'] ] ) ) {
				$meta_value = $clause['alias'] . '.meta_value';
				$event_sort_values[ $meta_value ] = 'COALESCE(tadl_occurrence.' . $columns[ $clause['key'] ] . ', ' . $meta_value . ')';
			}
		}
		$clauses['orderby'] = strtr( $clauses['orderby'], $event_sort_values );
		return $clauses;
	};
	add_filter( 'posts_clauses', $add_occurrence, 10, 2 );
	try {
		return $query->query( $args );
	} finally {
		remove_filter( 'posts_clauses', $add_occurrence, 10 );
	}
}

function event_occurrence( $post ) {
	if ( empty( $post->tadl_views_occurrence_id ) ) {
		return null;
	}
	$id = tribe( ID_Generator::class )->provide_id( (int) $post->tadl_views_occurrence_id );
	if ( ! $id ) {
		return null;
	}
	// Prime TEC's occurrence data before WordPress attempts its own post lookup.
	tribe( Provisional_Post::class )->hydrate_caches( array( $id ) );
	return get_post( $id );
}
