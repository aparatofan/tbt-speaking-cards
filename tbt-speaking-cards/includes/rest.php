<?php
/**
 * REST routes, namespace tbt-speaking-cards/v1.
 *
 * Every route except GET /sets/{id}/cards needs the wp_rest nonce and
 * tbt_sc_can_use_tools(); {id} routes also need ownership (post_author, no
 * admin bypass), as in TBT Flashcards.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Register the routes.
 */
function tbt_sc_register_rest_routes() {
    $ns = TBT_SC_REST_NAMESPACE;
    $id = '/sets/(?P<id>\d+)';

    register_rest_route( $ns, '/sets', array(
        'methods'             => 'POST',
        'callback'            => 'tbt_sc_rest_create_set',
        'permission_callback' => 'tbt_sc_rest_check_tools',
    ) );

    register_rest_route( $ns, $id, array(
        array(
            'methods'             => 'GET',
            'callback'            => 'tbt_sc_rest_get_set',
            'permission_callback' => 'tbt_sc_rest_check_owner',
        ),
        array(
            'methods'             => 'PUT',
            'callback'            => 'tbt_sc_rest_update_set',
            'permission_callback' => 'tbt_sc_rest_check_owner',
        ),
        array(
            'methods'             => 'DELETE',
            'callback'            => 'tbt_sc_rest_delete_set',
            'permission_callback' => 'tbt_sc_rest_check_owner',
        ),
    ) );

    register_rest_route( $ns, $id . '/cards', array(
        'methods'             => 'GET',
        'callback'            => 'tbt_sc_rest_public_cards',
        'permission_callback' => '__return_true',
    ) );

    register_rest_route( $ns, $id . '/preview-cards', array(
        'methods'             => 'GET',
        'callback'            => 'tbt_sc_rest_preview_cards',
        'permission_callback' => 'tbt_sc_rest_check_preview',
    ) );

    register_rest_route( $ns, '/ai/situation', array(
        'methods'             => 'POST',
        'callback'            => 'tbt_sc_rest_ai_situation',
        'permission_callback' => 'tbt_sc_rest_check_tools',
    ) );

    register_rest_route( $ns, '/ai/image', array(
        'methods'             => 'POST',
        'callback'            => 'tbt_sc_rest_ai_image',
        'permission_callback' => 'tbt_sc_rest_check_tools',
    ) );

    register_rest_route( $ns, '/image/upload', array(
        'methods'             => 'POST',
        'callback'            => 'tbt_sc_rest_upload_image',
        'permission_callback' => 'tbt_sc_rest_check_tools',
    ) );
}
add_action( 'rest_api_init', 'tbt_sc_register_rest_routes' );

/**
 * The public cards route for a set.
 *
 * @param int $post_id Set ID.
 * @return string
 */
function tbt_sc_cards_rest_url( $post_id ) {
    return rest_url( TBT_SC_REST_NAMESPACE . '/sets/' . (int) $post_id . '/cards' );
}

/**
 * The owner-only cards route for a set (the draft preview).
 *
 * @param int $post_id Set ID.
 * @return string
 */
function tbt_sc_preview_cards_rest_url( $post_id ) {
    return rest_url( TBT_SC_REST_NAMESPACE . '/sets/' . (int) $post_id . '/preview-cards' );
}

/**
 * nocache_headers() as REST response headers, plus LiteSpeed's.
 *
 * wp_get_nocache_headers() flags Last-Modified as false (meaning "remove"),
 * which a REST response would send as an empty header, so it is dropped.
 *
 * @return array
 */
function tbt_sc_rest_nocache_headers() {
    return array_merge(
        array_filter( wp_get_nocache_headers(), 'is_string' ),
        array( 'X-LiteSpeed-Cache-Control' => 'no-cache' )
    );
}

/**
 * A set's title as plain text (as tbt_fc_rest_title(): kses stores "&" as
 * "&amp;" for users without unfiltered_html).
 *
 * @param int $post_id Set ID.
 * @return string
 */
function tbt_sc_rest_title( $post_id ) {
    return html_entity_decode( (string) get_post_field( 'post_title', $post_id ), ENT_QUOTES, 'UTF-8' );
}

/**
 * Permission: logged in and allowed to use the tools.
 *
 * @return true|WP_Error
 */
function tbt_sc_rest_check_tools() {
    if ( ! is_user_logged_in() ) {
        return new WP_Error( 'tbt_sc_not_logged_in', __( 'Your session has expired. Refresh the page.', 'tbt-speaking-cards' ), array( 'status' => 401 ) );
    }
    if ( ! tbt_sc_can_use_tools() ) {
        return new WP_Error( 'tbt_sc_forbidden', __( 'Your account does not include the teaching tools.', 'tbt-speaking-cards' ), array( 'status' => 403 ) );
    }
    return true;
}

/**
 * Permission: tools access plus ownership of a live (not trashed) set.
 *
 * @param WP_REST_Request $request Request.
 * @return true|WP_Error
 */
function tbt_sc_rest_check_owner( WP_REST_Request $request ) {
    $access = tbt_sc_rest_check_tools();
    if ( is_wp_error( $access ) ) {
        return $access;
    }

    $post = get_post( absint( $request['id'] ) );
    if ( ! $post || TBT_SC_POST_TYPE !== $post->post_type || in_array( $post->post_status, array( 'trash', 'auto-draft' ), true ) ) {
        return new WP_Error( 'tbt_sc_not_found', __( "This set isn't yours or no longer exists.", 'tbt-speaking-cards' ), array( 'status' => 404 ) );
    }
    if ( ! tbt_sc_user_owns_set( $post->ID ) ) {
        return new WP_Error( 'tbt_sc_not_owner', __( "This set isn't yours or no longer exists.", 'tbt-speaking-cards' ), array( 'status' => 403 ) );
    }

    return true;
}

/**
 * Permission for the draft preview's cards: the owner, as every {id} route,
 * plus administrators, because the preview page itself also opens for them
 * (spec T4.11). Read-only.
 *
 * @param WP_REST_Request $request Request.
 * @return true|WP_Error
 */
function tbt_sc_rest_check_preview( WP_REST_Request $request ) {
    if ( is_user_logged_in() && current_user_can( 'manage_options' ) ) {
        $post = get_post( absint( $request['id'] ) );
        if ( $post && TBT_SC_POST_TYPE === $post->post_type && 'trash' !== $post->post_status ) {
            return true;
        }
    }
    return tbt_sc_rest_check_owner( $request );
}

/**
 * Validate and sanitise a create or update body.
 *
 * @param WP_REST_Request $request Request.
 * @return array|WP_Error { title, level, topic, cards, status }
 */
function tbt_sc_rest_read_set_body( WP_REST_Request $request ) {
    $title = tbt_sc_clean_text( $request->get_param( 'title' ), TBT_SC_MAX_SET_TITLE );
    if ( '' === $title ) {
        return new WP_Error( 'tbt_sc_no_title', __( 'Give the set a title first.', 'tbt-speaking-cards' ), array( 'status' => 400 ) );
    }

    $status = 'publish' === $request->get_param( 'status' ) ? 'publish' : 'draft';
    $cards  = tbt_sc_sanitize_cards( $request->get_param( 'cards' ) );

    if ( 'publish' === $status ) {
        $problem = tbt_sc_first_blocking_problem( $cards );
        if ( '' !== $problem ) {
            return new WP_Error( 'tbt_sc_not_ready', $problem, array( 'status' => 400 ) );
        }
    }

    return array(
        'title'  => $title,
        'level'  => tbt_sc_clean_level( $request->get_param( 'level' ) ),
        'topic'  => tbt_sc_clean_text( $request->get_param( 'topic' ), TBT_SC_MAX_TOPIC ),
        'cards'  => $cards,
        'status' => $status,
    );
}

/**
 * Write a set's meta, and adopt its loose pictures: a card picture with no
 * parent, uploaded by the current user, gets the set as its parent.
 *
 * @param int   $post_id Set ID.
 * @param array $body    Sanitised body.
 */
function tbt_sc_write_set_meta( $post_id, array $body ) {
    update_post_meta( $post_id, '_tbt_sc_cards', wp_slash( wp_json_encode( $body['cards'] ) ) );
    update_post_meta( $post_id, '_tbt_sc_level', $body['level'] );
    update_post_meta( $post_id, '_tbt_sc_topic', wp_slash( $body['topic'] ) );

    $user_id = get_current_user_id();
    foreach ( $body['cards'] as $card ) {
        if ( empty( $card['image_id'] ) ) {
            continue;
        }
        $attachment = get_post( $card['image_id'] );
        if ( $attachment && 0 === (int) $attachment->post_parent && (int) $attachment->post_author === (int) $user_id ) {
            wp_update_post( array(
                'ID'          => $attachment->ID,
                'post_parent' => $post_id,
            ) );
        }
    }
}

/**
 * The set as the builder sees it.
 *
 * @param int $post_id Set ID.
 * @return array
 */
function tbt_sc_rest_set_payload( $post_id ) {
    $cards = array();
    foreach ( tbt_sc_get_cards( $post_id ) as $card ) {
        $cards[] = array(
            'title'     => $card['title'],
            'situation' => $card['situation'],
            'phrases'   => $card['phrases'],
            'image'     => tbt_sc_image_payload( $card['image_id'] ),
        );
    }

    $status = get_post_status( $post_id );

    return array(
        'id'          => (int) $post_id,
        'title'       => tbt_sc_rest_title( $post_id ),
        'level'       => tbt_sc_get_level( $post_id ),
        'topic'       => tbt_sc_get_topic( $post_id ),
        'status'      => 'publish' === $status ? 'publish' : 'draft',
        'cards'       => $cards,
        'url'         => 'publish' === $status ? (string) get_permalink( $post_id ) : '',
        'preview_url' => tbt_sc_preview_url( $post_id ),
        'shortcode'   => '[tbt_speaking_cards id="' . (int) $post_id . '"]',
        'usage'       => tbt_sc_usage_payload(),
    );
}

/**
 * POST /sets — create. Counts one set; 429 at the daily limit.
 *
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response|WP_Error
 */
function tbt_sc_rest_create_set( WP_REST_Request $request ) {
    $left = tbt_sc_usage_left( 'sets' );
    if ( null !== $left && $left <= 0 ) {
        return tbt_sc_limit_error( 'sets' );
    }

    $body = tbt_sc_rest_read_set_body( $request );
    if ( is_wp_error( $body ) ) {
        return $body;
    }

    $post_id = wp_insert_post( array(
        'post_type'   => TBT_SC_POST_TYPE,
        'post_status' => $body['status'],
        'post_title'  => wp_slash( $body['title'] ),
        'post_author' => get_current_user_id(),
    ), true );

    if ( is_wp_error( $post_id ) || ! $post_id ) {
        return new WP_Error( 'tbt_sc_save_failed', __( "The set couldn't be saved. Try again.", 'tbt-speaking-cards' ), array( 'status' => 500 ) );
    }

    tbt_sc_write_set_meta( $post_id, $body );
    tbt_sc_usage_add( 'sets' );

    return new WP_REST_Response( tbt_sc_rest_set_payload( $post_id ), 201 );
}

/**
 * GET /sets/{id} — the set for the builder.
 *
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response
 */
function tbt_sc_rest_get_set( WP_REST_Request $request ) {
    $response = new WP_REST_Response( tbt_sc_rest_set_payload( absint( $request['id'] ) ), 200 );
    $response->set_headers( tbt_sc_rest_nocache_headers() );
    return $response;
}

/**
 * PUT /sets/{id} — save. Does not count a set.
 *
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response|WP_Error
 */
function tbt_sc_rest_update_set( WP_REST_Request $request ) {
    $post_id = absint( $request['id'] );
    $body    = tbt_sc_rest_read_set_body( $request );
    if ( is_wp_error( $body ) ) {
        return $body;
    }

    $result = wp_update_post( array(
        'ID'          => $post_id,
        'post_title'  => wp_slash( $body['title'] ),
        'post_status' => $body['status'],
    ), true );

    if ( is_wp_error( $result ) ) {
        return new WP_Error( 'tbt_sc_save_failed', __( "The set couldn't be saved. Try again.", 'tbt-speaking-cards' ), array( 'status' => 500 ) );
    }

    tbt_sc_write_set_meta( $post_id, $body );

    return new WP_REST_Response( tbt_sc_rest_set_payload( $post_id ), 200 );
}

/**
 * DELETE /sets/{id} — move to the trash. Pictures stay in the Media Library.
 *
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response|WP_Error
 */
function tbt_sc_rest_delete_set( WP_REST_Request $request ) {
    $post_id = absint( $request['id'] );
    if ( ! wp_trash_post( $post_id ) ) {
        return new WP_Error( 'tbt_sc_delete_failed', __( "The set couldn't be deleted. Try again.", 'tbt-speaking-cards' ), array( 'status' => 500 ) );
    }
    return new WP_REST_Response( array( 'deleted' => true, 'id' => $post_id ), 200 );
}

/**
 * The cards response shared by the public and preview routes.
 *
 * @param int $post_id Set ID.
 * @return WP_REST_Response
 */
function tbt_sc_rest_cards_response( $post_id ) {
    $response = new WP_REST_Response( array(
        'title' => tbt_sc_rest_title( $post_id ),
        'cards' => tbt_sc_player_cards( $post_id ),
    ), 200 );
    $response->set_headers( tbt_sc_rest_nocache_headers() );
    return $response;
}

/**
 * GET /sets/{id}/cards — public, published sets only, uncached.
 *
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response
 */
function tbt_sc_rest_public_cards( WP_REST_Request $request ) {
    $post_id = absint( $request['id'] );
    $post    = get_post( $post_id );

    if ( ! $post || TBT_SC_POST_TYPE !== $post->post_type || 'publish' !== $post->post_status || ! empty( $post->post_password ) ) {
        $error = new WP_REST_Response( array(
            'code'    => 'tbt_sc_not_found',
            'message' => __( 'Speaking card set not found.', 'tbt-speaking-cards' ),
            'data'    => array( 'status' => 404 ),
        ), 404 );
        $error->set_headers( tbt_sc_rest_nocache_headers() );
        return $error;
    }

    return tbt_sc_rest_cards_response( $post_id );
}

/**
 * GET /sets/{id}/preview-cards — the same shape, any status, owner only.
 *
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response
 */
function tbt_sc_rest_preview_cards( WP_REST_Request $request ) {
    return tbt_sc_rest_cards_response( absint( $request['id'] ) );
}

/**
 * POST /ai/situation — { title, phrases, level, topic } → { title, situation }.
 *
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response|WP_Error
 */
function tbt_sc_rest_ai_situation( WP_REST_Request $request ) {
    if ( ! tbt_sc_ai_text_ready() ) {
        return new WP_Error( 'tbt_sc_ai_off', __( 'AI is not set up for Speaking Cards.', 'tbt-speaking-cards' ), array( 'status' => 503 ) );
    }

    $card    = tbt_sc_sanitize_cards( array( array(
        'title'   => $request->get_param( 'title' ),
        'phrases' => $request->get_param( 'phrases' ),
    ) ) );
    $phrases = $card ? $card[0]['phrases'] : array();
    $title   = $card ? $card[0]['title'] : '';

    if ( ! $phrases ) {
        return new WP_Error( 'tbt_sc_no_phrases', __( 'Type at least one phrase: AI writes the situation around it.', 'tbt-speaking-cards' ), array( 'status' => 400 ) );
    }

    $left = tbt_sc_usage_left( 'texts' );
    if ( null !== $left && $left <= 0 ) {
        return tbt_sc_limit_error( 'texts' );
    }

    $result = tbt_sc_ai_situation(
        $title,
        $phrases,
        tbt_sc_clean_level( $request->get_param( 'level' ) ),
        tbt_sc_clean_text( $request->get_param( 'topic' ), TBT_SC_MAX_TOPIC )
    );
    if ( is_wp_error( $result ) ) {
        return $result;
    }

    tbt_sc_usage_add( 'texts' );

    return new WP_REST_Response( $result, 200 );
}

/**
 * POST /ai/image — { title, situation, set_id } → { image_id, src, srcset }.
 *
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response|WP_Error
 */
function tbt_sc_rest_ai_image( WP_REST_Request $request ) {
    if ( ! tbt_sc_ai_image_ready() ) {
        return new WP_Error( 'tbt_sc_ai_off', __( 'AI pictures are not set up for Speaking Cards.', 'tbt-speaking-cards' ), array( 'status' => 503 ) );
    }

    $title     = tbt_sc_clean_text( $request->get_param( 'title' ), tbt_sc_limit( 'title' ) );
    $situation = tbt_sc_clean_text( $request->get_param( 'situation' ), tbt_sc_limit( 'situation' ) );
    if ( '' === $title && '' === $situation ) {
        return new WP_Error( 'tbt_sc_no_text', __( 'Add a title or a situation first: the picture is drawn from them.', 'tbt-speaking-cards' ), array( 'status' => 400 ) );
    }

    $left = tbt_sc_usage_left( 'images' );
    if ( null !== $left && $left <= 0 ) {
        return tbt_sc_limit_error( 'images' );
    }

    $result = tbt_sc_ai_image( $title, $situation, tbt_sc_owned_set_id( $request->get_param( 'set_id' ) ) );
    if ( is_wp_error( $result ) ) {
        return $result;
    }

    $result['usage'] = tbt_sc_usage_payload();
    return new WP_REST_Response( $result, 200 );
}

/**
 * POST /image/upload — multipart file + set_id → { image_id, src, srcset }.
 *
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response|WP_Error
 */
function tbt_sc_rest_upload_image( WP_REST_Request $request ) {
    $result = tbt_sc_upload_picture( tbt_sc_owned_set_id( $request->get_param( 'set_id' ) ) );
    if ( is_wp_error( $result ) ) {
        return $result;
    }
    return new WP_REST_Response( $result, 200 );
}
