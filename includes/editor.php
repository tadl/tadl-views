<?php
/**
 * View configuration in the native WordPress editor.
 *
 * @package WP_Views
 */

namespace TADL\Views;

use TEC\Events_Pro\Custom_Tables\V1\Models\Provisional_Post;

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/field-editor.php';

function register_editor( $assets, $version ) {
	add_action( 'add_meta_boxes_' . POST_TYPE, __NAMESPACE__ . '\\add_editor_boxes' );
	add_action( 'save_post_' . POST_TYPE, __NAMESPACE__ . '\\save_settings' );
	add_action( 'wp_ajax_tadl_views_terms', __NAMESPACE__ . '\\suggest_terms' );
	add_action( 'wp_ajax_tadl_views_selection', __NAMESPACE__ . '\\search_selection' );
	add_action( 'wp_ajax_tadl_views_preview', __NAMESPACE__ . '\\preview_changes' );
	add_filter( 'wp_terms_checklist_args', __NAMESPACE__ . '\\restore_occurrence_category_checks', 20, 2 );
	add_filter(
		'manage_' . POST_TYPE . '_posts_columns',
		static function ( $columns ) {
			$columns['tadl_view_shortcode'] = __( 'Shortcode', 'wp-views' );
			return $columns;
		}
	);
	add_action(
		'manage_' . POST_TYPE . '_posts_custom_column',
		static function ( $column, $id ) {
			if ( 'tadl_view_shortcode' === $column ) {
				echo '<code>' . esc_html( sprintf( '[tadl_view id="%d"]', $id ) ) . '</code>';
			}
		},
		10,
		2
	);
	add_action(
		'admin_enqueue_scripts',
		static function () use ( $assets, $version ) {
			$screen = get_current_screen();
			if ( $screen && POST_TYPE === $screen->post_type && 'post' === $screen->base ) {
				wp_enqueue_style( 'tadl-views', $assets . 'views.css', array(), $version );
				if ( shortcode_exists( 'su_button' ) && function_exists( 'su_query_asset' ) ) {
					// A new view can preview a button over AJAX after the editor has loaded.
					su_query_asset( 'css', 'su-shortcodes' );
					su_query_asset( 'css', 'su-icons' );
				}
				wp_enqueue_style( 'tadl-views-field-editor', $assets . 'field-editor.css', array(), $version );
				wp_enqueue_script( 'tadl-views-editor', $assets . 'editor.js', array(), $version, true );
				wp_enqueue_script( 'tadl-views-fields', $assets . 'field-editor.js', array( 'tadl-views-editor' ), $version, true );
				wp_enqueue_script( 'tadl-views-selection', $assets . 'selection.js', array( 'tadl-views-editor' ), $version, true );
			}
		}
	);
}

/**
 * Recover saved category selections when the Classic Editor opens a recurring occurrence.
 */
function restore_occurrence_category_checks( $args, $post_id ) {
	if ( ! is_array( $args ) || 'tribe_events_cat' !== ( $args['taxonomy'] ?? '' ) || is_array( $args['selected_cats'] ?? null ) ) {
		return $args;
	}

	$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
	if ( ! $screen || 'post' !== $screen->base || 'tribe_events' !== $screen->post_type || $screen->is_block_editor() ) {
		return $args;
	}
	if ( ! function_exists( 'tribe' ) || ! tribe()->isBound( Provisional_Post::class ) ) {
		return $args;
	}

	$provisional = tribe( Provisional_Post::class );
	if ( ! $provisional->is_provisional_post_id( $post_id ) || ! is_callable( array( $provisional, 'get_occurrence_row' ) ) ) {
		return $args;
	}

	$taxonomy = $args['taxonomy'];
	$fields   = array( 'fields' => 'ids' );
	if ( array() !== wp_get_object_terms( $post_id, $taxonomy, $fields ) ) {
		return $args;
	}

	// WordPress 7.2 can overwrite Pro's enriched occurrence cache entry on the first post lookup.
	// Resolve the recurring occurrence directly when the native taxonomy lookup found no terms.
	$occurrence = $provisional->get_occurrence_row( (int) $post_id );
	if ( $occurrence && $occurrence->has_recurrence && $occurrence->post_id > 0 ) {
		$terms = wp_get_object_terms( $occurrence->post_id, $taxonomy, $fields );
		if ( is_array( $terms ) && $terms ) {
			$args['selected_cats'] = $terms;
		}
	}

	return $args;
}

function add_editor_boxes() {
	add_meta_box( 'tadl-view-settings', __( 'View settings', 'wp-views' ), __NAMESPACE__ . '\\settings_box', POST_TYPE, 'normal', 'high' );
	add_meta_box( 'tadl-view-preview', __( 'Preview', 'wp-views' ), __NAMESPACE__ . '\\preview_box', POST_TYPE, 'normal' );
	add_meta_box( 'tadl-view-embed', __( 'Shortcode', 'wp-views' ), __NAMESPACE__ . '\\embed_box', POST_TYPE, 'side' );
}

function embed_box( $view ) {
	?>
	<label for="tadl-view-shortcode"><?php esc_html_e( 'Use this shortcode after publishing the view.', 'wp-views' ); ?></label>
	<input class="widefat code" type="text" id="tadl-view-shortcode" readonly value="<?php echo esc_attr( sprintf( '[tadl_view id="%d"]', $view->ID ) ); ?>">
	<?php
}

function preview_box( $view ) {
	$html = render_view( $view->ID );
	?>
	<p class="hide-if-no-js">
		<button type="button" class="button" id="tadl-view-preview-button" aria-controls="tadl-view-preview-results"
			data-view="<?php echo esc_attr( $view->ID ); ?>" data-nonce="<?php echo esc_attr( wp_create_nonce( 'tadl_views_preview_' . $view->ID ) ); ?>"
			data-pending="<?php esc_attr_e( 'Loading preview…', 'wp-views' ); ?>"
			data-done="<?php esc_attr_e( 'Preview updated.', 'wp-views' ); ?>"
			data-error="<?php esc_attr_e( 'Could not load the preview. Please try again.', 'wp-views' ); ?>"><?php esc_html_e( 'Preview changes', 'wp-views' ); ?></button>
	</p>
	<p id="tadl-view-preview-status" role="status" class="description">
		<?php if ( ! is_wp_error( $html ) ) : ?>
			<?php esc_html_e( 'Showing saved settings.', 'wp-views' ); ?>
		<?php endif; ?>
	</p>
	<div id="tadl-view-preview-results">
		<?php
		if ( is_wp_error( $html ) ) {
			echo '<p>' . esc_html( $html->get_error_message() ) . '</p>';
		} else {
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- render_items() escapes each field in the shared markup.
			echo $html;
		}
		?>
	</div>
	<?php
}

function select_field( $key, $label, $options, $selected, $group = '' ) {
	if ( '' !== $selected && ! array_key_exists( $selected, $options ) ) {
		/* translators: %s: saved field, source, or taxonomy identifier. */
		$options[ $selected ] = sprintf( __( 'Unavailable (%s)', 'wp-views' ), $selected );
	}
	?>
	<tr data-group="<?php echo esc_attr( $group ); ?>">
		<th scope="row"><label for="tadl-view-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></label></th>
		<td><select id="tadl-view-<?php echo esc_attr( $key ); ?>" name="tadl_view_settings[<?php echo esc_attr( $key ); ?>]">
			<?php foreach ( $options as $value => $name ) : ?>
				<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $selected, $value ); ?>><?php echo esc_html( $name ); ?></option>
			<?php endforeach; ?>
		</select></td>
	</tr>
	<?php
}

function settings_box( $view ) {
	$saved    = get_post_meta( $view->ID, META_KEY, true );
	$settings = defaults( is_array( $saved ) ? $saved : array() );
	$types    = content_types();
	if ( WP_SOURCE !== $settings['source'] && ! isset( $types[ $settings['post_type'] ] ) ) {
		$settings['post_type'] = 'post';
	}
	$choices       = array();
	$card_catalogs = array();
	$sources       = external_sources();
	foreach ( $types as $key => $type ) {
		$fields                                  = public_fields( $key );
		$card_catalogs[ WP_SOURCE . ':' . $key ] = card_field_catalog( WP_SOURCE, $key );
		$choices[ $key ]                         = array(
			'taxonomies' => wp_list_pluck( taxonomies( $key ), 'label' ),
			'fields'     => $fields,
		);
	}
	foreach ( array_keys( $sources ) as $source ) {
		$card_catalogs[ $source ] = card_field_catalog( $source, '' );
	}
	$current = $choices[ $settings['post_type'] ] ?? array(
		'taxonomies' => array(),
		'fields'     => array(),
	);
	$sorts   = array(
		'date'        => __( 'Date', 'wp-views' ),
		'title'       => __( 'Title', 'wp-views' ),
		'meta_text'   => __( 'Field as text or ISO date', 'wp-views' ),
		'meta_number' => __( 'Field as number', 'wp-views' ),
	);
	wp_nonce_field( 'tadl_views_save', 'tadl_views_nonce' );
	?>
	<table class="form-table" id="tadl-view-options" data-choices="<?php echo esc_attr( wp_json_encode( $choices ) ); ?>" data-term-nonce="<?php echo esc_attr( wp_create_nonce( 'tadl_views_terms' ) ); ?>">
		<tbody>
		<?php
		select_field( 'source', __( 'Source', 'wp-views' ), array( WP_SOURCE => __( 'WordPress content', 'wp-views' ) ) + $sources, $settings['source'] );
		select_field( 'post_type', __( 'Content type', 'wp-views' ), wp_list_pluck( $types, 'label' ), $settings['post_type'], 'native' );
		selection_fields( $settings, $view->ID );
		select_field( 'taxonomy', __( 'Taxonomy', 'wp-views' ), array( '' => __( 'All terms', 'wp-views' ) ) + $current['taxonomies'], $settings['taxonomy'], 'native' );
		?>
		<tr data-group="term">
			<th scope="row"><label for="tadl-view-term_slug"><?php esc_html_e( 'Term slug', 'wp-views' ); ?></label></th>
			<td><input type="text" id="tadl-view-term_slug" name="tadl_view_settings[term_slug]" value="<?php echo esc_attr( $settings['term_slug'] ); ?>" autocomplete="off" aria-describedby="tadl-view-term-help">
				<button type="button" class="button hide-if-no-js" id="tadl-view-find-terms"><?php esc_html_e( 'Find terms', 'wp-views' ); ?></button>
				<p class="description" id="tadl-view-term-help"><?php esc_html_e( 'Enter the slug directly, or enter part of the term’s name and choose Find terms.', 'wp-views' ); ?></p>
				<p id="tadl-view-term-results" hidden>
					<label for="tadl-view-terms"><?php esc_html_e( 'Matching terms', 'wp-views' ); ?></label><br>
					<select id="tadl-view-terms"></select>
					<button type="button" class="button" id="tadl-view-use-term"><?php esc_html_e( 'Use selected term', 'wp-views' ); ?></button>
				</p>
				<p role="status" class="description" id="tadl-view-term-status"
					data-loading="<?php esc_attr_e( 'Finding terms…', 'wp-views' ); ?>"
					data-done="<?php esc_attr_e( 'Matching terms are available.', 'wp-views' ); ?>"
					data-selected="<?php esc_attr_e( 'Term selected.', 'wp-views' ); ?>"
					data-empty="<?php esc_attr_e( 'No matching terms. Try another search.', 'wp-views' ); ?>"
					data-error="<?php esc_attr_e( 'Could not find terms. You can enter the slug directly.', 'wp-views' ); ?>"></p>
			</td>
		</tr>
		<?php
		select_field( 'meta_key', __( 'Filter by field', 'wp-views' ), array( '' => __( 'Any field value', 'wp-views' ) ) + $current['fields'], $settings['meta_key'], 'native' );
		select_field(
			'meta_compare',
			__( 'Field comparison', 'wp-views' ),
			array(
				'equals' => __( 'Equals', 'wp-views' ),
				'today'  => __( 'Today or later (site time)', 'wp-views' ),
				'now'    => __( 'Now or later (site time)', 'wp-views' ),
			),
			$settings['meta_compare'],
			'filter'
		);
		?>
		<tr data-group="value">
			<th scope="row"><label for="tadl-view-meta_value"><?php esc_html_e( 'Field value', 'wp-views' ); ?></label></th>
			<td><input type="text" id="tadl-view-meta_value" name="tadl_view_settings[meta_value]" value="<?php echo esc_attr( $settings['meta_value'] ); ?>"></td>
		</tr>
		<?php
		select_field( 'orderby', __( 'Order by', 'wp-views' ), $sorts, $settings['orderby'], 'automaticOrder' );
		select_field( 'sort_meta_key', __( 'Sort field', 'wp-views' ), array( '' => __( 'Choose a field', 'wp-views' ) ) + $current['fields'], $settings['sort_meta_key'], 'sort' );
		select_field(
			'order',
			__( 'Order', 'wp-views' ),
			array(
				'ASC'  => __( 'Ascending', 'wp-views' ),
				'DESC' => __( 'Descending', 'wp-views' ),
			),
			$settings['order'],
			'automaticOrder'
		);
		$picked = 'picked' === $settings['selection'];
		select_field(
			'picked_limit_mode',
			__( 'Selection limit', 'wp-views' ),
			array(
				'all'   => __( 'All selected items', 'wp-views' ),
				'limit' => __( 'Limit the number of items', 'wp-views' ),
			),
			$picked && $settings['limit'] > 0 ? 'limit' : 'all',
			'picked'
		);
		?>
		<tr data-group="itemLimit">
			<th scope="row"><label for="tadl-view-limit"><?php esc_html_e( 'Items to show', 'wp-views' ); ?></label></th>
			<td><input type="number" class="small-text" min="1" max="<?php echo $picked ? '250' : '50'; ?>" required id="tadl-view-limit" name="tadl_view_settings[limit]" value="<?php echo esc_attr( $settings['limit'] > 0 ? $settings['limit'] : 6 ); ?>"></td>
		</tr>
		<?php
		select_field(
			'layout',
			__( 'Layout', 'wp-views' ),
			array(
				'list' => __( 'List', 'wp-views' ),
				'grid' => __( 'Grid', 'wp-views' ),
			),
			$settings['layout']
		);
		$columns = range( 1, 6 );
		select_field( 'grid_columns', __( 'Grid columns', 'wp-views' ), array_combine( $columns, $columns ), grid_columns( $settings['grid_columns'] ), 'grid' );
		card_fields_editor( $settings, $card_catalogs );
		select_field(
			'image_format',
			__( 'Image display', 'wp-views' ),
			array(
				'crop'     => __( 'Crop to widescreen', 'wp-views' ),
				'original' => __( 'Original proportions', 'wp-views' ),
			),
			$settings['image_format'],
			'image'
		);
		?>
		<tr data-group="nativeImage">
			<th scope="row"><?php esc_html_e( 'Image fallback', 'wp-views' ); ?></th>
			<td><label><input type="checkbox" name="tadl_view_settings[content_image]" value="1" <?php checked( $settings['content_image'] ); ?>> <?php esc_html_e( 'Use the first image in the content when the featured image is missing', 'wp-views' ); ?></label></td>
		</tr>
		</tbody>
	</table>
	<?php
}

function save_settings( $id ) {
	if ( ! isset( $_POST['tadl_views_nonce'], $_POST['tadl_view_settings'] ) || ! is_array( $_POST['tadl_view_settings'] )
		|| ! is_string( $_POST['tadl_views_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['tadl_views_nonce'] ) ), 'tadl_views_save' )
		|| ! current_user_can( 'edit_post', $id ) || wp_is_post_autosave( $id ) || wp_is_post_revision( $id ) ) {
		return;
	}
	$settings = sanitize_settings( wp_unslash( $_POST['tadl_view_settings'] ) );
	if ( ! is_wp_error( $settings ) ) {
		update_post_meta( $id, META_KEY, wp_slash( $settings ) );
	}
}

function sanitize_settings( $raw ) {
	if ( ! is_array( $raw ) || empty( $raw['source'] ) ) {
		return new \WP_Error( 'invalid_settings', __( 'Choose a source for this view.', 'wp-views' ) );
	}
	foreach ( array_diff_key( array_intersect_key( $raw, defaults() ), array( 'fields' => true ) ) as $value ) {
		if ( ! is_string( $value ) ) {
			return new \WP_Error( 'invalid_settings', __( 'The view settings could not be read. Reload the editor and try again.', 'wp-views' ) );
		}
	}
	$settings = defaults();
	if ( WP_SOURCE === $raw['source'] && ! in_array( $raw['selection'] ?? 'all', array( 'all', 'picked' ), true ) ) {
		return new \WP_Error( 'invalid_selection', __( 'Choose an available content selection.', 'wp-views' ) );
	}
	if ( WP_SOURCE === $raw['source'] && 'picked' === ( $raw['selection'] ?? '' ) ) {
		$ids = selection_ids( $raw['selected_ids'] ?? '' );
		if ( is_wp_error( $ids ) ) {
			return $ids;
		}
		$settings['selection']    = 'picked';
		$settings['selected_ids'] = implode( ', ', $ids );
	}
	foreach ( array( 'source', 'post_type', 'taxonomy', 'term_slug', 'meta_key', 'meta_value', 'sort_meta_key', 'display_meta_key' ) as $key ) {
		$settings[ $key ] = sanitize_text_field( $raw[ $key ] ?? '' );
	}
	$settings['term_slug']    = sanitize_title( $raw['term_slug'] ?? '' );
	$settings['orderby']      = in_array( $raw['orderby'] ?? '', array( 'date', 'title', 'meta_text', 'meta_number' ), true ) ? $raw['orderby'] : 'date';
	$settings['order']        = 'ASC' === ( $raw['order'] ?? '' ) ? 'ASC' : 'DESC';
	$settings['meta_compare'] = in_array( $raw['meta_compare'] ?? '', array( 'today', 'now' ), true ) ? $raw['meta_compare'] : 'equals';
	$settings['limit']        = max( 1, min( 50, (int) ( $raw['limit'] ?? 6 ) ) );
	if ( 'picked' === $settings['selection'] ) {
		$mode = $raw['picked_limit_mode'] ?? ( empty( $raw['limit'] ) ? 'all' : 'limit' );
		if ( 'all' === $mode ) {
			$settings['limit'] = 0;
		} else {
			$limit = filter_var(
				$raw['limit'] ?? null,
				FILTER_VALIDATE_INT,
				array(
					'options' => array(
						'min_range' => 1,
						'max_range' => 250,
					),
				)
			);
			if ( 'limit' !== $mode || false === $limit ) {
				return new \WP_Error( 'invalid_limit', __( 'Choose all selected items or enter a limit from 1 to 250.', 'wp-views' ) );
			}
			$settings['limit'] = $limit;
		}
	}
	$settings['layout']       = 'grid' === ( $raw['layout'] ?? '' ) ? 'grid' : 'list';
	$settings['grid_columns'] = grid_columns( $raw['grid_columns'] ?? 3 );
	$settings['show_image']   = ! empty( $raw['show_image'] );
	$settings['show_excerpt'] = ! empty( $raw['show_excerpt'] );

	$settings['show_field_label'] = '1' === ( $raw['show_field_label'] ?? '1' );
	$settings['field_format']     = in_array( $raw['field_format'] ?? '', array( 'date', 'datetime', 'weekday', 'custom', 'shortcode' ), true ) ? $raw['field_format'] : 'auto';
	foreach ( array( 'date_time_format', 'date_only_format' ) as $key ) {
		if ( isset( $raw[ $key ] ) ) {
			$settings[ $key ] = wp_html_excerpt( sanitize_text_field( $raw[ $key ] ), 100 );
		}
	}
	if ( WP_SOURCE !== $settings['source'] && ! in_array( $settings['orderby'], array( 'title', 'date' ), true ) ) {
		$settings['orderby'] = 'date';
	}
	$settings['show_title']    = '1' === ( $raw['show_title'] ?? '1' );
	$settings['content_image'] = ! empty( $raw['content_image'] );
	$settings['image_format']  = 'original' === ( $raw['image_format'] ?? '' ) ? 'original' : 'crop';
	if ( isset( $raw['fields_present'] ) || array_key_exists( 'fields', $raw ) ) {
		$rows = $raw['fields'] ?? array();
		if ( ! is_array( $rows ) || count( $rows ) > MAX_CARD_FIELDS ) {
			return new \WP_Error( 'invalid_fields', __( 'The selected fields could not be read. Reload the view and try again.', 'wp-views' ) );
		}
		$catalog            = card_field_catalog( $settings['source'], $settings['post_type'] );
		$settings['fields'] = sanitize_view_fields( $rows, $catalog );
	}
	return $settings;
}

function preview_changes() {
	$id = filter_input( INPUT_POST, 'view', FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 1 ) ) );
	if ( ! $id || POST_TYPE !== get_post_type( $id ) || ! current_user_can( 'edit_post', $id ) || ! isset( $_POST['nonce'] ) || ! is_string( $_POST['nonce'] ) ||
		! check_ajax_referer( 'tadl_views_preview_' . $id, 'nonce', false ) ) {
		wp_send_json_error( __( 'You cannot preview this view. Reload the editor and try again.', 'wp-views' ), 403 );
	}
	$settings = sanitize_settings( wp_unslash( $_POST['tadl_view_settings'] ?? array() ) );
	if ( is_wp_error( $settings ) ) {
		wp_send_json_error( $settings->get_error_message(), 422 );
	}
	$result = 'selection' === ( $_POST['result'] ?? '' ) ? matching_selection( $settings ) : render_settings( $id, $settings );
	if ( is_wp_error( $result ) ) {
		wp_send_json_error( $result->get_error_message(), 422 );
	}
	wp_send_json_success( $result );
}

function suggest_terms() {
	check_ajax_referer( 'tadl_views_terms', 'nonce' );
	if ( ! current_user_can( 'edit_pages' ) ) {
		wp_send_json_error( null, 403 );
	}
	$type     = sanitize_key( wp_unslash( $_GET['post_type'] ?? '' ) );
	$taxonomy = sanitize_key( wp_unslash( $_GET['taxonomy'] ?? '' ) );
	if ( ! isset( content_types()[ $type ], taxonomies( $type )[ $taxonomy ] ) ) {
		wp_send_json_error( null, 400 );
	}
	$terms = get_terms(
		array(
			'taxonomy'   => $taxonomy,
			'hide_empty' => false,
			'number'     => 20,
			'search'     => sanitize_text_field( wp_unslash( $_GET['search'] ?? '' ) ),
		)
	);
	if ( is_wp_error( $terms ) ) {
		wp_send_json_error( null, 400 );
	}
	$suggestions = array();
	foreach ( $terms as $term ) {
		$suggestions[ $term->slug ] = html_entity_decode( $term->name, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	}
	wp_send_json_success( $suggestions );
}
