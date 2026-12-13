# Blackout API (backend contract)

Knowledge-loss / bus-factor simulator: "what happens to the company's knowledge if person X leaves tomorrow?".
All routes live under `/apps/companybrain`, use the same auth, CSRF (header `requesttoken`) and `OCS-APIRequest` rules as the other `ApiController` routes, return JSON, are read-only (GET) and store nothing.
Every result is recomputed on each call, only over files the CURRENT user may open right now (same `Visibility` check as "Who knows"); the index alone is never trusted.

If the feature is switched off by an admin every endpoint answers `200 {"enabled": false}` and nothing else.

## 0. Model in one paragraph
Topics = groups of visible documents: documents sharing the same rare terms (2..14 documents per term, as in the Galaxy), then leftovers grouped by the folder they sit in (named after the folder), then single documents. A person *covers* a topic when owner (weight 3) / named contact person (2) / named in the text (1) add up to 2 or more over its documents, so one passing mention is never knowledge. Orphaned = only the simulated person covers it; thin = exactly one other person does.

## 1. GET `/api/blackout/people`

```json
{"enabled": true,
 "people": [{"id": "anna", "name": "Anna Rossi", "docs": 12, "exclusive": 3, "exposure": 64, "topics": 7}],
 "totals": {"docs": 140, "people": 9},
 "truncated": false}
```
* Visible people only, sorted by `exposure` desc (tie: `docs` desc, `name`), at most 60. `totals.people` is the number before the cut.
* `id`: Nextcloud user id for accounts; `"n:<10 hex>"` for a person that is only named in documents and has no (known) account. Opaque: pass it back unchanged to `simulate`.
* `docs`: visible documents the person owns or is named contact person ("Ansprechpartner:", "referente:") of.
* `topics`: topics (see below) the person covers. `exclusive`: topics that ONLY this person covers (= orphaned if the person leaves).
* `exposure` 0..100 = `min(100, round(300 * share))`, `share` = (docs in orphaned topics + 0.5 * docs in thin topics) / `totals.docs`. A measure of knowledge concentration, not a rating of the person.
* `totals.docs`: visible documents analysed. `truncated`: true when the analysis was capped (more than 2000 visible documents, text read for the 600 newest only, or more than 60 people).

## 2. GET `/api/blackout/simulate?person=<id>`

```json
{"enabled": true, "person": {"id": "anna", "name": "Anna Rossi"},
 "summary": {"docsAffected": 12, "topicsOrphaned": 3, "topicsThin": 2, "deadlines": 2, "decisions": 4,
             "shareOfCompany": 0.21, "severity": "high"},
 "orphaned": [{"topic": "Rossi", "docs": 4, "lastTouched": "2026-11-30", "files": [{"id": 12, "name": "a.md", "path": "Projects/Rossi"}]}],
 "thin": [{"topic": "Logistik", "others": [{"id": "ben", "name": "Ben Keller"}], "docs": 3}],
 "deadlines": [{"title": "Vertrag laeuft aus", "date": "2027-02-15", "file": {"id": 12, "name": "a.md", "path": "Projects/Rossi"}}],
 "decisions": [{"text": "Wir haben beschlossen ...", "date": "2026-10-01", "file": {"id": 12, "name": "a.md", "path": "Projects/Rossi"}}],
 "successors": [{"id": "ben", "name": "Ben Keller", "covers": 3, "share": 0.6}],
 "galaxy": {"lost": [12, 13], "weakened": [20]},
 "handoverAvailable": false}
```
* Person not visible to the current user, or unknown: HTTP **404** `{"error":"not found"}`, byte-identical for both cases (no user enumeration). A missing/overlong `person` gives the same 404.
* `docsAffected`: visible documents the person owns or is contact person of.
* `topicsOrphaned`: topics nobody else (among visible people) covers. `topicsThin`: topics with exactly one other person. `thin[].others` always has exactly one entry.
* `shareOfCompany` 0..1 = (docs in orphaned topics + 0.5 * docs in thin topics) / total visible docs (2 decimals).
* `severity`: `critical` if share >= 0.25 or orphaned >= 10; `high` if share >= 0.12 or orphaned >= 5; `medium` if share >= 0.04 or orphaned >= 2; else `low`.
* `orphaned`/`thin`: at most 25 each, biggest first; `files` max 5 per topic. `lastTouched` = newest modification date of the topic's documents.
* `deadlines`: upcoming (today .. +365 days) deadlines found in documents where the person is the owner or the only coverage, max 20, soonest first. `decisions`: same documents, newest first, max 20. `summary.deadlines/decisions` are the numbers returned.
* `successors`: other visible people ranked by how many of the person's topics they cover directly or in an adjacent topic (shares a rare term); max 5; `share` = covers / person's topics.
* `galaxy.lost`: ids of documents in orphaned topics; `weakened`: documents in thin topics (max 1500 each). Ids refer to the same documents the Galaxy shows.
* `handoverAvailable`: true only when the simulated person is the current user (the handover book `GET /api/handover` is built from the requesting user's own files).
* All names/paths/files are limited to what the current user sees in "Who knows" / search.

## 3. Settings

* GET `/api/blackout/settings` -> `{"enabled": true}` (works also when disabled: `{"enabled": false}`).
* Admin: `PUT /api/admin/blackout` body `{"enabled": true|false}` -> `{"enabled": bool}`. Alias with the same behaviour: `PUT /admin/blackout`. Admin only, CSRF as other admin routes. App config key `blackout_enabled`, default on. Also available through `POST /api/admin/settings` as `blackout_enabled`, and returned by `GET /api/admin/settings` in `settings.blackout_enabled`.
* The page's initial state (`config`) now also carries `blackout: bool`.

## 4. Page assets

`PageController` loads, in this order: `cb-i18n`, `cb-i18n-060`, `cb-galaxy`, `cb-avatar`, `cb-chat`, `cb-blackout`, `cb-app` (scripts) and `companybrain`, `cb-blackout` (styles). The files `js/cb-blackout.js`, `js/cb-i18n-060.js`, `css/cb-blackout.css` are provided by the frontend.

## 5. CLI

`occ companybrain:blackout <user> [--person=<id>] [--json]` runs the same logic as `<user>` (what that user would see). Without `--person` it lists the people; with it it prints the simulation. The command must be listed in `appinfo/info.xml` (`<command>OCA\CompanyBrain\Command\Blackout</command>`).

## Change log
* 0.6 draft: first version of this contract.
* `exclusive` is a number of TOPICS (not documents). `PUT /api/admin/blackout` with a missing/false `enabled` switches off.
* Tested on NC 35 and NC 32 (tests/e2e/test_blackout.py).
