# WP Views user guide

A view is a saved list or grid you can place on more than one page. Each view has its own source, settings and shortcode. You might build an alphabetical resource directory, a grid of staff picks for a particular audience, or a list of articles from another site's feed. Edit a view once to change it everywhere it appears.

## Install WP Views

Download the release ZIP from the [WP Views catalog page](https://wordpress.tools.tadl.org/plugins/wp-views). In WordPress, open **Plugins → Add New Plugin → Upload Plugin**, choose the ZIP, select **Install Now**, then **Activate Plugin**.

## Create and embed a view

1. Open **Views → Add New View** and give the view a descriptive title.
2. Under **Source**, choose **WordPress content** for posts, pages or a public content type added by another plugin. Choose the **Content type**. To narrow results, choose a **Taxonomy** and type in **Term slug** to find the term you want.
3. Set **Order by**, **Order** and **Items to show** (1–50). Choose **List** or **Grid** and whether to include **Featured images** and **Excerpts**.
4. Choose **Preview changes** to check the current settings before saving. When you're ready for visitors to see the view, select **Publish**.
5. Copy the shortcode from the **Shortcode** box or the **Views** list. On the destination page, add a **Shortcode** block, paste the entire shortcode, and publish or update the page. In the Classic Editor, paste it directly into the page content. A shortcode looks like `[tadl_view id="123"]`. Use the ID from your own view.

## Show the next three featured events

1. With **The Events Calendar** active, open **Events → Event Categories**. Create a category named **Featured** with the slug `featured`. Assign it to published events you want listed, including at least one starting today or later. The preset matches this event category.
2. Open **Views → Add New View**, title it “Featured events” and click **Use Featured Events settings**. The preset filters by event category and **Event start date**, starting today in the site's time zone. It sorts by start time, earliest first, and displays up to three events as a grid with featured images and start dates.
3. Choose **Preview changes**, publish the view and embed its shortcode. For a list that drops an event as soon as its start time passes, change **Field comparison** to **Now or later (site time)**.

This preset shows one card per event post. For a recurring series in Events Calendar Pro, the filter uses the start date on the event post. Later occurrences in the series do not qualify it separately.

## Filter and display custom fields

For WordPress content, **Filter by field** lets you combine a field condition with your taxonomy choice. For example, choose an available audience field, **Equals**, and the stored value `adult`. For date fields stored as `YYYY-MM-DD`, choose **Today or later (site time)**. **Now or later (site time)** works with local date-times stored as `YYYY-MM-DD HH:MM:SS`.

To sort by a field, choose **Field as text or ISO date** or **Field as number**, then select the **Sort field**. To print a field alongside each result, select it under **Display field**. If a public field is missing, your site's developer can make it available. [Developer examples](https://github.com/tadl/wp-views#public-wordpress-fields)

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
