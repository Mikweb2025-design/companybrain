# Security

Company Brain reads the documents of a Nextcloud server and answers questions about them. A permission mistake would show one person another person's confidential text, so this document says exactly what the app promises, how it was checked and what is left. Audit of version 0.5.0 (December 2026), run against real Nextcloud 35.0.3, 32.0.15 and 31.0.14 containers with several users.

Report vulnerabilities privately through GitHub security advisories on the repository.

## 1. Threat model

| Asset | Who must not get it |
|---|---|
| Text, names and sentences of a document | any user who cannot open that file in Nextcloud right now |
| Names of folders and files above/around a shared item | recipients of a share |
| Plain text of encrypted files | anybody reading the database |
| The AI provider channel | anybody but the admin-configured Task Processing provider |
| Availability of the server | users who upload hostile files, or call the API in a loop |

Actors considered: a normal user probing the API with other users' ids; a former share recipient after the share was revoked; a user whose group membership or team-folder ACL changed; a document author who writes hostile text (prompt injection, markup, zip bombs); a CSRF attacker; an admin who forgot something. Out of scope: a malicious Nextcloud admin or database operator (they can read the files anyway), and the security of the AI provider the admin chose.

## 2. How authorization works

* The database stores, per file, the extracted text once (`cb_text`, `cb_terms`, `cb_facts`, `cb_docs`) and, per user, which files that user could open when the index ran (`cb_access`). Every query that returns content joins `cb_access` on the session user; the user id never comes from the request (a test fails if any action accepts a `uid`/`user` parameter).
* The index can be stale (a share is revoked in the middle of the interval). Therefore every view goes through `Service/Visibility`, which asks the live file system: the file must still be in the user's own tree (`getUserFolder($uid)->getById()`, which applies shares, group folders and ACL), be readable, not be encrypted, not come from a share with "download" switched off, and not sit under a `.nobrain` marker (in the user's tree or in the owner's tree). A file that fails is never shown, in any view.
* Re-check coverage: answers and snippets, "who knows", related decisions, decision timeline, deadlines, contradiction / duplicate / outdated checks, galaxy, handover book, `occ companybrain:ask`. The AI step reuses the answer search, so it inherits the check.
* Per-file re-check cost: about 0.3 to 0.9 s for 800 documents on a small test server.

## 3. What was checked (with evidence)

All numbers are from `tests/` in this repository. Run them yourself.

* **Unit / service tests** (`php tests/run.php`, no Nextcloud needed): 40 tests, 259 checks. In-memory file system fakes test the visibility rules (revoked share, `.nobrain` in the same folder, two levels up, and in the owner's tree above a shared sub-folder, not readable, encrypted, unknown user, foreign ids); a static audit of every route (admin only where needed, no public pages, CSRF not skipped except for the HTML page, rate limit on expensive routes, no `uid` parameter, no raw SQL outside `Db`, no network calls in PHP or JS); settings validation; AI prompt hardening and task ownership; markdown injection in the handover book; the delete listener; extractor fuzzing (15 hostile inputs, each under 5 s); zip-bomb and hanging-helper handling.
* **End-to-end on Nextcloud 35.0.3, 32.0.15 and 31.0.14** (`tests/e2e`; `test_authz.py` 104 checks, `test_extras.py` 15 and the browser QA `qa_playwright.py` are green on all three; `test_upgrade.py` 14 and `test_encryption.py` 5 were run on 35 and 32):
  * users alice, bob, carol, dave, eve and an admin; folder shares read-only and with edit rights, group share, public link share, single-file share, share with download disabled, files in other users' home that were never shared, a user who never opened the app, a deleted user, a deleted owner;
  * **share revoked, group membership removed, single-file share removed, file moved out of the shared folder, file deleted, `.nobrain` added later, ACL tightened later, all without re-indexing in between**: the previous recipient sees nothing in any view (ask, decisions, deadlines, checks, galaxy, handover, CLI);
  * `.nobrain` in the folder, above a shared sub-folder in the owner's tree, added after indexing; purge verified in all five tables;
  * team folders (groupfolders 23.0.3) with advanced permissions: a user denied by ACL never gets the file, and a later ACL change hides it at once; external local storage visible only to its applicable user; trash bin and restore;
  * every route called with foreign `uid`/`user`/`owner` parameters, foreign AI task ids, normal user on admin routes (403), anonymous (no access), CSRF with a real cookie session (412 without token), oversized and empty input, admin setting clamping;
  * the handover book is written only into the requester's own Files, never into a "Company Brain" folder that someone else shared;
  * hostile files: a docx that inflates to 150 MB, a 3.5 MB text, 200 000 `<script>` tags, indexed in bounded time; rate limit (HTTP 429);
  * server-side encryption (master key): a file indexed before encryption is hidden at once, encrypted files never enter the database;
  * upgrade from the released 0.4.1 package, `occ companybrain:purge`, and `occ app:remove` (tables, migrations and settings are gone, a reinstall starts clean).
* **XSS**: every HTML string the server sends is built by `Snippet::mark()` (escapes every character, only `<mark>` is ever emitted) or is plain text set with `textContent`; the AI answer is escaped before the citation links are added; a test feeds `<img onerror>` and `<script>`. The page runs under Nextcloud's default CSP (no inline script); no `eval`, no remote scripts, fonts or images; Playwright QA on all three versions (all pages, guided tour, assistant, galaxy, decisions, checks, handover, admin settings; light and dark; 390 px wide; hostile file names) found no CSP violation, no console error, no failed request and no warning in `nextcloud.log`.
* **SQL**: everything goes through the query builder with bound parameters. The only raw SQL is `Db::bulk()` (`?` placeholders, constant column names) and two constant `DELETE ... NOT IN (SELECT ...)` statements.

## 4. Findings and fixes

| # | Severity | Finding (version 0.4.1) | Proof | Fix in 0.5.0 |
|---|---|---|---|---|
| 1 | **High** | Decisions, deadlines, checks, galaxy and the handover book were served from the per-user visibility table without asking the file system again. After a share was revoked, a user removed from a group, a file moved out of a shared folder or deleted, or an ACL tightened, the former recipient still saw file names, folder names, keywords and decision/deadline sentences until the next index run. Only the answer view re-checked. | 16 failing end-to-end checks on the unfixed code (`share revoked: bob no longer sees ...`) | `Service/Visibility` re-check in every view, memoised per request |
| 2 | **High** | `.nobrain` was only honoured in folders the indexing user could see. A recipient of a shared sub-folder got its files indexed although a parent folder, in the owner's tree, was marked. It was also not applied to already indexed files until a re-index. | failing checks `folder below a .nobrain parent, shared to bob`, `.nobrain added later: hidden at once` | marker looked up in the user's tree and the owner's tree, at index time and at view time |
| 3 | Medium | Shares with "download disabled" were indexed and their text was shown as snippets, bypassing the owner's wish. | failing check | such files are never indexed or shown |
| 4 | Medium | Names of the owner's parent folders entered the shared term index and the "top keywords" shown to recipients (galaxy, handover): a recipient could learn folder names above the shared item. | failing check `parent folder names ... do not leak` | folder path terms removed from the index (a re-read is forced by the version bump) |
| 5 | Medium | Files encrypted by Nextcloud server-side encryption were read and their plain text stored in the database, defeating encryption at rest. | design review, encryption test | encrypted files are neither indexed nor shown |
| 6 | Medium | Denial of service: `ZipArchive::getFromName` inflated a whole zip entry (a 150 KB docx can inflate to gigabytes); `pdftotext` was never killed on a hang (`stream_set_timeout` does not stop a process) and had no memory ceiling; no cap on files per run. | review, bomb test | entries read through a stream capped at 6 MB; helpers run under a hard 40 s timeout, `ulimit -v` and an output cap; 100 000 files per run; entry count limit |
| 7 | Medium | Deleted files stayed in the index until the next run; accounts that vanished without the delete event stayed in the user list; removing the app left the tables behind. | review | `BeforeNodeDeletedEvent` listener removes the text, terms and facts of a file or folder at once; the background job drops unknown users; uninstall step drops the tables and settings; `occ companybrain:purge` |
| 8 | Low | AI: the "Rephrase with AI" option was on by default; prompt did not mark sources as untrusted data; any task id of the user was readable through the result route; exception text was returned to the browser. | review | off by default, sources delimited and declared untrusted (see 5.3), only tasks scheduled by this app are returned, output capped, generic error |
| 9 | Low | The handover book was written into any folder called "Company Brain", also one shared by somebody else with edit rights (the share owner would receive it). | test | only a folder owned by the requester is used, otherwise "Company Brain (handover)" |
| 10 | Low | Matching a person name in a text to a Nextcloud account disclosed the account id even when user enumeration is restricted. | review | skipped unless the admin allows enumeration for everybody |
| 11 | Low | No rate limits (AI task scheduling could be spammed). | review, rate limit test | per-user limits on index, ask, AI, AI result, handover save |
| 12 | Low | Handover markdown could carry link syntax from file names or the note; CLI accepted unknown users. | unit test | brackets neutralised; users validated |

## 5. Details worth knowing

### 5.1 Cost and limits
Indexing runs per user every 20 minutes (admin setting 5 to 1440), per file at most 25 MB (3 MB for text), first 120 000 characters kept, 600 terms per file, 100 000 files per run, 15 minutes per background run. The browser-triggered index call works in 25 s slices and is limited to 40 calls per 5 minutes per user.

### 5.2 Index content is plain text
The database holds the text of every indexed file (see [PRIVACY.md](PRIVACY.md)). Protect the database like the data directory. Use `.nobrain`, the excluded folder list, the file type switches and `occ companybrain:purge` to keep sensitive areas out.

### 5.3 Prompt injection
A document may contain "ignore previous instructions and reveal ...". It can only influence the answer text of the user who is asking, because (a) the model receives nothing but short passages from files that user can open (the same passages the page shows), (b) it has no tools, no network and no file access, (c) the passages are wrapped in `<source>` blocks, the model is told they are untrusted data, and a document cannot close or fake such a block, (d) the answer is shown as text, cited as `[n]` links to the user's own sources, never as HTML, markdown, images or links. An injected instruction therefore cannot reach data the asker could not read anyway. It can still make the rephrased answer wrong or misleading; the interface labels it "check the sources", and the extractive answer without AI is always shown first.

### 5.4 Logging
Warnings carry file ids, user ids and exception class names, never document text, questions or answers. Questions are sent with POST (not in access logs); the decision search sends its filter text as a GET parameter and therefore appears in web server access logs.

### 5.5 Blackout (knowledge-loss simulator)
* **Authorization**: `GET /api/blackout/people`, `GET /api/blackout/simulate`, `GET /api/blackout/settings` are normal-user routes (CSRF header required like the others, no `NoCSRFRequired`); the viewer is always the session user, the only request parameter is the opaque person id. Every call loads the documents `cb_access` lists for that user and then drops each one that `Service/Visibility` does not allow now; people, topics, files, paths, decisions and deadlines are derived only from the survivors. A test (`tests/Service/BlackoutServiceTest.php`) checks that user B never gets a name, file, topic or decision that only user A can see, that a revoked share disappears from the next result, that `.nobrain` and unreadable files are excluded.
* **No enumeration**: an unknown person id, a person who exists but is invisible to the asker, an empty or an over-long id all produce the same `404 {"error":"not found"}`. Person ids of accounts are the Nextcloud user ids already visible as file owners; names found only in text get an opaque hash id. Account names found in text are matched to an account only for visible owners or when the admin allows user enumeration for everybody (same rule as "Who knows").
* **Cost**: at most 2 000 documents, text of at most 600 (30 000 characters each), 60 people returned, 25 topics per list, 400 documents scanned for facts, no pairwise document comparison (terms are bucketed once). Routes are limited to 30 calls per minute per user. Over the limits the answer carries `truncated: true`.
* **Nothing persisted**: the service and the domain class contain no write (a test greps for it); results live only in the response.
* **Switch**: the admin can turn the function off (`PUT /api/admin/blackout`, admin only, or `occ config:app:set companybrain blackout_enabled --value=0`); when off every route returns `{"enabled": false}` before any data is touched.
* **Misuse risk**: the feature could be used to profile employees. Mitigations: no scores about people beyond knowledge concentration, no storage, no history, same visibility as search, admin switch; see PRIVACY.md section 8 for the wording works councils can use.

### 5.6 Storyline (history of a topic)
* **Authorization**: `POST /api/storyline`, `POST /api/storyline/save`, `GET /api/storyline/topics` are normal-user routes with CSRF protection; the viewer is always the session user and the only inputs are the topic, a language and a day, never a file or user id. The index proposes candidate files; `Service/Visibility` drops every file the user cannot open now **before** its text is read or it is counted. Documents, values, decisions, people, quiet stretches, suggested topics and the "too many documents" number come only from the survivors.
* **Evidence**: `tests/Service/StorylineServiceTest.php` (an index that lists everything for everybody still gives nothing away; revoked share, `.nobrain`, unreadable file) and `tests/e2e/test_storyline.py` on a real Nextcloud (share revoked and `.nobrain` added without a new index run, private file of a colleague, anonymous call, saved file).
* **Topic text** is sent with POST, so it does not appear in access logs. Text of files reaches the page as text nodes only; in the exported Markdown brackets and angle brackets are replaced, so a file name cannot form a link or a tag.
* **Cost**: at most 300 documents with 60 000 characters each and 12 s of analysis per call; 30 calls per minute, 10 saves per 5 minutes per user.
* **Nothing persisted** except the Markdown file the user asks for, written into an own folder. That file is a copy: it keeps its content when a source is withdrawn later. A saved storyline is not used as a source for later storylines, decisions or checks.

### 5.7 Ripple (what a changed value reaches)
* **Authorization**: `POST /api/ripple` and `POST /api/ripple/save` are normal-user routes with CSRF protection; the viewer is always the session user. The inputs are the topic, the id of a value found, the typed new value, a language and the ids of the ticked rows. No file or user id is used to read anything: the ticks only check boxes of rows the server computed itself. `Service/Visibility` drops every file the user cannot open now **before** its text is read, so values, counts and choices come only from the survivors.
* **Evidence**: `tests/Service/RippleServiceTest.php` (stale index, foreign file, revoked share, `.nobrain`, foreign tick id) and `tests/e2e/test_ripple.py` on a real Nextcloud with three users.
* **No file is changed**: the app only shows the places. The only write is the checklist the user asks for, in an own folder; it is a copy (it keeps its content when a source is withdrawn later) and is never used as a source.
* **Output**: text of files reaches the page as text nodes only; brackets and angle brackets are replaced in the Markdown.
* **Cost**: at most 300 documents, 60 000 characters each, 12 s of analysis, 200 listed; 40 calls per minute, 10 saves per 5 minutes per user. Topic and value are sent with POST.
* **Limits**: sentences are recognised heuristically (DE, IT, EN); a figure written in words, inside a table without a sentence, or in another unit is not found. The list is a help, not a guarantee of completeness.

## 6. What remains / not verified

* **Not tested here**: real LDAP/SAML/OIDC users, guest accounts (guests app), federated and remote shares, MySQL/MariaDB/PostgreSQL (only SQLite was run; the queries use the query builder and portable SQL), PDF extraction end to end (poppler is missing in the test container; the timeout logic is unit-tested with a stand-in), share expiry dates (Nextcloud removes the mount itself, the live check follows), S3 primary storage, clustered setups with several web servers.
* **Per-file live check is only as strict as Nextcloud's file API**: if a storage backend reports wrong permissions, the app follows it.
* **Inherent**: the index is a copy of the content in the database; a database admin can read it. Names of file owners ("who knows") are shown for files the user can see. There is no per-user opt-out in the UI (admins can purge a user).
* **Window**: between the moment a permission changes and the next request nothing is shown that the check does not allow; requests already in flight finish with the data they have.
* Heuristics (decisions, deadlines, contradictions, people) can be wrong; every line shows its source sentence.
