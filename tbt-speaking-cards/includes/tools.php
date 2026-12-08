<?php
/**
 * Teacher pages: [tbt_speaking_sets builder="…"] (library) and
 * [tbt_speaking_builder library="…"] (create / edit a set).
 *
 * Both render nothing for users without tbt_sc_can_use_tools(). Without the
 * attributes, each finds the other's page as TBT Flashcards does. Assets load
 * early, before wp_head, when the queried page holds a shortcode, with an
 * in-shortcode fallback for builders that render shortcodes from elsewhere.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Register the shortcodes.
 */
function tbt_sc_register_tool_shortcodes() {
    add_shortcode( 'tbt_speaking_sets', 'tbt_sc_render_library' );
    add_shortcode( 'tbt_speaking_builder', 'tbt_sc_render_builder' );
}
add_action( 'init', 'tbt_sc_register_tool_shortcodes' );

/**
 * Register tbt-tokens from the vendored copy unless TBT Hub already did.
 */
function tbt_sc_ensure_shared_styles() {
    if ( wp_style_is( 'tbt-tokens', 'registered' ) ) {
        return;
    }
    $relative = 'assets/vendor/tbt/tbt-tokens.css';
    $mtime    = @filemtime( TBT_SC_DIR . $relative ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
    wp_register_style( 'tbt-tokens', TBT_SC_URL . $relative, array(), $mtime ? (string) $mtime : TBT_SC_VERSION );
}

/**
 * Enqueue the tools' CSS and JS once per request.
 *
 * @param bool $builder Also load the player (the builder's preview) and the QR library.
 */
function tbt_sc_enqueue_tools_assets( $builder = false ) {
    static $done = array();
    if ( ! tbt_sc_can_use_tools() ) {
        return;
    }

    if ( empty( $done['base'] ) ) {
        $done['base'] = true;
        tbt_sc_register_fonts();
        tbt_sc_ensure_shared_styles();
        wp_enqueue_style( 'tbtsc-tools', TBT_SC_URL . 'assets/css/tools.css', array( 'tbt-speaking-cards-google-fonts', 'tbt-tokens' ), TBT_SC_VERSION );
        wp_register_script( 'tbtsc-qrcode', TBT_SC_URL . 'assets/js/lib/qrcode.min.js', array(), TBT_SC_VERSION, true );
    }

    if ( $builder && empty( $done['builder'] ) ) {
        $done['builder'] = true;
        tbt_sc_enqueue_player_assets();
        wp_enqueue_script( 'tbtsc-qrcode' );
    }

    if ( empty( $done['script'] ) ) {
        // No script deps: tools.js starts on DOMContentLoaded, after every
        // footer script (the player, qrcodejs) has run.
        $done['script'] = true;
        wp_enqueue_script( 'tbtsc-tools', TBT_SC_URL . 'assets/js/tools.js', array(), TBT_SC_VERSION, true );
        wp_localize_script( 'tbtsc-tools', 'tbtScTools', tbt_sc_tools_config() );
    }
}

/**
 * Settings for tools.js.
 *
 * @return array
 */
function tbt_sc_tools_config() {
    $unlimited = tbt_sc_is_unlimited();
    return array(
        'restBase'  => esc_url_raw( rest_url( TBT_SC_REST_NAMESPACE ) ),
        'nonce'     => wp_create_nonce( 'wp_rest' ),
        'aiText'    => tbt_sc_ai_text_ready(),
        'aiImage'   => tbt_sc_ai_image_ready(),
        'unlimited' => $unlimited,
        'usage'     => tbt_sc_usage_payload(),
        'limits'    => array(
            'cards'     => tbt_sc_limit( 'cards' ),
            'phrases'   => tbt_sc_limit( 'phrases' ),
            'title'     => tbt_sc_limit( 'title' ),
            'situation' => tbt_sc_limit( 'situation' ),
            'phrase'    => tbt_sc_limit( 'phrase' ),
            'setTitle'  => TBT_SC_MAX_SET_TITLE,
            'topic'     => TBT_SC_MAX_TOPIC,
            'uploadMb'  => 5,
        ),
    );
}

/**
 * Does the queried page hold one of the tool shortcodes?
 *
 * @param string $tag A tag, or '' for either.
 * @return bool
 */
function tbt_sc_queried_has_tool( $tag = '' ) {
    if ( ! is_singular() ) {
        return false;
    }
    $post = get_queried_object();
    if ( ! $post instanceof WP_Post ) {
        return false;
    }
    if ( '' !== $tag ) {
        return tbt_sc_post_has_tool( $post, $tag );
    }
    return tbt_sc_post_has_tool( $post, 'tbt_speaking_sets' ) || tbt_sc_post_has_tool( $post, 'tbt_speaking_builder' );
}

/**
 * Enqueue before wp_head when the queried page contains a tool shortcode.
 */
function tbt_sc_maybe_enqueue_tools_early() {
    if ( tbt_sc_queried_has_tool() ) {
        tbt_sc_enqueue_tools_assets( tbt_sc_queried_has_tool( 'tbt_speaking_builder' ) );
    }
}
add_action( 'wp_enqueue_scripts', 'tbt_sc_maybe_enqueue_tools_early' );

/**
 * Tool pages carry a REST nonce, so they must never be served from cache.
 */
function tbt_sc_tools_nocache() {
    if ( is_user_logged_in() && tbt_sc_queried_has_tool() ) {
        nocache_headers();
        header( 'X-LiteSpeed-Cache-Control: no-cache' );
    }
}
add_action( 'template_redirect', 'tbt_sc_tools_nocache' );

/**
 * Clean a page attribute into a usable URL, or '' (tbt_fc_clean_page_attr()).
 *
 * Divi's editors can turn the quotes around an attribute into curly quotes or
 * entities; those are stripped. A full URL or a root-relative path is kept; a
 * bare slug becomes "/slug/".
 *
 * @param string $value Attribute value.
 * @return string Unescaped URL.
 */
function tbt_sc_clean_page_attr( $value ) {
    $value = html_entity_decode( (string) $value, ENT_QUOTES, 'UTF-8' );
    $value = (string) preg_replace( '/^[\s"\'\x{201C}\x{201D}\x{201E}\x{2018}\x{2019}\x{2033}\x{00AB}\x{00BB}]+|[\s"\'\x{201C}\x{201D}\x{201E}\x{2018}\x{2019}\x{2033}\x{00AB}\x{00BB}]+$/u', '', $value );

    if ( '' === $value ) {
        return '';
    }
    if ( preg_match( '#^https?://#i', $value ) || 0 === strpos( $value, '/' ) ) {
        return $value;
    }
    if ( preg_match( '#^[a-z0-9][a-z0-9/_-]*$#i', $value ) ) {
        return '/' . trim( $value, '/' ) . '/';
    }
    return '';
}

/**
 * Does this post's content hold the given shortcode? A plain search, so it
 * also sees shortcodes nested in Divi modules.
 *
 * @param WP_Post|null $post Post.
 * @param string       $tag  Shortcode tag.
 * @return bool
 */
function tbt_sc_post_has_tool( $post, $tag ) {
    return $post instanceof WP_Post && false !== strpos( (string) $post->post_content, '[' . $tag );
}

/**
 * The published page that holds a tool shortcode, other than the current one.
 *
 * @param string $tag Shortcode tag.
 * @return string Permalink, or ''.
 */
function tbt_sc_find_tool_page( $tag ) {
    static $memo = array();
    if ( isset( $memo[ $tag ] ) ) {
        return $memo[ $tag ];
    }

    $memo[ $tag ] = '';
    $current      = get_queried_object_id();
    $candidates   = get_posts( array(
        'post_type'        => array( 'page', 'post' ),
        'post_status'      => 'publish',
        's'                => $tag,
        'posts_per_page'   => 20,
        'orderby'          => 'date',
        'order'            => 'ASC',
        'suppress_filters' => false,
    ) );

    foreach ( $candidates as $candidate ) {
        if ( (int) $candidate->ID !== (int) $current && tbt_sc_post_has_tool( $candidate, $tag ) ) {
            $memo[ $tag ] = (string) get_permalink( $candidate );
            break;
        }
    }

    return $memo[ $tag ];
}

/**
 * The current page's permalink.
 *
 * @return string
 */
function tbt_sc_current_page_url() {
    $queried = get_queried_object_id();
    if ( $queried ) {
        $link = get_permalink( $queried );
        if ( $link ) {
            return $link;
        }
    }
    $request = isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '/'; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
    return home_url( strtok( $request, '?' ) );
}

/**
 * Where the library's Create / Edit links go (tbt_fc_generator_url()). Never
 * the library itself when it demonstrably has no builder.
 *
 * @param string $attr builder attribute.
 * @return string Unescaped URL, or ''.
 */
function tbt_sc_builder_url( $attr ) {
    $url = tbt_sc_clean_page_attr( $attr );

    if ( '' === $url ) {
        $post = get_queried_object();
        if ( tbt_sc_post_has_tool( $post, 'tbt_speaking_builder' ) ) {
            $url = tbt_sc_current_page_url();
        } else {
            $url = tbt_sc_find_tool_page( 'tbt_speaking_builder' );
            if ( '' === $url && ! tbt_sc_post_has_tool( $post, 'tbt_speaking_sets' ) ) {
                $url = tbt_sc_current_page_url();
            }
        }
    }

    return (string) apply_filters( 'tbt_sc_builder_url', remove_query_arg( 'set', $url ) );
}

/**
 * Where the builder's Back link goes: the library="…" attribute, else the
 * published page that holds the library. '' when none.
 *
 * @param string $attr library attribute.
 * @return string Unescaped URL, or ''.
 */
function tbt_sc_library_url( $attr ) {
    $url = tbt_sc_clean_page_attr( $attr );

    if ( '' === $url && ! tbt_sc_post_has_tool( get_queried_object(), 'tbt_speaking_sets' ) ) {
        $url = tbt_sc_find_tool_page( 'tbt_speaking_sets' );
    }

    return (string) apply_filters( 'tbt_sc_library_url', $url );
}

/**
 * Library: [tbt_speaking_sets builder="/path/"]. The user's draft and
 * published sets, newest first.
 *
 * @param array $atts Attributes.
 * @return string
 */
function tbt_sc_render_library( $atts ) {
    if ( ! tbt_sc_can_use_tools() ) {
        return '';
    }
    $atts = shortcode_atts( array( 'builder' => '' ), $atts, 'tbt_speaking_sets' );
    tbt_sc_enqueue_tools_assets();

    $builder = tbt_sc_builder_url( $atts['builder'] );

    $query = new WP_Query( array(
        'post_type'      => TBT_SC_POST_TYPE,
        'post_status'    => array( 'publish', 'draft' ),
        'author'         => get_current_user_id(),
        'orderby'        => 'date',
        'order'          => 'DESC',
        'posts_per_page' => 500,
        'no_found_rows'  => true,
    ) );

    $sets  = $query->posts;
    $total = count( $sets );
    $empty = 0 === $total;

    static $instance = 0;
    $instance++;
    $uid = 'tbtsc-lib-' . $instance;

    ob_start();
    ?>
    <div class="tbtsc-tool tbtsc-library" data-tbtsc-library data-total="<?php echo esc_attr( $total ); ?>">
        <div class="tbtsc-libbar<?php echo $empty ? ' is-empty' : ''; ?>">
            <div class="tbtsc-libbar__title">
                <h2 class="tbtsc-section-title"><?php esc_html_e( 'Your speaking sets', 'tbt-speaking-cards' ); ?></h2>
                <span class="tbtsc-libbar__line" aria-hidden="true"></span>
            </div>
            <?php if ( ! $empty ) : ?>
                <div class="tbtsc-libbar__filter" role="search">
                    <div class="tbtsc-libbar__search">
                        <label class="tbtsc-sr-only" for="<?php echo esc_attr( $uid ); ?>-search"><?php esc_html_e( 'Search your sets', 'tbt-speaking-cards' ); ?></label>
                        <svg class="tbtsc-libbar__icon" width="18" height="18" viewBox="0 0 24 24" fill="none" aria-hidden="true" focusable="false">
                            <circle cx="11" cy="11" r="7" stroke="currentColor" stroke-width="2"/>
                            <path d="m20 20-3.5-3.5" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>
                        </svg>
                        <input type="search" id="<?php echo esc_attr( $uid ); ?>-search" class="tbtsc-libbar__input" data-tbtsc-search
                               placeholder="<?php esc_attr_e( 'Search…', 'tbt-speaking-cards' ); ?>" autocomplete="off">
                        <button type="button" class="tbtsc-libbar__clear" data-tbtsc-search-clear aria-label="<?php esc_attr_e( 'Clear search', 'tbt-speaking-cards' ); ?>" hidden>&times;</button>
                    </div>
                    <span class="tbtsc-libbar__line tbtsc-libbar__line--end" aria-hidden="true"></span>
                </div>
            <?php endif; ?>
            <?php if ( '' !== $builder ) : ?>
                <a class="tbtsc-button tbtsc-button--primary tbtsc-libbar__cta" href="<?php echo esc_url( $builder ); ?>"><?php esc_html_e( 'Create new set', 'tbt-speaking-cards' ); ?></a>
            <?php endif; ?>
        </div>

        <?php if ( '' === $builder ) : ?>
            <p class="tbtsc-error tbtsc-error--block"><?php echo wp_kses( __( 'The set editor page could not be found. Publish a page with <code>[tbt_speaking_builder]</code>, or add <code>builder="/your-editor-page/"</code> to this shortcode.', 'tbt-speaking-cards' ), array( 'code' => array() ) ); ?></p>
        <?php endif; ?>

        <p class="tbtsc-libbar__summary" data-tbtsc-summary aria-live="polite" hidden>
            <span data-tbtsc-summary-text></span>
            <button type="button" class="tbtsc-libbar__link" data-tbtsc-reset><?php esc_html_e( 'Clear filters', 'tbt-speaking-cards' ); ?></button>
        </p>

        <?php if ( $empty ) : ?>
            <p class="tbtsc-empty"><?php esc_html_e( 'No speaking sets yet. Create your first one.', 'tbt-speaking-cards' ); ?></p>
        <?php else : ?>
            <div class="tbtsc-sets" data-tbtsc-sets>
                <?php foreach ( $sets as $set ) : ?>
                    <?php
                    $is_draft  = 'publish' !== $set->post_status;
                    $count     = tbt_sc_card_count( $set->ID );
                    $title     = tbt_sc_rest_title( $set->ID );
                    $link      = $is_draft ? '' : (string) get_permalink( $set );
                    $shortcode = '[tbt_speaking_cards id="' . $set->ID . '"]';
                    ?>
                    <div class="tbtsc-set<?php echo $is_draft ? ' is-draft' : ''; ?>" data-tbtsc-set data-id="<?php echo esc_attr( $set->ID ); ?>" data-search="<?php echo esc_attr( mb_strtolower( $title, 'UTF-8' ) ); ?>">
                        <div class="tbtsc-set__main">
                            <h3 class="tbtsc-set__title"><?php echo esc_html( $title ); ?></h3>
                            <div class="tbtsc-set__meta">
                                <span>
                                    <?php
                                    /* translators: 1: number of cards, 2: date */
                                    echo esc_html( sprintf( _n( '%1$d card · %2$s', '%1$d cards · %2$s', $count, 'tbt-speaking-cards' ), $count, get_the_date( 'j M Y', $set ) ) );
                                    ?>
                                </span>
                                <?php if ( $is_draft ) : ?>
                                    <span class="tbtsc-chip tbtsc-chip--draft"><?php esc_html_e( 'Draft', 'tbt-speaking-cards' ); ?></span>
                                <?php endif; ?>
                            </div>
                        </div>
                        <div class="tbtsc-set__actions">
                            <?php if ( $is_draft ) : ?>
                                <a class="tbtsc-btn" href="<?php echo esc_url( tbt_sc_preview_url( $set->ID ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Preview', 'tbt-speaking-cards' ); ?></a>
                            <?php else : ?>
                                <a class="tbtsc-btn" href="<?php echo esc_url( $link ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Open', 'tbt-speaking-cards' ); ?></a>
                                <button type="button" class="tbtsc-btn" data-tbtsc-copy="<?php echo esc_attr( $shortcode ); ?>"><?php esc_html_e( 'Copy shortcode', 'tbt-speaking-cards' ); ?></button>
                                <button type="button" class="tbtsc-btn" data-tbtsc-copy="<?php echo esc_attr( $link ); ?>"><?php esc_html_e( 'Copy link', 'tbt-speaking-cards' ); ?></button>
                            <?php endif; ?>
                            <?php if ( '' !== $builder ) : ?>
                                <a class="tbtsc-btn" href="<?php echo esc_url( add_query_arg( 'set', $set->ID, $builder ) ); ?>"><?php esc_html_e( 'Edit', 'tbt-speaking-cards' ); ?></a>
                            <?php endif; ?>
                            <button type="button" class="tbtsc-btn tbtsc-btn--danger" data-tbtsc-delete><?php esc_html_e( 'Delete', 'tbt-speaking-cards' ); ?></button>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
            <p class="tbtsc-empty" data-tbtsc-nomatch hidden><?php esc_html_e( 'No sets match your search.', 'tbt-speaking-cards' ); ?></p>
        <?php endif; ?>
        <p class="tbtsc-error" data-tbtsc-lib-error role="alert" hidden></p>
    </div>
    <?php
    return ob_get_clean();
}

/**
 * Builder: [tbt_speaking_builder library="/path/"]. Stages 1–3; the card
 * editors are drawn by tools.js.
 *
 * @param array $atts Attributes.
 * @return string
 */
function tbt_sc_render_builder( $atts ) {
    if ( ! tbt_sc_can_use_tools() ) {
        return '';
    }
    $atts = shortcode_atts( array( 'library' => '' ), $atts, 'tbt_speaking_builder' );
    tbt_sc_enqueue_tools_assets( true );

    $library = tbt_sc_library_url( $atts['library'] );
    $new_url = remove_query_arg( 'set', tbt_sc_current_page_url() );
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only: the set loads through the owner-checked REST route.
    $set_id = isset( $_GET['set'] ) ? absint( wp_unslash( $_GET['set'] ) ) : 0;

    ob_start();
    ?>
    <div class="tbtsc-tool tbtsc-builder" data-tbtsc-builder
         data-set-id="<?php echo esc_attr( $set_id ); ?>"
         data-new-url="<?php echo esc_url( $new_url ); ?>">

        <?php if ( '' !== $library ) : ?>
            <a class="tbtsc-backlink" href="<?php echo esc_url( $library ); ?>">&larr; <?php esc_html_e( 'Back to speaking sets', 'tbt-speaking-cards' ); ?></a>
        <?php endif; ?>

        <div class="tbtsc-notice tbtsc-notice--error" data-role="error" role="alert" hidden></div>
        <p class="tbtsc-loading" data-role="loading"<?php echo $set_id ? '' : ' hidden'; ?>><?php esc_html_e( 'Loading the set…', 'tbt-speaking-cards' ); ?></p>

        <div data-role="stages"<?php echo $set_id ? ' hidden' : ''; ?>>
            <section class="tbtsc-stage" data-stage="1">
                <div class="tbtsc-stage-card">
                    <div class="tbtsc-stage-head">
                        <h2 class="tbtsc-stage-title"><b>1</b> <?php esc_html_e( 'The set', 'tbt-speaking-cards' ); ?></h2>
                        <p class="tbtsc-stage-sub"><?php esc_html_e( 'Name it. Level and topic only help AI write situations in the right English.', 'tbt-speaking-cards' ); ?></p>
                    </div>
                    <div class="tbtsc-row3">
                        <div>
                            <label class="tbtsc-label" for="tbtsc-title"><?php esc_html_e( 'Title', 'tbt-speaking-cards' ); ?></label>
                            <input type="text" class="tbtsc-input" id="tbtsc-title" data-role="title" maxlength="<?php echo esc_attr( TBT_SC_MAX_SET_TITLE ); ?>" required>
                        </div>
                        <div>
                            <label class="tbtsc-label" for="tbtsc-level"><?php esc_html_e( 'Level', 'tbt-speaking-cards' ); ?></label>
                            <select class="tbtsc-select" id="tbtsc-level" data-role="level">
                                <option value="B1">B1</option>
                                <option value="B2" selected>B2</option>
                                <option value="C1">C1</option>
                            </select>
                        </div>
                        <div>
                            <label class="tbtsc-label" for="tbtsc-topic"><?php esc_html_e( 'Topic', 'tbt-speaking-cards' ); ?> <span class="tbtsc-optional"><?php esc_html_e( '(optional)', 'tbt-speaking-cards' ); ?></span></label>
                            <input type="text" class="tbtsc-input" id="tbtsc-topic" data-role="topic" maxlength="<?php echo esc_attr( TBT_SC_MAX_TOPIC ); ?>" placeholder="<?php esc_attr_e( 'e.g. money, spending and saving', 'tbt-speaking-cards' ); ?>">
                        </div>
                    </div>
                </div>
            </section>

            <section class="tbtsc-stage" data-stage="2">
                <div class="tbtsc-stage-card">
                    <div class="tbtsc-stage-head">
                        <h2 class="tbtsc-stage-title"><b>2</b> <?php esc_html_e( 'The cards', 'tbt-speaking-cards' ); ?></h2>
                        <p class="tbtsc-stage-sub"><?php esc_html_e( 'One situation per card. Write it yourself, or type the phrases and let AI write the situation. Then check every card.', 'tbt-speaking-cards' ); ?></p>
                    </div>
                    <div class="tbtsc-items" data-role="items"></div>
                    <div class="tbtsc-list-tools">
                        <button type="button" class="tbtsc-btn tbtsc-btn--ghost" data-role="add"><?php esc_html_e( '+ Add card', 'tbt-speaking-cards' ); ?></button>
                        <span class="tbtsc-help tbtsc-help--inline" data-role="add-max" hidden><?php echo esc_html( sprintf( /* translators: %d: max cards */ __( '%d cards is the most a set can have.', 'tbt-speaking-cards' ), tbt_sc_limit( 'cards' ) ) ); ?></span>
                        <div class="tbtsc-list-tools__end">
                            <button type="button" class="tbtsc-linkbtn tbtsc-linkbtn--soft" data-role="all-situations" hidden><?php esc_html_e( 'Write missing situations with AI', 'tbt-speaking-cards' ); ?></button>
                            <button type="button" class="tbtsc-linkbtn tbtsc-linkbtn--soft" data-role="all-pictures" hidden><?php esc_html_e( 'Make missing pictures with AI', 'tbt-speaking-cards' ); ?></button>
                        </div>
                    </div>
                    <p class="tbtsc-err" data-role="bulk-error" role="alert" hidden></p>
                    <p class="tbtsc-usage" data-role="usage" hidden></p>

                    <div class="tbtsc-preview">
                        <h3 class="tbtsc-preview-title"><?php esc_html_e( 'Preview', 'tbt-speaking-cards' ); ?></h3>
                        <p class="tbtsc-help"><?php esc_html_e( 'The card you are editing, exactly as students see it. Click to turn it over.', 'tbt-speaking-cards' ); ?></p>
                        <?php echo tbt_sc_render_app( array( 'mode' => 'single' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the renderer. ?>
                    </div>
                </div>
            </section>

            <section class="tbtsc-stage" data-stage="3">
                <div class="tbtsc-stage-card">
                    <div class="tbtsc-stage-head">
                        <h2 class="tbtsc-stage-title"><b>3</b> <?php esc_html_e( 'Approve and share', 'tbt-speaking-cards' ); ?></h2>
                        <p class="tbtsc-stage-sub" data-role="state-line"></p>
                    </div>

                    <ul class="tbtsc-warnings" data-role="warnings" hidden></ul>

                    <div class="tbtsc-save-row">
                        <button type="button" class="tbtsc-btn tbtsc-btn--ghost" data-role="save"><?php esc_html_e( 'Save draft', 'tbt-speaking-cards' ); ?></button>
                        <a class="tbtsc-btn tbtsc-btn--ghost" data-role="preview" href="#" target="_blank" rel="noopener" hidden><?php esc_html_e( 'Preview as a student', 'tbt-speaking-cards' ); ?></a>
                        <button type="button" class="tbtsc-btn tbtsc-btn--primary" data-role="publish"><?php esc_html_e( 'Approve and publish', 'tbt-speaking-cards' ); ?></button>
                        <button type="button" class="tbtsc-linkbtn" data-role="unpublish" hidden><?php esc_html_e( 'Back to draft', 'tbt-speaking-cards' ); ?></button>
                    </div>
                    <p class="tbtsc-saved-msg" data-role="saved-msg" role="status" aria-live="polite"></p>

                    <div class="tbtsc-share" data-role="share" hidden>
                        <figure class="tbtsc-qr" data-role="share-qr"></figure>
                        <div class="tbtsc-share-body">
                            <label class="tbtsc-label" for="tbtsc-share-url"><?php esc_html_e( 'Student link', 'tbt-speaking-cards' ); ?></label>
                            <div class="tbtsc-linkrow">
                                <input type="text" class="tbtsc-input tbtsc-input--mono" id="tbtsc-share-url" data-role="share-url" readonly>
                                <button type="button" class="tbtsc-btn tbtsc-btn--ghost" data-role="share-copy"><?php esc_html_e( 'Copy link', 'tbt-speaking-cards' ); ?></button>
                                <a class="tbtsc-btn tbtsc-btn--ghost tbtsc-btn--fill" data-role="share-open" href="#" target="_blank" rel="noopener"><?php esc_html_e( 'Open', 'tbt-speaking-cards' ); ?></a>
                            </div>
                            <p class="tbtsc-help"><?php esc_html_e( 'Anyone with the link can open the cards — no login needed. The link stays the same when you edit the set later. On the classroom screen it works as a presentation.', 'tbt-speaking-cards' ); ?></p>

                            <div class="tbtsc-lessonuse">
                                <label class="tbtsc-label" for="tbtsc-share-sc"><?php esc_html_e( 'Put it in a lesson', 'tbt-speaking-cards' ); ?></label>
                                <div class="tbtsc-linkrow">
                                    <input type="text" class="tbtsc-input tbtsc-input--mono" id="tbtsc-share-sc" data-role="share-shortcode" readonly>
                                    <button type="button" class="tbtsc-btn tbtsc-btn--ghost" data-role="shortcode-copy"><?php esc_html_e( 'Copy shortcode', 'tbt-speaking-cards' ); ?></button>
                                </div>
                                <p class="tbtsc-help"><?php esc_html_e( 'Paste it into any page or post, such as a lesson in Divi, and the set appears there.', 'tbt-speaking-cards' ); ?></p>
                            </div>
                        </div>
                    </div>
                </div>
            </section>
            <div class="tbtsc-another-row" data-role="another-row" hidden>
                <a class="tbtsc-btn tbtsc-btn--primary" href="<?php echo esc_url( $new_url ); ?>"><?php esc_html_e( 'Create another set', 'tbt-speaking-cards' ); ?></a>
            </div>
        </div>
    </div>
    <?php
    return ob_get_clean();
}
