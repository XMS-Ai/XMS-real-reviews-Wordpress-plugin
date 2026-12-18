# AGENTS.md

Instructions for AI coding agents working in this repository. Claude Code
loads this file through `CLAUDE.md` (`@AGENTS.md`).

## Test gate (mandatory for every agent and model)

These rules apply to any AI agent or model working here (Claude, Codex,
OpenCode, Gemini, Copilot, ...) and to humans. They are enforced by CI
(`.github/workflows/ci.yml`, which runs the same commands): its jobs are
required status checks in the `dev` and `master`
rulesets, so a red PR cannot be merged.

1. **Run the gate before declaring any change done and before opening or
   updating a PR.** Every command below must pass locally:
   - `find . -path ./vendor -prune -o -type f -name '*.php' -print0 | xargs -0 -n1 php -l` (lint)
   - Plugin tests (official WordPress test suite, needs a throwaway MariaDB):
     `podman run -d --name rr-plugin-test-db -e MARIADB_ROOT_PASSWORD=root -e MARIADB_DATABASE=wordpress_tests -p 127.0.0.1:33061:3306 docker.io/library/mariadb:11`
     (once; `docker` works too), then `composer install` (once) and
     `vendor/bin/phpunit`. The suite drops every table in that database on
     each run: never point `WP_TESTS_DB_*` at a real site.
2. **Branch flow.** Work on a feature branch and open the PR into `dev`.
   `master` only accepts PRs from `dev` (the `source-branch-is-dev` check).
   Never push to `dev` or `master` directly and never bypass a ruleset.
3. **A failing test means the code is wrong: fix the code, never the test.**
   Find the root cause and fix it where it lives, then re-run the test
   unchanged. It is forbidden to edit, delete, skip, comment out or weaken a
   test or its expected values, widen a timeout or tolerance, mock away the
   failing path, or regenerate snapshots just to make the gate pass.
4. **If you believe a test itself is wrong, stop and ask a human.** Name the
   requirement that changed and why, and wait for explicit approval before
   touching the test. "It was failing" is never a reason.
5. **Report evidence.** In your final report and in the PR, list each
   command you ran and its observed result. If a check could not run locally
   (for example, no container engine), say so explicitly; never claim a pass
   you did not see.
6. **New behavior ships with its test**, added under `tests/` next to the
   existing ones, so the gate keeps covering what changes.
