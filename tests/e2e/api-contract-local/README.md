# Plugin ↔ RealReviews API contract, local run

WordPress with the plugin under test, reading reviews from the **local**
RealReviews API. `mu-plugins/rr-route-to-local-api.php` rewrites the plugin's
hard-coded production URL (`https://api.realreviewsbyrp.com/`) to the local
API and blocks every other outgoing request, so a run can never touch
production.

## Requirements
- Local API running on `http://localhost:8001` (api-backend:
  `docker compose -f docker-compose.yml -f docker-compose.local.yml up -d`)
  with a database that has companies with and without active reviews.
  Use a `.env` with `MAILTRAP_TOKEN`, `OPENAI_API_KEY` and `SERPAPI_KEY` empty.

## Run
```bash
export PLUGIN_DIR=$(realpath ../../..)   # or another checkout, e.g. production master
docker compose up -d
docker compose run --rm cli wp core install --url=http://localhost:8096 \
  --title="RR API contract" --admin_user=admin --admin_password=admin \
  --admin_email=admin@example.test --skip-email
docker compose run --rm cli wp plugin activate real-reviews-suite
docker compose run --rm cli wp post create --post_type=page --post_status=publish \
  --post_title=Grid --post_content='[real_reviews]'
docker compose run --rm cli wp option update real_reviews_company_id <CompanyId>
```
Export `PLUGIN_DIR` before **every** `docker compose` call: `run` recreates
the `wordpress` container and would otherwise mount the default checkout.
Clear the review cache between companies with `wp transient delete --all`.

## API contract observed (api-backend `main` 678d186)
| Request | Company state | Answer |
|---|---|---|
| `GET /6wlgncta5/{id}` | has active reviews | HTTP 200 `{"key": base64(JSON list)}` |
| `GET /6wlgncta5/{id}` | no active reviews, or unknown id | HTTP 200 `{"error":1}` |
| `GET /2s5drk7x2/{id}` | exists | HTTP 200 `{"key": base64(JSON object)}` |
| `GET /2s5drk7x2/{id}` | unknown id | HTTP 200 `{"error":1}` |

Never raw JSON, never an empty list. Rows are PDO `FETCH_BOTH`: every column
also appears under a numeric key.

## Last run — 2026-12-18
| Check | Production plugin (master a22477e) | Fixed plugin (`ci/test-rules`) |
|---|---|---|
| Company with 188 reviews: all 6 widgets + JSON-LD | Render; JSON-LD valid | Render; JSON-LD valid (188 reviews, no raw `<`) |
| Company with no reviews: grid, carousel | **`Error: No se pudo decodificar la data de reseñas.`** shown publicly | `No reviews found.` |
| Company with no reviews: API calls for 3 page views | 6 (never cached, 2 per view) | 0 (cached) |
| Outgoing requests blocked by the mu-plugin | 0 | 0 |

Run products (rendered HTML) go in `evidence/` (gitignored).

## Tear down
`docker compose down -v`
