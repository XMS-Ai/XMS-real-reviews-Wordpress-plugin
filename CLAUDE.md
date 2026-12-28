# Real Reviews Suite — Plugin Context for Claude

@AGENTS.md — read it first; its **Test gate** section is mandatory.


## Branches and CI

- `dev` is the integration branch; `master` (production, read by the update checker) only accepts PRs from `dev` (`.github/workflows/master-only-from-dev.yml`).
- `.github/workflows/ci.yml` runs `php -l` and the PHPUnit suite (`tests/phpunit/`, official WordPress test suite via `wp-phpunit` + MariaDB) on every PR into `dev`/`master` and every push to `dev`. `tests/e2e/local-wordpress/` is a separate manual end-to-end run.
- Tests never reach the network: `tests/phpunit/HttpMock.php` intercepts every `wp_remote_*` call through `pre_http_request`.
- Review data printed inside `<script>` (JSON-LD, grid, carousel) must be encoded with `JSON_HEX_TAG | JSON_HEX_AMP`; tests enforce it.

## Plugin Overview
WordPress plugin by Xperience Marketing Solutions (current version: `RR_SUITE_VERSION` in `real-reviews-suite.php`).
Displays reviews fetched from an external API in multiple widget formats.

## File Architecture
```
real-reviews-suite.php          → Entry point: asset registration + module loader
includes/
  api-handler.php               → API fetch, 12h transient cache, JSON-LD SEO output
  admin-ui.php                  → WP Admin menu, Settings page, Shortcodes page, Dashboard iframe
  shortcodes.php                → 3 shortcodes: Grid, Carousel, Form
assets/
  css/rr-style.css              → All frontend styles (grid, carousel, form, shared)
  js/rr-scripts.js              → initRRGrid(), initRRCarousel(), rrToggle()
  js/rr-form.js                 → Star rating, 2-step reveal, rrSubmit()
```

## External API Contracts
| Purpose          | Endpoint                                              | Method |
|------------------|-------------------------------------------------------|--------|
| Fetch reviews    | `https://api.realreviewsbyrp.com/6wlgncta5/{company_id}` | GET |
| Submit review    | `https://api.realreviewsbyrp.com/plugin/reviews` — called by WordPress PHP (`includes/form-handler.php`) with header `X-RR-Plugin-Key` = option `real_reviews_api_key`; `RR_SUITE_SUBMIT_URL` overrides the URL | POST   |
| Platform images  | `https://img.realreviewsbyrp.com/files/app-img/social-media/{platform}.jpg` | GET |
| Dashboard iframe | `https://client-area.realreviewsbyrp.com/`            | iframe |

## API Response Shape
```json
[
  {
    "guest_name": "John Smith",
    "comment": "Great service!",
    "comment_date": "2024-01-15",
    "product_evaluation": "5",
    "reviewSite": "Google",
    "comment_reply": ""
  }
]
```
The API answers HTTP 200 `{"key": "<base64-encoded-json>"}` when there are reviews and HTTP 200 `{"error":1}` when the company has no active reviews (or does not exist); never raw JSON. `real_reviews_fetch_and_decode()` maps `{"error":1}` to an empty list. Rows also carry numeric duplicate keys (PDO `FETCH_BOTH`). Verified 2026-12-18, see `tests/e2e/api-contract-local/README.md`.

## WordPress Options (wp_options)
| Option key                    | Default           | Purpose                    |
|-------------------------------|-------------------|----------------------------|
| `real_reviews_company_id`     | none              | API identifier. Read it with `rr_get_company_id()`; without it nothing is requested or published. The demo is shown only when `Com0000DEMO` is saved |
| `real_reviews_accent_color`   | `#f39c12`         | Star/highlight color        |
| `real_reviews_section_title`  | `Customer Reviews`| Grid section heading        |
| `real_reviews_api_key`        | empty             | Key for review submission (same as the API's `PLUGIN_API_KEY`); never sent to the browser |

## Transient Cache
- Key: `rr_cache_{md5($api_url)}`
- TTL: 12 hours (`12 * HOUR_IN_SECONDS`)
- Cleared via: Settings page → "Clear Review Cache" button (`rr_clear_cache()`)
- After a failure the same address is not requested for 10 minutes: `rr_fail_{md5($api_url)}` for the API, `rrsuite_update_failed` for GitHub ("Check again" skips it)
- Pages must use `rr_get_reviews()` and `rr_get_business_info()`, which apply the company check and that wait. `real_reviews_fetch_and_decode()` only downloads
- `rrsuite_check_cache()` warns the administrator when WordPress loses what it stores on two admin pages in a row (option and transient `rr_cache_check`)

## Shortcodes
| Shortcode                 | Output                                        |
|---------------------------|-----------------------------------------------|
| `[real_reviews]`          | Masonry grid with platform tabs + stats bar   |
| `[real_reviews_carousel]` | 3-up responsive carousel, shows latest 9      |
| `[real_reviews_form]`     | 2-step review submission form                 |

## CSS Design System (CSS custom properties)
```css
--rr-accent   → set per-widget via inline style (from accent_color option)
--rg: #8BC53F  → brand green
--rb: #00AEEF  → brand blue
--rd: #131720  → dark background
--rds: #1d2333 → dark secondary
```

## JavaScript Global Functions (window scope)
- `initRRGrid(containerId, reviews[])` → renders masonry grid
- `initRRCarousel(containerId, reviews[])` → renders carousel
- `rrToggle(btn, cardId)` → expand/collapse long comments
- `rrSubmit(companyId)` → submits the form to admin-ajax (companyId argument unused; WordPress sends its own option)

## Admin UI Conventions
- All admin pages use `rrsuite-active` body class for full-width override
- CSS vars defined in `rrsuite_admin_inline_css()`
- Component: `rrsuite_panel_header($active_page)` renders shared header + tabs
- Warnings of the plugin (`rrsuite_admin_notices()`) carry the class `rr-warn`: every other WordPress notice is hidden on the plugin pages
- Flash notices use transient `rrsuite_flash` (30s TTL)
- Pages registered: `rrsuite-main`, `real-reviews-settings`, `real-reviews-shortcode`

## Security Patterns Already in Use
- `sanitize_key()` on `$_GET['page']`
- `sanitize_hex_color()` and `sanitize_text_field()` on options
- `current_user_can('manage_options')` before destructive actions
- `esc_attr()`, `esc_html()`, `esc_url()`, `esc_js()` in all HTML output
- `wp_json_encode()` for JS data injection
- ABSPATH guard on every file

## Naming Conventions
- PHP functions: `rrsuite_*` or `rr_*` or `real_reviews_*`
- CSS classes (admin): `.rr-*`
- CSS classes (frontend grid): `.rr-*`
- CSS classes (frontend carousel): `.rrc-*`
- CSS classes (frontend form): `.rr-form-*`
- JS functions: `rr*` (camelCase)
- WP option keys: `real_reviews_*`
- Transient keys: `rr_cache_*`, `rrsuite_*`

## Known Patterns & Gotchas
1. Assets are **registered** on `wp_enqueue_scripts` but only **enqueued** inside shortcode callbacks (`wp_enqueue_style/script` inside ob_start block).
2. The carousel only shows the **latest 9** reviews (`array_slice($all_reviews, 0, 9)`).
3. Grid `container_id` uses `uniqid()` — supports multiple instances on same page.
4. Form uses `btoa(unescape(encodeURIComponent(payload)))` encoding for POST body.
5. Review form flow: browser → `admin-ajax.php` (`rr_submit_review`, `nopriv`, no login) → field checks → `wp_remote_post` to the API with the API key. No nonce/honeypot yet (planned as a later protection step).
6. `oninput` inline handler on color picker syncs hex display — not a security issue (admin-only).

## Auto-Update System
- **Updater file**: `includes/updater.php`
- **Version manifest**: `version.json` (repo root)
- **Hook**: `site_transient_update_plugins` (fires on read)
- **Manifest URL**: `https://raw.githubusercontent.com/XMS-Ai/XMS-real-reviews-Wordpress-plugin/master/version.json`
- **Download URL**: `https://github.com/XMS-Ai/XMS-real-reviews-Wordpress-plugin/archive/refs/heads/master.zip`
- **Folder fix**: `upgrader_source_selection` filter renames extracted folder to `real-reviews-suite-v2.1`
- **To release**: bump version in `real-reviews-suite.php` + `version.json`, then push. No GitHub Releases needed.

## Growth Roadmap Signals
- Dashboard is an iframe to external client area (decoupled from plugin code)
- API base URLs suggest a SaaS backend owned by the same team
- Plugin prefix strategy (`rrsuite_`, `rr_`, `real_reviews_`) needs consistency as features grow
