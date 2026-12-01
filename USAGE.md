# WP Views user guide

A view is a saved list or grid you can place on more than one page. Each view has its own source, settings and shortcode. You might build an alphabetical resource directory, a grid of staff picks for a particular audience, or a list of articles from another site's feed. Edit a view once to change it everywhere it appears.

## Install WP Views

Download the release ZIP from the [WP Views catalog page](https://wordpress.tools.tadl.org/plugins/wp-views). In WordPress, open **Plugins → Add New Plugin → Upload Plugin**, choose the ZIP, select **Install Now**, then **Activate Plugin**.

## Create and embed a view

1. Open **Views → Add New View** and give the view a descriptive title.
2. Under **Source**, choose **WordPress content** for posts, pages or a public content type added by another plugin. Choose the **Content type**. To narrow results, choose a **Taxonomy** and type in **Term slug** to find the term you want.
3. Set the order and item count. Choose **List** or **Grid** and whether to include **Featured images** and **Excerpts**.
4. Choose **Preview changes** to check the current settings before saving. When you're ready for visitors to see the view, select **Publish**.
5. Copy the shortcode from the **Shortcode** box or the **Views** list. On the destination page, add a **Shortcode** block, paste the entire shortcode, and publish or update the page. In the Classic Editor, paste it directly into the page content. A shortcode looks like `[tadl_view id="123"]`. Use the ID from your own view.

## Show the next three featured events

1. Choose **WordPress content** and the **Events** content type from The Events Calendar. Select the event category taxonomy and enter the slug of the category you use for featured events.
2. Set **Filter by field** to **Event start date** and **Field comparison** to **Today or later (site time)**. For a list that drops an event as soon as its start time passes, choose **Now or later (site time)**.
3. Set **Order by** to **Field as text or ISO date**, **Sort field** to **Event start date**, and **Order** to **Ascending**. Set **Items to show** to `3`, choose **Grid**, and enable **Featured images**.
4. Under **Display field**, choose **Event start date**. Clear **Show field label** and select **Field format → Weekday, date and time** for a line such as `Tuesday, Dec 1st, 10:30am`. All-day events show the date alone. Choose **Preview changes** to check the result before saving.

The view shows one card per event post. For a recurring series in Events Calendar Pro, the filter uses the start date on the event post. Later occurrences in the series do not qualify it separately.

## Build a hand-picked resource grid

1. Choose **WordPress content → Pages**, then **Content selection → Hand-picked items**. Paste page IDs into **Selected IDs** in the order visitors should see them, or use **Find by title** and **Add to selection**. To change the sequence, select an item under **Display order** and use **Move up** or **Move down**.
2. Leave **Selection limit** set to **All selected items** to show every eligible page in your selection of up to 250 items. To cap the grid, choose **Limit the number of items** and set **Items to show**. Both settings respect publication status and the view’s filters. A missing or unpublished page does not use up a slot.
3. Choose **Grid** and enable **Featured images**. Clear **Titles** to make the image the link to each page. **Image display → Original proportions** keeps a logo's shape. Enable the image fallback to use the first image in the page content when there is no featured image.
4. To add a separate destination below each image, store a Shortcodes Ultimate button in the page’s `shortcode` custom field. For example, `[su_button url="https://example.org/archive" center="yes"]Browse the archive[/su_button]`. With Shortcodes Ultimate active, choose **Display field → Shortcode button (shortcode)** and clear **Show field label**. The image opens the local page and the button opens its configured destination. [Shortcodes Ultimate button options](https://getshortcodes.com/docs/button/)

## Filter and display custom fields

For WordPress content, **Filter by field** lets you combine a field condition with your taxonomy choice. For example, choose an available audience field, **Equals**, and the stored value `adult`. For date fields stored as `YYYY-MM-DD`, choose **Today or later (site time)**. **Now or later (site time)** works with local date-times stored as `YYYY-MM-DD HH:MM:SS`.

To sort by a field, choose **Field as text or ISO date** or **Field as number**, then select the **Sort field**. To print a field alongside each result, select it under **Display field**. If a public field is missing, your site's developer can make it available. [Developer examples](https://github.com/tadl/wp-views#public-wordpress-fields)

Clear **Show field label** to display just the value. For an ISO date or date-time, **Field format** offers the site's standard formats and a **Custom** option. Enter a WordPress format such as `l, M jS, g:ia`. **Date-only format** lets you choose how all-day events and values without a time appear. [WordPress date and time formats](https://wordpress.org/documentation/article/customize-date-and-time-format/)

## Use a feed, JSON API or database source

An administrator can open **Views → Sources → Add Source**, name a source and enter its final public HTTPS address in **Endpoint URL**. Choose **RSS or Atom feed** for an RSS 2.0 or Atom feed. WP Views reads its standard fields automatically.

For **JSON API**, map the fields from one item in the response. For example, a programs feed might return this response.

```json
{"events":[{"name":"Storytime","details":{"url":"https://example.org/storytime"}}]}
```

Enter `events` in **List path**, `name` in **Title field** and `details.url` in **Link field**. Leave **List path** empty when the response itself is an array. Add **Excerpt field**, **Image field** or **Date field** when available. Use absolute links for item and image URLs, and an ISO date or date-time for sorting.

Publish the source, then select it by name in your view's **Source** menu. Developer-configured database sources appear in the same menu. Choose title or date order and the number of items. Remote data refreshes about every ten minutes and up to the first 250 feed or API items are considered. To limit results to a category or date range, choose an endpoint or database view that returns the intended records. [Database source example](https://github.com/tadl/wp-views#database-sources)

## Check for plugin updates

Open **Dashboard → Updates → Check again**. When WP Views appears, select it and choose **Update Plugins**. For automatic updates, open **Plugins → Installed Plugins** and select **Enable auto-updates** beside WP Views.
