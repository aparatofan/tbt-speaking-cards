<?php
/**
 * Full-screen deck for a single speaking-card set (/speaking-cards/{slug}/),
 * also used for the owner's draft preview (?tbt_sc_preview={id}).
 *
 * Deliberately bare: no get_header()/get_footer(), so the theme's header,
 * post meta and sidebar never render. wp_head()/wp_footer() still run so the
 * player's assets, the admin bar and site-wide scripts load as usual.
 *
 * Themes may override this file at tbt-speaking-cards/single-deck.php.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

$tbt_sc_preview = isset( $GLOBALS['tbt_sc_preview_set'] ) ? (int) $GLOBALS['tbt_sc_preview_set'] : 0;
?><!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
    <meta charset="<?php bloginfo( 'charset' ); ?>">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <?php if ( $tbt_sc_preview ) : ?>
        <meta name="robots" content="noindex, nofollow">
    <?php endif; ?>
    <?php wp_head(); ?>
</head>
<body <?php body_class( $tbt_sc_preview ? array( 'tbtsc-deck-page', 'tbtsc-is-preview' ) : 'tbtsc-deck-page' ); ?>>
<?php
if ( function_exists( 'wp_body_open' ) ) {
    wp_body_open();
}

if ( $tbt_sc_preview ) {
    echo tbt_sc_render_set( $tbt_sc_preview, 'deck', true ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the renderer.
} else {
    while ( have_posts() ) {
        the_post();
        echo tbt_sc_render_set( get_the_ID(), 'deck' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the renderer.
    }
}

wp_footer();
?>
</body>
</html>
