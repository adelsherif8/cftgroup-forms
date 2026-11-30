<?php
/**
 * Background retry for leads GoHighLevel could not take right now.
 *
 * A timeout, a rate limit or a 5xx says "not now", not "never" — entry 4949
 * was lost to a cURL timeout alone. Those are retried on WP-Cron about a
 * minute, ten minutes and an hour later, and only then given up on and
 * reported to the team.
 *
 * Nothing here can create a second contact: GoHighLevel's upsert matches on
 * email or phone, so a repeat of a request that quietly succeeded updates the
 * same contact in place. The side effects that are not idempotent — the form
 * tag, the vehicle note, the failure email — are each flagged on the entry
 * once done, and never repeated.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

class CFTG_GHL_Retry {

    const HOOK = 'cftg_ghl_retry';

    /* Roughly a minute, ten minutes, an hour. */
    const DELAYS = [ 60, 600, 3600 ];

    public static function init(): void {
        add_action( self::HOOK, [ __CLASS__, 'run' ], 10, 2 );
    }

    /* Is this worth trying again, or is it the request itself that is wrong?
       http 0 is a transport failure (cURL error 28 and friends). */
    public static function is_temporary( array $result ): bool {
        $code = (int) ( $result['http'] ?? 0 );
        return $code === 0 || $code === 408 || $code === 429 || $code >= 500;
    }

    /* Queue the next attempt. $attempt is 0-based and indexes DELAYS. */
    public static function schedule( int $entry_id, int $attempt = 0 ): bool {
        if ( $entry_id <= 0 || ! isset( self::DELAYS[ $attempt ] ) ) return false;
        $args = [ $entry_id, $attempt ];
        if ( wp_next_scheduled( self::HOOK, $args ) ) return true;   /* already queued */
        return (bool) wp_schedule_single_event( time() + self::DELAYS[ $attempt ], self::HOOK, $args );
    }

    /* Remember what to send, so the retry does not depend on $_POST. */
    public static function remember( int $entry_id, array $form_data, array $payload, string $type, string $typed_phone ): array {
        $form_data['_ghl_retry'] = [
            'payload'     => $payload,
            'type'        => $type,
            'typed_phone' => $typed_phone,
        ];
        return $form_data;
    }

    /* ── The scheduled attempt ── */
    public static function run( $entry_id, $attempt = 0 ): void {
        $entry_id = (int) $entry_id;
        $attempt  = (int) $attempt;
        $entry    = CFTG_Entries::get( $entry_id );
        if ( ! $entry ) return;

        /* Someone (or an earlier attempt) already got it in. */
        if ( ( $entry['ghl_status'] ?? '' ) === 'sent' ) return;

        $data  = json_decode( (string) ( $entry['data'] ?? '' ), true );
        $data  = is_array( $data ) ? $data : [];
        $saved = $data['_ghl_retry'] ?? null;
        if ( ! is_array( $saved ) || empty( $saved['payload'] ) ) return;

        $payload = $saved['payload'];
        $type    = (string) ( $saved['type'] ?? '' );
        $ghl     = new CFTG_GHL_API();
        $result  = $ghl->upsert_contact( $payload );

        $data['_ghl_retry_log'][] = [
            'at'      => current_time( 'mysql' ),
            'attempt' => $attempt + 1,
            'http'    => (int) ( $result['http'] ?? 0 ),
            'message' => (string) ( $result['message'] ?? '' ),
        ];

        if ( $result['success'] ) {
            /* Re-add the form tag so "tag added" workflows fire — once only. */
            if ( empty( $data['_ghl_retagged'] ) && ! empty( $result['contact_id'] ) && ! empty( $payload['tags'] ) ) {
                $retag = $ghl->retag( $result['contact_id'], $payload['tags'] );
                $data['_ghl_retag_http'] = $retag['http'] ?? 0;
                if ( ! empty( $retag['success'] ) ) $data['_ghl_retagged'] = 1;
            }
            /* The vehicle answers note, also once only. */
            if ( $type === 'vehicle_quote_v2' && empty( $data['_ghl_noted'] ) && ! empty( $result['contact_id'] ) ) {
                $note = $ghl->add_note( $result['contact_id'], self::note_from_entry( $entry, $data ) );
                $data['_ghl_note_http'] = $note['http'] ?? 0;
                if ( ! empty( $note['success'] ) ) $data['_ghl_noted'] = 1;
            }
            unset( $data['_ghl_retry'] );
            $data['_ghl_http']     = $result['http'] ?? 0;
            $data['_ghl_response'] = $result['response'] ?? '';
            self::save_data( $entry_id, $data );
            CFTG_Entries::update_ghl_status( $entry_id, 'sent', 'Sent on retry ' . ( $attempt + 1 ) . '. ' . ( $result['message'] ?? '' ) );
            return;
        }

        /* Still failing. Try again if there is an attempt left and the problem
           still looks temporary; a 400 now means the payload itself is wrong,
           and no amount of waiting fixes that. */
        $next = $attempt + 1;
        if ( isset( self::DELAYS[ $next ] ) && self::is_temporary( $result ) ) {
            self::save_data( $entry_id, $data );
            CFTG_Entries::update_ghl_status( $entry_id, 'retrying', 'Attempt ' . ( $attempt + 1 ) . ' failed: ' . ( $result['message'] ?? '' ) );
            self::schedule( $entry_id, $next );
            return;
        }

        /* Out of attempts: tell the team, once. */
        $alerted = ! empty( $data['_ghl_alerted'] );
        if ( ! $alerted ) {
            $data['_ghl_alerted'] = 1;
            do_action( 'cftg_ghl_failed_finally', $entry, $data,
                'Not sent to GoHighLevel after ' . ( $attempt + 1 ) . ' attempts — ' . ( $result['message'] ?? 'unknown error' ) );
        }
        unset( $data['_ghl_retry'] );
        self::save_data( $entry_id, $data );
        CFTG_Entries::update_ghl_status( $entry_id, 'failed', $result['message'] ?? 'Unknown error' );
    }

    private static function save_data( int $entry_id, array $data ): void {
        global $wpdb;
        $wpdb->update(
            CFTG_Entries::table_name(),
            [ 'data' => wp_json_encode( $data ) ],
            [ 'id' => $entry_id ],
            [ '%s' ],
            [ '%d' ]
        );
    }

    /* The same summary the live submission writes, rebuilt from the entry. */
    private static function note_from_entry( array $entry, array $data ): string {
        $lines = [ 'Vehicle quote request' ];
        foreach ( CFTG_VEHICLE_ENTRY_KEYS as $k ) {
            if ( ! empty( $data[ $k ] ) ) {
                $lines[] = ucwords( str_replace( '_', ' ', $k ) ) . ': ' . $data[ $k ];
            }
        }
        $lines[] = 'Phone as typed: ' . ( $entry['phone'] ?? '' );
        return implode( "\n", $lines );
    }
}
