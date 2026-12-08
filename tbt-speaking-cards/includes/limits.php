<?php
/**
 * Daily usage counters per teacher.
 *
 * User meta _tbt_sc_usage = { "date": "Y-m-d", "sets": n, "images": n,
 * "texts": n }, the date being the site's date. A new day resets the counts.
 *
 * What counts: a set's first save (sets), each successful AI picture
 * (images), each successful AI situation (texts). Uploads and failed calls
 * do not count. Administrators are not limited (filter tbt_sc_unlimited).
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * The usage record for a given day. Pure: no WordPress calls.
 *
 * A record from another day, or a broken one, becomes zeros for $today.
 *
 * @param mixed  $usage Stored value (array, JSON string or nothing).
 * @param string $today Y-m-d.
 * @return array { date, sets, images, texts }
 */
function tbt_sc_usage_for_day( $usage, $today ) {
    if ( is_string( $usage ) && '' !== $usage ) {
        $usage = json_decode( $usage, true );
    }
    $fresh = array(
        'date'   => (string) $today,
        'sets'   => 0,
        'images' => 0,
        'texts'  => 0,
    );
    if ( ! is_array( $usage ) || ! isset( $usage['date'] ) || (string) $usage['date'] !== (string) $today ) {
        return $fresh;
    }
    foreach ( array( 'sets', 'images', 'texts' ) as $key ) {
        $fresh[ $key ] = isset( $usage[ $key ] ) ? max( 0, (int) $usage[ $key ] ) : 0;
    }
    return $fresh;
}

/**
 * The limit key for a counter.
 *
 * @param string $what sets | images | texts.
 * @return string
 */
function tbt_sc_usage_limit_key( $what ) {
    return 'daily_' . $what;
}

/**
 * Is this user free of the daily limits?
 *
 * @param int $user_id User ID (0 = current).
 * @return bool
 */
function tbt_sc_is_unlimited( $user_id = 0 ) {
    $user_id = $user_id ? (int) $user_id : get_current_user_id();
    $allowed = $user_id && user_can( $user_id, 'manage_options' );

    /**
     * Filter whether a user is free of the daily limits.
     *
     * @param bool $allowed Default: true for administrators.
     * @param int  $user_id User ID.
     */
    return (bool) apply_filters( 'tbt_sc_unlimited', $allowed, $user_id );
}

/**
 * Today's usage record for the current user.
 *
 * @return array { date, sets, images, texts }
 */
function tbt_sc_usage_today() {
    $user_id = get_current_user_id();
    $stored  = $user_id ? get_user_meta( $user_id, '_tbt_sc_usage', true ) : '';
    return tbt_sc_usage_for_day( $stored, wp_date( 'Y-m-d' ) );
}

/**
 * How many more of $what the current user may make today.
 *
 * @param string $what sets | images | texts.
 * @return int|null null when unlimited.
 */
function tbt_sc_usage_left( $what ) {
    if ( tbt_sc_is_unlimited() ) {
        return null;
    }
    $usage = tbt_sc_usage_today();
    $used  = isset( $usage[ $what ] ) ? (int) $usage[ $what ] : 0;
    return max( 0, tbt_sc_limit( tbt_sc_usage_limit_key( $what ) ) - $used );
}

/**
 * Count one more $what for the current user today.
 *
 * @param string $what sets | images | texts.
 */
function tbt_sc_usage_add( $what ) {
    $user_id = get_current_user_id();
    if ( ! $user_id || ! in_array( $what, array( 'sets', 'images', 'texts' ), true ) ) {
        return;
    }
    $usage = tbt_sc_usage_today();
    $usage[ $what ]++;
    update_user_meta( $user_id, '_tbt_sc_usage', wp_json_encode( $usage ) );
}

/**
 * The usage block the builder shows: { sets: {used, max}, images: {used, max} }.
 * max is null when the user is unlimited.
 *
 * @return array
 */
function tbt_sc_usage_payload() {
    $unlimited = tbt_sc_is_unlimited();
    $usage     = tbt_sc_usage_today();
    $out       = array();
    foreach ( array( 'sets', 'images' ) as $what ) {
        $out[ $what ] = array(
            'used' => (int) $usage[ $what ],
            'max'  => $unlimited ? null : tbt_sc_limit( tbt_sc_usage_limit_key( $what ) ),
        );
    }
    return $out;
}

/**
 * The 429 a route answers when a limit is reached.
 *
 * @param string $what sets | images | texts.
 * @return WP_Error
 */
function tbt_sc_limit_error( $what ) {
    $max = tbt_sc_limit( tbt_sc_usage_limit_key( $what ) );
    if ( 'sets' === $what ) {
        /* translators: %d: daily limit */
        $message = sprintf( __( "You've made %d new sets today. You can make more tomorrow.", 'tbt-speaking-cards' ), $max );
    } elseif ( 'images' === $what ) {
        /* translators: %d: daily limit */
        $message = sprintf( __( "You've made %d pictures today. Upload your own, or try again tomorrow.", 'tbt-speaking-cards' ), $max );
    } else {
        /* translators: %d: daily limit */
        $message = sprintf( __( "You've asked AI for %d situations today. Write them yourself, or try again tomorrow.", 'tbt-speaking-cards' ), $max );
    }
    return new WP_Error( 'tbt_sc_limit_' . $what, $message, array( 'status' => 429 ) );
}
