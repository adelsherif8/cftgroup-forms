<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/* Vehicle quote answers, in the order they are asked. Used for the saved entry
   and for the entries screen, so the two can never list different fields. */
if ( ! defined( 'CFTG_VEHICLE_ENTRY_KEYS' ) ) {
    define( 'CFTG_VEHICLE_ENTRY_KEYS', [
        'vehicle_year', 'vehicle_make', 'vehicle_model', 'vehicle_trim',
        'engine_running', 'catalytic_converter', 'has_battery', 'vehicle_mileage',
        'parts_missing', 'whats_missing', 'rim_type', 'pickup_or_dropoff',
        'address', 'city',
    ] );
}

/* ── Hex → rgba() ── */
function cftg_hex_to_rgba( $hex, $opacity = 1.0 ) {
  $hex = ltrim( $hex, '#' );
  if ( strlen( $hex ) === 3 ) {
    $hex = $hex[0].$hex[0].$hex[1].$hex[1].$hex[2].$hex[2];
  }
  $r = hexdec( substr( $hex, 0, 2 ) );
  $g = hexdec( substr( $hex, 2, 2 ) );
  $b = hexdec( substr( $hex, 4, 2 ) );
  return "rgba($r,$g,$b,$opacity)";
}

/* ── Lighten a hex colour ── */
function cftg_lighten_hex( $hex, $amount = 25 ) {
  $hex = ltrim( $hex, '#' );
  if ( strlen( $hex ) === 3 ) {
    $hex = $hex[0].$hex[0].$hex[1].$hex[1].$hex[2].$hex[2];
  }
  $r = min( 255, hexdec( substr( $hex, 0, 2 ) ) + $amount );
  $g = min( 255, hexdec( substr( $hex, 2, 2 ) ) + $amount );
  $b = min( 255, hexdec( substr( $hex, 4, 2 ) ) + $amount );
  return sprintf( '#%02x%02x%02x', $r, $g, $b );
}

/* ── Default design per form ── */
function cftg_design_defaults( $form_type ) {
  $all = [
    'vehicle_quote' => [
      'bg_image'        => '',
      'overlay_color_l' => '#0a0a0a',
      'overlay_color_r' => '#0f1520',
      'overlay_opacity' => 75,
      'accent_color'    => '#f7b500',
      'badge'           => 'Free Quote',
      'title'           => 'Earn Money on Your',
      'title_accent'    => 'Scrap or Used Vehicle',
      'desc'            => "At CFT Recycling, we've made selling your car simple and hassle-free. Get a cash offer in minutes.",
      'feat_1'          => 'Free towing included',
      'feat_2'          => 'Same-day quotes',
      'feat_3'          => 'Cash on the spot',
      'feat_4'          => 'Zero paperwork',
      'phone'           => '613-831-2900',
      'hours'           => 'Mon–Fri 8am–4pm',
    ],
    'scrap_metal' => [
      'bg_image'             => '',
      'overlay_color_l'      => '#0a0a0a',
      'overlay_color_r'      => '#0f1520',
      'overlay_opacity'      => 75,
      'accent_color'         => '#f7b500',
      'badge'                => 'Instant Offer',
      'title'                => 'Earn Money for Your',
      'title_accent'         => 'Scrap Metal',
      'desc'                 => 'At CFT Recycling, turning your scrap metal into cash is quick and easy. Drop off your materials and get paid on the spot.',
      'feat_1'               => 'Top market prices',
      'feat_2'               => 'Multiple locations',
      'feat_3'               => 'Cash on the spot',
      'feat_4'               => 'All metals accepted',
      'phone'                => '613-831-2900',
      'hours'                => 'Mon–Fri 8am–4pm',
      'scrap_price_list_url' => '',
    ],
    'bin_estimate' => [
      'bg_image'        => '',
      'overlay_color_l' => '#0a0a0a',
      'overlay_color_r' => '#0f1520',
      'overlay_opacity' => 75,
      'accent_color'    => '#f7b500',
      'badge'           => 'Free Estimate',
      'title'           => 'Get Your',
      'title_accent'    => 'Bin Dumpster Estimate',
      'desc'            => "At CFT Recycling, we make renting a dumpster fast and friendly. Choose your bin size and we'll handle the rest.",
      'feat_1'          => 'Prompt delivery',
      'feat_2'          => 'Competitive pricing',
      'feat_3'          => 'Eco-responsible disposal',
      'feat_4'          => 'Commercial & residential',
      'phone'           => '613-831-2900',
      'hours'           => 'Mon–Fri 8am–4pm',
    ],
  ];
  return $all[ $form_type ] ?? [];
}

/* ── Get merged design (saved + defaults) ── */
/* One-time: move forms still showing the old 8am–6pm hours to the new 8am–4pm. */
add_action( 'init', function () {
  if ( get_option( 'cftg_hours_8to4' ) ) return;
  foreach ( [ 'vehicle_quote', 'vehicle_quote_v2', 'scrap_metal', 'bin_estimate' ] as $ft ) {
    $saved = get_option( "cftg_design_{$ft}" );
    if ( is_array( $saved ) && isset( $saved['hours'] ) && stripslashes( $saved['hours'] ) === 'Mon–Fri 8am–6pm' ) {
      $saved['hours'] = 'Mon–Fri 8am–4pm';
      update_option( "cftg_design_{$ft}", $saved );
    }
  }
  update_option( 'cftg_hours_8to4', 1 );
} );

/* One-time: move forms still on the old default accent (#eeae00) to the CFT
   brand yellow (#f7b500). A colour someone picked on purpose is left alone. */
add_action( 'init', function () {
  if ( get_option( 'cftg_accent_brand_yellow' ) ) return;
  foreach ( [ 'vehicle_quote', 'vehicle_quote_v2', 'scrap_metal', 'bin_estimate' ] as $ft ) {
    $saved = get_option( "cftg_design_{$ft}" );
    if ( is_array( $saved ) && isset( $saved['accent_color'] ) && strtolower( trim( $saved['accent_color'] ) ) === '#eeae00' ) {
      $saved['accent_color'] = '#f7b500';
      update_option( "cftg_design_{$ft}", $saved );
    }
  }
  update_option( 'cftg_accent_brand_yellow', 1 );
} );

function cftg_get_design( $form_type ) {
  $saved = get_option( "cftg_design_{$form_type}", [] );
  $merged = wp_parse_args( $saved, cftg_design_defaults( $form_type ) );
  /* Strip lingering slashes from values saved before the wp_unslash fix
     (e.g. "we\'ll" → "we'll"). */
  foreach ( $merged as $k => $v ) {
    if ( is_string( $v ) ) $merged[ $k ] = stripslashes( $v );
  }
  return $merged;
}

/* ── Build inline style strings for a section ── */
function cftg_section_styles( $form_type ) {
  $d       = cftg_get_design( $form_type );
  $accent  = sanitize_hex_color( $d['accent_color'] ) ?: '#f7b500';
  $acc_l   = cftg_lighten_hex( $accent, 20 );
  $acc_dim = cftg_hex_to_rgba( $accent, 0.10 );
  $acc_soft= cftg_hex_to_rgba( $accent, 0.08 );
  $acc_bdr = cftg_hex_to_rgba( $accent, 0.30 );

  $op   = max( 0, min( 100, intval( $d['overlay_opacity'] ) ) ) / 100;
  $op_r = round( $op * 0.45, 2 );

  $l_rgba = cftg_hex_to_rgba( $d['overlay_color_l'], $op );
  $r_rgba = cftg_hex_to_rgba( $d['overlay_color_r'], $op_r );

  $bg_img = $d['bg_image'] ? 'background-image:url(' . esc_url( $d['bg_image'] ) . ');' : '';

  return [
    'section' => $bg_img . "--cftg-gold:{$accent};--cftg-gold-l:{$acc_l};--cftg-gold-dim:{$acc_dim};--cftg-gold-soft:{$acc_soft};--cftg-gold-border:{$acc_bdr};",
    'overlay' => "background:linear-gradient(to right,{$l_rgba},{$r_rgba});",
  ];
}

/* ── Phone → E.164, or '' when there is no usable number ──────
   A real lead was lost because the browser wrapped a perfectly good +1 number
   in invisible bidi marks (U+202A … U+202C) and GoHighLevel answered
   "Invalid country calling code". Nothing visible was wrong with it.

   Everything the visitor cannot see is removed first, then the number is
   rebuilt from its digits. Returns '' rather than a guess, so a junk value is
   left out of the payload instead of poisoning the whole contact. The entry
   always keeps what was actually typed. */
function cftg_normalize_phone( $raw ): string {
    $s = (string) $raw;
    if ( trim( $s ) === '' ) return '';

    /* Invalid UTF-8 makes every /u pattern below return null, so fall back to
       plain ASCII before doing anything else. */
    if ( ! preg_match( '//u', $s ) ) {
        $s = (string) preg_replace( '/[^\x20-\x7E]/', '', $s );
        if ( $s === '' ) return '';
    }

    /* Invisible characters: bidi embedding and isolates (U+202A-202E,
       U+2066-2069), zero-width spaces and marks (U+200B-200F), BOM (U+FEFF),
       soft hyphen (U+00AD) and any other control or format character. */
    $out = preg_replace( '/[\p{Cc}\p{Cf}]/u', '', $s );
    if ( $out !== null ) $s = $out;

    /* Every flavour of non-breaking or exotic space → a plain space. */
    $out = preg_replace( '/[\x{00A0}\x{1680}\x{2000}-\x{200A}\x{202F}\x{205F}\x{3000}]/u', ' ', $s );
    if ( $out !== null ) $s = $out;

    /* Full-width digits and plus (phones pasted from some keyboards). */
    $s = strtr( $s, [
        '＋' => '+', '０' => '0', '１' => '1', '２' => '2', '３' => '3', '４' => '4',
        '５' => '5', '６' => '6', '７' => '7', '８' => '8', '９' => '9',
    ] );

    /* An extension must not join the number: "555-0123 ext 4" is not an
       11-digit number. Only treated as an extension once a plausible number
       already sits in front of it, so "fax 6135550123" keeps its digits. */
    if ( preg_match( '/^(.*?)\s*(?:ext\.?|extension|x|#)\s*\d{1,6}\s*$/iu', $s, $m ) ) {
        $before = (string) preg_replace( '/\D+/', '', $m[1] );
        if ( strlen( $before ) >= 7 ) $s = $m[1];
    }

    /* "+" is only meaningful at the front — after the invisible characters
       are gone, which is exactly what went wrong with entry 5138. */
    $plus   = ( substr( ltrim( $s ), 0, 1 ) === '+' );
    $digits = (string) preg_replace( '/\D+/', '', $s );
    if ( $digits === '' ) return '';

    /* 00 is the international prefix dialled outside North America. */
    if ( ! $plus && substr( $digits, 0, 2 ) === '00' ) {
        $digits = substr( $digits, 2 );
        $plus   = true;
    }

    if ( ! $plus ) {
        if ( strlen( $digits ) === 10 ) {
            $digits = '1' . $digits;                      /* local North American */
        } elseif ( strlen( $digits ) === 11 && $digits[0] === '1' ) {
            /* already 1XXXXXXXXXX */
        }
    }

    /* Anything outside E.164's own limits is not a phone number. */
    $len = strlen( $digits );
    if ( $len < 10 || $len > 15 ) return '';

    return '+' . $digits;
}
