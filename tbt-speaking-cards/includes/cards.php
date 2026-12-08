<?php
/**
 * Content model: the tbt_speaking_set post type, the card model, sanitising
 * and readiness.
 *
 * Data contracts (additive only):
 *   _tbt_sc_cards  JSON list of { title, situation, phrases[], image_id }
 *   _tbt_sc_level  B1 | B2 (default) | C1
 *   _tbt_sc_topic  free text, ≤ 120 chars
 *
 * The pure helpers here (sanitising, publish problems) run without WordPress
 * in tests/test-cards.php, so keep their WordPress calls to the few stubbed
 * there.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

defined( 'TBT_SC_MAX_CARDS' ) || define( 'TBT_SC_MAX_CARDS', 10 );
defined( 'TBT_SC_MAX_PHRASES' ) || define( 'TBT_SC_MAX_PHRASES', 4 );
defined( 'TBT_SC_MAX_TITLE' ) || define( 'TBT_SC_MAX_TITLE', 80 );
defined( 'TBT_SC_MAX_SITUATION' ) || define( 'TBT_SC_MAX_SITUATION', 450 );
defined( 'TBT_SC_MAX_PHRASE' ) || define( 'TBT_SC_MAX_PHRASE', 60 );
defined( 'TBT_SC_DAILY_SETS' ) || define( 'TBT_SC_DAILY_SETS', 5 );
defined( 'TBT_SC_DAILY_IMAGES' ) || define( 'TBT_SC_DAILY_IMAGES', 50 );
defined( 'TBT_SC_DAILY_TEXTS' ) || define( 'TBT_SC_DAILY_TEXTS', 100 );
defined( 'TBT_SC_MAX_SET_TITLE' ) || define( 'TBT_SC_MAX_SET_TITLE', 200 );
defined( 'TBT_SC_MAX_TOPIC' ) || define( 'TBT_SC_MAX_TOPIC', 120 );

/**
 * All limits, filterable as one array through tbt_sc_limits.
 *
 * Keys: cards, phrases, title, situation, phrase, daily_sets, daily_images,
 * daily_texts.
 *
 * @return array
 */
function tbt_sc_limits() {
    $limits = array(
        'cards'        => TBT_SC_MAX_CARDS,
        'phrases'      => TBT_SC_MAX_PHRASES,
        'title'        => TBT_SC_MAX_TITLE,
        'situation'    => TBT_SC_MAX_SITUATION,
        'phrase'       => TBT_SC_MAX_PHRASE,
        'daily_sets'   => TBT_SC_DAILY_SETS,
        'daily_images' => TBT_SC_DAILY_IMAGES,
        'daily_texts'  => TBT_SC_DAILY_TEXTS,
    );

    /**
     * Filter the Speaking Cards limits.
     *
     * @param array $limits Limit values, keyed as above.
     */
    $filtered = apply_filters( 'tbt_sc_limits', $limits );
    return is_array( $filtered ) ? array_merge( $limits, array_map( 'intval', $filtered ) ) : $limits;
}

/**
 * One limit.
 *
 * @param string $key Limit key.
 * @return int
 */
function tbt_sc_limit( $key ) {
    $limits = tbt_sc_limits();
    return isset( $limits[ $key ] ) ? (int) $limits[ $key ] : 0;
}

/**
 * Register the post type.
 */
function tbt_sc_register_post_type() {
    register_post_type( TBT_SC_POST_TYPE, array(
        'labels'       => array(
            'name'               => __( 'Speaking Cards', 'tbt-speaking-cards' ),
            'singular_name'      => __( 'Speaking Card Set', 'tbt-speaking-cards' ),
            'add_new_item'       => __( 'Add New Speaking Card Set', 'tbt-speaking-cards' ),
            'edit_item'          => __( 'Edit Speaking Card Set', 'tbt-speaking-cards' ),
            'view_item'          => __( 'View Speaking Card Set', 'tbt-speaking-cards' ),
            'search_items'       => __( 'Search Speaking Card Sets', 'tbt-speaking-cards' ),
            'not_found'          => __( 'No speaking card sets found.', 'tbt-speaking-cards' ),
            'not_found_in_trash' => __( 'No speaking card sets found in Trash.', 'tbt-speaking-cards' ),
            'menu_name'          => __( 'Speaking Cards', 'tbt-speaking-cards' ),
        ),
        'public'       => true,
        'has_archive'  => false,
        // Under the TBT hub menu when it is active, else a menu of its own.
        'show_in_menu' => defined( 'TBT_HUB_SLUG' ) ? TBT_HUB_SLUG : true,
        'menu_icon'    => 'dashicons-format-chat',
        // No meta boxes: cards are edited only on the front end.
        'supports'     => array( 'title', 'author' ),
        'rewrite'      => array( 'slug' => 'speaking-cards' ),
    ) );
}
add_action( 'init', 'tbt_sc_register_post_type' );

/**
 * A clean single-line string, cut to $max characters.
 *
 * @param mixed $value Raw value.
 * @param int   $max   Maximum characters.
 * @return string
 */
function tbt_sc_clean_text( $value, $max ) {
    if ( ! is_scalar( $value ) ) {
        return '';
    }
    $value = trim( sanitize_text_field( (string) $value ) );
    return trim( mb_substr( $value, 0, max( 0, (int) $max ), 'UTF-8' ) );
}

/**
 * Is this ID an attachment with an image MIME type?
 *
 * @param int $id Attachment ID.
 * @return bool
 */
function tbt_sc_is_image_attachment( $id ) {
    $id = absint( $id );
    if ( ! $id || 'attachment' !== get_post_type( $id ) ) {
        return false;
    }
    return 0 === strpos( (string) get_post_mime_type( $id ), 'image/' );
}

/**
 * Sanitise a list of cards.
 *
 * Every string through sanitize_text_field, trimmed and cut to the limits;
 * empty phrases dropped and at most 4 kept; image_id kept only for an image
 * attachment; at most 10 cards; a card with nothing at all in it dropped.
 *
 * @param mixed $raw List of card arrays (or a JSON string of one).
 * @return array
 */
function tbt_sc_sanitize_cards( $raw ) {
    if ( is_string( $raw ) ) {
        $raw = json_decode( $raw, true );
    }
    if ( ! is_array( $raw ) ) {
        return array();
    }

    $max_cards   = tbt_sc_limit( 'cards' );
    $max_phrases = tbt_sc_limit( 'phrases' );
    $out         = array();

    foreach ( $raw as $card ) {
        if ( is_object( $card ) ) {
            $card = (array) $card;
        }
        if ( ! is_array( $card ) ) {
            continue;
        }

        $phrases_raw = isset( $card['phrases'] ) ? $card['phrases'] : array();
        if ( is_string( $phrases_raw ) ) {
            $phrases_raw = preg_split( '/\r\n|\r|\n/', $phrases_raw );
        }
        $phrases = array();
        if ( is_array( $phrases_raw ) ) {
            foreach ( $phrases_raw as $phrase ) {
                $phrase = tbt_sc_clean_text( $phrase, tbt_sc_limit( 'phrase' ) );
                if ( '' !== $phrase ) {
                    $phrases[] = $phrase;
                }
                if ( count( $phrases ) >= $max_phrases ) {
                    break;
                }
            }
        }

        $image_id = isset( $card['image_id'] ) ? absint( $card['image_id'] ) : 0;
        if ( $image_id && ! tbt_sc_is_image_attachment( $image_id ) ) {
            $image_id = 0;
        }

        $clean = array(
            'title'     => tbt_sc_clean_text( isset( $card['title'] ) ? $card['title'] : '', tbt_sc_limit( 'title' ) ),
            'situation' => tbt_sc_clean_text( isset( $card['situation'] ) ? $card['situation'] : '', tbt_sc_limit( 'situation' ) ),
            'phrases'   => $phrases,
            'image_id'  => $image_id,
        );

        if ( '' === $clean['title'] && '' === $clean['situation'] && ! $phrases && ! $image_id ) {
            continue;
        }

        $out[] = $clean;
        if ( count( $out ) >= $max_cards ) {
            break;
        }
    }

    return $out;
}

/**
 * What stops (or should make the teacher think twice before) publishing.
 *
 * The same rules run in tools.js for the Approve-and-share warnings.
 *
 * @param array $cards Sanitised cards.
 * @return array List of { index, blocking, message }; index -1 = the whole set.
 */
function tbt_sc_publish_problems( $cards ) {
    $problems = array();

    if ( ! is_array( $cards ) || ! $cards ) {
        return array(
            array(
                'index'    => -1,
                'blocking' => true,
                'message'  => 'Add at least one card.',
            ),
        );
    }

    foreach ( array_values( $cards ) as $i => $card ) {
        $n = $i + 1;
        if ( '' === trim( (string) ( isset( $card['title'] ) ? $card['title'] : '' ) ) ) {
            $problems[] = array( 'index' => $i, 'blocking' => true, 'message' => sprintf( 'Card %d has no title.', $n ) );
        }
        if ( '' === trim( (string) ( isset( $card['situation'] ) ? $card['situation'] : '' ) ) ) {
            $problems[] = array( 'index' => $i, 'blocking' => true, 'message' => sprintf( 'Card %d has no situation.', $n ) );
        }
        if ( empty( $card['phrases'] ) ) {
            $problems[] = array( 'index' => $i, 'blocking' => true, 'message' => sprintf( 'Card %d has no phrases.', $n ) );
        }
        if ( empty( $card['image_id'] ) ) {
            $problems[] = array( 'index' => $i, 'blocking' => false, 'message' => sprintf( 'Card %d has no picture (it will show text only).', $n ) );
        }
    }

    return $problems;
}

/**
 * The first blocking problem's message, or ''.
 *
 * @param array $cards Sanitised cards.
 * @return string
 */
function tbt_sc_first_blocking_problem( $cards ) {
    foreach ( tbt_sc_publish_problems( $cards ) as $problem ) {
        if ( $problem['blocking'] ) {
            return $problem['message'];
        }
    }
    return '';
}

/**
 * A set's stored cards, sanitised again on the way out.
 *
 * @param int $post_id Set ID.
 * @return array
 */
function tbt_sc_get_cards( $post_id ) {
    return tbt_sc_sanitize_cards( (string) get_post_meta( $post_id, '_tbt_sc_cards', true ) );
}

/**
 * Number of cards in a set.
 *
 * @param int $post_id Set ID.
 * @return int
 */
function tbt_sc_card_count( $post_id ) {
    return count( tbt_sc_get_cards( $post_id ) );
}

/**
 * A level value, B2 when unknown.
 *
 * @param mixed $level Raw value.
 * @return string
 */
function tbt_sc_clean_level( $level ) {
    $level = is_scalar( $level ) ? strtoupper( trim( (string) $level ) ) : '';
    return in_array( $level, array( 'B1', 'B2', 'C1' ), true ) ? $level : 'B2';
}

/**
 * A set's level.
 *
 * @param int $post_id Set ID.
 * @return string
 */
function tbt_sc_get_level( $post_id ) {
    return tbt_sc_clean_level( get_post_meta( $post_id, '_tbt_sc_level', true ) );
}

/**
 * A set's topic.
 *
 * @param int $post_id Set ID.
 * @return string
 */
function tbt_sc_get_topic( $post_id ) {
    return tbt_sc_clean_text( get_post_meta( $post_id, '_tbt_sc_topic', true ), TBT_SC_MAX_TOPIC );
}

/**
 * The picture as the player and builder need it.
 *
 * src is the medium size when it exists, else the full file; srcset is
 * WordPress's, or ''.
 *
 * @param int $image_id Attachment ID.
 * @return array|null { id, src, srcset }
 */
function tbt_sc_image_payload( $image_id ) {
    $image_id = absint( $image_id );
    if ( ! $image_id || ! tbt_sc_is_image_attachment( $image_id ) ) {
        return null;
    }

    $src  = '';
    $meta = wp_get_attachment_metadata( $image_id );
    if ( is_array( $meta ) && ! empty( $meta['sizes']['medium'] ) ) {
        $medium = wp_get_attachment_image_src( $image_id, 'medium' );
        if ( $medium ) {
            $src = $medium[0];
        }
    }
    if ( '' === $src ) {
        $src = (string) wp_get_attachment_url( $image_id );
    }
    if ( '' === $src ) {
        return null;
    }

    $srcset = wp_get_attachment_image_srcset( $image_id, 'full' );

    return array(
        'id'     => $image_id,
        'src'    => $src,
        'srcset' => $srcset ? (string) $srcset : '',
    );
}

/**
 * Cards for the player: { title, situation, phrases, image: {src, srcset}|null }.
 *
 * @param int $post_id Set ID.
 * @return array
 */
function tbt_sc_player_cards( $post_id ) {
    $out = array();
    foreach ( tbt_sc_get_cards( $post_id ) as $card ) {
        $image = tbt_sc_image_payload( $card['image_id'] );
        $out[] = array(
            'title'     => $card['title'],
            'situation' => $card['situation'],
            'phrases'   => $card['phrases'],
            'image'     => $image ? array( 'src' => $image['src'], 'srcset' => $image['srcset'] ) : null,
        );
    }
    return $out;
}
