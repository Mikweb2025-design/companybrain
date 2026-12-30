# Changelog

## 0.12.0 - Last Exit (2026-12-30)
- **New: Last Exit** (Ultima uscita, Letzter Ausstieg). The last day to cancel a contract is usually written nowhere. Company Brain reads end date (or start and length), notice period and renewal clause in German, Italian and English and works it out: "274 days left to get out. After that it renews for another 12 months."
- Every contract is a road on a time line: open up to its last door, hatched when it is too late, dashed once it renews. Open one to see the calculation (term ends − notice period = last exit), the sentences it comes from, and what is at stake when a recurring fee is stated.
- Missed windows, renewals that already happened, weekend deadlines, offers or drafts and contradicting clauses are pointed out. Documents with a notice period but no date are listed with what is missing; nothing is assumed. Not legal advice.
- One click adds the day to your calendar (.ics file with a reminder two weeks before) or saves a cancellation draft in the language of the contract into your Files.
- No AI, no new tables. Every document is checked against the live file system before it is read; at most 800 documents with cancellation wording, newest first. Only clear wordings are recognised.
- The guided tour has a new step. Tests: 138 PHP tests and an end-to-end test with two users (`tests/e2e/test_lastexit.py`).

## 0.11.0 - Crash Course (2026-12-26)
- **New: Crash Course** (Corso lampo, Schnelleinstieg). Name a customer or project and get the shortest reading path into it: "Read 6, not 21." Each step is the document that adds the most per minute of reading, with what you learn from it (values that apply today, announced changes, disagreements, proposals, decisions), each with its sentence.
- All documents of the topic lie on a time line; the chosen ones rise with what they add. Pick the essentials (80 %), 10 minutes, 20 minutes or everything, and compare with reading the newest files for the same time. Tick what you read and see how much you now know.
- "Do not start here": documents that state outdated figures and are not needed. Who to ask. Save the path as a Markdown checklist into your Files.
- No AI, no new tables. Every document is checked against the live file system before it is read; at most 300 documents per topic. Only what the app recognises is counted, not the whole text. Ticks stay in the browser.
- The guided tour has a new step. Tests: 123 PHP tests and an end-to-end test with several users (`tests/e2e/test_crashcourse.py`).

## 0.10.0 - X-Ray (2026-12-23)
- **New: X-Ray** (Radiografia, Röntgenblick). Paste an offer, email or contract before you send it, or pick one of your files: the draft appears on a light table and every price, discount, notice period, payment term, warranty and date is judged against what your other documents say today.
- Verdicts: outdated, does not match, not valid yet, documents disagree, date already passed, possibly outdated, only proposed, no evidence, confirmed. Each with the sentence, file and date it rests on. Numbers that have no reference are counted and named as not checked.
- One click switches the outdated figures to today's values; copy the corrected text. No file is changed and the draft is not stored.
- The topic is found from the names in the draft and can be switched. No AI, no new tables. Every document is checked against the live file system before it is read; at most 300 documents per topic. A draft is checked against one topic at a time, up to 20,000 characters.
- The guided tour has a new step. Tests: 112 PHP tests and an end-to-end test with several users (`tests/e2e/test_xray.py`).

## 0.9.0 - Ripple effect (2026-12-23)
- **New: Ripple** (Effetto domino, Dominoeffekt). Pick a value of a customer or project (price, notice period, discount, delivery date ...), type the new one and watch it travel: every document that still states it, with the sentence before and after. Or keep the current value and see which documents were left behind; a value already announced for later is filled in for you.
- Places are sorted into: has to change, older figure, different value, same figure without its name (please check), proposal or estimate, minutes and receipts (normally not edited), already up to date. Tick what is done and save the checklist as Markdown into your Files.
- No file is ever changed. No AI, no new tables, nothing stored. Every document is checked against the live file system before it is read. At most 300 documents per topic. Ticks are only kept in the saved checklist.
- The guided tour has a new step. Tests: 103 PHP tests and an end-to-end test with three users (`tests/e2e/test_ripple.py`).

## 0.8.0 - Storyline (2026-12-22)
- **New: Storyline** (Werdegang, La storia di). Type a topic, a customer or a project and scrub through its history like a film. The topic is a river as wide as its document activity, decisions lie in it as stones, the people who carried it line the bank, and quiet stretches are named.
- **Values over time**: the same price, rate, discount, notice period, payment term, delivery date and similar is recognised across documents and drawn as a line that steps when the value changes. Every step has its source sentence, file and date, and says which date was used (file name, document or file date). Proposals never count as the value; ranges, negations and statements with several possible numbers are left out, and the page says how many.
- **As of a day**: put the playhead on a date and read what was known and valid on that day, including values that were already announced. Files changed since then are pointed out.
- Save the story, or the state of a day, as Markdown with sources into your Files. Links to and from the briefing, the decisions and the checks.
- No AI, no new tables, nothing stored. Every document is checked against the live file system before it is read (revoked shares, `.nobrain`). At most 300 documents per topic; more are pointed out.
- The guided tour has a new step. Tests: 90 PHP tests, a browser/PHP twin test for the state of a day, and an end-to-end permission test (`tests/e2e/test_storyline.py`).

## 0.7.0 - Meeting briefing
- **New: Meeting briefing.** Type a topic or a person and get one ready page: decisions, upcoming deadlines, open contradictions and who knows about it, all from files you can open right now (live permission check, nothing stored). A copy button puts the whole briefing on the clipboard as Markdown for your meeting notes. `GET /api/briefing?q=…`; Italian, German and English.

## 0.6.1 - store picture
- New headline picture for the Nextcloud App Store ("Your company remembers.") and a new screenshot order. No code changes.

## 0.6.0 - Blackout
- **New: Blackout, a knowledge-loss simulator.** "What happens to the company's knowledge if Anna leaves tomorrow?" Pick a person and watch their stars go dark in a short cinematic scene: topics left without anyone turn red, topics with one person left turn amber, and the counters show documents, topics, deadlines and decisions at risk. Then the rescue phase: suggested successors light the gaps up again, with clickable files, the deadlines and decisions at risk, and a button to prepare the handover book.
- Knowledge exposure, not an assessment of people: the scene shows only documents the current user can already open (checked live, never from the index alone), nothing is stored, a person who is unknown or not visible answers exactly like a missing one, and an administrator can switch the feature off (Admin settings). See docs/PRIVACY.md (for works councils) and docs/SECURITY.md.
- `occ companybrain:blackout <user> [--person=<id>] [--json]` prints the same simulation. German, English and Italian; honours reduced motion, works with the keyboard and screen readers and on phones.
- Tests: 60 PHP tests and 71 end-to-end checks on Nextcloud 35 and 32 with five synthetic users (visibility between users, revoked shares, `.nobrain`, deleted files, admin switch, CSRF).

## 0.5.0 - security and privacy audit
Read docs/SECURITY.md and docs/PRIVACY.md. Recommended update for everybody.
- **Fixed (high)**: decisions, deadlines, checks, galaxy and the handover book are now re-checked against the live file system for every file, like answers already were. Before, a revoked share, a removed group membership, a moved or deleted file or a tightened team-folder ACL stayed visible there (names, folders, keywords, sentences) until the next index run.
- **Fixed (high)**: `.nobrain` is honoured in the owner's folder tree too (a shared sub-folder below a marked folder was indexed), and takes effect at once when added later.
- Shares with download disabled and files encrypted by server-side encryption are no longer indexed or shown.
- Folder-path words are no longer part of the index (they could reveal folder names above a shared item). Every file is read again once after the update.
- Deleting a file or folder removes it from the index immediately. Removing the app drops its tables.
- Hostile files: zip bombs are read through a capped stream, `pdftotext` runs under a hard timeout and memory limit, at most 100 000 files per user and run.
- AI: off by default (existing installs keep a value that was saved before; check Administration settings), sources are marked as untrusted data in the prompt, only this app's tasks are returned, output capped.
- Rate limits on index, ask, AI and handover save. The handover book is only written into a folder owned by the user. Person-to-account matching respects the user enumeration setting.
- New: `occ companybrain:purge <user>|--all`; the occ commands check that the user exists.
- Tests: 40 service/domain tests (254 checks) and end-to-end permission tests on Nextcloud 35 and 32 (`tests/e2e`). Documentation: SECURITY, PRIVACY, third-party notices.

## 0.4.1
- App Store listing: the Italian summary was longer than the store allows (128 characters); shortened. No functional changes.

## 0.4.0
- New app shell: sidebar navigation, content centered and always scrollable (the page was cut off before), soft modern surfaces, centered hero, smaller screens get a top bar.
- Admin settings (Settings > Administration > Company Brain): default assistant name and look, show/hide the chat, allow/forbid the AI rephrase button, maximum file size, excluded folders, disabled file types, background refresh interval, age after which a document counts as outdated, deadline horizon, index statistics and a "re-read all files" button.
- Copy an answer with its sources; press / to jump to the search box.

## 0.3.0
- Interactive guided tour (10 steps, it/de/en): spotlights the search box, examples, the four overview tiles, every tab, the index status and the assistant. Starts on first visit, replay with the Guide button.
- Clearer home: four overview tiles (documents, decisions, deadlines in 60 days, alerts) that open the matching page.
- Styles are now scoped under #cb-root, so the host theme's generic button and input styling can no longer break the menu or buttons; solid canvas instead of the wallpaper showing through; tab icons; dotted hero.
- Deadlines no longer show raw note tags like [due:2026-12-19]; the file name is used when no readable text is left.

## 0.2.0
- Neural Assist, the chat assistant: a realistic cybernetic character (four portraits plus an abstract orb; the name and look are changeable in its settings; status ring for thinking/speaking, follows the cursor) that answers from your documents with sources, lists deadlines, decisions and consistency checks, and can read answers aloud (browser voice, off by default).
- New editorial look: serif type, mono labels, one accent colour, no cards or gradients.

## 0.1.0
First release: ask with sources, who-knows, decision memory with deadlines, consistency checks, handover book, 3D galaxy; background indexing, `.nobrain`, occ commands `companybrain:index|ask|handover`.
