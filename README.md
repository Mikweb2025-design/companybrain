# Company Brain

[![Donate with PayPal](https://img.shields.io/badge/Donate-PayPal-0070BA?style=for-the-badge&logo=paypal&logoColor=white)](https://www.paypal.com/donate/?business=info%40daniele-michelin.com&currency_code=EUR&no_recurring=1)

If this project helps you, you can support it with a **one-time donation** via PayPal (info@daniele-michelin.com). No subscription.

![Blackout: what happens to the company knowledge if a person leaves](docs/screenshots/blackout.gif)

**The memory of your company, inside Nextcloud.** Ask your files in plain language, find who knows, remember decisions, catch contradictions, hand over work, and fly through everything as a 3D galaxy. Everything runs on your server.

* **Ask**: answers come only from your documents and always show the source passage, file and date. No source, no answer. Optionally your own Nextcloud AI provider phrases the answer from those sources.
* **Who knows**: contact persons named in the documents (“Ansprechpartner: …”, “referente: …”), colleagues named in the matching passages, and the owners of the most relevant files.
* **Decision memory**: decisions, approvals and agreements as a searchable timeline, each with its sentence and file. Upcoming deadlines (“läuft aus am…”, “scadenza…”, “renewal…”) next to it.
* **Storyline**: type a customer or a project and scrub through its history like a film: documents as a river, decisions as stones, prices, notice periods and delivery dates as stepped lines, the people who carried it, and what was known and valid on any day, always with sentence, file and date.
* **X-Ray**: paste a draft (offer, email, contract) or pick a file before it goes out: every price, term and date is judged against your documents (outdated, does not match, not valid yet, confirmed, no evidence), with the source sentence; copy the corrected text. The draft is not stored.
* **Last Exit**: the last day to cancel every contract, worked out from term, notice period and renewal, with what is at stake, a calendar file and a cancellation draft.
* **Crash Course**: name a customer or project and get the shortest reading path into it ("read 6, not 21"), with what each document teaches you, how much you know at each step, and which old files not to start with.
* **Ripple**: change one price, term or date and see every document that would have to follow, sentence by sentence, before and after; tick them off and save the checklist.
* **Checks**: the same price / notice period / fee with different values in documents about one topic, identical duplicates, and price lists or manuals untouched for two years.
* **Meeting briefing**: type a topic or a person and get one page with decisions, deadlines, contradictions and who knows about it, ready to copy into your notes.
* **Handover book**: before holidays or when leaving, one click writes a Markdown handover (projects, recent work, deadlines, decisions, people) into your Files.
* **Neural Assist**: a chat assistant with a realistic cybernetic character (rename it and pick one of five looks in its settings). Ask in plain words; it answers from your documents with sources, lists deadlines and decisions, flags contradictions, and can read answers aloud.
* **Guided tour**: interactive steps show where to click and what each page does (first visit, or the Guide button).
* **Blackout**: "what if Anna leaves tomorrow?" Pick a person, watch their stars go dark in a short cinematic scene, and see which topics, deadlines and decisions would be left without anyone, who can cover them, and prepare the handover book. Only what you can already open, nothing stored, admin switch to turn it off. `occ companybrain:blackout <user> --json` prints the same.
* **Galaxy**: folders are constellations, documents are stars, shared rare terms are light between them. Search, fly, and watch the sources of an answer light up.

## Privacy and permissions

* **Only files a user can open are shown.** The index records who could open a file when it was read, but that is never trusted on its own: every view (answers, who knows, decisions, deadlines, checks, galaxy, storyline, ripple, X-Ray, handover book) asks Nextcloud again, for every file, whether the user can open it **right now**. A revoked share, a removed group membership, a tightened team-folder ACL, a moved or deleted file disappears at once, before the next index run.
* **Only users who opened the app are indexed** (or whom an admin indexes with `occ companybrain:index <user>`). Nobody else's files are read on their behalf.
* **`.nobrain`**: a folder containing a file named `.nobrain` is skipped completely, including everything below it. The marker is honoured wherever it sits above a file, also in the owner's folder tree when the file reaches you through a share, and also when it is added later (the file is hidden at once and purged on the next run).
* **Never indexed**: shares with "download" switched off, files encrypted by Nextcloud server-side encryption (their plain text would otherwise land in the database), public-link shares as such (a link grants nothing here; only files in the user's own file tree count), the trash bin and old versions.
* **Stored in your Nextcloud database**: the plain text of indexed files (first 120,000 characters), their words, and short decision/deadline/price sentences, see [docs/PRIVACY.md](docs/PRIVACY.md). Anyone with access to the database can read it. Deleted files, deleted users and removed apps are purged; `occ companybrain:purge <user>` erases one user's index on request.
* **No outside traffic from the app.** Company Brain itself never opens a network connection. The optional "Rephrase with AI" button (off by default, enabled by an admin) hands the question and the few passages already found to Nextcloud's Task Processing provider. If your admin connected an external cloud provider there, that provider receives those passages; with a local model nothing leaves the server. The model only ever sees passages the asking user can already read.
* The answer is extractive by design: it quotes the documents instead of inventing text.

What was checked, what was fixed and what remains: [docs/SECURITY.md](docs/SECURITY.md).

## Supported files

PDF (needs `pdftotext`, part of poppler-utils), Word/Excel/PowerPoint (docx, xlsx, pptx), OpenDocument (odt, ods, odp), Markdown, text, CSV, JSON, XML, HTML. German, Italian and English.

## Install

Nextcloud 31–35, PHP 8.1+. Unpack into `custom_apps/` and enable:

```bash
occ app:enable companybrain
occ companybrain:index <user>      # optional: index right away; otherwise the first visit does it
occ companybrain:ask <user> "What did we agree with Rossi?"
occ companybrain:handover <user> --lang=en --print
occ companybrain:purge <user>      # erase the index of one user (or --all)
```

## Develop

```bash
php tests/run.php          # domain + service tests (in-memory file system fakes), no Nextcloud needed
python3 tests/e2e/test_authz.py nc-brain35 8851   # end-to-end permission tests on a throw-away Nextcloud container (see tests/e2e)
bin/pack.sh                # dist/companybrain-<version>.tar.gz
bin/deploy.sh user@host    # install into a Nextcloud AIO container over ssh
```

AGPL-3.0-or-later.

## Credits
The assistant portraits in `img/` are AI-generated synthetic images of people who do not exist (FLUX.2 klein 4B, run locally). Third-party notices: [docs/LICENSES.md](docs/LICENSES.md).
