# Local WordPress for plugin end-to-end tests

WordPress + MariaDB in Docker with this repository mounted as the
`real-reviews-suite` plugin. The review form posts to a **local**
RealReviews API, never production.

## Requirements
- The RealReviews API sandbox running on `http://localhost:8001` with
  `POST /plugin/reviews` and a test `PLUGIN_API_KEY`, plus a blank
  `MAILTRAP_TOKEN` (or a company without email) so no real email is sent.

## Run
```bash
docker compose up -d
docker compose run --rm cli wp core install --url=http://localhost:8095 \
  --title="RR Plugin Test" --admin_user=admin --admin_password=admin \
  --admin_email=admin@example.test --skip-email
docker compose run --rm cli wp plugin activate real-reviews-suite
docker compose run --rm cli wp option update real_reviews_company_id <CompanyId>
docker compose run --rm cli wp option update real_reviews_api_key <same value as the API's PLUGIN_API_KEY>
docker compose run --rm cli wp post create --post_type=page --post_status=publish \
  --post_title=Testimonials --post_content='[real_reviews_form]'
```
Open `http://localhost:8095/?page_id=<id>` (admin: `admin` / `admin`).
WordPress reaches the API on the host through `host.docker.internal`
(`RR_SUITE_SUBMIT_URL` in `docker-compose.yml`).

## Last run — 2026-12-09
| Check | Result |
|---|---|
| Anonymous visitor submits the form (Playwright) | Browser calls only `admin-ajax.php`, success shown; row stored `pending`, `reviewSite=RealReviewsbyRealPeople`, `review_url=http://localhost:8095/?page_id=4` |
| API key in page HTML | Not present |
| WordPress with a wrong key | 502 `not_authorized` + PHP log line |
| WordPress without a key | 503 `not_configured` + PHP log line |
| API called without key / with wrong key | 401 `invalid_plugin_key` |
| `POST /24867dekf` without Turnstile token | 403 `captcha_failed` (unchanged) |

Run products go in `evidence/` (gitignored).

## Tear down
`docker compose down -v`
