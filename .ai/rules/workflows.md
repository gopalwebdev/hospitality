---
paths:
  - '.github/workflows/**'
---

# Workflows

## CI is two fail-fast stages, then the deploy
`ci.yml` runs in three stages, and the shape is deliberate:

1. **`checks`**, a matrix of three legs run side by side: `php-style` (Code style: Pint, Rector), `php-types` (Static analysis: PHPStan) and `js` (Frontend checks: lint, TypeScript).
2. **`tests`**, a matrix of two legs, `frontend` (Vitest) and `backend` (Pest, `--parallel`), with `needs: checks`. The backend suite is the slowest job and the only one that needs Postgres and a built bundle, so a branch that fails a check never pays for either.
3. **`deploy-staging`**, with `needs: tests`.

On the project owner's instruction **one failure stops everything after it**. Both matrices are `fail-fast: true`: the first leg to finish red cancels its siblings, and `needs` keeps the next stage from starting. A failing leg is not cut short, though — every step in it runs (`if: ${{ !cancelled() && steps.setup.outcome == 'success' && … }}`), and each suite runs every test, so a red run reports **all** of that leg's failures, not just the first. A leg finishes, then cancels the others.

A matrix job succeeds only if every leg did, so the gate is simply `checks` → `tests` → `deploy-staging`. **A new check is a new leg of `checks`** (or `tests`), not a new job: a separate job would have to be added to the next stage's `needs` by hand, and forgetting that lets the deploy sail past it with nothing failing to say so.

Matrix legs share one `services:` block, so the `frontend` leg starts Postgres too. It comes up while the leg installs and costs it no wall time.

The one job deliberately outside the chain is `report` (below), which gates nothing.

`deploy-staging` POSTs to a Laravel Cloud deploy hook. It is the only way staging is deployed — there is no push-to-deploy wired on the Cloud side.

The hook URL is an *environment* secret, `LARAVEL_CLOUD_STAGING_DEPLOY_HOOK`, on the GitHub environment named `staging`. The job carries `environment: staging` for that reason; without it the secret resolves to an empty string. The step fails loudly on an empty value rather than curling a bare `?commit_hash=` URL.

The request is `curl -X POST "$DEPLOY_HOOK?commit_hash=$GITHUB_SHA"`. The `commit_hash` pins the deploy to the commit CI just proved green rather than the branch tip at pull time; the commit must belong to the environment's configured branch. No `--location`: the URL is a credential and must not be re-sent to a redirect target. No checkout step — the job needs the SHA and nothing from the tree.

## What is cached, and why each is safe
- **`vendor/` and `node_modules/`** (`.github/actions/setup`), keyed on the exact `composer.lock` / `package-lock.json` (+ PHP version / `.nvmrc`). A `node_modules` hit skips `npm ci` outright; `composer install` still runs against a cached `vendor/` but has nothing to do beyond the package scripts. Same OS and Node on every runner, so the platform-specific oxlint/rolldown binaries cached in `node_modules` are the right ones.
- **`public/build`** in the backend leg, keyed on everything the build reads — `resources/**`, `vite.config.ts`, `tsconfig.json`, `package-lock.json`, and `routes/**` + `app/Http/**` because Wayfinder generates TypeScript from the routes and controllers. A backend-only change skips `npm run build`. A build input outside those globs would be served stale: add it to the key.
- **Rector and PHPStan's own caches**, `storage/framework/cache/rector` and `storage/framework/cache/phpstan`, set in `rector.php` (`withCache`) and `phpstan.neon` (`tmpDir`) precisely so CI can cache them; storage/framework/cache is gitignored. Keys end in `github.sha`, so every run saves a fresh cache and the next restores the newest via `restore-keys`. The Rector key also hashes `composer.lock` and `rector.php`, because Rector's cache does not notice a config change by itself. PHPStan's result cache invalidates itself, so its last `restore-keys` falls back to any recent cache. Move either directory and both the config and this workflow must change together.

There is **no `migrate` step**: under `--parallel` Laravel creates each process's database (`hospitality_testing_test_N`, on the Postgres service whose `root` user may create databases) and migrates it, so migrating the base database was wasted time. Checked by dropping every worker database and running the suite.

PHPStan runs with `--error-format=github`, which puts each error on the offending line of the pull request. Rector has no GitHub format; its dry-run diff is in the summary and the job log.

## Only the newest commit on a ref is ever checked, main included
Workflow-level `concurrency: {group: ci-${{ github.ref }}, cancel-in-progress: true}`. Pushing again to a branch cancels the run already in flight.

This applies to main too, and that is a deliberate trade: a superseded commit on main is recorded as **cancelled rather than green or red**, so main's history does not carry a result for every commit. What it buys is that the commit on staging is the one at the tip of main, not whichever run happened to finish last. Do not re-exempt main without understanding that it reintroduces that race.

Job-level `concurrency: {group: deploy-staging, cancel-in-progress: false}` stays on top of this because cancellation is not instantaneous: a deploy that has already fired keeps going for a moment while the next run catches up. The job-level group serialises that window so the two hooks fire one after another and the newer commit lands last.

## The `report` job is the one shared summary
On the project owner's instruction a run has **one** summary, written by the `report` job: a table of every leg's result (passed, failed, cancelled, or not run), each suite's counts and duration, and whether staging deployed — and, **only for a leg that failed**, a section of collapsible entries: each failing test's message, or the last 60 lines of each failing check's output (PHPStan's `::error` annotations rendered as `file:line message`). A green run is the table and nothing else.

How it gets there — `.github/scripts/ci-summary.php` does all of it, and stays within PHP 8.3 because the report job runs it on the runner's own PHP:

- Every leg ends with `Write the summary fragment` and `Upload the summary fragment`, both `if: always()`, so a cancelled or failed leg still reports. `fragment` writes `$RUNNER_TEMP/ci-summary/<leg>.json` from `job.status`, the step outcomes (`CHECKS`, one `Title|outcome|log` per line), and the suite's JUnit report. Matrix job outputs cannot carry this — legs overwrite one another's — hence artifacts (`ci-summary-<leg>`, kept a day).
- `report` downloads `ci-summary-*` and prints the markdown. A leg with no fragment never started and reads "not run". The download step is `continue-on-error`, so a run where nothing uploaded still gets its table.
- Every check and suite command is `| tee "$RUNNER_TEMP/<name>.log"` under `set -o pipefail`, or `tee` succeeding would mask the failure.
- Counts come from **JUnit**, not from scraping the console: Pest writes `$RUNNER_TEMP/junit.xml` (`--log-junit`, which works under `--parallel`), Vitest writes `$RUNNER_TEMP/frontend-junit.xml` (its `junit` reporter in `vite.config.ts`). Only the duration is read from the console log. Running Pest inside an AI coding agent is misleading here: Claude Code's environment switches Pest 5 to a single-line JSON reporter that CI never sees — reproduce CI's output with `env -i PATH=... HOME=...`.

**Nothing else may write a job summary.** Vitest's github-actions reporter writes a "Vitest Test Report" by default; `vite.config.ts` turns that off (`jobSummary: { enabled: false }`) when `GITHUB_ACTIONS` is set, keeping its inline failure annotations. Pest has no GitHub reporter, so the backend leg's fragment step runs with `ANNOTATE=true` and annotates each failing test on its file and line.

`report` `needs` every job and is `if: always()`, so it describes a red or cancelled run as well as a green one. It gates nothing and must stay out of the deploy chain — it runs *after* the deploy has been decided, so making anything depend on it would deadlock.

Action SHAs in this directory are Dependabot's job (weekly, grouped). Do not bump them by hand, with one exception noted below.

## The runner image is pinned, and unpinning it is coupled to setup-php
Every job is `runs-on: ubuntu-24.04`, never `ubuntu-latest`. Two reasons, and the second is the binding one:

- `ubuntu-latest` is migrating to Ubuntu 26 between **19 October and 19 November 2026**, handing out either image while the rollout runs. A green run should mean the same thing on every commit, and that matters more now that a green run deploys.
- The pinned `shivammathur/setup-php` is **2.37.2** (June 2026). Ubuntu 26.04 support arrived in **2.40.0** (8 October 2026). On 26.04 the pinned action is untested at best.

So moving to `ubuntu-26.04` is **two changes in one**: bump `shivammathur/setup-php` in `.github/actions/setup/action.yml` to 2.40.0 or later *first*, then change the five `runs-on` lines. Doing the second without the first breaks every job at the PHP setup step.

This is the one case where bumping an action SHA by hand is right rather than waiting for Dependabot, because the bump is a prerequisite for the image move rather than routine maintenance.

Ubuntu 26.04 ships PHP 8.5 and Node 24 as its system versions, which happen to match this project's pins — but nothing here relies on the system versions. `setup-php`, `setup-node` reading `.nvmrc`, and the `postgres:18` service container all override them, so the image move should be a non-event once the action is current.
