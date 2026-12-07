<?php
/**
 * Ordered selections for WordPress content.
 *
 * @package WP_Views
 */

namespace TADL\Views;

defined( 'ABSPATH' ) || exit;

function selection_ids( $value ) {
	$error = new \WP_Error( 'invalid_selection', __( 'Enter up to 250 positive post IDs, separated by commas or spaces.', 'wp-views' ) );
	if ( ! is_string( $value ) || strlen( $value ) > 5500 ) {
		return $error;
	}
	$value = trim( $value );
	if ( '' === $value ) {
		return array();
	}
	$parts = preg_split( '/\s*,\s*|\s+/', $value );
	if ( count( $parts ) > 250 ) {
		return $error;
	}
	$ids = array();
	foreach ( $parts as $part ) {
		$id = (int) $part;
		if ( $id < 1 || (string) $id !== $part ) {
			return $error;
		}
		$ids[ $id ] = $id;
	}
	return array_values( $ids );
}

/** Names are only supplied for currently visible, published, unprotected items. */
function selection_titles( $type, $args ) {
	if ( ! isset( content_types()[ $type ] ) ) {
		return array();
	}
	$query = new \WP_Query(
		array_merge(
			array(
				'post_type'           => $type,
				'post_status'         => 'publish',
				'has_password'        => false,
				'no_found_rows'       => true,
				'ignore_sticky_posts' => true,
				'orderby'             => 'title',
				'order'               => 'ASC',
			),
			$args
		)
	);
	$names = array();
	foreach ( $query->posts as $post ) {
		if ( $type === $post->post_type && '' === $post->post_password && 'publish' === $post->post_status && is_post_publicly_viewable( $post ) ) {
			$names[ $post->ID ] = $post->post_title;
		}
	}
	return $names;
}

function search_selection() {
	check_ajax_referer( 'tadl_views_selection', 'nonce' );
	if ( ! current_user_can( 'edit_pages' ) ) {
		wp_send_json_error( null, 403 );
	}
	$type   = isset( $_GET['post_type'] ) && is_string( $_GET['post_type'] ) ? sanitize_key( wp_unslash( $_GET['post_type'] ) ) : '';
	$search = isset( $_GET['search'] ) && is_string( $_GET['search'] ) ? trim( sanitize_text_field( wp_unslash( $_GET['search'] ) ) ) : '';
	if ( ! isset( content_types()[ $type ] ) || '' === $search || strlen( $search ) > 200 ) {
		wp_send_json_error( null, 400 );
	}
	$names   = selection_titles(
		$type,
		array(
			's'              => $search,
			'search_columns' => array( 'post_title' ),
			'posts_per_page' => 20,
		)
	);
	$results = array();
	foreach ( $names as $id => $title ) {
		$results[] = array(
			'id'    => (string) $id,
			'title' => $title,
		);
	}
	wp_send_json_success( $results );
}

/** Start a manual order with exactly the public entries in the current automatic query. */
function matching_selection( $settings ) {
	if ( WP_SOURCE !== $settings['source'] || 'all' !== $settings['selection'] ) {
		return new \WP_Error( 'invalid_selection', __( 'Choose All matching items for a WordPress content type.', 'wp-views' ) );
	}
	$items = native_items( $settings, array() );
	if ( is_wp_error( $items ) ) {
		return $items;
	}
	$results = array();
	foreach ( $items as $item ) {
		$results[] = array(
			'id'    => (string) $item['post']->ID,
			'title' => $item['post']->post_title,
		);
	}
	return $results;
}

function selection_fields( $settings, $view_id ) {
	select_field(
		'selection',
		__( 'Content selection', 'wp-views' ),
		array(
			'all'    => __( 'All matching items', 'wp-views' ),
			'picked' => __( 'Hand-picked items', 'wp-views' ),
		),
		$settings['selection'],
		'native'
	);
	$ids   = selection_ids( $settings['selected_ids'] );
	$names = ! is_wp_error( $ids ) && $ids ? selection_titles(
		$settings['post_type'],
		array(
			'post__in'       => $ids,
			'posts_per_page' => count( $ids ),
		)
	) : array();
	?>
	<tr id="tadl-view-arrange-row" hidden>
		<th scope="row"><?php esc_html_e( 'Manual order', 'wp-views' ); ?></th>
		<td>
			<button type="button" class="button" id="tadl-view-arrange" aria-describedby="tadl-view-arrange-help" data-view="<?php echo esc_attr( $view_id ); ?>" data-nonce="<?php echo esc_attr( wp_create_nonce( 'tadl_views_preview_' . $view_id ) ); ?>"
				data-start="<?php esc_attr_e( 'Arrange current results', 'wp-views' ); ?>" data-resume="<?php esc_attr_e( 'Resume hand-picked order', 'wp-views' ); ?>"><?php esc_html_e( 'Arrange current results', 'wp-views' ); ?></button>
			<p class="description" id="tadl-view-arrange-help"
				data-start="<?php esc_attr_e( 'Start a hand-picked list with the items currently matched by this view.', 'wp-views' ); ?>"
				data-resume="<?php esc_attr_e( 'Return to the items you have already selected for this content type.', 'wp-views' ); ?>"></p>
			<p class="description" role="status" id="tadl-view-arrange-status" data-loading="<?php esc_attr_e( 'Loading matching items…', 'wp-views' ); ?>"
				data-empty="<?php esc_attr_e( 'No items match the current settings.', 'wp-views' ); ?>" data-changed="<?php esc_attr_e( 'The view settings changed. Choose Arrange current results again.', 'wp-views' ); ?>"
				data-error="<?php esc_attr_e( 'Could not load matching items. Please try again.', 'wp-views' ); ?>"></p>
		</td>
	</tr>
	<tr data-group="picked" id="tadl-view-picker" data-nonce="<?php echo esc_attr( wp_create_nonce( 'tadl_views_selection' ) ); ?>" data-titles="<?php echo esc_attr( wp_json_encode( $names ) ); ?>">
		<th scope="row"><label for="tadl-view-selected_ids"><?php esc_html_e( 'Selected IDs', 'wp-views' ); ?></label></th>
		<td>
			<input type="text" class="large-text code" id="tadl-view-selected_ids" name="tadl_view_settings[selected_ids]" value="<?php echo esc_attr( $settings['selected_ids'] ); ?>" maxlength="5500" pattern="\s*(?:[1-9][0-9]*(?:(?:\s*,\s*|\s+)[1-9][0-9]*)*)?\s*" data-max-id="<?php echo esc_attr( PHP_INT_MAX ); ?>" data-invalid="<?php esc_attr_e( 'Enter up to 250 valid post IDs.', 'wp-views' ); ?>" aria-describedby="tadl-view-pick-help">
			<p class="description" id="tadl-view-pick-help"><?php esc_html_e( 'Enter IDs in display order, separated by commas or spaces. Only matching published items are shown.', 'wp-views' ); ?></p>
			<div class="hide-if-no-js">
				<p><label for="tadl-view-find-title"><?php esc_html_e( 'Find by title', 'wp-views' ); ?></label><br>
					<input type="search" id="tadl-view-find-title" maxlength="200" autocomplete="off">
					<button type="button" class="button" id="tadl-view-find"><?php esc_html_e( 'Search', 'wp-views' ); ?></button></p>
				<p id="tadl-view-find-matches" hidden><label for="tadl-view-matches"><?php esc_html_e( 'Matching titles', 'wp-views' ); ?></label><br>
					<select id="tadl-view-matches"></select>
					<button type="button" class="button" id="tadl-view-pick"><?php esc_html_e( 'Add to selection', 'wp-views' ); ?></button></p>
				<p role="status" class="description" id="tadl-view-find-status"
					data-loading="<?php esc_attr_e( 'Finding matching titles…', 'wp-views' ); ?>"
					data-done="<?php esc_attr_e( 'Matching titles are available.', 'wp-views' ); ?>"
					data-empty="<?php esc_attr_e( 'No matching titles.', 'wp-views' ); ?>"
					data-error="<?php esc_attr_e( 'Search is unavailable. You can enter IDs above.', 'wp-views' ); ?>"
					data-reversed="<?php esc_attr_e( 'Reversed the display order.', 'wp-views' ); ?>"
					data-arranged="<?php esc_attr_e( 'The hand-picked order is ready.', 'wp-views' ); ?>"
					data-added="<?php /* translators: %s: selected item's title or ID. */ esc_attr_e( 'Added %s to the selection.', 'wp-views' ); ?>"
					data-existing="<?php /* translators: %s: selected item's title or ID. */ esc_attr_e( '%s is already selected.', 'wp-views' ); ?>"
					data-removed="<?php /* translators: %s: selected item's title or ID. */ esc_attr_e( 'Removed %s from the selection.', 'wp-views' ); ?>"
					data-moved="<?php /* translators: 1: selected item's title or ID, 2: position in the list. */ esc_attr_e( '%1$s is now item %2$d.', 'wp-views' ); ?>"></p>
				<div id="tadl-view-pick-order" hidden>
					<label for="tadl-view-picks"><?php esc_html_e( 'Display order', 'wp-views' ); ?></label><br>
					<select id="tadl-view-picks" size="5" class="widefat"></select>
					<p><button type="button" class="button" id="tadl-view-up"><?php esc_html_e( 'Move up', 'wp-views' ); ?></button>
						<button type="button" class="button" id="tadl-view-down"><?php esc_html_e( 'Move down', 'wp-views' ); ?></button>
						<button type="button" class="button" id="tadl-view-reverse"><?php esc_html_e( 'Reverse order', 'wp-views' ); ?></button>
						<button type="button" class="button" id="tadl-view-remove"><?php esc_html_e( 'Remove', 'wp-views' ); ?></button></p>
				</div>
			</div>
		</td>
	</tr>
	<?php
}
