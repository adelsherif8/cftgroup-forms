( function () {
  'use strict';

  /* ── Funnel tracking ──
     Persistent session ID lives in localStorage so we can re-identify
     the same visitor across page reloads in the same browser. */
  function getSessionId() {
    try {
      let id = localStorage.getItem( 'cftg_session_id' );
      if ( ! id ) {
        id = 'cftg-' + Date.now().toString( 36 ) + '-' +
             Math.random().toString( 36 ).slice( 2, 10 );
        localStorage.setItem( 'cftg_session_id', id );
      }
      return id;
    } catch ( e ) {
      return 'cftg-anon-' + Math.floor( Math.random() * 1e9 );
    }
  }
  function track( formType, event, step ) {
    try {
      const d = new FormData();
      d.append( 'action',    'cftg_track' );
      d.append( 'session',   getSessionId() );
      d.append( 'form_type', formType );
      d.append( 'event',     event );
      d.append( 'step',      String( step || 0 ) );
      d.append( 'page_id',   String( ( window.cftgData && cftgData.pageId ) || 0 ) );
      d.append( 'page_url',  window.location.origin + window.location.pathname );
      /* Fire-and-forget. Keep alive so it survives navigation. */
      fetch( cftgData.ajaxUrl, { method: 'POST', body: d, keepalive: true } ).catch( () => {} );
    } catch ( e ) {}
  }

  /* ── Claude Bridge visit tracker ──
     window.cbTrack exists only when the bridge put it on the page (it is
     off for logged-in editors). Every call is guarded and swallowed: a
     tracking problem must never touch the form. */
  function cbDef( layout ) {
    try { return ( window.cftgData && cftgData.cbForms && cftgData.cbForms[ layout ] ) || null; } catch ( e ) { return null; }
  }
  function cb( ev, data ) {
    try { if ( window.cbTrack ) window.cbTrack( ev, data ); } catch ( e ) {}
  }
  function cbSid() {
    try { return window.cbSid ? String( window.cbSid() || '' ) : ''; } catch ( e ) { return ''; }
  }

  /* ── Phone clicks ──
     Most visitors on a phone call rather than fill anything in, so a tap on a
     tel: link is a conversion too. Tracked on every page, form or not, and
     never allowed to delay the call itself. */
  document.addEventListener( 'click', function ( e ) {
    const link = e.target && e.target.closest ? e.target.closest( 'a[href^="tel:"]' ) : null;
    if ( ! link ) return;
    const form = link.closest( '.cftg-wrap' );
    track( form ? form.dataset.formType : 'site', 'call', 0 );
  }, true );


  /* ── Invisible characters in phone fields ──
     Some keyboards and some copy-paste wrap a number in bidi marks or
     zero-width spaces. They look like nothing, they count as nothing, and
     GoHighLevel rejected a real lead over them ("Invalid country calling
     code"). Cleaned here as a convenience; the server cleans it properly. */
  const CFTG_INVISIBLE = /[­​-‏‪-‮⁠-⁤⁦-⁩﻿]/g;
  function cftgCleanPhone( v ) {
    return String( v == null ? '' : v ).replace( CFTG_INVISIBLE, '' ).replace( /[  ]/g, ' ' ).trim();
  }
  function cftgWatchPhones( root ) {
    const scrub = e => {
      const el = e.target;
      if ( ! el || el.tagName !== 'INPUT' ) return;
      if ( el.type !== 'tel' && el.name !== 'phone' ) return;
      const cleaned = cftgCleanPhone( el.value );
      if ( cleaned !== el.value ) el.value = cleaned;
    };
    root.addEventListener( 'input', scrub );
    root.addEventListener( 'change', scrub );
    /* paste lands in the field after this tick */
    root.addEventListener( 'paste', e => setTimeout( () => scrub( e ), 0 ) );
  }

  /* French text for forms shown with data-lang="fr" (see includes/i18n.php) */
  const CFTG_FR = {
    'Please fill in all required fields.': 'Veuillez remplir tous les champs obligatoires.',
    'Please enter a valid phone number, like 613-555-0123.': 'Veuillez entrer un numéro de téléphone valide, comme 819-555-0123.',
    'Please enter a valid email address, like name@example.com.': 'Veuillez entrer une adresse courriel valide, comme nom@exemple.com.',
    'Please make a selection before continuing.': 'Veuillez faire un choix avant de continuer.',
    'Please select at least one option.': 'Veuillez sélectionner au moins une option.',
    'Something went wrong. Please try again.': "Une erreur s'est produite. Veuillez réessayer.",
    'Network error. Please try again.': 'Erreur de connexion. Veuillez réessayer.',
    'Submission failed. Please try again or call us.': "L'envoi a échoué. Veuillez réessayer ou nous appeler.",
    'Please slow down.': 'Veuillez patienter un instant.',
    'Security check failed.': 'La vérification de sécurité a échoué. Veuillez recharger la page.',
    'Sending…': 'Envoi…',
    'Submit': 'Envoyer',
  };

  class CftgForm {
    constructor( wrap ) {
      this.wrap     = wrap;
      this.formType = wrap.dataset.formType;
      this.total    = parseInt( wrap.dataset.total, 10 );
      this.current  = 1;
      this._seenSteps = new Set();

      this.progFill  = wrap.querySelector( '.cftg-prog-fill' );
      this.progPct   = wrap.querySelector( '.cftg-pct-label' );
      this.errorEl   = wrap.querySelector( '.cftg-error-msg' );

      const def    = cbDef( 'form:' + this.formType );
      this.cbVer   = def ? def.ver : '';
      this.cbSteps = def ? def.steps : {};

      this._bind();
      cftgWatchPhones( this.wrap );
      this._refresh();

      /* Visit tracker: shown on this page load (every load, no de-dupe) */
      cb( 'form_view', { form: this.formType, ver: this.cbVer } );

      /* Funnel: form rendered = landing page visit.
         Step 1 fires only when the user actually engages (focus or click). */
      track( this.formType, 'view', 0 );
      const firstStep = () => {
        /* 'start' = they actually engaged, as opposed to just loading the page */
        try {
          if ( ! sessionStorage.getItem( 'cftg_started_' + this.formType ) ) {
            sessionStorage.setItem( 'cftg_started_' + this.formType, '1' );
            track( this.formType, 'start', 0 );
          }
        } catch ( err ) { track( this.formType, 'start', 0 ); }
        cb( 'form_start', { form: this.formType, ver: this.cbVer } );
        this._cbStep( 1 );
        this._trackStep( 1 );
        this.wrap.removeEventListener( 'focusin', firstStep );
        this.wrap.removeEventListener( 'click',   firstStep );
        this.wrap.removeEventListener( 'change',  firstStep );
      };
      this.wrap.addEventListener( 'focusin', firstStep );
      this.wrap.addEventListener( 'click',   firstStep );
      this.wrap.addEventListener( 'change',  firstStep );
    }

    /* ── Visit tracker helpers ── */
    _cbKey( n ) {
      return ( this.cbSteps && this.cbSteps[ n ] ) || ( 'step_' + n );
    }
    /* Every time a step is reached, going back included */
    _cbStep( n ) {
      cb( 'step', { form: this.formType, ver: this.cbVer, step: this._cbKey( n ), step_n: n } );
    }
    /* What was picked on a choice step. Option values only, never typed text. */
    _cbAnswer( n, answer ) {
      if ( ! answer ) return;
      cb( 'answer', { form: this.formType, ver: this.cbVer, step: this._cbKey( n ), step_n: n, answer: answer } );
    }

    _trackStep( n ) {
      if ( this._seenSteps.has( n ) ) return;
      this._seenSteps.add( n );
      track( this.formType, 'step', n );
    }

    /* ── Step visibility ── */
    _showStep( n ) {
      this.wrap.querySelectorAll( '.cftg-step' ).forEach( s => {
        s.classList.toggle( 'active', parseInt( s.dataset.step, 10 ) === n );
      } );
    }

    _refresh() {
      const isSuccess = this.current > this.total;
      this._showStep( isSuccess ? this.total + 1 : this.current );

      const pct = isSuccess ? 100 : Math.round( ( ( this.current - 1 ) / this.total ) * 100 );
      if ( this.progFill ) this.progFill.style.width = pct + '%';
      if ( this.progPct )  this.progPct.textContent  = pct + '%';
    }

    /* ── Navigation ── */
    next() {
      if ( ! this._validate() ) return;
      if ( this.current < this.total ) {
        /* Checkbox steps are answered when they are left, all picks at once */
        try {
          const step = this.wrap.querySelector( `.cftg-step[data-step="${ this.current }"]` );
          const picked = step ? Array.from( step.querySelectorAll( '.cftg-grid input[type="checkbox"]:checked' ) ).map( c => c.value ) : [];
          if ( picked.length ) this._cbAnswer( this.current, picked.join( ', ' ) );
        } catch ( e ) {}
        this.current++;
        this._refresh();
        this._cbStep( this.current );
        this._trackStep( this.current );
        this._scrollTop();
      }
    }

    back() {
      if ( this.current > 1 ) {
        this.current--;
        this._refresh();
        this._cbStep( this.current );
        this._scrollTop();
      }
    }

    _scrollTop() {
      this.wrap.scrollIntoView( { behavior: 'smooth', block: 'nearest' } );
    }

    /* ── Validation ── */
    _validate() {
      const step = this.wrap.querySelector( `.cftg-step[data-step="${ this.current }"]` );
      if ( ! step ) return true;

      for ( const inp of step.querySelectorAll( 'input[required], select[required], textarea[required]' ) ) {
        /* Skip required inputs hidden inside a collapsed conditional block */
        if ( inp.offsetParent === null ) continue;
        if ( ! inp.value.trim() ) {
          this._showError( 'Please fill in all required fields.' );
          inp.focus();
          return false;
        }
      }

      /* GHL rejects the whole lead if the phone isn't a real number */
      for ( const inp of step.querySelectorAll( 'input[name="phone"]' ) ) {
        if ( inp.offsetParent === null || ! inp.value.trim() ) continue;
        inp.value = cftgCleanPhone( inp.value );
        const digits = inp.value.replace( /\D/g, '' );
        if ( digits.length < 10 || digits.length > 15 ) {
          this._showError( 'Please enter a valid phone number, like 613-555-0123.' );
          inp.focus();
          return false;
        }
      }

      /* GHL rejects the whole lead if the email isn't a real address */
      for ( const inp of step.querySelectorAll( 'input[type="email"]' ) ) {
        if ( inp.offsetParent === null || ! inp.value.trim() ) continue;
        if ( ! /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test( inp.value.trim() ) ) {
          this._showError( 'Please enter a valid email address, like name@example.com.' );
          inp.focus();
          return false;
        }
      }

      /* Required radio groups (at least one option must be selected) */
      const radios = step.querySelectorAll( 'input[type="radio"]' );
      const radioNames = new Set();
      radios.forEach( r => radioNames.add( r.name ) );
      for ( const name of radioNames ) {
        const checked = step.querySelector( `input[type="radio"][name="${ name }"]:checked` );
        if ( ! checked ) {
          this._showError( 'Please make a selection before continuing.' );
          return false;
        }
      }

      const checkboxes = step.querySelectorAll( '.cftg-grid input[type="checkbox"]' );
      if ( checkboxes.length && ! Array.from( checkboxes ).some( cb => cb.checked ) ) {
        this._showError( 'Please select at least one option.' );
        return false;
      }

      this._clearError();
      return true;
    }

    _t( s ) {
      return ( this.wrap.dataset.lang === 'fr' && CFTG_FR[ s ] ) || s;
    }

    _showError( msg ) {
      if ( this.errorEl ) { this.errorEl.textContent = this._t( msg ); this.errorEl.style.display = 'block'; }
      /* Validation errors and failed submits alike. The message is ours, never the visitor's input. */
      cb( 'error', { form: this.formType, ver: this.cbVer, step: this._cbKey( Math.min( this.current, this.total ) ), error: msg } );
    }
    _clearError() {
      if ( this.errorEl ) { this.errorEl.textContent = ''; this.errorEl.style.display = 'none'; }
    }

    /* Fetch a fresh nonce so cached pages with a stale nonce still submit */
    _freshNonce() {
      const d = new FormData();
      d.append( 'action', 'cftg_get_nonce' );
      return fetch( cftgData.ajaxUrl, { method: 'POST', body: d, cache: 'no-store' } )
        .then( r => r.json() )
        .then( res => ( res && res.success && res.data && res.data.nonce ) ? res.data.nonce : cftgData.nonce )
        .catch( () => cftgData.nonce );
    }

    /* ── Submit ── */
    submit() {
      if ( ! this._validate() ) return;

      const btn = this.wrap.querySelector( '.cftg-btn-submit' );
      if ( btn ) { btn.disabled = true; btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> ' + this._t( 'Sending…' ); }

      this._freshNonce().then( nonce => {
        const data = new FormData();
        data.append( 'action',    'cftg_submit' );
        data.append( 'nonce',     nonce );
        data.append( 'form_type', this.formType );

        this.wrap.querySelectorAll( 'input, select, textarea' ).forEach( el => {
          if ( ! el.name ) return;
          if ( el.type === 'checkbox' )      { if ( el.checked ) data.append( el.name, el.value ); }
          else if ( el.type === 'radio' )    { if ( el.checked ) data.set( el.name, el.value ); }
          else                               { data.set( el.name, el.value ); }
        } );

        appendUtms( data );
        /* Visit id + form version, so the server can close the visit with the entry */
        try { data.set( 'cb_sid', cbSid() ); data.set( 'cb_ver', this.cbVer || '' ); } catch ( e ) {}
        try { data.set( 'src', sessionStorage.getItem( 'lead_src' ) || '' ); } catch ( e ) {} /* traffic source of this visit */

        return fetch( cftgData.ajaxUrl, { method: 'POST', body: data } );
      } )
        .then( r => r.json() )
        .then( res => {
          if ( res.success ) {
            track( this.formType, 'submit', 0 );
            this.current = this.total + 1;
            this._refresh();
          } else {
            this._showError( res.data?.message || 'Something went wrong. Please try again.' );
            if ( btn ) { btn.disabled = false; btn.innerHTML = this._t( 'Submit' ) + ' <i class="fa-solid fa-paper-plane"></i>'; }
          }
        } )
        .catch( () => {
          this._showError( 'Network error. Please try again.' );
          if ( btn ) { btn.disabled = false; btn.innerHTML = this._t( 'Submit' ) + ' <i class="fa-solid fa-paper-plane"></i>'; }
        } );
    }

    /* ── Event binding ── */
    _bind() {
      this.wrap.addEventListener( 'click', e => {
        if ( e.target.closest( '.cftg-btn-next' ) )   this.next();
        if ( e.target.closest( '.cftg-btn-back' ) )   this.back();
        if ( e.target.closest( '.cftg-btn-submit' ) ) this.submit();
      } );

      this.wrap.addEventListener( 'change', e => {
        const el = e.target;

        /* Visit tracker: a radio pick is the answer to its step */
        if ( el.type === 'radio' && el.checked ) {
          try {
            const st = el.closest( '.cftg-step' );
            this._cbAnswer( st ? parseInt( st.dataset.step, 10 ) : this.current, el.value );
          } catch ( err ) {}
        }

        /* Parts-missing toggle — show conditional; auto-advance only on "No" */
        if ( el.classList.contains( 'cftg-toggle-missing' ) ) {
          const step = el.closest( '.cftg-step' );
          const cf   = step?.querySelector( '.cftg-conditional-field' );
          if ( cf ) cf.style.display = el.value === 'Yes' ? 'block' : 'none';
          if ( el.value === 'No' ) setTimeout( () => this.next(), 320 );
          return;
        }

        /* Load-size: "I know the exact weight" reveals input, no auto-advance */
        if ( el.type === 'radio' && el.name === 'load_size' ) {
          const step = el.closest( '.cftg-step' );
          const cf   = step?.querySelector( '.cftg-conditional-weight' );
          if ( el.hasAttribute( 'data-reveal-weight' ) ) {
            if ( cf ) cf.style.display = 'block';
            return; // stay on step so user can type the weight
          }
          if ( cf ) cf.style.display = 'none';
          setTimeout( () => this.next(), 320 );
          return;
        }

        /* Auto-advance all other radio buttons */
        if ( el.type === 'radio' ) {
          setTimeout( () => this.next(), 320 );
        }
      } );
    }
  }

  /* ── UTM / GCLID: read whatever the site-wide tracking script
        stashed in sessionStorage['scad_tracking_params'] and append
        the canonical lowercase keys to the form submission. ── */
  const CUSTOM_KEYS = [
    'utmcampaign_custom', 'utmmedium_custom', 'utmcontent_custom',
    'utmkeyword_custom',  'utmterm_custom',    'gclid_custom'
  ];

  function appendUtms( data ) {
    let stored = {};
    try { stored = JSON.parse( sessionStorage.getItem( 'scad_tracking_params' ) || '{}' ); } catch ( e ) {}
    CUSTOM_KEYS.forEach( k => {
      if ( stored[ k ] ) data.append( k, stored[ k ] );
    } );
  }

  document.addEventListener( 'DOMContentLoaded', () => {
    const ts = Math.floor( Date.now() / 1000 );
    document.querySelectorAll( '.cftg-loaded-at' ).forEach( el => el.value = ts );
    document.querySelectorAll( '.cftg-wrap[data-total]' ).forEach( wrap => new CftgForm( wrap ) );
  } );

} )();
