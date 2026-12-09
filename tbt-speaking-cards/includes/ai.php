<?php
/**
 * AI situations and pictures (through TBT Hub's TBT_AI, slot speaking_cards),
 * and saving pictures into the Media Library.
 *
 * AI goes only through TBT_AI and fails open: without Hub or without a key
 * the builder hides the AI buttons and everything else works by hand.
 * Keys and base64 image data are never logged.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

defined( 'TBT_SC_AI_SLOT' ) || define( 'TBT_SC_AI_SLOT', 'speaking_cards' );
defined( 'TBT_SC_TEXT_MODEL' ) || define( 'TBT_SC_TEXT_MODEL', 'gpt-5.6-luna' );
defined( 'TBT_SC_IMAGE_MODEL' ) || define( 'TBT_SC_IMAGE_MODEL', 'gpt-image-2.5-flare' );
defined( 'TBT_SC_MAX_UPLOAD_BYTES' ) || define( 'TBT_SC_MAX_UPLOAD_BYTES', 5 * 1024 * 1024 );

/**
 * Can AI write situations?
 *
 * @return bool
 */
function tbt_sc_ai_text_ready() {
    return class_exists( 'TBT_AI' ) && TBT_AI::has_key( TBT_SC_AI_SLOT );
}

/**
 * Can AI make pictures?
 *
 * @return bool
 */
function tbt_sc_ai_image_ready() {
    return class_exists( 'TBT_AI' ) && method_exists( 'TBT_AI', 'image' ) && TBT_AI::has_image_key( TBT_SC_AI_SLOT );
}

/**
 * The system prompt for one situation. Keep the wording (spec T6).
 *
 * @param string $level B1 | B2 | C1.
 * @return string
 */
function tbt_sc_situation_system_prompt( $level ) {
    $prompt = <<<'PROMPT'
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
PROMPT;

    return str_replace( '{LEVEL}', tbt_sc_clean_level( $level ), $prompt );
}

/**
 * The user message: the phrases one per line, then the topic and the title
 * when set.
 *
 * @param array  $phrases Phrases.
 * @param string $topic   Topic.
 * @param string $title   Title.
 * @return string
 */
function tbt_sc_situation_user_message( array $phrases, $topic, $title ) {
    $message = "Target expressions:\n" . implode( "\n", $phrases );
    if ( '' !== $topic ) {
        $message .= "\nTopic: " . $topic;
    }
    if ( '' !== $title ) {
        $message .= "\nTitle: " . $title;
    }
    return $message;
}

/**
 * Write a card's title (if empty) and situation from its phrases.
 *
 * @param string $title   Card title (kept when set).
 * @param array  $phrases Phrases, at least one.
 * @param string $level   Level.
 * @param string $topic   Set topic.
 * @return array|WP_Error { title, situation }
 */
function tbt_sc_ai_situation( $title, array $phrases, $level, $topic ) {
    $fail = new WP_Error( 'tbt_sc_ai_text', __( "AI couldn't write the situation. Try again, or write it yourself.", 'tbt-speaking-cards' ), array( 'status' => 502 ) );

    if ( ! tbt_sc_ai_text_ready() ) {
        return $fail;
    }

    $result = TBT_AI::text( TBT_SC_AI_SLOT, array(
        'system'        => tbt_sc_situation_system_prompt( $level ),
        'user'          => tbt_sc_situation_user_message( $phrases, $topic, $title ),
        'json_schema'   => array(
            'name'   => 'speaking_card',
            'schema' => array(
                'type'                 => 'object',
                'properties'           => array(
                    'title'     => array( 'type' => 'string' ),
                    'situation' => array( 'type' => 'string' ),
                ),
                'required'             => array( 'title', 'situation' ),
                'additionalProperties' => false,
            ),
        ),
        'reasoning'     => 'low',
        'max_tokens'    => 800,
        'default_model' => TBT_SC_TEXT_MODEL,
    ) );

    if ( is_wp_error( $result ) || ! is_array( $result ) || ! isset( $result['text'] ) ) {
        return $fail;
    }

    $data = json_decode( (string) $result['text'], true );
    if ( ! is_array( $data ) ) {
        return $fail;
    }

    $out_title = '' !== $title ? $title : tbt_sc_clean_text( isset( $data['title'] ) ? $data['title'] : '', tbt_sc_limit( 'title' ) );
    $out_title = rtrim( $out_title, '.' );
    $situation = tbt_sc_clean_text( isset( $data['situation'] ) ? $data['situation'] : '', tbt_sc_limit( 'situation' ) );

    if ( '' === $out_title || '' === $situation ) {
        return $fail;
    }

    return array(
        'title'     => $out_title,
        'situation' => $situation,
    );
}

/**
 * The picture prompt. Keep the wording (spec T6; rewritten in 0.1.3: watercolour).
 *
 * @param string $title     Card title.
 * @param string $situation Card situation.
 * @return string
 */
function tbt_sc_image_prompt( $title, $situation ) {
    $scene = trim( trim( $title ) . ( '' !== $title && '' !== $situation ? '. ' : '' ) . trim( $situation ) );

    return "A square illustration in loose pen-and-ink with soft watercolour washes, like a page from an illustrator's sketchbook. Thin, slightly uneven ink lines over transparent watercolour that bleeds a little past the lines, with visible paper texture. Natural, gentle colours in warm daylight: real skin tones, soft earth tones, muted greens, creams. One object is a clear deep blue (#0856C9) wash, the boldest colour in the picture, while everything else keeps its natural colour. The picture fades into plain white paper towards the edges, with only a hint of background.\n\n"
        . 'Scene: show one simple, everyday moment from this situation (not the question at the end of it): ' . $scene . "\n\n"
        . 'Keep it simple: one or two people, shown from the waist up, filling about half of the square, and no more than two or three objects. No busy background, no small decorative details. No text, letters, numbers, labels, prices or logos anywhere. It must read clearly as a small 150 × 150 px thumbnail.';
}

/**
 * Give a long request time when the host allows it.
 */
function tbt_sc_extend_time_limit() {
    $disabled = array_map( 'trim', explode( ',', (string) ini_get( 'disable_functions' ) ) );
    if ( function_exists( 'set_time_limit' ) && ! in_array( 'set_time_limit', $disabled, true ) ) {
        @set_time_limit( 180 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
    }
}

/**
 * The set ID to attach a picture to: the set when the current user owns it,
 * else 0.
 *
 * @param mixed $set_id Raw set ID.
 * @return int
 */
function tbt_sc_owned_set_id( $set_id ) {
    $set_id = absint( $set_id );
    return ( $set_id && tbt_sc_user_owns_set( $set_id ) ) ? $set_id : 0;
}

/**
 * Make a card picture with AI and save it into the Media Library.
 *
 * @param string $title     Card title.
 * @param string $situation Card situation.
 * @param int    $set_id    Owned set ID, or 0.
 * @return array|WP_Error { image_id, src, srcset }
 */
function tbt_sc_ai_image( $title, $situation, $set_id ) {
    $fail = new WP_Error( 'tbt_sc_ai_image', __( "AI couldn't make the picture. Try again, or upload your own.", 'tbt-speaking-cards' ), array( 'status' => 502 ) );

    if ( ! tbt_sc_ai_image_ready() ) {
        return $fail;
    }

    tbt_sc_extend_time_limit();

    $result = TBT_AI::image( TBT_SC_AI_SLOT, array(
        'prompt'        => tbt_sc_image_prompt( $title, $situation ),
        'size'          => '1024x1024',
        'default_model' => TBT_SC_IMAGE_MODEL,
    ) );

    // A content-policy refusal is a WP_Error too, and gets the same message.
    if ( is_wp_error( $result ) || ! is_array( $result ) || empty( $result['b64'] ) ) {
        return $fail;
    }

    $bytes = base64_decode( (string) $result['b64'], true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
    unset( $result['b64'] );
    if ( false === $bytes || '' === $bytes ) {
        return $fail;
    }

    // OpenAI sends WebP or PNG; Gemini (TBT Hub 1.9.0+) sends PNG or JPEG.
    $exts = array( 'image/webp' => '.webp', 'image/png' => '.png', 'image/jpeg' => '.jpg' );
    $mime = isset( $result['mime'], $exts[ $result['mime'] ] ) ? (string) $result['mime'] : 'image/webp';
    $ext  = $exts[ $mime ];
    $slug = sanitize_title( $title );
    $name = 'speaking-card-' . ( '' !== $slug ? $slug : 'picture' ) . '-' . time() . $ext;

    $upload = wp_upload_bits( $name, null, $bytes );
    unset( $bytes );
    if ( ! empty( $upload['error'] ) || empty( $upload['file'] ) ) {
        return $fail;
    }

    $label         = '' !== $title ? $title : __( 'Speaking card', 'tbt-speaking-cards' );
    $attachment_id = wp_insert_attachment( array(
        'post_author'    => get_current_user_id(),
        'post_mime_type' => $mime,
        /* translators: %s: card title */
        'post_title'     => sprintf( __( 'Speaking card — %s', 'tbt-speaking-cards' ), $label ),
        'post_content'   => '',
        'post_status'    => 'inherit',
    ), $upload['file'], $set_id );

    if ( is_wp_error( $attachment_id ) || ! $attachment_id ) {
        wp_delete_file( $upload['file'] );
        return $fail;
    }

    update_post_meta( $attachment_id, '_wp_attachment_image_alt', $label );

    require_once ABSPATH . 'wp-admin/includes/image.php';
    $meta = wp_generate_attachment_metadata( $attachment_id, $upload['file'] );
    if ( is_array( $meta ) ) {
        wp_update_attachment_metadata( $attachment_id, $meta );
    }

    tbt_sc_usage_add( 'images' );

    return tbt_sc_picture_response( $attachment_id );
}

/**
 * { image_id, src, srcset } for an attachment.
 *
 * @param int $attachment_id Attachment ID.
 * @return array|WP_Error
 */
function tbt_sc_picture_response( $attachment_id ) {
    $image = tbt_sc_image_payload( $attachment_id );
    if ( ! $image ) {
        return new WP_Error( 'tbt_sc_image_missing', __( 'The picture was saved but could not be read. Try again.', 'tbt-speaking-cards' ), array( 'status' => 500 ) );
    }
    return array(
        'image_id' => $image['id'],
        'src'      => $image['src'],
        'srcset'   => $image['srcset'],
    );
}

/**
 * Save the teacher's own picture (multipart field "file") into the Media
 * Library. Our own permission check is the gate, so teachers without
 * upload_files can still upload here. Not counted.
 *
 * @param int $set_id Owned set ID, or 0.
 * @return array|WP_Error { image_id, src, srcset }
 */
function tbt_sc_upload_picture( $set_id ) {
    $bad = new WP_Error( 'tbt_sc_upload_type', __( 'Use a JPG, PNG or WebP picture up to 5 MB.', 'tbt-speaking-cards' ), array( 'status' => 400 ) );

    // phpcs:ignore WordPress.Security.NonceVerification.Missing -- the REST nonce is checked by the route.
    if ( empty( $_FILES['file'] ) || ! is_array( $_FILES['file'] ) || ! empty( $_FILES['file']['error'] ) ) {
        return $bad;
    }

    $file = $_FILES['file']; // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput
    $size = isset( $file['size'] ) ? (int) $file['size'] : 0;
    if ( $size <= 0 || $size > TBT_SC_MAX_UPLOAD_BYTES || empty( $file['tmp_name'] ) || ! is_uploaded_file( $file['tmp_name'] ) ) {
        return $bad;
    }

    $allowed = array(
        'jpg|jpeg|jpe' => 'image/jpeg',
        'png'          => 'image/png',
        'webp'         => 'image/webp',
    );
    $check = wp_check_filetype_and_ext( $file['tmp_name'], (string) $file['name'], $allowed );
    if ( empty( $check['type'] ) || ! in_array( $check['type'], $allowed, true ) ) {
        return $bad;
    }

    require_once ABSPATH . 'wp-admin/includes/file.php';
    require_once ABSPATH . 'wp-admin/includes/media.php';
    require_once ABSPATH . 'wp-admin/includes/image.php';

    $attachment_id = media_handle_upload( 'file', $set_id, array(), array(
        'test_form' => false,
        'mimes'     => $allowed,
    ) );
    if ( is_wp_error( $attachment_id ) ) {
        return $bad;
    }

    return tbt_sc_picture_response( $attachment_id );
}
