<?php
/**
 * Visit-level tracking through Claude Bridge (1.13.0+).
 *
 * The browser half lives in forms.js and quiz.js and only ever calls
 * window.cbTrack() when the bridge has put it on the page. This file holds
 * what both halves share: the stable step keys of every form, the form
 * version string, and the server-side submit / spam events.
 *
 * Nothing personal is ever sent: no names, emails, phones, addresses, postal
 * codes or free text. Only step keys, option picks and error messages.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Every live form layout, keyed "<layout>:<form key>". The standard forms
 * (forms.js) and the quiz layout (quiz.js) share form keys but ask different
 * questions, so each gets its own step list and its own version hash.
 *
 * steps: step_n (1-based) => short stable key. Never rename a key: the
 * dashboard joins on it across versions.
 */
function cftg_cb_form_defs(): array {
    return [
        'form:bin_estimate'     => [ 'form' => 'bin_estimate',     'template' => 'form-bin-estimate.php',       'design' => 'bin_estimate',
                                     'steps' => [ 1 => 'dispose', 2 => 'date', 3 => 'duration', 4 => 'size', 5 => 'postal', 6 => 'contact' ] ],
        'form:scrap_metal'      => [ 'form' => 'scrap_metal',      'template' => 'form-scrap-metal.php',        'design' => 'scrap_metal',
                                     'steps' => [ 1 => 'scrap_types', 2 => 'load_size', 3 => 'postal', 4 => 'contact' ] ],
        'form:vehicle_quote'    => [ 'form' => 'vehicle_quote',    'template' => 'form-vehicle-quote.php',      'design' => 'vehicle_quote',
                                     'steps' => [ 1 => 'vehicle', 2 => 'engine', 3 => 'parts_missing', 4 => 'postal', 5 => 'contact' ] ],
        'form:vehicle_quote_v2' => [ 'form' => 'vehicle_quote_v2', 'template' => 'form-vehicle-quote-v2.php',   'design' => 'vehicle_quote',
                                     'steps' => [ 1 => 'vehicle', 2 => 'engine', 3 => 'catalytic', 4 => 'battery', 5 => 'mileage',
                                                  6 => 'parts_missing', 7 => 'rims', 8 => 'pickup', 9 => 'contact' ] ],
        'quiz:bin_estimate'     => [ 'form' => 'bin_estimate',     'template' => 'form-bin-estimate-quiz.php',  'design' => '',
                                     'steps' => [ 1 => 'dispose', 2 => 'date', 3 => 'duration', 4 => 'size', 5 => 'contact' ] ],
        'quiz:scrap_metal'      => [ 'form' => 'scrap_metal',      'template' => 'form-scrap-metal-quiz.php',   'design' => '',
                                     'steps' => [ 1 => 'scrap_types', 2 => 'load_size', 3 => 'contact' ] ],
        'quiz:vehicle_quote'    => [ 'form' => 'vehicle_quote',    'template' => 'form-vehicle-quote-quiz.php', 'design' => '',
                                     'steps' => [ 1 => 'year', 2 => 'make_model', 3 => 'engine', 4 => 'parts_missing', 5 => 'contact' ] ],
    ];
}

/**
 * "<plugin version>/<first 6 of md5>" for one layout.
 *
 * The hash covers the step list, the template (where the questions and the
 * options live) and the form's design settings, so any edit to what a visitor
 * sees gives a new version and the dashboard can split before from after.
 */
function cftg_cb_form_ver( string $layout ): string {
    static $cache = [];
    if ( isset( $cache[ $layout ] ) ) return $cache[ $layout ];

    $defs = cftg_cb_form_defs();
    $def  = $defs[ $layout ] ?? null;
    if ( ! $def ) return $cache[ $layout ] = CFTG_VERSION . '/000000';

    $file = CFTG_DIR . 'templates/' . $def['template'];
    $spec = [
        'form'     => $def['form'],
        'steps'    => $def['steps'],
        'template' => is_readable( $file ) ? md5_file( $file ) : '',
        'settings' => ( $def['design'] !== '' && function_exists( 'cftg_get_design' ) ) ? cftg_get_design( $def['design'] ) : [],
    ];
    return $cache[ $layout ] = CFTG_VERSION . '/' . substr( md5( (string) wp_json_encode( $spec ) ), 0, 6 );
}

/** What the browser needs: { "form:bin_estimate": { ver, steps:{1:"dispose",…} }, … } */
function cftg_cb_client_defs(): array {
    $out = [];
    try {
        foreach ( cftg_cb_form_defs() as $layout => $def ) {
            $out[ $layout ] = [ 'ver' => cftg_cb_form_ver( $layout ), 'steps' => $def['steps'] ];
        }
    } catch ( \Throwable $e ) { /* tracking must never break the page */ }
    return $out;
}

/** The visit id the browser sent with a submission, or ''. */
function cftg_cb_sid(): string {
    $sid = sanitize_text_field( wp_unslash( (string) ( $_POST['cb_sid'] ?? '' ) ) );
    return preg_match( '/^[A-Za-z0-9]{8,40}$/', $sid ) ? $sid : '';
}

/** The form version the browser sent, if it looks like one; else the standard form's. */
function cftg_cb_post_ver( string $form ): string {
    $ver = sanitize_text_field( wp_unslash( (string) ( $_POST['cb_ver'] ?? '' ) ) );
    if ( preg_match( '/^\d+\.\d+\.\d+\/[a-f0-9]{6}$/', $ver ) ) return $ver;
    return cftg_cb_form_ver( 'form:' . $form );
}

/** Send one server-side event to the bridge. Silent when it is missing; never throws. */
function cftg_cb_event( array $e ): void {
    if ( ! function_exists( 'cb_track_event' ) ) return;
    try {
        cb_track_event( $e );
    } catch ( \Throwable $ex ) { /* a tracking problem must never touch a lead */ }
}
