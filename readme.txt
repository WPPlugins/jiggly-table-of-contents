=== Jiggly Table of Contents ===
Contributors: jigglysoftware
Tags: table of contents, toc, headings, anchor links, seo
Requires at least: 6.6
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.3.1
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

A table of contents for posts and pages with automatic placement, a block, a shortcode, and multilingual anchor IDs.

== Description ==

Jiggly Table of Contents can split a long list into two or three columns, read headings that page builders render, and show or hide itself by device. It adds the list at display time, so showing it never changes saved posts.

* Twelve placement choices: top, around the first or second heading, after paragraphs or the first image, bottom, floated left or right, or manual.
* A block (with color and spacing controls) and a shortcode, with exactly one table of contents per post.
* A full sidebar widget with controls for sticky behavior, current heading highlighting, numbering, minimum headings and phone collapse.
* A compact sidebar widget that shows top-level links in a collapsed list for narrow areas.
* A button in the classic editor toolbar that inserts the shortcode.
* A block editor preview that updates with headings.
* Recognizes rendered heading output from Divi 4, Divi 5, WPBakery, Beaver Builder, Bricks, Elementor, Avada, Oxygen, Visual Composer, YOOtheme Pro and SeedProd.
* Add a cached, nested sitemap with [jiggly_toc_sitemap], including public post type, depth, ordering, exclusion and date controls.
* Choose whether the table of contents appears on phones, tablets and desktops.
* Yoast SEO and Rank Math table of contents blocks are tested with fixtures for preserved markup, reused heading ids and schema suppression.
* Optionally count table of contents link clicks on your own site. Counting is off by default, stores only page, heading and day, and sends nothing elsewhere.
* Optional reading time, two or three responsive columns, minimum word rules, nofollow links and Show more for long lists.
* Customize anchor format, width, logical alignment, font size and nesting, and hide or rename headings in the block.
* List spacing, borders, title and bullet colors, gradients, editable Show and Hide text and heading anchors.
* A four-step setup wizard, live settings preview and instant Advanced settings search.
* Native collapsible list built on the browser's own details element. The basic list needs no JavaScript.
* Readable multilingual anchor ids. Existing ids stay unchanged for inbound links.
* Desktop and mobile jump offsets for sticky headers.
* Optional sticky list on large screens with a top offset, in sidebar or column placement only.
* Current heading highlight, CSS smooth scrolling, automatic dark mode, and assets only where a list shows.
* Five looks, six color themes, custom colors (title, hover, visited too), title and item size and weight, title HTML tag, numbered (48 styles) or bulleted lists.
* Chevron, plus and minus, or caret icons for the collapsible title.
* Optional back-to-contents link with a custom label and RTL-aware position.
* AMP-safe output that loads no plugin JavaScript.
* Skip headings by CSS class, HTML id, exact text or star wildcard.
* Choose the heading levels, the minimum number of headings and the content types.
* Optional structured data describes the table of contents links to search engines.
* Optional data-nosnippet keeps the table of contents out of search snippets.
* Optional full address links, a list without links, and a no headings note.
* A warning and preview before automatic placement is used on pages.
* Advanced mode adds per-post placement, minimum headings, title, open state, sticky, heading level, skipped text and heading id choices.
* Switching from another plugin? Turn on old shortcodes (toc, ez-toc, lwptoc, joli-toc and the Joli block) to keep existing posts working.
* Export and import settings, with a preview.
* Migrate Easy TOC, LuckyWP or Joli settings, with undo.
* Convert Yoast SEO, AIOSEO, Rank Math or Ultimate Blocks list blocks after a preview, with undo.

= Multilingual =

Front end labels register with WPML and Polylang. TranslatePress and Weglot can translate the escaped output. Navigation follows the current locale and preserves RTL handling.

= Developer API =

Filters: jiggly_toc_settings, jiggly_toc_should_display, jiggly_toc_processed, jiggly_toc_headings, jiggly_toc_html, jiggly_toc_anchor_id, jiggly_toc_schema, jiggly_toc_is_amp, jiggly_toc_nosnippet and jiggly_toc_can_list_post. Shortcode: [jiggly_toc title="" levels="2,3" preset="card" auto_dark="1" open="1" numbering="0" sticky="1" scroll_spy="1" min_headings="2" mobile_collapse="1" skip="Related*|Share" width="420" align="center" font_size="small" flat="0" columns="2" show_more="8" class="my-toc"]. [jiggly_toc_post post_id="12"] lists another post. Block: jiggly-toc/table-of-contents. Post meta: _jiggly_toc_disable, _jiggly_toc_position, _jiggly_toc_min_headings, _jiggly_toc_title, _jiggly_toc_collapsed, _jiggly_toc_sticky, _jiggly_toc_levels, _jiggly_toc_exclude.

It skips posts it sees are restricted (common membership plugins, Jetpack; all with MemberPress). Refuse others with jiggly_toc_can_list_post. Where a heading is unsure, its link opens the post.

jiggly_toc_nosnippet returns off, toc or toc_and_labels. Any other value becomes off.

On WordPress 6.9 or later, this plugin registers abilities with the WordPress Abilities API, so an assistant you connect yourself (with the MCP Adapter plugin and an application password) can read and change its supported settings. The plugin sends nothing to any outside service for this.

== Screenshots ==

1. A table of contents on a post with the Ocean color theme.
2. The block editor with the block selected.
3. A sticky sidebar list with the current heading highlighted.
4. Easy mode settings with the Color theme card and the live preview.
5. A long list in two columns with a Show more button.
6. The setup wizard and the Easy Table of Contents migration preview.

== Installation ==

1. Upload the plugin folder to /wp-content/plugins/ or install the zip from Plugins > Add New > Upload Plugin.
2. Activate Jiggly Table of Contents.
3. Go to Jiggly > Table of Contents, pick a placement and a style, and save.

== Frequently Asked Questions ==

= Will it change my posts? =

No. Anchor ids and the list are added at display time. Only the block conversion tool writes, after you select posts and confirm a preview.

= Can I put the table of contents in a specific place? =

Yes. Choose the top, around the first heading, after paragraphs, floated left or right, or the bottom. You can also use the block or shortcode. Manual placement replaces automatic placement, and the heading minimum still applies.

= A heading is missing from the list, or the rest of the page is skipped =

Headings inside a skipped class, default no-toc, are omitted. Close that element or later headings can also be omitted.

= Why is there no table of contents on my home page or archive? =

By design. It appears on single posts and pages, and the block and shortcode also work on a static front page.

= Does it work with a paginated post (the nextpage tag)? =

Yes. By default, each page lists its own headings. Turn on Combine paginated posts to list headings from every page and link each heading to the page that holds it.

= Can I use the block inside a site template? =

Not yet. In this release the block lists the headings of post content, so place it in the post. Template placement is planned for a later release.

= I use another TOC plugin. Will my shortcodes still work? =

Yes, if you turn on old shortcodes (toc, ez-toc, lwptoc, joli-toc and the Joli block).

= Can I hide it on one post? =

Yes. Each post has a box to hide it. In Advanced mode, the box can also change its placement, minimum headings, title, initial state and sticky behavior.

= Does it add JavaScript? =

The list needs none. A small script handles phone collapse, back-to-contents, highlighting and sticky headers. AMP requests never load plugin JavaScript.

= Which sidebar widget should I use? =

Use Table of Contents for a full nested list. Use the compact widget for top-level links in a collapsed narrow list, with optional extra links under Show all.

= Which page builders are recognized? =

The builders named in the Description, from the headings they render. You can turn detection off in Advanced settings.

= What does Count link clicks store? =

When on, it stores only aggregate page, heading and day values on your own site. It stores no visitor identifiers and sends nothing elsewhere. It is off by default. Turning it off stops counting, and Clear counts removes the stored values. On a page cached longer than about 12 hours, visitor clicks may not be counted until the cache refreshes.

= Does it work with Yoast SEO and Rank Math table of contents blocks? =

Compatibility is tested with fixtures. Their table of contents markup stays unchanged, existing heading ids are reused and Jiggly schema is suppressed when either tested block is present.

= What accessibility support is included? =

* Navigation landmark and label: Supported. A named nav contains native lists and links.
* Keyboard order and expanded state: Supported. Native details, summary and anchors follow document order.
* Focus visible: Supported. Summary and links have explicit focus outlines.
* Target size 24 px: Partial. The return link is padded, but table links depend on theme line height.
* Reduced motion: Supported. Smooth scrolling respects reduced motion.
* Preset and dark mode contrast: Partial. Defined presets have set colors, while inherited or custom colors depend on the theme.
* Right-to-left layout: Partial. Reading order and fixed controls use logical placement, but the transparent preset has a left border.
* Zoom to 400 percent: Partial. Content wraps, but the surrounding theme controls full page reflow.
* Back-to-contents screen reader name: Supported. Translated link text provides the name.

== External services ==

This plugin can play a short overview video on its Plugin Overview settings tab. The video file is stored on my-media.org, the video host run by Jiggly Software, and is delivered by Bunny CDN (jiggly-media.b-cdn.net). Nothing is loaded until you press play. When you press play, your browser requests the video file from Bunny CDN, which receives your IP address, browser details and your site's address (the browser sends it as the referrer), as with any web request. No cookies are set and no site content or settings are sent. The poster image and captions are included in the plugin.
The Jiggly > Overview screen can also play a tour of the Jiggly plugin framework (jiggly-framework-overview), delivered the same way when you press play. Visitors never load these admin videos.
The bundled framework includes a YouTube player that these screens and lists do not use. YouTube terms: https://www.youtube.com/t/terms and privacy: https://policies.google.com/privacy
Bunny CDN terms: https://bunny.net/tos/ and privacy policy: https://bunny.net/privacy/
Jiggly Software terms: https://jigglysoftware.com/terms-of-service/ and privacy policy: https://jigglysoftware.com/privacy/

== Changelog ==

= 1.3.1 - 2026-12-27 =
* New: preview, convert and undo table of contents blocks from four other plugins.
* New: more spacing, border, title, bullet and background options, and editable toggle text.
* New: measure the jump offset from a chosen element, edit anchors in the block, and links back after dividers.

More in changelog.txt.

== Upgrade Notice ==

= 1.3.1 =
Convert other table of contents blocks, and new spacing, border, title and offset options.
