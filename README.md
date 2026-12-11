# TADL Views

TADL Views builds reusable WordPress lists and grids from public posts, pages and custom post types, RSS or Atom feeds, JSON APIs, and explicitly registered database tables or SQL views. Editors publish a view and embed it anywhere with its shortcode. Administrators manage feed and API sources under **Views → Sources**.

The user guide shows how to build a blog listing, format event dates, and make a featured-resource grid with a button to each provider. [User guide](https://github.com/tadl/tadl-views/blob/main/USAGE.md) · [Features](https://github.com/tadl/tadl-views/blob/main/FEATURES.md) · [Release downloads](https://wordpress.tools.tadl.org/plugins/tadl-views)

## Public WordPress fields

The view editor discovers scalar post fields registered with `show_in_rest` enabled on post types using the standard WordPress REST posts controller with custom-field support. A site plugin can also opt a public field into filtering, sorting and display for a specific post type. For example, the following exposes the existing `audience` field on a site's `resource` posts.

```php
add_filter(
    'tadl_views_public_meta_keys',
    static function ( $keys, $post_type ) {
        if ( 'resource' === $post_type ) {
            $keys[] = 'audience';
        }
        return $keys;
    },
    10,
    2
);
```

Select public, scalar values suitable for anonymous visitors. The plugin excludes protected meta keys from this hook. It handles The Events Calendar's public event start and end dates separately.

## Database sources

Use the `tadl_views_database_sources` filter in a site plugin to register a table or SQL view. TADL Views reads the rows your source exposes, so apply publication and visibility rules in the SQL view itself. For example, a public-programs view can select only published programs and omit staff contact information. The source label becomes the choice editors see in the view builder.

```php
add_filter(
    'tadl_views_database_sources',
    static function ( $sources ) {
        global $wpdb;

        $sources['public_programs'] = array(
            'label'   => 'Public programs',
            'table'   => $wpdb->prefix . 'public_programs',
            'columns' => array(
                'title'     => 'program_name',
                'url'       => 'public_url',
                'excerpt'   => 'summary',
                'date'      => 'starts_at',
                'image'     => 'image_url',
                'image_alt' => 'image_description',
            ),
            'display_fields' => array(
                'audience' => array(
                    'label'  => 'Audience',
                    'column' => 'audience_name',
                ),
            ),
        );
        return $sources;
    }
);
```

The example assumes the named table or view already exists. Supply the real identifier for each mapped column. Only `title` is required. The optional `display_fields` array makes additional public columns available to the field picker. Give each field a stable lowercase ID so you can rename its label or change its column without editing saved views. Each source supports up to 24 additional fields.

Use absolute HTTP(S) URLs for links and images, and a date or consistently sortable date-time column for chronological listings. Map the optional image_alt column to alternative text for informative images. Editors can request 1–50 items, sort by date or title, and choose ascending or descending order. Without a date column, database results sort by title.

The default connection is the site's WordPress database. For a separate database, pass a configured `wpdb` instance as the source's optional `connection` and use the table or view name on that connection. For example, inside the filter above, set `$sources['public_programs']['connection'] = $programs_db;` after obtaining `$programs_db` from the site's connection setup. Give that account read-only access to the public SQL view and keep credentials in server configuration.

## Development

TADL Views requires WordPress 6.5 or newer and PHP 8.1 or newer. RSS and Atom sources use the PHP SimpleXML extension. Install and activate TADL Site Versions before activating the candidate ZIP on a local test site. The native query check also exercises The Events Calendar when it is active. [TADL Site Versions catalog page](https://wordpress.tools.tadl.org/plugins/tadl-site-versions)

```sh
php tests/native.php /path/to/wordpress/wp-load.php
php tests/selection.php /path/to/wordpress/wp-load.php
php tests/cards.php /path/to/wordpress/wp-load.php
php tests/fields.php /path/to/wordpress/wp-load.php
php tests/sources.php /path/to/wordpress/wp-load.php
php tests/database.php /path/to/wordpress/wp-load.php
```

With Events Calendar Pro active and recurring occurrences enabled, run `php tests/recurring.php /path/to/wordpress/wp-load.php` to check the dates, ordering, and links for recurring events.

The catalog builds the installable ZIP from the paths in `tadl-wordpress.json`. Keep the plugin header, version constant and stable tag in sync when releasing a runtime change. [TADL WordPress packaging and testing guide](https://github.com/tadl/TADLWordpress/blob/main/AGENTS.md)

[GNU General Public License v2.0 or later](https://www.gnu.org/licenses/gpl-2.0.html)
