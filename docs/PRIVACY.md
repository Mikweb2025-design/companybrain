# Privacy

What Company Brain stores, why, for how long, and how to remove it. Version 0.5.0.

## 1. Short version

* The app indexes the files of users who opened it, inside your own Nextcloud database. Nothing is sent anywhere, with one optional exception (section 5).
* Each person only gets answers from files they can open in Nextcloud at that moment.
* Questions and answers are not stored. There is no usage tracking and no profile of any person.
* Deleting a file, a user or the app removes what was stored about them.

## 2. What is stored (database tables with the prefix `cb_`)

| Table | Content | Personal data |
|---|---|---|
| `cb_docs` (one row per file) | Nextcloud file id, file name, mime type, size, modification time, etag, **owner's user id**, SHA-1 of the normalised text (duplicate detection), text length, 14 keywords of the file, indexing time | file name, owner id |
| `cb_text` (one row per file) | the **plain text of the file**, first 120 000 characters | whatever the document contains |
| `cb_terms` | up to 600 normalised words of the file with counts | words of the document |
| `cb_facts` | sentences (up to 640 characters) found to contain a decision, a deadline or a price/fee/notice period, with date and number | sentences of the document |
| `cb_access` | which **user id** may see which file, and the name of the user's top-level folder that contains it | user id, folder name |

Other places:
* App config: the list of user ids who opened the app, the admin settings (assistant name and look, size limits, excluded folders, file types, intervals, AI switch).
* User preferences: time of the last index run, ids of dismissed check results.
* A handover book is a normal Markdown file the user creates in his own `Company Brain` folder in Files, under his control.

Not stored: questions, answers, clicks, search history, IP addresses, anything about who asked what. Web server access logs may contain the filter text of the decision search (GET parameter).

## 3. Which files are indexed

Only text-like files (txt, md, csv, json, xml, html, pdf, docx, xlsx, pptx, odt, ods, odp and similar) of users who opened the app, up to 25 MB (3 MB for text). Never: folders with a `.nobrain` file (and everything below them, wherever the marker sits above a file), folders on the admin's exclude list, file types the admin switched off, files encrypted by Nextcloud server-side encryption, files that reach the user through a share with download disabled, trash bin, old versions, dot-files. A public link by itself indexes nothing.

## 4. Retention and deletion

| Event | What happens |
|---|---|
| file deleted or moved to the trash bin | text, terms, facts and access rows removed at once (also for every file inside a deleted folder) |
| file moved out of reach / share revoked / group membership or ACL changed | hidden at once (live check); the stored copy for that user is removed on the next index run (default every 20 minutes); the content row is removed when nobody can see the file any more |
| `.nobrain` added | hidden at once, purged on the next run |
| user deleted | all rows of that user and every file content nobody else can see are removed immediately |
| account vanished without the event | removed by the background job |
| user asks to be forgotten / works council opt-out | `occ companybrain:purge <user>` deletes everything stored for him and stops indexing until he opens the app again; `occ companybrain:purge --all` deletes the whole index |
| app removed (`occ app:remove`) | the `cb_` tables and all app settings are dropped |
| admin "re-read all files" | files are read again on the next run, nothing is kept longer |

The index lives and dies with the files: it never keeps text of a file that no longer exists or that nobody may open.

## 5. Optional AI (off by default)

If an administrator switches "Allow Rephrase with AI" on and has configured a text-to-text provider in Nextcloud (Task Processing), the button "Rephrase with AI" sends the question and at most about 7 000 characters of the passages already shown to the user to that provider through Nextcloud. Whether this leaves your server depends on the provider the admin chose (a local model: no; an external cloud: yes, then it is a transfer to that provider and has to be covered by your agreement with them). The task and its result are stored by Nextcloud's Task Processing like any other task. The app itself does not store them.

## 6. No other outside contacts

PHP code and JavaScript make no network requests: no telemetry, no update checks, no fonts or images from other servers. The assistant portraits are shipped inside the app.

## 7. Notes for companies and works councils (GDPR, Betriebsrat)

This is a technical summary, not legal advice.

* **Purpose**: finding and re-using company documents. The app is not designed for monitoring people. It does not record who searched for what, it does not rate employees, and the "who knows" view is built from the owners and from contact persons named in documents the asker can already open.
* **Data minimisation**: indexing is limited to users who opened the app, to files they can open, and can be narrowed with `.nobrain`, excluded folders and file types. Text is cut at 120 000 characters. Encrypted files are not read.
* **Access control**: described in [SECURITY.md](SECURITY.md); no user sees a file he could not open in Files.
* **Roles**: the Nextcloud operator is the controller of the index like of the files themselves; there are no processors in the app. If an external AI provider is connected, that provider is a processor/recipient for the passages sent.
* **Rights of data subjects**: access and erasure per user via `occ companybrain:purge`; documents themselves are governed by Nextcloud and their owners. Personal data inside documents is copied into the index (text, sentences), so a data subject's request about a document must also consider the index; deleting the file removes the copy.
* **Records of processing / DPIA**: list the five tables above, the retention rules in section 4 and the optional AI transfer in section 5.
* **Employees**: tell them that their documents are searchable by colleagues who can open them, that decisions and deadlines are extracted from them, and that the handover book is generated from their own files. Because the "who knows" view shows file owners, agree its use with your works council before roll-out if the law in your country requires it.
