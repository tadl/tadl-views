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
	wp_enqueue_script(
		'tadl-view-source-editor',
		plugins_url( 'assets/source-admin.js', dirname( __DIR__ ) . '/wp-views.php' ),
		array(),
		WP_VIEWS_VERSION,
		true
	);
}

function source_field_labels() {
	return array(
		'title'   => __( 'Title field', 'wp-views' ),
		'url'     => __( 'Link field', 'wp-views' ),
		'excerpt' => __( 'Excerpt field', 'wp-views' ),
		'date'    => __( 'Date field', 'wp-views' ),
		'image'   => __( 'Image field', 'wp-views' ),
	);
}

function render_source_box( $post ) {
	$config   = get_post_meta( $post->ID, '_tadl_view_source', true );
	$kind     = $config['kind'] ?? 'json';
	$examples = array(
		'title'   => 'name',
		'url'     => 'link',
		'excerpt' => 'description',
		'date'    => 'start_date',
		'image'   => 'image.url',
	);
	wp_nonce_field( 'tadl_save_source_' . $post->ID, 'tadl_source_nonce' );
	?>
	<p>
		<label for="tadl-source-kind"><strong><?php esc_html_e( 'Source type', 'wp-views' ); ?></strong></label><br>
		<select id="tadl-source-kind" name="tadl_source[kind]">
			<option value="json" <?php selected( $kind, 'json' ); ?>><?php esc_html_e( 'JSON API', 'wp-views' ); ?></option>
			<option value="feed" <?php selected( $kind, 'feed' ); ?>><?php esc_html_e( 'RSS or Atom feed', 'wp-views' ); ?></option>
		</select>
	</p>
	<p>
		<label for="tadl-source-url"><strong><?php esc_html_e( 'Endpoint URL', 'wp-views' ); ?></strong></label><br>
		<input type="url" id="tadl-source-url" name="tadl_source[url]" class="large-text code" aria-describedby="tadl-source-url-help" required placeholder="https://example.org/events" value="<?php echo esc_attr( $config['url'] ?? '' ); ?>">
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
	</fieldset>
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
	return $config;
}
