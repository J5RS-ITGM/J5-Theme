/**
 * J5 Shop + Single Product — Frontend JS
 * Handles: filter group collapse, gallery thumbs, variant pills, tabs,
 *          quantity buttons, sticky mobile cart, filter checkbox auto-submit.
 */
( function() {
    'use strict';

    function $( sel, ctx ) { return ( ctx || document ).querySelector( sel ); }
    function $$( sel, ctx ) { return Array.from( ( ctx || document ).querySelectorAll( sel ) ); }

    /* ============ 1. FILTER GROUPS — collapse/expand ============ */
    $$( '.j5-filter-head' ).forEach( function( head ) {
        head.addEventListener( 'click', function() {
            var group = head.closest( '.j5-filter-group' );
            if ( group ) group.classList.toggle( 'collapsed' );
        } );
    } );

    /* ============ 2. FILTER CHECKBOXES — auto-navigate on change ============ */
    $$( '.j5-filter-list input[type="checkbox"][data-filter-url]' ).forEach( function( cb ) {
        cb.addEventListener( 'change', function() {
            var url = cb.getAttribute( 'data-filter-url' );
            if ( url ) window.location.href = url;
        } );
    } );

    /* ============ 3. QUANTITY BUTTONS ============ */
    $$( '.j5-qty-wrap' ).forEach( function( wrap ) {
        var input = $( '.j5-qty-input', wrap );
        var minus = $( '.j5-qty-btn.minus', wrap );
        var plus  = $( '.j5-qty-btn.plus', wrap );
        if ( ! input ) return;

        if ( minus ) minus.addEventListener( 'click', function() {
            var v = parseInt( input.value, 10 ) || 1;
            if ( v > 1 ) input.value = v - 1;
            input.dispatchEvent( new Event( 'change', { bubbles: true } ) );
        } );
        if ( plus ) plus.addEventListener( 'click', function() {
            var v = parseInt( input.value, 10 ) || 1;
            input.value = v + 1;
            input.dispatchEvent( new Event( 'change', { bubbles: true } ) );
        } );
    } );

    /* ============ 4. GALLERY (J5-GALLERY-2, 2026-12-18) ============
     * One row of thumbnails, at most 5. With more pictures the 5th tile shows "+N"
     * and opens a full-screen viewer with every picture. Arrows, a counter and swipe on
     * the main picture; tapping the main picture opens the viewer too.
     * Other code talks to it through window.J5Gallery:
     *   setReticle( {full, thumb, alt}, focus )  picked reticle as the first picture (section 11)
     *   clearReticle()                           reticle pick cleared
     *   isReticleShowing()
     *   showSrc( src, alt )                      variation photo (J5-VARIATION-IMAGE-PATCH-1);
     *                                            ignored while the picked reticle is showing
     * Styles: j5-shop.css, J5-GALLERY-2. */
    ( function () {
        var mainImg = $( '#j5-gallery-main-img' );
        if ( ! mainImg ) { return; }
        var mainBox = mainImg.closest( '.j5-gallery-main' );
        var gallery = mainImg.closest( '.j5-product-gallery' );
        if ( ! mainBox || ! gallery ) { return; }
        var MAX = 5;

        var photos = [];
        $$( '.j5-gallery-thumb', gallery ).forEach( function ( t ) {
            var full = t.getAttribute( 'data-full' );
            var im = t.querySelector( 'img' );
            if ( full ) { photos.push( { full: full, thumb: im ? im.getAttribute( 'src' ) : full, alt: im ? im.alt : '' } ); }
        } );
        if ( ! photos.length ) {
            photos.push( { full: mainImg.getAttribute( 'src' ), thumb: mainImg.getAttribute( 'src' ), alt: mainImg.alt || '' } );
        }
        var reticle = null;
        var idx = 0;          /* index into items(); -1 = a variation photo that isn't in the gallery */
        var thumbsEl = $( '.j5-gallery-thumbs', gallery );

        function items() { return reticle ? [ reticle ].concat( photos ) : photos; }

        function btn( cls, label, html ) {
            var b = document.createElement( 'button' );
            b.type = 'button';
            b.className = cls;
            b.setAttribute( 'aria-label', label );
            b.innerHTML = html;
            return b;
        }
        var prev = btn( 'j5-gal-arw j5-gal-arw--prev', 'Previous picture', '&#8249;' );
        var next = btn( 'j5-gal-arw j5-gal-arw--next', 'Next picture', '&#8250;' );
        var count = document.createElement( 'span' );
        count.className = 'j5-gal-count';
        mainBox.appendChild( prev );
        mainBox.appendChild( next );
        mainBox.appendChild( count );

        function go( i ) {
            var n = items().length;
            idx = ( ( i % n ) + n ) % n;
            render();
        }

        function render() {
            var list = items();
            var n = list.length;
            if ( idx >= n ) { idx = 0; }
            if ( idx >= 0 ) {
                var it = list[ idx ];
                if ( mainImg.getAttribute( 'src' ) !== it.full ) { mainImg.src = it.full; }
                mainImg.alt = it.alt || '';
            }
            mainBox.classList.toggle( 'j5-gal--multi', n > 1 );
            if ( typeof renderInset === 'function' ) { renderInset(); }
            count.textContent = idx >= 0 ? ( idx + 1 ) + ' / ' + n : '';
            count.hidden = n < 2 || idx < 0;

            if ( n < 2 ) {
                if ( thumbsEl ) { thumbsEl.hidden = true; }
                return;
            }
            if ( ! thumbsEl ) {
                thumbsEl = document.createElement( 'div' );
                thumbsEl.className = 'j5-gallery-thumbs';
                gallery.appendChild( thumbsEl );
            }
            thumbsEl.hidden = false;
            thumbsEl.innerHTML = '';
            var shown = n > MAX ? MAX - 1 : n;
            for ( var i = 0; i < shown; i++ ) {
                ( function ( i ) {
                    var it = list[ i ];
                    var t = btn( 'j5-gallery-thumb' + ( reticle && i === 0 ? ' j5-gallery-thumb--reticle' : '' ) + ( i === idx ? ' active' : '' ),
                        'Picture ' + ( i + 1 ) + ' of ' + n, '' );
                    var im = document.createElement( 'img' );
                    im.src = it.thumb || it.full;
                    im.alt = '';
                    im.loading = 'lazy';
                    t.appendChild( im );
                    t.addEventListener( 'click', function () { go( i ); } );
                    thumbsEl.appendChild( t );
                } )( i );
            }
            if ( n > MAX ) {
                var rest = n - ( MAX - 1 );
                var m = btn( 'j5-gallery-thumb j5-gallery-thumb--more' + ( idx >= MAX - 1 ? ' active' : '' ), 'See all ' + n + ' pictures', '' );
                var im2 = document.createElement( 'img' );
                im2.src = list[ MAX - 1 ].thumb || list[ MAX - 1 ].full;
                im2.alt = '';
                im2.loading = 'lazy';
                m.appendChild( im2 );
                var lab = document.createElement( 'span' );
                lab.className = 'j5-gal-more';
                lab.textContent = '+' + rest;
                m.appendChild( lab );
                m.addEventListener( 'click', function () { openViewer( idx >= MAX - 1 ? idx : MAX - 1 ); } );
                thumbsEl.appendChild( m );
            }
        }

        prev.addEventListener( 'click', function ( e ) { e.stopPropagation(); go( ( idx < 0 ? 0 : idx ) - 1 ); } );
        next.addEventListener( 'click', function ( e ) { e.stopPropagation(); go( ( idx < 0 ? -1 : idx ) + 1 ); } );

        /* Swipe on the main picture; a plain tap opens the viewer. */
        function swipe( el, onLeft, onRight, onTap ) {
            var sx = null, sy = null;
            el.addEventListener( 'touchstart', function ( e ) { sx = e.touches[ 0 ].clientX; sy = e.touches[ 0 ].clientY; }, { passive: true } );
            el.addEventListener( 'touchend', function ( e ) {
                if ( sx === null ) { return; }
                var dx = e.changedTouches[ 0 ].clientX - sx, dy = e.changedTouches[ 0 ].clientY - sy;
                sx = null;
                if ( Math.abs( dx ) > 40 && Math.abs( dx ) > Math.abs( dy ) ) { e.preventDefault(); ( dx < 0 ? onLeft : onRight )(); }
            } );
            if ( onTap ) {
                el.addEventListener( 'click', function ( e ) {
                    if ( e.target.closest( '.j5-gal-arw' ) || e.target.closest( '.j5-gal-inset' ) ) { return; }
                    onTap();
                } );
            }
        }
        swipe( mainBox, function () { go( idx + 1 ); }, function () { go( idx - 1 ); }, function () { if ( items().length > 1 ) { openViewer( idx < 0 ? 0 : idx ); } } );

        /* Full-screen viewer */
        var viewer = null, vImg, vCount, vGrid, vIdx = 0, lastFocus = null;
        function buildViewer() {
            viewer = document.createElement( 'div' );
            viewer.className = 'j5-gal-viewer';
            viewer.setAttribute( 'role', 'dialog' );
            viewer.setAttribute( 'aria-modal', 'true' );
            viewer.setAttribute( 'aria-label', 'Product pictures' );
            viewer.hidden = true;
            viewer.innerHTML = '<div class="j5-gal-vpanel"><div class="j5-gal-vbar"><span class="j5-gal-vcount"></span><button type="button" class="j5-gal-vclose">Close</button></div>' +
                '<div class="j5-gal-vstage"><button type="button" class="j5-gal-arw j5-gal-arw--prev" aria-label="Previous picture">&#8249;</button>' +
                '<img class="j5-gal-vimg" alt=""><button type="button" class="j5-gal-arw j5-gal-arw--next" aria-label="Next picture">&#8250;</button></div>' +
                '<div class="j5-gal-vgrid"></div></div>';
            document.body.appendChild( viewer );
            vImg = viewer.querySelector( '.j5-gal-vimg' );
            vCount = viewer.querySelector( '.j5-gal-vcount' );
            vGrid = viewer.querySelector( '.j5-gal-vgrid' );
            viewer.querySelector( '.j5-gal-vclose' ).addEventListener( 'click', closeViewer );
            viewer.querySelector( '.j5-gal-vstage .j5-gal-arw--prev' ).addEventListener( 'click', function () { vGo( vIdx - 1 ); } );
            viewer.querySelector( '.j5-gal-vstage .j5-gal-arw--next' ).addEventListener( 'click', function () { vGo( vIdx + 1 ); } );
            swipe( viewer.querySelector( '.j5-gal-vstage' ), function () { vGo( vIdx + 1 ); }, function () { vGo( vIdx - 1 ); } );
            viewer.addEventListener( 'click', function ( e ) { if ( e.target === viewer ) { closeViewer(); } } );
            document.addEventListener( 'keydown', function ( e ) {
                if ( ! viewer || viewer.hidden ) { return; }
                if ( e.key === 'Escape' ) { closeViewer(); }
                else if ( e.key === 'ArrowLeft' ) { vGo( vIdx - 1 ); }
                else if ( e.key === 'ArrowRight' ) { vGo( vIdx + 1 ); }
            } );
        }
        function vGo( i ) {
            var list = items(), n = list.length;
            vIdx = ( ( i % n ) + n ) % n;
            vImg.src = list[ vIdx ].full;
            vImg.alt = list[ vIdx ].alt || '';
            vCount.textContent = ( vIdx + 1 ) + ' / ' + n;
            Array.prototype.forEach.call( vGrid.children, function ( c, j ) { c.classList.toggle( 'active', j === vIdx ); } );
        }
        function openViewer( i ) {
            if ( ! viewer ) { buildViewer(); }
            var list = items();
            vGrid.innerHTML = '';
            list.forEach( function ( it, j ) {
                var t = btn( 'j5-gallery-thumb', 'Picture ' + ( j + 1 ), '' );
                var im = document.createElement( 'img' );
                im.src = it.thumb || it.full;
                im.alt = '';
                t.appendChild( im );
                t.addEventListener( 'click', function () { vGo( j ); } );
                vGrid.appendChild( t );
            } );
            lastFocus = document.activeElement;
            viewer.hidden = false;
            document.documentElement.classList.add( 'j5-gal-open' );
            vGo( i );
            viewer.querySelector( '.j5-gal-vclose' ).focus();
        }
        function closeViewer() {
            if ( ! viewer ) { return; }
            viewer.hidden = true;
            document.documentElement.classList.remove( 'j5-gal-open' );
            go( vIdx );                       /* the main picture follows what they looked at */
            if ( lastFocus && lastFocus.focus ) { lastFocus.focus(); }
        }

        /* J5-RT-INSET: the picked reticle as a small labeled card over the product photo.
         * Tap opens the viewer on the reticle; the x hides it until the next reticle pick. */
        var inset = null, insetData = null, insetHidden = false;
        function renderInset() {
            var show = !! insetData && ! insetHidden && ! ( reticle && idx === 0 );
            if ( ! show ) { if ( inset ) { inset.hidden = true; } return; }
            if ( ! inset ) {
                inset = document.createElement( 'div' );
                inset.className = 'j5-gal-inset';
                inset.innerHTML = '<button type="button" class="j5-gal-inset-open"><img alt=""><span class="j5-gal-inset-cap"></span></button>' +
                    '<button type="button" class="j5-gal-inset-x" aria-label="Hide reticle">&times;</button>';
                mainBox.appendChild( inset );
                inset.querySelector( '.j5-gal-inset-open' ).addEventListener( 'click', function ( e ) {
                    e.stopPropagation();
                    openViewer( reticle ? 0 : ( idx < 0 ? 0 : idx ) );
                } );
                inset.querySelector( '.j5-gal-inset-x' ).addEventListener( 'click', function ( e ) {
                    e.stopPropagation();
                    insetHidden = true;
                    renderInset();
                } );
                inset.addEventListener( 'touchend', function ( e ) { e.stopPropagation(); } );
            }
            var im = inset.querySelector( 'img' );
            if ( im.getAttribute( 'src' ) !== insetData.thumb ) { im.src = insetData.thumb; }
            inset.querySelector( '.j5-gal-inset-cap' ).textContent = insetData.name;
            inset.querySelector( '.j5-gal-inset-open' ).setAttribute( 'aria-label', 'See the ' + insetData.name + ' reticle larger' );
            inset.hidden = false;
        }

        window.J5Gallery = {
            /* data {thumb, name} or null; isNewPick un-hides a card the customer closed */
            setInset: function ( data, isNewPick ) {
                insetData = data;
                if ( ! data || isNewPick ) { insetHidden = false; }
                renderInset();
            },
            setReticle: function ( r, focus ) {
                var wasShowing = !! reticle && idx === 0;
                var had = !! reticle;
                reticle = { full: r.full, thumb: r.thumb || r.full, alt: r.alt || '' };
                if ( focus || wasShowing ) { idx = 0; } else if ( ! had && idx >= 0 ) { idx += 1; }
                render();
            },
            clearReticle: function () {
                if ( ! reticle ) { return; }
                var wasShowing = idx === 0;
                reticle = null;
                idx = wasShowing ? 0 : Math.max( idx - 1, 0 );
                render();
            },
            isReticleShowing: function () { return !! reticle && idx === 0; },
            showSrc: function ( src, alt ) {
                if ( ! src ) { return; }
                /* The picked reticle stays on top only when the reticle pick is what found the
                 * variation. A later pick (housing color) shows that variation's photo; the
                 * reticle stays as the first thumbnail (J5-RT-HOLD, section 11). */
                if ( reticle && idx === 0 && ( ! window.J5RT || window.J5RT.holdReticle() ) ) { return; }
                var list = items();
                for ( var i = 0; i < list.length; i++ ) { if ( list[ i ].full === src ) { idx = i; render(); return; } }
                idx = -1;
                mainImg.src = src;
                if ( alt ) { mainImg.alt = alt; }
                render();
            }
        };
        render();
    } )();

    /* ============ 5. PRODUCT TABS ============ */
    $$( '.j5-tab-btn' ).forEach( function( btn ) {
        btn.addEventListener( 'click', function() {
            var target = btn.getAttribute( 'data-tab' );
            if ( ! target ) return;

            $$( '.j5-tab-btn' ).forEach( function( b ) { b.classList.remove( 'active' ); } );
            $$( '.j5-tab-panel' ).forEach( function( p ) { p.classList.remove( 'active' ); } );

            btn.classList.add( 'active' );
            var panel = $( '.j5-tab-panel[data-panel="' + target + '"]' );
            if ( panel ) panel.classList.add( 'active' );
        } );
    } );

    /* ============ 6+7. VARIATION ENGINE (J5-VAR-CASCADE-1, 2026-07-13) ============
     * Replaces the old pill-sync + disable-sync pair. Provides:
     *  - Progressive disclosure: attribute group N+1 stays hidden until
     *    group N has a selection; changing an earlier group clears and
     *    re-filters everything after it.
     *  - Combination filtering: options that cannot form an existing
     *    variation given the selections so far are HIDDEN (not greyed).
     *  - OOS marking: options whose every matching variation is out of
     *    stock stay visible and clickable but carry .j5-opt-oos.
     *  - Display types: pills, radio-cards (with live absolute prices),
     *    and visible dropdowns all drive the same Woo selects.
     *  - Stock banner + top price sync from the chosen variation.
     * Falls back to show-everything + Woo native disabling when the
     * variations JSON is unavailable (above the AJAX threshold).
     */
    ( function () {
        var form = $( '.j5-variations-form' );
        if ( ! form ) { return; }

        var raw = form.getAttribute( 'data-product_variations' );
        var variations = null;
        try { variations = JSON.parse( raw ); } catch ( e ) { variations = null; }
        if ( ! Array.isArray( variations ) ) { variations = null; }

        var groups = $$( '.j5-variant-group[data-attribute]', form );
        var banner = $( '#j5StockBanner' );
        var priceEl = $( '.j5-product-price' );
        var parentPriceHTML = priceEl ? priceEl.innerHTML : '';

        var currency = form.getAttribute( 'data-j5-currency' ) || '$';
        var decimals = parseInt( form.getAttribute( 'data-j5-decimals' ), 10 );
        if ( isNaN( decimals ) ) { decimals = 2; }

        function fmtPrice( n ) {
            return currency + Number( n ).toLocaleString( undefined, {
                minimumFractionDigits: decimals, maximumFractionDigits: decimals
            } );
        }

        function groupSelect( group ) {
            var attr = group.getAttribute( 'data-attribute' );
            return group.querySelector( 'select[name="' + attr + '"]' );
        }

        function groupOptions( group ) {
            return $$( '[data-value]', group );
        }

        /* J5-VAR-NA-1: attribute terms meaning "doesn't apply" (Level = N/A
         * for a carrier-only model). Published by inc/j5-product-flags.php. */
        var naSlugs = Array.isArray( window.j5NaSlugs ) ? window.j5NaSlugs : [ 'n-a', 'na', 'none', 'not-applicable' ];
        /* Values arrive as term slugs ("n-a") for global attributes but as
         * the literal text ("N/A") for custom product attributes, so compare
         * on a slug-style form of both (same rule as sanitize_title). */
        function naNorm( val ) { return String( val ).toLowerCase().replace( /[^a-z0-9]+/g, '-' ).replace( /^-+|-+$/g, '' ); }
        function isNa( val ) { return !! val && naSlugs.indexOf( naNorm( val ) ) > -1; }

        /* If every variation matching the earlier choices uses an N/A term
         * for this attribute, return that term (the group is then hidden and
         * auto-filled). Otherwise null. WC's "Any" ('') is NOT treated as N/A. */
        function naValueFor( attr, selEarlier ) {
            if ( ! variations || ! Object.keys( selEarlier ).length ) { return null; }
            var matching = variations.filter( function ( v ) { return matches( v, selEarlier ); } );
            if ( ! matching.length ) { return null; }
            for ( var n = 0; n < matching.length; n++ ) {
                if ( ! isNa( matching[ n ].attributes[ attr ] ) ) { return null; }
            }
            return matching[ 0 ].attributes[ attr ];
        }

        function matches( variation, sel ) {
            for ( var key in sel ) {
                if ( ! sel[ key ] ) { continue; }
                var vVal = variation.attributes[ key ];
                if ( vVal !== '' && vVal !== sel[ key ] ) { return false; }
            }
            return true;
        }

        /* A LOCKING fulfillment status pins the banner: the headline
         * state/label/qty are fixed server-side and must survive variation
         * events. Per-option dots and price still update normally.
         *
         * Keyed off data-j5-fulfillment-lock, NOT the mere presence of
         * data-j5-fulfillment. The latter is set for every status including
         * in_stock/special, which used to freeze the banner on variable
         * products — a Small reading SPECIAL ORDER under a green IN STOCK
         * headline. Statuses that only restate availability don't lock; ones
         * carrying a lead time or discontinuation do. See inc/j5-fulfillment.php. */
        var fulfillmentLocked = !!( banner && banner.getAttribute( 'data-j5-fulfillment-lock' ) );

        function setBanner( state, label, qty ) {
            if ( fulfillmentLocked ) { return; }
            writeBanner( state, label, qty );
        }

        /* Unconditional write. Used for a variation's own DP status and for
         * restoring the server-rendered banner (J5-VAR-FULFILLMENT-1). */
        function writeBanner( state, label, qty ) {
            if ( ! banner ) { return; }
            banner.setAttribute( 'data-state', state );
            var dot = banner.querySelector( '.dot' );
            if ( dot ) { dot.className = 'dot ' + state; }
            var l = banner.querySelector( '.label' );
            if ( l ) { l.textContent = label; }
            var q = banner.querySelector( '.qty' );
            if ( q ) { q.textContent = qty; }
        }

        /* J5-VAR-FULFILLMENT-1: the server-rendered banner is the "nothing
         * selected" state: DP's mixed summary ("2 of 6 ready to ship"), a
         * parent status, SELECT OPTIONS, or OUT OF STOCK. Snapshot it once
         * and put it back on reset, instead of always forcing SELECT OPTIONS. */
        function bannerText( sel ) {
            var el = banner ? banner.querySelector( sel ) : null;
            return el ? el.textContent : '';
        }
        var initialBanner = banner ? {
            state: banner.getAttribute( 'data-state' ) || 'select',
            label: bannerText( '.label' ),
            qty:   bannerText( '.qty' )
        } : null;

        function bannerSelectState() {
            if ( ! initialBanner ) { return; }
            writeBanner( initialBanner.state, initialBanner.label, initialBanner.qty );
        }

        /* Admin-configured banner copy (J5 Apps -> Fulfillment), with
         * hardcoded fallbacks so the banner still works if config is absent. */
        function bannerCopy( slug, defLabel, defNote ) {
            var c = ( window.j5Shop && window.j5Shop.banner && window.j5Shop.banner[ slug ] ) || {};
            return {
                label: c.label || defLabel,
                note:  c.note  || defNote
            };
        }

        /* Core pass: reveal/hide groups, filter options, mark OOS, price cards. */
        function refresh() {
            var selEarlier = {};
            var chainComplete = true;

            groups.forEach( function ( group, i ) {
                var attr = group.getAttribute( 'data-attribute' );
                var select = groupSelect( group );
                if ( ! select ) { return; }

                var visible = ( i === 0 ) || chainComplete;
                group.classList.toggle( 'j5-vg-hidden', ! visible );

                if ( ! visible ) {
                    if ( select.value ) {
                        select.value = '';
                        groupOptions( group ).forEach( function ( o ) { o.classList.remove( 'active' ); } );
                    }
                    select.removeAttribute( 'data-j5-na' );
                    group.classList.remove( 'j5-vg-na' );
                    chainComplete = false;
                    return;
                }

                /* J5-VAR-NA-1: N/A options never show as choices. */
                groupOptions( group ).forEach( function ( o ) {
                    o.classList.toggle( 'j5-opt-na', isNa( o.getAttribute( 'data-value' ) ) );
                } );

                /* J5-VAR-NA-1: attribute doesn't apply to this combination
                 * (e.g. Carrier Only has no Level). Hide the group and pick
                 * the N/A term so WC can match the variation. */
                var naVal = naValueFor( attr, selEarlier );
                if ( naVal !== null ) {
                    select.value = naVal;
                    select.setAttribute( 'data-j5-na', '1' );
                    group.classList.add( 'j5-vg-na' );
                    selEarlier[ attr ] = naVal;
                    return;
                }
                group.classList.remove( 'j5-vg-na' );
                if ( select.getAttribute( 'data-j5-na' ) ) {
                    /* Was auto-filled for a previous choice; no longer applies. */
                    select.removeAttribute( 'data-j5-na' );
                    if ( isNa( select.value ) ) { select.value = ''; }
                }

                if ( variations ) {
                    groupOptions( group ).forEach( function ( o ) {
                        var candidate = {};
                        for ( var k in selEarlier ) { candidate[ k ] = selEarlier[ k ]; }
                        candidate[ attr ] = o.getAttribute( 'data-value' );

                        var matching = variations.filter( function ( v ) { return matches( v, candidate ); } );
                        var exists = matching.length > 0;
                        o.classList.toggle( 'j5-opt-none', ! exists );

                        if ( exists ) {
                            var states = matching.map( function ( v ) {
                                if ( v.variation_is_active === false ) { return 'out'; }
                                return v.j5_stock_state || ( v.is_in_stock ? 'in' : 'out' );
                            } );
                            var st = states.indexOf( 'in' ) > -1 ? 'in'
                                : ( states.indexOf( 'special' ) > -1 ? 'special' : 'out' );
                            o.classList.toggle( 'j5-opt-in', st === 'in' );
                            o.classList.toggle( 'j5-opt-special', st === 'special' );
                            o.classList.toggle( 'j5-opt-oos', st === 'out' );

                            /* J5-FACTORY-ORDER-1: a special option whose
                             * matching variations all carry the same factory
                             * lead time is labeled with it ("Ships in 4 to 6
                             * weeks") instead of "Special order". */
                            var lead = '';
                            var leadShort = '';
                            if ( st === 'special' ) {
                                var specials = matching.filter( function ( v ) { return v.j5_stock_state === 'special'; } );
                                var leads = specials.map( function ( v ) { return v.j5_lead_text || ''; } );
                                if ( leads.length && leads[ 0 ] && leads.every( function ( t ) { return t === leads[ 0 ]; } ) ) {
                                    lead = leads[ 0 ];
                                    leadShort = specials[ 0 ].j5_lead_short || lead;
                                }
                            }
                            o.classList.toggle( 'j5-opt-factory', !! lead );
                            /* J5-IN-PRODUCTION-1: blue tag when every matching option is in production. */
                            o.classList.toggle( 'j5-opt-production', !! lead && matching.filter( function ( v ) { return v.j5_stock_state === 'special'; } ).every( function ( v ) { return !! v.j5_in_production; } ) );
                            if ( lead ) {
                                o.setAttribute( 'data-j5-lead', lead );
                                o.setAttribute( 'data-j5-lead-short', leadShort );
                            } else {
                                o.removeAttribute( 'data-j5-lead' );
                                o.removeAttribute( 'data-j5-lead-short' );
                            }
                            var spSpan = o.querySelector( '.j5-vc-special' );
                            if ( spSpan ) {
                                if ( ! spSpan.hasAttribute( 'data-j5-orig' ) ) { spSpan.setAttribute( 'data-j5-orig', spSpan.textContent ); }
                                spSpan.textContent = lead || spSpan.getAttribute( 'data-j5-orig' );
                            }

                            /* Per-option pricing is suppressed by default
                             * (J5-VAR-PRICE-1). The server emits .j5-vc-price
                             * empty but keeps data-min for this engine. Only
                             * repopulate the visible text when the server
                             * actually rendered a price — otherwise the
                             * suppressed prices would reappear on first
                             * refresh. */
                            var priceSpan = o.querySelector( '.j5-vc-price' );
                            if ( priceSpan && priceSpan.innerHTML.trim() !== '' ) {
                                var prices = matching
                                    .map( function ( v ) { return parseFloat( v.display_price ); } )
                                    .filter( function ( p ) { return ! isNaN( p ); } );
                                if ( prices.length ) {
                                    var min = Math.min.apply( null, prices );
                                    var max = Math.max.apply( null, prices );
                                    priceSpan.innerHTML = ( min === max )
                                        ? fmtPrice( min )
                                        : '<span class="from_">From</span> ' + fmtPrice( min );
                                }
                            }
                        } else {
                            o.classList.remove( 'j5-opt-in', 'j5-opt-special', 'j5-opt-oos', 'j5-opt-factory', 'j5-opt-production' );
                            o.removeAttribute( 'data-j5-lead' );
                            o.removeAttribute( 'data-j5-lead-short' );
                        }
                    } );

                    /* Selection pointing at a now-nonexistent option? Clear it. */
                    if ( select.value ) {
                        var cur = group.querySelector( '[data-value="' + CSS.escape( select.value ) + '"]' );
                        if ( cur && cur.classList.contains( 'j5-opt-none' ) ) {
                            select.value = '';
                            groupOptions( group ).forEach( function ( o ) { o.classList.remove( 'active' ); } );
                        }
                    }
                }

                /* J5-SW (2026-12-10, WC_SWATCHES_CONTRACT_1): on DP swatch groups an
                 * option not offered for the current picks, or out of stock, stays
                 * visible struck through and cannot be picked. A pick that becomes
                 * one of those is cleared, like j5-opt-none above. */
                var isSw = group.hasAttribute( 'data-j5-sw' );
                if ( isSw ) {
                    groupOptions( group ).forEach( function ( o ) {
                        var blocked = o.classList.contains( 'j5-opt-none' ) || o.classList.contains( 'j5-opt-oos' );
                        o.classList.toggle( 'j5-sw-blocked', blocked );
                        o.setAttribute( 'aria-disabled', blocked ? 'true' : 'false' );
                    } );
                    if ( select.value ) {
                        var swCur = group.querySelector( '[data-value="' + CSS.escape( select.value ) + '"]' );
                        if ( swCur && swCur.classList.contains( 'j5-sw-blocked' ) ) { select.value = ''; }
                    }
                }

                /* Sync visual active state from the select (pills/cards). */
                groupOptions( group ).forEach( function ( o ) {
                    o.classList.toggle( 'active', !! select.value && o.getAttribute( 'data-value' ) === select.value );
                } );

                if ( isSw ) {
                    var picked = group.querySelector( '.j5-sw-picked' );
                    var on = select.value ? group.querySelector( '[data-value="' + CSS.escape( select.value ) + '"]' ) : null;
                    if ( picked ) { picked.textContent = on ? ( on.getAttribute( 'data-j5-label' ) || on.textContent ) : ''; }
                }

                if ( select.value ) {
                    selEarlier[ attr ] = select.value;
                } else {
                    chainComplete = false;
                }
            } );

            /* J5-RT (2026-12-18): tell the reticle color swap and the Reticle tab
             * (section 11) that the picks may have changed. */
            try { form.dispatchEvent( new CustomEvent( 'j5:var-refresh' ) ); } catch ( e ) {}
        }

        /* J5-VAR-FIT-1: pills that don't fit on one line become a dropdown.
         * Re-checked whenever a group becomes visible and on resize, so a
         * row that fits on desktop can still collapse on a phone. The hidden
         * select already drives Woo, so the dropdown is that select shown. */
        function pillsWrap( wrap ) {
            var top = null;
            var shown = $$( '[data-value]', wrap ).filter( function ( p ) { return p.offsetParent !== null; } );
            for ( var i = 0; i < shown.length; i++ ) {
                if ( top === null ) { top = shown[ i ].offsetTop; }
                else if ( Math.abs( shown[ i ].offsetTop - top ) > 4 ) { return true; }
            }
            return false;
        }

        function setDropdownMode( group, on ) {
            var select = groupSelect( group );
            if ( ! select ) { return; }
            group.classList.toggle( 'j5-vg-dropdown', on );
            select.classList.toggle( 'j5-variant-select', on );
            select.style.display = on ? '' : 'none';
            var first = select.querySelector( 'option[value=""]' );
            if ( first ) {
                if ( ! first.getAttribute( 'data-j5-orig' ) ) { first.setAttribute( 'data-j5-orig', first.textContent ); }
                var lbl = group.querySelector( '.j5-variant-label' );
                first.textContent = on ? 'Select ' + ( lbl ? lbl.textContent.trim().toLowerCase() : 'an option' ) : first.getAttribute( 'data-j5-orig' );
            }
        }

        /* J5-VAR-FIT-2: decide pills vs dropdown on the attribute's WHOLE
         * option pool, not just the options the earlier selection leaves
         * visible. Otherwise SAPI Cut's sizes wrap into a dropdown while
         * Shooters Cut's fewer sizes stay pills, and the same group flips
         * style as the buyer changes cut. .j5-fit-measure (CSS) briefly shows
         * filtered-out options invisibly and gives every last-group pill the
         * longest status suffix, so the result is the worst case for any
         * selection and stays the same whichever cut is picked. */
        function fitGroup( group ) {
            var wrap = group.querySelector( '[data-j5-fit]' );
            if ( ! wrap || group.offsetParent === null ) { return; }
            setDropdownMode( group, false );          /* measure as pills */
            wrap.classList.add( 'j5-fit-measure' );
            var wraps = pillsWrap( wrap );
            wrap.classList.remove( 'j5-fit-measure' );
            if ( wraps ) { setDropdownMode( group, true ); }
        }

        /* Mirror pill availability onto the dropdown's options: hide
         * combinations that don't exist and N/A terms, and add the stock
         * state on the final group. Re-run after Woo rebuilds the select. */
        function syncDropdownOptions() {
            groups.forEach( function ( group ) {
                if ( ! group.classList.contains( 'j5-vg-dropdown' ) ) { return; }
                var select = groupSelect( group );
                if ( ! select ) { return; }
                var last = group.classList.contains( 'j5-vg-last' );
                $$( 'option', select ).forEach( function ( opt ) {
                    if ( ! opt.value ) { return; }
                    var pill = group.querySelector( '[data-value="' + CSS.escape( opt.value ) + '"]' );
                    if ( ! pill ) { return; }
                    if ( ! opt.getAttribute( 'data-j5-label' ) ) { opt.setAttribute( 'data-j5-label', opt.textContent ); }
                    var gone = pill.classList.contains( 'j5-opt-none' ) || pill.classList.contains( 'j5-opt-na' );
                    opt.hidden = gone;
                    opt.disabled = gone;
                    var suffix = '';
                    if ( last && ! gone ) {
                        if ( pill.classList.contains( 'j5-opt-oos' ) ) { suffix = ' \u00b7 Out of stock'; }
                        else if ( pill.getAttribute( 'data-j5-lead-short' ) ) { suffix = ' \u00b7 ' + pill.getAttribute( 'data-j5-lead-short' ); }
                        else if ( pill.classList.contains( 'j5-opt-special' ) ) { suffix = ' \u00b7 Special order'; }
                    }
                    opt.textContent = opt.getAttribute( 'data-j5-label' ) + suffix;
                } );
            } );
        }

        function fitAll() {
            groups.forEach( fitGroup );
            syncDropdownOptions();
        }

        var fitTimer = null;
        window.addEventListener( 'resize', function () {
            clearTimeout( fitTimer );
            fitTimer = setTimeout( fitAll, 120 );
        } );

        /* Without variation data, reveal everything and let Woo's native
         * option-disabling drive a legacy grey-out sync. */
        if ( ! variations ) {
            groups.forEach( function ( g ) { g.classList.remove( 'j5-vg-hidden' ); } );
        }

        function clearAfter( index ) {
            groups.forEach( function ( g, j ) {
                if ( j <= index ) { return; }
                var s = groupSelect( g );
                if ( s && s.value ) { s.value = ''; }
                groupOptions( g ).forEach( function ( o ) { o.classList.remove( 'active' ); } );
            } );
        }

        function triggerWoo( select ) {
            if ( window.jQuery ) {
                window.jQuery( select ).trigger( 'change' );
            } else {
                select.dispatchEvent( new Event( 'change', { bubbles: true } ) );
            }
        }

        /* J5-VAR-DEFAULT-1: a group flagged data-j5-default (plate Configuration ->
         * "Set of 2 plates") picks that option when it becomes visible with nothing
         * chosen, as long as that combination exists. The cascade above clears later
         * groups on every earlier change, so the server-side default alone never sticks. */
        function applyDefaults() {
            var changed = null;
            groups.forEach( function ( group ) {
                var def = group.getAttribute( 'data-j5-default' );
                if ( ! def || group.classList.contains( 'j5-vg-hidden' ) || group.classList.contains( 'j5-vg-na' ) ) { return; }
                var select = groupSelect( group );
                if ( ! select || select.value ) { return; }
                if ( ! select.querySelector( 'option[value="' + CSS.escape( def ) + '"]' ) ) { return; }
                var opt = groupOptions( group ).filter( function ( o ) { return o.getAttribute( 'data-value' ) === def; } )[ 0 ];
                if ( opt && ( opt.classList.contains( 'j5-opt-none' ) || opt.classList.contains( 'j5-opt-na' ) ) ) { return; }
                select.value = def;
                if ( opt ) { opt.classList.add( 'active' ); }
                changed = select;
            } );
            if ( changed ) {
                refresh();
                fitAll();
                triggerWoo( changed );
            }
        }

        groups.forEach( function ( group, i ) {
            var select = groupSelect( group );
            if ( ! select ) { return; }

            /* Button-style options (pills + radio cards). */
            groupOptions( group ).forEach( function ( opt ) {
                opt.addEventListener( 'click', function ( e ) {
                    e.preventDefault();
                    /* J5-SW: struck-through swatch options cannot be picked. */
                    if ( opt.classList.contains( 'j5-sw-blocked' ) && ! opt.classList.contains( 'active' ) ) { return; }
                    var value = opt.getAttribute( 'data-value' );
                    if ( opt.classList.contains( 'active' ) ) {
                        select.value = '';
                    } else {
                        select.value = value;
                    }
                    clearAfter( i );
                    refresh();
                    fitAll();
                    triggerWoo( select );
                    if ( ! group.hasAttribute( 'data-j5-default' ) ) { applyDefaults(); }
                } );
            } );

            /* Visible dropdown displays: the select IS the UI. Includes pill
             * groups switched to a dropdown by J5-VAR-FIT-1. */
            select.addEventListener( 'change', function () {
                if ( group.getAttribute( 'data-display' ) !== 'dropdown' && ! group.classList.contains( 'j5-vg-dropdown' ) ) { return; }
                clearAfter( i );
                refresh();
                fitAll();
                if ( ! group.hasAttribute( 'data-j5-default' ) ) { applyDefaults(); }
            } );
        } );

        /* ----- Woo event wiring: banner, price, legacy disabled-sync ----- */
        if ( window.jQuery ) {
            var $form = window.jQuery( form );

            /* J5-SKU-DISPLAY: the SKU line shows the selected variation's
             * full DP SKU; the parent stem comes back on reset. */
            var skuVal  = document.querySelector( '.j5-product-sku__val' );
            var skuWrap = document.querySelector( '.j5-product-sku__wrap' );
            function writeSku( txt ) {
                if ( ! skuVal ) { return; }
                txt = ( txt || '' ).toString().trim().toUpperCase();
                skuVal.textContent = txt;
                if ( skuWrap ) { skuWrap.hidden = ! txt; }
            }
            function resetSku() {
                if ( skuVal ) { writeSku( skuVal.getAttribute( 'data-j5-base-sku' ) ); }
            }
            $form.on( 'hide_variation reset_data', resetSku );

            $form.on( 'found_variation', function ( event, v ) {
                if ( ! v ) { return; }
                writeSku( v.sku || ( skuVal ? skuVal.getAttribute( 'data-j5-base-sku' ) : '' ) );
                var vf = v.j5_fulfillment;
                var vState = v.j5_stock_state || ( v.is_in_stock ? 'in' : 'out' );
                /* J5-VAR-FULFILLMENT-1: the variation's own DP status wins,
                 * even over a parent lock (it is the more specific truth).
                 * Variations without one yet use the stock_status path below. */
                if ( vf && vf.state && vf.label ) {
                    writeBanner( vf.tone || vf.state, vf.label, vf.note || '' ); /* J5-IN-PRODUCTION-1: tone = banner look (info = blue) */
                } else if ( vState === 'special' && v.j5_lead_text ) {
                    /* J5-FACTORY-ORDER-1 fallback; normally vf above covers it. */
                    writeBanner( 'special', 'FACTORY ORDER', v.j5_lead_text );
                } else if ( vState === 'special' ) {
                    var cS = bannerCopy( 'special', 'SPECIAL ORDER', 'made to order \u00b7 extended lead time' );
                    setBanner( 'special', cS.label, cS.note );
                } else if ( vState === 'in' ) {
                    var cI = bannerCopy( 'in_stock', 'IN STOCK', 'ready to ship' );
                    var maxQty = parseInt( v.max_qty, 10 );
                    var qtyText = cI.note;
                    if ( ! isNaN( maxQty ) && maxQty > 0 ) {
                        qtyText = maxQty <= 10 ? 'only ' + maxQty + ' left' : maxQty + '+ available';
                    }
                    setBanner( 'in', cI.label, qtyText );
                } else {
                    var cO = bannerCopy( 'out', 'OUT OF STOCK', 'contact us for ETA' );
                    setBanner( 'out', cO.label, cO.note );
                }
                if ( priceEl && v.price_html ) {
                    priceEl.innerHTML = '<span class="j5-price-eyebrow">Your price</span>' + v.price_html;
                }
            } );

            $form.on( 'hide_variation', function () {
                bannerSelectState();
                if ( priceEl ) { priceEl.innerHTML = parentPriceHTML; }
            } );

            /* J5-VAR-SINGLE-1: single-option attributes are hidden and
             * pre-selected server-side. Woo's Reset (and some incomplete
             * checks) blank every attribute select; put them back and let
             * Woo re-check. Only fires when a value actually changed. */
            function fillSingles() {
                var changed = null;
                $$( 'select[data-j5-single]', form ).forEach( function ( s ) {
                    var v = s.getAttribute( 'data-j5-single' );
                    if ( s.value === v ) { return; }
                    if ( ! s.querySelector( 'option[value="' + CSS.escape( v ) + '"]' ) ) {
                        var o = document.createElement( 'option' );
                        o.value = v; o.textContent = v;
                        s.appendChild( o );
                    }
                    s.value = v;
                    changed = s;
                } );
                if ( changed ) { window.jQuery( changed ).trigger( 'change' ); }
            }

            $form.on( 'reset_data', function () {
                setTimeout( fillSingles, 0 );
            } );

            $form.on( 'reset_data', function () {
                bannerSelectState();
                if ( priceEl ) { priceEl.innerHTML = parentPriceHTML; }
                refresh();
                fitAll();
            } );

            /* Woo rebuilds each select's options on every change; re-apply
             * the dropdown labels/hiding afterwards (J5-VAR-FIT-1). */
            $form.on( 'woocommerce_update_variation_values', function () {
                setTimeout( syncDropdownOptions, 0 );
            } );

            /* Legacy fallback sync when no variations JSON: grey pills whose
             * <option> Woo disabled. */
            if ( ! variations ) {
                $form.on( 'woocommerce_update_variation_values', function () {
                    setTimeout( function () {
                        groups.forEach( function ( group ) {
                            var select = groupSelect( group );
                            if ( ! select ) { return; }
                            groupOptions( group ).forEach( function ( o ) {
                                var opt = select.querySelector( 'option[value="' + CSS.escape( o.getAttribute( 'data-value' ) ) + '"]' );
                                o.classList.toggle( 'j5-opt-oos', !! ( opt && opt.disabled ) );
                            } );
                        } );
                    }, 50 );
                } );
            }
        }

        refresh();
        fitAll();
        applyDefaults();
    } )();

    /* ============ 8. STICKY MOBILE CART ============ */
    var stickyCart = $( '#j5StickyCart' );
    var mainAddBtn = $( '.j5-add-to-cart-btn' ) || $( 'button.single_add_to_cart_button' );

    /* Suppress the sticky cart when purchase is blocked (out / discontinued):
     * the main control is a disabled button, so a floating "Add to Cart" bar
     * would lead nowhere. */
    var cartBlocked = !!$( '.j5-add-to-cart-row.j5-cart-blocked' );

    if ( stickyCart && mainAddBtn && ! cartBlocked ) {
        var observer = new IntersectionObserver( function( entries ) {
            entries.forEach( function( entry ) {
                if ( entry.isIntersecting ) {
                    stickyCart.classList.remove( 'visible' );
                } else {
                    // Only show on mobile viewports
                    if ( window.innerWidth <= 700 ) {
                        stickyCart.classList.add( 'visible' );
                    }
                }
            } );
        }, { threshold: 0 } );

        observer.observe( mainAddBtn );

        var stickyBtn = $( '#j5StickyBtn' );
        if ( stickyBtn ) {
            stickyBtn.addEventListener( 'click', function() {
                // Scroll to main add-to-cart or click it
                mainAddBtn.scrollIntoView( { behavior: 'smooth', block: 'center' } );
                setTimeout( function() { mainAddBtn.focus(); }, 400 );
            } );
        }
    }

    /* ============ 9. HOVER QUICK-VIEW BUTTONS (stub) ============ */
    // Prevent default for placeholder compare/wishlist buttons — Phase B hookup
    $$( '.j5-prod-quick button' ).forEach( function( btn ) {
        btn.addEventListener( 'click', function( e ) {
            e.preventDefault();
            e.stopPropagation();
            // Phase B: wire to compare plugin / wishlist plugin / native endpoints
        } );
    } );

} )();

/* ============================================================================
 *  Grid / List view toggle - Batch 2 2026-04-19
 * ========================================================================== */
(function(){
    document.addEventListener('click', function(e){
        var btn = e.target.closest('.j5-view-toggle button[data-j5-view]');
        if (!btn) return;

        var toggle = btn.parentElement;
        toggle.querySelectorAll('button').forEach(function(b){ b.classList.remove('active'); });
        btn.classList.add('active');

        var view = btn.getAttribute('data-j5-view');
        var grid = document.querySelector('.j5-prod-grid');
        if (!grid) return;

        if (view === 'list') {
            grid.classList.add('j5-view-list');
            grid.classList.remove('j5-view-grid');
        } else {
            grid.classList.remove('j5-view-list');
            grid.classList.add('j5-view-grid');
        }

        try { localStorage.setItem('j5_shop_view', view); } catch (err) {}
    });

    // Restore saved view on load
    try {
        var saved = localStorage.getItem('j5_shop_view');
        if (saved === 'list') {
            var btn = document.querySelector('.j5-view-toggle button[data-j5-view="list"]');
            if (btn) btn.click();
        }
    } catch (err) {}
})();


/* ============================================================
 * J5-VARIATION-IMAGE-PATCH-1 (2026-04-21)
 * Swap the main product gallery image when a variation is found.
 *
 * Context: our single-product template (both the migrated
 * woocommerce/single-product.php and the theme-root
 * single-j5-product.php) renders the main gallery image as:
 *     <img id="j5-gallery-main-img" src="...">
 *
 * WooCommerce's built-in variation image swap code looks for
 * .woocommerce-product-gallery__image and our template doesn't
 * use that class, so the WC swap is a no-op on our pages.
 *
 * This listener hooks the jQuery `found_variation` event that
 * wc-add-to-cart-variation.js fires when a user-picked combination
 * maps to a real variation, reads v.image.src, and writes it to
 * our #j5-gallery-main-img element.
 *
 * On `reset_data` we intentionally DO NOT revert the image — the
 * last-selected image stays shown until the user picks a new one.
 * Reverting mid-flow is jarring and unnecessary; the user only
 * resets when they're about to pick something else.
 * ============================================================ */
/* J5-VARIATION-IMAGE-PATCH-1-START */
( function () {
	if ( ! window.jQuery ) { return; }
	var $ = window.jQuery;

	$( function () {
		var $form = $( '.j5-variations-form' );
		if ( ! $form.length ) { return; }

		// Cache the original src on first run so we can detect whether
		// WC has populated a real image. (Not used for revert, but
		// guards against WC passing empty/placeholder images.)
		var $img = $( '#j5-gallery-main-img' );
		if ( ! $img.length ) { return; }
		var originalSrc = $img.attr( 'src' );

		$form.on( 'found_variation', function ( event, variation ) {
			if ( ! variation || ! variation.image || ! variation.image.src ) {
				return;
			}
			var newSrc = variation.image.src;
			// J5-GALLERY-2: the gallery decides (keeps the picked reticle on top, moves the
			// thumbnail highlight and counter with the photo).
			if ( window.J5Gallery ) {
				window.J5Gallery.showSrc( newSrc, variation.image.alt || '' );
				return;
			}
			// Only update if different — avoids unnecessary re-render
			// and layout shift when the same variation is re-selected.
			if ( newSrc && newSrc !== $img.attr( 'src' ) ) {
				$img.attr( 'src', newSrc );
				// Update alt text if WC supplied one
				if ( variation.image.alt ) {
					$img.attr( 'alt', variation.image.alt );
				}
			}
		} );
	} );
} )();
/* J5-VARIATION-IMAGE-PATCH-1-END */

/* ============================================================================
 * 9. J5-TABLE-XHAIR-1 (2026-11-12): cross-highlight on table.j5-xh
 *    Point at a cell: its row and column light up and the cell where they
 *    meet is marked. Click or tap pins it; click the same cell again to let go.
 *    Header cells light their column only, the first column lights its row only.
 *    Skipped while the table is stacked into cards on phones (thead hidden).
 *    Styles: j5-shop.css, J5-TABLE-XHAIR-1.
 * ========================================================================== */
( function () {
	'use strict';
	var CLS = [ 'is-xh-row', 'is-xh-col', 'is-xh-cell' ];

	function stacked( table ) {
		var head = table.tHead;
		return !! head && window.getComputedStyle( head ).display === 'none';
	}
	function clear( table ) {
		var marked = table.querySelectorAll( '.is-xh-row,.is-xh-col,.is-xh-cell' );
		for ( var i = 0; i < marked.length; i++ ) {
			marked[ i ].classList.remove( CLS[0], CLS[1], CLS[2] );
		}
	}
	function paint( table, cell ) {
		clear( table );
		if ( ! cell || cell.colSpan > 1 ) { return; }
		var tr = cell.parentNode;
		var n = tr.children.length;
		var idx = Array.prototype.indexOf.call( tr.children, cell );
		var inHead = tr.parentNode.tagName === 'THEAD';
		if ( ! inHead ) { tr.classList.add( 'is-xh-row' ); }
		if ( idx > 0 ) {
			for ( var r = 0; r < table.rows.length; r++ ) {
				var row = table.rows[ r ];
				// group / spanning rows have a different cell count: leave them alone
				if ( row.children.length === n && row.children[ idx ].colSpan === 1 ) {
					row.children[ idx ].classList.add( 'is-xh-col' );
				}
			}
		}
		if ( ! inHead && idx > 0 ) { cell.classList.add( 'is-xh-cell' ); }
	}
	function target( e ) {
		var cell = e.target && e.target.closest ? e.target.closest( 'td,th' ) : null;
		if ( ! cell ) { return null; }
		var table = cell.closest( 'table.j5-xh' );
		if ( ! table || stacked( table ) ) { return null; }
		return { table: table, cell: cell };
	}

	document.addEventListener( 'mouseover', function ( e ) {
		var t = target( e );
		if ( ! t || t.table._j5xhCell === t.cell ) { return; }
		t.table._j5xhCell = t.cell;
		paint( t.table, t.cell );
	} );
	document.addEventListener( 'mouseout', function ( e ) {
		var table = e.target && e.target.closest ? e.target.closest( 'table.j5-xh' ) : null;
		if ( ! table || ( e.relatedTarget && table.contains( e.relatedTarget ) ) ) { return; }
		table._j5xhCell = null;
		paint( table, table._j5xhPin || null ); // back to the pinned cell, or nothing
	} );
	document.addEventListener( 'click', function ( e ) {
		var t = target( e );
		if ( ! t || ( e.target.closest && e.target.closest( 'a,button' ) ) ) { return; }
		if ( t.cell.colSpan > 1 ) { return; }
		t.table._j5xhPin = t.table._j5xhPin === t.cell ? null : t.cell;
		t.table.classList.toggle( 'is-xh-pinned', !! t.table._j5xhPin );
		paint( t.table, t.table._j5xhPin || t.cell );
	} );
} )();

/* ============================================================================
 * 10. J5-COMPARE-SECTION-1 (2026-11-12): [j5_compare] "show all specs" toggle
 *     The server prints every row. Here the rows that match on every plate
 *     fold away behind a button; with no JS they simply stay visible.
 * ========================================================================== */
( function () {
	'use strict';
	function init() {
		var boxes = document.querySelectorAll( '[data-j5cmp]' );
		for ( var i = 0; i < boxes.length; i++ ) { setup( boxes[ i ] ); }
	}
	function setup( box ) {
		if ( box._j5cmp ) { return; }
		box._j5cmp = true;
		var same = box.querySelectorAll( '.j5cmp__row.is-same' ).length;
		var diff = box.querySelectorAll( '.j5cmp__row.is-diff' ).length;
		var wrap = box.querySelector( '.j5cmp__wrap' );
		if ( ! same || ! diff || ! wrap ) { return; } // nothing to fold, or nothing would be left
		var bar = document.createElement( 'div' );
		bar.className = 'j5cmp__bar';
		var count = document.createElement( 'span' );
		count.className = 'j5cmp__count';
		var btn = document.createElement( 'button' );
		btn.type = 'button';
		btn.className = 'j5cmp__toggle';
		bar.appendChild( count );
		bar.appendChild( btn );
		wrap.parentNode.insertBefore( bar, wrap );
		function set( diffOnly ) {
			box.classList.toggle( 'is-diff-only', diffOnly );
			btn.setAttribute( 'aria-expanded', diffOnly ? 'false' : 'true' );
			btn.textContent = diffOnly ? 'Show all specs (' + same + ' the same)' : 'Show differences only';
			count.textContent = diffOnly ? 'Showing the ' + diff + ( diff === 1 ? ' spec that differs' : ' specs that differ' ) : 'Showing all ' + ( same + diff ) + ' specs';
		}
		btn.addEventListener( 'click', function () { set( ! box.classList.contains( 'is-diff-only' ) ); } );
		set( true );
	}
	if ( document.readyState === 'loading' ) { document.addEventListener( 'DOMContentLoaded', init ); } else { init(); }
} )();


/* ============================================================================
 *  11. J5-RT (2026-12-18): reticle color swap + Reticle tab
 *      WC_SWATCHES_CONTRACT_ADDENDUM_1 and ADDENDUM_2. Server side: inc/j5-swatches-dp.php
 *      section 3. Display only: nothing here changes the picked variation, the price,
 *      the stock or the main product picture.
 * ========================================================================== */
( function () {
    'use strict';

    var form = document.querySelector( '.j5-variations-form' );
    function readJson( el, attr ) {
        if ( ! el ) { return null; }
        try { return JSON.parse( el.getAttribute( attr ) ); } catch ( e ) { return null; }
    }
    var colorCfg = readJson( form ? form.querySelector( '[data-j5-rt-color]' ) : null, 'data-j5-rt-color' );
    var rtEl = document.querySelector( '.j5-rt[data-j5-rt]' );
    var rt = readJson( rtEl, 'data-j5-rt' );
    var hasList = !! ( form && form.querySelector( '.j5-sw--list' ) );
    if ( ! colorCfg && ! rt && ! hasList ) { return; }

    var variations = form ? readJson( form, 'data-product_variations' ) : null;
    if ( ! Array.isArray( variations ) ) { variations = null; }

    function fieldValue( field ) {
        if ( ! form || ! field ) { return ''; }
        var s = form.querySelector( 'select[name="' + field + '"]' );
        return s ? s.value : '';
    }

    /* ---- J5-RT-COLOR: selector swatches follow the color (Addendum 1, rules 1 to 7) ---- */
    function swapSwatches() {
        if ( ! form || ! colorCfg ) { return; }
        var key = '';
        if ( colorCfg.field ) {
            var v = fieldValue( colorCfg.field );
            key = ( v && colorCfg.map && colorCfg.map[ v ] ) ? colorCfg.map[ v ] : '';
        } else {
            key = colorCfg.fixed || '';
        }
        if ( key === colorCfg.def ) { key = ''; }
        Array.prototype.forEach.call( form.querySelectorAll( '[data-j5-cimg]' ), function ( btn ) {
            var map = {};
            try { map = JSON.parse( btn.getAttribute( 'data-j5-cimg' ) ) || {}; } catch ( e ) { map = {}; }
            var url = ( key && map[ key ] ) ? map[ key ] : ( btn.getAttribute( 'data-j5-img' ) || '' );
            var img = btn.querySelector( '.j5-sw-img img' );
            if ( img && url && img.getAttribute( 'src' ) !== url ) { img.setAttribute( 'src', url ); }
            btn.classList.toggle( 'j5-sw-noimg', ! url ); /* no picture for this color yet: text only */
        } );
    }

    /* Reticle list rows show the factory lead time ("4-6 Wks") like the pills do; CSS can
     * only read it from the status span itself, so copy it there. */
    function syncRowStatus() {
        if ( ! hasList ) { return; }
        Array.prototype.forEach.call( form.querySelectorAll( '.j5-sw-row' ), function ( row ) {
            var st = row.querySelector( '.j5-sw-status' );
            if ( st ) { st.setAttribute( 'data-j5-lead-short', row.getAttribute( 'data-j5-lead-short' ) || '' ); }
        } );
    }

    /* ---- J5-RT-TAB: the Reticle tab (Addendum 2, section 3) ---- */
    var state = { feat: 0, color: null, lastPick: null, lastFormColor: null };
    var opts = rt && Array.isArray( rt.opts ) ? rt.opts : [];

    function optBy( prop, val ) {
        for ( var i = 0; i < opts.length; i++ ) { if ( opts[ i ][ prop ] === val ) { return opts[ i ]; } }
        return null;
    }

    /* The tab's color: the toggle, else the form's pick, else the product's one color, else default. */
    function currentColor() {
        var o = null;
        if ( state.color ) { o = optBy( 'slug', state.color ); }
        if ( ! o && rt.field ) { var v = fieldValue( rt.field ); if ( v ) { o = optBy( 'slug', v ); } }
        if ( o ) { return { slug: o.slug, key: o.key || '', label: o.label }; }
        if ( ! rt.field && rt.fixed ) { return { slug: '', key: rt.fixed, label: '' }; }
        var d = optBy( 'key', rt.def );
        return d ? { slug: d.slug, key: d.key, label: d.label } : { slug: '', key: '', label: '' };
    }

    function attrOk( v, field, val ) {
        var a = v.attributes ? v.attributes[ field ] : undefined;
        return a === undefined || a === '' || a === val;
    }
    /* Is this reticle sold in that color on this product? Unknown -> yes. */
    function offered( it, colorSlug ) {
        if ( ! variations || ! it.field || ! rt.field || ! colorSlug ) { return true; }
        return variations.some( function ( v ) { return attrOk( v, it.field, it.value ) && attrOk( v, rt.field, colorSlug ); } );
    }
    function offeredLabels( it ) {
        return opts.filter( function ( o ) { return offered( it, o.slug ); } ).map( function ( o ) { return o.label; } );
    }

    function pick( map, key ) { return ( key && map && map[ key ] ) ? map[ key ] : ''; }
    /* Featured picture, rule 3.2 and 3.4: instructional color, color swatch, instructional, swatch. */
    function turnFor( key ) { var o = key ? optBy( 'key', key ) : null; return o && o.turn ? 'hue-rotate(' + o.turn + 'deg)' : ''; }
    function featPic( it, key ) {
        var u = pick( it.icimg, key );
        if ( u ) { return { u: u, ins: true }; }
        u = pick( it.cimg, key );
        if ( u ) { return { u: u, ins: false }; }
        /* J5-RT-TINT: no drawing in this color -> recolor the plain main drawing. */
        if ( key && it.img ) { return { u: it.img, ins: false, f: it.ovr ? '' : turnFor( key ) }; }
        if ( it.ins ) { return { u: it.ins, ins: true }; }
        if ( it.img ) { return { u: it.img, ins: false }; }
        /* Nothing in this color and no main picture: show another color rather than a blank box. */
        var any = function ( m ) { for ( var k in m ) { if ( m[ k ] ) { return m[ k ]; } } return ''; };
        u = any( it.icimg );
        return u ? { u: u, ins: true } : { u: any( it.cimg ), ins: false };
    }
    /* Small cards always use the swatch picture (labels can't be read at card size). */
    function cardPic( it, key ) {
        var u = pick( it.cimg, key ) || it.img || it.ins;
        if ( u ) { return u; }
        for ( var k in it.cimg ) { if ( it.cimg[ k ] ) { return it.cimg[ k ]; } }
        return '';
    }

    function el( tag, cls, text ) {
        var n = document.createElement( tag );
        if ( cls ) { n.className = cls; }
        if ( text !== undefined ) { n.textContent = text; }
        return n;
    }
    function dotKey( key ) { return ( key || rt.def || 'red' ).toLowerCase().replace( /[^a-z0-9-]/g, '' ); }

    function setImg( box, url, alt, filter ) {
        var img = box.querySelector( 'img' );
        if ( ! url ) { if ( img ) { img.remove(); } return; }
        if ( ! img ) {
            img = document.createElement( 'img' );
            img.width = 600; img.height = 600; img.decoding = 'async';
            box.appendChild( img );
        }
        if ( img.getAttribute( 'src' ) !== url ) { img.setAttribute( 'src', url ); }
        img.alt = alt || '';
        img.style.filter = filter || '';
    }

    function render() {
        if ( ! rt || ! rtEl ) { return; }
        var c = currentColor();
        var key = ( c.key && c.key !== rt.def ) ? c.key : '';
        var it = rt.items[ state.feat ] || rt.items[ 0 ];

        /* Featured */
        var p = featPic( it, key );
        setImg( rtEl.querySelector( '.j5-rt-fimg' ), p.u, it.name, p.f );
        rtEl.querySelector( '.j5-rt-fname' ).textContent = it.name;
        var note = rtEl.querySelector( '.j5-rt-note' );
        note.textContent = it.note || '';
        note.hidden = ! it.note;
        rtEl.querySelector( '.j5-rt-tag' ).hidden = !! p.ins;
        var fc = rtEl.querySelector( '.j5-rt-fcolor' );
        if ( rt.toggle && c.label ) {
            fc.innerHTML = '';
            var ok = offered( it, c.slug );
            fc.appendChild( el( 'span', 'j5-rt-dot j5-rt-dot--' + dotKey( c.key ) ) );
            fc.appendChild( document.createTextNode( ok ? c.label + ' Illumination' : 'Not Offered in ' + c.label ) );
            fc.hidden = false;
        } else {
            fc.hidden = true;
        }

        /* Illumination toggle */
        var wrap = rtEl.querySelector( '.j5-rt-colors' );
        if ( wrap ) {
            wrap.hidden = ! rt.toggle;
            if ( rt.toggle ) {
                var seg = wrap.querySelector( '.j5-rt-seg' );
                if ( ! seg.children.length ) {
                    opts.forEach( function ( o ) {
                        var b = el( 'button', 'j5-rt-segbtn', o.label );
                        b.type = 'button';
                        b.setAttribute( 'data-slug', o.slug );
                        b.addEventListener( 'click', function () { state.color = o.slug; render(); } );
                        seg.appendChild( b );
                    } );
                }
                Array.prototype.forEach.call( seg.children, function ( b ) {
                    var on = b.getAttribute( 'data-slug' ) === c.slug;
                    b.classList.toggle( 'active', on );
                    b.setAttribute( 'aria-pressed', on ? 'true' : 'false' );
                } );
            }
        }

        /* All reticles, fixed order; the featured one is outlined (cards never reshuffle). */
        var grid = rtEl.querySelector( '.j5-rt-grid' );
        if ( ! grid ) { return; }
        grid.innerHTML = '';
        rt.items.forEach( function ( x, i ) {
            var b = el( 'button', 'j5-rt-card' + ( i === state.feat ? ' j5-rt-card--on' : '' ) );
            b.type = 'button';
            b.setAttribute( 'aria-pressed', i === state.feat ? 'true' : 'false' );
            b.setAttribute( 'data-i', String( i ) );
            var box = el( 'span', 'j5-rt-cimg' );
            var cp = cardPic( x, key );
            setImg( box, cp, '', ( key && ! x.ovr && cp === x.img && ! pick( x.cimg, key ) ) ? turnFor( key ) : '' );
            b.appendChild( box );
            b.appendChild( el( 'span', 'j5-rt-cname', x.name ) );
            if ( rt.toggle && c.label ) {
                var ok = offered( x, c.slug );
                var foot = el( 'span', 'j5-rt-cfoot' );
                var labels = offeredLabels( x );
                var dot = ok ? c.key : ( optBy( 'label', labels[ 0 ] ) || {} ).key;
                foot.appendChild( el( 'span', 'j5-rt-dot j5-rt-dot--' + dotKey( dot ) ) );
                foot.appendChild( document.createTextNode( ok ? c.label : ( labels.length ? labels.join( ' / ' ) + ' Only' : 'Not Offered' ) ) );
                b.appendChild( foot );
                b.classList.toggle( 'j5-rt-card--off', ! ok );
            }
            b.addEventListener( 'click', function () {
                state.feat = i;
                render();
                var f = rtEl.querySelector( '.j5-rt-feature' );
                if ( f && f.getBoundingClientRect().top < 0 ) { f.scrollIntoView( { behavior: 'smooth', block: 'start' } ); }
            } );
            grid.appendChild( b );
        } );
    }

    /* ---- J5-RT-MAIN (Dec 18): the reticle picked on the form becomes the main product
     * picture (instructional when it exists, same picture as the tab's featured one) and
     * an extra first thumbnail in the gallery. The optic's own photos stay one tap away.
     * Overrides Addendum 2 rule 8 for the form pick only; the tab itself never touches it. */
    function formColorKey() {
        if ( ! rt ) { return ''; }
        var c = null;
        if ( rt.field ) { var v = fieldValue( rt.field ); if ( v ) { c = optBy( 'slug', v ); } }
        var k = c ? ( c.key || '' ) : ( rt.field ? '' : ( rt.fixed || '' ) );
        return k === rt.def ? '' : k;
    }

    /* The gallery itself (section 4, window.J5Gallery) owns the thumbnails and viewer.
     * rt.main (option j5_reticle_main_mode): 'inset' = small card over the photo (default),
     * 'replace' = the reticle takes over the main picture, 'off' = leave the photo alone. */
    var mainMode = ( rt && rt.main ) ? rt.main : 'inset';
    function showMainReticle( it, focus ) {
        if ( ! window.J5Gallery || ! it || mainMode === 'off' ) { return; }
        var key = formColorKey();
        var big = featPic( it, key ).u;
        if ( ! big ) { return; }
        var small = cardPic( it, key ) || big;
        if ( mainMode === 'inset' ) {
            window.J5Gallery.setReticle( { full: big, thumb: small, alt: it.name + ' reticle' }, false );
            window.J5Gallery.setInset( { thumb: small, name: it.name }, focus );
            return;
        }
        window.J5Gallery.setReticle( { full: big, thumb: small, alt: it.name + ' reticle' }, focus );
    }
    function dropMainReticle() {
        if ( ! window.J5Gallery ) { return; }
        window.J5Gallery.clearReticle();
        if ( window.J5Gallery.setInset ) { window.J5Gallery.setInset( null ); }
    }

    /* J5-RT-HOLD (Dec 19): true while the reticle pick is the customer's latest pick.
     * Any pick on another selector after it (housing color, size) ends the hold, so the
     * gallery shows that variation's photo instead of keeping the reticle on top. */
    var reticleHold = false;
    var lastOthers = null;
    var rtFields = {};
    if ( rt && rt.items ) { rt.items.forEach( function ( it ) { if ( it.field ) { rtFields[ it.field ] = true; } } ); }
    function otherPicks() {
        if ( ! form ) { return ''; }
        return Array.prototype.map.call( form.querySelectorAll( 'select[name^="attribute_"]' ), function ( s ) {
            return rtFields[ s.name ] ? '' : s.name + '=' + s.value;
        } ).join( '&' );
    }
    window.J5RT = { holdReticle: function () { return reticleHold; } };

    /* Rule 3.5: the reticle picked on the form is featured. A new color pick on the
     * form resets the tab's toggle to it. */
    /* J5-RT-COLORLIST: each Reticle Color row shows the current reticle in that color
     * (the picked reticle, else the shared or first one). No picture -> color dot. */
    function syncColorRows() {
        if ( ! form || ! rt || ! rt.items || ! rt.items.length ) { return; }
        var rows = form.querySelectorAll( '.j5-sw--colorlist .j5-sw-row[data-j5-ckey]' );
        if ( ! rows.length ) { return; }
        var it = rt.items[ 0 ];
        for ( var i = 0; i < rt.items.length; i++ ) {
            var x = rt.items[ i ];
            if ( x.field && fieldValue( x.field ) === x.value ) { it = x; break; }
        }
        Array.prototype.forEach.call( rows, function ( row ) {
            var key = row.getAttribute( 'data-j5-ckey' ) || '';
            var url = ( ! key || key === rt.def ) ? it.img : ( ( it.cimg && it.cimg[ key ] ) || '' );
            var turn = '';
            if ( ! url && it.img && it.ovr ) { url = it.img; }
            if ( ! url && it.img ) { url = it.img; turn = 'hue-rotate(' + ( parseInt( row.getAttribute( 'data-j5-turn' ), 10 ) || 0 ) + 'deg)'; } /* J5-RT-TINT */
            var img = row.querySelector( '.j5-sw-img img' );
            var dot = row.querySelector( '.j5-sw-cdot' );
            if ( img ) {
                if ( url && img.getAttribute( 'src' ) !== url ) { img.setAttribute( 'src', url ); }
                img.style.filter = turn;
                img.hidden = ! url;
            }
            if ( dot ) { dot.hidden = !! url; }
            row.classList.toggle( 'j5-sw-dotonly', ! url );
        } );
    }

    function syncFromForm() {
        swapSwatches();
        syncRowStatus();
        syncColorRows();
        if ( ! rt || ! rtEl || ! rt.items || ! rt.items.length ) { return; }
        var picked = null;
        for ( var i = 0; i < rt.items.length; i++ ) {
            var it = rt.items[ i ];
            if ( it.field && fieldValue( it.field ) === it.value ) { picked = i; break; }
        }
        var others = otherPicks();
        if ( lastOthers !== null && others !== lastOthers ) { reticleHold = false; }
        lastOthers = others;
        if ( picked !== state.lastPick && picked !== null ) { reticleHold = true; }
        var changed = false;
        var pickChanged = picked !== state.lastPick;
        if ( pickChanged ) {
            state.lastPick = picked;
            if ( picked !== null ) { state.feat = picked; }
            changed = true;
        }
        var fcol = rt.field ? fieldValue( rt.field ) : '';
        var colorChanged = fcol !== state.lastFormColor;
        if ( colorChanged ) {
            state.lastFormColor = fcol;
            state.color = null;
            changed = true;
        }
        if ( changed ) { render(); }
        /* Only a real choice moves the main picture. A product with one reticle carries it
         * as a hidden, pre-selected select (J5-VAR-SINGLE-1); that must not replace the
         * optic's photo on page load. */
        var sel = ( picked !== null && form ) ? form.querySelector( 'select[name="' + rt.items[ picked ].field + '"]' ) : null;
        var isChoice = !! sel && ! sel.hasAttribute( 'data-j5-single' );
        if ( picked === null || ! isChoice ) {
            dropMainReticle();
        } else if ( pickChanged ) {
            showMainReticle( rt.items[ picked ], true );
        } else if ( colorChanged ) {
            showMainReticle( rt.items[ picked ], false );   /* new color pictures, same place */
        }
    }

    if ( form ) {
        form.addEventListener( 'j5:var-refresh', syncFromForm );
        if ( window.jQuery ) {
            window.jQuery( form ).on( 'found_variation hide_variation reset_data woocommerce_variation_select_change', function () {
                setTimeout( syncFromForm, 0 );
            } );
        }
    }
    syncFromForm();
    if ( rt && rtEl ) { render(); }
} )();
