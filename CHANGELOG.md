# Changelog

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
