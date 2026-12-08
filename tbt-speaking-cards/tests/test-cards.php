<?php
/**
 * Standalone card-model tests: php tbt-speaking-cards/tests/test-cards.php
 *
 * No WordPress needed; the few WordPress functions cards.php and limits.php
 * use are stubbed here, as in TBT Flashcards' tests. Exits non-zero on any
 * failure.
 */

if ( 'cli' !== PHP_SAPI ) {
    exit;
}

define( 'ABSPATH', __DIR__ . '/' );

function add_action() {}
function add_filter() {}
function __( $text ) { return $text; }
function apply_filters( $hook, $value ) { return $value; }
function absint( $value ) { return abs( (int) $value ); }
function sanitize_text_field( $str ) {
    $str = (string) $str;
    $str = strip_tags( $str );
    $str = preg_replace( '/[\r\n\t ]+/', ' ', $str );
    return trim( $str );
}

// Attachments 11 (JPEG) and 12 (PNG) are images; 13 is a PDF; 14 is a post.
$GLOBALS['tbt_sc_test_posts'] = array(
    11 => array( 'attachment', 'image/jpeg' ),
    12 => array( 'attachment', 'image/png' ),
    13 => array( 'attachment', 'application/pdf' ),
    14 => array( 'post', '' ),
);
function get_post_type( $id ) {
    return isset( $GLOBALS['tbt_sc_test_posts'][ $id ] ) ? $GLOBALS['tbt_sc_test_posts'][ $id ][0] : false;
}
function get_post_mime_type( $id ) {
    return isset( $GLOBALS['tbt_sc_test_posts'][ $id ] ) ? $GLOBALS['tbt_sc_test_posts'][ $id ][1] : false;
}

require __DIR__ . '/../includes/cards.php';
require __DIR__ . '/../includes/limits.php';

$failures = 0;
function check( $name, $condition, $detail = '' ) {
    global $failures;
    if ( $condition ) {
        echo "ok   - $name\n";
    } else {
        $failures++;
        echo "FAIL - $name" . ( '' !== $detail ? " ($detail)" : '' ) . "\n";
    }
}

/* ---------- tbt_sc_sanitize_cards() ---------- */

$card = function ( $over = array() ) {
    return array_merge( array(
        'title'     => 'The first home',
        'situation' => 'Tom and Anna have £30,000 in savings. Should they buy the flat?',
        'phrases'   => array( 'put down a deposit', 'set somebody back' ),
        'image_id'  => 11,
    ), $over );
};

$out = tbt_sc_sanitize_cards( array( $card() ) );
check( 'a good card is kept as it is', 1 === count( $out ) && 'The first home' === $out[0]['title'] && 11 === $out[0]['image_id'] && 2 === count( $out[0]['phrases'] ) );
check( 'the card has exactly the four contract keys', array( 'title', 'situation', 'phrases', 'image_id' ) === array_keys( $out[0] ) );

$out = tbt_sc_sanitize_cards( array( $card( array( 'title' => '  <b>Spaced</b>  title  ' ) ) ) );
check( 'strings are sanitised and trimmed', 'Spaced title' === $out[0]['title'], $out[0]['title'] );

$out = tbt_sc_sanitize_cards( array( $card( array(
    'title'     => str_repeat( 'é', 100 ),
    'situation' => str_repeat( 'a', 500 ),
    'phrases'   => array( str_repeat( 'ż', 70 ) ),
) ) ) );
check( 'title cut to 80 characters (multibyte)', 80 === mb_strlen( $out[0]['title'], 'UTF-8' ) );
check( 'situation cut to 450 characters', 450 === mb_strlen( $out[0]['situation'], 'UTF-8' ) );
check( 'phrase cut to 60 characters (multibyte)', 60 === mb_strlen( $out[0]['phrases'][0], 'UTF-8' ) );

$out = tbt_sc_sanitize_cards( array( $card( array( 'phrases' => array( 'one', '', '  ', 'two', 'three', 'four', 'five' ) ) ) ) );
check( 'empty phrases dropped, a fifth phrase dropped', array( 'one', 'two', 'three', 'four' ) === $out[0]['phrases'], implode( '|', $out[0]['phrases'] ) );

$out = tbt_sc_sanitize_cards( array( $card( array( 'phrases' => "chip in\r\n\nsplit the cost\n" ) ) ) );
check( 'phrases given as lines are split', array( 'chip in', 'split the cost' ) === $out[0]['phrases'] );

$out = tbt_sc_sanitize_cards( array(
    $card( array( 'image_id' => '12' ) ),
    $card( array( 'image_id' => 13 ) ),
    $card( array( 'image_id' => 14 ) ),
    $card( array( 'image_id' => 999 ) ),
    $card( array( 'image_id' => -11 ) ),
) );
check( 'image_id kept for an image attachment', 12 === $out[0]['image_id'] );
check( 'image_id 0 for a PDF attachment', 0 === $out[1]['image_id'] );
check( 'image_id 0 for a post that is not an attachment', 0 === $out[2]['image_id'] );
check( 'image_id 0 for a missing post', 0 === $out[3]['image_id'] );
check( 'image_id is absint', 11 === $out[4]['image_id'] );

$out = tbt_sc_sanitize_cards( array(
    $card(),
    array( 'title' => '', 'situation' => ' ', 'phrases' => array( '', ' ' ), 'image_id' => 0 ),
    array( 'title' => '', 'situation' => '', 'phrases' => array(), 'image_id' => 13 ),
    $card( array( 'title' => 'Second' ) ),
) );
check( 'an empty card is dropped (a non-image attachment does not count)', 2 === count( $out ) && 'Second' === $out[1]['title'] );

$out = tbt_sc_sanitize_cards( array( array( 'title' => '', 'situation' => '', 'phrases' => array(), 'image_id' => 11 ) ) );
check( 'a card with only a picture is kept', 1 === count( $out ) );

$eleven = array();
for ( $i = 1; $i <= 11; $i++ ) {
    $eleven[] = $card( array( 'title' => 'Card ' . $i ) );
}
$out = tbt_sc_sanitize_cards( $eleven );
check( 'an eleventh card is dropped', 10 === count( $out ) && 'Card 10' === $out[9]['title'] );

check( 'a JSON string is accepted', 1 === count( tbt_sc_sanitize_cards( json_encode( array( $card() ) ) ) ) );
check( 'garbage gives no cards', array() === tbt_sc_sanitize_cards( 'nope' ) && array() === tbt_sc_sanitize_cards( null ) && array() === tbt_sc_sanitize_cards( array( 'x', 3 ) ) );

/* ---------- tbt_sc_publish_problems() ---------- */

$p = tbt_sc_publish_problems( array() );
check( 'no cards: one blocking problem', 1 === count( $p ) && true === $p[0]['blocking'] && -1 === $p[0]['index'] );

$p = tbt_sc_publish_problems( tbt_sc_sanitize_cards( array( $card() ) ) );
check( 'a complete card has no problems', array() === $p );

$p = tbt_sc_publish_problems( tbt_sc_sanitize_cards( array( $card( array( 'image_id' => 0 ) ) ) ) );
check( 'no picture: one problem, not blocking', 1 === count( $p ) && false === $p[0]['blocking'] && 0 === $p[0]['index'] );
check( 'no picture: the message names the card', 'Card 1 has no picture (it will show text only).' === $p[0]['message'] );
check( 'no picture alone does not block', '' === tbt_sc_first_blocking_problem( tbt_sc_sanitize_cards( array( $card( array( 'image_id' => 0 ) ) ) ) ) );

$p = tbt_sc_publish_problems( tbt_sc_sanitize_cards( array(
    $card(),
    $card( array( 'title' => '', 'situation' => '', 'phrases' => array() ) ),
) ) );
$blocking = array_values( array_filter( $p, function ( $x ) { return $x['blocking']; } ) );
check( 'no title, no situation and no phrases each block', 3 === count( $blocking ) );
check( 'blocking problems point at the second card', 1 === $blocking[0]['index'] && 1 === $blocking[2]['index'] );
check( 'messages: title, situation, phrases', 'Card 2 has no title.' === $blocking[0]['message'] && 'Card 2 has no situation.' === $blocking[1]['message'] && 'Card 2 has no phrases.' === $blocking[2]['message'] );
check( 'first blocking problem is the title', 'Card 2 has no title.' === tbt_sc_first_blocking_problem( tbt_sc_sanitize_cards( array( $card(), $card( array( 'title' => '' ) ) ) ) ) );

/* ---------- usage day rollover ---------- */

$u = tbt_sc_usage_for_day( '', '2026-12-08' );
check( 'no record: zeros for today', array( 'date' => '2026-12-08', 'sets' => 0, 'images' => 0, 'texts' => 0 ) === $u );

$stored = json_encode( array( 'date' => '2026-12-08', 'sets' => 3, 'images' => 14, 'texts' => 7 ) );
$u = tbt_sc_usage_for_day( $stored, '2026-12-08' );
check( 'same day: counts kept', 3 === $u['sets'] && 14 === $u['images'] && 7 === $u['texts'] );

$u = tbt_sc_usage_for_day( $stored, '2026-12-09' );
check( 'next day: counts reset', '2026-12-09' === $u['date'] && 0 === $u['sets'] && 0 === $u['images'] && 0 === $u['texts'] );

$u = tbt_sc_usage_for_day( array( 'date' => '2026-12-08', 'sets' => -4, 'images' => 'x' ), '2026-12-08' );
check( 'broken counts become zero or more', 0 === $u['sets'] && 0 === $u['images'] && 0 === $u['texts'] );

$u = tbt_sc_usage_for_day( '{not json', '2026-12-08' );
check( 'broken JSON: zeros for today', 0 === $u['sets'] && '2026-12-08' === $u['date'] );

/* ---------- limits ---------- */

$l = tbt_sc_limits();
check( 'limits: the spec values', 10 === $l['cards'] && 4 === $l['phrases'] && 80 === $l['title'] && 450 === $l['situation'] && 60 === $l['phrase'] && 5 === $l['daily_sets'] && 50 === $l['daily_images'] && 100 === $l['daily_texts'] );

echo "\n" . ( $failures ? "$failures failure(s)\n" : "All tests passed.\n" );
exit( $failures ? 1 : 0 );
