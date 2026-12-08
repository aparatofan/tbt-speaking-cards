<?php
/**
 * Plugin Name: TBT Speaking Cards
 * Description: Situation cards with phrases for speaking practice, with AI-written situations and pictures.
 * Version: 0.1.2
 * Author: Mariusz Mirecki
 * Text Domain: tbt-speaking-cards
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

define( 'TBT_SC_VERSION', '0.1.2' );
define( 'TBT_SC_DIR', plugin_dir_path( __FILE__ ) );
define( 'TBT_SC_URL', plugin_dir_url( __FILE__ ) );
define( 'TBT_SC_POST_TYPE', 'tbt_speaking_set' );
define( 'TBT_SC_REST_NAMESPACE', 'tbt-speaking-cards/v1' );

require_once TBT_SC_DIR . 'includes/access.php';
require_once TBT_SC_DIR . 'includes/cards.php';
require_once TBT_SC_DIR . 'includes/limits.php';
require_once TBT_SC_DIR . 'includes/ai.php';
require_once TBT_SC_DIR . 'includes/rest.php';
require_once TBT_SC_DIR . 'includes/player.php';
require_once TBT_SC_DIR . 'includes/tools.php';

/**
 * Flush rewrite rules on activation so /speaking-cards/{slug}/ works at once.
 */
function tbt_sc_activate() {
    tbt_sc_register_post_type();
    flush_rewrite_rules();
}
register_activation_hook( __FILE__, 'tbt_sc_activate' );

/**
 * Register the one Google Fonts request shared by the player and the tools.
 */
function tbt_sc_register_fonts() {
    if ( wp_style_is( 'tbt-speaking-cards-google-fonts', 'registered' ) ) {
        return;
    }
    wp_register_style(
        'tbt-speaking-cards-google-fonts',
        'https://fonts.googleapis.com/css2?family=Roboto:wght@400;500;600;700&family=Roboto+Mono:wght@500;700&family=Roboto+Slab:wght@400;500;600;700&display=swap',
        array(),
        null
    );
}

/**
 * TBT Hub dashboard item.
 *
 * @param array $items Existing hub items.
 * @return array
 */
function tbt_sc_register_hub_item( $items ) {
    $items[] = array(
        'slug'        => 'tbt-speaking-cards',
        'title'       => 'TBT Speaking Cards',
        'description' => 'Situation cards with phrases for speaking practice, with AI-written situations and pictures.',
        'capability'  => 'edit_posts',
        'url'         => admin_url( 'edit.php?post_type=' . TBT_SC_POST_TYPE ),
    );
    return $items;
}
add_filter( 'tbt_hub_items', 'tbt_sc_register_hub_item' );
