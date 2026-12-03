# Apply assist

Turns the shortlist into application packs, and prefills application forms in
your own browser. It does not log in, store passwords, or submit anything.

## Setup

```bash
cp apply/profile.example.json apply/profile.json
# edit apply/profile.json with your details
```

`apply/profile.json`, `apply/assist.js` and `apply/packs/` are git-ignored: they
contain your phone number, email and letters, and this repository is public.

## Generate packs

```bash
php artisan apply:packs --top=8          # the 8 highest-scoring roles
php artisan apply:packs --family=backend # one role family
php artisan apply:packs --slug=...       # one role
```

This writes:

- `apply/index.md` — ranked checklist with pack and apply links
- `apply/packs/<slug>/cover-letter.md` — a short, truthful letter for that role
- `apply/packs/<slug>/answers.md` — the standard screening answers and a pre-submit checklist
- `apply/packs/<slug>/job.json` — the role as it appeared in the radar
- `apply/assist.js` — the prefill script, generated with your profile embedded

## Use it on an application form

1. Open the role's apply link.
2. Open DevTools (`F12`) → Console.
3. Paste the contents of `apply/assist.js` and press Enter.
4. Check the highlighted fields — blue is normal, amber is a legal or salary
   answer you should confirm.
5. Attach your CV (browsers block scripts from setting file inputs, so this is
   always manual).
6. Click Submit yourself.

The script fills what it recognises (name, email, phone, links, location,
timezone, work authorization, sponsorship, salary, notice, start date) and
leaves demographic/EEO fields alone. It never clicks a submit button.

## Why there is no auto-submit

Applications require your login, your attestations ("the answers are true"),
and often a CV upload. Automating submission would mean storing credentials and
sending forms you have not read — which risks wrong answers and account bans on
Greenhouse, Lever and LinkedIn. The prefill step removes the typing; the final
review stays with you.
