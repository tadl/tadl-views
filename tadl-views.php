<?php
/**
 * Plugin Name:       TADL Views
 * Description:       Build reusable lists and grids from WordPress content, feeds, JSON APIs and database views.
 * Version:           0.6.8
 * Requires at least: 6.5
 * Requires PHP:      8.1
 * Requires Plugins:  tadl-site-versions
 * Author:            Traverse Area District Library
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       wp-views
 * Update URI:        https://wordpress.tools.tadl.org/plugins/tadl-views
 */

defined( 'ABSPATH' ) || exit;

( require __DIR__ . '/includes/tadl-plugin-updates.php' )( __FILE__ );

define( 'WP_VIEWS_VERSION', '0.6.8' );
require_once __DIR__ . '/includes/database.php';
require_once __DIR__ . '/includes/sources.php';
require_once __DIR__ . '/includes/source-admin.php';
require_once __DIR__ . '/includes/card-fields.php';
require_once __DIR__ . '/includes/selection.php';
require_once __DIR__ . '/includes/views.php';

\TADL\Views\register( __FILE__, WP_VIEWS_VERSION );
\TADL\Views\register_source_admin();
\TADL\Views\register_source_refresh( __FILE__ );
