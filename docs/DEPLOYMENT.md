# Deployment and caching configuration

The site is meant to behave like a static site: Cloudflare caches whole pages at the edge, Batcache caches whole pages at the origin, and nothing on a page depends on who is looking at it or on the moment it was rendered, except the date, which the cache lifetime is computed around. This document is the production configuration that makes that true. The plugin behaviour it relies on is specified in `docs/SPEC.md §3.2` and `§6.10`.

## 1. What the plugin does on its own

- Sends `Cache-Control: public, max-age=N, s-maxage=N, stale-while-revalidate=60, stale-if-error=604800` on anonymous front-end responses, where `N` is the number of seconds until the next local **midnight** or the next local **06:00** (`cache.verse_boundary_hour`), whichever comes first, clamped to `[60, 86400]`. Feeds get one hour. Search pages get one hour too (`cache.search_seconds`), or less when the boundary is nearer, because no purge reaches a search URL; feeds and `ttm/v1` REST responses carry the same two stale directives. Logged-in and admin requests get `no-store`, never a stale directive.
- The stale directives (`cache.stale_revalidate_seconds`, `cache.stale_if_error_seconds`; `0` omits either) let the edge answer from its last good copy while it refetches, and keep serving pages for up to a week when the origin is unreachable (a home network or power outage). A stale page shows yesterday's masthead date until the origin returns; that is the intended trade.
- Sets `$batcache['max_age']` to the same `N` when Batcache is present.
- Fires `ttm_purge_urls` with the affected URLs when a post is published, updated, unpublished or scheduled, when the verse is fetched, and when series, books or settings change. The affected set is: the front page, the post URL, every section archive the post is in, its series archive, `/series/`, `/writing/` when relevant, and the relevant feeds.
- Purges those URLs through the Cloudflare API when `TTM_CLOUDFLARE_ZONE_ID` and `TTM_CLOUDFLARE_API_TOKEN` are defined.
- Renders no nonces, no user-specific markup, and makes no front-end network requests. The newsletter form is Jetpack's (posts to WordPress.com) or a stateless HMAC-tokened form.

Nothing below is required for the site to work; it is required for the site to be fast and correct at scale.

## 2. Constants (`wp-config.php`)

```php
define( 'WP_ENVIRONMENT_TYPE', 'production' );   // wp ttm seed refuses to run
define( 'DISABLE_WP_CRON', true );               // run cron from the system, see §6
define( 'TTM_CLOUDFLARE_ZONE_ID', '…' );
define( 'TTM_CLOUDFLARE_API_TOKEN', '…' );       // token scoped to Zone → Cache Purge only
// define( 'TTM_NEWSLETTER_API_KEY', '…' );      // only for the custom-url provider
```

Never put these in the options table or a committed file. Use the host's secrets mechanism or a file outside the web root that `wp-config.php` includes.

## 3. Cloudflare

The live site already uses Cloudflare with the Cloudflare WordPress plugin and **APO** (Automatic Platform Optimization); the `cf-edge-cache: cache,platform=wordpress` response header shows it. The k3s relaunch replaces APO with explicit **Cache Rules** (below) that take the edge TTL from the origin's `Cache-Control`, so the midnight/06:00 boundary and the stale directives (§1) apply at the edge; turn the plugin's APO toggle off. The Cloudflare plugin still purges on publish, and the `ttm-core` purge adapter is additive: it purges the archive and hub URLs the plugin does not know about (series pages, the Writing page, section feeds) and the front page after the verse refresh. Both use one token scoped to Zone → Cache Purge.

Settings to verify in the dashboard:

| Setting | Value | Why |
|---|---|---|
| Caching → Configuration → Browser Cache TTL | **Respect Existing Headers** | The origin computes the midnight boundary; a fixed TTL would show yesterday's masthead date and "Today" labels. |
| Cache Rules | Cache everything for `eric.mann.blog/*`, Edge TTL "Use cache-control header from origin", bypass when cookie contains `wordpress_logged_in`, `wp-postpass`, `wordpress_sec` or `comment_author`, or when path starts with `/wp-admin`, `/wp-login.php`, `/wp-json/wp/`, `/wp-cron.php` | Same behaviour as APO, explicit. The origin also answers `no-store` to a commenter (cookie or `?unapproved=`), so a page with their name pre-filled or their held comment is never stored; the bypass is belt and braces. Edge TTL must stay "from origin" for that `no-store` to count. |
| Cache Rules | Also cache `/wp-json/ttm/v1/*` with origin TTL | These endpoints are public and carry the same computed headers. |
| Tiered Cache | On | Fewer origin hits after a purge. |
| Rules → Redirect Rules | `/category/politics/*` → `/category/opinion/politics/$1` (301) plus anything `wp ttm migrate:redirects` printed | Politics fold, `MIGRATION.md §2.2`. |
| Rules → Transform → Response headers | `Strict-Transport-Security`, `X-Content-Type-Options: nosniff`, `Referrer-Policy: strict-origin-when-cross-origin`, `Permissions-Policy: camera=(), microphone=(), geolocation=()`, and a `Content-Security-Policy` allowing `'self'`, Jetpack's stats/subscribe endpoints, and `data:` fonts | The plugin sets no security headers by design; the edge does. |
| Speed → Optimization | Rocket Loader **off**, Auto Minify off | The theme ships one tiny script and one small stylesheet; rewriting them adds risk and nothing else. |
| Purge | Custom purge by URL is what the adapter uses; "Purge everything" once at cut-over | |

API token: create one with the single permission **Zone → Cache Purge → Purge** on this zone only.

## 4. Batcache at the origin

[Batcache](https://github.com/Automattic/batcache) stores whole rendered pages in the object cache so the origin survives a Cloudflare miss storm (after a purge, or for long-tail URLs).

1. Install a persistent object cache. Memcached (`wp-content/object-cache.php` from [Automattic/wp-memcached](https://github.com/Automattic/wp-memcached)) is the reference pairing; Redis with an `object-cache.php` drop-in that supports `wp_cache_add` semantics also works.
2. Copy Batcache's `advanced-cache.php` to `wp-content/advanced-cache.php` and `batcache.php` to `wp-content/plugins/batcache.php` (or as an mu-plugin, for the automatic post-save invalidation).
3. `define( 'WP_CACHE', true );` in `wp-config.php`.
4. Configure at the top of `advanced-cache.php` or in `wp-config.php` before it loads:

```php
$batcache = array(
    'max_age'  => 300,      // overridden per request by ttm-core to the midnight/06:00 boundary
    'times'    => 2,        // cache after 2 hits in 'seconds' window; keeps rare URLs out of memcached
    'seconds'  => 120,
    'group'    => 'ttm',
    'unique'   => array(),  // nothing varies by device; the theme is responsive
    'headers'  => array(),  // Cache-Control is added by ttm-core, not Batcache
    'cache_redirects' => true,
    'ignored_query_args' => array( 'utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content', 'fbclid', 'gclid' ),
);
```

Batcache skips requests with WordPress auth or comment cookies and skips `POST`, so admin, previews and the newsletter handler are unaffected. `ttm-core` sets `$batcache['max_age']` on `init` to match the edge TTL, so the two layers expire together.

Verify: `curl -sI https://eric.mann.blog/ | grep -i -E 'cache-control|cf-cache-status'` twice; the second response should be a Cloudflare `HIT`; behind it, Batcache adds no header by default, so check memcached stats or temporarily enable `$batcache['debug'] = true` (adds an HTML comment).

## 5. Web server

- PHP 8.5 (CI also covers 8.3 and 8.4; older branches are end-of-life and unsupported), OPcache on, `opcache.validate_timestamps=0` on production deploys that restart PHP-FPM.
- `plugins/ttm-core/build/` must exist on the server (built by CI or on deploy). The theme needs no build step.
- Redirect `/category/writing/` → `/writing/` (301) if you want a single canonical URL for the Writing page (both render the same template).
- Serve `themes/ttm-theme/assets/fonts/*.woff2` with a long `Cache-Control: max-age=31536000, immutable`; Cloudflare's default for fonts is fine.

## 6. Cron

With `DISABLE_WP_CRON` true, run WordPress cron from the system so the 05:00 verse fetch does not depend on a visitor arriving:

```cron
*/5 * * * * cd /var/www/eric.mann.blog && wp cron event run --due-now >/dev/null 2>&1
```

The verse job (`ttm_verse_fetch`) runs at 05:00 site time and retries once at 07:00 on failure; the front page is purged after a successful fetch. `wp ttm verse log` shows the last 20 attempts; Settings → These Things Matter → Verse shows the same plus a "Fetch now" button.

## 7. Feeds and REST under caching

- Feeds carry `max-age=3600`; Jetpack and RSS readers tolerate that.
- `/wp-json/ttm/v1/*` is read-only and carries the computed page TTL; it is safe to cache at the edge.
- Core REST (`/wp-json/wp/v2/*`) is used by the editor and Jetpack and must **not** be edge-cached; the cache rule above excludes it.

## 8. Things that would break the static model

Avoid adding any of these without a plan for cache keys:

- A plugin that prints a nonce or the current user on the front end (most "related posts" and social-share plugins do).
- Cookie banners or A/B testing that vary the HTML.
- Comments are fine as shipped in 0.3.11: the form carries no nonce for anonymous visitors (Akismet's is turned off, `Comments\Moderation::akismet_nonce()`), the cookie-consent box is unticked, and commenters get `no-store`. Keep core's `comment_moderation` 0 and `comment_previously_approved` 0: the plugin's `comments.trusted_after` is what holds a newcomer, and it only ever downgrades an approval core would have given.
- Jetpack modules that inject per-visitor markup (Likes, Sharing with counts). Jetpack Stats' beacon is fine: it is a fixed script and an image request that vary nothing in the HTML.

## 9. Checklist for a release

1. CI green on the tag (lint, unit, integration, e2e, security).
2. `npm run build` artifact deployed with the code.
3. `wp ttm series:rebuild && wp ttm verse fetch` after deploy.
4. Purge Cloudflare everything once; then load the front page twice and confirm `cf-cache-status: HIT` and a `Cache-Control` that ends at the next local midnight or 06:00.
5. `curl -s https://eric.mann.blog/ | grep -c 'wp-json\|admin-ajax'` returns `0`.

## 10. Hosting on k3s (target for the migration)

The live site is a Docker Compose stack on the `hive` NUC behind a Cloudflare Tunnel; the migration (`MIGRATION.md §3`) stands the new site up on the k3s cluster privately and moves the tunnel hostname at cut-over. The image, manifests and runbook live in a separate private site repo; this table is the shape it implements. The goal is an origin that behaves like a static site: Cloudflare serves pages, object storage serves images, and the cluster sees cache misses, admin work and cron only.

| Component | Choice | Notes |
|---|---|---|
| WordPress | Immutable image `FROM` the official `wordpress` PHP 8.5 Apache image, 1 replica | Plugins installed from `composer.json` at build time; `ttm-core.zip`/`ttm-theme.zip` from this repository's GitHub release pinned by tag (they already contain `build/`). `DISALLOW_FILE_MODS`; updates arrive as new images. Readiness/liveness on a lightweight `/healthz` mu-plugin. |
| Rollout | Keel, semver policy, polling the registry | A tagged image build rolls the Deployment; rollback is pinning the previous tag and pausing Keel. No CI credentials into the cluster. |
| Database | MySQL 8.4 LTS StatefulSet with a PVC | Same engine family as the live site's MySQL 8, so the dump imports without collation conversion; `utf8mb4`; buffer pool sized to the NUC. |
| Media | Offloaded to an object-storage bucket served through a Cloudflare-proxied media hostname (WP Offload Media); a small uploads PVC is only the staging area | Images never touch the cluster or the home network, so they keep loading through an outage. The bucket is versioned; that is the media backup. |
| Object cache / Batcache | None at launch | Cloudflare is the page cache (origin TTL plus the stale directives, §1). Add Redis or memcached plus Batcache (§4) only if origin load ever asks for it. |
| Cron | Kubernetes CronJob every 5 minutes running `wp cron event run --due-now` with the site image against the same DB | With `DISABLE_WP_CRON` true. Pages are served from cache, so visitor-triggered WP-cron almost never fires; the 05:00 verse fetch and scheduled posts depend on this. |
| Ingress | Cloudflare Tunnel (`cloudflared` Deployment) → Service | No public IP, no cert-manager. Restore the real client IP from `CF-Connecting-IP` (see note below) at this hop -- WordPress otherwise sees every visitor as the tunnel's own address. With the official Apache image: `mod_remoteip`, `RemoteIPHeader CF-Connecting-IP`, `RemoteIPInternalProxy` set to the pod network. |
| NetworkPolicy | Default-deny for the namespace: ingress only from `cloudflared`; egress only DNS, the database and the public internet | The blog can never reach the LAN or other workloads, even if a plugin is compromised. |
| Secrets | `wp-config.php` constants via `WORDPRESS_CONFIG_EXTRA` (ConfigMap for plain values, Secrets for `TTM_CLOUDFLARE_*`, DB credentials, salts, storage keys) | Never in the image or a repo. Cut-over is a ConfigMap edit plus a rollout. |
| DB backups | CronJob nightly: `mysqldump --single-transaction` gzipped to a versioned S3 prefix (write-only credentials; a separate read-only user for restores), with a dead-man's-switch ping | Test a restore into a throwaway database. `scripts/live/backup.sh`/`restore.sh` (`npm run env:drill`) remain the wp-env rehearsal of the same round trip. |
| Monitoring | Uptime check on `/` expecting `cf-cache-status`, and on `/wp-json/ttm/v1/verse` expecting today's date after 06:00 | The verse endpoint is the cheapest "cron is alive" probe. |

Restore drill: `MIGRATION.md §1.2` is literally the restore procedure; if it works into wp-env it works into a fresh k3s namespace.

**Beta hostname.** The k3s deployment is exposed as `beta.mann.blog` (`MIGRATION.md §3.1`), not the production hostname — content import and cleanup happen there, reviewed, before cut-over. It sits behind a Cloudflare Worker that answers every request with a 503 maintenance page except those from the owner's allow-listed IP (the route is added, fail closed, before the tunnel hostname exists), with `noindex` from the host-rewrite mu-plugin as a second layer. At cut-over the production hostname gets **Cloudflare Access** on `/wp-admin*` and `/wp-login.php` instead; the public pages stay public.

**Real client IP for the newsletter rate limit.** `Newsletter\Handler::client_ip()` reads `$_SERVER['REMOTE_ADDR']` directly (SPEC §6.7) to bucket the custom-url provider's per-IP rate limit; it never trusts a client-supplied header. Behind a Cloudflare Tunnel, `REMOTE_ADDR` at the WordPress container is the `cloudflared` connection, not the visitor -- every visitor would share one rate-limit bucket, and one abusive visitor would lock out everyone else. Restore the real address from Cloudflare's `CF-Connecting-IP` header (which Cloudflare sets and strips any client-supplied copy of, so it can't be spoofed past the edge) *before* it reaches PHP, at the ingress: `cloudflared`'s `originRequest.httpHostHeader`/proxy config or an nginx sidecar in front of PHP with `set_real_ip_from` scoped to the tunnel's own address and `real_ip_header CF-Connecting-IP;`. Do this at the network layer, not in `Handler::client_ip()` itself -- trusting an arbitrary request header inside the plugin would let anyone spoof their rate-limit bucket the moment the tunnel changes or is bypassed.

## Search

The search page is rendered on the server; nothing on it needs script. With no search plugin
WordPress's own search answers it. With Jetpack Search:

- Turn the **overlay (Instant Search) off** and leave the Search module on: in Jetpack › Search
  choose the experience that keeps the theme's results page, or run
  `wp eval '( new Automattic\Jetpack\Search\Module_Control() )->update_experience( "inline" );'`.
  Since Jetpack 16.4 the mode lives in the option `jetpack_search_experience`; setting the older
  `instant_search_enabled` to 0 alone changes nothing while that option says `overlay`. In its
  overlay mode Jetpack returns no posts to the page itself, so the results list would be empty.
- The plugin then reads ranking, section, year and series counts from Jetpack's own request
  (`Query\SearchJetpack`). It never starts Jetpack and makes no request of its own unless a
  section or year filter is set, when it asks once more for counts.
- Jetpack has two server-side engines and the plugin works with either. **Classic Search** (the
  v1 API) is the default. **Inline Search** (the v1.3 API: one result set for the forms of a
  word, and a corrected query for a misspelling) takes its place when the option
  `swap_classic_to_inline_search` is true or the filter `jetpack_search_replace_classic` returns
  true; WordPress.com can also set that option from the site's plan data. Under Inline Search:
  - an unfiltered search still gets its counts in the one request;
  - a filtered one asks once more per facet that must ignore its own filter (one request with a
    section or a year chosen, two with both), because that API refuses an aggregation nested in
    a filter;
  - when Jetpack searched for a corrected spelling the page says so on the server ("No results
    for “privcy”. Showing results for “privacy”.") and marks the corrected words; Jetpack's own
    script and stylesheet for that notice are taken off the page;
  - relevance order is Jetpack's `score_recency`, which is not the order Classic Search gives.
- Jetpack's search widgets and its "Search filters" sidebar are not used; remove them. While
  that widget exists Jetpack keeps only its own aggregations in the result, and every
  unfiltered search costs the second request too.
- Search pages have no per-visitor markup and are sent with `s-maxage` of one hour
  (`cache.search_seconds`), never past the day boundary, so an edge cache may keep them: a
  repeated search then costs no origin request and no request to WordPress.com. A new post can
  be missing from a cached search for up to that hour; publishing does not purge search URLs.
  The edge must key on the whole query string, and must not have a rule that bypasses `?s=`.

