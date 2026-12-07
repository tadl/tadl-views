<?php
/**
 * Named sources available to saved views.
 *
 * @package WP_Views
 */

namespace TADL\Views;

defined( 'ABSPATH' ) || exit;

function valid_endpoint( $value ) {
	if ( ! is_string( $value ) ) {
		return '';
	}
	$url   = esc_url_raw( trim( $value ), array( 'https' ) );
	$parts = wp_parse_url( $url );
	if ( ! $parts || 'https' !== ( $parts['scheme'] ?? '' ) || empty( $parts['host'] ) ||
		isset( $parts['user'] ) || isset( $parts['pass'] ) || isset( $parts['fragment'] ) ) {
		return '';
	}
	return $url;
}

function valid_field_path( $path ) {
	return is_string( $path ) && strlen( $path ) <= 200 && (bool) preg_match( '/^[a-zA-Z0-9_-]+(?:\.[a-zA-Z0-9_-]+)*$/D', $path );
}

const MAX_SOURCE_FIELDS = 24;

/** Stable IDs let a source's label and mapping change without breaking a saved view. */
function valid_source_field_id( $id ) {
	return is_string( $id ) && (bool) preg_match( '/^[a-z][a-z0-9_]{0,39}$/D', $id );
}

function source_field_definition( $source ) {
	if ( str_starts_with( $source, 'db-' ) ) {
		return database_sources()[ substr( $source, 3 ) ] ?? array();
	}
	if ( preg_match( '/^remote-([1-9][0-9]*)$/D', $source, $match ) ) {
		return remote_source_config( (int) $match[1] ) ?? array();
	}
	return array();
}

function external_display_fields( $source ) {
	return wp_list_pluck( source_field_definition( $source )['display_fields'] ?? array(), 'label' );
}

function external_mapped_fields( $source ) {
	$config = source_field_definition( $source );
	if ( 'feed' === ( $config['kind'] ?? '' ) ) {
		return array( 'title', 'url', 'excerpt', 'date', 'image' );
	}
	$mapped = $config['columns'] ?? $config['fields'] ?? array();
	return array_keys( array_filter( $mapped, 'strlen' ) );
}

function remote_source_config( $id ) {
	$post = get_post( $id );
	if ( ! $post || 'tadl_view_source' !== $post->post_type || 'publish' !== $post->post_status || '' !== $post->post_password ) {
		return null;
	}
	$config = get_post_meta( $id, '_tadl_view_source', true );
	if ( ! is_array( $config ) || ! in_array( $config['kind'] ?? '', array( 'json', 'feed' ), true ) || ! valid_endpoint( $config['url'] ?? '' ) ) {
		return null;
	}
	if ( 'json' === $config['kind'] && ! valid_field_path( $config['fields']['title'] ?? '' ) ) {
		return null;
	}
	return $config;
}

function external_sources() {
	$options = array();
	$sources = get_posts(
		array(
			'post_type'      => 'tadl_view_source',
			'post_status'    => 'publish',
			'has_password'   => false,
			'posts_per_page' => -1,
			'orderby'        => 'title',
			'order'          => 'ASC',
		)
	);
	foreach ( $sources as $source ) {
		if ( remote_source_config( $source->ID ) ) {
			$options[ 'remote-' . $source->ID ] = $source->post_title;
		}
	}
	foreach ( database_sources() as $key => $definition ) {
		$options[ 'db-' . $key ] = $definition['label'];
	}
	return $options;
}

function item_text( $value, $length ) {
	if ( ! is_scalar( $value ) ) {
		return '';
	}
	$text = html_entity_decode( wp_strip_all_tags( (string) $value, true ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	return wp_html_excerpt( trim( $text ), $length, '' );
}

function item_url( $value ) {
	if ( ! is_string( $value ) || ! preg_match( '~^https?://~i', $value ) ) {
		return '';
	}
	$parts = wp_parse_url( $value );
	return ! empty( $parts['host'] ) && ! isset( $parts['user'] ) && ! isset( $parts['pass'] ) ? esc_url_raw( $value, array( 'http', 'https' ) ) : '';
}

function normalize_item( $row ) {
	return array(
		'title'     => item_text( $row['title'] ?? '', 250 ),
		'url'       => item_url( $row['url'] ?? '' ),
		'excerpt'   => item_text( $row['excerpt'] ?? '', 500 ),
		'date'      => item_text( $row['date'] ?? '', 80 ),
		'image'     => item_url( $row['image'] ?? '' ),
		'image_alt' => is_string( $row['image_alt'] ?? null ) ? item_text( $row['image_alt'], 1000 ) : null,
	);
}

function path_value( $data, $path ) {
	if ( ! valid_field_path( $path ) ) {
		return null;
	}
	foreach ( explode( '.', $path ) as $part ) {
		if ( $data instanceof \stdClass && property_exists( $data, $part ) ) {
			$data = $data->{$part};
		} elseif ( is_array( $data ) && array_key_exists( $part, $data ) ) {
			$data = $data[ $part ];
		} else {
			return null;
		}
	}
	return $data;
}

function json_items( $body, $config ) {
	$json  = json_decode( $body, false, 64 );
	$path  = $config['items_path'] ?? '';
	$items = '' === $path ? $json : path_value( $json, $path );
	if ( JSON_ERROR_NONE !== json_last_error() || ! is_array( $items ) || ! array_is_list( $items ) ) {
		return new \WP_Error( 'wp_views_json', __( 'The configured JSON path must point to a list of items.', 'wp-views' ) );
	}
	$result = array();
	foreach ( array_slice( $items, 0, 250 ) as $item ) {
		$row = array();
		foreach ( $config['fields'] as $key => $field_path ) {
			$row[ $key ] = path_value( $item, $field_path );
		}
		$row = normalize_item( $row );
		if ( '' !== $row['title'] ) {
			foreach ( $config['display_fields'] ?? array() as $id => $field ) {
				$value                = path_value( $item, $field['path'] );
				$row['fields'][ $id ] = source_display_value( $value );
			}
			$result[] = $row;
		}
	}
	if ( $items && ! $result ) {
		return new \WP_Error( 'wp_views_mapping', __( 'No item had a title. Check the title field path.', 'wp-views' ) );
	}
	return $result;
}

function source_display_value( $value ) {
	return is_bool( $value ) ? (string) (int) $value : item_text( $value, 2048 );
}

function feed_items( $body ) {
	if ( ! function_exists( 'simplexml_load_string' ) ) {
		return new \WP_Error( 'wp_views_xml', __( 'Enable the PHP SimpleXML extension to read feeds.', 'wp-views' ) );
	}
	// Feeds need only their document body. Reject DTDs and parse with external network access disabled.
	$xml = false;
	if ( false === stripos( $body, '<!DOCTYPE' ) && false === strpos( $body, "\0" ) ) {
		$xml = simplexml_load_string( $body, 'SimpleXMLElement', LIBXML_NONET | LIBXML_NOCDATA | LIBXML_NOERROR | LIBXML_NOWARNING );
	}
	if ( false === $xml || ! in_array( $xml->getName(), array( 'rss', 'feed' ), true ) ) {
		return new \WP_Error( 'wp_views_feed', __( 'The source must return an RSS 2.0 or Atom feed.', 'wp-views' ) );
	}
	$atom  = 'feed' === $xml->getName();
	$items = $atom ? $xml->children( 'http://www.w3.org/2005/Atom' )->entry : $xml->channel->item;
	$rows  = array();
	$count = 0;
	foreach ( $items as $item ) {
		if ( ++$count > 250 ) {
			break;
		}
		$url   = (string) $item->link;
		$image = '';
		if ( $atom ) {
			foreach ( $item->link as $link ) {
				$attributes = $link->attributes();
				$rel        = (string) $attributes['rel'];
				if ( '' === $rel || 'alternate' === $rel ) {
					$url = (string) $attributes['href'];
					break;
				}
			}
		} elseif ( isset( $item->enclosure ) && str_starts_with( (string) $item->enclosure['type'], 'image/' ) ) {
			$image = (string) $item->enclosure['url'];
		}
		$summary = $atom ? (string) ( $item->summary ?? $item->content ) : (string) $item->description;
		$date    = $atom ? (string) ( $item->published ?? $item->updated ) : (string) $item->{'pubDate'};
		$row     = normalize_item(
			array(
				'title'   => (string) $item->title,
				'url'     => $url,
				'date'    => $date,
				'excerpt' => $summary,
				'image'   => $image,
			)
		);
		if ( '' !== $row['title'] ) {
			$rows[] = $row;
		}
	}
	return $rows;
}

function remote_items( $config ) {
	$key    = 'tadl_views_v1_' . md5( wp_json_encode( $config ) );
	$cached = get_transient( $key );
	if ( false !== $cached ) {
		return $cached;
	}
	$response = wp_safe_remote_get(
		$config['url'],
		array(
			'timeout'             => 5,
			'redirection'         => 0,
			'limit_response_size' => MB_IN_BYTES + 1,
		)
	);
	if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
		$result = new \WP_Error( 'wp_views_fetch', __( 'The source could not be loaded. Check the final public HTTPS URL.', 'wp-views' ) );
	} else {
		$body = wp_remote_retrieve_body( $response );
		if ( strlen( $body ) > MB_IN_BYTES ) {
			$result = new \WP_Error( 'wp_views_size', __( 'The source response exceeds 1 MiB.', 'wp-views' ) );
		} else {
			$result = 'feed' === $config['kind'] ? feed_items( $body ) : json_items( $body, $config );
		}
	}
	set_transient( $key, $result, is_wp_error( $result ) ? MINUTE_IN_SECONDS : 10 * MINUTE_IN_SECONDS );
	return $result;
}

function external_items( $source_key, $limit, $orderby, $order ) {
	if ( str_starts_with( $source_key, 'db-' ) ) {
		return database_items( substr( $source_key, 3 ), $limit, $orderby, $order );
	}
	$config = preg_match( '/^remote-([1-9][0-9]*)$/D', $source_key, $match ) ? remote_source_config( (int) $match[1] ) : null;
	if ( ! $config ) {
		return new \WP_Error( 'wp_views_missing_source', __( 'The selected source is unavailable.', 'wp-views' ) );
	}
	$items = remote_items( $config );
	if ( is_wp_error( $items ) ) {
		return $items;
	}
	usort(
		$items,
		static function ( $left, $right ) use ( $orderby, $order ) {
			$comparison = 0;
			if ( 'date' === $orderby ) {
				$comparison = (int) strtotime( $left['date'] ) <=> (int) strtotime( $right['date'] );
			}
			if ( 0 === $comparison ) {
				$comparison = strnatcasecmp( $left['title'], $right['title'] );
			}
			return 'ASC' === $order ? $comparison : -$comparison;
		}
	);
	return array_slice( $items, 0, max( 1, min( 50, (int) $limit ) ) );
}
