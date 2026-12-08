# TBT Speaking Cards — Claude Code guidance

Keep this file concise. It is loaded at the start of every Claude Code session.

## Start here

- Work from the task; do not scan the repository by default.
- Check `git status`, use targeted search, and read only the relevant files.
- The deployable plugin lives under `tbt-speaking-cards/`. `docs/` holds the spec and the approved prototype (`SPEC-0.1.0.md`, `PROTOTYPE-0.1.0.html`); where they differ, the spec wins.
- Inspect the final diff before finishing. Never push to `main` (a push to `main` deploys).

## What it is

A WordPress plugin for The Blue Tree. Teachers build **sets of speaking cards**: the front shows a situation (title + a few sentences ending with a question) and a small square picture (layout A: picture left); the back shows the 1–4 words and expressions to use. A clone of TBT Flashcards 2.7.0's player; the builder's last stage is Translation Drill's "Approve and share".

## Files

- `tbt-speaking-cards.php` — header, constants (`TBT_SC_VERSION`, `TBT_SC_DIR`, `TBT_SC_URL`, `TBT_SC_POST_TYPE`, `TBT_SC_REST_NAMESPACE`), requires, fonts, Hub registry item.
- `includes/access.php` — `tbt_sc_can_use_tools()` (`tbt_use_teaching_tools` / `tbts_manage` / `manage_options`), `tbt_sc_user_owns_set()` (no admin bypass).
- `includes/cards.php` — CPT `tbt_speaking_set` (slug `speaking-cards`, no meta boxes), limits, `tbt_sc_sanitize_cards()`, `tbt_sc_publish_problems()`, image payloads.
- `includes/limits.php` — daily usage counters (`tbt_sc_usage_for_day()` is pure and tested).
- `includes/ai.php` — situation and picture through `TBT_AI`, saving pictures, uploads.
- `includes/rest.php` — `tbt-speaking-cards/v1`.
- `includes/player.php` — `[tbt_speaking_cards id="N"]`, `tbt_sc_render_app()` (modes inline / deck / single), the deck template hook, the draft preview (`?tbt_sc_preview={id}`).
- `includes/tools.php` — `[tbt_speaking_sets builder="…"]` (library), `[tbt_speaking_builder library="…"]` (builder).
- `templates/single-deck.php` — the bare deck page (also the draft preview).
- `assets/css|js/player.*` — the player (`.tbt-speaking-app`, children `sc-*`); `assets/css|js/tools.*` — the teacher pages (`.tbtsc-*`).
- `assets/js/lib/qrcode.min.js` (byte-identical to Drill's), `assets/vendor/tbt/tbt-tokens.css` (byte-identical to Flashcards'), `assets/img/tbt-logo-*.png` (Flashcards').

## Data contracts (additive only)

- `_tbt_sc_cards` — JSON list of `{ "title", "situation", "phrases": [], "image_id" }`.
- `_tbt_sc_level` — `B1`, `B2` (default) or `C1`. `_tbt_sc_topic` — ≤ 120 chars.
- User meta `_tbt_sc_usage` — `{ "date": "Y-m-d" (site date), "sets", "images", "texts" }`.

## Limits (filter `tbt_sc_limits`)

1–4 phrases per card (60 chars each), 1–10 cards per set, title 80, situation 450. Per teacher per day: 5 new sets (first save), 50 AI pictures, 100 AI situations; uploads and failed calls don't count. Administrators are unlimited (filter `tbt_sc_unlimited`). At a limit the route answers 429.

## AI

- Only through TBT Hub's `TBT_AI` (slot `speaking_cards`): `TBT_AI::text()` for situations (`json_schema` wrapped as `['name','schema']`, strict, `additionalProperties: false`), `TBT_AI::image()` for pictures. Never call OpenAI directly; never copy `TBT_AI`.
- Fails open: without Hub or a key, `tbt_sc_ai_text_ready()` / `tbt_sc_ai_image_ready()` are false and the builder hides those buttons and their bulk links.
- Keep the system prompt and the picture prompt wording (spec T6).
- Never log keys or base64 image data.

## Rules to keep

- Front-end lists and mutations are owner-scoped for everyone; wp-admin is the cross-user view.
- The public cards route serves published sets only; drafts go through `/preview-cards` (owner, or admin for the preview page) with the REST nonce.
- All card text reaches the DOM through `textContent` / `value`. Escape PHP output for its context.
- Deck page, tool pages and the cards routes send nocache headers (plus `X-LiteSpeed-Cache-Control: no-cache`).
- The player's `fitFaces()` is Flashcards' unchanged (only the class names differ); the deck progress bar keeps Flashcards' behaviour.
- Never reuse another plugin's class names.

## Validation

```bash
for f in tbt-speaking-cards/tbt-speaking-cards.php tbt-speaking-cards/includes/*.php tbt-speaking-cards/templates/*.php; do php -l "$f"; done
php tbt-speaking-cards/tests/test-cards.php
node --check tbt-speaking-cards/assets/js/player.js && node --check tbt-speaking-cards/assets/js/tools.js
```

## Deploy

Merging to `main` runs `.github/workflows/deploy.yml` (FTPS, `./tbt-speaking-cards/` → `/tbt-speaking-cards/`, `*.md` excluded). It needs the `FTP_SERVER`, `FTP_USERNAME` and `FTP_PASSWORD` secrets. After the first deploy: activate the plugin, then Settings → Permalinks → Save once, then purge LiteSpeed's cache.
