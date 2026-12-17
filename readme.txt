=== Bearius Calendar ===
Contributors: bearius
Tags: events, event calendar, calendar, recurring events, ics
Requires at least: 6.7
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.4.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

A fast, good-looking events calendar for sites with many events. Recurring events, .ics feeds, The Events Calendar import and Event schema.

== Description ==

Bearius Calendar is an events calendar for sites that publish a lot of events: city guides, culture portals, venues, clubs and ticket affiliates. It looks tidy on any theme, even when events come without images, and it stays fast with tens of thousands of dates.

= Fast with thousands of events =

* Dates live in a compact, indexed table, so lists and the month view never run heavy post meta queries.
* A recurring event is one event with a repeat rule. New dates are added ahead automatically as time passes.
* Front-end files load only on pages that show the calendar: one small stylesheet and a tiny deferred script.
* Queries use the object cache when your site has one, and pages stay cacheable.

= Looks good on any site =

* Three views: a list grouped by day, a month grid that turns into a compact grid on phones, and minimal text tiles.
* A different default view for computers, tablets and phones, if you want one.
* Designed to look complete without images, so imports without pictures never look broken.
* Six colour presets, your own colours or colours from your theme palette.
* Light, dark or automatic mode, corner radius and a live preview in the settings.
* Always readable: every colour is checked against its background (WCAG AA) and text is corrected when needed. Theme link and button styles cannot hide calendar text.
* Category colours and status labels for cancelled, postponed and sold out events.

= Event pages =

* A side panel with the date, venue, "Get directions", tickets from up to two sellers, price, "Add to calendar" and "Share".
* A sticky ticket bar on phones and more events at the same venue.
* Every date of a recurring event has its own address, and the page shows the chosen date.
* An optional affiliate notice next to ticket links, with a text for each language.

= Recurring events =

* Daily, weekly on chosen weekdays, monthly (also "the 3rd Thursday" or "the last Friday") and yearly.
* An end date or a number of repeats, skipped dates and extra dates.
* Repeat rules from other calendars are kept exactly, including BYSETPOS, BYMONTH, BYMONTHDAY and EXRULE.

= Import and stay in sync =

* **From The Events Calendar:** events are converted in place, keeping the same ID, address, content, image, comments and SEO data, together with venues, organizers, categories, repeat rules and URL bases. Old addresses redirect. The original data is not changed, so the conversion can be undone.
* **.ics calendars** from a file or an address, imported once or as a subscription checked from every hour to once a week. Add as many subscriptions as you need.
* **From custom fields (ACF and others):** events kept as posts with custom fields (ACF, Meta Box, Pods, JetEngine or plain post meta), also regular posts of an events category, are converted in place. Choose which field holds the date, time, venue, address, price or ticket link, with examples from your newest posts and dates shown as the calendar reads them. Taxonomies become categories, cities, venues or organizers. Addresses can stay the same, and old ones redirect.
* Every import runs in the background in small batches, safe on modest hosting, with progress, pause, a summary and Undo.
* Venues, cities, organizers and categories are matched by name and aliases, so "MTP Hall" and "Hall, MTP" end up as one venue.
* Fields you edit by hand are never overwritten by later imports.
* Optional details from event pages (image, price, ticket link, organizer, status). Images are downloaded only after you confirm you have the rights to use them.
* For each import: index normally, point the canonical to the original, or set noindex.
* **WP All Import:** a "Bearius Calendar" section in step 3 of the import. Works with the free version of WP All Import.

= Search engines and feeds =

* Event structured data (JSON-LD) on event pages.
* An optional fallback image for events without one, used only in structured data and link previews (Yoast SEO, Rank Math, Bearius SEO Light). It never appears on the calendar pages.
* Dates and places in the RSS feed.
* .ics download for single events and a calendar feed for calendar apps.

= Works with your setup =

* Classic and block themes. Block themes get event templates you can edit in the Site Editor.
* Blocks: Events calendar, Upcoming events, Featured events, Events archive and event details (date, venue, tickets, directions, price) for your own event templates.
* Native Elementor widgets, and shortcodes for any other page builder.
* Polylang and WPML for texts in several languages.
* Template files you can copy to your theme and change.

= AI assistants and MCP =

* Abilities API support (WordPress 6.9 and newer), so AI assistants and automation tools can work with the calendar through the MCP Adapter plugin or any other client of the Abilities API.
* Five abilities: calendar status (events, upcoming dates, imports and subscriptions), settings, changing settings, events in a date range and the details of one event, including the next dates of a recurring event.
* Settings are changed with the same checks as on the settings screen, and a dry run shows what would change before anything is saved.
* Every ability checks the permissions of the signed in user: settings need an administrator, events need a user who can edit posts.
* Abilities that only read are offered to MCP clients. Changing settings stays hidden from them until you allow it with the bcal_ability_public filter.
* The abilities only answer requests made to your own site and send nothing anywhere.

= Languages =

Translations into Polish, German, Spanish and French come with the plugin, and translations from translate.wordpress.org are used too: they come first, the bundled files fill in anything missing. The plugin screens follow the language of your profile, and you can choose a different language for them in the settings. Visitors always see the language of the site.

= Privacy =

The plugin does not track visitors, sets no cookies and never contacts a server on its own. See "External services" below for the addresses it connects to when you ask it to.

= Trademarks =

The Events Calendar, Advanced Custom Fields (ACF), Meta Box, Pods, JetEngine, WP All Import, Elementor, Yoast SEO, Rank Math, Polylang, WPML, Google Maps and Apple Maps are trademarks of their respective owners. Bearius Calendar is not affiliated with or endorsed by them; the names only describe compatibility and import features.

== External services ==

The plugin connects only to addresses you enter yourself, and only for imports you start or subscriptions you add:

* **.ics calendars:** the calendar address you enter is downloaded when you import it and on each scheduled check of a subscription.
* **Event pages:** when "details from event pages" is on for an import, the page of each imported event is read for an image, price, ticket link and similar details.
* **Images:** when image download is on and you have confirmed the rights, images of the imported events are saved to your media library.

These requests send nothing about your site or your visitors apart from a user agent with the plugin name and version.

"Get directions" on an event page is a plain link to the map service you choose in the settings. Nothing is loaded from it until a visitor clicks the link. The click opens the map service with the venue name and address:

* Google Maps: [Terms of Service](https://policies.google.com/terms), [Privacy Policy](https://policies.google.com/privacy)
* Apple Maps: [Terms of Use](https://www.apple.com/legal/internet-services/maps/terms-en.html), [Privacy Policy](https://www.apple.com/legal/privacy/)
* OpenStreetMap: [Terms of Use](https://osmfoundation.org/wiki/Terms_of_Use), [Privacy Policy](https://osmfoundation.org/wiki/Privacy_Policy)

The optional "Powered by Bearius" link in the footer is off by default. It is a plain nofollow link to bearius.org and loads nothing.

== Installation ==

1. Go to Plugins > Add New, search for "Bearius Calendar", then install and activate it.
2. A new "Bearius Calendar" menu appears. Open Bearius Calendar > Settings to choose views, colours and addresses.
3. Add events by hand, or import them on the Import tab of the settings.
4. The calendar is ready at /events/ (you can change the address in the settings). To show it on any page, use the "Events calendar" block, the Elementor widget or the `[bearius_calendar]` shortcode.

== Frequently Asked Questions ==

= How do I show the calendar on a page? =

Use the "Events calendar" block, the "Events calendar" Elementor widget or the shortcode:

`[bearius_calendar view="list" count="20" category="concerts" city="poznan"]`

Main attributes: `view` (list, month, tiles), `view_tablet`, `view_phone`, `count`, `category`, `city`, `venue`, `organizer` (slugs or IDs, comma separated), `featured`, `filters`, `switcher` and `title`. For a short list of the next events use `[bearius_upcoming]`.

= Can phones and computers show different views? =

Yes. Choose the default views per device in Settings > General, or per block, widget and shortcode with `view_tablet` and `view_phone`. Pages stay cacheable, because each view is rendered once and the right one is shown by screen width.

= How do I move from The Events Calendar? =

Open Bearius Calendar > Settings > Import. The plugin shows what it found and converts events, venues, organizers and categories in the background. Events keep their IDs and addresses, old URL bases redirect, and the original data is not changed, so you can undo the conversion.

= My events are posts with ACF fields. Can I move them? =

Yes. Open Bearius Calendar > Settings > Import and use "From custom fields". Pick the post type (or regular posts and a category), then choose the field for the start date and any other details you have. The plugin suggests a mapping and shows examples from your posts. Events are converted in place, keep their IDs, content and SEO data, and the conversion can be undone. Your original fields stay untouched.

= Can I import from Google Calendar, Outlook or another site? =

Yes, from any calendar that offers an .ics address. In Google Calendar it is the "Secret address in iCal format" in the calendar settings. Add it as a subscription and new and changed events arrive on their own.

= Does it work with WP All Import? =

Yes, including the free version of WP All Import. In step 3 of an import, open the "Bearius Calendar" section and map dates, venue, tickets and the other fields. Venues, cities and organizers are matched by name and aliases.

= My events have no images. Will the calendar look empty? =

No. Every view is designed to look complete without images. You can also set a fallback image that is used only for search engines and link previews.

= Does it work with dark themes? =

Yes. Choose light, dark or automatic mode (follows the visitor's system setting), each with its own colours, or "Theme" mode, which makes the calendar transparent and uses the text colour of your theme.

= Can I change the templates? =

Copy any file from the plugin's `templates` folder to `your-theme/bearius-calendar/` and edit the copy. In block themes you can also edit the event templates in the Site Editor.

= Will it slow down my site? =

Files load only on pages that show the calendar. Dates come from an indexed table, results are cached when an object cache is available, and images use sizes that already exist, so no new sizes are generated.

= What happens to my data when I delete the plugin? =

Your events always stay. Settings and the date index stay too, unless you switch on "Clean up when deleting the plugin" in Settings > Advanced.

= Does the plugin add a link to my site? =

Only if you turn it on. The "Powered by Bearius" link is off by default.

= Can an AI assistant work with the calendar (MCP)? =

Yes, on WordPress 6.9 and newer. Install the MCP Adapter plugin, connect your AI assistant to your site as a user with the right permissions, and it can read the calendar status, the settings and your events. Each request runs as that user, with the same permissions as the matching admin screens.

Changing settings is not offered to MCP clients by default. To allow it, add this to a small plugin or your theme:

`add_filter( 'bcal_ability_public', function ( $public, $name ) { return $public || 'bearius-calendar/update-settings' === $name; }, 10, 2 );`

== Screenshots ==

1. Calendar views: a list grouped by day, a month grid and tiles, with category filters.
2. The event page: date, venue, directions, tickets, Add to calendar and Share in one side panel.
3. Recurring events: one event with a repeat rule, skipped dates and extra dates.
4. Appearance: colour presets, light and dark mode and a contrast check of every colour.
5. Import from custom fields (ACF and others), with examples from your posts.
6. Imports and subscriptions with progress, a summary and Undo.

== Changelog ==

= 1.4.0 =
* Fixed: the month navigation ends at the first and the last month with events, separately for the whole calendar and for every venue, city, category and organizer. Crawlers could follow the arrows through the centuries and load a new page for every month. The current month is always available, also when it is empty.
* New: months outside that range, wrong dates, unknown views and page numbers past the end answer with a short 404 page before any event is loaded. The bcal_short_not_found filter brings back the 404 page of the theme.
* New: setting "Past months visitors can browse" (General > Lists). 0 means back to the first event.
* Improved: list and tiles addresses no longer carry the month, which they never used. Old addresses of this kind redirect to the address without it.
* Improved: calendar pages opened with a view, month, day, page or filter in the address are marked noindex, follow through the robots tag of WordPress, so it is never printed twice. Event pages are not affected.
* Improved: rel="nofollow" also on the view switcher, category chips, pagination and the links that clear a filter.
* Improved: the date ranges are kept in a small table. New events open their months at once; everything else is recounted in the background, once per import.
* For developers: add-ons with their own address parameters can register them with the bcal_request_params filter, and views can declare uses_month.

= 1.3.0 =
* New: Abilities API support (WordPress 6.9 and newer). AI assistants and MCP servers can read the calendar status (events, upcoming dates, import and subscriptions), read and change the settings with the same checks as the settings screen (with a dry run), list events in a date range and read the details of an event. Every ability checks the user's permissions; abilities that change data are not public unless the bcal_ability_public filter says so.
* Tested with WordPress 7.2.

= 1.2.0 =
Brings together everything since 1.1.0:
* New: import from custom fields (ACF, Meta Box, Pods, JetEngine and others) and regular posts, with field mapping, examples from your posts, URL bases kept, redirects and Undo (1.1.0).
* New: after a conversion the old post type and its taxonomies leave the admin menu, and bcal_is_converted() tells themes and plugins about it (1.1.1).
* New: the affiliate notice can also appear on event lists with ticket buttons (1.1.4).
* Improved: the Automatic colour mode follows the light or dark version of the site, and text outside the calendar cards uses the theme text colour (1.1.3, 1.1.6).
* Security: stricter handling of imported names, unpublished events in shortcodes, blocks and widgets, and dates saved through the REST API (1.1.2, 1.1.5).
* New: screenshots of the main screens on the plugin page.

= 1.1.6 =
* Fixed: category chips and the month arrows keep the calendar text colour. Since 1.1.3 they could take the theme text colour and become hard to read on a dark calendar background.
* Improved: days of the neighbouring months in the month view are faded less, so they stay readable.

= 1.1.5 =
* Security: skipped and extra dates of an event keep a strict date format also when they are saved through the REST API, and the event editor escapes quotes in values it builds. A user who may edit events could otherwise store a value that ran script in the editor of another user.

= 1.1.4 =
* New: the affiliate notice also appears on event lists (list and tiles views) that show ticket buttons - once per list, above or below it. Settings > Affiliate notice > On event lists.

= 1.1.3 =
* Improved: the Automatic colour mode follows the light or dark version of the site, not only the system setting. Known theme switches (data-theme, Bootstrap, Tailwind, Twenty Twenty-One, WP Dark Mode, Flavor Core) work without delay, and the real page background is checked for any other theme or a dark section on a light page.
* Improved: text outside the calendar cards (event title, description, headings, upcoming list) uses the theme text colour, so it stays readable whatever colours the cards have. Accent text there is checked against the page background.
* Improved: the colour mode is now the first setting, followed by the accent and separate light and dark colour sets that show only when the mode uses them.
* Changed: contrast correction is always on.

= 1.1.2 =
* Security: names from imported calendars (titles, venues, organizers, addresses) are decoded before tags are removed, so encoded HTML in a feed can no longer turn into markup.
* Security: the [bearius_event] and [bearius_event_part] shortcodes, the event blocks and the page builder widgets show only published events. Drafts, scheduled and private events appear only to users who may read them.

= 1.1.1 =
* Improved: after a conversion from custom fields, the old post type and its taxonomies also leave the admin menu, so no empty duplicate menu stays next to the calendar.
* New: bcal_is_converted() tells themes and plugins that their own event post type was converted and handed over to the calendar.

= 1.1.0 =
* New: import from custom fields (ACF, Meta Box, Pods, JetEngine and others) with field mapping, examples from your posts, URL bases kept and Undo.
* New: regular posts can be converted too, with redirects from their old addresses.
* New: ready mapping for the Flavor Core theme, converted with one click.
* New: translations into Polish, German, Spanish and French included.
* Security: addresses of imported calendars, event pages and images are checked on every redirect; local, private, link-local and reserved networks are refused.
* Security: password protected events no longer show their text in lists, structured data or calendar files.
* Improved: import summaries count each venue, organizer and category once.
* Improved: when several imports are undone, the newest goes first.
* Improved: lists show at most 200 events per page.

= 1.0.0 =
* First public release.

== Upgrade Notice ==

= 1.4.0 =
Stops crawlers from loading endless empty months. Recommended for every site. If you use Bearius Calendar Pro, update it to 1.3.0 as well, after this plugin.

= 1.3.0 =
AI assistants can read the calendar status, settings and events through the WordPress Abilities API and MCP (WordPress 6.9 and newer). Nothing changes on your pages.
