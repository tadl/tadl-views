<?php
/**
 * Saved views and their public shortcode.
 *
 * @package WP_Views
 */

namespace TADL\Views;

defined( 'ABSPATH' ) || exit;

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
		'show_title'       => true,
		'show_image'       => false,
		'image_format'     => 'crop',
		'content_image'    => false,
		'show_excerpt'     => false,
	);
	return array_merge( $defaults, $saved );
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
	foreach ( $registered as $key => $field ) {
		if ( ! empty( $field['show_in_rest'] ) && in_array( $field['type'], array( 'string', 'number', 'integer', 'boolean' ), true ) ) {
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
	if ( ! is_scalar( $value ) || '' === (string) $value ) {
		return '';
	}
	$value    = (string) $value;
	$is_event = 'tribe_events' === $post->post_type && isset( event_date_fields()[ $key ] );
	$mode     = $settings['field_format'];
	if ( 'shortcode' === $mode || ( 'auto' === $mode && ! $is_event ) ) {
		return $value;
	}
	// Interpret only complete ISO dates and date-times. Other field values remain readable as entered.
	if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}(?:[T ]\d{2}:\d{2}(?::\d{2}(?:\.\d{1,6})?)?(?:Z|[+-]\d{2}:\d{2})?)?$/D', $value ) ) {
		return $value;
	}
	$date   = date_create_immutable( $value, wp_timezone() );
	$errors = \DateTimeImmutable::getLastErrors();
	if ( ! $date || ( $errors && ( $errors['warning_count'] || $errors['error_count'] ) ) ) {
		return $value;
	}
	$with_time = strlen( $value ) > 10 && 'date' !== $mode;
	if ( $is_event && function_exists( 'tribe_event_is_all_day' ) && tribe_event_is_all_day( $post->ID ) ) {
		$with_time = false;
	}
	$format = get_option( 'date_format' ) . ( $with_time ? ' ' . get_option( 'time_format' ) : '' );
	if ( 'weekday' === $mode ) {
		$format = $with_time ? 'l, M jS, g:ia' : 'l, M jS';
	} elseif ( 'custom' === $mode ) {
		$custom = $with_time ? $settings['date_time_format'] : $settings['date_only_format'];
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

function native_items( $settings ) {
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
	$display     = $settings['display_meta_key'];
	$page_button = 'page' === $type && PAGE_BUTTON === $display;
	if ( '' !== $display && ! $page_button && ! isset( $fields[ $display ] ) ) {
		return new \WP_Error( 'missing_display_key', __( 'Choose an available public field to display.', 'wp-views' ) );
	}
	$args['orderby'] = 'post__in' === $sort ? 'post__in' : array(
		$sort => $settings['order'],
		'ID'  => $settings['order'],
	);
	$query           = new \WP_Query( $args );
	$items           = array();
	foreach ( $query->posts as $post ) {
		if ( $post->post_type !== $type || 'publish' !== $post->post_status || '' !== $post->post_password || ! is_post_publicly_viewable( $post ) ) {
			continue;
		}
		$items[] = array(
			'title'       => get_the_title( $post ),
			'url'         => get_permalink( $post ),
			'image'       => card_image( $post, $settings ),
			'excerpt'     => $settings['show_excerpt'] ? get_the_excerpt( $post ) : '',
			'field_label' => $page_button ? __( 'Button', 'wp-views' ) : ( $fields[ $display ] ?? '' ),
			'field_value' => $page_button ? get_post_meta( $post->ID, 'shortcode', true ) : display_field_value( $post, $display, $settings ),
		);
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
		if ( WP_SOURCE === $settings['source'] ) {
			$items = native_items( $settings );
		} else {
			$items = external_items( $settings['source'], $settings['limit'], $settings['orderby'], $settings['order'] );
		}
		return is_wp_error( $items ) ? $items : render_items( $items, $settings );
	} finally {
		unset( $rendering[ $id ] );
	}
}

function render_items( $items, $settings ) {
	if ( empty( $items ) ) {
		return '<p class="tadl-views-empty">' . esc_html__( 'No matching content.', 'wp-views' ) . '</p>';
	}
	ob_start();
	?>
	<ul class="tadl-views tadl-views--<?php echo esc_attr( $settings['layout'] ); ?>">
		<?php foreach ( $items as $item ) : ?>
			<?php
			$title      = '' !== (string) $item['title'] ? $item['title'] : __( 'Untitled', 'wp-views' );
			$url        = esc_url( $item['url'], array( 'http', 'https' ) );
			$image      = $settings['show_image'] && ! empty( $item['image'] ) ? esc_url( $item['image'], array( 'http', 'https' ) ) : '';
			$image_link = '' !== $url && ! $settings['show_title'];
			$button     = PAGE_BUTTON === $settings['display_meta_key'] || 'shortcode' === $settings['field_format'];
			$value      = $item['field_value'] ?? '';
			$field      = $button ? field_button( $value ) : esc_html( $value );
			?>
			<li class="tadl-views__item">
				<?php if ( '' !== $image ) : ?>
					<?php if ( $image_link ) : ?>
						<a href="<?php echo $url; ?>">
					<?php endif; ?>
					<img class="tadl-views__image<?php echo 'original' === $settings['image_format'] ? ' tadl-views__image--original' : ''; ?>" src="<?php echo $image; ?>" alt="<?php echo esc_attr( $image_link ? $title : '' ); ?>" loading="lazy" decoding="async" />
					<?php if ( $image_link ) : ?>
						</a>
					<?php endif; ?>
				<?php endif; ?>
				<?php if ( $settings['show_title'] ) : ?>
					<?php if ( '' !== $url ) : ?>
						<a class="tadl-views__title" href="<?php echo $url; ?>"><?php echo esc_html( $title ); ?></a>
					<?php else : ?>
						<span class="tadl-views__title"><?php echo esc_html( $title ); ?></span>
					<?php endif; ?>
				<?php endif; ?>
				<?php if ( '' !== $field ) : ?>
					<div class="tadl-views__field">
					<?php
					if ( $settings['show_field_label'] ) {
						echo esc_html( $item['field_label'] . ': ' );
					}
					// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Plain text is escaped above; button markup passes through wp_kses_post().
					echo $field;
					?>
					</div>
				<?php endif; ?>
				<?php if ( $settings['show_excerpt'] && ! empty( $item['excerpt'] ) ) : ?>
					<p class="tadl-views__excerpt"><?php echo esc_html( wp_trim_words( wp_strip_all_tags( $item['excerpt'] ), 36, '…' ) ); ?></p>
				<?php endif; ?>
			</li>
		<?php endforeach; ?>
	</ul>
	<?php
	return ob_get_clean();
}
