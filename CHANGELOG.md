# Changelog

## 0.1.3 — 8 Dec 2026

- AI pictures: new style — loose pen-and-ink with soft watercolour washes, natural colours, one object in TBT blue, fading into white paper; one or two people and two or three objects at most. Tested in ChatGPT and Gemini: Gemini matched it best, so the picture provider moves to Gemini once TBT Hub 1.9.0 is live (a setting in AI Keys; no change here).
- Saving a picture now keeps JPEG as `.jpg` (Gemini can send JPEG); WebP and PNG as before.

## 0.1.2 — 8 Dec 2026

- AI pictures: 0.1.1's saturated palette was too loud and unnatural. The palette sentence now asks for natural, true-to-life colours (like a camera's Natural profile: soft colours, gentle contrast, realistic skin tones), a varied everyday palette, and still exactly one object in TBT blue. The rest of the prompt is unchanged.

## 0.1.1 — 8 Dec 2026

- AI pictures: the prompt now asks for a full, saturated palette with each object in its own colour and exactly one object in TBT blue (#0856C9). The old "calm palette with one accent" wording gave washed-out, near-monochrome pictures. Only the palette sentence changed; the style (ink lines, flat fills) and the rest of the prompt are the same. Pictures already made are not changed.

## 0.1.0 — 8 Dec 2026

First release (spec `docs/SPEC-0.1.0.md`, design `docs/PROTOTYPE-0.1.0.html`, layout A).

- Post type `tbt_speaking_set` (`/speaking-cards/{slug}/`), cards edited only on the front end. Meta `_tbt_sc_cards`, `_tbt_sc_level`, `_tbt_sc_topic`.
- Player cloned from TBT Flashcards 2.7.0: 16:9 card with the stack, flip, Back/Next with the counter, long-text fit, "Well done!" finish card, keyboard. Front: SITUATION tag, square picture on the left, title and situation. Back: PHRASES tag, "Try using these words and expressions:", 1–4 phrases in white. No audio, no confetti.
- `[tbt_speaking_cards id="N"]` for lessons; the set's own full-screen deck page (on phones, the picture sits above the text); owner-only draft preview with a banner.
- Library `[tbt_speaking_sets]` ("Your speaking sets": drafts and published sets, search, Open/Preview, Copy shortcode, Copy link, Edit, Delete).
- Builder `[tbt_speaking_builder]`: stage 1 (title, level, topic), stage 2 (card editors with picture box, counters, reorder, live preview; "+ Add card" up to 10), stage 3 "Approve and share" per the TBT standard (warnings, Save draft, Preview as a student, Approve and publish, Back to draft, QR + student link, "Put it in a lesson", Create another set).
- AI through TBT Hub's `TBT_AI` (slot `speaking_cards`): "Write situation (AI)", "Make picture (AI)", and the bulk "Write missing situations" / "Make missing pictures" (two at a time, stop at a limit). Fails open without Hub or a key.
- "Upload picture" into the Media Library (JPG, PNG or WebP, up to 5 MB), also for teachers without `upload_files`.
- Daily limits per teacher: 5 new sets, 50 AI pictures, 100 AI situations; administrators unlimited.
- REST namespace `tbt-speaking-cards/v1`.
- TBT Hub dashboard item.
