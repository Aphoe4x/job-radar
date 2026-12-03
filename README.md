# Job radar — static view

A free, no-key job search for **Nigeria-based applicants** who want
worldwide-remote roles: frontend, backend, full-stack, WordPress, and AI/ML.

**Live view:** https://aphoe4x.github.io/job-radar/

This branch is a static mirror of the Laravel app at
[Aphoe4x/job-radar](https://github.com/Aphoe4x/job-radar). `index.html` is a
render of the app's `/jobs` page, and `out/` holds the data it was built from:

- `out/all.json` — every kept job, with a `region` and `regionReason`
- `out/meta.json` — how many roles were fetched, kept, and hidden as region-locked
- `out/shortlist.md` — human-readable, ranked, grouped by role family
- `out/shortlist.csv` — one row per job, for spreadsheets

Roles are filtered for eligibility, not just labelled: postings that require
US, Canadian or EU work authorization are dropped, while roles with an unclear
region are kept in a **Verify** bucket. The page reports how many region-locked
roles were hidden.

No API keys, no paid services, no LLM calls.
