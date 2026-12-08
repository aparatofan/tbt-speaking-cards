<?php
/**
 * The player: [tbt_speaking_cards id="N"], the set's own deck page
 * (/speaking-cards/{slug}/), and the owner's draft preview
 * (?tbt_sc_preview={id}).
 *
 * A clone of TBT Flashcards 2.7.0's player (tbt_flashcards_render_app(),
 * templates/single-deck.php): same card, stack, nav and deck page, with a
 * situation on the front and phrases on the back.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Register the shortcode.
 */
function tbt_sc_register_player_shortcode() {
    add_shortcode( 'tbt_speaking_cards', 'tbt_sc_render_shortcode' );
}
add_action( 'init', 'tbt_sc_register_player_shortcode' );

/**
 * Enqueue the player's CSS and JS once per request.
 */
function tbt_sc_enqueue_player_assets() {
    static $done = false;
    if ( $done ) {
        return;
    }
    $done = true;

    tbt_sc_register_fonts();
    wp_enqueue_style( 'tbt-speaking-cards-google-fonts' );
    wp_enqueue_style( 'tbt-speaking-cards', TBT_SC_URL . 'assets/css/player.css', array( 'tbt-speaking-cards-google-fonts' ), TBT_SC_VERSION );
    wp_enqueue_script( 'tbt-speaking-cards', TBT_SC_URL . 'assets/js/player.js', array(), TBT_SC_VERSION, true );
}

/**
 * The draft-preview URL for a set.
 *
 * @param int $post_id Set ID.
 * @return string
 */
function tbt_sc_preview_url( $post_id ) {
    return add_query_arg( 'tbt_sc_preview', (int) $post_id, home_url( '/' ) );
}

/**
 * The red not-found line editors see.
 *
 * @param string $id The id attribute as given.
 * @return string
 */
function tbt_sc_not_found_line( $id ) {
    return '<p style="color:#c00;font-weight:bold;">' . esc_html__( 'Speaking card set not found or not published:', 'tbt-speaking-cards' ) . ' ' . esc_html( $id ) . '</p>';
}

/**
 * [tbt_speaking_cards id="N"]. Published sets only.
 *
 * A draft renders '' for visitors and the red line for its owner and
 * administrators; anything else renders the red line for editors.
 *
 * @param array $atts Attributes.
 * @return string
 */
function tbt_sc_render_shortcode( $atts ) {
    $atts    = shortcode_atts( array( 'id' => '' ), $atts, 'tbt_speaking_cards' );
    $post_id = absint( $atts['id'] );
    $post    = $post_id ? get_post( $post_id ) : null;

    if ( $post && TBT_SC_POST_TYPE === $post->post_type ) {
        if ( 'publish' === $post->post_status && empty( $post->post_password ) ) {
            return tbt_sc_render_set( $post_id, 'inline' );
        }
        if ( 'trash' !== $post->post_status ) {
            $can_see = is_user_logged_in()
                && ( (int) $post->post_author === get_current_user_id() || current_user_can( 'manage_options' ) );
            return $can_see ? tbt_sc_not_found_line( $atts['id'] ) : '';
        }
    }

    return current_user_can( 'edit_posts' ) ? tbt_sc_not_found_line( $atts['id'] ) : '';
}

/**
 * The player for a set.
 *
 * @param int    $post_id Set ID.
 * @param string $mode    inline | deck.
 * @param bool   $preview Draft preview (owner-only cards route, banner).
 * @return string
 */
function tbt_sc_render_set( $post_id, $mode = 'inline', $preview = false ) {
    return tbt_sc_render_app( array(
        'cards_url' => $preview ? tbt_sc_preview_cards_rest_url( $post_id ) : tbt_sc_cards_rest_url( $post_id ),
        'title'     => tbt_sc_rest_title( $post_id ),
        'mode'      => $mode,
        'preview'   => $preview,
    ) );
}

/**
 * Print the player markup (the counterpart of tbt_flashcards_render_app()).
 *
 * @param array $args {
 *     @type string $cards_url Cards route ('' in single mode: the builder feeds it).
 *     @type string $title     Set title.
 *     @type string $mode      inline | deck | single.
 *     @type bool   $preview   Draft preview: banner, and the REST nonce for the owner-only route.
 * }
 * @return string
 */
function tbt_sc_render_app( $args ) {
    $args = wp_parse_args( $args, array(
        'cards_url' => '',
        'title'     => '',
        'mode'      => 'inline',
        'preview'   => false,
    ) );

    tbt_sc_enqueue_player_assets();

    static $instance_counter = 0;
    $instance_counter++;
    $instance_id = 'tbt-sc-' . $instance_counter;

    $mode      = in_array( $args['mode'], array( 'inline', 'deck', 'single' ), true ) ? $args['mode'] : 'inline';
    $is_deck   = 'deck' === $mode;
    $is_single = 'single' === $mode;
    $hint      = __( 'Click or press Space to flip', 'tbt-speaking-cards' );

    $classes = 'tbt-speaking-app';
    if ( $is_deck ) {
        $classes .= ' is-deck';
    }
    if ( $is_single ) {
        $classes .= ' is-single';
    }
    if ( $args['preview'] ) {
        $classes .= ' is-preview';
    }

    ob_start();
    ?>
    <div class="<?php echo esc_attr( $classes ); ?>" id="<?php echo esc_attr( $instance_id ); ?>"
         <?php if ( $args['cards_url'] ) : ?>data-cards-url="<?php echo esc_url( $args['cards_url'] ); ?>"<?php endif; ?>
         <?php if ( $args['preview'] ) : ?>data-nonce="<?php echo esc_attr( wp_create_nonce( 'wp_rest' ) ); ?>"<?php endif; ?>
         data-title="<?php echo esc_attr( $args['title'] ); ?>"
         data-mode="<?php echo esc_attr( $mode ); ?>">

        <?php if ( $args['preview'] ) : ?>
            <div class="sc-preview-banner" role="note"><?php esc_html_e( 'Preview — this set is a draft. Only you can see it until you publish it.', 'tbt-speaking-cards' ); ?></div>
        <?php endif; ?>

        <?php if ( ! $is_single ) : ?>
        <div class="sc-header">
            <div class="sc-set-title"><?php echo esc_html( $args['title'] ); ?></div>
            <?php if ( $is_deck ) : ?>
                <div class="sc-deck-brand">THE BLUE TREE</div>
            <?php endif; ?>
        </div>
        <?php endif; ?>

        <?php if ( ! $is_deck ) : ?>
        <div class="sc-table">
        <?php endif; ?>

        <div class="sc-scene" aria-label="<?php esc_attr_e( 'Speaking card. Press Space to turn it over.', 'tbt-speaking-cards' ); ?>">
            <div class="sc-stack" aria-hidden="true"></div>
            <div class="sc-card">
                <div class="sc-face sc-front">
                    <span class="sc-tag"><?php esc_html_e( 'Situation', 'tbt-speaking-cards' ); ?></span>
                    <div class="sc-content" data-front></div>
                    <div class="sc-hint"><?php echo esc_html( $hint ); ?></div>
                </div>
                <div class="sc-face sc-back">
                    <span class="sc-tag"><?php esc_html_e( 'Phrases', 'tbt-speaking-cards' ); ?></span>
                    <div class="sc-content" data-back></div>
                    <div class="sc-hint"><?php echo esc_html( $hint ); ?></div>
                </div>
            </div>
        </div>

        <?php if ( ! $is_single ) : ?>
        <div class="sc-nav">
            <button type="button" class="sc-nav-btn sc-prev-btn" title="<?php esc_attr_e( 'Previous', 'tbt-speaking-cards' ); ?>" disabled>
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M15.41 16.59L10.83 12l4.58-4.59L14 6l-6 6 6 6z"/></svg><span class="sc-nav-label"><?php esc_html_e( 'Back', 'tbt-speaking-cards' ); ?></span>
            </button>
            <div class="sc-progress" aria-live="polite">0 / 0</div>
            <button type="button" class="sc-nav-btn sc-next-btn" title="<?php esc_attr_e( 'Next', 'tbt-speaking-cards' ); ?>">
                <span class="sc-nav-label"><?php esc_html_e( 'Next', 'tbt-speaking-cards' ); ?></span><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M8.59 16.59L13.17 12 8.59 7.41 10 6l6 6-6 6z"/></svg>
            </button>
        </div>
        <?php endif; ?>

        <?php if ( ! $is_deck ) : ?>
        </div>
        <?php endif; ?>

        <?php if ( $is_deck ) : ?>
            <div class="sc-deck-bar" aria-hidden="true"><span class="sc-deck-bar-fill"></span></div>
        <?php endif; ?>
    </div>
    <?php
    return ob_get_clean();
}

/**
 * The bare deck template for a single set. Themes may override it at
 * tbt-speaking-cards/single-deck.php.
 *
 * @return string
 */
function tbt_sc_deck_template_path() {
    $theme_template = locate_template( 'tbt-speaking-cards/single-deck.php' );
    return $theme_template ? $theme_template : TBT_SC_DIR . 'templates/single-deck.php';
}

/**
 * Use the bare deck template on /speaking-cards/{slug}/.
 *
 * @param string $template Template path.
 * @return string
 */
function tbt_sc_deck_template_include( $template ) {
    if ( ! is_singular( TBT_SC_POST_TYPE ) ) {
        return $template;
    }
    return tbt_sc_deck_template_path();
}
add_filter( 'template_include', 'tbt_sc_deck_template_include', 99 );

/**
 * The deck page is never cached, so an edit shows at once.
 */
function tbt_sc_deck_nocache() {
    if ( is_singular( TBT_SC_POST_TYPE ) ) {
        nocache_headers();
        header( 'X-LiteSpeed-Cache-Control: no-cache' );
    }
}
add_action( 'template_redirect', 'tbt_sc_deck_nocache' );

/**
 * Enqueue the player before wp_head on the deck page, so its styles print in
 * the head rather than the footer.
 */
function tbt_sc_deck_enqueue_early() {
    if ( is_singular( TBT_SC_POST_TYPE ) ) {
        tbt_sc_enqueue_player_assets();
    }
}
add_action( 'wp_enqueue_scripts', 'tbt_sc_deck_enqueue_early' );

/**
 * The draft preview: ?tbt_sc_preview={id} on the home URL.
 *
 * The set's owner (or an administrator) gets the bare deck template for that
 * set, with the draft banner, then exit. Anyone else gets the theme's 404.
 */
function tbt_sc_preview_redirect() {
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only view, gated by ownership.
    if ( ! isset( $_GET['tbt_sc_preview'] ) ) {
        return;
    }

    $post_id = absint( wp_unslash( $_GET['tbt_sc_preview'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
    $post    = $post_id ? get_post( $post_id ) : null;

    nocache_headers();
    header( 'X-LiteSpeed-Cache-Control: no-cache' );

    $allowed = $post
        && TBT_SC_POST_TYPE === $post->post_type
        && 'trash' !== $post->post_status
        && is_user_logged_in()
        && ( tbt_sc_user_owns_set( $post_id ) || current_user_can( 'manage_options' ) );

    if ( ! $allowed ) {
        global $wp_query;
        $wp_query->set_404();
        status_header( 404 );
        return;
    }

    status_header( 200 );
    tbt_sc_enqueue_player_assets();
    $GLOBALS['tbt_sc_preview_set'] = $post_id;
    include tbt_sc_deck_template_path();
    exit;
}
add_action( 'template_redirect', 'tbt_sc_preview_redirect', 1 );
