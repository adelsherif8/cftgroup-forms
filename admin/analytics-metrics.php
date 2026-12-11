<?php
/**
 * The numbers behind the Funnel screen's summary, daily chart and
 * before/after comparison, in one place.
 *
 * The normal view and the comparison both read through here, so a window can
 * never be counted one way in one place and another way in another. Read-only:
 * nothing in this file writes an event or an entry.
 *
 * Scope: $form '' means all four lead forms together; $page '' means every
 * page. Dates are inclusive Y-m-d.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

/** The lead forms this screen reports on. */
function cftg_an_form_keys(): array {
    return array_keys( cftg_funnel_meta() );
}

function cftg_an_form_label( string $form ): string {
    $meta = cftg_funnel_meta();
    return $form === '' ? 'All forms' : ( $meta[ $form ]['label'] ?? $form );
}

/** SQL for "these forms", already escaped. */
function cftg_an_form_sql( string $form ): string {
    global $wpdb;
    if ( $form !== '' ) return $wpdb->prepare( 'form_type=%s', $form );
    $keys = array_map( fn( $k ) => $wpdb->prepare( '%s', $k ), cftg_an_form_keys() );
    return 'form_type IN (' . implode( ',', $keys ) . ')';
}

/** created_at BETWEEN the start of $from and the end of $to (index-friendly). */
function cftg_an_time_sql( string $from, string $to ): string {
    global $wpdb;
    return $wpdb->prepare( 'created_at BETWEEN %s AND %s', $from . ' 00:00:00', $to . ' 23:59:59' );
}

/** Days to leave out, as SQL. */
function cftg_an_exclude_sql( array $days ): string {
    global $wpdb;
    $days = array_values( array_filter( $days, fn( $d ) => preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $d ) ) );
    if ( ! $days ) return '';
    return ' AND DATE(created_at) NOT IN (' . implode( ',', array_map( fn( $d ) => $wpdb->prepare( '%s', $d ), $days ) ) . ')';
}

/**
 * Every figure for one window.
 *
 * submitted: the entries table is the source of truth. Entries carry no page,
 * so a page-filtered view counts the sessions that submitted on that page.
 */
function cftg_an_metrics( string $from, string $to, string $form = '', string $page = '', array $exclude_days = [] ): array {
    global $wpdb;
    $ev = CFTG_Funnel::table_name();
    $en = CFTG_Entries::table_name();

    $base     = cftg_an_time_sql( $from, $to ) . cftg_an_exclude_sql( $exclude_days ) . ' AND ' . cftg_an_form_sql( $form );
    $ev_where = $base . ( $page !== '' ? $wpdb->prepare( ' AND page_url=%s', $page ) : '' );

    $out = [
        'from'      => $from,
        'to'        => $to,
        'days'      => max( 1, (int) round( ( strtotime( $to ) - strtotime( $from ) ) / 86400 ) + 1 ),
        'views'     => (int) $wpdb->get_var( "SELECT COUNT(DISTINCT session_id) FROM {$ev} WHERE event='view'  AND {$ev_where}" ),
        'starts'    => (int) $wpdb->get_var( "SELECT COUNT(DISTINCT session_id) FROM {$ev} WHERE event='start' AND {$ev_where}" ),
        'steps'     => [],
        'submitted' => 0,
    ];
    if ( $form !== '' ) {
        foreach ( (array) $wpdb->get_results( "SELECT step_num, COUNT(DISTINCT session_id) c FROM {$ev} WHERE event='step' AND {$ev_where} GROUP BY step_num", ARRAY_A ) as $r ) {
            $out['steps'][ (int) $r['step_num'] ] = (int) $r['c'];
        }
    }
    $out['submitted'] = $page !== ''
        ? (int) $wpdb->get_var( "SELECT COUNT(DISTINCT session_id) FROM {$ev} WHERE event='submit' AND {$ev_where}" )
        : (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$en} WHERE {$base}" );

    return cftg_an_with_rates( $out );
}

/**
 * The first day the 'start' event was recorded (it arrived in 1.11, Nov 2026),
 * or '' when there is none yet. A window that begins before this day has
 * starts for only part of it, so a started → lead rate over it would divide
 * a whole window of leads by part of a window of starts.
 */
function cftg_an_starts_since(): string {
    static $since = null;
    if ( $since !== null ) return $since;
    global $wpdb;
    $ev    = CFTG_Funnel::table_name();
    $since = (string) $wpdb->get_var( "SELECT DATE(MIN(created_at)) FROM {$ev} WHERE event='start'" );
    return $since;
}

/** Did the start event exist for the whole of a window starting on $from? */
function cftg_an_starts_cover( string $from ): bool {
    $since = cftg_an_starts_since();
    return $since !== '' && $from >= $since;
}

/** Adds conv (visit → lead), conv_start (started → lead) and which one the verdict reads. */
function cftg_an_with_rates( array $m ): array {
    if ( ! isset( $m['starts_full'] ) ) $m['starts_full'] = isset( $m['from'] ) ? cftg_an_starts_cover( (string) $m['from'] ) : $m['starts'] > 0;
    $m['conv']       = $m['views']  > 0 ? round( min( $m['submitted'], $m['views'] )  / $m['views']  * 100, 1 ) : 0.0;
    $m['conv_start'] = $m['starts'] > 0 ? round( min( $m['submitted'], $m['starts'] ) / $m['starts'] * 100, 1 ) : 0.0;
    return $m;
}

/** Submissions per day across a window, filled so empty days are still columns. */
function cftg_an_daily( string $from, string $to, string $form = '', string $page = '' ): array {
    $series = cftg_an_day_series( $from, $to, $form, $page );
    $days   = max( 1, (int) round( ( strtotime( $to ) - strtotime( $from ) ) / 86400 ) + 1 );
    $out    = [];
    for ( $i = 0; $i < $days; $i++ ) {
        $d = date( 'Y-m-d', strtotime( "+{$i} days", strtotime( $from ) ) );
        $out[] = [ 'date' => $d, 'day' => date( 'M j', strtotime( $d ) ), 'cnt' => (int) ( $series[ $d ]['submitted'] ?? 0 ) ];
    }
    return $out;
}

/**
 * Per-day visits, starts and submissions across a span, in a few queries.
 *
 * Every history row's impact badge needs two windows; reading the whole span
 * once and summing in PHP keeps that to a handful of queries per badge.
 * Visits and starts are unique sessions per day, so summing days slightly
 * overcounts anyone who came back on another day. Both sides of a comparison
 * are counted the same way, and the compare panel itself uses
 * cftg_an_metrics(), which counts uniquely per window.
 */
function cftg_an_day_series( string $from, string $to, string $form = '', string $page = '' ): array {
    static $cache = [];
    $key = $from . '|' . $to . '|' . $form . '|' . $page;
    if ( isset( $cache[ $key ] ) ) return $cache[ $key ];

    global $wpdb;
    $ev = CFTG_Funnel::table_name();
    $en = CFTG_Entries::table_name();

    $base     = cftg_an_time_sql( $from, $to ) . ' AND ' . cftg_an_form_sql( $form );
    $ev_where = $base . ( $page !== '' ? $wpdb->prepare( ' AND page_url=%s', $page ) : '' );

    $out = [];
    $put = function ( $day, $field, $n ) use ( &$out ) {
        if ( ! isset( $out[ $day ] ) ) $out[ $day ] = [ 'views' => 0, 'starts' => 0, 'submitted' => 0 ];
        $out[ $day ][ $field ] = (int) $n;
    };

    $events = $page !== '' ? "'view','start','submit'" : "'view','start'";
    foreach ( (array) $wpdb->get_results(
        "SELECT DATE(created_at) d, event e, COUNT(DISTINCT session_id) c
         FROM {$ev} WHERE {$ev_where} AND event IN ({$events})
         GROUP BY DATE(created_at), event", ARRAY_A ) as $r ) {
        $field = [ 'view' => 'views', 'start' => 'starts', 'submit' => 'submitted' ][ $r['e'] ] ?? null;
        if ( $field ) $put( $r['d'], $field, $r['c'] );
    }
    /* Site-wide, the entries table is the truth for submissions. */
    if ( $page === '' ) {
        foreach ( (array) $wpdb->get_results(
            "SELECT DATE(created_at) d, COUNT(*) c FROM {$en} WHERE {$base} GROUP BY DATE(created_at)", ARRAY_A ) as $r ) {
            $put( $r['d'], 'submitted', $r['c'] );
        }
    }

    ksort( $out );
    $cache[ $key ] = $out;
    return $out;
}

/**
 * A day with leads but no recorded visit means the visit tracker missed that
 * day: every lead loaded the form first. Visits, not starts, are the test
 * here because the 'start' event only exists since 1.11 (Nov 2026); visits go
 * back to June 2026.
 */
function cftg_an_is_gap_day( array $row ): bool {
    return $row['submitted'] > 0 && $row['views'] === 0;
}

/** Sum a day series between two dates, shaped like cftg_an_metrics() output. */
function cftg_an_sum_days( array $series, string $from, string $to ): array {
    $m = [ 'views' => 0, 'starts' => 0, 'submitted' => 0, 'steps' => [], 'from' => $from, 'to' => $to, 'missed' => 0 ];
    foreach ( $series as $day => $row ) {
        if ( $day < $from || $day > $to ) continue;
        if ( cftg_an_is_gap_day( $row ) ) { $m['missed']++; continue; }
        $m['views']     += $row['views'];
        $m['starts']    += $row['starts'];
        $m['submitted'] += $row['submitted'];
    }
    return cftg_an_with_rates( $m );
}

/** Days in a window that have leads but no recorded visits. */
function cftg_an_gap_days( string $from, string $to, string $form = '', string $page = '' ): array {
    $series = cftg_an_day_series( $from, $to, $form, $page );
    $out = [];
    foreach ( $series as $day => $row ) {
        if ( cftg_an_is_gap_day( $row ) ) $out[] = $day;
    }
    sort( $out );
    if ( count( $out ) < 2 ) return $out;

    /* Inside an outage, a day with nothing recorded at all is part of it:
       counting it changes no rate (all zeros) but keeps one outage one run in
       the label. Days with real tracked visits are never pulled in. */
    $first = strtotime( $out[0] ); $last = strtotime( end( $out ) );
    for ( $t = $first; $t <= $last; $t += 86400 ) {
        $d   = date( 'Y-m-d', $t );
        $row = $series[ $d ] ?? null;
        if ( in_array( $d, $out, true ) ) continue;
        if ( ! $row || ( $row['views'] === 0 && $row['starts'] === 0 && $row['submitted'] === 0 ) ) $out[] = $d;
    }
    sort( $out );
    return $out;
}

/** "22 Nov – 4 Dec" style label for a sorted list of days, runs collapsed. */
function cftg_an_gap_label( array $days ): string {
    if ( ! $days ) return '';
    $runs = []; $start = $prev = $days[0];
    foreach ( array_slice( $days, 1 ) as $d ) {
        if ( $d === date( 'Y-m-d', strtotime( $prev . ' +1 day' ) ) ) { $prev = $d; continue; }
        $runs[] = [ $start, $prev ]; $start = $prev = $d;
    }
    $runs[] = [ $start, $prev ];
    return implode( ', ', array_map( fn( $r ) => $r[0] === $r[1]
        ? date( 'j M', strtotime( $r[0] ) )
        : date( 'j M', strtotime( $r[0] ) ) . ' – ' . date( 'j M', strtotime( $r[1] ) ), $runs ) );
}

/**
 * One form's funnel as rows, with step-to-step conversion and the worst drop
 * flagged. Used by the before/after table, so both sides always have the same
 * rows in the same order.
 */
function cftg_an_funnel_rows( array $m, string $form, bool $with_starts = true ): array {
    $meta   = cftg_funnel_meta()[ $form ] ?? [ 'steps' => 0 ];
    $labels = cftg_funnel_step_labels()[ $form ] ?? [];
    $rows = [ [ 'key' => 'views', 'lbl' => 'Visitor reached the landing page', 'cnt' => $m['views'] ] ];
    /* Left out when starts cover only part of a window: a part-window count
       would make the next step look like more than 100% carried on. */
    if ( $with_starts ) $rows[] = [ 'key' => 'starts', 'lbl' => 'Started the form (first interaction)', 'cnt' => $m['starts'] ];
    for ( $i = 1; $i <= (int) $meta['steps']; $i++ ) {
        $rows[] = [ 'key' => 'step' . $i, 'lbl' => $labels[ $i ] ?? ( 'Step ' . $i ), 'cnt' => $m['steps'][ $i ] ?? 0 ];
    }
    $rows[] = [ 'key' => 'submitted', 'lbl' => 'Submitted form (became a lead)', 'cnt' => $m['submitted'] ];

    $top = (int) ( $rows[0]['cnt'] ?? 0 );
    $worst = -1; $worst_lost = 0;
    foreach ( $rows as $i => $row ) {
        $cnt  = (int) $row['cnt'];
        $prev = $i === 0 ? $cnt : (int) $rows[ $i - 1 ]['cnt'];
        $rows[ $i ]['of_prev'] = $prev > 0 ? round( $cnt / $prev * 100 ) : 0;
        $rows[ $i ]['of_top']  = $top  > 0 ? round( $cnt / $top  * 100 ) : 0;
        $rows[ $i ]['lost']    = $i === 0 ? 0 : max( 0, $prev - $cnt );
        if ( $i > 0 && $rows[ $i ]['lost'] > $worst_lost ) { $worst_lost = $rows[ $i ]['lost']; $worst = $i; }
    }
    return [ $rows, $worst ];
}

/** Whole-range rates, guarded. null = cannot be worked out honestly. */
function cftg_an_rates( array $m ): array {
    $gap_s = $m['submitted'] > 0 && ( $m['starts'] === 0 || $m['submitted'] > $m['starts'] );
    $gap_v = $m['submitted'] > 0 && ( $m['views']  === 0 || $m['submitted'] > $m['views'] );
    return [
        'start' => $gap_s ? null : ( $m['starts'] > 0 ? round( $m['submitted'] / $m['starts'] * 100, 1 ) : 0.0 ),
        'visit' => $gap_v ? null : ( $m['views']  > 0 ? round( $m['submitted'] / $m['views']  * 100, 1 ) : 0.0 ),
        'gap'   => $gap_s || $gap_v,
    ];
}
