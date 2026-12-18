<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/*
 * French versions of the forms.
 *
 * The templates stay in English. When a form is shown in French, its rendered
 * HTML goes through cftg_translate_html(), which swaps visible text (text
 * between tags and placeholders) for the French below. Answer values
 * (value="…") are never touched, so leads reach GHL, the entries screen and
 * the trackers exactly as English leads do.
 *
 * A form is French when the shortcode has lang="fr", or when it sits on a
 * page under /fr/ and no lang is given.
 */

function cftg_form_lang( $atts ) {
  $atts = is_array( $atts ) ? $atts : [];
  if ( ! empty( $atts['lang'] ) ) return strtolower( substr( (string) $atts['lang'], 0, 2 ) ) === 'fr' ? 'fr' : 'en';
  $path = (string) wp_parse_url( $_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH );
  return strpos( $path, '/fr/' ) === 0 ? 'fr' : 'en';
}

function cftg_fr_strings() {
  $fr = [
    /* Left panel: vehicle */
    'Free Quote'            => 'Devis gratuit',
    'Earn Money on Your'    => "Obtenez de l'argent pour votre",
    'Scrap or Used Vehicle' => 'véhicule usagé ou à la ferraille',
    "At CFT Recycling, we've made selling your car simple and hassle-free. Get a cash offer in minutes." =>
      "Chez CFT Recycling, vendre votre voiture est simple et sans tracas. Obtenez une offre en argent comptant en quelques minutes.",
    'Free towing included'  => 'Remorquage gratuit inclus',
    'Same-day quotes'       => 'Devis le jour même',
    'Cash on the spot'      => 'Argent comptant sur place',
    'Zero paperwork'        => 'Aucune paperasse',
    'Mon–Fri 8am–4pm'       => 'Lun–ven 8 h – 16 h',

    /* Left panel: scrap metal */
    'Instant Offer'         => 'Offre instantanée',
    'Earn Money for Your'   => "Obtenez de l'argent pour votre",
    'Scrap Metal'           => 'ferraille',
    'At CFT Recycling, turning your scrap metal into cash is quick and easy. Drop off your materials and get paid on the spot.' =>
      'Chez CFT Recycling, transformer votre ferraille en argent est simple et rapide. Déposez vos matériaux et soyez payé sur place.',
    'Top market prices'     => 'Meilleurs prix du marché',
    'Multiple locations'    => 'Plusieurs emplacements',
    'All metals accepted'   => 'Tous les métaux acceptés',

    /* Left panel: bin */
    'Free Estimate'         => 'Estimation gratuite',
    'Get Your'              => 'Obtenez votre',
    'Bin Dumpster Estimate' => 'estimation de conteneur',
    "At CFT Recycling, we make renting a dumpster fast and friendly. Choose your bin size and we'll handle the rest." =>
      "Chez CFT Recycling, louer un conteneur est simple et rapide. Choisissez la taille de votre conteneur et on s'occupe du reste.",
    'Prompt delivery'          => 'Livraison rapide',
    'Competitive pricing'      => 'Prix compétitifs',
    'Eco-responsible disposal' => 'Élimination écoresponsable',
    'Commercial & residential' => 'Commercial et résidentiel',

    /* Shared buttons and contact step */
    'Back'                  => 'Retour',
    'Continue'              => 'Continuer',
    'Get My Estimate'       => 'Obtenir mon estimation',
    'Get My Quote'          => 'Obtenir mon devis',
    'Get My Offer'          => 'Obtenir mon offre',
    'Yes'                   => 'Oui',
    'No'                    => 'Non',
    'Postal Code'           => 'Code postal',
    'Almost there!'         => 'Vous y êtes presque!',
    'Enter your contact details to receive your quote'    => 'Entrez vos coordonnées pour recevoir votre devis',
    'Enter your contact details to receive your estimate' => 'Entrez vos coordonnées pour recevoir votre estimation',
    'First Name'            => 'Prénom',
    'Last Name'             => 'Nom',
    'Email Address'         => 'Adresse courriel',
    'Phone Number'          => 'Numéro de téléphone',
    'Not sure'              => 'Je ne sais pas',
    'Other'                 => 'Autre',

    /* Vehicle steps */
    'Tell us about your vehicle'                         => 'Parlez-nous de votre véhicule',
    'Year, make and model — takes 60 seconds'            => 'Année, marque et modèle — 60 secondes',
    'Vehicle Year'                                       => 'Année du véhicule',
    'Vehicle Make'                                       => 'Marque du véhicule',
    'Vehicle Model'                                      => 'Modèle du véhicule',
    'Is the engine running?'                             => 'Le moteur fonctionne-t-il?',
    'Let us know the current condition of your vehicle'  => "Dites-nous dans quel état est votre véhicule",
    'Are parts missing?'                                 => 'Manque-t-il des pièces?',
    'This helps us give you the most accurate quote'     => 'Cela nous aide à vous donner le devis le plus précis',
    "What's missing?"                                    => 'Que manque-t-il?',
    'What is the postal code of the pick-up location?'   => 'Quel est le code postal du lieu de ramassage?',
    'Enter your postal code so we can arrange pick-up'   => 'Entrez votre code postal pour que nous puissions organiser le ramassage',
    'Quote Request Sent!'                                => 'Demande de devis envoyée!',
    'Our team will review your vehicle details and reach out with a cash quote shortly.' =>
      'Notre équipe examinera les détails de votre véhicule et vous contactera sous peu avec une offre en argent comptant.',

    /* Scrap metal steps */
    'What do you need to scrap?'                          => 'Que voulez-vous recycler?',
    'Select all that apply — takes 60 seconds'            => 'Sélectionnez tout ce qui s’applique — 60 secondes',
    'Copper'                                              => 'Cuivre',
    'Non-Ferrous'                                         => 'Non ferreux',
    'Brass'                                               => 'Laiton',
    'Radiator'                                            => 'Radiateur',
    'Mixed'                                               => 'Mixte',
    'Stainless and Zinc'                                  => 'Acier inoxydable et zinc',
    'Wire'                                                => 'Fil',
    'Appliances & Electronics'                            => 'Électroménagers et électronique',
    'E-Scrap'                                             => 'Déchets électroniques',
    'Ferrous / Steel'                                     => 'Ferreux / acier',
    'Ferrous'                                             => 'Ferreux',
    'Heavy Machinery / Equipment'                         => 'Machinerie lourde / équipement',
    'Industrial'                                          => 'Industriel',
    'Other (please specify)'                              => 'Autre (veuillez préciser)',
    'Not sure what your metal is worth?'                  => 'Vous ne savez pas ce que vaut votre métal?',
    'See our live price list →'                           => 'Voir notre liste de prix →',
    'Roughly how much do you have?'                       => 'Environ quelle quantité avez-vous?',
    "Just a rough estimate — we'll confirm at pickup or drop-off" => 'Une estimation suffit — nous confirmerons au ramassage ou au dépôt',
    'Bag / Trunk-load'                                    => 'Sac / coffre de voiture',
    'Pickup-load'                                         => 'Camionnette',
    'Trailer / Van-load'                                  => 'Remorque / fourgonnette',
    'Multiple loads / Industrial'                         => 'Plusieurs chargements / industriel',
    "I'll need help estimating"                           => "J'ai besoin d'aide pour estimer",
    'I know the exact weight'                             => 'Je connais le poids exact',
    'Enter your weight below'                             => 'Entrez votre poids ci-dessous',
    'Exact weight'                                        => 'Poids exact',
    'Where are you located?'                              => 'Où êtes-vous situé?',
    'Enter your postal code so we can serve you better'   => 'Entrez votre code postal pour que nous puissions mieux vous servir',
    'Offer Request Sent!'                                 => "Demande d'offre envoyée!",
    'Our team will review your scrap metal details and reach out with a cash offer shortly.' =>
      'Notre équipe examinera les détails de votre ferraille et vous contactera sous peu avec une offre en argent comptant.',

    /* Bin steps */
    'What do you need to dispose?'                        => 'De quoi devez-vous vous débarrasser?',
    'Garbage'                                             => 'Déchets',
    'Metal'                                               => 'Métal',
    'Construction Debris'                                 => 'Débris de construction',
    'Dirt'                                                => 'Terre',
    'Concrete'                                            => 'Béton',
    'When do you need your bin?'                          => 'Quand avez-vous besoin de votre conteneur?',
    'Pick your preferred delivery date'                   => 'Choisissez votre date de livraison',
    'Delivery Date'                                       => 'Date de livraison',
    'How long do you need the bin for?'                   => 'Pour combien de temps avez-vous besoin du conteneur?',
    'Select the rental duration'                          => 'Choisissez la durée de location',
    'One day'                                             => 'Une journée',
    'Couple of days'                                      => 'Quelques jours',
    'One week'                                            => 'Une semaine',
    'Couple of weeks'                                     => 'Quelques semaines',
    'More than a month'                                   => "Plus d'un mois",
    'What size do you need?'                              => 'De quelle taille avez-vous besoin?',
    'Select your bin size'                                => 'Choisissez la taille du conteneur',
    'Not sure — help me decide'                           => 'Je ne sais pas — aidez-moi à choisir',
    'Where would you like the bin delivered?'             => 'Où voulez-vous que le conteneur soit livré?',
    'Enter your postal code for an accurate estimate'     => 'Entrez votre code postal pour une estimation précise',
    'Estimate Request Sent!'                              => "Demande d'estimation envoyée!",
    'Our team will review your request and reach out with a personalized dumpster estimate shortly.' =>
      'Notre équipe examinera votre demande et vous contactera sous peu avec une estimation personnalisée.',

    /* Placeholders */
    'e.g. Engine, catalytic converter, tires…'            => 'ex. moteur, convertisseur catalytique, pneus…',
    'e.g. M5V 3A8'                                        => 'ex. J9H 5E1',
    'e.g. 850'                                            => 'ex. 850',
    'John'                                                => 'Jean',
    'Smith'                                               => 'Tremblay',
    'john@example.com'                                    => 'jean@exemple.com',

    /* Bin sizes */
    '10ft × 8ft × 4ft'   => '10 pi × 8 pi × 4 pi',
    '20ft × 8ft × 3.5ft' => '20 pi × 8 pi × 3,5 pi',
    '22ft × 8ft × 5ft'   => '22 pi × 8 pi × 5 pi',
    '23ft × 8ft × 7ft'   => '23 pi × 8 pi × 7 pi',
    '10 yd' => '10 vg', '20 yd' => '20 vg', '30 yd' => '30 vg', '40 yd' => '40 vg',
  ];
  /* French spacing: a no-break space before ? and ! */
  return array_map( function ( $v ) { return preg_replace( '/\s?([?!])/u', "\u{00A0}$1", $v ); }, $fr );
}

/* Swap visible English text for French. Leaves value="…" and every other
   attribute alone, so submitted answers stay in English. */
function cftg_translate_html( $html ) {
  $fr = cftg_fr_strings();

  $html = preg_replace_callback( '/>([^<>]+)</u', function ( $m ) use ( $fr ) {
    $raw  = $m[1];
    $text = trim( preg_replace( '/\s+/u', ' ', html_entity_decode( $raw, ENT_QUOTES, 'UTF-8' ) ) );
    if ( $text === '' || ! isset( $fr[ $text ] ) ) return $m[0];
    preg_match( '/^\s*/u', $raw, $lead );
    preg_match( '/\s*$/u', $raw, $trail );
    return '>' . $lead[0] . esc_html( $fr[ $text ] ) . $trail[0] . '<';
  }, $html );

  $html = preg_replace_callback( '/placeholder="([^"]*)"/u', function ( $m ) use ( $fr ) {
    $text = html_entity_decode( $m[1], ENT_QUOTES, 'UTF-8' );
    return isset( $fr[ $text ] ) ? 'placeholder="' . esc_attr( $fr[ $text ] ) . '"' : $m[0];
  }, $html );

  /* Tells forms.js to show its messages in French */
  return preg_replace( '/class="cftg-wrap"/', 'class="cftg-wrap" data-lang="fr"', $html, 1 );
}

/* Used by the shortcodes: render a template, in French when asked. */
function cftg_render_form( $template, $atts ) {
  ob_start();
  include CFTG_DIR . 'templates/' . $template;
  $html = ob_get_clean();
  return cftg_form_lang( $atts ) === 'fr' ? cftg_translate_html( $html ) : $html;
}
