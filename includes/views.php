<?php
/**
 * Saved views and their public shortcode.
 *
 * @package WP_Views
 */

namespace TADL\Views;

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/card-render.php';
require_once __DIR__ . '/event-occurrences.php';

const POST_TYPE = 'tadl_view';
const META_KEY  = '_tadl_view_settings';
const WP_SOURCE = 'wordpress';

function register( $plugin_file, $version ) {
	add_action( 'init', __NAMESPACE__ . '\\register_post_type' );
	add_shortcode( 'tadl_view', __NAMESPACE__ . '\\shortcode' );

	$assets = plugins_url( 'assets/', $plugin_file );
	add_action(
		'wp_enqueue_scripts',
		static function () use ( $assets, $version ) {
			wp_enqueue_style( 'tadl-views', $assets . 'views.css', array(), $version );
		}
	);
	if ( is_admin() ) {
		require_once __DIR__ . '/editor.php';
		register_editor( $assets, $version );
	}
}

function register_post_type() {
	\register_post_type(
		POST_TYPE,
		array(
			'labels'           => array(
				'name'          => __( 'Views', 'wp-views' ),
				'singular_name' => __( 'View', 'wp-views' ),
				'add_new'       => __( 'Add New View', 'wp-views' ),
				'add_new_item'  => __( 'Add New View', 'wp-views' ),
				'edit_item'     => __( 'Edit View', 'wp-views' ),
				'search_items'  => __( 'Search Views', 'wp-views' ),
				'not_found'     => __( 'No views found.', 'wp-views' ),
			),
			'public'           => false,
			'show_ui'          => true,
			'menu_icon'        => 'dashicons-screenoptions',
			'supports'         => array( 'title' ),
			'capability_type'  => 'page',
			'map_meta_cap'     => true,
			'delete_with_user' => false,
			'rewrite'          => false,
		)
	);
}

function defaults( $saved = array() ) {
	$defaults = array(
		'source'           => WP_SOURCE,
		'post_type'        => 'post',
		'selection'        => 'all',
		'selected_ids'     => '',
		'taxonomy'         => '',
		'term_slug'        => '',
		'meta_key'         => '',
		'meta_compare'     => 'equals',
		'meta_value'       => '',
		'sort_meta_key'    => '',
		'display_meta_key' => '',
		'show_field_label' => true,
		'field_format'     => 'auto',
		'date_time_format' => 'l, M jS, g:ia',
		'date_only_format' => '',
		'orderby'          => 'date',
		'order'            => 'DESC',
		'limit'            => 'picked' === ( $saved['selection'] ?? '' ) ? 0 : 6,
		'layout'           => 'list',
		'grid_columns'     => 3,
		'show_title'       => true,
		'show_image'       => false,
		'image_format'     => 'crop',
		'content_image'    => false,
		'show_excerpt'     => false,
	);
	return array_merge( $defaults, $saved );
}

function grid_columns( $value ) {
	return filter_var(
		$value,
		FILTER_VALIDATE_INT,
		array(
			'options' => array(
				'min_range' => 1,
				'max_range' => 6,
				'default'   => 3,
			),
		)
	);
}

function content_types() {
	$types = array_filter( get_post_types( array( 'public' => true ), 'objects' ), 'is_post_type_viewable' );
	unset( $types['attachment'], $types[ POST_TYPE ] );
	return $types;
}

function taxonomies( $post_type ) {
	return array_filter(
		get_object_taxonomies( $post_type, 'objects' ),
		static function ( $taxonomy ) {
			return $taxonomy->public && is_taxonomy_viewable( $taxonomy );
		}
	);
}

/** These two event fields back public dates displayed by The Events Calendar. */
function event_date_fields() {
	return array(
		'_EventStartDate' => __( 'Event start date', 'wp-views' ),
		'_EventEndDate'   => __( 'Event end date', 'wp-views' ),
	);
}

/** Scalar REST-visible fields, explicit site choices, and the public TEC event dates. */
function public_fields( $post_type ) {
	$registered = array_merge( get_registered_meta_keys( 'post' ), get_registered_meta_keys( 'post', $post_type ) );
	$keys       = array();
	$type       = get_post_type_object( $post_type );
	// Infer fields only when the post type uses core's standard REST meta support.
	$has_rest_meta = $type && $type->show_in_rest && post_type_supports( $post_type, 'custom-fields' )
		&& ( ! $type->rest_controller_class || \WP_REST_Posts_Controller::class === ltrim( $type->rest_controller_class, '\\' ) );
	foreach ( $registered as $key => $field ) {
		$rest = $has_rest_meta ? ( $field['show_in_rest'] ?? false ) : false;
		// A view reads raw post meta; opt in explicitly if the REST API transforms or hides it.
		if ( is_array( $rest ) && ( ! empty( $rest['prepare_callback'] ) || ! in_array( 'view', $rest['schema']['context'] ?? array( 'view' ), true ) ) ) {
			continue;
		}
		if ( $rest && in_array( $field['type'], array( 'string', 'number', 'integer', 'boolean' ), true ) ) {
			$keys[] = $key;
		}
	}
	$keys   = apply_filters( 'tadl_views_public_meta_keys', $keys, $post_type );
	$fields = array();
	foreach ( (array) $keys as $key ) {
		if ( ! is_string( $key ) || '' === $key || '_' === $key[0] || is_protected_meta( $key, 'post' ) ) {
			continue;
		}
		$fields[ $key ] = ! empty( $registered[ $key ]['label'] ) ? $registered[ $key ]['label'] : $key;
	}
	return 'tribe_events' === $post_type ? event_date_fields() + $fields : $fields;
}

function display_field_value( $post, $key, $settings ) {
	if ( '' === $key ) {
		return '';
	}
	$value = get_post_meta( $post->ID, $key, true );
	if ( ! is_scalar( $value ) ) {
		return '';
	}
	$row = array(
		'format'           => $settings['field_format'],
		'date_time_format' => $settings['date_time_format'],
		'date_only_format' => $settings['date_only_format'],
	);
	return format_card_value( (string) $value, $row, $post, $key );
}

function format_card_value( $value, $row, $post = null, $key = '', $source_date = false ) {
	$mode     = $row['format'];
	$is_event = $post && 'tribe_events' === $post->post_type && isset( event_date_fields()[ $key ] );
	if ( '' === $value || in_array( $mode, array( 'text', 'link', 'button', 'shortcode' ), true ) || ( 'auto' === $mode && ! $is_event && ! $source_date ) ) {
		return $value;
	}
	// Accept complete calendar dates. RSS feeds can also use RFC 2822 dates.
	$iso = preg_match( '/^\d{4}-\d{2}-\d{2}(?:[T ]\d{2}:\d{2}(?::\d{2}(?:\.\d{1,6})?)?(?:Z|[+-]\d{2}:\d{2})?)?$/D', $value );
	if ( ! $iso && ! ( $source_date && preg_match( '/^(?:[a-z]{3},\s+)?\d{1,2}\s+[a-z]{3}\s+\d{4}\s+\d{2}:\d{2}(?::\d{2})?\s+(?:[+-]\d{4}|[a-z]{1,5})$/iD', $value ) ) ) {
		return $value;
	}
	$date   = date_create_immutable( $value, wp_timezone() );
	$errors = \DateTimeImmutable::getLastErrors();
	if ( ! $date || ( $errors && ( $errors['warning_count'] || $errors['error_count'] ) ) ) {
		return $value;
	}
	$with_time = strlen( $value ) > 10 && 'date' !== $mode && ! ( 'auto' === $mode && $source_date );
	if ( $is_event && function_exists( 'tribe_event_is_all_day' ) && tribe_event_is_all_day( $post->ID ) ) {
		$with_time = false;
	}
	$format = get_option( 'date_format' ) . ( $with_time ? ' ' . get_option( 'time_format' ) : '' );
	if ( 'weekday' === $mode ) {
		$format = $with_time ? 'l, M jS, g:ia' : 'l, M jS';
	} elseif ( 'custom' === $mode ) {
		$custom = $with_time ? $row['date_time_format'] : $row['date_only_format'];
		if ( '' !== $custom ) {
			$format = $custom;
		}
	}
	if ( $is_event ) {
		$formatter = '_EventStartDate' === $key ? 'tribe_get_start_date' : 'tribe_get_end_date';
		if ( function_exists( $formatter ) ) {
			return (string) $formatter( $post->ID, $with_time, $format );
		}
	}
	return wp_date( $format, $date->getTimestamp() );
}

function native_items( $settings, $rows = null ) {
	$type = $settings['post_type'];
	if ( ! isset( content_types()[ $type ] ) ) {
		return new \WP_Error( 'missing_type', __( 'Choose an available public content type.', 'wp-views' ) );
	}
	$args = array(
		'post_type'           => $type,
		'post_status'         => 'publish',
		'has_password'        => false,
		'posts_per_page'      => max( 1, min( 50, (int) ( $settings['limit'] ?? 6 ) ) ),
		'no_found_rows'       => true,
		'ignore_sticky_posts' => true,
	);
	if ( 'tribe_events' === $type ) {
		// Query event posts using this view's filters and order. TEC's archive
		// and occurrence query layers otherwise replace them with archive defaults.
		$args['tribe_suppress_query_filters'] = true;
		$args['tec_events_ignore']            = true;
	}
	if ( '' !== $settings['taxonomy'] || '' !== $settings['term_slug'] ) {
		$taxonomy = $settings['taxonomy'];
		if ( ! isset( taxonomies( $type )[ $taxonomy ] ) || '' === $settings['term_slug'] ) {
			return new \WP_Error( 'invalid_taxonomy', __( 'Choose a taxonomy for this content type and enter a term slug.', 'wp-views' ) );
		}
		$term = get_term_by( 'slug', $settings['term_slug'], $taxonomy );
		if ( ! $term ) {
			return new \WP_Error( 'missing_term', __( 'The selected taxonomy term is unavailable. Check its slug.', 'wp-views' ) );
		}
		$args['tax_query'] = array(
			array(
				'taxonomy'         => $taxonomy,
				'terms'            => array( $term->term_id ),
				'include_children' => false,
			),
		);
	}

	$fields = public_fields( $type );
	$sort   = $settings['orderby'];
	if ( 'all' !== $settings['selection'] ) {
		if ( 'picked' !== $settings['selection'] ) {
			return new \WP_Error( 'invalid_selection', __( 'Choose an available content selection.', 'wp-views' ) );
		}
		$ids = selection_ids( $settings['selected_ids'] );
		if ( is_wp_error( $ids ) || ! $ids ) {
			// WordPress treats an empty post__in as an unrestricted query.
			return $ids;
		}
		$args['post__in'] = $ids;
		// A zero limit means all picks. Keep every query bounded by its selection.
		$limit                  = (int) ( $settings['limit'] ?? 0 );
		$args['posts_per_page'] = 0 === $limit ? count( $ids ) : max( 1, min( count( $ids ), $limit ) );
		$sort                   = 'post__in';
	}
	if ( '' !== $settings['meta_key'] || '' !== $settings['meta_value'] ) {
		if ( ! isset( $fields[ $settings['meta_key'] ] ) ) {
			return new \WP_Error( 'missing_filter_key', __( 'Choose an available public field for the filter.', 'wp-views' ) );
		}
		$compare = '=';
		$value   = $settings['meta_value'];
		if ( 'today' === $settings['meta_compare'] || 'now' === $settings['meta_compare'] ) {
			$compare = '>=';
			$value   = current_datetime()->format( 'today' === $settings['meta_compare'] ? 'Y-m-d' : 'Y-m-d H:i:s' );
		}
		$args['meta_query'] = array(
			'tadl_filter' => array(
				'key'     => $settings['meta_key'],
				'value'   => $value,
				'compare' => $compare,
			),
		);
	}
	if ( 'meta_text' === $sort || 'meta_number' === $sort ) {
		if ( ! isset( $fields[ $settings['sort_meta_key'] ] ) ) {
			return new \WP_Error( 'missing_sort_key', __( 'Choose an available public field to sort by.', 'wp-views' ) );
		}
		if ( 'meta_text' === $sort && $settings['sort_meta_key'] === $settings['meta_key'] ) {
			$sort = 'tadl_filter';
		} else {
			$args['meta_key'] = $settings['sort_meta_key'];
			$sort             = 'meta_number' === $sort ? 'meta_value_num' : 'meta_value';
		}
	}
	$display     = array_key_exists( 'fields', $settings ) ? '' : $settings['display_meta_key'];
	$page_button = 'page' === $type && PAGE_BUTTON === $display;
	if ( '' !== $display && ! $page_button && ! isset( $fields[ $display ] ) ) {
		return new \WP_Error( 'missing_display_key', __( 'Choose an available public field to display.', 'wp-views' ) );
	}
	$args['orderby']        = 'post__in' === $sort ? 'post__in' : array(
		$sort => $settings['order'],
		'ID'  => $settings['order'],
	);
	$rows                   = $rows ?? view_fields( $settings );
	$keys                   = array_column( $rows, 'key' );
	$settings['show_image'] = in_array( 'image', $keys, true );
	$excerpt                = in_array( 'excerpt', $keys, true );
	$upcoming_events        = 'tribe_events' === $type && isset( $args['meta_query']['tadl_filter'] )
		&& in_array( $settings['meta_compare'], array( 'today', 'now' ), true );
	$posts                  = $upcoming_events ? upcoming_event_posts( $args ) : ( new \WP_Query( $args ) )->posts;
	$items                  = array();
	foreach ( $posts as $post ) {
		if ( $post->post_type !== $type || 'publish' !== $post->post_status || '' !== $post->post_password || ! is_post_publicly_viewable( $post ) ) {
			continue;
		}
		$occurrence   = $upcoming_events ? event_occurrence( $post ) : null;
		$event_url    = $occurrence ? tribe_get_event_link( $occurrence ) : '';
		$display_post = $occurrence && isset( event_date_fields()[ $display ] ) ? $occurrence : $post;
		$items[]      = array(
			'post'        => $post,
			'occurrence'  => $occurrence,
			'title'       => trim( html_entity_decode( wp_strip_all_tags( get_the_title( $post ) ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ),
			'url'         => $event_url ?: get_permalink( $post ),
			'excerpt'     => $excerpt ? get_the_excerpt( $post ) : '',
			'field_label' => $page_button ? __( 'Button', 'wp-views' ) : ( $fields[ $display ] ?? '' ),
			'field_value' => $page_button ? get_post_meta( $post->ID, 'shortcode', true ) : display_field_value( $display_post, $display, $settings ),
		) + card_image( $post, $settings );
	}
	return $items;
}

function shortcode( $attributes ) {
	$attributes = shortcode_atts( array( 'id' => '' ), $attributes, 'tadl_view' );
	$id         = $attributes['id'];
	if ( ! is_scalar( $id ) || ! ctype_digit( (string) $id ) || (int) $id < 1 ) {
		return '';
	}
	$view = get_post( (int) $id );
	if ( ! $view || POST_TYPE !== $view->post_type || 'publish' !== $view->post_status || '' !== $view->post_password ) {
		return '';
	}
	$html = render_view( $view->ID );
	return is_wp_error( $html ) ? '' : $html;
}

function render_view( $id ) {
	$saved = get_post_meta( $id, META_KEY, true );
	if ( ! is_array( $saved ) || empty( $saved['source'] ) ) {
		return new \WP_Error( 'missing_settings', __( 'This view has no saved settings yet.', 'wp-views' ) );
	}
	return render_settings( $id, defaults( $saved ) );
}

function render_settings( $id, $settings ) {
	// Excerpt filters and nested blocks may render the same shortcode again.
	static $rendering = array();
	if ( isset( $rendering[ $id ] ) ) {
		return '';
	}
	$rendering[ $id ] = true;
	try {
		$rows = view_fields( $settings );
		if ( ! $rows ) {
			return new \WP_Error( 'missing_card_fields', __( 'Choose at least one field to display.', 'wp-views' ) );
		}
		if ( WP_SOURCE === $settings['source'] ) {
			$items = native_items( $settings, $rows );
		} else {
			$items = external_items( $settings['source'], $settings['limit'], $settings['orderby'], $settings['order'] );
		}
		return is_wp_error( $items ) ? $items : render_items( $items, $settings, $rows );
	} finally {
		unset( $rendering[ $id ] );
	}
}
