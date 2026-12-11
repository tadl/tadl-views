=== TADL Views ===
Tags: content views, custom post types, events, RSS, JSON
Requires at least: 6.5
Requires PHP: 8.1
Tested up to: 7.2
Stable tag: 0.6.8
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Build reusable lists and grids from WordPress content, feeds, JSON APIs and database views.

== Description ==

Create a view under Views and embed it in a page with its shortcode. Choose a public content type, hand-pick items, or use an external source. Arrange the fields in each card, format dates and turn a resource's destination URL into a button.

For the usage guide, features and release downloads, visit https://wordpress.tools.tadl.org/plugins/tadl-views.

== Installation ==

1. Install and activate [TADL Site Versions](https://wordpress.tools.tadl.org/plugins/tadl-site-versions).
2. In Plugins > Add New Plugin > Upload Plugin, select the TADL Views release ZIP and click Install Now.
3. Activate TADL Views, then open Views > Add New View.
4. Publish your view and paste its shortcode into a Shortcode block or the Classic Editor.

== Changelog ==

= 0.6.8 =
* Refresh feeds and JSON sources in the background after the first fetch. Retain the last successful results for up to one hour and allow administrators to refresh when updating a source.
* Share catalog update checks and verify downloaded ZIPs against the published SHA-256 checksum.

= 0.6.7 =
* Remove the Events Calendar Pro category checklist workaround from TADL Views.

= 0.6.6 =
* Include the first eligible occurrence of recurring Events Calendar Pro events in upcoming views, with the matching date and link.
* Restore saved event category checkboxes in the Classic Editor when WordPress opens a recurring occurrence without its category assignments.

= 0.6.5 =
* Rename the plugin to TADL Views and package it as `tadl-views`.

= 0.6.4 =
* Verified compatibility with WordPress 7.2.

= 0.6.3 =
* Require WordPress 6.5 and TADL Site Versions.

= 0.6.2 =
* Preserve image alternative text, name item links clearly, and expose card lists to screen readers.
* Improve keyboard focus, text contrast, and target size for rendered cards.
* Make term lookup, preview, and changes to ordered fields easier to follow by keyboard and screen reader.

= 0.6.1 =
* Restrict automatic discovery to public REST metadata and keep nested post queries out of Body cards.

= 0.6.0 =
* Add a Body field for full WordPress descriptions with an option to center the text.

= 0.5.2 =
* Show ampersands and other characters correctly in taxonomy term suggestions.

= 0.5.1 =
* Vertically center original-proportion logos in each row of a logo-and-button grid. Buttons stay aligned when a label wraps.

= 0.5.0 =
* Choose where each view’s images link. TADL EResources logos default to the resource’s Destination URL, including in existing views.

= 0.4.1 =
* Align the bottom edges of buttons that finish a grid card. Each row follows its tallest card, so logos can keep their original proportions.

= 0.4.0 =
* Set a grid to one through six columns. Items to show sets the total number of cards.
* Style native buttons with custom colors, type, borders, spacing and optional full width.
* Load the current WordPress results into a hand-picked list, move individual entries or reverse the order.

= 0.3.0 =
* Add, remove and reorder fields on each card. Choose images, titles, excerpts, dates, authors, taxonomies, public custom fields and links.
* Make a link or button from a permalink or a public URL field. Use the item title, custom text or another public field for its caption.
* Map additional public values from JSON APIs and database sources for use in the field picker.
* Open an existing view in the field picker with its previous order, date formatting and shortcode button settings.

= 0.2.0 =
* Set a display field's label visibility and date format per view, including a separate format for all-day events. Existing views retain their saved settings.
* Select pages or posts by title or ID and arrange them in display order. Display all selected items or set a per-view limit.
* Build resource cards with linked images, original image proportions, a first-content-image fallback and Shortcodes Ultimate buttons.
* Removed the Featured Events shortcut from the editor.

= 0.1.0 =
* Initial release with reusable views, WordPress taxonomy and custom-field filters, a Featured Events preset, RSS and Atom feeds, mapped JSON and database sources.
