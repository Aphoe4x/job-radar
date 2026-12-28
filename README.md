# Job radar — free worldwide-remote jobs for Nigeria-based applicants (PHP/Laravel)

A Laravel app that pulls from public job APIs, reads each posting, and keeps
only roles a Nigeria-based applicant can realistically take. It writes:

- `out/shortlist.md` — human-readable, ranked, grouped by role family
- `out/shortlist.csv` — one row per job, for spreadsheets
- `out/all.json` — every kept job, with a `region` and `regionReason`
- `out/meta.json` — how many roles were fetched and kept, and why others were hidden (region or stack)

No API keys, no paid services, no LLM calls.

**Live Laravel app:** https://job-radar-ivory-one.vercel.app/jobs  
**Static view (same data):** https://aphoe4x.github.io/job-radar/

[![CI](https://github.com/Aphoe4x/job-radar/actions/workflows/ci.yml/badge.svg)](https://github.com/Aphoe4x/job-radar/actions/workflows/ci.yml)

![Job radar shortlist: metric cards, family filters and a sortable role table](docs/screenshot.png)

## Usage

```
php artisan radar                       # defaults: last 30 days, min score 35
php artisan radar --days 14 --score 40
php artisan serve
# then open http://localhost:8000/jobs  — the shortlist page
```

Requirements: PHP 8.2+, Composer, Node not required.

## Apply assist

`php artisan apply:packs --top=8` writes a tailored cover letter and screening
answers for the highest-scoring roles, plus `apply/assist.js`, a browser script
that prefills application forms from `apply/profile.json` and stops before
Submit. Nothing is submitted for you. See [apply/README.md](apply/README.md).

Your profile, letters and generated script are git-ignored — this repository is
public.

## Sources (all free, public)

- Remotive API
- RemoteOK API
- Jobicy API
- Working Nomads
- Himalayas
- We Work Remotely (RSS)
- HN "Who is hiring?" (via Algolia)
- WordPress Jobs (wordpress.net)
- LaraJobs (embedded homepage feed)
- Greenhouse company boards (public board API, 38 boards)
- Lever company boards (public postings API, 5 boards)
- Ashby company boards (public posting API, 43 boards)

The company boards come from the employers' own public Greenhouse, Lever
and Ashby APIs, so the raw pool covers thousands of live postings before
the region, stack and level filters run. Board tokens live in
`App\Support\Boards` and each board fails soft on its own.

## Roles and levels

Target families: **AI/ML** (ai, ml, llm, machine learning, data scientist,
platform engineer, …), **full-stack**, **frontend** (react, vue, angular, …),
**backend** (node, python, PHP, Java/.NET, …) and **WordPress**.

Target levels: **all levels listed** — junior and mid roles rank above senior
roles through the score, so senior openings appear further down instead of
being dropped.

## Eligibility filter

The public feeds lie in both directions: We Work Remotely labels many
country-locked posts "Anywhere in the World", while Remotive and Jobicy often
leave the region blank. So `App\Support\RegionClassifier` reads the location
field, the `Headquarters:` line, and the posting body, and returns one of:

| Region | Meaning |
| --- | --- |
| `africa` | explicitly open to Africa / Nigeria / EMEA |
| `worldwide` | location says anywhere / worldwide, and nothing contradicts it |
| `check` | region unclear — read the post before applying |
| `no` | locked to another country or region; the role is dropped |

Hard blockers win over a vague "Anywhere in the World": work-authorization
phrases ("must be authorized to work in the US"), "Headquarters: Remote,
United States", "Remote (Canada)", a US state in the location, on-site/hybrid
roles, and a country in the title such as "Python Developer (Ecuador)".

The UI shows the `check` roles separately and reports how many region-locked
roles were hidden, so the filter is visible rather than silent. The classifier
has unit tests in `tests/Unit/RegionClassifierTest.php`.

## Stack fit

The core stack is PHP/Laravel, Node.js, TypeScript/React, WordPress,
MySQL/Postgres. `App\Support\RoleFit` flags postings that ask for a language
outside it — Rust, Go, Scala, Kotlin, Java, C++, C#, .NET, Ruby, Elixir and
similar — when the requirement is real. Flagged roles are **kept**, ranked
below core-stack matches with a score penalty, and badged "Other stack" in
the UI with the reason on hover:

- a language in the title ("Rust Engineer", "Backend (Go)") is decisive;
- in the body it must be phrased as a requirement ("strong experience with
  Rust", "must know Go", "5+ years of Scala");
- "Rust is a plus", "nice to have" and "Java or PHP" are not flagged.

Compiler, runtime and kernel roles are likewise kept and badged rather than
dropped ("Software Engineer, Compiler", "Deno runtime internals").

## Apply-page location

Feed location fields lie. WordPress Jobs shows a bare "Remote" even when the
employer's ATS says "Portland, Oregon, United States". So after a role passes
the region and stack filters, `App\Support\AtsLocation` reads the page where
the application actually lives — following the WordPress Jobs listing to the
employer's ATS when needed — and reads the location from JSON-LD `JobPosting`,
an embedded `location`/`locationName` field, or the page header. The region
check then runs again, and a country-locked apply page drops the role.

Only structured location data counts, never a country named in a paragraph of
boilerplate. Lookups are cached for 7 days in `out/ats-cache.json`, and ATS
pages that block bots simply stay unknown.

Both hidden counts are shown in the UI, and `out/meta.json` keeps the reasons
under `regionLockedReasons` and `skillLockedReasons`.

## Refresh

Re-run `php artisan radar` to re-fetch. The GitHub Pages site
(`gh-pages` branch) renders `out/all.json`; to point it at new data, push the
fresh `out/` files.

On the live sites, the **Refresh** button fetches the latest published
`out/all.json` and `out/meta.json` and re-renders the table in place, so
visitors always see the newest shortlist without a full page reload.

A scheduled GitHub Action (`.github/workflows/refresh-radar.yml`, daily
cron plus manual dispatch) re-runs the radar, commits fresh `out/` data to
`main` (which redeploys the Laravel app), and re-renders and pushes the
`gh-pages` static view.

## Deploy

The app ships as a container (`Dockerfile.vercel` + `Caddyfile`) and runs on
Vercel's container runtime with FrankenPHP. `/health` returns
`{"status":"ok"}`; the shortlist is at `/jobs`.

Set `APP_KEY` in the Vercel project's environment before the first request.
The container is stateless: cache and sessions use the `array` driver, and
`out/` is baked into the image.

Security notes:

- Set `APP_DEBUG=false` in production.
- The site is read-only: no forms, accounts, or public refresh triggers, so
  there is no write surface to abuse. The in-page Refresh button only loads
  the latest published `out/` data; re-fetching happens on a schedule.
- Job URLs are restricted to http(s) both server-side and in the Refresh
  renderer, and the Caddy config sets a strict CSP, anti-clickjacking,
  nosniff, referrer and permissions policies.
- CI fails on high or critical dependency advisories. Keep `composer.lock`
  patched and run `composer audit` regularly.
- Application logs (`apply/*-batch.md`) are git-ignored going forward
  because they contain personal contact details. Older logs committed
  before this note remain in git history.
