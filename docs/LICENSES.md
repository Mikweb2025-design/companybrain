# Third-party notices

Company Brain is licensed under **AGPL-3.0-or-later** (see `LICENSE`). Last audit: 2026-12-10.

## Shipped with the app

| Component | Source | Licence | Where |
|---|---|---|---|
| Galaxy 3D renderer, charts, tour, chat UI | own code, no libraries, canvas/DOM only | AGPL-3.0-or-later | `js/`, `css/` |
| Assistant portraits `nora`, `marco`, `cyber`, `elena` | generated locally with FLUX.2 klein 4B (flux2-klein-4b weights, Apache-2.0 by their publisher) from own prompts; synthetic faces of people who do not exist | own work, AGPL-3.0-or-later | `img/*.jpg` |
| Orb avatar, app icons | own SVG | AGPL-3.0-or-later | `js/cb-avatar.js`, `img/*.svg` |
| Fonts | system font stacks only, nothing is loaded from a network | n/a | `css/` |
| Nextcloud server API (OCP) | the host platform, not bundled | AGPL-3.0-or-later | `lib/`, `appinfo/` |

No PHP or JavaScript dependency is bundled (no `vendor/`, no `node_modules`). Optional runtime tool: `pdftotext` from poppler-utils (GPL), called as a separate process when installed; not distributed with the app.

## Development tooling (not shipped)

Python 3 with Pillow (screenshot quantising), Playwright (QA), Docker images `nextcloud` (AGPL-3.0). The Nextcloud apps `groupfolders` (AGPL-3.0) and `files_external` (AGPL-3.0) are used only in test containers.
