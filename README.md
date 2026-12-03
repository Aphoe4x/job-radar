# Job radar — free worldwide-remote jobs for Nigeria-based applicants (PHP/Laravel)

A Laravel app that pulls from public job APIs, reads each posting, and keeps
only roles a Nigeria-based applicant can realistically take. It writes:

- `out/shortlist.md` — human-readable, ranked, grouped by role family
- `out/shortlist.csv` — one row per job, for spreadsheets
- `out/all.json` — every kept job, with a `region` and `regionReason`
- `out/meta.json` — how many roles were fetched, kept, and hidden as region-locked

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

## Roles and levels

Target families: **AI/ML** (ai, ml, llm, machine learning, data scientist,
platform engineer, …), **full-stack**, **frontend** (react, vue, angular, …),
**backend** (node, python, PHP, Java/.NET, …) and **WordPress**.

Target levels: **intern / junior / mid** (and above).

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

## Refresh

Re-run `php artisan radar` to re-fetch. The GitHub Pages site
(`gh-pages` branch) renders `out/all.json`; to point it at new data, push the
fresh `out/` files.

## Deploy

The app ships as a container (`Dockerfile.vercel` + `Caddyfile`) and runs on
Vercel's container runtime with FrankenPHP. `/health` returns
`{"status":"ok"}`; the shortlist is at `/jobs`.

Set `APP_KEY` in the Vercel project's environment before the first request.
The container is stateless: cache and sessions use the `array` driver, and
`out/` is baked into the image.
