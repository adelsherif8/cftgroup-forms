<?php
/**
 * Change history + before/after comparison for the Funnel screen.
 *
 * The history itself lives in Claude Bridge (1.12.5+), shared by every plugin
 * and every Claude chat that touches this site, so the same change shows up
 * wherever it is relevant. This file only reads and writes through the
 * bridge's public helpers and never touches its storage directly.
 *
 * Copied from AutoShippers Forms 1.0.59 (same wording, same verdict maths),
 * adapted to four forms: a change logged against one form is judged on that
 * form's numbers, a site-wide change on all four together.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

const CFTG_CH_WINDOWS     = [ 7, 14, 30, 90 ];
const CFTG_CH_DEFAULT_WIN = 14;
/* Below this there is not enough traffic for a comparison to mean anything. */
const CFTG_CH_MIN_VISITS  = 30;
const CFTG_CH_MIN_SUBS    = 5;
/* A conversion-rate move smaller than this is noise, not a result. */
const CFTG_CH_NOISE       = 0.10;
/* Visits moving this much while submissions barely move means the traffic
   changed, not the form. The conversion rate then moves on its own. */
const CFTG_CH_TRAFFIC_SHIFT = 0.40;
const CFTG_CH_SUBS_STEADY   = 0.15;

function cftg_ch_available(): bool {
    return function_exists( 'cb_get_changes' ) && function_exists( 'cb_log_change' ) && function_exists( 'cb_delete_change' );
}

/** Newest first. Returns [] when the bridge is missing, never an error. */
function cftg_ch_list( array $args = [] ): array {
    if ( ! function_exists( 'cb_get_changes' ) ) return [];
    try {
        $rows = cb_get_changes( $args );
    } catch ( \Throwable $e ) {
        return [];
    }
    if ( is_wp_error( $rows ) || ! is_array( $rows ) ) return [];
    $rows = array_map( 'cftg_ch_normalise', array_filter( $rows, 'is_array' ) );
    usort( $rows, static fn( $a, $b ) => strcmp( (string) $b['date'], (string) $a['date'] ) );
    return $rows;
}

/** Every key present, so the templates never trip over a missing one. */
function cftg_ch_normalise( array $c ): array {
    return [
        'id'       => (string) ( $c['id'] ?? '' ),
        'date'     => (string) ( $c['date'] ?? '' ),
        'form'     => (string) ( $c['form'] ?? '' ),
        'type'     => (string) ( $c['type'] ?? 'website' ),
        'title'    => (string) ( $c['title'] ?? '' ),
        'before'   => (string) ( $c['before'] ?? '' ),
        'after'    => (string) ( $c['after'] ?? '' ),
        'details'  => (string) ( $c['details'] ?? '' ),
        'pages'    => array_values( array_filter( array_map( 'strval', (array) ( $c['pages'] ?? [] ) ) ) ),
        'source'   => (string) ( $c['source'] ?? '' ),
        'added_by' => (string) ( $c['added_by'] ?? '' ),
    ];
}

function cftg_ch_get( string $id ): ?array {
    foreach ( cftg_ch_list() as $row ) {
        if ( $row['id'] === $id ) return $row;
    }
    return null;
}

/* ── Labels ── */
function cftg_ch_type_label( string $type ): string {
    return [ 'form' => 'Form', 'landing' => 'Landing page', 'website' => 'Website' ][ $type ] ?? ucfirst( $type ?: 'Website' );
}

/** Which form's numbers judge a change: the screen's form filter, else the change's own form, else all. */
function cftg_ch_scope( array $change, string $form_filter = '' ): string {
    if ( $form_filter !== '' ) return $form_filter;
    $f = (string) ( $change['form'] ?? '' );
    return in_array( $f, cftg_an_form_keys(), true ) ? $f : '';
}

/* ── Before / after ───────────────────────────────────────────
   Equal windows either side of the change, never counting the change day
   itself: that day is half old and half new. When the change is too recent
   for the full window, both sides shrink together so like is compared with
   like, and the screen says how many days it actually had. */
function cftg_ch_windows( string $change_date, int $win, string $today = '' ): array {
    $today = $today ?: current_time( 'Y-m-d' );
    $day   = substr( $change_date, 0, 10 );

    $days_after = (int) floor( ( strtotime( $today ) - strtotime( $day ) ) / 86400 );
    $actual     = max( 0, min( $win, $days_after ) );

    return [
        'win'        => $win,
        'actual'     => $actual,
        'partial'    => $actual < $win,
        'change_day' => $day,
        'before'     => [
            date( 'Y-m-d', strtotime( $day . ' -' . max( 1, $actual ) . ' days' ) ),
            date( 'Y-m-d', strtotime( $day . ' -1 day' ) ),
        ],
        'after'      => [
            date( 'Y-m-d', strtotime( $day . ' +1 day' ) ),
            date( 'Y-m-d', strtotime( $day . ' +' . max( 1, $actual ) . ' days' ) ),
        ],
    ];
}

/** Percentage change from $a to $b, or null when there is no baseline. */
function cftg_ch_delta( float $a, float $b ): ?float {
    if ( $a == 0.0 ) return $b == 0.0 ? 0.0 : null;
    return round( ( $b - $a ) / $a * 100, 1 );
}

/**
 * The verdict, judged on conversion rate.
 * Returns [ key, label, tone, why, plain ]. Tone drives colour, and every tone
 * is also spelled out in words so colour is never the only signal.
 *
 * The rate is started → lead when both windows recorded starts for their
 * whole length; the 'start' event only exists since 1.11 (Nov 2026), so
 * older windows fall back to visit → lead and the verdict says so.
 */
/** Judge on started → lead only when both windows recorded starts for their whole length. */
function cftg_ch_by_start( array $before, array $after ): bool {
    return $before['starts'] > 0 && $after['starts'] > 0
        && ! empty( $before['starts_full'] ) && ! empty( $after['starts_full'] );
}

function cftg_ch_verdict( array $before, array $after, array $w ): array {
    $dv = cftg_ch_delta( (float) $before['views'],     (float) $after['views'] );
    $ds = cftg_ch_delta( (float) $before['submitted'], (float) $after['submitted'] );

    $by_start = cftg_ch_by_start( $before, $after );
    $rb   = (float) ( $by_start ? $before['conv_start'] : $before['conv'] );
    $ra   = (float) ( $by_start ? $after['conv_start']  : $after['conv'] );
    $d    = cftg_ch_delta( $rb, $ra );
    $pts  = round( $ra - $rb, 1 );
    $rate = $by_start ? 'Conversion (started → lead)' : 'Conversion (visit → lead; starts were not recorded for all of both windows)';

    /* Said the same way every time: what actually happened, in counts. */
    $plain = $by_start
        ? sprintf( 'Before: %s started the form and %s sent it. After: %s started and %s sent it.',
            number_format( $before['starts'] ), number_format( $before['submitted'] ),
            number_format( $after['starts'] ),  number_format( $after['submitted'] ) )
        : sprintf( 'Before: %s visitors and %s leads. After: %s visitors and %s leads.',
            number_format( $before['views'] ), number_format( $before['submitted'] ),
            number_format( $after['views'] ),  number_format( $after['submitted'] ) );

    if ( $w['actual'] < 3 ) {
        return [ 'early', 'Too early', 'muted', 'Less than 3 days since the change.', $plain ];
    }

    /* Submissions without a single recorded visit means visit tracking was
       down for that stretch, not that the form converted perfectly. */
    if ( ( $before['views'] === 0 && $before['submitted'] > 0 ) || ( $after['views'] === 0 && $after['submitted'] > 0 ) ) {
        $which = $after['views'] === 0 ? 'after' : 'before';
        return [ 'nodata', 'Cannot compare', 'muted',
            'Visits were not recorded in the ' . $which . ' window, so there is no conversion rate to compare.',
            $plain . ' Submissions are counted from the entries table, which is why they survived.' ];
    }

    /* Days the tracker missed are already left out. If they were most of a
       window, what remains is too small a slice of it to judge from. */
    $mb = isset( $before['missed_days'] ) ? count( $before['missed_days'] ) : (int) ( $before['missed'] ?? 0 );
    $ma = isset( $after['missed_days'] )  ? count( $after['missed_days'] )  : (int) ( $after['missed'] ?? 0 );
    if ( $w['actual'] > 0 && ( $mb * 2 > $w['actual'] || $ma * 2 > $w['actual'] ) ) {
        $side = $ma * 2 > $w['actual'] ? 'after' : 'before';
        return [ 'thin', 'Not enough data', 'muted',
            sprintf( 'Most of the %s window (%d of %d days) has no visit data, so there are too few clean days to judge.',
                $side, $side === 'after' ? $ma : $mb, $w['actual'] ),
            $plain ];
    }

    $thin = $before['views'] < CFTG_CH_MIN_VISITS || $after['views'] < CFTG_CH_MIN_VISITS
         || $before['submitted'] < CFTG_CH_MIN_SUBS || $after['submitted'] < CFTG_CH_MIN_SUBS;
    if ( $thin ) {
        return [ 'thin', 'Not enough data', 'muted',
            sprintf( 'Needs at least %d visits and %d submissions in both windows.', CFTG_CH_MIN_VISITS, CFTG_CH_MIN_SUBS ),
            $plain ];
    }
    if ( $d === null ) {
        return [ 'thin', 'Not enough data', 'muted', 'No conversions before the change to compare against.', $plain ];
    }

    /* Visits halved while submissions held, so the rate "doubled": that is a
       traffic story, and the form cannot be judged from it. */
    if ( $dv !== null && abs( $dv ) >= CFTG_CH_TRAFFIC_SHIFT * 100
         && ( $ds === null || abs( $ds ) < CFTG_CH_SUBS_STEADY * 100 ) ) {
        return [ 'traffic', 'Traffic changed, not the form', 'muted',
            sprintf( 'Visits %+.1f%% while submissions only moved %+.1f%%.', $dv, $ds ?? 0 ),
            sprintf( 'Visits moved a lot while leads barely did, so any change in the rate comes from traffic, not from the form. %s', $plain ) ];
    }

    $line = sprintf( '%s %s%% → %s%% (%+.1f points).', $rate, number_format( $rb, 1 ), number_format( $ra, 1 ), $pts );
    if ( abs( $d ) < CFTG_CH_NOISE * 100 ) {
        return [ 'flat', 'No clear change', 'flat', $line . ' Too small to call — inside normal week-to-week movement.', $plain ];
    }
    return $d > 0
        ? [ 'up',   'Improved', 'good', $line, $plain ]
        : [ 'down', 'Declined', 'bad',  $line, $plain ];
}

/** Everything the compare view needs for one change. */
function cftg_ch_compare( array $change, int $win, string $form = '', string $page = '' ): array {
    $w = cftg_ch_windows( (string) $change['date'], $win );
    /* Days the tracker missed are left out of each window, so a rate never
       divides complete leads by incomplete visits. */
    $gap_b  = cftg_an_gap_days( $w['before'][0], $w['before'][1], $form, $page );
    $gap_a  = cftg_an_gap_days( $w['after'][0],  $w['after'][1],  $form, $page );
    $before = cftg_an_metrics( $w['before'][0], $w['before'][1], $form, $page, $gap_b );
    $after  = cftg_an_metrics( $w['after'][0],  $w['after'][1],  $form, $page, $gap_a );
    $before['missed_days'] = $gap_b;
    $after['missed_days']  = $gap_a;

    /* Another change inside either window muddies the result — say so. */
    $overlap = [];
    foreach ( cftg_ch_list() as $other ) {
        if ( $other['id'] === (string) $change['id'] ) continue;
        $d = substr( $other['date'], 0, 10 );
        if ( ( $d >= $w['before'][0] && $d <= $w['before'][1] ) || ( $d >= $w['after'][0] && $d <= $w['after'][1] ) ) {
            $overlap[] = $other;
        }
    }
    return [
        'change'  => $change,
        'form'    => $form,
        'windows' => $w,
        'before'  => $before,
        'after'   => $after,
        'verdict' => cftg_ch_verdict( $before, $after, $w ),
        'overlap' => $overlap,
    ];
}

/** The 14-day verdict shown as each row's impact badge. */
function cftg_ch_impact( array $change, string $form = '', string $page = '' ): array {
    $w = cftg_ch_windows( (string) $change['date'], CFTG_CH_DEFAULT_WIN );
    if ( $w['actual'] < 3 ) return [ 'early', 'Too early', 'muted', 'Less than 3 days since the change.' ];

    /* Read the whole span once and sum the two windows from it. */
    $series = cftg_an_day_series( $w['before'][0], $w['after'][1], $form, $page );
    return cftg_ch_verdict(
        cftg_an_sum_days( $series, $w['before'][0], $w['before'][1] ),
        cftg_an_sum_days( $series, $w['after'][0],  $w['after'][1] ),
        $w
    );
}

/* ── Add / edit / delete, from the Funnel screen ── */
add_action( 'admin_post_cftg_ch_save',   'cftg_ch_handle_save' );
add_action( 'admin_post_cftg_ch_delete', 'cftg_ch_handle_delete' );

/** The screen's own query args, carried through a save or delete. */
function cftg_ch_keep_keys(): array {
    return [ 'range', 'start', 'end', 'form_filter', 'page_filter' ];
}

function cftg_ch_back_url( string $notice = '' ): string {
    $url = admin_url( 'admin.php?page=cftg-funnel' );
    foreach ( cftg_ch_keep_keys() as $k ) {
        if ( ! empty( $_POST[ 'keep_' . $k ] ) ) $url = add_query_arg( $k, rawurlencode( sanitize_text_field( wp_unslash( $_POST[ 'keep_' . $k ] ) ) ), $url );
    }
    if ( $notice !== '' ) $url = add_query_arg( 'cftg_ch_msg', $notice, $url );
    return $url . '#cftg-change-history';
}

function cftg_ch_handle_save(): void {
    if ( ! current_user_can( 'manage_options' ) ) wp_die( 'Unauthorized' );
    check_admin_referer( 'cftg_ch_save' );
    if ( ! cftg_ch_available() ) {
        wp_safe_redirect( cftg_ch_back_url( 'nobridge' ) );
        exit;
    }

    $form = sanitize_key( $_POST['form'] ?? '' );
    if ( ! in_array( $form, cftg_an_form_keys(), true ) ) $form = '';
    $type = sanitize_key( $_POST['type'] ?? 'form' );
    if ( ! in_array( $type, [ 'form', 'landing', 'website' ], true ) ) $type = 'form';

    $pages = array_values( array_filter( array_map( 'trim', explode( "\n", sanitize_textarea_field( wp_unslash( $_POST['pages'] ?? '' ) ) ) ) ) );
    $entry = [
        'date'    => str_replace( 'T', ' ', sanitize_text_field( wp_unslash( $_POST['date'] ?? '' ) ) ),
        'form'    => $form,
        'type'    => $type,
        'title'   => sanitize_text_field( wp_unslash( $_POST['title'] ?? '' ) ),
        'before'  => sanitize_textarea_field( wp_unslash( $_POST['before'] ?? '' ) ),
        'after'   => sanitize_textarea_field( wp_unslash( $_POST['after'] ?? '' ) ),
        'details' => sanitize_textarea_field( wp_unslash( $_POST['details'] ?? '' ) ),
        'pages'   => $pages,
        'source'  => 'manual',
    ];
    $id = sanitize_text_field( wp_unslash( $_POST['id'] ?? '' ) );
    if ( $id !== '' ) $entry['id'] = $id;          /* same id = edit in place */

    /* The bridge treats the same title on the same day for the same form as
       the change already logged, and keeps the first one. Say so rather than
       reporting an add that did not happen. */
    try {
        $existing = wp_list_pluck( cftg_ch_list(), 'id' );
        $res      = cb_log_change( $entry );

        if ( is_wp_error( $res ) )                                $msg = 'error';
        elseif ( $id !== '' )                                     $msg = 'updated';
        elseif ( in_array( $res['id'] ?? '', $existing, true ) )  $msg = 'duplicate';
        else                                                      $msg = 'added';
    } catch ( \Throwable $e ) {
        $msg = 'error';
    }

    wp_safe_redirect( cftg_ch_back_url( $msg ) );
    exit;
}

function cftg_ch_handle_delete(): void {
    if ( ! current_user_can( 'manage_options' ) ) wp_die( 'Unauthorized' );
    check_admin_referer( 'cftg_ch_delete' );
    try {
        if ( cftg_ch_available() ) cb_delete_change( sanitize_text_field( wp_unslash( $_POST['id'] ?? '' ) ) );
    } catch ( \Throwable $e ) { /* fall through to the redirect */ }
    wp_safe_redirect( cftg_ch_back_url( 'deleted' ) );
    exit;
}

/* ═══════════════════════════════════════════════════════════════
   RENDERING
   Badges carry a word as well as a colour, rows expand with <details> so
   they work from the keyboard, and every control has a real label.
   ═══════════════════════════════════════════════════════════════ */

function cftg_ch_badge( array $v ): string {
    return sprintf(
        '<span class="cftg-ch-badge tone-%s" title="%s">%s</span>',
        esc_attr( $v[2] ), esc_attr( $v[3] ?? '' ), esc_html( $v[1] )
    );
}

/** One number, before vs after, with the direction spelled out. */
function cftg_ch_stat( string $label, $before, $after, bool $is_pct = false, bool $hero = false ): string {
    /* A rate moves in points (23% → 26% is +3 points), a count in percent. */
    $d   = $is_pct ? round( (float) $after - (float) $before, 1 ) : cftg_ch_delta( (float) $before, (float) $after );
    $fmt = fn( $n ) => $is_pct ? number_format( (float) $n, 1 ) . '%' : number_format( (int) $n );
    if ( $d === null )      { $arrow = '–'; $tone = 'flat'; $word = 'no baseline'; }
    elseif ( $d > 0 )       { $arrow = '▲'; $tone = 'good'; $word = 'up';   }
    elseif ( $d < 0 )       { $arrow = '▼'; $tone = 'bad';  $word = 'down'; }
    else                    { $arrow = '–'; $tone = 'flat'; $word = 'unchanged'; }

    $unit = $is_pct ? sprintf( '%+.1f points', (float) $d ) : sprintf( '%+.1f%% %s', (float) $d, $word );
    return '<div class="cftg-ch-stat' . ( $hero ? ' hero' : '' ) . '">'
        . '<div class="lbl">' . esc_html( $label ) . '</div>'
        . '<div class="nums"><span class="b">' . esc_html( $fmt( $before ) ) . '</span>'
        . '<span class="arrow" aria-hidden="true">→</span>'
        . '<span class="a">' . esc_html( $fmt( $after ) ) . '</span></div>'
        . '<div class="delta tone-' . esc_attr( $tone ) . '">'
        . '<span aria-hidden="true">' . $arrow . '</span> '
        . esc_html( $d === null ? 'no baseline' : $unit )
        . '</div></div>';
}

/** The compare panel: verdict and headline numbers, before vs after. */
function cftg_ch_render_compare( array $cmp, string $base_url ): void {
    $c = $cmp['change']; $w = $cmp['windows']; $b = $cmp['before']; $a = $cmp['after']; $v = $cmp['verdict'];
    $off = remove_query_arg( [ 'cmp', 'win' ], $base_url );
    ?>
    <div class="cftg-card cftg-ch-compare">
        <div class="cftg-ch-cmp-head">
            <div>
                <div class="cftg-ch-cmp-title">Before / after — <?php echo esc_html( $c['title'] ); ?></div>
                <div class="cftg-ch-cmp-sub">
                    <?php echo esc_html( cftg_an_form_label( $cmp['form'] ) ); ?> ·
                    Changed <?php echo esc_html( mysql2date( 'j M Y', $c['date'] ) ); ?>.
                    <?php echo esc_html( $w['actual'] ); ?> days before (<?php echo esc_html( $w['before'][0] ); ?> → <?php echo esc_html( $w['before'][1] ); ?>)
                    vs <?php echo esc_html( $w['actual'] ); ?> days after (<?php echo esc_html( $w['after'][0] ); ?> → <?php echo esc_html( $w['after'][1] ); ?>).
                    <?php if ( $w['partial'] ): ?>
                        <strong><?php echo esc_html( $w['actual'] ); ?> days after so far</strong> — the window shrinks on both sides to stay fair.
                    <?php endif; ?>
                </div>
            </div>
            <div class="cftg-ch-cmp-actions">
                <span class="cftg-ch-winpick" role="group" aria-label="Comparison window">
                    <?php foreach ( CFTG_CH_WINDOWS as $n ):
                        $url = add_query_arg( [ 'cmp' => $c['id'], 'win' => $n ], $base_url ); ?>
                        <a href="<?php echo esc_url( $url ); ?>#cftg-change-history" class="<?php echo $w['win'] === $n ? 'active' : ''; ?>"
                           <?php echo $w['win'] === $n ? 'aria-current="true"' : ''; ?>><?php echo (int) $n; ?>d</a>
                    <?php endforeach; ?>
                </span>
                <a class="button" href="<?php echo esc_url( $off ); ?>#cftg-change-history">Exit compare</a>
            </div>
        </div>

        <div class="cftg-ch-verdict tone-<?php echo esc_attr( $v[2] ); ?>">
            <strong><?php echo esc_html( $v[1] ); ?></strong>
            <span><?php echo esc_html( $v[3] ); ?></span>
        </div>
        <?php if ( ! empty( $v[4] ) ): ?>
            <p class="cftg-ch-plain"><?php echo esc_html( $v[4] ); ?></p>
        <?php endif; ?>

        <?php
        $mb = $b['missed_days'] ?? []; $ma = $a['missed_days'] ?? [];
        if ( $mb || $ma ):
            $bits = [];
            if ( $mb ) $bits[] = count( $mb ) . ' from the before window (' . cftg_an_gap_label( $mb ) . ')';
            if ( $ma ) $bits[] = count( $ma ) . ' from the after window (' . cftg_an_gap_label( $ma ) . ')';
        ?>
            <div class="cftg-ch-warn"><strong>Some days are left out.</strong>
                Visits weren't recorded on <?php echo esc_html( implode( ' and ', $bits ) ); ?>, so those days aren't counted —
                otherwise their leads would be divided by visits that don't exist and the rates would come out too high.</div>
        <?php endif; ?>

        <?php if ( $cmp['overlap'] ) : ?>
            <div class="cftg-ch-warn">
                <strong>Another change happened in this window:</strong>
                <?php echo esc_html( implode( '; ', array_map( fn( $o ) => $o['title'] . ' (' . mysql2date( 'j M', $o['date'] ) . ')', $cmp['overlap'] ) ) ); ?>
            </div>
        <?php endif; ?>

        <div class="cftg-ch-stats">
            <?php
            /* The highlighted rate is the one the verdict was judged on. */
            if ( cftg_ch_by_start( $b, $a ) ) {
                echo cftg_ch_stat( 'Conversion · started → lead', $b['conv_start'], $a['conv_start'], true, true ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped inside
                echo cftg_ch_stat( 'Visit → lead', $b['conv'], $a['conv'], true );
            } else {
                echo cftg_ch_stat( 'Conversion · visit → lead', $b['conv'], $a['conv'], true, true ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped inside
                echo cftg_ch_stat( 'Started → lead (partial start data)', $b['conv_start'], $a['conv_start'], true );
            }
            echo cftg_ch_stat( 'Visitors', $b['views'], $a['views'] );
            echo cftg_ch_stat( 'Started the form', $b['starts'], $a['starts'] );
            echo cftg_ch_stat( 'Leads', $b['submitted'], $a['submitted'] );
            ?>
        </div>

        <p class="cftg-ch-caveat">
            Compares the same number of days before and after. Ad spend, seasonality and other changes
            can also move the numbers, so treat it as a signal, not proof.
        </p>
    </div>
    <?php
}

/** One form's funnel, before vs after, as a table. */
function cftg_ch_render_funnel_table( array $mb, array $ma, string $form ): void {
    $with_starts = cftg_ch_by_start( $mb, $ma );
    [ $rows_b ] = cftg_an_funnel_rows( $mb, $form, $with_starts );
    [ $rows_a ] = cftg_an_funnel_rows( $ma, $form, $with_starts );
    ?>
    <table class="cftg-ch-funnel">
        <caption class="screen-reader-text">Each step's conversion before and after the change</caption>
        <thead>
            <tr>
                <th scope="col">Step</th>
                <th scope="col">Before<span class="sub">people · % carried on</span></th>
                <th scope="col">After<span class="sub">people · % carried on</span></th>
                <th scope="col">Change<span class="sub">in % carried on</span></th>
            </tr>
        </thead>
        <tbody>
        <?php foreach ( $rows_b as $i => $row ):
            $rb = $row; $ra = $rows_a[ $i ] ?? [ 'cnt' => 0, 'of_prev' => 0 ];
            if ( $i === 0 ) {
                $dv   = cftg_ch_delta( (float) $rb['cnt'], (float) $ra['cnt'] );
                $cell = $dv === null ? '—' : sprintf( '%+.1f%% visitors', $dv );
                $tone = 'flat';
            } else {
                $pt   = (int) $ra['of_prev'] - (int) $rb['of_prev'];
                $cell = sprintf( '%+d points', $pt );
                $tone = abs( $pt ) < 3 ? 'flat' : ( $pt > 0 ? 'good' : 'bad' );
            }
        ?>
            <tr>
                <th scope="row"><?php echo esc_html( $row['lbl'] ); ?></th>
                <td><?php echo number_format( (int) $rb['cnt'] ); ?><?php echo $i ? ' · <b>' . (int) $rb['of_prev'] . '%</b>' : ''; ?></td>
                <td><?php echo number_format( (int) $ra['cnt'] ); ?><?php echo $i ? ' · <b>' . (int) $ra['of_prev'] . '%</b>' : ''; ?></td>
                <td class="tone-<?php echo esc_attr( $tone ); ?>"><?php echo esc_html( $cell ); ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <?php
}

/** The history list, with add / edit / delete. */
function cftg_ch_render_section( array $keep, string $form_filter, string $page_filter, string $base_url, string $cmp_id = '' ): void {
    ?>
    <div class="cftg-card" id="cftg-change-history">
        <div class="cftg-ch-head">
            <div>
                <div style="font-size:15px;font-weight:700;color:#1d2327;">Change History</div>
                <div style="font-size:11.5px;color:#9ca3af;">What changed on the site, and what it did to the numbers. Shared with the dashboard and with Claude.</div>
                <details class="cftg-ch-help">
                    <summary>What the tags mean, and how this list fills itself</summary>
                    <div>
                        <p><b>The coloured tag</b> on each change compares conversion — people who started the form and sent it — in the 14 days before that change against the 14 days after it. The change day itself isn't counted. A change logged against one form is judged on that form; a site-wide change on all four forms together (or on the form picked above). Windows from before Nov 2026 have no start data, so those are judged on visit → lead instead.</p>
                        <ul>
                            <li><span class="cftg-ch-badge tone-good">Improved</span> conversion rose by more than a tenth (e.g. 30% → 34%)</li>
                            <li><span class="cftg-ch-badge tone-bad">Declined</span> conversion fell by more than a tenth</li>
                            <li><span class="cftg-ch-badge tone-flat">No clear change</span> it moved less than that — normal week-to-week noise</li>
                            <li><span class="cftg-ch-badge tone-muted">Traffic changed, not the form</span> visits jumped or dropped while leads held steady, so the form can't be judged</li>
                            <li><span class="cftg-ch-badge tone-muted">Not enough data</span> fewer than 30 visits or 5 leads on one side</li>
                            <li><span class="cftg-ch-badge tone-muted">Too early</span> less than 3 days since the change</li>
                            <li><span class="cftg-ch-badge tone-muted">Cannot compare</span> visits weren't recorded in one of the windows</li>
                        </ul>
                        <p>Hover a tag for the exact numbers. Press <b>Compare before / after</b> on any change for the full breakdown, and to try 7, 30 or 90 days instead of 14.</p>
                        <p><b>It fills itself.</b> Saving this plugin's settings — the form design text or a GoHighLevel field — logs the change automatically, and every change Claude makes to the site is logged too. Use <b>Add a change</b> for anything done elsewhere: an ad campaign starting, a price change, a page someone edited by hand.</p>
                    </div>
                </details>
            </div>
            <?php if ( cftg_ch_available() ): ?>
                <button type="button" class="button button-primary cftg-ch-toggle-add" aria-expanded="false" aria-controls="cftg-ch-add-form">Add a change</button>
            <?php endif; ?>
        </div>

        <?php if ( ! cftg_ch_available() ): ?>
            <div class="cftg-ch-warn" style="margin-top:12px">Change history needs Claude Bridge 1.12.5</div>
        </div>
            <?php return; ?>
        <?php endif; ?>

        <?php
        $msg  = sanitize_key( $_GET['cftg_ch_msg'] ?? '' );
        $msgs = [ 'added' => 'Change added.', 'updated' => 'Change updated.', 'deleted' => 'Change deleted.',
                  'duplicate' => 'That change was already logged for the same day, so nothing was added. Edit the existing entry instead.',
                  'error' => 'That change could not be saved — check the date and title.',
                  'nobridge' => 'Change history needs Claude Bridge 1.12.5' ];
        $tone = in_array( $msg, [ 'error', 'nobridge' ], true ) ? 'error' : ( $msg === 'duplicate' ? 'warning' : 'success' );
        if ( isset( $msgs[ $msg ] ) ) : ?>
            <div class="notice notice-<?php echo esc_attr( $tone ); ?> inline" style="margin:12px 0 0"><p><?php echo esc_html( $msgs[ $msg ] ); ?></p></div>
        <?php endif; ?>

        <?php cftg_ch_render_form( 'cftg-ch-add-form', [], $keep, $form_filter ); ?>

        <?php
        /* With a form picked, that form's changes plus the site-wide ones. */
        $changes = cftg_ch_list( $form_filter !== '' ? [ 'form' => $form_filter ] : [] );
        if ( ! $changes ) : ?>
            <p style="font-size:13px;color:#6b7280;margin:14px 0 0">
                Nothing logged yet. Add a change here, and anything Claude changes on the site appears automatically.
            </p>
        <?php else: ?>
        <div class="cftg-ch-list">
            <?php foreach ( $changes as $c ):
                $scope   = cftg_ch_scope( $c, $form_filter );
                try {
                    $impact = cftg_ch_impact( $c, $scope, $page_filter );
                } catch ( \Throwable $e ) {
                    $impact = [ 'nodata', 'Cannot compare', 'muted', 'The numbers for this change could not be read.' ];
                }
                $cmp_url = add_query_arg( [ 'cmp' => $c['id'], 'win' => CFTG_CH_DEFAULT_WIN ], $base_url );
                $is_cmp  = $cmp_id === $c['id'];
                $where   = $c['form'] !== '' ? cftg_an_form_label( $c['form'] ) : ( $c['pages'] ? implode( ', ', $c['pages'] ) : 'Whole site' );
            ?>
            <details class="cftg-ch-row <?php echo $is_cmp ? 'is-comparing' : ''; ?>" <?php echo $is_cmp ? 'open' : ''; ?>>
                <summary>
                    <span class="date"><?php echo esc_html( mysql2date( 'j M Y', $c['date'] ) ); ?></span>
                    <span class="title"><?php echo esc_html( $c['title'] ); ?></span>
                    <span class="where" title="<?php echo esc_attr( $where ); ?>"><?php echo esc_html( $where ); ?></span>
                    <span class="cftg-ch-badge type"><?php echo esc_html( cftg_ch_type_label( $c['type'] ) ); ?></span>
                    <?php echo cftg_ch_badge( $impact ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped inside ?>
                </summary>
                <div class="cftg-ch-body">
                    <?php if ( $c['before'] !== '' || $c['after'] !== '' ): ?>
                    <div class="cftg-ch-ba">
                        <div><span class="k">Before</span><p><?php echo esc_html( $c['before'] !== '' ? $c['before'] : '—' ); ?></p></div>
                        <div><span class="k">After</span><p><?php echo esc_html( $c['after'] !== '' ? $c['after'] : '—' ); ?></p></div>
                    </div>
                    <?php endif; ?>
                    <?php if ( $c['details'] !== '' ): ?><p class="cftg-ch-det"><?php echo esc_html( $c['details'] ); ?></p><?php endif; ?>
                    <p class="cftg-ch-meta">
                        <?php echo $c['pages'] ? 'Pages: ' . esc_html( implode( ', ', $c['pages'] ) ) . ' · ' : ''; ?>
                        Source: <?php echo esc_html( $c['source'] ?: '—' ); ?><?php echo $c['added_by'] ? ' · by ' . esc_html( $c['added_by'] ) : ''; ?>
                    </p>
                    <div class="cftg-ch-rowactions">
                        <a class="button button-secondary" href="<?php echo esc_url( $cmp_url ); ?>#cftg-change-history">Compare before / after</a>
                        <button type="button" class="button cftg-ch-toggle-edit" aria-expanded="false" aria-controls="cftg-ch-edit-<?php echo esc_attr( $c['id'] ); ?>">Edit</button>
                        <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="return confirm('Delete this change from the history?')">
                            <?php wp_nonce_field( 'cftg_ch_delete' ); ?>
                            <input type="hidden" name="action" value="cftg_ch_delete">
                            <input type="hidden" name="id" value="<?php echo esc_attr( $c['id'] ); ?>">
                            <?php cftg_ch_keep_fields( $keep ); ?>
                            <button class="button-link delete">Delete</button>
                        </form>
                    </div>
                    <?php cftg_ch_render_form( 'cftg-ch-edit-' . $c['id'], $c, $keep, $form_filter ); ?>
                </div>
            </details>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </div>
    <?php
}

/** Hidden fields that bring the screen back to the same range and filters. */
function cftg_ch_keep_fields( array $keep ): void {
    foreach ( cftg_ch_keep_keys() as $k ) {
        if ( ( $keep[ $k ] ?? '' ) === '' ) continue;
        echo '<input type="hidden" name="keep_' . esc_attr( $k ) . '" value="' . esc_attr( $keep[ $k ] ) . '">';
    }
}

/** Add / edit form. Empty $c = add. */
function cftg_ch_render_form( string $id, array $c, array $keep, string $form_filter = '' ): void {
    $is_edit = ! empty( $c['id'] );
    $forms   = [ '' => 'Whole site / a page' ];
    foreach ( cftg_funnel_meta() as $k => $m ) $forms[ $k ] = $m['label'] . ' form';
    $form_val = $is_edit ? ( $c['form'] ?? '' ) : $form_filter;
    ?>
    <form class="cftg-ch-form" id="<?php echo esc_attr( $id ); ?>" hidden method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
        <?php wp_nonce_field( 'cftg_ch_save' ); ?>
        <input type="hidden" name="action" value="cftg_ch_save">
        <?php if ( $is_edit ): ?><input type="hidden" name="id" value="<?php echo esc_attr( $c['id'] ); ?>"><?php endif; ?>
        <?php cftg_ch_keep_fields( $keep ); ?>

        <div class="grid">
            <p><label for="<?php echo esc_attr( $id ); ?>-date">Date and time</label>
               <input type="datetime-local" id="<?php echo esc_attr( $id ); ?>-date" name="date" required
                      value="<?php echo esc_attr( $is_edit ? str_replace( ' ', 'T', substr( $c['date'], 0, 16 ) ) : current_time( 'Y-m-d\TH:i' ) ); ?>"></p>
            <p><label for="<?php echo esc_attr( $id ); ?>-type">Type</label>
               <select id="<?php echo esc_attr( $id ); ?>-type" name="type">
                   <?php foreach ( [ 'form' => 'Form', 'landing' => 'Landing page', 'website' => 'Website' ] as $k => $l ): ?>
                       <option value="<?php echo esc_attr( $k ); ?>" <?php selected( $c['type'] ?? 'form', $k ); ?>><?php echo esc_html( $l ); ?></option>
                   <?php endforeach; ?>
               </select></p>
            <p><label for="<?php echo esc_attr( $id ); ?>-form">Which form</label>
               <select id="<?php echo esc_attr( $id ); ?>-form" name="form">
                   <?php foreach ( $forms as $k => $l ): ?>
                       <option value="<?php echo esc_attr( $k ); ?>" <?php selected( $form_val, $k ); ?>><?php echo esc_html( $l ); ?></option>
                   <?php endforeach; ?>
               </select></p>
        </div>
        <p><label for="<?php echo esc_attr( $id ); ?>-title">Title</label>
           <input type="text" id="<?php echo esc_attr( $id ); ?>-title" name="title" required maxlength="200"
                  placeholder="Shortened the vehicle quote form to 4 steps" value="<?php echo esc_attr( $c['title'] ?? '' ); ?>"></p>
        <div class="grid two">
            <p><label for="<?php echo esc_attr( $id ); ?>-before">Before</label>
               <textarea id="<?php echo esc_attr( $id ); ?>-before" name="before" rows="2" placeholder="What it was"><?php echo esc_textarea( $c['before'] ?? '' ); ?></textarea></p>
            <p><label for="<?php echo esc_attr( $id ); ?>-after">After</label>
               <textarea id="<?php echo esc_attr( $id ); ?>-after" name="after" rows="2" placeholder="What it is now"><?php echo esc_textarea( $c['after'] ?? '' ); ?></textarea></p>
        </div>
        <p><label for="<?php echo esc_attr( $id ); ?>-details">Details</label>
           <textarea id="<?php echo esc_attr( $id ); ?>-details" name="details" rows="2" placeholder="Why, and anything else worth knowing"><?php echo esc_textarea( $c['details'] ?? '' ); ?></textarea></p>
        <p><label for="<?php echo esc_attr( $id ); ?>-pages">Pages <span class="hint">one path per line, e.g. /scrap-car-removal/</span></label>
           <textarea id="<?php echo esc_attr( $id ); ?>-pages" name="pages" rows="2"><?php echo esc_textarea( implode( "\n", (array) ( $c['pages'] ?? [] ) ) ); ?></textarea></p>
        <p class="submit">
            <button class="button button-primary"><?php echo $is_edit ? 'Save change' : 'Add change'; ?></button>
            <button type="button" class="button cftg-ch-cancel">Cancel</button>
        </p>
    </form>
    <?php
}

/* ── Settings changes log themselves ──────────────────────────
   Every setting a visitor can see, or that changes how a lead reaches
   GoHighLevel, named the way the Settings screen names it. 'secret' fields
   are recorded as changed without their values: an API key must never end up
   in a shared history that the dashboard also reads. */
function cftg_ch_settings_fields(): array {
    $f = [
        'cftg_ghl_api_key'              => [ 'GoHighLevel API key',              'secret',  '' ],
        'cftg_ghl_location_id'          => [ 'GoHighLevel location ID',          'secret',  '' ],
        'cftg_cf_dispose_types'         => [ 'Dispose Types field',              'mapping', 'bin_estimate' ],
        'cftg_cf_delivery_date'         => [ 'Delivery Date field',              'mapping', 'bin_estimate' ],
        'cftg_cf_bin_duration'          => [ 'Bin Duration field',               'mapping', 'bin_estimate' ],
        'cftg_cf_bin_size'              => [ 'Bin Size field',                   'mapping', 'bin_estimate' ],
        'cftg_cf_bin_delivery_postal'   => [ 'Bin Delivery Postal field',        'mapping', 'bin_estimate' ],
        'cftg_cf_scrap_types'           => [ 'Scrap Types field',                'mapping', 'scrap_metal' ],
        'cftg_cf_load_size'             => [ 'Load Size field',                  'mapping', 'scrap_metal' ],
        'cftg_cf_exact_weight'          => [ 'Exact Weight field',               'mapping', 'scrap_metal' ],
        'cftg_cf_scrap_postal'          => [ 'Scrap Postal field',               'mapping', 'scrap_metal' ],
        'cftg_cf_vehicle_year'          => [ 'Vehicle Year field',               'mapping', 'vehicle_quote' ],
        'cftg_cf_vehicle_make'          => [ 'Vehicle Make field',               'mapping', 'vehicle_quote' ],
        'cftg_cf_vehicle_model'         => [ 'Vehicle Model field',              'mapping', 'vehicle_quote' ],
        'cftg_cf_engine_running'        => [ 'Engine Running field',             'mapping', 'vehicle_quote' ],
        'cftg_cf_parts_missing'         => [ 'Parts Missing field',              'mapping', 'vehicle_quote' ],
        'cftg_cf_missing_parts_notes'   => [ 'Missing Parts Notes field',        'mapping', 'vehicle_quote' ],
        'cftg_cf_vehicle_pickup_postal' => [ 'Vehicle Pick-up Postal field',     'mapping', 'vehicle_quote' ],
        'cftg_cf_vehicle_trim'          => [ 'Vehicle Trim field',               'mapping', 'vehicle_quote_v2' ],
        'cftg_cf_catalytic_converter'   => [ 'Catalytic Converter field',        'mapping', 'vehicle_quote_v2' ],
        'cftg_cf_battery'               => [ 'Battery field',                    'mapping', 'vehicle_quote_v2' ],
        'cftg_cf_vehicle_mileage'       => [ 'Vehicle Mileage field',            'mapping', 'vehicle_quote_v2' ],
        'cftg_cf_rim_type'              => [ 'Rim Type field',                   'mapping', 'vehicle_quote_v2' ],
        'cftg_cf_pickup_or_dropoff'     => [ 'Pick-up or Drop-off field',        'mapping', 'vehicle_quote_v2' ],
        'cftg_cf_utmcampaign_custom'    => [ 'UTM campaign field',               'mapping', '' ],
        'cftg_cf_utmmedium_custom'      => [ 'UTM medium field',                 'mapping', '' ],
        'cftg_cf_utmcontent_custom'     => [ 'UTM content field',                'mapping', '' ],
        'cftg_cf_utmkeyword_custom'     => [ 'UTM keyword field',                'mapping', '' ],
        'cftg_cf_utmterm_custom'        => [ 'UTM term field',                   'mapping', '' ],
        'cftg_cf_gclid_custom'          => [ 'GCLID field',                      'mapping', '' ],
        'cftg_cf_source_cft'            => [ 'Source field',                     'mapping', '' ],
    ];

    /* Form design: what visitors see beside each form. The vehicle design is
       shared by both vehicle forms. */
    $design_labels = [
        'bg_image' => 'background image', 'overlay_color_l' => 'overlay colour (left)', 'overlay_color_r' => 'overlay colour (right)',
        'overlay_opacity' => 'overlay opacity', 'accent_color' => 'accent colour', 'badge' => 'badge text', 'title' => 'title',
        'title_accent' => 'title accent', 'desc' => 'description', 'feat_1' => 'feature 1', 'feat_2' => 'feature 2',
        'feat_3' => 'feature 3', 'feat_4' => 'feature 4', 'phone' => 'phone number', 'hours' => 'opening hours',
        'scrap_price_list_url' => 'scrap price list link',
    ];
    foreach ( [ 'vehicle_quote' => 'Vehicle Quote', 'scrap_metal' => 'Scrap Metal', 'bin_estimate' => 'Bin Estimate' ] as $ft => $label ) {
        foreach ( $design_labels as $k => $l ) {
            $f[ "cftg_design_{$ft}.{$k}" ] = [ $label . ' design: ' . $l, 'design', $ft ];
        }
    }
    return $f;
}

/**
 * Every logged setting's current value, flattened ("option.key" for design
 * arrays). Design values are read with their defaults filled in — what
 * visitors actually see — so saving the defaults for the first time is not
 * logged as a change.
 */
function cftg_ch_settings_snapshot(): array {
    $out    = [];
    $design = [];
    foreach ( array_keys( cftg_ch_settings_fields() ) as $key ) {
        if ( strpos( $key, '.' ) !== false ) {
            [ $opt, $sub ] = explode( '.', $key, 2 );
            $ft = substr( $opt, strlen( 'cftg_design_' ) );
            if ( ! isset( $design[ $ft ] ) ) $design[ $ft ] = function_exists( 'cftg_get_design' ) ? (array) cftg_get_design( $ft ) : [];
            $out[ $key ] = isset( $design[ $ft ][ $sub ] ) ? (string) $design[ $ft ][ $sub ] : '';
        } else {
            $out[ $key ] = (string) get_option( $key, '' );
        }
    }
    return $out;
}

/**
 * Compare the settings before and after a save and log what moved.
 *
 * One entry per field, except when several change at once — pasting a set of
 * field IDs would otherwise bury the history under near-identical rows, so
 * that becomes a single entry naming them. Returns how many entries were
 * written. Never allowed to break a save.
 */
function cftg_ch_log_settings_diff( array $before, array $after ): int {
    if ( ! function_exists( 'cb_log_change' ) ) return 0;

    try {
        $fields  = cftg_ch_settings_fields();
        $changed = [];
        foreach ( $fields as $opt => [ $label, $kind, $form ] ) {
            $was = trim( (string) ( $before[ $opt ] ?? '' ) );
            $now = trim( (string) ( $after[ $opt ]  ?? '' ) );
            if ( $was === $now ) continue;
            $changed[] = [ 'label' => $label, 'kind' => $kind, 'form' => $form, 'was' => $was, 'now' => $now ];
        }
        if ( ! $changed ) return 0;

        $show = function ( array $c, string $which ): string {
            $v = $c[ $which ];
            if ( $c['kind'] === 'secret' ) return $v === '' ? 'not set' : 'set (value not stored here)';
            return $v === '' ? 'not set' : $v;
        };
        $note = function ( array $c ): string {
            $d = 'Saved in WordPress admin (CFT Group Forms settings).';
            if ( $c['kind'] === 'design' && $c['form'] === 'vehicle_quote' ) $d .= ' The vehicle design is shared by both vehicle quote forms.';
            return $d;
        };

        if ( count( $changed ) > 3 ) {
            $forms = array_unique( wp_list_pluck( $changed, 'form' ) );
            cb_log_change( [
                'date'    => current_time( 'Y-m-d H:i' ),
                'form'    => count( $forms ) === 1 ? (string) reset( $forms ) : '',
                'type'    => 'form',
                'title'   => sprintf( 'Form settings: %d fields changed', count( $changed ) ),
                'before'  => '',
                'after'   => implode( ', ', wp_list_pluck( $changed, 'label' ) ),
                'details' => 'Saved in WordPress admin (CFT Group Forms settings). Values are not listed for a bulk edit.',
                'source'  => 'auto',
            ] );
            return 1;
        }
        foreach ( $changed as $c ) {
            cb_log_change( [
                'date'    => current_time( 'Y-m-d H:i' ),
                'form'    => $c['form'],
                'type'    => 'form',
                'title'   => 'Form settings: ' . $c['label'] . ' changed',
                'before'  => $show( $c, 'was' ),
                'after'   => $show( $c, 'now' ),
                'details' => $note( $c ),
                'source'  => 'auto',
            ] );
        }
        return count( $changed );
    } catch ( \Throwable $e ) {
        return 0;   /* the history must never break a save */
    }
}
