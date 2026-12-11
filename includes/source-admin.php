<?php
/**
 * Admin screens for published JSON and syndication feeds.
 *
 * @package WP_Views
 */

namespace TADL\Views;

defined( 'ABSPATH' ) || exit;

function register_source_admin() {
	add_action( 'init', __NAMESPACE__ . '\\register_source_post_type' );
	add_action( 'add_meta_boxes_tadl_view_source', __NAMESPACE__ . '\\add_source_box' );
	add_action( 'load-post.php', __NAMESPACE__ . '\\prepare_source_save' );
}

function register_source_post_type() {
	$capabilities = array_fill_keys(
		array(
			'edit_post',
			'read_post',
			'delete_post',
			'create_posts',
			'edit_posts',
			'edit_others_posts',
			'publish_posts',
			'read_private_posts',
			'delete_posts',
			'delete_others_posts',
			'read',
			'edit_private_posts',
			'edit_published_posts',
			'delete_private_posts',
			'delete_published_posts',
		),
		'manage_options'
	);
	\register_post_type(
		'tadl_view_source',
		array(
			'labels'           => array(
				'name'               => __( 'Sources', 'wp-views' ),
				'singular_name'      => __( 'Source', 'wp-views' ),
				'add_new'            => __( 'Add Source', 'wp-views' ),
				'add_new_item'       => __( 'Add Source', 'wp-views' ),
				'edit_item'          => __( 'Edit Source', 'wp-views' ),
				'search_items'       => __( 'Search Sources', 'wp-views' ),
				'not_found'          => __( 'No sources found.', 'wp-views' ),
				'not_found_in_trash' => __( 'No sources found in Trash.', 'wp-views' ),
			),
			'public'           => false,
			'show_ui'          => true,
			'show_in_menu'     => 'edit.php?post_type=tadl_view',
			'supports'         => array( 'title' ),
			'capabilities'     => $capabilities,
			'map_meta_cap'     => false,
			'can_export'       => false,
			'delete_with_user' => false,
			'query_var'        => false,
			'rewrite'          => false,
		)
	);
}

function add_source_box( $post ) {
	add_meta_box( 'tadl-view-source-settings', __( 'Source settings', 'wp-views' ), __NAMESPACE__ . '\\render_source_box', $post->post_type );
	$plugin_file = dirname( __DIR__ ) . '/tadl-views.php';
	wp_enqueue_style( 'tadl-views-field-editor', plugins_url( 'assets/field-editor.css', $plugin_file ), array(), WP_VIEWS_VERSION );
	wp_enqueue_script(
		'tadl-view-source-editor',
		plugins_url( 'assets/source-admin.js', $plugin_file ),
		array(),
		WP_VIEWS_VERSION,
		true
	);
}

function source_field_labels() {
	return array(
		'title'     => __( 'Title field', 'wp-views' ),
		'url'       => __( 'Link field', 'wp-views' ),
		'excerpt'   => __( 'Excerpt field', 'wp-views' ),
		'date'      => __( 'Date field', 'wp-views' ),
		'image'     => __( 'Image field', 'wp-views' ),
		'image_alt' => __( 'Image alternative text field', 'wp-views' ),
	);
}

function render_source_box( $post ) {
	$config   = get_post_meta( $post->ID, '_tadl_view_source', true );
	$kind     = $config['kind'] ?? 'json';
	$examples = array(
		'title'     => 'name',
		'url'       => 'link',
		'excerpt'   => 'description',
		'date'      => 'start_date',
		'image'     => 'image.url',
		'image_alt' => 'image.alt',
	);
	wp_nonce_field( 'tadl_save_source_' . $post->ID, 'tadl_source_nonce' );
	?>
	<?php if ( 'publish' === $post->post_status ) : ?>
		<p><label><input type="checkbox" name="tadl_refresh_source" value="1"> <?php esc_html_e( 'Refresh data now when updating this source', 'wp-views' ); ?></label></p>
	<?php endif; ?>
	<p>
		<label for="tadl-source-kind"><strong><?php esc_html_e( 'Source type', 'wp-views' ); ?></strong></label><br>
		<select id="tadl-source-kind" name="tadl_source[kind]">
			<option value="json" <?php selected( $kind, 'json' ); ?>><?php esc_html_e( 'JSON API', 'wp-views' ); ?></option>
			<option value="feed" <?php selected( $kind, 'feed' ); ?>><?php esc_html_e( 'RSS or Atom feed', 'wp-views' ); ?></option>
		</select>
	</p>
	<p>
		<label for="tadl-source-url"><strong><?php esc_html_e( 'Endpoint URL', 'wp-views' ); ?></strong></label><br>
		<input type="url" id="tadl-source-url" name="tadl_source[url]" class="large-text code" aria-describedby="tadl-source-url-help" required pattern="https://.+" placeholder="https://example.org/events" value="<?php echo esc_attr( $config['url'] ?? '' ); ?>">
		<span class="description" id="tadl-source-url-help"><?php esc_html_e( 'Use a public HTTPS address that can be read anonymously. Publish the source to make it available when editing a view.', 'wp-views' ); ?></span>
	</p>
	<fieldset id="tadl-source-mapping">
		<legend><strong><?php esc_html_e( 'JSON mapping', 'wp-views' ); ?></strong></legend>
		<p class="description">
			<?php esc_html_e( 'For a response like the example below, enter events as the list path and name as the title field. Leave the list path empty for a top-level array. Use dots for nested fields, such as image.url.', 'wp-views' ); ?>
		</p>
		<p><code>{"events":[{"name":"Storytime","link":"https://example.org/storytime"}]}</code></p>
		<p>
			<label for="tadl-source-items-path"><?php esc_html_e( 'List path', 'wp-views' ); ?></label><br>
			<input id="tadl-source-items-path" name="tadl_source[items_path]" class="regular-text code" placeholder="events" value="<?php echo esc_attr( $config['items_path'] ?? '' ); ?>">
		</p>
		<?php foreach ( source_field_labels() as $field => $label ) : ?>
			<p>
				<label for="tadl-source-field-<?php echo esc_attr( $field ); ?>"><?php echo esc_html( $label ); ?></label><br>
				<input id="tadl-source-field-<?php echo esc_attr( $field ); ?>" class="regular-text code" name="tadl_source[fields][<?php echo esc_attr( $field ); ?>]" placeholder="<?php echo esc_attr( $examples[ $field ] ); ?>" value="<?php echo esc_attr( $config['fields'][ $field ] ?? ( 'title' === $field ? 'title' : '' ) ); ?>">
			</p>
		<?php endforeach; ?>
		<fieldset id="tadl-source-extra">
			<legend><strong><?php esc_html_e( 'Additional display fields', 'wp-views' ); ?></strong></legend>
			<p class="description"><?php esc_html_e( 'Map any other public values that editors can include in a view. Use a dot-separated path for each value.', 'wp-views' ); ?></p>
			<div id="tadl-source-extra-rows">
			<?php
			foreach ( $config['display_fields'] ?? array() as $id => $field ) {
				source_display_row( $id, $field );
			}
			source_display_row();
			?>
			</div>
			<button type="button" class="button hide-if-no-js" id="tadl-source-add-field" data-limit="<?php echo esc_attr( MAX_SOURCE_FIELDS ); ?>"><?php esc_html_e( 'Add another field', 'wp-views' ); ?></button>
			<p role="status" class="description" id="tadl-source-field-status"
				data-added="<?php esc_attr_e( 'Added an additional display field.', 'wp-views' ); ?>"
				data-removed="<?php esc_attr_e( 'Removed the additional display field.', 'wp-views' ); ?>"></p>
		</fieldset>
	</fieldset>
	<?php
}

function source_display_row( $id = '', $field = array() ) {
	?>
	<p>
		<input type="hidden" name="tadl_source[extra_id][]" value="<?php echo esc_attr( $id ); ?>">
		<label><?php esc_html_e( 'Field label', 'wp-views' ); ?>
			<input type="text" maxlength="100" name="tadl_source[extra_label][]" value="<?php echo esc_attr( $field['label'] ?? '' ); ?>" placeholder="<?php esc_attr_e( 'Audience', 'wp-views' ); ?>">
		</label>
		<label><?php esc_html_e( 'JSON path', 'wp-views' ); ?>
			<input type="text" class="code" maxlength="200" name="tadl_source[extra_path][]" value="<?php echo esc_attr( $field['path'] ?? '' ); ?>" placeholder="details.audience">
		</label>
		<button type="button" class="button button-link-delete hide-if-no-js" data-remove-field><?php esc_html_e( 'Remove field', 'wp-views' ); ?></button>
	</p>
	<?php
}

/**
 * Validate the classic editor form before WordPress changes the post status or title.
 * Quick Edit, autosaves, and scheduled publication preserve the saved configuration.
 */
function prepare_source_save() {
	$post_id = isset( $_POST['post_ID'] ) ? absint( $_POST['post_ID'] ) : 0;
	if ( 'editpost' !== ( $_POST['action'] ?? '' ) || 'tadl_view_source' !== get_post_type( $post_id ) ) {
		return;
	}
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You cannot edit external sources.', 'wp-views' ), '', array( 'response' => 403 ) );
	}
	check_admin_referer( 'tadl_save_source_' . $post_id, 'tadl_source_nonce' );
	$submitted = isset( $_POST['tadl_source'] ) && is_array( $_POST['tadl_source'] ) ? wp_unslash( $_POST['tadl_source'] ) : array();
	$config    = parse_source_form( $submitted );
	if ( is_wp_error( $config ) ) {
		wp_die(
			esc_html( $config->get_error_message() ),
			esc_html__( 'Source settings', 'wp-views' ),
			array(
				'response'  => 400,
				'back_link' => true,
			)
		);
	}
	if ( empty( $_POST['post_title'] ) || ! is_string( $_POST['post_title'] ) || '' === trim( wp_unslash( $_POST['post_title'] ) ) ) {
		wp_die(
			esc_html__( 'Give this source a title so editors can find it in the view builder.', 'wp-views' ),
			'',
			array(
				'response'  => 400,
				'back_link' => true,
			)
		);
	}

	add_action(
		'save_post_tadl_view_source',
		static function ( $saved_id ) use ( $post_id, $config ) {
			if ( $post_id === $saved_id ) {
				update_post_meta( $post_id, '_tadl_view_source', wp_slash( $config ) );
				if ( '1' === ( $_POST['tadl_refresh_source'] ?? '' ) && remote_source_config( $post_id ) ) {
					refresh_source( $post_id, true );
				}
			}
		}
	);
}

function parse_source_form( $submitted ) {
	$kind = $submitted['kind'] ?? '';
	if ( ! in_array( $kind, array( 'json', 'feed' ), true ) ) {
		return new \WP_Error( 'tadl_source_kind', __( 'Choose JSON API or RSS or Atom feed.', 'wp-views' ) );
	}
	$url = is_string( $submitted['url'] ?? null ) ? valid_endpoint( trim( $submitted['url'] ) ) : '';
	if ( ! $url ) {
		return new \WP_Error( 'tadl_source_url', __( 'Enter a public HTTPS endpoint URL without credentials.', 'wp-views' ) );
	}
	$config = array(
		'kind'       => $kind,
		'url'        => $url,
		'items_path' => '',
		'fields'     => array(),
	);
	if ( 'feed' === $kind ) {
		return $config;
	}

	$list_path = $submitted['items_path'] ?? '';
	if ( ! is_string( $list_path ) || ( '' !== trim( $list_path ) && ! valid_field_path( trim( $list_path ) ) ) ) {
		return new \WP_Error( 'tadl_source_path', __( 'Enter a dot-separated list path, or leave it empty for a top-level array.', 'wp-views' ) );
	}
	$config['items_path'] = trim( $list_path );
	foreach ( source_field_labels() as $field => $label ) {
		$path = $submitted['fields'][ $field ] ?? '';
		if ( ! is_string( $path ) || ( '' !== trim( $path ) && ! valid_field_path( trim( $path ) ) ) ) {
			/* translators: %s: Label of the JSON field. */
			return new \WP_Error( 'tadl_source_mapping', sprintf( __( 'Enter a dot-separated path for “%s”.', 'wp-views' ), $label ) );
		}
		$config['fields'][ $field ] = trim( $path );
	}
	if ( '' === $config['fields']['title'] ) {
		return new \WP_Error( 'tadl_source_title', __( 'Enter the JSON field that contains the item title.', 'wp-views' ) );
	}
	$extra = parse_source_display_fields( $submitted );
	if ( is_wp_error( $extra ) ) {
		return $extra;
	}
	if ( $extra ) {
		$config['display_fields'] = $extra;
	}
	return $config;
}

function parse_source_display_fields( $submitted ) {
	$labels = $submitted['extra_label'] ?? array();
	$paths  = $submitted['extra_path'] ?? array();
	$ids    = $submitted['extra_id'] ?? array();
	if ( ! is_array( $labels ) || ! is_array( $paths ) || ! is_array( $ids ) || array_keys( $labels ) !== array_keys( $paths )
		|| array_keys( $labels ) !== array_keys( $ids ) || count( $labels ) > MAX_SOURCE_FIELDS + 1 ) {
		return new \WP_Error( 'source_fields', __( 'The additional field mappings could not be read.', 'wp-views' ) );
	}
	$fields = array();
	foreach ( $labels as $i => $label ) {
		$label = is_string( $label ) ? sanitize_text_field( $label ) : '';
		$path  = is_string( $paths[ $i ] ) ? trim( $paths[ $i ] ) : '';
		if ( '' === $label && '' === $path ) {
			continue;
		}
		if ( '' === $label || ! valid_field_path( $path ) ) {
			return new \WP_Error( 'source_field_path', __( 'Enter a label and a dot-separated JSON path for each additional field.', 'wp-views' ) );
		}
		$id = '' === $ids[ $i ] ? 'f_' . str_replace( '-', '', wp_generate_uuid4() ) : $ids[ $i ];
		if ( ! valid_source_field_id( $id ) || isset( $fields[ $id ] ) || count( $fields ) >= MAX_SOURCE_FIELDS ) {
			/* translators: %d: maximum number of additional fields on a source. */
			return new \WP_Error( 'source_field_ids', sprintf( __( 'Use up to %d distinct additional fields per source.', 'wp-views' ), MAX_SOURCE_FIELDS ) );
		}
		$fields[ $id ] = array(
			'label' => wp_html_excerpt( $label, 100 ),
			'path'  => $path,
		);
	}
	return $fields;
}
