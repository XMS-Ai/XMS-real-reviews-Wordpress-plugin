# Misconfigured plugin, local run

Checks what each plugin version does when it is not configured properly: how many
requests it sends, what it publishes and whether it warns the administrator.
`mu-plugins/rr-local-api-probe.php` sends the plugin's production calls to the
**local** API, logs them and blocks everything else. Production is never used.

## Requirements
- Local API on `http://localhost:8001`, with active reviews for `Com0000demo`.
- Docker, Python 3, port 8097 free, and `origin/master` fetched.

## Run
```bash
python3 run.py            # exports the versions, starts WordPress, prints the table
docker compose down -v    # tear down
```
Results go to `evidence/` (gitignored). `versions/` is exported from git on each run.
Blocked requests (WordPress.org, GitHub) are listed in `/tmp/rr-blocked.log` of the `wordpress` container.
It reports what happens and does not fail: a result of 5/5 means one request per visit.

## Last run: 2026-12-24
4.1 `73aabea`, 4.9 `571372a`, 5.0 `27624ec`, current `origin/master` `b87022c`.
Requests in 5 visits to a page without shortcodes:

| Configuration | 4.1 | 4.9 | 5.0 | current | Published |
|---|---|---|---|---|---|
| Configured (control) | 1 | 1 | 1 | 1 | Own reviews |
| Only `real_reviews_api_url`, left by 3.6 | 1 | 1 | 1 | 1 | Demo reviews |
| Nothing saved | 1 | 1 | 1 | 1 | Demo reviews |
| Company saved empty | 5 | 5 | 5 | 5 | Public error |
| Company does not exist | 5 | 5 | 5 | 1 | Public error; current: "No reviews found." |
| API down | 5 | 5 | 5 | 5 | Public error |
| WordPress cannot store the cache | 5 | 5 | 5 | 5 | Own reviews |

No version showed a warning to the administrator. Version 3.6 is not in the
repository, so it was not tested.
