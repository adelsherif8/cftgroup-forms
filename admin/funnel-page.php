<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/* ── Form meta ── */
function cftg_funnel_meta(): array {
    return [
        'bin_estimate'  => [ 'label' => 'Bin Estimate',  'subtitle' => 'Every visitor who reached the bin dumpster estimate form.', 'steps' => 6 ],
        'scrap_metal'   => [ 'label' => 'Scrap Metal',   'subtitle' => 'Every visitor who reached the scrap metal estimate form.', 'steps' => 4 ],
        'vehicle_quote' => [ 'label' => 'Vehicle Quote', 'subtitle' => 'Every visitor who reached the vehicle quote form.',       'steps' => 5 ],
        'vehicle_quote_v2' => [ 'label' => 'Vehicle Quote (new)', 'subtitle' => 'Every visitor who reached the new vehicle quote form (extra qualifying questions).', 'steps' => 9 ],
    ];
}

/* ── Step labels per form ── */
function cftg_funnel_step_labels(): array {
    return [
        'bin_estimate'  => [
            1 => 'What do you need to dispose?',
            2 => 'When do you need your bin?',
            3 => 'How long do you need the bin for?',
            4 => 'What size do you need?',
            5 => 'Where would you like the bin delivered?',
            6 => 'Contact details',
        ],
        'scrap_metal'   => [
            1 => 'What do you need to scrap?',
            2 => 'Load size / exact weight',
            3 => 'Postal code',
            4 => 'Contact details',
        ],
        'vehicle_quote' => [
            1 => 'Vehicle Year / Make / Model',
            2 => 'Is the engine running?',
            3 => 'Are parts missing?',
            4 => 'Postal code of pick-up location',
            5 => 'Contact details',
        ],
        'vehicle_quote_v2' => [
            1 => 'Vehicle Year / Make / Model / Trim',
            2 => 'Is the engine running?',
            3 => 'Catalytic converter?',
            4 => 'Battery?',
            5 => 'Current mileage',
            6 => 'Are there any missing parts?',
            7 => 'Steel or aluminium rims?',
            8 => 'Pick-up or drive to a yard?',
            9 => 'Contact details + vehicle address',
        ],
    ];
}

/* ═══════════════════════════════════════════════════════════════
   FUNNEL SCREEN
   Range presets + custom dates, a summary, daily submissions with the
   change history under it, each form's funnel and drop-offs, phone clicks.
   Compare mode (one logged change, equal windows either side) switches every
   section to before vs after. Each section renders inside its own guard, so
   one broken query never takes wp-admin down with it.
   ═══════════════════════════════════════════════════════════════ */

/** Run one section; on any error show a short notice instead. */
function cftg_an_section( callable $render ): void {
    ob_start();
    try {
        $render();
        echo ob_get_clean(); // phpcs:ignore WordPress.Security.EscapeOutput -- rendered markup, escaped where built
    } catch ( \Throwable $e ) {
        ob_end_clean();
        echo '<div class="cftg-card cftg-an-failed" role="note">This section could not load.</div>';
    }
}

function cftg_an_valid_date( string $d ): bool {
    return (bool) preg_match( '/^\d{4}-\d{2}-\d{2}$/', $d ) && strtotime( $d ) !== false;
}

/** Preset or custom range. Returns from, to, label, preset. */
function cftg_an_resolve_range( string $preset = '1m', string $custom_from = '', string $custom_to = '' ): array {
    $today  = current_time( 'Y-m-d' );
    $ranges = [
        'today'     => [ $today, $today, 'Today' ],
        'yesterday' => [ date( 'Y-m-d', strtotime( $today . ' -1 day' ) ), date( 'Y-m-d', strtotime( $today . ' -1 day' ) ), 'Yesterday' ],
        '1w'        => [ date( 'Y-m-d', strtotime( $today . ' -6 days' ) ),   $today, 'Last 7 days' ],
        '2w'        => [ date( 'Y-m-d', strtotime( $today . ' -13 days' ) ),  $today, 'Last 14 days' ],
        '1m'        => [ date( 'Y-m-d', strtotime( $today . ' -29 days' ) ),  $today, 'Last 30 days' ],
        '3m'        => [ date( 'Y-m-d', strtotime( $today . ' -89 days' ) ),  $today, 'Last 90 days' ],
        '1y'        => [ date( 'Y-m-d', strtotime( $today . ' -364 days' ) ), $today, 'Last 12 months' ],
    ];
    if ( $preset === 'custom' && cftg_an_valid_date( $custom_from ) && cftg_an_valid_date( $custom_to ) ) {
        if ( $custom_from > $custom_to ) [ $custom_from, $custom_to ] = [ $custom_to, $custom_from ];
        return [ 'from' => $custom_from, 'to' => $custom_to, 'label' => $custom_from . ' → ' . $custom_to, 'preset' => 'custom' ];
    }
    if ( ! isset( $ranges[ $preset ] ) ) $preset = '1m';
    $r = $ranges[ $preset ];
    return [ 'from' => $r[0], 'to' => $r[1], 'label' => $r[2], 'preset' => $preset ];
}

function cftg_render_funnel_page(): void {
    $forms = cftg_funnel_meta();

    $form_filter = sanitize_key( $_GET['form_filter'] ?? '' );
    if ( $form_filter !== '' && ! isset( $forms[ $form_filter ] ) ) $form_filter = '';
    $page_filter = esc_url_raw( wp_unslash( $_GET['page_filter'] ?? '' ) );

    /* Older links carry only start/end: those are a custom range. */
    $start  = sanitize_text_field( wp_unslash( $_GET['start'] ?? '' ) );
    $end    = sanitize_text_field( wp_unslash( $_GET['end'] ?? '' ) );
    $preset = sanitize_key( $_GET['range'] ?? ( ( $start !== '' && $end !== '' ) ? 'custom' : '1m' ) );
    $range  = cftg_an_resolve_range( $preset, $start, $end );

    /* Every link keeps the range and the filters. */
    $keep = [
        'range'       => $range['preset'],
        'start'       => $range['preset'] === 'custom' ? $range['from'] : '',
        'end'         => $range['preset'] === 'custom' ? $range['to']   : '',
        'form_filter' => $form_filter,
        'page_filter' => $page_filter,
    ];
    $base_url = admin_url( 'admin.php?page=cftg-funnel' );
    foreach ( $keep as $k => $v ) {
        if ( $v !== '' ) $base_url = add_query_arg( $k, rawurlencode( $v ), $base_url );
    }

    /* Compare mode: one logged change, equal windows either side of it. */
    $cmp_id  = sanitize_text_field( wp_unslash( $_GET['cmp'] ?? '' ) );
    $cmp_win = (int) ( $_GET['win'] ?? CFTG_CH_DEFAULT_WIN );
    if ( ! in_array( $cmp_win, CFTG_CH_WINDOWS, true ) ) $cmp_win = CFTG_CH_DEFAULT_WIN;
    $cmp = null;
    if ( $cmp_id !== '' && cftg_ch_available() ) {
        try {
            $change = cftg_ch_get( $cmp_id );
            if ( $change ) $cmp = cftg_ch_compare( $change, $cmp_win, cftg_ch_scope( $change, $form_filter ), $page_filter );
        } catch ( \Throwable $e ) {
            $cmp = null;
        }
    }
    $scope = $cmp ? $cmp['form'] : $form_filter;

    /* Forms that get their own funnel: the one in scope, or all four. */
    $shown_forms = $scope !== '' ? [ $scope => $forms[ $scope ] ] : $forms;

    cftg_fnl_styles();
    ?>
    <div class="wrap cftg-admin cftg-funnel-wrap">
        <h1 class="cftg-admin-title">
            <img src="https://cftgroup.ca/wp-content/uploads/2024/09/cft-group-logo.png" alt="CFT Group" style="height:36px;vertical-align:middle;margin-right:10px">
            Form Funnel <span style="font-size:13px;font-weight:400;color:#94a3b8;">— <?php echo esc_html( $cmp ? 'before / after' : $range['label'] ); ?></span>
        </h1>

        <?php cftg_an_section( function () use ( $range, $form_filter, $page_filter, $forms ) { cftg_an_render_toolbar( $range, $form_filter, $page_filter, $forms ); } ); ?>

        <?php
        if ( $cmp ) {
            cftg_an_section( function () use ( $cmp, $base_url ) { cftg_ch_render_compare( $cmp, $base_url ); } );
        } else {
            cftg_an_section( function () use ( $range, $form_filter, $page_filter ) { cftg_an_render_summary( $range, $form_filter, $page_filter ); } );
        }

        cftg_an_section( function () use ( $range, $scope, $page_filter, $cmp ) { cftg_an_render_daily( $range, $scope, $page_filter, $cmp ); } );

        cftg_an_section( function () use ( $keep, $form_filter, $page_filter, $base_url, $cmp_id ) {
            cftg_ch_render_section( $keep, $form_filter, $page_filter, $base_url, $cmp_id );
        } );

        $labels_all = cftg_funnel_step_labels();
        foreach ( $shown_forms as $ft => $meta ) {
            if ( $cmp ) {
                cftg_an_section( function () use ( $ft, $meta, $cmp, $page_filter ) { cftg_fnl_render_form_compare( $ft, $meta, $cmp, $page_filter ); } );
            } else {
                cftg_an_section( function () use ( $ft, $meta, $labels_all, $range, $page_filter ) {
                    cftg_fnl_render_form( $ft, $meta, $labels_all[ $ft ] ?? [], $range, $page_filter );
                } );
            }
        }

        if ( $cmp ) {
            cftg_an_section( function () use ( $cmp ) { cftg_fnl_render_calls_compare( $cmp ); } );
        } else {
            cftg_an_section( function () use ( $range ) { cftg_fnl_render_calls( $range ); } );
        }
        ?>
    </div>

    <script>
    /* Show / hide the change-history add and edit forms. Progressive: the
       forms are plain POST forms, the button only toggles [hidden]. */
    ( function () {
        document.addEventListener( 'click', function ( e ) {
            var t = e.target.closest( '.cftg-ch-toggle-add, .cftg-ch-toggle-edit' );
            if ( t ) {
                var f = document.getElementById( t.getAttribute( 'aria-controls' ) );
                if ( ! f ) return;
                var open = f.hasAttribute( 'hidden' );
                f.toggleAttribute( 'hidden', ! open );
                t.setAttribute( 'aria-expanded', open ? 'true' : 'false' );
                if ( open ) {
                    var i = f.querySelector( 'input:not([type="hidden"]), select, textarea' );
                    if ( i ) i.focus();
                }
                return;
            }
            var c = e.target.closest( '.cftg-ch-cancel' );
            if ( c ) {
                var form = c.closest( '.cftg-ch-form' );
                if ( ! form ) return;
                form.setAttribute( 'hidden', '' );
                var btn = document.querySelector( '[aria-controls="' + form.id + '"]' );
                if ( btn ) { btn.setAttribute( 'aria-expanded', 'false' ); btn.focus(); }
            }
        } );
    } )();
    </script>
    <?php
}

/* ── Toolbar: range presets, custom dates, form and landing page ── */
function cftg_an_render_toolbar( array $range, string $form_filter, string $page_filter, array $forms ): void {
    $base = admin_url( 'admin.php?page=cftg-funnel' );
    if ( $form_filter !== '' ) $base = add_query_arg( 'form_filter', $form_filter, $base );
    if ( $page_filter !== '' ) $base = add_query_arg( 'page_filter', rawurlencode( $page_filter ), $base );
    $presets = [ 'today' => 'Today', 'yesterday' => 'Yesterday', '1w' => '7 days', '2w' => '14 days', '1m' => '30 days', '3m' => '90 days', '1y' => '12 months' ];
    $pages   = CFTG_Funnel::distinct_pages( $form_filter, $range['from'] . ' 00:00:00', $range['to'] . ' 23:59:59' );
    $today   = current_time( 'Y-m-d' );
    ?>
    <div class="cftg-an-toolbar">
        <div class="cftg-an-toolbar-row">
            <span class="cftg-an-toolbar-key" id="cftg-range-label">Range</span>
            <div class="cftg-an-chips" role="group" aria-labelledby="cftg-range-label">
                <?php foreach ( $presets as $pk => $pl ): $active = ( $range['preset'] === $pk ); ?>
                    <a href="<?php echo esc_url( add_query_arg( 'range', $pk, $base ) ); ?>" class="<?php echo $active ? 'active' : ''; ?>"<?php echo $active ? ' aria-current="true"' : ''; ?>><?php echo esc_html( $pl ); ?></a>
                <?php endforeach; ?>
            </div>

            <form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" class="cftg-an-custom <?php echo $range['preset'] === 'custom' ? 'active' : ''; ?>">
                <input type="hidden" name="page" value="cftg-funnel">
                <input type="hidden" name="range" value="custom">
                <?php if ( $form_filter !== '' ): ?><input type="hidden" name="form_filter" value="<?php echo esc_attr( $form_filter ); ?>"><?php endif; ?>
                <?php if ( $page_filter !== '' ): ?><input type="hidden" name="page_filter" value="<?php echo esc_attr( $page_filter ); ?>"><?php endif; ?>
                <label for="cftg-from">From</label>
                <input type="date" id="cftg-from" name="start" value="<?php echo esc_attr( $range['from'] ); ?>" max="<?php echo esc_attr( $today ); ?>" required>
                <label for="cftg-to">to</label>
                <input type="date" id="cftg-to" name="end" value="<?php echo esc_attr( $range['to'] ); ?>" max="<?php echo esc_attr( $today ); ?>" required>
                <button class="button button-small">Apply</button>
            </form>
        </div>

        <form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" class="cftg-an-toolbar-row">
            <input type="hidden" name="page" value="cftg-funnel">
            <input type="hidden" name="range" value="<?php echo esc_attr( $range['preset'] ); ?>">
            <?php if ( $range['preset'] === 'custom' ): ?>
                <input type="hidden" name="start" value="<?php echo esc_attr( $range['from'] ); ?>">
                <input type="hidden" name="end" value="<?php echo esc_attr( $range['to'] ); ?>">
            <?php endif; ?>
            <label class="cftg-an-toolbar-key" for="cftg-form-filter">Form</label>
            <select name="form_filter" id="cftg-form-filter" class="cftg-an-select" onchange="this.form.submit()">
                <option value="">All forms</option>
                <?php foreach ( $forms as $k => $m ): ?>
                    <option value="<?php echo esc_attr( $k ); ?>" <?php selected( $form_filter, $k ); ?>><?php echo esc_html( $m['label'] ); ?></option>
                <?php endforeach; ?>
            </select>
            <label class="cftg-an-toolbar-key" for="cftg-page-filter" style="margin-left:8px">Page</label>
            <select name="page_filter" id="cftg-page-filter" class="cftg-an-select wide" onchange="this.form.submit()">
                <option value="">All pages</option>
                <?php foreach ( $pages as $p ): ?>
                    <option value="<?php echo esc_attr( $p ); ?>" <?php selected( $page_filter, $p ); ?>><?php echo esc_html( $p ); ?></option>
                <?php endforeach; ?>
            </select>
            <noscript><button class="button button-small">Apply</button></noscript>
            <?php if ( empty( $pages ) ): ?>
                <em class="cftg-an-hint">No tracked pages yet — they appear after the first visit is recorded.</em>
            <?php endif; ?>
            <?php if ( $form_filter || $page_filter || $range['preset'] !== '1m' ): ?>
                <a href="<?php echo esc_url( admin_url( 'admin.php?page=cftg-funnel' ) ); ?>" class="button button-small">Reset</a>
            <?php endif; ?>
        </form>
    </div>
    <?php
}

/* ── Summary: one headline, three supporting ── */
function cftg_an_render_summary( array $range, string $form, string $page ): void {
    $metrics  = cftg_an_metrics( $range['from'], $range['to'], $form, $page );
    /* Totals count everything. Rates leave out the days the tracker missed,
       so a ratio never divides complete leads by incomplete visits. */
    $gap_days = cftg_an_gap_days( $range['from'], $range['to'], $form, $page );
    $clean    = $gap_days ? cftg_an_metrics( $range['from'], $range['to'], $form, $page, $gap_days ) : $metrics;
    $rates    = cftg_an_rates( $clean );
    /* Started → lead only over the days starts were recorded, so a range
       reaching back before Nov 2026 is not leads ÷ a few weeks of starts. */
    $since = cftg_an_starts_since();
    $from_s = ( $since !== '' && $since > $range['from'] && $since <= $range['to'] ) ? $since : '';
    if ( $from_s !== '' ) {
        $s_clean = cftg_an_metrics( $from_s, $range['to'], $form, $page, $gap_days );
        $rates['start'] = cftg_an_rates( $s_clean )['start'];
        $clean['starts'] = $s_clean['starts']; $clean['submitted_s'] = $s_clean['submitted'];
    }
    $no_clean = $gap_days && $clean['views'] === 0;
    if ( $no_clean ) $rates = [ 'start' => null, 'visit' => null, 'gap' => true ];
    $no_starts = $clean['starts'] === 0 && $clean['views'] > 0;
    ?>
    <section class="cftg-an-sum" aria-label="Summary">
        <div class="cftg-an-sum-hero">
            <div class="k">Conversion · started → lead<?php echo $form !== '' ? ' · ' . esc_html( cftg_an_form_label( $form ) ) : ''; ?></div>
            <?php if ( $rates['start'] !== null && ! $no_starts ): ?>
                <div class="v"><?php echo esc_html( number_format( (float) $rates['start'], 1 ) ); ?><span class="u">%</span></div>
                <div class="s"><?php echo esc_html( number_format( $clean['submitted_s'] ?? $clean['submitted'] ) ); ?> of <?php echo esc_html( number_format( $clean['starts'] ) ); ?> people who started the form sent it<?php echo $gap_days ? '*' : ''; ?><?php echo $from_s !== '' ? esc_html( ' (since ' . mysql2date( 'j M', $from_s ) . ', when starts began to be recorded)' ) : ''; ?></div>
            <?php else: ?>
                <div class="v na">—</div>
                <div class="s"><?php
                    if ( $no_clean ) {
                        echo esc_html( 'No day in this range has visit data — the tracker was down for all of it. ' . number_format( $metrics['submitted'] ) . ' leads still came in.' );
                    } elseif ( $no_starts ) {
                        echo esc_html( 'No form starts recorded in this range (started is tracked since Nov 2026), so only visit → lead can be shown.' );
                    } else {
                        echo esc_html( "Can't be worked out for this range: " . number_format( $metrics['submitted'] ) . ' leads but only ' . number_format( $metrics['starts'] ) . ' starts recorded, so some visits weren\'t tracked.' );
                    }
                ?></div>
            <?php endif; ?>
            <div class="s2">
                Visit → lead:
                <?php if ( $rates['visit'] !== null ): ?>
                    <b><?php echo esc_html( number_format( (float) $rates['visit'], 1 ) ); ?>%</b> of <?php echo esc_html( number_format( $clean['views'] ) ); ?> visitors
                <?php else: ?>
                    <b>—</b> visits incomplete
                <?php endif; ?>
            </div>
        </div>
        <div class="cftg-an-sum-side">
            <div class="cftg-an-sum-cell"><div class="v"><?php echo esc_html( number_format( $metrics['views'] ) ); ?></div><div class="k">Visitors</div></div>
            <div class="cftg-an-sum-cell"><div class="v"><?php echo esc_html( number_format( $metrics['starts'] ) ); ?></div><div class="k">Started</div></div>
            <div class="cftg-an-sum-cell hi"><div class="v"><?php echo esc_html( number_format( $metrics['submitted'] ) ); ?></div><div class="k">Leads</div></div>
        </div>
    </section>

    <?php if ( $gap_days ): ?>
    <div class="cftg-an-gapnote" role="note">
        <strong>* <?php echo count( $gap_days ); ?> day<?php echo count( $gap_days ) === 1 ? '' : 's'; ?> in this range have leads but no recorded visits (<?php echo esc_html( cftg_an_gap_label( $gap_days ) ); ?>).</strong>
        The visit tracker was down then, so those days are left out of the conversion rates —
        otherwise complete leads would be divided by incomplete visits and the percentages would come out too high.
        The Visitors, Started and Leads totals still include them.
    </div>
    <?php endif;
}

/* ── Daily submissions, with a marker on every logged change ── */
function cftg_an_render_daily( array $range, string $form, string $page, ?array $cmp ): void {
    /* In compare mode the chart spans both windows so they can be seen
       against each other. */
    $chart_from = $cmp ? $cmp['windows']['before'][0] : $range['from'];
    $chart_to   = $cmp ? $cmp['windows']['after'][1]  : $range['to'];
    $daily      = cftg_an_daily( $chart_from, $chart_to, $form, $page );
    $daily_max  = max( 1, max( array_column( $daily, 'cnt' ) ) );
    $total      = array_sum( array_column( $daily, 'cnt' ) );

    $marks = [];
    $args  = [ 'from' => $chart_from, 'to' => $chart_to ];
    if ( $form !== '' ) $args['form'] = $form;
    foreach ( cftg_ch_list( $args ) as $c ) {
        $marks[ substr( $c['date'], 0, 10 ) ][] = $c['title'];
    }
    ?>
    <section class="cftg-card">
        <header class="cftg-card-head with-aside">
            <div>
                <h3>Daily submissions</h3>
                <p><?php echo esc_html( cftg_an_form_label( $form ) ); ?> ·
                   <?php echo $page !== '' ? esc_html( 'Submissions on ' . $page . ' per day' ) : 'Submissions per day'; ?> ·
                   <?php echo $cmp ? esc_html( $chart_from . ' → ' . $chart_to . ', both comparison windows' ) : esc_html( $range['label'] ); ?></p>
            </div>
            <div class="cftg-card-aside">
                <div><b><?php echo esc_html( number_format( $total ) ); ?></b><span>total</span></div>
                <div><b><?php echo (int) $daily_max; ?></b><span>peak day</span></div>
            </div>
        </header>

        <div class="cftg-an-chart">
            <div class="cftg-an-chart-grid" aria-hidden="true">
                <span style="bottom:100%"><i><?php echo (int) $daily_max; ?></i></span>
                <span style="bottom:50%"><i><?php echo (int) round( $daily_max / 2 ); ?></i></span>
                <span style="bottom:0"><i>0</i></span>
            </div>
            <div class="cftg-an-chart-bars">
            <?php foreach ( $daily as $d ):
                $side = '';
                if ( $cmp ) {
                    if ( $d['date'] >= $cmp['windows']['before'][0] && $d['date'] <= $cmp['windows']['before'][1] ) $side = 'win-before';
                    elseif ( $d['date'] >= $cmp['windows']['after'][0] && $d['date'] <= $cmp['windows']['after'][1] ) $side = 'win-after';
                    elseif ( $d['date'] === $cmp['windows']['change_day'] ) $side = 'win-day';
                }
                $mark  = $marks[ $d['date'] ] ?? [];
                $peak  = $d['cnt'] === (int) $daily_max && $d['cnt'] > 0;
                $title = $d['day'] . ': ' . $d['cnt'] . ( $mark ? ' — ' . implode( '; ', $mark ) : '' );
            ?>
                <div class="cftg-an-bar <?php echo $d['cnt'] === 0 ? 'zero' : ''; ?> <?php echo esc_attr( $side ); ?> <?php echo $peak ? 'peak' : ''; ?>" title="<?php echo esc_attr( $title ); ?>">
                    <?php if ( $mark ): ?><span class="cftg-an-mark" title="<?php echo esc_attr( $d['day'] . ' — ' . implode( '; ', $mark ) ); ?>" aria-hidden="true"></span><?php endif; ?>
                    <div class="b" style="height:<?php echo $d['cnt'] > 0 ? max( round( $d['cnt'] / $daily_max * 100 ), 3 ) : 2; ?>%"></div>
                </div>
            <?php endforeach; ?>
            </div>
        </div>
        <div class="cftg-an-chart-axis">
            <span><?php echo esc_html( $daily[0]['day'] ); ?></span>
            <span><?php echo esc_html( $daily[ count( $daily ) - 1 ]['day'] ); ?></span>
        </div>
        <?php if ( $cmp ): ?>
            <p class="cftg-an-legend"><span class="sw before"></span> before <span class="sw day"></span> change day, not counted <span class="sw after"></span> after</p>
        <?php elseif ( $marks ): ?>
            <p class="cftg-an-legend"><span class="sw mark"></span> a logged change — hover for its title</p>
        <?php endif; ?>
    </section>
    <?php
}

/* ── One form: funnel + drop-off points (the normal view) ── */
function cftg_fnl_render_form( string $ft, array $meta, array $labels, array $range, string $page_url_arg ): void {
    $start_dt  = $range['from'] . ' 00:00:00';
    $end_dt    = $range['to']   . ' 23:59:59';
    $summary   = CFTG_Funnel::summary( $ft, $start_dt, $end_dt, $page_url_arg );
    $drops     = CFTG_Funnel::dropoffs( $ft, $start_dt, $end_dt, $page_url_arg );
    $views     = $summary['views'];
    $submits   = $summary['submits'];
    $steps     = $summary['steps'];
    $abandoned = array_sum( $drops );

    /* Build funnel rows in order */
    $rows = [];
    $landing_label = $page_url_arg ? 'Visitor reached ' . $page_url_arg : 'Visitor reached the landing page';
    $rows[] = [ 'label' => $landing_label, 'count' => $views ];
    /* Only shown once the 'start' event has data, so historical ranges are
       not padded with an empty row. */
    $starts = CFTG_Funnel::starts( $ft, $start_dt, $end_dt, $page_url_arg );
    if ( $starts > 0 ) {
        $rows[] = [ 'label' => 'Started the form (first interaction)', 'count' => $starts ];
    }
    for ( $i = 1; $i <= ( $meta['steps'] ?? 1 ); $i++ ) {
        $rows[] = [ 'label' => $labels[ $i ] ?? ( 'Step ' . $i ), 'count' => $steps[ $i ] ?? 0 ];
    }
    $rows[] = [ 'label' => 'Submitted form (became a lead)', 'count' => $submits ];

    $max = max( 1, $views );

    /* Drop-off rows: only for steps 1..N. Highest drop = red. */
    $drop_rows = [];
    for ( $i = 1; $i <= ( $meta['steps'] ?? 1 ); $i++ ) {
        $c   = $drops[ $i ] ?? 0;
        $pct = $abandoned > 0 ? round( ( $c / $abandoned ) * 100 ) : 0;
        $drop_rows[ $i ] = [ 'label' => $labels[ $i ] ?? ( 'Step ' . $i ), 'count' => $c, 'pct' => $pct ];
    }
    $hi_step = 0; $hi_pct = 0;
    foreach ( $drop_rows as $i => $r ) {
        if ( $r['pct'] > $hi_pct ) { $hi_pct = $r['pct']; $hi_step = $i; }
    }
    ?>
    <div class="cftg-fnl-formhead">
        <h2><?php echo esc_html( $meta['label'] ); ?></h2>
        <span class="date-range"><?php echo esc_html( $range['from'] ); ?> → <?php echo esc_html( $range['to'] ); ?></span>
    </div>

    <!-- ── Funnel ── -->
    <div class="cftg-fnl-section">
        <h3 class="cftg-fnl-title">Funnel — Direct Visitors</h3>
        <p class="cftg-fnl-subtitle"><?php echo esc_html( $meta['subtitle'] ); ?> <?php echo esc_html( $range['label'] ); ?>.</p>

        <?php if ( $views === 0 && $submits === 0 && empty( $steps ) ): ?>
            <div class="cftg-fnl-empty">
                <div style="font-size:28px;margin-bottom:6px">📊</div>
                No tracked events for this form in the selected range yet.
            </div>
        <?php else:
            /* Step-to-step conversion: the share of the previous step that
               carried on, and how many were lost there. The biggest single
               loss is flagged — that is the step worth rewriting. */
            $top = intval( $rows[0]['count'] ?? 0 );
            $worst_row = -1; $worst_lost = 0;
            foreach ( $rows as $i => $r ) {
                $cnt  = intval( $r['count'] );
                $prev = $i === 0 ? $cnt : intval( $rows[ $i - 1 ]['count'] );
                $rows[ $i ]['of_prev'] = $prev > 0 ? round( $cnt / $prev * 100 ) : 0;
                $rows[ $i ]['of_top']  = $top  > 0 ? round( $cnt / $top  * 100 ) : 0;
                $rows[ $i ]['lost']    = $i === 0 ? 0 : max( 0, $prev - $cnt );
                if ( $i > 0 && $rows[ $i ]['lost'] > $worst_lost ) {
                    $worst_lost = $rows[ $i ]['lost'];
                    $worst_row  = $i;
                }
            }
            foreach ( $rows as $i => $r ):
                $pct = $max > 0 ? round( ( intval( $r['count'] ) / $max ) * 100, 1 ) : 0;
        ?>
            <div class="cftg-fnl-row">
                <div class="cftg-fnl-label">
                    <?php echo esc_html( $r['label'] ); ?>
                    <?php if ( $i === $worst_row ): ?><span class="cftg-fnl-worst">biggest drop-off</span><?php endif; ?>
                    <?php if ( $i > 0 ): ?>
                        <small>
                            <?php echo intval( $r['of_prev'] ); ?>% carried on from the step above<?php
                            if ( $r['lost'] > 0 ) : ?> &middot; <span class="lost">&minus;<?php echo intval( $r['lost'] ); ?> left here</span><?php endif; ?>
                        </small>
                    <?php endif; ?>
                </div>
                <div class="cftg-fnl-bar-track">
                    <div class="cftg-fnl-bar" style="width:<?php echo esc_attr( $pct ); ?>%"></div>
                </div>
                <div class="cftg-fnl-count"><?php echo intval( $r['count'] ); ?></div>
                <div class="cftg-fnl-share"><?php echo intval( $r['of_top'] ); ?>%</div>
            </div>
        <?php endforeach; ?>
            <p class="cftg-fnl-subtitle" style="margin-top:10px">
                The right-hand figure is the share of everyone who reached the page. The grey line under each step is how many of the previous step carried on.
            </p>
        <?php endif; ?>
    </div>

    <!-- ── Drop-off Points ── -->
    <div class="cftg-fnl-section">
        <h3 class="cftg-fnl-title drop">Drop-off Points</h3>
        <p class="cftg-fnl-subtitle">The last step each visitor reached before abandoning the form.</p>

        <p class="cftg-fnl-stats"><?php echo intval( $abandoned ); ?> sessions left without completing.</p>

        <?php if ( $abandoned === 0 ): ?>
            <div class="cftg-fnl-empty" style="padding:18px">
                No abandonments recorded yet.
            </div>
        <?php else:
            foreach ( $drop_rows as $i => $r ):
                $is_hi = ( $i === $hi_step && $r['pct'] > 0 );
        ?>
            <div class="cftg-fnl-drop-row">
                <div class="cftg-fnl-label" title="<?php echo esc_attr( $r['label'] ); ?>"><?php echo esc_html( $r['label'] ); ?></div>
                <div class="cftg-fnl-bar-track">
                    <div class="cftg-fnl-bar cftg-fnl-drop-bar <?php echo $is_hi ? 'hi' : ''; ?>" style="width:<?php echo esc_attr( max( 0, $r['pct'] ) ); ?>%"></div>
                </div>
                <div class="cftg-fnl-drop-pct <?php echo $is_hi ? 'hi' : ''; ?>"><?php echo intval( $r['pct'] ); ?>%</div>
                <div class="cftg-fnl-drop-left <?php echo $is_hi ? 'hi' : ''; ?>"><?php echo intval( $r['count'] ); ?> left</div>
            </div>
        <?php endforeach; endif; ?>
    </div>
    <?php
}

/* ── One form, before vs after: the funnel and where people left ── */
function cftg_fnl_render_form_compare( string $ft, array $meta, array $cmp, string $page ): void {
    $w = $cmp['windows'];
    /* The panel's own scope already has its numbers; other forms are read
       here with the same rules (missed days left out). */
    if ( $cmp['form'] === $ft ) {
        $mb = $cmp['before']; $ma = $cmp['after'];
    } else {
        $mb = cftg_an_metrics( $w['before'][0], $w['before'][1], $ft, $page, cftg_an_gap_days( $w['before'][0], $w['before'][1], $ft, $page ) );
        $ma = cftg_an_metrics( $w['after'][0],  $w['after'][1],  $ft, $page, cftg_an_gap_days( $w['after'][0],  $w['after'][1],  $ft, $page ) );
    }
    $labels = cftg_funnel_step_labels()[ $ft ] ?? [];
    $db = CFTG_Funnel::dropoffs( $ft, $w['before'][0] . ' 00:00:00', $w['before'][1] . ' 23:59:59', $page );
    $da = CFTG_Funnel::dropoffs( $ft, $w['after'][0]  . ' 00:00:00', $w['after'][1]  . ' 23:59:59', $page );
    $tb = array_sum( $db ); $ta = array_sum( $da );
    ?>
    <div class="cftg-fnl-formhead">
        <h2><?php echo esc_html( $meta['label'] ); ?></h2>
        <span class="date-range">before <?php echo esc_html( $w['before'][0] . ' → ' . $w['before'][1] ); ?> · after <?php echo esc_html( $w['after'][0] . ' → ' . $w['after'][1] ); ?></span>
    </div>

    <div class="cftg-fnl-section">
        <h3 class="cftg-fnl-title">Funnel — before vs after</h3>
        <p class="cftg-fnl-subtitle">Each step as a share of the one above it, in the <?php echo (int) $w['actual']; ?> days before and the <?php echo (int) $w['actual']; ?> days after the change.</p>
        <div class="cftg-ch-stats four">
            <?php
            if ( cftg_ch_by_start( $mb, $ma ) ) {
                echo cftg_ch_stat( 'Conversion · started → lead', $mb['conv_start'], $ma['conv_start'], true, true ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped inside
                echo cftg_ch_stat( 'Visit → lead', $mb['conv'], $ma['conv'], true );
            } else {
                echo cftg_ch_stat( 'Conversion · visit → lead', $mb['conv'], $ma['conv'], true, true ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped inside
                echo cftg_ch_stat( 'Started → lead (partial start data)', $mb['conv_start'], $ma['conv_start'], true );
            }
            echo cftg_ch_stat( 'Visitors', $mb['views'], $ma['views'] );
            echo cftg_ch_stat( 'Leads', $mb['submitted'], $ma['submitted'] );
            ?>
        </div>
        <?php cftg_ch_render_funnel_table( $mb, $ma, $ft ); ?>
    </div>

    <div class="cftg-fnl-section">
        <h3 class="cftg-fnl-title drop">Drop-off Points — before vs after</h3>
        <p class="cftg-fnl-subtitle">The last step each visitor reached before abandoning the form, as a share of everyone who left.</p>
        <table class="cftg-ch-funnel">
            <caption class="screen-reader-text">Where visitors left the form, before and after the change</caption>
            <thead>
                <tr>
                    <th scope="col">Step</th>
                    <th scope="col">Before<span class="sub">left here · share</span></th>
                    <th scope="col">After<span class="sub">left here · share</span></th>
                    <th scope="col">Change<span class="sub">in share</span></th>
                </tr>
            </thead>
            <tbody>
            <?php for ( $i = 1; $i <= (int) ( $meta['steps'] ?? 1 ); $i++ ):
                $cb = (int) ( $db[ $i ] ?? 0 ); $ca = (int) ( $da[ $i ] ?? 0 );
                $pb = $tb > 0 ? round( $cb / $tb * 100 ) : 0; $pa = $ta > 0 ? round( $ca / $ta * 100 ) : 0;
                $pt = $pa - $pb;
                /* More of the leavers leaving here is worse */
                $tone = abs( $pt ) < 3 ? 'flat' : ( $pt < 0 ? 'good' : 'bad' );
            ?>
                <tr>
                    <th scope="row"><?php echo esc_html( $labels[ $i ] ?? ( 'Step ' . $i ) ); ?></th>
                    <td><?php echo esc_html( number_format( $cb ) ); ?> · <b><?php echo (int) $pb; ?>%</b></td>
                    <td><?php echo esc_html( number_format( $ca ) ); ?> · <b><?php echo (int) $pa; ?>%</b></td>
                    <td class="tone-<?php echo esc_attr( $tone ); ?>"><?php echo esc_html( sprintf( '%+d points', $pt ) ); ?></td>
                </tr>
            <?php endfor; ?>
                <tr>
                    <th scope="row">Total who left without completing</th>
                    <td><?php echo esc_html( number_format( $tb ) ); ?></td>
                    <td><?php echo esc_html( number_format( $ta ) ); ?></td>
                    <td class="tone-flat"><?php $dl = cftg_ch_delta( (float) $tb, (float) $ta ); echo esc_html( $dl === null ? '—' : sprintf( '%+.1f%%', $dl ) ); ?></td>
                </tr>
            </tbody>
        </table>
    </div>
    <?php
}

/* ── Phone clicks (normal view) ── */
function cftg_fnl_render_calls( array $range ): void {
    $start_dt    = $range['from'] . ' 00:00:00';
    $end_dt      = $range['to']   . ' 23:59:59';
    $call_taps   = CFTG_Funnel::calls_total( $start_dt, $end_dt );
    $call_people = CFTG_Funnel::calls_people( $start_dt, $end_dt );
    $call_pages  = CFTG_Funnel::calls_by_page( $start_dt, $end_dt );
    ?>
    <div class="cftg-fnl-section">
        <h3 class="cftg-fnl-title">Phone Clicks</h3>
        <p class="cftg-fnl-subtitle">Taps on a phone number anywhere on the site — the other way visitors get in touch. Counted across all pages, not just the form pages.</p>

        <?php if ( $call_taps === 0 ): ?>
            <div class="cftg-fnl-empty" style="padding:18px">
                No phone clicks recorded in this range yet.
            </div>
        <?php else: ?>
            <p class="cftg-fnl-stats">
                <?php echo intval( $call_taps ); ?> taps from <?php echo intval( $call_people ); ?> visitors.
            </p>
            <?php
            $cmax = max( 1, intval( $call_pages[0]['taps'] ?? 1 ) );
            foreach ( $call_pages as $cp ):
                $w = round( intval( $cp['taps'] ) / $cmax * 100 );
            ?>
            <div class="cftg-fnl-row">
                <div class="cftg-fnl-label" title="<?php echo esc_attr( $cp['page_url'] ); ?>"><?php echo esc_html( $cp['page_url'] !== '' ? $cp['page_url'] : '(unknown page)' ); ?></div>
                <div class="cftg-fnl-bar-track">
                    <div class="cftg-fnl-bar" style="width:<?php echo esc_attr( $w ); ?>%"></div>
                </div>
                <div class="cftg-fnl-count"><?php echo intval( $cp['taps'] ); ?></div>
                <div class="cftg-fnl-share"><?php echo intval( $cp['people'] ); ?> ppl</div>
            </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
    <?php
}

/* ── Phone clicks, before vs after ── */
function cftg_fnl_render_calls_compare( array $cmp ): void {
    $w  = $cmp['windows'];
    $b0 = $w['before'][0] . ' 00:00:00'; $b1 = $w['before'][1] . ' 23:59:59';
    $a0 = $w['after'][0]  . ' 00:00:00'; $a1 = $w['after'][1]  . ' 23:59:59';
    $taps_b = CFTG_Funnel::calls_total( $b0, $b1 );  $taps_a = CFTG_Funnel::calls_total( $a0, $a1 );
    $ppl_b  = CFTG_Funnel::calls_people( $b0, $b1 ); $ppl_a  = CFTG_Funnel::calls_people( $a0, $a1 );

    /* Top pages across both windows, side by side */
    $by = [];
    foreach ( CFTG_Funnel::calls_by_page( $b0, $b1, 10 ) as $r ) $by[ $r['page_url'] ]['b'] = (int) $r['taps'];
    foreach ( CFTG_Funnel::calls_by_page( $a0, $a1, 10 ) as $r ) $by[ $r['page_url'] ]['a'] = (int) $r['taps'];
    uasort( $by, fn( $x, $y ) => ( ( $y['a'] ?? 0 ) + ( $y['b'] ?? 0 ) ) <=> ( ( $x['a'] ?? 0 ) + ( $x['b'] ?? 0 ) ) );
    ?>
    <div class="cftg-fnl-section">
        <h3 class="cftg-fnl-title">Phone Clicks — before vs after</h3>
        <p class="cftg-fnl-subtitle">Taps on a phone number anywhere on the site, in the <?php echo (int) $w['actual']; ?> days before and after the change. Counted across all pages and forms.</p>
        <div class="cftg-ch-stats two">
            <?php
            echo cftg_ch_stat( 'Phone taps', $taps_b, $taps_a ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped inside
            echo cftg_ch_stat( 'Visitors who tapped', $ppl_b, $ppl_a );
            ?>
        </div>
        <?php if ( $by ): ?>
        <table class="cftg-ch-funnel">
            <caption class="screen-reader-text">Phone taps per page before and after the change</caption>
            <thead><tr><th scope="col">Page</th><th scope="col">Before<span class="sub">taps</span></th><th scope="col">After<span class="sub">taps</span></th><th scope="col">Change</th></tr></thead>
            <tbody>
            <?php foreach ( array_slice( $by, 0, 10, true ) as $url => $r ):
                $b = (int) ( $r['b'] ?? 0 ); $a = (int) ( $r['a'] ?? 0 ); $d = cftg_ch_delta( (float) $b, (float) $a ); ?>
                <tr>
                    <th scope="row" title="<?php echo esc_attr( $url ); ?>"><?php echo esc_html( $url !== '' ? $url : '(unknown page)' ); ?></th>
                    <td><?php echo esc_html( number_format( $b ) ); ?></td>
                    <td><?php echo esc_html( number_format( $a ) ); ?></td>
                    <td class="tone-flat"><?php echo esc_html( $d === null ? 'new' : sprintf( '%+.1f%%', $d ) ); ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <?php endif; ?>
    </div>
    <?php
}

/* ── Styles ── */
function cftg_fnl_styles(): void {
    ?>
    <style>
        .cftg-funnel-wrap { max-width: 1180px; }

        /* Controls */
        .cftg-fnl-controls {
            display:flex; gap:12px; align-items:flex-end; flex-wrap:wrap;
            background:#fff; border:1px solid #e5e7eb; border-radius:10px;
            padding:14px 18px; margin:18px 0 24px;
            box-shadow:0 1px 3px rgba(0,0,0,0.04);
        }
        .cftg-fnl-controls label {
            font-size:11px; font-weight:700; color:#6b7280;
            text-transform:uppercase; letter-spacing:0.05em;
            display:block; margin-bottom:4px;
        }
        .cftg-fnl-controls input[type="date"],
        .cftg-fnl-controls select {
            height:34px; min-width:160px;
            border:1px solid #d1d5db; border-radius:6px; padding:0 10px;
        }
        .cftg-fnl-controls .button { height:34px; }

        /* Section */
        .cftg-fnl-section {
            background:#fff; border:1px solid #e5e7eb; border-radius:12px;
            padding:24px 28px; margin-bottom:24px;
            box-shadow:0 1px 3px rgba(0,0,0,0.04);
        }
        .cftg-fnl-section + .cftg-fnl-section {
            border-top: 3px solid #fee2e2;
        }
        .cftg-fnl-formhead {
            position:relative;
        }
        .cftg-fnl-formhead h2 {
            border-left:4px solid #eeae00;
            padding-left:12px;
        }
        .cftg-fnl-title {
            font-size:14px; font-weight:800; color:#0a0a0a;
            text-transform:none; letter-spacing:0;
            margin:0 0 4px;
        }
        .cftg-fnl-title.drop { color:#dc2626; }
        .cftg-fnl-title .accent {
            display:inline-block; width:8px; height:8px;
            background:#eeae00; border-radius:2px; margin-right:8px;
            vertical-align:middle;
        }
        .cftg-fnl-subtitle {
            font-size:12px; color:#6b7280;
            margin:0 0 22px;
        }
        .cftg-fnl-stats {
            font-size:13px; color:#374151; font-weight:600; margin:0 0 16px;
        }

        /* Funnel rows */
        .cftg-fnl-row {
            display:grid;
            grid-template-columns:300px 1fr 70px 60px;
            align-items:center;
            gap:14px;
            padding:6px 0;
        }
        .cftg-fnl-label {
            font-size:12px; color:#374151; font-weight:500;
        }
        .cftg-fnl-row .cftg-fnl-label small {
            display:block; font-size:11px; font-weight:400; color:#9ca3af; margin-top:1px;
        }
        .cftg-fnl-row .cftg-fnl-label small .lost { color:#dc2626; font-weight:600; }
        .cftg-fnl-worst {
            display:inline-block; margin-left:6px; padding:1px 6px; border-radius:999px;
            background:#fee2e2; color:#b91c1c; font-size:9.5px; font-weight:700;
            text-transform:uppercase; letter-spacing:.04em; vertical-align:1px;
        }
        .cftg-fnl-share {
            text-align:right; font-size:12px; font-weight:600; color:#6b7280;
        }
        .cftg-fnl-bar-track {
            background:#f3f4f6;
            border-radius:4px;
            height:18px;
            overflow:hidden;
        }
        .cftg-fnl-bar {
            height:100%;
            background:#eeae00; /* CFT brand gold */
            border-radius:4px;
            transition:width 0.3s ease;
        }
        .cftg-fnl-count {
            text-align:right;
            font-size:13px;
            font-weight:700;
            color:#111827;
        }

        /* Drop-off rows */
        .cftg-fnl-drop-row {
            display:grid;
            grid-template-columns:300px 1fr 60px 80px;
            align-items:center;
            gap:14px;
            padding:6px 0;
        }
        .cftg-fnl-drop-bar {
            background:#374151; /* dark gray for normal */
        }
        .cftg-fnl-drop-bar.hi { background:linear-gradient(90deg, #dc2626 0%, #b91c1c 100%); } /* red for biggest drop-off */
        .cftg-fnl-drop-pct {
            text-align:right;
            font-size:12px; font-weight:700; color:#111827;
        }
        .cftg-fnl-drop-pct.hi { color:#dc2626; }
        .cftg-fnl-drop-left {
            text-align:right;
            font-size:11px; color:#6b7280;
        }
        .cftg-fnl-drop-left.hi { color:#dc2626; font-weight:600; }

        .cftg-fnl-empty {
            padding:36px; text-align:center; color:#9ca3af; font-size:13px;
        }

        /* Form heading bar */
        .cftg-fnl-formhead {
            display:flex; align-items:center; gap:10px;
            margin:32px 0 10px;
        }
        .cftg-fnl-formhead h2 {
            margin:0; font-size:20px; font-weight:800; color:#111827;
        }
        .cftg-fnl-formhead .date-range {
            margin-left:auto; font-size:12px; color:#6b7280;
        }

        /* ── Summary, daily chart, change history, compare ──────────
           Copied from AutoShippers Forms (same layout and behaviour), in
           CFT gold. Green / amber / red only ever mean health. */
        .cftg-funnel-wrap{
          --ink:#111827; --ink-2:#4b5563; --ink-3:#9ca3af;
          --line:#e8eaed; --line-2:#f1f5f9; --surface:#fff; --surface-2:#f8fafc;
          --accent:#eeae00; --accent-ink:#8a6400; --accent-soft:#fff8e1;
          --good:#15803d; --warn:#b45309; --bad:#b91c1c;
          --mark:#6366f1; --r:12px;
        }
        .cftg-an-failed{background:#fffbeb;border-color:#fde68a;color:#92400e;font-size:13px;}

        /* Toolbar */
        .cftg-an-toolbar{background:var(--surface);border:1px solid var(--line);border-radius:var(--r);
                         padding:10px 14px;margin:18px 0 16px;display:flex;flex-direction:column;gap:8px;}
        .cftg-an-toolbar-row{display:flex;align-items:center;gap:10px;flex-wrap:wrap;margin:0;}
        .cftg-an-toolbar-key{font-size:10.5px;font-weight:700;color:var(--ink-3);text-transform:uppercase;letter-spacing:.07em;width:46px;flex-shrink:0;}
        .cftg-an-chips{display:flex;gap:4px;flex-wrap:wrap;}
        .cftg-an-chips a{font-size:12px;padding:5px 11px;border-radius:8px;color:var(--ink-2);text-decoration:none;font-weight:500;border:1px solid transparent;}
        .cftg-an-chips a:hover{background:var(--surface-2);color:var(--ink);}
        .cftg-an-chips a.active{background:var(--accent);color:#111;font-weight:700;}
        .cftg-an-chips a:focus-visible,.cftg-an-custom input:focus-visible,.cftg-an-select:focus-visible{outline:2px solid var(--accent-ink);outline-offset:1px;}
        .cftg-an-custom{display:flex;align-items:center;gap:6px;margin-left:auto;padding:3px 4px 3px 10px;border-left:1px solid var(--line);}
        .cftg-an-custom.active{background:var(--accent-soft);border-radius:8px;border-left-color:transparent;}
        .cftg-an-custom label{font-size:11.5px;color:var(--ink-3);}
        .cftg-an-custom input[type=date]{font-size:12px;height:28px;border:1px solid #d7dbe0;border-radius:7px;padding:0 6px;color:var(--ink-2);}
        .cftg-an-select{font-size:12.5px;height:28px;min-width:160px;max-width:100%;border:1px solid #d7dbe0;border-radius:7px;padding:0 8px;color:var(--ink-2);}
        .cftg-an-select.wide{min-width:260px;}
        .cftg-an-hint{font-size:11.5px;color:var(--ink-3);font-style:normal;}

        /* Summary */
        .cftg-an-sum{display:grid;grid-template-columns:minmax(260px,1fr) 2fr;gap:12px;margin-bottom:16px;}
        .cftg-an-sum-hero{background:linear-gradient(135deg,#1f2937,#111827);color:#fff;border-radius:var(--r);padding:18px 20px;}
        .cftg-an-sum-hero .k{font-size:10.5px;font-weight:700;letter-spacing:.08em;text-transform:uppercase;color:#f5cf5c;}
        .cftg-an-sum-hero .v{font-size:46px;font-weight:800;line-height:1.05;margin-top:4px;font-variant-numeric:tabular-nums;}
        .cftg-an-sum-hero .v.na{color:#94a3b8;}
        .cftg-an-sum-hero .v .u{font-size:22px;font-weight:600;margin-left:2px;color:#f5cf5c;}
        .cftg-an-sum-hero .s{font-size:12px;color:#cbd5e1;margin-top:6px;}
        .cftg-an-sum-hero .s2{font-size:12px;color:#cbd5e1;margin-top:10px;padding-top:10px;border-top:1px solid rgba(255,255,255,.12);}
        .cftg-an-sum-hero .s2 b{color:#fff;}
        .cftg-an-sum-side{display:grid;grid-template-columns:repeat(3,1fr);gap:12px;}
        .cftg-an-sum-cell{background:var(--surface);border:1px solid var(--line);border-radius:var(--r);padding:18px 20px;display:flex;flex-direction:column;justify-content:center;}
        .cftg-an-sum-cell .v{font-size:30px;font-weight:700;color:var(--ink);line-height:1;font-variant-numeric:tabular-nums;}
        .cftg-an-sum-cell .k{font-size:10.5px;font-weight:700;color:var(--ink-3);text-transform:uppercase;letter-spacing:.07em;margin-top:7px;}
        .cftg-an-sum-cell.hi .v{color:var(--accent-ink);}
        .cftg-an-gapnote{background:#fffbeb;border:1px solid #fde68a;color:#78350f;border-radius:var(--r);padding:11px 15px;font-size:12.5px;line-height:1.6;margin:-4px 0 16px;}

        /* Cards */
        .cftg-card{background:var(--surface);border:1px solid var(--line);border-radius:var(--r);padding:20px 22px;margin-bottom:16px;}
        .cftg-card-head{margin-bottom:16px;}
        .cftg-card-head.with-aside{display:flex;justify-content:space-between;align-items:flex-start;gap:20px;flex-wrap:wrap;}
        .cftg-card-head h3{margin:0;font-size:15px;font-weight:700;color:var(--ink);}
        .cftg-card-head p{margin:2px 0 0;font-size:12px;color:var(--ink-3);}
        .cftg-card-aside{display:flex;gap:22px;text-align:right;}
        .cftg-card-aside b{display:block;font-size:22px;font-weight:700;color:var(--ink);line-height:1;font-variant-numeric:tabular-nums;}
        .cftg-card-aside div:first-child b{color:var(--accent-ink);}
        .cftg-card-aside span{font-size:10px;color:var(--ink-3);text-transform:uppercase;letter-spacing:.07em;font-weight:600;}

        /* Daily chart */
        .cftg-an-chart{position:relative;height:130px;padding-left:34px;}
        .cftg-an-chart-grid{position:absolute;inset:0 0 0 34px;}
        .cftg-an-chart-grid span{position:absolute;left:0;right:0;border-top:1px dashed var(--line);}
        .cftg-an-chart-grid i{position:absolute;left:-34px;top:-7px;font-size:10px;color:var(--ink-3);font-style:normal;font-variant-numeric:tabular-nums;width:28px;text-align:right;}
        .cftg-an-chart-bars{position:absolute;inset:0 0 0 34px;display:flex;align-items:flex-end;gap:2px;}
        .cftg-an-bar{flex:1;height:100%;display:flex;flex-direction:column;justify-content:flex-end;min-width:0;position:relative;}
        .cftg-an-bar .b{width:100%;background:var(--accent);border-radius:3px 3px 0 0;}
        .cftg-an-bar.zero .b{background:var(--line);}
        .cftg-an-bar.peak .b{background:#c99300;}
        .cftg-an-bar.win-before .b{background:#94a3b8;}
        .cftg-an-bar.win-after .b{background:var(--accent);}
        .cftg-an-bar.win-day .b{background:var(--mark);opacity:.4;}
        .cftg-an-mark{position:absolute;top:-2px;bottom:0;left:50%;width:2px;margin-left:-1px;background:var(--mark);}
        .cftg-an-mark:before{content:"";position:absolute;top:-4px;left:-2px;width:6px;height:6px;border-radius:50%;background:var(--mark);}
        .cftg-an-chart-axis{display:flex;justify-content:space-between;font-size:10.5px;color:var(--ink-3);margin:6px 0 0 34px;}
        .cftg-an-legend{display:flex;align-items:center;gap:6px;flex-wrap:wrap;font-size:11px;color:var(--ink-3);margin:10px 0 0 34px;}
        .cftg-an-legend .sw{display:inline-block;width:10px;height:10px;border-radius:3px;background:var(--line);}
        .cftg-an-legend .sw.before{background:#94a3b8;} .cftg-an-legend .sw.after{background:var(--accent);}
        .cftg-an-legend .sw.day{background:var(--mark);opacity:.5;} .cftg-an-legend .sw.mark{background:var(--mark);width:3px;height:12px;border-radius:2px;}

        /* Change history */
        .cftg-ch-head{display:flex;justify-content:space-between;align-items:flex-start;gap:16px;flex-wrap:wrap;}
        .cftg-ch-help{margin-top:8px;font-size:12px;color:var(--ink-2);max-width:760px;}
        .cftg-ch-help > summary{cursor:pointer;color:var(--accent-ink);font-weight:600;font-size:12px;}
        .cftg-ch-help > summary:focus-visible{outline:2px solid var(--accent-ink);outline-offset:2px;}
        .cftg-ch-help > div{background:var(--surface-2);border-radius:9px;padding:12px 14px;margin-top:8px;line-height:1.6;}
        .cftg-ch-help p{margin:0 0 8px;} .cftg-ch-help p:last-child{margin:0;}
        .cftg-ch-help ul{margin:4px 0 10px;padding:0;list-style:none;display:grid;gap:5px;}
        .cftg-ch-help li .cftg-ch-badge{min-width:150px;text-align:center;margin-right:8px;}
        .cftg-ch-list{margin-top:14px;border-left:2px solid var(--line-2);padding-left:0;}
        .cftg-ch-row{border-bottom:1px solid var(--line-2);}
        .cftg-ch-row:last-child{border-bottom:0;}
        .cftg-ch-row.is-comparing{background:var(--accent-soft);border-left:3px solid var(--accent);margin-left:-2px;}
        .cftg-ch-row > summary{display:flex;align-items:center;gap:10px;flex-wrap:wrap;padding:11px 10px;cursor:pointer;font-size:12.5px;list-style:none;}
        .cftg-ch-row > summary::-webkit-details-marker{display:none;}
        .cftg-ch-row > summary:before{content:"";width:7px;height:7px;border-radius:50%;background:var(--ink-3);flex-shrink:0;margin-left:-13px;outline:3px solid #fff;}
        .cftg-ch-row[open] > summary:before,.cftg-ch-row.is-comparing > summary:before{background:var(--accent);}
        .cftg-ch-row > summary:hover{background:var(--surface-2);}
        .cftg-ch-row > summary:focus-visible{outline:2px solid var(--accent-ink);outline-offset:-2px;}
        .cftg-ch-row .date{color:var(--ink-3);width:84px;flex-shrink:0;font-variant-numeric:tabular-nums;}
        .cftg-ch-row .title{font-weight:600;color:var(--ink);flex:1;min-width:170px;}
        .cftg-ch-row .where{color:var(--ink-3);font-size:11px;max-width:200px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;}
        .cftg-ch-badge{display:inline-block;padding:2px 8px;border-radius:999px;font-size:10px;font-weight:700;letter-spacing:.03em;background:var(--line-2);color:var(--ink-2);white-space:nowrap;}
        .cftg-ch-badge.type{background:#eef2ff;color:#4338ca;}
        .cftg-ch-badge.tone-good{background:#dcfce7;color:var(--good);}
        .cftg-ch-badge.tone-bad{background:#fee2e2;color:var(--bad);}
        .cftg-ch-badge.tone-flat{background:var(--line-2);color:var(--ink-2);}
        .cftg-ch-badge.tone-muted{background:var(--surface-2);color:var(--ink-3);}
        .cftg-ch-body{padding:2px 10px 16px 26px;font-size:12.5px;color:var(--ink-2);}
        .cftg-ch-ba{display:grid;grid-template-columns:1fr 1fr;gap:16px;margin-bottom:10px;}
        .cftg-ch-ba .k{display:block;font-size:10px;font-weight:700;text-transform:uppercase;letter-spacing:.06em;color:var(--ink-3);margin-bottom:2px;}
        .cftg-ch-ba p{margin:0;white-space:pre-wrap;color:var(--ink);}
        .cftg-ch-det{margin:0 0 8px;white-space:pre-wrap;}
        .cftg-ch-meta{margin:0 0 10px;font-size:11px;color:var(--ink-3);}
        .cftg-ch-rowactions{display:flex;align-items:center;gap:8px;flex-wrap:wrap;}
        .cftg-ch-rowactions form{display:inline;}
        .cftg-ch-rowactions .delete{color:var(--bad);}
        .cftg-ch-warn{background:#fffbeb;border:1px solid #fde68a;color:#92400e;border-radius:8px;padding:9px 12px;font-size:12px;margin:12px 0;}

        /* Add / edit form */
        .cftg-ch-form{background:var(--surface-2);border:1px solid var(--line);border-radius:10px;padding:16px 18px;margin:12px 0;}
        .cftg-ch-form .grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:14px;}
        .cftg-ch-form .grid.two{grid-template-columns:1fr 1fr;}
        .cftg-ch-form p{margin:0 0 12px;}
        .cftg-ch-form label{display:block;font-size:10.5px;font-weight:700;color:var(--ink-2);text-transform:uppercase;letter-spacing:.05em;margin-bottom:4px;}
        .cftg-ch-form label .hint{text-transform:none;letter-spacing:0;font-weight:400;color:var(--ink-3);}
        .cftg-ch-form input[type=text],.cftg-ch-form input[type=datetime-local],.cftg-ch-form select,.cftg-ch-form textarea{width:100%;font-size:13px;border:1px solid #d7dbe0;border-radius:8px;padding:6px 9px;background:#fff;max-width:none;}
        .cftg-ch-form :is(input,select,textarea):focus-visible{outline:2px solid var(--accent-ink);outline-offset:0;border-color:var(--accent);}
        .cftg-ch-form .submit{margin:4px 0 0;padding:0;display:flex;gap:8px;}

        /* Compare */
        .cftg-ch-compare{border-color:#f3d46b;box-shadow:0 0 0 3px #fffaeb;}
        .cftg-ch-cmp-head{display:flex;justify-content:space-between;align-items:flex-start;gap:16px;flex-wrap:wrap;margin-bottom:14px;}
        .cftg-ch-cmp-title{font-size:15px;font-weight:700;color:var(--ink);}
        .cftg-ch-cmp-sub{font-size:11.5px;color:var(--ink-3);max-width:620px;line-height:1.6;margin-top:2px;}
        .cftg-ch-cmp-actions{display:flex;align-items:center;gap:8px;}
        .cftg-ch-winpick{display:inline-flex;gap:2px;background:var(--surface-2);padding:2px;border-radius:9px;}
        .cftg-ch-winpick a{font-size:11.5px;padding:4px 10px;border-radius:7px;color:var(--ink-2);text-decoration:none;}
        .cftg-ch-winpick a.active{background:var(--accent);color:#111;font-weight:700;}
        .cftg-ch-winpick a:focus-visible{outline:2px solid var(--accent-ink);}
        .cftg-ch-verdict{display:flex;align-items:baseline;gap:10px;flex-wrap:wrap;border-radius:9px;padding:11px 15px;font-size:13px;margin-bottom:14px;}
        .cftg-ch-verdict strong{font-size:14px;}
        .cftg-ch-verdict span{font-size:12px;opacity:.9;}
        .cftg-ch-verdict.tone-good{background:#dcfce7;color:#14532d;}
        .cftg-ch-verdict.tone-bad{background:#fee2e2;color:#7f1d1d;}
        .cftg-ch-verdict.tone-flat{background:var(--line-2);color:#334155;}
        .cftg-ch-verdict.tone-muted{background:var(--surface-2);color:var(--ink-2);}
        .cftg-ch-stats{display:grid;grid-template-columns:repeat(5,minmax(0,1fr));gap:12px;margin-bottom:18px;}
        .cftg-ch-stats.four{grid-template-columns:repeat(4,minmax(0,1fr));}
        .cftg-ch-stats.two{grid-template-columns:repeat(2,minmax(0,220px));}
        .cftg-ch-stat{background:var(--surface-2);border-radius:10px;padding:13px 15px;}
        .cftg-ch-stat .lbl{font-size:10px;font-weight:700;color:var(--ink-3);text-transform:uppercase;letter-spacing:.06em;}
        .cftg-ch-stat .nums{display:flex;align-items:baseline;gap:6px;margin-top:7px;font-variant-numeric:tabular-nums;}
        .cftg-ch-stat .b{font-size:15px;color:var(--ink-3);font-weight:600;}
        .cftg-ch-stat .arrow{color:#cbd5e1;font-size:11px;}
        .cftg-ch-stat .a{font-size:22px;font-weight:700;color:var(--ink);}
        .cftg-ch-stat .delta{font-size:11px;font-weight:600;margin-top:3px;}
        .cftg-ch-stat .delta.tone-good{color:var(--good);} .cftg-ch-stat .delta.tone-bad{color:var(--bad);} .cftg-ch-stat .delta.tone-flat{color:var(--ink-3);}
        .cftg-ch-stat.hero{background:#fff8e1;box-shadow:inset 0 0 0 1.5px #f3d46b;}
        .cftg-ch-stat.hero .a{color:var(--accent-ink);}
        .cftg-ch-funnel{width:100%;border-collapse:collapse;font-size:12.5px;font-variant-numeric:tabular-nums;}
        .cftg-ch-funnel th,.cftg-ch-funnel td{text-align:right;padding:8px 10px;border-bottom:1px solid var(--line-2);}
        .cftg-ch-funnel thead th{font-size:10px;text-transform:uppercase;letter-spacing:.06em;color:var(--ink-3);}
        .cftg-ch-funnel thead th:first-child{text-align:left;}
        .cftg-ch-funnel thead th .sub{display:block;font-size:9.5px;font-weight:500;text-transform:none;letter-spacing:0;color:#b6bcc6;margin-top:1px;}
        .cftg-ch-funnel td b{color:var(--ink);font-weight:700;}
        .cftg-ch-funnel th[scope=row]{text-align:left;font-weight:500;color:var(--ink);}
        .cftg-ch-funnel td.tone-good{color:var(--good);font-weight:600;}
        .cftg-ch-funnel td.tone-bad{color:var(--bad);font-weight:600;}
        .cftg-ch-funnel td.tone-flat{color:var(--ink-3);}
        .cftg-ch-caveat{font-size:11px;color:var(--ink-3);margin:14px 0 0;line-height:1.6;}
        .cftg-ch-plain{font-size:12.5px;color:var(--ink-2);margin:-6px 0 14px;line-height:1.6;max-width:760px;}

        @media (max-width:782px){
          .cftg-an-sum{grid-template-columns:1fr;}
          .cftg-an-sum-cell{padding:13px;}
          .cftg-an-sum-cell .v{font-size:22px;}
          .cftg-an-toolbar-key{width:auto;}
          .cftg-an-custom{margin-left:0;width:100%;border-left:0;padding-left:0;flex-wrap:wrap;}
          .cftg-an-custom input[type=date]{flex:1;min-width:120px;}
          .cftg-an-select,.cftg-an-select.wide{min-width:0;width:100%;}
          .cftg-card{padding:16px;}
          .cftg-ch-stats,.cftg-ch-stats.four,.cftg-ch-stats.two{grid-template-columns:1fr 1fr;}
          .cftg-ch-ba,.cftg-ch-form .grid,.cftg-ch-form .grid.two{grid-template-columns:1fr;}
          .cftg-ch-row .date{width:auto;}
          .cftg-ch-row .where{max-width:100%;}
          .cftg-ch-body{padding-left:14px;}
          .cftg-ch-cmp-actions{width:100%;justify-content:space-between;}
          .cftg-ch-funnel th,.cftg-ch-funnel td{padding:7px 4px;}
          .cftg-fnl-row,.cftg-fnl-drop-row{grid-template-columns:1fr 70px 50px;}
          .cftg-fnl-row .cftg-fnl-bar-track,.cftg-fnl-drop-row .cftg-fnl-bar-track{display:none;}
        }
    </style>
    <?php
}
