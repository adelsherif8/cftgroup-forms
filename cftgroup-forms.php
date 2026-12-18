<?php
/**
 * Plugin Name:  CFT Group Forms
 * Plugin URI:   https://upwork.com/freelancers/adelsherif8
 * Description:  Multi-step quote forms (Bin Estimate, Scrap Metal, Vehicle Quote) with GoHighLevel CRM integration.
 * Version:      1.13.15
 * Author:       Adel Emad
 * Author URI:   https://upwork.com/freelancers/adelsherif8
 * License:      GPL-2.0+
 * Text Domain:  cftgroup-forms
 */

if ( ! defined( 'ABSPATH' ) ) exit;

define( 'CFTG_VERSION',     '1.13.15' );
define( 'CFTG_DIR',         plugin_dir_path( __FILE__ ) );
define( 'CFTG_URL',         plugin_dir_url( __FILE__ ) );
define( 'CFTG_BASENAME',    plugin_basename( __FILE__ ) );
define( 'CFTG_GITHUB_REPO', 'adelsherif8/cftgroup-forms' );

/* ── Includes ─────────────────────────────────────────────── */
require_once CFTG_DIR . 'includes/helpers.php';
require_once CFTG_DIR . 'includes/i18n.php';
require_once CFTG_DIR . 'includes/lead-source.php';
require_once CFTG_DIR . 'includes/cb-tracking.php';
require_once CFTG_DIR . 'includes/class-ghl-api.php';
require_once CFTG_DIR . 'includes/class-entries.php';
require_once CFTG_DIR . 'includes/class-funnel.php';
require_once CFTG_DIR . 'includes/class-ghl-retry.php';
require_once CFTG_DIR . 'includes/class-form-handler.php';
require_once CFTG_DIR . 'includes/class-updater.php';
require_once CFTG_DIR . 'admin/admin-page.php';
require_once CFTG_DIR . 'admin/entries-page.php';
require_once CFTG_DIR . 'admin/analytics-metrics.php';
require_once CFTG_DIR . 'admin/change-history.php';
require_once CFTG_DIR . 'admin/funnel-page.php';
require_once CFTG_DIR . 'admin/instructions-page.php';

/* ── DB tables: create on activation, also check on every load
       so older installs upgrade automatically. ─────────────────── */
register_activation_hook( __FILE__, [ 'CFTG_Entries', 'maybe_create_table' ] );
register_activation_hook( __FILE__, [ 'CFTG_Funnel',  'maybe_create_table' ] );
add_action( 'plugins_loaded',       [ 'CFTG_Entries', 'maybe_create_table' ] );
add_action( 'plugins_loaded',       [ 'CFTG_Funnel',  'maybe_create_table' ] );

/* ── Funnel events are pruned daily (see CFTG_Funnel::KEEP_MONTHS) ── */
register_activation_hook( __FILE__,   [ 'CFTG_Funnel', 'schedule_prune' ] );
register_deactivation_hook( __FILE__, [ 'CFTG_Funnel', 'unschedule_prune' ] );
add_action( 'plugins_loaded',         [ 'CFTG_Funnel', 'schedule_prune' ] );
add_action( 'cftg_funnel_prune',      [ 'CFTG_Funnel', 'prune_old_events' ] );

/* ── Clear leftover rate-limit transients (removed in 1.7.5) ── */
add_action( 'plugins_loaded', function() {
    if ( get_option( 'cftg_rl_cleared_175' ) ) return;
    global $wpdb;
    $wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_cftg_rl_%' OR option_name LIKE '_transient_timeout_cftg_rl_%'" );
    update_option( 'cftg_rl_cleared_175', 1 );
} );

/* ── Background retry for leads GoHighLevel could not take yet ── */
CFTG_GHL_Retry::init();

/* ── Auto-updater (checks GitHub releases) ────────────────── */
new CFTG_Updater( CFTG_GITHUB_REPO, __FILE__, CFTG_VERSION );

/* ── Shortcodes ───────────────────────────────────────────── */
add_shortcode( 'cftg_bin_estimate',  'cftg_shortcode_bin_estimate' );
add_shortcode( 'cftg_scrap_metal',   'cftg_shortcode_scrap_metal' );
add_shortcode( 'cftg_vehicle_quote',      'cftg_shortcode_vehicle_quote' );
/* Duplicate vehicle form with extra qualifying questions (not on the live page) */
add_shortcode( 'cftg_vehicle_quote_v2',   'cftg_shortcode_vehicle_quote_v2' );
/* Quiz-style previews (Invisalign-inspired) */
add_shortcode( 'cftg_vehicle_quote_quiz', 'cftg_shortcode_vehicle_quote_quiz' );
add_shortcode( 'cftg_bin_estimate_quiz',  'cftg_shortcode_bin_estimate_quiz' );
add_shortcode( 'cftg_scrap_metal_quiz',   'cftg_shortcode_scrap_metal_quiz' );

function cftg_shortcode_vehicle_quote_quiz( $atts ) {
    ob_start();
    include CFTG_DIR . 'templates/form-vehicle-quote-quiz.php';
    return ob_get_clean();
}
function cftg_shortcode_bin_estimate_quiz( $atts ) {
    ob_start();
    include CFTG_DIR . 'templates/form-bin-estimate-quiz.php';
    return ob_get_clean();
}
function cftg_shortcode_scrap_metal_quiz( $atts ) {
    ob_start();
    include CFTG_DIR . 'templates/form-scrap-metal-quiz.php';
    return ob_get_clean();
}

function cftg_shortcode_bin_estimate( $atts ) {
    /* French when lang="fr" or the page is under /fr/ (includes/i18n.php) */
    return cftg_render_form( 'form-bin-estimate.php', $atts );
}
function cftg_shortcode_scrap_metal( $atts ) {
    /* French when lang="fr" or the page is under /fr/ (includes/i18n.php) */
    return cftg_render_form( 'form-scrap-metal.php', $atts );
}
function cftg_shortcode_vehicle_quote( $atts ) {
    /* French when lang="fr" or the page is under /fr/ (includes/i18n.php) */
    return cftg_render_form( 'form-vehicle-quote.php', $atts );
}
function cftg_shortcode_vehicle_quote_v2( $atts ) {
    ob_start();
    include CFTG_DIR . 'templates/form-vehicle-quote-v2.php';
    return ob_get_clean();
}

/* ── Front-end assets ─────────────────────────────────────── */
add_action( 'wp_enqueue_scripts', 'cftg_enqueue_frontend' );
function cftg_enqueue_frontend() {
    wp_enqueue_style( 'cftg-fa',    'https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css', [], null );
    wp_enqueue_style( 'cftg-fonts', 'https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800;900&display=swap', [], null );
    wp_enqueue_style( 'cftg-forms', CFTG_URL . 'assets/css/forms.css', [ 'cftg-fa' ], CFTG_VERSION );
    wp_enqueue_script( 'cftg-forms', CFTG_URL . 'assets/js/forms.js', [], CFTG_VERSION, true );

    /* Quiz-style (Invisalign-inspired) assets */
    wp_enqueue_style( 'cftg-quiz-font', 'https://fonts.googleapis.com/css2?family=Playfair+Display:wght@500;600;700&family=Inter:wght@400;500;600;700&display=swap', [], null );
    wp_enqueue_style(  'cftg-iti',  'https://cdn.jsdelivr.net/npm/intl-tel-input@18.5.3/build/css/intlTelInput.min.css', [], '18.5.3' );
    wp_enqueue_script( 'cftg-iti',  'https://cdn.jsdelivr.net/npm/intl-tel-input@18.5.3/build/js/intlTelInput.min.js', [], '18.5.3', true );
    wp_enqueue_style( 'cftg-quiz', CFTG_URL . 'assets/css/quiz.css', [ 'cftg-fa', 'cftg-iti' ], CFTG_VERSION );
    wp_enqueue_script( 'cftg-quiz', CFTG_URL . 'assets/js/quiz.js', [ 'cftg-iti' ], CFTG_VERSION, true );

    /* Both scripts print a cftgData global and the later one wins, so they
       carry the same keys. cbForms = step keys + form versions for the
       Claude Bridge visit tracker. */
    $data = [
        'ajaxUrl' => admin_url( 'admin-ajax.php' ),
        'nonce'   => wp_create_nonce( 'cftg_submit' ),
        'pageId'  => get_queried_object_id(),
        'cbForms' => cftg_cb_client_defs(),
    ];
    wp_localize_script( 'cftg-forms', 'cftgData', $data );
    wp_localize_script( 'cftg-quiz', 'cftgData', $data );
}

/* ── Admin assets ─────────────────────────────────────────── */
add_action( 'admin_enqueue_scripts', 'cftg_enqueue_admin' );
function cftg_enqueue_admin( $hook ) {
    if ( strpos( $hook, 'cftg' ) === false ) return;
    wp_enqueue_media();
    wp_enqueue_style( 'cftg-admin', CFTG_URL . 'assets/css/admin.css', [], CFTG_VERSION );
    wp_enqueue_script( 'cftg-admin', CFTG_URL . 'assets/js/admin.js', [ 'jquery' ], CFTG_VERSION, true );
    wp_localize_script( 'cftg-admin', 'cftgAdmin', [
        'ajaxUrl' => admin_url( 'admin-ajax.php' ),
        'nonce'   => wp_create_nonce( 'cftg_admin' ),
    ]);
}

/* ── Admin menu ───────────────────────────────────────────── */
add_action( 'admin_menu', 'cftg_register_admin_menu' );
function cftg_register_admin_menu() {
    add_menu_page(
        'CFT Group Forms',
        'CFT Forms',
        'manage_options',
        'cftg-settings',
        'cftg_render_settings_page',
        'dashicons-feedback',
        30
    );
    add_submenu_page( 'cftg-settings', 'Settings',     'Settings',     'manage_options', 'cftg-settings',     'cftg_render_settings_page' );
    add_submenu_page( 'cftg-settings', 'Entries',      'Entries',      'manage_options', 'cftg-entries',      'cftg_render_entries_page' );
    add_submenu_page( 'cftg-settings', 'Funnel',       'Funnel',       'manage_options', 'cftg-funnel',       'cftg_render_funnel_page' );
    add_submenu_page( 'cftg-settings', 'Instructions', 'Instructions', 'manage_options', 'cftg-instructions', 'cftg_render_instructions_page' );
}

/* ── Plugin action links ──────────────────────────────────── */
add_filter( 'plugin_action_links_' . CFTG_BASENAME, 'cftg_action_links' );
function cftg_action_links( $links ) {
    $links[] = '<a href="' . admin_url( 'admin.php?page=cftg-settings' ) . '">Settings</a>';
    return $links;
}
