# TADL Views user guide

A view is a saved list or grid you can place on more than one page. Each view has its own source, settings and shortcode. You might build an alphabetical resource directory, a grid of staff picks for a particular audience, or a list of articles from another site's feed. Edit a view once to change it everywhere it appears.

## Install TADL Views

Install and activate TADL Site Versions before installing or updating TADL Views. [TADL Site Versions catalog page](https://wordpress.tools.tadl.org/plugins/tadl-site-versions)

Download the release ZIP from the [TADL Views catalog page](https://wordpress.tools.tadl.org/plugins/tadl-views). In WordPress, open **Plugins → Add New Plugin → Upload Plugin**, choose the ZIP, select **Install Now**, then **Activate Plugin**.

## Create and embed a view

1. Open **Views → Add New View** and give the view a descriptive title.
2. Under **Source**, choose **WordPress content** for posts, pages or a public content type added by another plugin. Choose the **Content type**. To narrow results, choose a **Taxonomy** and enter its **Term slug**. You can also enter part of the name, choose **Find terms**, pick a result, and choose **Use selected term**.
3. Set the order and item count. Choose **List** or **Grid**. For a grid, choose **Grid columns** (1–6). **Items to show** sets the total, so 9 items in 3 columns fill 3 rows on desktop. A grid uses at most 2 columns on tablets and 1 on phones.
4. Under **Fields**, add the pieces you want each result to display. Use **Move up** and **Move down** to change their order within each card, or **Remove** to leave a field out.
5. Choose **Preview changes** to check the current settings before saving. When you're ready for visitors to see the view, select **Publish**.
6. Copy the shortcode from the **Shortcode** box or the **Views** list. On the destination page, add a **Shortcode** block, paste the entire shortcode, and publish or update the page. In the Classic Editor, paste it directly into the page content. A shortcode looks like `[tadl_view id="123"]`. Use the ID from your own view.

## Build a news listing

Choose **WordPress content → Posts**, sort by **Date** in **Descending** order, and choose **List**. In **Fields**, start with **Title** and add **Author**, **Published date**, **Categories**, **Excerpt**, and **Read more link**. Each field appears in the order you set. Categories link to their term archives. For an announcements page, select your announcements category under **Taxonomy** and **Term slug** to narrow the results.

Choose a date format on the date field and enter an optional label on any field, such as `By` on Author. To change the final link into a button, open its settings, choose **Format → Button**, and set the link text. The title, placement and number of results can differ on each saved view.

## Build a Featured Resources grid with provider buttons

1. With TADL EResources active, open **Resources → Add Resource**. Enter the title, choose a featured image for the logo, and enter the provider address in **Destination URL**. Publish each resource you want to feature.
2. Under **Views → Add New View**, choose **WordPress content → Resources** and **Grid**. Choose **Hand-picked items** to arrange a curated set, or let the view list matching resources automatically.
3. In **Fields**, keep **Featured image** and **Destination URL** in that order. Remove **Title** if you want just a logo and a button. Under **Image display**, choose **Original proportions**. The grid centers the logos vertically within each row and lines up the bottom edges of the buttons, even when a button label wraps.
4. On **Destination URL**, choose **Format → Button** and **Button alignment → Center**. With TADL EResources 0.2.0 or later, select **Use for link text → Resource link text**. On each resource you can enter its own **Link text**, such as `Open the archive`. If you leave it blank, the view uses the resource title. Choose **Item title** to always use the resource name, or **Custom text** to give every button the same caption.
5. Set **Button width → Full width** for a button that spans the card. Under **Button appearance → Custom**, choose background and text colors. Set the font size, line height, padding, border width and corner radius in pixels. A border width of `0` removes the border, and a corner radius of `0` gives the button square corners. Open **Hover appearance** to choose a different background or opacity when a visitor points at the button.
6. Open **Featured image → Image links to**. The default for TADL EResources is **Destination URL**, so the logo and the button open the same provider, even when the card also shows the resource title. Choose **Resource page** to link the logo to the library’s description, or **No link** to leave it unlinked. Preview and publish. If a resource’s destination is empty, its logo still displays.

Add **Excerpt** between the image and button for a short description, or use **Body** for the full description. [TADL EResources guide](https://github.com/tadl/tadl-eresources/blob/main/USAGE.md)

## Show the full body on a card

For **WordPress content**, choose **Body** under **Fields → Add field**. Move it to where you want the full description to appear. Open the **Body** settings and choose **Text alignment → Center** to center the text.

Body keeps formatting such as paragraphs, links and lists. It omits Query Loop blocks, Post Content blocks and embedded shortcodes. To include a provider button, add **Destination URL** as its own field.

### Check the embedded view

Add alternative text in the Media Library for informative featured images. If you use the first image in the body as a fallback, add its alternative text in the post. For JSON and database sources, map the image description. For feeds that supply only an image URL, use informative images only when the surrounding content provides the same information.

Use link captions that describe where a visitor will go. TADL Views includes the item title in the accessible name when a native link or button uses a different caption. In custom buttons, the preview uses a readable text color when the configured colors have insufficient contrast and keeps an unsafe hover fade opaque.

Check the published page with your theme in place. Tab through the links, confirm the focus indicator stays visible, and enlarge the page to check that the cards still fit.

## Show the next three featured events

1. Choose **WordPress content** and the **Events** content type from The Events Calendar. Select the event category taxonomy and enter the slug of the category you use for featured events.
2. Set **Filter by field** to **Event start date** and **Field comparison** to **Today or later (site time)**. For a list that drops an event as soon as its start time passes, choose **Now or later (site time)**.
3. Set **Order by** to **Field as text or ISO date**, **Sort field** to **Event start date**, and **Order** to **Ascending**. Set **Items to show** to `3` and choose **Grid**.
4. Arrange **Featured image**, **Title**, and **Event start date** in **Fields**. On the start date, leave the label empty and select **Format → Weekday, date and time** for a line such as `Tuesday, Dec 1st, 10:30am`. All-day events show the date alone. Choose **Preview changes** to check the result before saving.

The view shows one card per event post. When you use **Today or later** or **Now or later** with an event start or end date, the view uses the first occurrence that passes the filter for recurring events in Events Calendar Pro. The card shows that occurrence’s date and links to it.

## Build a hand-picked resource grid

To arrange an existing WordPress view, first set **Items to show** to include the entries you want. Choose **Arrange current results** to load those entries into **Display order** using the current filters and sort. Select a title and use **Move up** or **Move down**, or use **Reverse order** to flip the whole list. Preview the sequence and select **Update** to save it. You can add further items by title as the collection grows.

1. Choose **WordPress content → Pages**, then **Content selection → Hand-picked items**. Paste page IDs into **Selected IDs** in the order visitors should see them, or use **Find by title** and **Add to selection**. To change the sequence, select an item under **Display order** and use **Move up** or **Move down**.
2. Leave **Selection limit** set to **All selected items** to show every eligible page in your selection of up to 250 items. To cap the grid, choose **Limit the number of items** and set **Items to show**. Both settings respect publication status and the view’s filters. A missing or unpublished page does not use up a slot.
3. Choose **Grid** and add **Featured image**. For Pages, **Image links to** defaults to **Item link when title is hidden**. Choose **Item page** to link the image even when the title is visible. **Image display → Original proportions** keeps a logo’s shape. Enable the image fallback to use the first image in the page content when there is no featured image.

## Filter and display custom fields

For WordPress content, **Filter by field** lets you combine a field condition with your taxonomy choice. For example, choose an available audience field, **Equals**, and the stored value `adult`. For date fields stored as `YYYY-MM-DD`, choose **Today or later (site time)**. **Now or later (site time)** works with local date-times stored as `YYYY-MM-DD HH:MM:SS`.

To sort by a field, choose **Field as text or ISO date** or **Field as number**, then select the **Sort field**. Add as many available custom fields as you need up to the view’s limit of 32 fields. Each field has its own label and format. If a public field is missing, your site's developer can make it available. [Developer examples](https://github.com/tadl/tadl-views#public-wordpress-fields)

Leave the label empty to display just the value. For an ISO date or date-time, **Format** offers the site's standard formats and a **Custom** option. Enter a WordPress format such as `l, M jS, g:ia`. **Date-only format** lets you choose how all-day events and values without a time appear. [WordPress date and time formats](https://wordpress.org/documentation/article/customize-date-and-time-format/)

## Use a feed, JSON API or database source

An administrator can open **Views → Sources → Add Source**, name a source and enter its final public HTTPS address in **Endpoint URL**. Choose **RSS or Atom feed** for an RSS 2.0 or Atom feed. TADL Views reads its standard fields automatically.

For **JSON API**, map the fields from one item in the response. For example, a programs feed might return this response.

```json
{"events":[{"name":"Storytime","details":{"url":"https://example.org/storytime"}}]}
```

Enter `events` in **List path**, `name` in **Title field** and `details.url` in **Link field**. Leave **List path** empty when the response itself is an array. Add **Excerpt field**, **Image field** or **Date field** when available. Use absolute links for item and image URLs, and an ISO date or date-time for sorting.

Under **Additional display fields**, give each extra value a short label and the JSON path to its value, such as `Audience` and `details.audience`. These labels appear in the view’s field picker. You can rename a label or update its path while keeping the same field in existing views.

Publish the source, then select it by name in your view's **Source** menu. Developer-configured database sources appear in the same menu. Choose title or date order and the number of items. Remote data refreshes about every ten minutes and up to the first 250 feed or API items are considered. To limit results to a category or date range, choose an endpoint or database view that returns the intended records. [Database source example](https://github.com/tadl/tadl-views#database-sources)

After the first request, visitors can see the previous results while WordPress refreshes them through WP-Cron. The plugin discards results after one hour, or immediately if you change the source settings or unpublish it. To request fresh data yourself, edit the published source, check **Refresh data now when updating this source** and click **Update**.

## Check for plugin updates

Open **Dashboard → Updates → Check again**. When TADL Views appears, select it and choose **Update Plugins**. For automatic updates, open **Plugins → Installed Plugins** and select **Enable auto-updates** beside TADL Views.
