/**
 * The icon field and the modal it opens. Vanilla: these fields sit in classic
 * metaboxes and term forms, where nothing of the block editor is loaded. One modal
 * serves every field on the screen.
 */
( function () {
    'use strict';

    var settings = window.ksIconManagerPicker;

    if ( ! settings || ! settings.endpoint ) {
        return;
    }

    var PER_PAGE = 60;
    var DEBOUNCE = 250;

    var modal = null;
    var field = null;
    var trigger = null;
    var restricted = false;
    var page = 1;

    /** null until a response says otherwise: "not told" is not the same as "none". */
    var total = null;
    var timer = null;

    /** Bumped on every request and on close, so a slow answer cannot land on a newer search. */
    var sequence = 0;

    function make( tag, className ) {
        var node = document.createElement( tag );

        if ( className ) {
            node.className = className;
        }

        return node;
    }

    function option( value, label ) {
        var node = document.createElement( 'option' );

        node.value = value;
        node.textContent = label;

        return node;
    }

    function build() {
        var root = make( 'div', 'ks-icon-modal' );
        var dialog = make( 'div', 'ks-icon-modal__dialog' );
        var head = make( 'div', 'ks-icon-modal__head' );
        var search = make( 'input', 'ks-icon-modal__search' );
        var sets = make( 'select', 'ks-icon-modal__sets' );
        var close = make( 'button', 'ks-icon-modal__close' );
        var grid = make( 'div', 'ks-icon-modal__grid' );
        var status = make( 'p', 'ks-icon-modal__status' );
        var more = make( 'button', 'button ks-icon-modal__more' );

        root.setAttribute( 'hidden', '' );

        dialog.setAttribute( 'role', 'dialog' );
        dialog.setAttribute( 'aria-modal', 'true' );
        dialog.setAttribute( 'aria-label', settings.i18n.title );

        // Focusable without being tabbable: where focus starts and where hold() puts it back.
        dialog.setAttribute( 'tabindex', '-1' );

        search.type = 'search';
        search.placeholder = settings.i18n.search;
        search.setAttribute( 'aria-label', settings.i18n.search );

        sets.setAttribute( 'aria-label', settings.i18n.allSets );

        close.type = 'button';
        close.setAttribute( 'aria-label', settings.i18n.close );
        close.textContent = '×';

        // The grid changes under a search field that keeps the focus; nothing else would say so.
        status.setAttribute( 'aria-live', 'polite' );

        more.type = 'button';
        more.textContent = settings.i18n.more;
        more.hidden = true;

        head.appendChild( search );
        head.appendChild( sets );
        head.appendChild( close );

        dialog.appendChild( head );
        dialog.appendChild( grid );
        dialog.appendChild( status );
        dialog.appendChild( more );

        root.appendChild( dialog );
        document.body.appendChild( root );

        // Only a click that targets the backdrop itself: one that started inside and ended out
        // here still targets what it started on, and closing would throw away a drag-select.
        root.addEventListener( 'click', function ( event ) {
            if ( event.target === root ) {
                shut();
            }
        } );

        // On the document: focus reaches document.body often enough — a click on a grid gap, a
        // focused tile destroyed by the next search — and a dialog-bound listener would go deaf.
        document.addEventListener( 'keydown', keys );
        document.addEventListener( 'focusin', hold );

        close.addEventListener( 'click', shut );

        search.addEventListener( 'input', function () {
            window.clearTimeout( timer );
            timer = window.setTimeout( function () {
                load( true );
            }, DEBOUNCE );
        } );

        sets.addEventListener( 'change', function () {
            load( true );
        } );

        more.addEventListener( 'click', function () {
            page += 1;
            load( false );
        } );

        grid.addEventListener( 'click', function ( event ) {
            var tile = event.target.closest( '[data-id]' );

            if ( tile ) {
                choose( tile );
            }
        } );

        return {
            root: root,
            dialog: dialog,
            search: search,
            sets: sets,
            grid: grid,
            status: status,
            more: more
        };
    }

    function focusable() {
        var nodes = modal.dialog.querySelectorAll( 'button, input, select, textarea, [href]' );

        return Array.prototype.filter.call( nodes, function ( node ) {
            return ! node.disabled && ! node.hidden && null !== node.offsetParent;
        } );
    }

    function isOpen() {
        return !! modal && ! modal.root.hasAttribute( 'hidden' );
    }

    function hold( event ) {
        if ( ! isOpen() || modal.root.contains( event.target ) ) {
            return;
        }

        modal.dialog.focus();
    }

    function keys( event ) {
        if ( ! isOpen() ) {
            return;
        }

        if ( 'Escape' === event.key ) {
            event.preventDefault();
            shut();

            return;
        }

        if ( 'Tab' !== event.key ) {
            return;
        }

        var nodes = focusable();
        var active = document.activeElement;

        if ( ! nodes.length ) {
            event.preventDefault();
            modal.dialog.focus();

            return;
        }

        var first = nodes[ 0 ];
        var last = nodes[ nodes.length - 1 ];

        // Focus on the dialog itself or outside it: re-enter at the edge the direction implies,
        // or the key goes unprevented and Tab walks into the admin bar behind the modal.
        if ( active === modal.dialog || ! modal.dialog.contains( active ) ) {
            event.preventDefault();
            ( event.shiftKey ? last : first ).focus();

            return;
        }

        if ( event.shiftKey && active === first ) {
            event.preventDefault();
            last.focus();
        } else if ( ! event.shiftKey && active === last ) {
            event.preventDefault();
            first.focus();
        }
    }

    /** A restricted field gets no "all" option: it would search the sets the caller ruled out. */
    function fillSets( target ) {
        var wanted = ( target.getAttribute( 'data-sets' ) || '' ).split( ',' ).filter( Boolean );

        restricted = target.hasAttribute( 'data-restricted' );

        var list = ( settings.sets || [] ).filter( function ( set ) {
            return ! restricted || -1 !== wanted.indexOf( set.slug );
        } );

        modal.sets.innerHTML = '';

        if ( ! restricted ) {
            modal.sets.appendChild( option( '', settings.i18n.allSets ) );
        }

        list.forEach( function ( set ) {
            modal.sets.appendChild( option( set.slug, set.title ) );
        } );
    }

    function open( target, button ) {
        if ( ! modal ) {
            modal = build();
        }

        field = target;
        trigger = button;

        fillSets( target );

        modal.search.value = '';
        modal.root.removeAttribute( 'hidden' );
        document.body.classList.add( 'ks-icon-modal-open' );

        // The dialog, not the search field: focus on the container is what makes a screen reader
        // read its name and modality first. The first Tab still arrives at the search field.
        modal.dialog.focus();

        load( true );
    }

    function shut() {
        if ( ! modal || modal.root.hasAttribute( 'hidden' ) ) {
            return;
        }

        sequence += 1;

        // The debounce outlives the modal otherwise: a keystroke 250ms before closing would
        // fire a request against a hidden dialog.
        window.clearTimeout( timer );

        modal.root.setAttribute( 'hidden', '' );
        document.body.classList.remove( 'ks-icon-modal-open' );

        if ( trigger ) {
            trigger.focus();
        }

        field = null;
        trigger = null;
    }

    function load( reset ) {
        if ( reset ) {
            page = 1;
            modal.grid.innerHTML = '';
        }

        // Restricted to sets that are all switched off: an empty `set` would read as "every set".
        if ( restricted && ! modal.sets.options.length ) {
            modal.status.textContent = settings.i18n.noSets;
            modal.more.hidden = true;

            return;
        }

        var mine = ++sequence;

        var url = settings.endpoint
            + '?per_page=' + PER_PAGE
            + '&page=' + page
            + '&q=' + encodeURIComponent( modal.search.value )
            + '&set=' + encodeURIComponent( modal.sets.value || '' );

        modal.status.textContent = settings.i18n.loading;
        modal.more.hidden = true;

        var asked = page;
        var found = null;

        window.fetch( url, {
            credentials: 'same-origin',
            headers: { 'X-WP-Nonce': settings.nonce }
        } ).then( function ( response ) {
            if ( ! response.ok ) {
                throw new Error( String( response.status ) );
            }

            // Read into a local, not into `total`: this runs for superseded answers too, and
            // assigning here would let an older search decide how many results a newer one has.
            // null rather than 0 for a missing header — a proxy that strips it must not read
            // as "no results", which would hide the button on the first page.
            found = parseInt( response.headers.get( 'X-WP-Total' ), 10 );

            return response.json();
        } ).then( function ( items ) {
            if ( mine === sequence ) {
                total = isNaN( found ) ? null : found;

                draw( items );
            }
        } ).catch( function () {
            if ( mine !== sequence ) {
                return;
            }

            // Rolled back, and the button comes back: without both, one failed page leaves
            // the list stuck with no way to ask for the rest.
            page = asked > 1 ? asked - 1 : 1;

            modal.status.textContent = settings.i18n.failed;
            modal.more.hidden = ! modal.grid.childElementCount;
        } );
    }

    function draw( items ) {
        items.forEach( function ( item ) {
            var tile = make( 'button', 'ks-icon-modal__tile' );
            var art = make( 'span', 'ks-icon-modal__art' );
            var name = make( 'span', 'ks-icon-modal__name' );

            tile.type = 'button';
            tile.title = item.id;
            tile.setAttribute( 'data-id', item.id );

            // innerHTML because SVG has no textContent form; the endpoint ran it through wp_kses.
            art.innerHTML = item.svg;

            name.textContent = item.variant ? item.name + ' · ' + item.variant : item.name;

            tile.appendChild( art );
            tile.appendChild( name );
            modal.grid.appendChild( tile );
        } );

        var shown = modal.grid.childElementCount;

        modal.status.textContent = shown ? '' : settings.i18n.none;

        // An unknown total falls back to the page itself: a full page means there may be more,
        // a short one is the end.
        modal.more.hidden = null === total ? items.length < PER_PAGE : shown >= total;
    }

    function choose( tile ) {
        var target = field;

        if ( ! target ) {
            return;
        }

        var id = tile.getAttribute( 'data-id' );

        target.querySelector( '[data-ks-icon-picker="input"]' ).value = id;

        paint( target, id, tile.querySelector( '.ks-icon-modal__art' ).innerHTML );
        announce( target );
        shut();
    }

    function clear( target ) {
        target.querySelector( '[data-ks-icon-picker="input"]' ).value = '';

        paint( target, '', '' );
        announce( target );
    }

    /** Assigning .value raises nothing: a dirty-form guard watching the input needs this. */
    function announce( target ) {
        target.querySelector( '[data-ks-icon-picker="input"]' ).dispatchEvent(
            new Event( 'change', { bubbles: true } )
        );
    }

    /** The same three shapes Picker::preview() prints, so the two stay interchangeable. */
    function paint( target, id, svg ) {
        var preview = target.querySelector( '[data-ks-icon-picker="preview"]' );
        var button = target.querySelector( '[data-ks-icon-picker="clear"]' );

        preview.innerHTML = '';

        if ( id ) {
            var art = make( 'span', 'ks-icon-picker__art' );
            var code = make( 'code', 'ks-icon-picker__id' );

            art.innerHTML = svg;
            code.textContent = id;

            preview.appendChild( art );
            preview.appendChild( code );
        } else {
            var empty = make( 'span', 'ks-icon-picker__empty' );

            empty.textContent = settings.i18n.empty;
            preview.appendChild( empty );
        }

        if ( button ) {
            button.hidden = ! id;
        }
    }

    // Delegated: fields arrive after this file runs — a repeater row, a term form drawn by ajax.
    document.addEventListener( 'click', function ( event ) {
        var button = event.target.closest ? event.target.closest( '[data-ks-icon-picker]' ) : null;

        if ( ! button ) {
            return;
        }

        var action = button.getAttribute( 'data-ks-icon-picker' );

        if ( 'choose' !== action && 'clear' !== action ) {
            return;
        }

        var target = button.closest( '[data-ks-icon-picker="field"]' );

        if ( ! target ) {
            return;
        }

        event.preventDefault();

        if ( 'choose' === action ) {
            open( target, button );
        } else {
            clear( target );
        }
    } );
}() );
