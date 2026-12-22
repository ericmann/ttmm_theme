=== These Things Matter — Core ===
Contributors: ericmann
Tags: blocks, block-bindings, newspaper, series, block-theme
Requires at least: 6.7
Tested up to: 7.1
Requires PHP: 8.3
Stable tag: 0.4.5
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Data, blocks, bindings, cron, CLI and migration tooling for the These Things Matter block theme.

== Description ==

These Things Matter — Core owns everything that must survive a theme switch: custom post
meta, taxonomies, queries, block bindings, cron jobs, the `wp ttm` CLI and the classic-content
migration tooling. It renders nothing on its own — presentation lives entirely in the
companion **These Things Matter** block theme, which this plugin's blocks and bindings feed.

Install and activate both the theme and this plugin together; the theme's blocks and template
parts read their data from this plugin's block-binding sources, custom fields and taxonomies,
and several theme patterns bind to `Config::author_name()` and `Config::author_url()` for the
site owner's byline.

== Installation ==

1. Install and activate the **These Things Matter** theme.
2. Upload and activate this plugin.
3. Run `wp ttm seed` (or use the admin Tools screen) to populate demo content, or begin
   publishing directly — every block and template degrades gracefully with no content.

== Changelog ==

= 0.4.5 =
* No change in the plugin's code. Maintenance release: development dependencies updated
  (wp-scripts 38 and the @wordpress packages, @wordpress/eslint-plugin 30, Babel, Playwright
  1.66.1, Playground CLI 3.1.72, jsdom 31.3, eslint-plugin-jest, PHPUnit 9.6.39, WordPress
  7.2 and WP-CLI 3 stubs) and patched for new advisories in parse5, css-what, glob, terser
  and semver; the built editor scripts are rebuilt with them. None of the patched packages
  ships in the zips.

= 0.4.4 =
* The front-page lead is the newest post whose primary section is Technology, Business or
  Security (`lead.sections`), not Technology alone. `GET /ttm/v1/lead` gives the reason as
  `section`; `sections.technology_slug` is gone.

= 0.4.3 =
* Search works with Jetpack's Inline Search as well as its Classic Search: counts come from
  whichever engine Jetpack is using, and a corrected spelling is announced on the server
  ("No results for “privcy”. Showing results for “privacy”.") with the corrected words marked.

= 0.4.2 =
* Search pages are sent with an edge lifetime of one hour (`cache.search_seconds`), never past
  the day boundary, so an edge cache can keep them; no publish purge reaches a search URL.

= 0.4.1 =
* Search: section, year and series counts no longer go missing when Jetpack Search has
  filters of its own (its "Search filters" widget). Jetpack then keeps only its own
  aggregations in the result, so the page asks for its counts in a second request.

= 0.4.0 =
* Search. Four blocks for the search page: `ttm/search-form` (the query set as a headline),
  `ttm/search-filter` (section chips with counts, and a Relevance / Newest sort),
  `ttm/search-facets` (years and series beside the results) and `ttm/search-browse` (the
  sections, when nothing was found). Search URLs take `section`, `yr` and `sort`.
* Results mark the query's words in the headline and excerpt (`ttm/search-title`,
  `ttm/search-dek` bindings); a result whose headline and excerpt don't hold the query shows
  the passage of its text that does.
* Jetpack Search, when its server-side mode answers the search, supplies the ranking and the
  facet counts. Without it WordPress's own search answers the same URLs. Instant Search (the
  overlay) must be off: see docs/DEPLOYMENT.md.
* An empty search (`/?s=`) no longer lists every post.
* Development dependencies updated (the WordPress packages, Playwright 1.65.1, Playground CLI
  3.1.65, jsdom, eslint-plugin-jest, Brain Monkey 2.8.0, wp-cli stubs) and patched for new
  advisories in cross-spawn, ws, minimatch and http-proxy-middleware. None ships in the zips.

= 0.3.16 =
* No change in the plugin's code. Maintenance release: the Playground CLI's isomorphic-git
  (development only, used by the demo check) moves to a release fixed for two path-traversal
  and symlink advisories; Playground CLI 3.1.64.

= 0.3.15 =
* No change in the plugin's code. Maintenance release: development dependencies updated
  (wp-scripts and the @wordpress packages, Babel, Playwright, jsdom, Playground CLI); the
  built editor scripts are rebuilt with them.

= 0.3.14 =
* No change. Theme 0.3.14 lays out Jetpack's comment-subscription checkboxes inline.

= 0.3.13 =
* A series whose parts are all drafts or scheduled (a serial staged ahead of its first
  chapter) no longer reaches a public page: it is not the active serial, is not listed,
  counted or auto-featured, and its own archive features nothing until part 1 is published.
  `SeriesIndex::published()` is the reader-facing row set; `all()` stays for the editor and
  the CLI.

= 0.3.12 =
* Purging follows the save, not the status change: the URL set is collected on
  `wp_after_insert_post`, after the block editor has written the post's categories and meta,
  so the right section archive and feed are purged on publish. A post that is trashed,
  unpublished or deleted outright purges the pretty URL it was served at (`get_permalink()`
  answers `?p=` once it is withdrawn), with the previous URL remembered on `pre_post_update`.
* A Cloudflare purge that fails (transport error, non-200, `success: false`) is logged
  regardless of `WP_DEBUG`, kept in the `ttm_cloudflare_last_error` option and shown to
  administrators until a purge succeeds; before, every failure was silent.
* A commenter whose comment published at once is redirected to `?c=<id>`, a URL the edge
  has never cached, so their first view already shows it.
* `cache.browser_max_age_seconds` (300): `max-age` for browsers is clamped while `s-maxage`
  keeps the edge's day-boundary share. The edge is purged on publish; a reader's browser
  cannot be, and it was holding the front page for up to a day.

= 0.3.11 =
* Comments follow the post's section: Journal entries collect flat reflections (newest first),
  stories and chapters gather reader notes two levels deep (`comments.fiction_depth`), and
  everything else holds a discussion three deep (`comments.depth`). The body class
  `ttm-comments-{discussion|reflections|notes}` and the `ttm/comments-label` binding carry it.
* Moderation runs after core and Akismet and only ever holds a comment they would approve: a
  commenter's comments publish once they have `comments.trusted_after` (3) approved, never on
  fiction. Akismet's form nonce is off, since the page is cached.
* Approving, unapproving, editing or publishing a comment purges its post page and comment feed.
* Comments close by kind (Comments\Closing): `comments.close_days_notes` (30) for fiction,
  `comments.close_days_reflections` (14) for journal entries, `comments.close_days` (365)
  otherwise. Core's "close comments on older posts" setting is held off so the two never stack.
  Body class `ttm-comments-closed` once closed.
* Meta\Layout: a post may pick `single-article`, `single-feature` (article on the photo hero)
  or `single-journal`; Journal entries default to `single-journal`. The tall hero
  (`ttm-journal-long`) follows the photo-hero templates, comments follow the section.

= 0.3.10 =
* A journal entry of `journal.long_words` (600) words or more, or with `journal.long_photos` (3)
  or more image blocks, gets the `ttm-journal-long` body class (the theme's tall journal hero).

= 0.3.9 =
* No plugin changes; version kept in step with the theme.

= 0.3.8 =
* Navigation: a link to the Writing page (`/writing/`) counts as the Writing section link --
  current on Writing posts and the Writing page, labelled with the category's name.
* `wp ttm seed` links Writing in the Sections menu to the Writing page.

= 0.3.7 =
* Book grid: print covers are no longer cropped to 2:3; each keeps its own shape (uncropped
  medium_large rendition).
* Newsletter box title outside series is "New posts by email." (was "The weekly issue.").
* Featured-image captions keep credit links (a, em, strong); `wp ttm seed` stores page
  templates as slugs ("page-series", "default"), not file names, so page saves no longer fail.

= 0.3.6 =
* No plugin changes; version kept in step with the theme.

= 0.3.5 =
* Front-page section cells keep the lead post's dek even when the section is stale (no post in
  a year); the two most recent posts still show with full dates.

= 0.3.4 =
* No plugin changes; version kept in step with the theme.

= 0.3.3 =
* Series part lists: a draft or pending part shows "—" instead of its last-saved date and no
  "Scheduled" label; private posts are never listed on public series pages; the featured-series
  pick ignores parts without a real date.

= 0.3.2 =
* No plugin changes; version kept in step with the theme.

= 0.3.1 =
* `ttm/author-name` takes `{"unlessInTitle": true}`: empty when the site title already names
  the author, so a masthead byline doesn't repeat it.
* Verse of the day: a quotation's own outer quotes are dropped before the block adds its own
  (no more doubled opening quote), and the verse links to its meditation.
* `scripts/live/plan.sh` (kubectl target): the pod fixture directory is owned like wp-content,
  so WP-CLI running as the web user can write the export.

= 0.3.0 =
* Tested on PHP 8.4 and WordPress 7.1.4.
* Cacheable responses add `stale-while-revalidate` and `stale-if-error` (new Config keys
  `cache.stale_revalidate_seconds` and `cache.stale_if_error_seconds`; `0` omits a directive),
  so a CDN can keep serving pages while the origin is unreachable.
* `wp ttm seed` and its reset refuse to wipe content unless `WP_ENVIRONMENT_TYPE` is `local`
  or `development` (staging is now refused, like production).

= 0.2.0 =
* Demo content: a full set of seeded posts, pages and series with CC0/PDM-licensed
  photographs, ready for a Playground blueprint or a fresh install.
* Playground blueprint for one-click evaluation.
* Licence hygiene: GPL-2.0-or-later throughout, an FSF-identical `LICENSE`, and the owner's
  name confined to `Config::author_name()`.
* New `site.author_name`/`site.author_url` Config keys and the `ttm/author-name` block-binding
  source, replacing the hard-coded byline in the footer and both mastheads.

= 0.1.0 =
* Initial release: custom post meta, taxonomies, queries, 19 blocks, block-binding sources,
  cron-driven verse fetching, newsletter provider abstraction, the `wp ttm` CLI and classic
  WXR migration tooling.
