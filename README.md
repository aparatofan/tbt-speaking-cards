# TBT Speaking Cards

A WordPress plugin for The Blue Tree. Teachers build sets of **speaking cards**:

- **Front:** a situation (a title and a few sentences ending with a question) and a small square picture.
- **Back:** the 1–4 words and expressions students should use when they talk about it.

A set works in a lesson, as a full-screen presentation on the classroom screen, and on a student's own device through its link or QR code. No login is needed to open a published set.

## Shortcodes

| Shortcode | What it shows |
|---|---|
| `[tbt_speaking_cards id="N"]` | The set in a lesson (published sets only). |
| `[tbt_speaking_sets builder="/editor-page/"]` | The teacher's library: "Your speaking sets". |
| `[tbt_speaking_builder library="/library-page/"]` | The builder: create or edit a set (`?set=N`). |

Each set also has its own page, `/speaking-cards/{slug}/`, a full-screen deck for the classroom screen (press F11). Arrow keys move between cards; Space turns a card over.

The `builder` and `library` attributes are optional: without them each page finds the other.

## Setup

1. Activate **TBT Speaking Cards**, then **Settings → Permalinks → Save** once, so `/speaking-cards/…` works.
2. Create two pages:
   - **Speaking Cards** with `[tbt_speaking_sets]`;
   - **Speaking Cards Editor** with `[tbt_speaking_builder]`.
3. Teachers need `tbt_use_teaching_tools` (or `tbts_manage`, or `manage_options`), as for the other TBT tools.
4. Purge LiteSpeed's cache.

## AI (TBT Hub 1.8.0+)

AI goes through TBT Hub → **AI Keys**, slot **Speaking Cards**:

- the text key and model write situations ("Write situation (AI)");
- the image model makes pictures ("Make picture (AI)"); it uses the same key.

Without Hub or without the key, the AI buttons are hidden and everything else works by hand. Calls show in AI Keys → Spend as **Speaking Cards** and **Speaking Cards (images)**.

## Limits

| | |
|---|---|
| Phrases per card | 1–4 |
| Cards per set | 1–10 |
| New sets per teacher per day | 5 |
| AI pictures per teacher per day | 50 |
| AI situations per teacher per day | 100 |

Administrators are not limited. Uploaded pictures (JPG, PNG or WebP, up to 5 MB) don't count. The limits can be changed with the `tbt_sc_limits` filter.

## Development

See `CLAUDE.md` for the files, data contracts and validation commands. Specs live in `docs/`.
