# TBT Speaking Cards 0.1.0 — new teacher tool

**Repo:** `aparatofan/tbt-speaking-cards` (empty today). **Version:** `TBT_SC_VERSION = '0.1.0'`.
**Work on a feature branch and open a PR.** A push to `main` deploys.

**Depends on:**
- **TBT Hub 1.8.0** (`specs/TBT-Hub-1.8.0-Images-SPEC.md`) for AI: `TBT_AI::text()` and `TBT_AI::image()`, slot `speaking_cards`. Deploy and confirm Hub 1.8.0 first.
- Without Hub, or without a key, the tool still works by hand and the AI buttons are hidden (fail open).

**Approved design:** `specs/TBT-Speaking-Cards-0.1.0-PROTOTYPE.html` (Mariusz, 8 Dec 2026), front **layout A** (picture left). Where this spec and the prototype differ, **this spec wins**. Save both into the repo as `docs/SPEC-0.1.0.md` and `docs/PROTOTYPE-0.1.0.html`.

**Reference code** (clone read-only with `git clone --depth 1`):

| Repo | What to copy from it |
|---|---|
| `aparatofan/flashcards` (2.7.0, `tbt-flashcards/`) | the player (markup, CSS, JS: flip, stack, `--fit`, nav, finish card, keyboard), the bare deck template, the access gate, the library page, page-finding helpers, the REST patterns, the fonts, the vendored `tbt-tokens.css`, the logos, `deploy.yml` |
| `aparatofan/translation-drill` (1.9.1) | the builder's stage cards and the **Approve and share** stage (markup, `refreshApprove()`, `save()`, `copyText()`, `drawQr()`, CSS), `assets/js/lib/qrcode.min.js` |
| `aparatofan/TBT-Hub` (1.8.0) | `TBT_AI` (call it, never copy it) |

The standard is `TBT-Approve-and-Share-STANDARD.md` (in Swipe's `docs/` and in the project). Drill's shipped code wins over it.

---

## What it is

A teacher builds a **set of speaking cards**.
- **Front:** a situation (title + a few sentences ending with a question) and a small square picture.
- **Back:** the 1–4 words and expressions students should use when they talk about it.

A set is used in three ways:
1. **In a lesson:** `[tbt_speaking_cards id="N"]`, like `[tbt_flashcards]`.
2. **As a presentation:** the set's own URL `/speaking-cards/{slug}/`, a full-screen deck like a Flashcards set's page, opened on the classroom screen.
3. **On a student's own device**, through the same link (or the QR code).

## Locked decisions (Mariusz, 8 Dec 2026)

1. **A clone of TBT Flashcards.** Same card, stack, nav, deck page, library and access rules. No phonetics, no audio, no CSV.
2. **Front, layout A:** the SITUATION tag, the picture on the left (a square), then the title and situation text on the right. With no picture, the text takes the full width.
3. **Back:** white text only, no pills, no situation title. An italic line *"Try using these words and expressions:"*, then the phrases one per line. Tag: PHRASES.
4. **Limits:**
   - per card: **1–4 phrases**;
   - per set: **1–10 cards**;
   - per teacher per day: **5 new sets** and **50 AI pictures** (5 × 10).
5. **Input:** cards are typed by hand, card by card. **"Write situation (AI)"** writes the title (if empty) and the situation from the card's phrases. Pasting a whole list is **not** wanted.
6. **Picture:**
   - **"Make picture (AI)"** uses OpenAI through Hub, in the style below;
   - **"Upload picture"** sends the teacher's own file into the Media Library;
   - the picture can be removed.
7. **Picture style (tested 8 Dec 2026):** hand-drawn ink lines with flat colour fills, a magazine spot illustration, very simple. The prompt is in T6.
8. **Approve and share** per the standard, with **"Put it in a lesson"** (§5).
9. **Access:** like Flashcards. The teacher tools follow `tbt_use_teaching_tools` / `tbts_manage` / `manage_options`, and lists are owner-scoped. A published set is open to anyone with the link, with no login needed.
10. Tablet and desktop only, like the other tools. The deck page still works on a phone, as Flashcards' does.

---

## Phase 0 — read-only (stop and report)

1. Confirm `aparatofan/tbt-speaking-cards` is empty (or holds only a README) and that you can push a branch. **Hard stop** if it holds code.
2. In `aparatofan/flashcards` `main`, confirm **2.7.0** and locate:
   - `tbt_flashcards_render_app()`;
   - `templates/single-deck.php`;
   - `tbt-flashcards.css` (the `.fc-*` rules and the deck-mode block);
   - `tbt-flashcards.js` (`initInstance()`, `renderCard()`, `renderStack()`, `fitFaces()`, the keyboard handler, confetti);
   - `includes/access.php`, `includes/tools.php` (library + page finding), `includes/rest.php` (nocache headers, the title decode);
   - `assets/vendor/tbt/tbt-tokens.css`, `assets/img/tbt-logo-*.png`, `.github/workflows/deploy.yml`.
3. In `aparatofan/translation-drill` `main`, confirm **1.9.1+** and locate the `data-stage="4"` markup, `refreshApprove()`, `save()`, `drawQr()`, the "Approve and share" CSS block and `assets/js/lib/qrcode.min.js`.
4. In `aparatofan/TBT-Hub` `main`, confirm **1.8.0**: that `TBT_AI::image()`, `TBT_AI::has_image_key()` and the `speaking_cards` text slot exist. **Hard stop** if Hub is still 1.7.0.
5. Report what you found, including any place where Flashcards' player differs from what T4 assumes.
6. **Stop.**

---

## Tasks

### T1 — Repository layout

```
.github/workflows/deploy.yml      Flashcards' file; local-dir ./tbt-speaking-cards/, server-dir /tbt-speaking-cards/
CLAUDE.md  README.md  CHANGELOG.md
docs/SPEC-0.1.0.md  docs/PROTOTYPE-0.1.0.html
tbt-speaking-cards/
  tbt-speaking-cards.php          header, constants, requires, Hub registry item
  includes/access.php             tbt_sc_can_use_tools(), tbt_sc_user_owns_set()
  includes/cards.php              CPT, card model, sanitising, readiness
  includes/limits.php             daily usage counters
  includes/ai.php                 situation + picture (TBT_AI), saving pictures
  includes/rest.php               tbt-speaking-cards/v1
  includes/player.php             [tbt_speaking_cards], deck template hook, draft preview
  includes/tools.php              [tbt_speaking_sets], [tbt_speaking_builder]
  templates/single-deck.php
  assets/css/player.css   assets/js/player.js
  assets/css/tools.css    assets/js/tools.js
  assets/js/lib/qrcode.min.js     copied byte for byte from Drill
  assets/img/tbt-logo-colour.png  assets/img/tbt-logo-white.png   from Flashcards
  assets/vendor/tbt/tbt-tokens.css  byte-identical to Flashcards' copy
  tests/test-cards.php
```

Prefixes:
- PHP: `tbt_sc_`.
- Constants: `TBT_SC_`.
- Text domain: `tbt-speaking-cards`.
- Player CSS: root `.tbt-speaking-app`, children `sc-*`.
- Tools CSS: `.tbtsc-*`.

Never reuse another plugin's class names.

### T2 — Content model (`includes/cards.php`)

**Post type** `tbt_speaking_set`:
- `public => true`, `has_archive => false`, `supports => [ 'title', 'author' ]`, `rewrite => [ 'slug' => 'speaking-cards' ]`;
- `show_in_menu` = `TBT_HUB_SLUG` when defined, else `true`;
- labels "Speaking Cards" / "Speaking Card Set";
- no meta boxes: cards are edited only on the front end;
- flush rewrite rules on activation.

**Meta (data contracts, additive only):**

| Key | Value |
|---|---|
| `_tbt_sc_cards` | JSON list of `{ "title": "", "situation": "", "phrases": ["", …], "image_id": 0 }` |
| `_tbt_sc_level` | `B1`, `B2` (default) or `C1` |
| `_tbt_sc_topic` | free text, ≤ 120 chars, optional |

**Limits (constants, all filterable through `tbt_sc_limits`):**

| Constant | Value |
|---|---|
| `TBT_SC_MAX_CARDS` | 10 |
| `TBT_SC_MAX_PHRASES` | 4 |
| `TBT_SC_MAX_TITLE` | 80 chars |
| `TBT_SC_MAX_SITUATION` | 450 chars |
| `TBT_SC_MAX_PHRASE` | 60 chars |
| `TBT_SC_DAILY_SETS` | 5 |
| `TBT_SC_DAILY_IMAGES` | 50 |
| `TBT_SC_DAILY_TEXTS` | 100 |

**`tbt_sc_sanitize_cards( $raw )`:**
- `sanitize_text_field` on every string;
- trim, cut to the limits with `mb_substr`;
- drop empty phrases and keep at most 4;
- `image_id` = `absint`, and only if it is an attachment of an image MIME type, else 0;
- keep at most 10 cards;
- a card with no title, no situation, no phrases and no picture is dropped.

**`tbt_sc_publish_problems( $cards )`** returns a list of `{ index, blocking, message }`:
- blocking:
  - no cards at all;
  - a card without a title;
  - a card without a situation;
  - a card without phrases;
- not blocking: a card without a picture.

The same rules run in JS for the warnings (T7), and in PHP when publishing.

### T3 — Daily limits (`includes/limits.php`)

- User meta `_tbt_sc_usage` = `{ "date": "Y-m-d", "sets": n, "images": n, "texts": n }`, where the date is the **site** date (`wp_date( 'Y-m-d' )`). A new day resets the counts.
- `tbt_sc_usage_left( $what )` and `tbt_sc_usage_add( $what )`.
- What counts:
  - **sets:** a set's first save (POST `/sets`), draft or published;
  - **images:** each successful AI picture, regenerations included;
  - **texts:** each successful AI situation.
  - Uploads and failed calls do not count.
- **Administrators (`manage_options`) are not limited.** The filter `tbt_sc_unlimited( bool, $user_id )` can change that.
- When a limit is reached, the route answers 429 with:
  - *"You've made 5 new sets today. You can make more tomorrow."*
  - *"You've made 50 pictures today. Upload your own, or try again tomorrow."*

### T4 — Player and presentation (`includes/player.php`, `templates/`, `assets/*/player.*`)

**Start from Flashcards' player and change only what this list says.**

1. **Markup** (`tbt_sc_render_app()`, the counterpart of `tbt_flashcards_render_app()`):
   - Header: the set title; in deck mode also the `THE BLUE TREE` brand.
   - **Inline mode:** the `.sc-table` wrapper.
   - **Scene** `.sc-scene` (16:9, `container-type: inline-size`), holding:
     - `.sc-stack`;
     - `.sc-card`, with two faces:

     | Face | Contents, top to bottom |
     |---|---|
     | Front | `<span class="sc-tag">Situation</span>`, `<div class="sc-content" data-front>`, the hint |
     | Back | `<span class="sc-tag">Phrases</span>`, `<div class="sc-content" data-back>`, the hint |

   - Nav: Back · counter pill · Next, exactly as Flashcards 2.5.0+.
   - Deck mode: the progress bar.
   - No audio button and no confetti canvas, unless Phase 0 shows that confetti is wired into the finish card in a way that is simpler to keep. Then keep it.
2. **Cards come from** `GET /sets/{id}/cards` (`data-cards-url`), as in Flashcards' editor sets.
3. **Front content** (layout A):
   ```html
   <div class="sc-fbody">
     <div class="sc-thumb"><img src srcset sizes="(min-width: 900px) 220px, 24vw" alt=""></div>
     <div><h4 class="sc-title"></h4><p class="sc-sit"></p></div>
   </div>
   ```
   - No picture → no `.sc-thumb`, and `.sc-fbody` becomes one column.
   - The picture is decorative (`alt=""`), because the title says the same thing.
4. **Back content:**
   ```html
   <div class="sc-bbody">
     <div class="sc-intro">Try using these words and expressions:</div>
     <div class="sc-phrases"><span class="sc-phrase">…</span>…</div>
   </div>
   ```
5. **CSS values** (from the prototype; Flashcards' face, logo, tag, hint, stack, nav and deck rules otherwise unchanged):

| Element | Rule |
|---|---|
| face padding | `7.5cqw 7cqw 8cqw` |
| `.sc-fbody` | `display:grid; grid-template-columns: calc(24cqw * var(--fit,1)) minmax(0,1fr); gap: 4.4cqw; align-items:center; text-align:left; width:100%` |
| `.sc-thumb` | `aspect-ratio:1; border-radius:2.4cqw; overflow:hidden; background:#fff; box-shadow:0 2px 10px rgba(8,86,201,.14)`; `img` `width:100%; height:100%; object-fit:cover; display:block` |
| `.sc-title` | Roboto Slab 700, `calc(4.2cqw * var(--fit,1))`, line-height 1.15, `#0856C9`, `letter-spacing:-.01em`, `margin:0 0 1.5cqw`, `text-wrap:balance` |
| `.sc-sit` | Roboto Slab 400, `calc(2.55cqw * var(--fit,1))`, line-height 1.5, `#0E2A4F`, margin 0 |
| `.sc-bbody` | flex column, centred, `gap:3cqw`, `text-align:center`, width 100% |
| `.sc-intro` | Roboto Slab 400 italic, `calc(2.5cqw * var(--fit,1))`, `rgba(255,255,255,.8)` |
| `.sc-phrases` | flex column, centred, `gap:1.6cqw` |
| `.sc-phrase` | Roboto Slab 700, `calc(4.6cqw * var(--fit,1))`, line-height 1.2, `#fff`; no background, border or padding |

   Reset Divi's `h4` margins and text-transform inside `.tbt-speaking-app`, as Flashcards does for its elements.
6. **Long text:** reuse Flashcards' `fitFaces()` unchanged: `--fit` steps down 5% to 70%, measuring the content. Four phrases plus a 450-character situation must fit at 70%.
7. **Finish card** (on the front): *"Well done!"* / *"You've talked through all N situations."* / **Start again**, with the tags and hints hidden, as in Flashcards.
8. **Keyboard:** Space flips; ← → move. The last set clicked takes the keys, as in Flashcards.
9. **Shortcode** `[tbt_speaking_cards id="N"]`:
   - published sets only;
   - a draft renders `''` for visitors, and the red "Speaking card set not found or not published: N" line for its owner and administrators;
   - anything else renders the red not-found line for editors.
10. **Deck page** (`/speaking-cards/{slug}/`):
    - Flashcards' bare template, body class `tbtsc-deck-page`;
    - nocache headers, including `X-LiteSpeed-Cache-Control: no-cache`;
    - the player is enqueued before `wp_head`.
11. **Draft preview:** `?tbt_sc_preview={id}` on the home URL (built by `tbt_sc_preview_url( $id )`).
    - On `template_redirect`: if the current user owns the set (or has `manage_options`), print the same bare deck template for that set, with a banner above the header: *"Preview — this set is a draft. Only you can see it until you publish it."* Then exit.
    - Anyone else gets the theme's 404.
    - The cards come from an owner-only route (T5), not from the public one.

### T5 — REST (`includes/rest.php`, namespace `tbt-speaking-cards/v1`)

Every route except the public one needs:
- the `wp_rest` nonce;
- `tbt_sc_can_use_tools()`;
- for `{id}` routes, ownership (`post_author`, no admin bypass), exactly as in Flashcards.

| Route | Does |
|---|---|
| `POST /sets` | Create. Body `{ title, level, topic, cards, status }` (`status` = `draft` \| `publish`). Counts one set (T3; 429 at the limit). Publishing runs `tbt_sc_publish_problems()` → 400 with the first blocking message. Returns the set (below). |
| `GET /sets/{id}` | The set for the builder. |
| `PUT /sets/{id}` | Save. Same body and rules. Does not count a set. |
| `DELETE /sets/{id}` | Move to trash. Pictures stay in the Media Library. |
| `GET /sets/{id}/cards` | **Public**, published only (404 otherwise). Returns `{ title, cards: [ { title, situation, phrases, image } ] }`, where `image` is `{ src, srcset }` or `null`. Nocache headers. |
| `GET /sets/{id}/preview-cards` | The same shape, for the owner only, any status (the draft preview). |
| `POST /ai/situation` | `{ title, phrases, level, topic }` → `{ title, situation }` (T6). |
| `POST /ai/image` | `{ title, situation, set_id }` → `{ image_id, src, srcset }` (T6). |
| `POST /image/upload` | multipart `file`, plus `set_id` → `{ image_id, src, srcset }` (T6). |

**The set** = `{ id, title, level, topic, status, cards, url, preview_url, shortcode, usage }`, where:
- `cards[i].image` is `{ id, src, srcset }` or `null`;
- `url` = the permalink, or `''` for a draft;
- `shortcode` = `[tbt_speaking_cards id="N"]`;
- `usage` = `{ sets: {used, max}, images: {used, max} }`, with `max: null` when unlimited.

Titles are decoded on the way out as in `tbt_fc_rest_title()`. Saving sets `post_parent` = the set on any card picture whose parent is 0 and whose author is the current user.

**Image src:** the `medium` size if it exists, else the full URL. `srcset` comes from `wp_get_attachment_image_srcset()`, or `''`.

### T6 — AI and pictures (`includes/ai.php`)

**Availability:**
- `tbt_sc_ai_text_ready()` = `class_exists( 'TBT_AI' ) && TBT_AI::has_key( 'speaking_cards' )`.
- `tbt_sc_ai_image_ready()` = `class_exists( 'TBT_AI' ) && method_exists( 'TBT_AI', 'image' ) && TBT_AI::has_image_key( 'speaking_cards' )`.
- The builder gets both flags. A false flag hides that AI button, and its "missing" bulk link, with no error.

**Write situation:** `TBT_AI::text( 'speaking_cards', … )`.
- Args: `json_schema` `{ title: string, situation: string }`, `reasoning: 'low'`, `max_tokens: 800`, `default_model: 'gpt-5.6-luna'`.
- System prompt (keep the wording):

```
You write speaking cards for adult Polish learners of English at The Blue Tree.
A card shows a short everyday situation that ends with a question, and students discuss it using some target words and expressions.

Write ONE card for the target expressions you receive.

Rules:
- title: 2 to 5 words, a natural headline for the situation, no number, no full stop. If a title is given, return it unchanged.
- situation: 2 to 4 sentences, 35 to 60 words in total. Set up a concrete, believable situation (work, money, family, friends, travel, health, home) with a named person or with "you", and specific details (amounts in £, ages, times). End with one or two open questions that invite an opinion or advice.
- Never use the target expressions themselves, or their key words, in the title or the situation: students must bring them in when they speak. The situation must make them natural to use.
- Language level: {LEVEL}. B1: short sentences, everyday words. B2: natural, varied. C1: richer, still clear.
- Plain text only, British English, no quotation marks around fields.

Examples of the style:
Title: The first home
Situation: Tom and Anna have £30,000 in savings. They have found their dream flat, but the seller requires an initial payment of £25,000. Should they go ahead with the purchase or look for something cheaper?
(Targets: put down a deposit, set somebody back)

Title: The farewell present
Situation: A team of ten people wants to buy a £200 farewell present for a popular colleague. However, three team members think it is too expensive. How could the team resolve this situation fairly?
(Targets: chip in)
```

- User message: `Target expressions:` + the phrases (one per line), then `Topic: {topic}` when set, then `Title: {title}` when set.
- Server checks before answering:
  - both fields are non-empty;
  - the situation is trimmed to `TBT_SC_MAX_SITUATION`.
- Errors → 502 with *"AI couldn't write the situation. Try again, or write it yourself."*
- Counts one text (T3).

**Make picture:** `TBT_AI::image( 'speaking_cards', [ 'prompt' => …, 'size' => '1024x1024', 'default_model' => 'gpt-image-2.5-flare' ] )`.
- Prompt template (keep the wording):

```
A square illustration. Hand-drawn ink line illustration with flat colour fills: thin, slightly uneven black ink lines, flat colour fills that don't quite match the lines, like a spot illustration in a magazine. Plenty of empty off-white background. Natural, true-to-life colours, like a photo in a camera's natural colour profile: soft colours with gentle contrast that sit calmly together, realistic skin tones and hair, warm natural daylight. A varied, everyday palette (warm earth tones, ochre, terracotta, sage and olive green, warm greys, soft creams), with each object in its own natural colour. Exactly one object in the scene is deep blue (#0856C9); nothing else is blue. Not neon, not oversaturated, not cartoonish, but not monochrome or washed out either.

Scene: show one simple, everyday moment from this situation (not the question at the end of it): {TITLE}. {SITUATION}

Keep it simple: no more than three people, shown from the waist up, filling about half of the square. No small decorative details. No text, letters, numbers, labels, prices or logos anywhere. It must read clearly as a small 150 × 150 px thumbnail.
```

- Needs a title or a situation → else 400 *"Add a title or a situation first: the picture is drawn from them."*
- Call `set_time_limit( 180 )` when allowed.
- **Save** the picture:
  1. decode the base64;
  2. `wp_upload_bits( 'speaking-card-' . sanitize_title( $title ) . '-' . time() . $ext, null, $bytes )`, with `$ext` `.webp` or `.png` from `mime`;
  3. `wp_insert_attachment` with author = current user, `post_parent` = `set_id` (or 0), title *"Speaking card — {title}"*, and `_wp_attachment_image_alt` = the title;
  4. `wp_generate_attachment_metadata` + `wp_update_attachment_metadata`. Require `wp-admin/includes/image.php`.
- Return `{ image_id, src, srcset }`. Counts one image (T3).
- Errors:
  - AI failure → 502 *"AI couldn't make the picture. Try again, or upload your own."*;
  - a content-policy refusal → the same message.

**Upload picture:** `media_handle_upload( 'file', $set_id )`. Require `file.php`, `media.php` and `image.php`.
- Accepted: JPEG, PNG and WebP, up to 5 MB. Anything else → 400 *"Use a JPG, PNG or WebP picture up to 5 MB."*
- Our own permission check is the gate, so teachers without `upload_files` can still upload here.
- Not counted. The card shows it square with `object-fit: cover`; nothing is cropped on the server.

### T7 — Teacher pages (`includes/tools.php`, `assets/*/tools.*`)

**Pages** (Mariusz creates them; slugs his choice):
- library `[tbt_speaking_sets builder="…"]`;
- builder `[tbt_speaking_builder library="…"]`.

Both render `''` without `tbt_sc_can_use_tools()`. Without the attributes, each finds the other's page as Flashcards does. Tool pages get nocache headers. The assets are enqueued early when the queried page holds the shortcode.

**Library:** Flashcards' library (Admin Bar title "Your speaking sets" + search + **Create new set** pill), with these changes:
- lists the user's **draft and published** sets, newest first; a draft shows a "Draft" chip;
- meta line: `6 cards · 8 Dec 2026`;
- actions:

  | Action | Shown for |
  |---|---|
  | **Open** | published, new tab |
  | **Preview** | draft, new tab |
  | **Copy shortcode** | published |
  | **Copy link** | published |
  | **Edit** | always |
  | **Delete** | always; confirms *"Delete this set? It disappears from every lesson it's in."* |

- No CSV.

**Builder:** Drill's stage-card look (5px blue top border, bold blue stage number, Roboto Slab titles, the ghost and primary pills), with the classes renamed to `tbtsc-`. Use Hub `tbt-tokens` or the vendored copy.

- `← Back to speaking sets` link at the top.
- `?set=N` loads a set (owner only; a load error is shown in the error box).
- **Stage 1 · The set** — sub: *"Name it. Level and topic only help AI write situations in the right English."*
  - Title: required, ≤ 200 chars.
  - Level: select B1 / B2 / C1, default B2.
  - Topic: optional; placeholder *"e.g. money, spending and saving"*.
- **Stage 2 · The cards** — sub: *"One situation per card. Write it yourself, or type the phrases and let AI write the situation. Then check every card."*
  - **Card editor** (prototype): a 150px picture box on the left with:
    - **Make picture (AI)** / **New AI picture**;
    - **Upload picture** (a hidden file input);
    - **×** to remove.
  - Fields on the right:
    - `CARD n` label;
    - Title;
    - Situation (textarea, with a 450-char counter shown from 400 on);
    - Phrases *(one per line)* (textarea, a counter `2 / 4`; a fifth line turns the counter maroon).
  - Footer:
    - **Write situation (AI)** / **Rewrite situation (AI)** (needs ≥ 1 phrase, else the inline error *"Type at least one phrase: AI writes the situation around it."*);
    - ↑ ↓ to reorder;
    - **Delete** (no confirm when the card is empty, otherwise confirm).
  - While AI works, that button or picture box shows a spinner and is disabled. Errors show under the card.
  - Below the list:
    - **+ Add card** (disabled at 10, with *"10 cards is the most a set can have."*);
    - on the right, **Write missing situations with AI** and **Make missing pictures with AI**. These run cards one by one, never more than 2 at a time, and stop at a 429.
  - **Usage line** under the list (hidden for unlimited users): *"Today: 2 of 5 new sets · 14 of 50 AI pictures"*.
  - **Preview:** the real player (`tbt_sc_render_app()` in a single-card mode with no nav, or the same JS with `single: true`), showing the card being edited. It updates as you type and can be clicked to flip.
- **Stage 3 · Approve and share** — Drill 1.9.1, the standard's §7 checklist, with:
  - noun **set**, verb **see the cards**:
    - state line when published: *"Published — students with the link can see the cards."*;
    - Back to draft confirm: *"Move this set back to drafts? Students will no longer be able to open it."*;
  - **warnings** from `tbt_sc_publish_problems()`; each item is a link that scrolls to and focuses the card;
  - **Preview as a student** → `preview_url` while a draft, the permalink when published;
  - share panel: QR (qrcodejs, local copy) + **Student link** + Copy link + Open;
    - help: *"Anyone with the link can open the cards — no login needed. The link stays the same when you edit the set later. On the classroom screen it works as a presentation."*;
  - **Put it in a lesson** (§5): shortcode + **Copy shortcode**; help: *"Paste it into any page or post, such as a lesson in Divi, and the set appears there."*;
  - **Create another set** centred under the card.
- **Unsaved changes** trigger the browser's own "Leave site?" prompt (`beforeunload`), as in Drill.
- A 429 on the first save (the sets limit) shows its message in the error box, and nothing is saved.

### T8 — Hub registry, docs, tests

- **Hub item** (`tbt_hub_items`): title "TBT Speaking Cards", description "Situation cards with phrases for speaking practice, with AI-written situations and pictures.", capability `edit_posts`, url = the CPT list in wp-admin.
- **CLAUDE.md** (concise, in the style of Flashcards'):
  - what the plugin is and its files;
  - the meta contracts;
  - the limits;
  - that AI goes only through `TBT_AI` (slot `speaking_cards`) and fails open;
  - that keys and base64 image data are never logged;
  - validation commands;
  - deploy notes.
- **README:** the shortcodes, the two pages to create, the limits, and the AI Keys setup.
- **CHANGELOG:** 0.1.0.
- **`tests/test-cards.php`** (no WordPress; stub `sanitize_text_field` and `absint` as Flashcards' tests do). It covers:
  - sanitising (limits, a fifth phrase dropped, an empty card dropped, an eleventh card dropped);
  - `tbt_sc_publish_problems()` (blocking vs not);
  - the usage counter's day rollover (pure helper taking the date as an argument).

## Validation

```bash
for f in tbt-speaking-cards/tbt-speaking-cards.php tbt-speaking-cards/includes/*.php tbt-speaking-cards/templates/*.php; do php -l "$f"; done
php tbt-speaking-cards/tests/test-cards.php
node --check tbt-speaking-cards/assets/js/player.js && node --check tbt-speaking-cards/assets/js/tools.js
```

## Out of scope

- Students' results or Class Progress reporting.
- Audio, CSV, pasting a whole list of cards.
- A choice of picture styles.
- Cross-teacher sharing.

## Manual steps for Mariusz

1. **Before merging:** in GitHub → `tbt-speaking-cards` → Settings → Secrets and variables → Actions, add `FTP_SERVER`, `FTP_USERNAME` and `FTP_PASSWORD` (the same values as in the other TBT repos).
2. Merge the PR → the workflow uploads `/tbt-speaking-cards/`.
3. **Plugins** → activate **TBT Speaking Cards**. Then **Settings → Permalinks → Save** (once, so `/speaking-cards/…` works).
4. Create two pages:
   - **Speaking Cards** with `[tbt_speaking_sets]`;
   - **Speaking Cards Editor** with `[tbt_speaking_builder]`.
5. Hub 1.8.0 must already have the **Speaking Cards** key, model and image settings (Hub spec, manual steps).
6. Purge LiteSpeed's cache.

## Acceptance checklist (live)

**Builder**
- [ ] The library shows "Your speaking sets" and **Create new set**; the builder shows stages 1–3 in Drill's style.
- [ ] Card 1: type the phrase *chip in* → **Write situation (AI)** → a title and a situation of 2–4 sentences ending with a question, **without** the words *chip in*.
- [ ] **Make picture (AI)** → a spinner, then a square ink-and-colour picture with no text in it. It appears in Media Library → "Speaking card — …".
- [ ] **Upload picture** with a JPG works; a 10 MB file or a PDF gives the size/type message.
- [ ] **×** removes the picture; the preview shows the text across the full width.
- [ ] A fifth phrase turns the counter maroon and blocks publishing. **+ Add card** stops at 10.
- [ ] The preview flips and follows the card being edited.

**Approve and share**
- [ ] **Save draft** → "Draft saved."; **Preview as a student** opens the draft deck with the draft banner. In a private window the same link gives a 404.
- [ ] A card without phrases → a maroon warning; **Approve and publish** refused with the reason. A card without a picture → an amber warning only.
- [ ] **Approve and publish** → the share panel with the QR and link, plus **Put it in a lesson**, scrolled into view; **Create another set** below.
- [ ] Copy link → "Copied!" for 1.6 s.
- [ ] Side by side with Drill's Approve and share: the same look apart from the nouns.
- [ ] **Back to draft** asks first, then hides the share panel.

**Player**
- [ ] `[tbt_speaking_cards id="N"]` in a test lesson:
  - [ ] the 16:9 card with the stack;
  - [ ] front: SITUATION tag, the picture left, the blue title, the situation;
  - [ ] Space → blue back: PHRASES tag, the italic intro line, 1–4 white phrases, no pills;
  - [ ] Back/Next pills and the counter;
  - [ ] "Well done!" at the end.
- [ ] A card with 4 phrases and a long situation: nothing overflows.
- [ ] `/speaking-cards/{slug}/` full screen: the same card, the title and THE BLUE TREE at the top, the progress bar; ← → Space work. It looks right on the classroom screen (F11).
- [ ] Logged out: the deck page and the lesson both work. A draft's shortcode shows nothing.

**Limits and AI Keys**
- [ ] As a teacher account (not admin): the usage line counts sets and pictures. After 5 new sets in one day, the sixth first save gives the limit message. The next day, the counts reset.
- [ ] TBT → AI Keys → Spend: **Speaking Cards** (text) and **Speaking Cards (images)** rows with this month's calls.
- [ ] With the Speaking Cards key removed in AI Keys, the AI buttons disappear and everything else still works.
- [ ] PHP error log and browser console: nothing new.
