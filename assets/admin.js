/**
 * The Icons screen. Reads through REST, writes through admin-ajax (multipart upload).
 */
( function ( wp, data ) {
    'use strict';

    if (
        ! wp ||
        ! data ||
        ! wp.element ||
        ! wp.components ||
        ! wp.i18n ||
        ! wp.apiFetch ||
        ! wp.url ||
        ! window.fetch ||
        ! window.FormData ||
        ! window.Promise
    ) {
        return;
    }

    var el = wp.element.createElement;
    var Fragment = wp.element.Fragment;
    var useEffect = wp.element.useEffect;
    var useRef = wp.element.useRef;

    var __ = wp.i18n.__;
    var _n = wp.i18n._n;
    var _x = wp.i18n._x;
    var sprintf = wp.i18n.sprintf;

    var apiFetch = wp.apiFetch;
    var addQueryArgs = wp.url.addQueryArgs;

    var Button = wp.components.Button;
    var CheckboxControl = wp.components.CheckboxControl;
    var Notice = wp.components.Notice;
    var SearchControl = wp.components.SearchControl;
    var SelectControl = wp.components.SelectControl;
    var Spinner = wp.components.Spinner;
    var TabPanel = wp.components.TabPanel;

    var PHP_CALL = '\\KonstantinSorokin\\IconManager\\Icon::svg( \'%s\' )';

    var DEBOUNCE = 300;

    /** The My-icons list asks for the most the route's schema allows, then pages. */
    var OWN_PER_PAGE = 200;

    /** Sentinel rootMargin: one page is taller than this, so fetching stays a page ahead. */
    var LOOKAHEAD = '300px 0px';

    var sets = Array.isArray( data.sets ) ? data.sets : [];

    /** useState as a named pair: this file is ES5, so the array cannot be destructured. */
    function useField( initial ) {
        var pair = wp.element.useState( initial );

        return { value: pair[ 0 ], set: pair[ 1 ] };
    }

    function assign( base, changes ) {
        return Object.assign( {}, base, changes );
    }

    function writableSets() {
        return sets.filter( function ( set ) {
            return set.writable;
        } );
    }

    /** Grouped by source, not by a list of slugs: a new library needs no edit here. */
    function isLibrary( set ) {
        return 'library' === set.source;
    }

    function isOwn( set ) {
        return ! isLibrary( set );
    }

    function setBySlug( slug ) {
        return sets.filter( function ( set ) {
            return set.slug === slug;
        } )[ 0 ] || null;
    }

    function options( list ) {
        return list.map( function ( set ) {
            return { label: set.title, value: set.slug };
        } );
    }

    function messageOf( payload ) {
        if ( payload && payload.data && payload.data.message ) {
            return payload.data.message;
        }

        return __( 'The request failed. Reload the page and try again.', 'ks-icon-manager' );
    }

    /** One admin-ajax round trip. `name` keys into data.actions; FormData carries the file. */
    function post( name, fields, file ) {
        var descriptor = data.actions ? data.actions[ name ] : null;

        if ( ! descriptor ) {
            return window.Promise.reject( new Error( messageOf( null ) ) );
        }

        var body = new window.FormData();

        body.append( 'action', descriptor.action );
        body.append( 'nonce', descriptor.nonce );

        Object.keys( fields || {} ).forEach( function ( key ) {
            body.append( key, String( fields[ key ] ) );
        } );

        if ( file ) {
            body.append( 'file', file, file.name );
        }

        return window.fetch( data.actions.ajaxUrl, {
            method: 'POST',
            credentials: 'same-origin',
            body: body
        } ).then( function ( response ) {
            return response.json();
        } ).then( function ( payload ) {
            if ( ! payload || ! payload.success ) {
                throw new Error( messageOf( payload ) );
            }

            return payload.data || {};
        } );
    }

    /**
     * Resolves { items, total }. parse:false because the total is only in X-WP-Total;
     * that also turns off apiFetch's error handling, hence the explicit status check.
     */
    function icons( args ) {
        return apiFetch( {
            path: addQueryArgs( data.rest.icons, args ),
            parse: false
        } ).then( function ( response ) {
            if ( ! response.ok ) {
                throw new Error( __( 'The icons could not be loaded.', 'ks-icon-manager' ) );
            }

            var total = parseInt( response.headers.get( 'X-WP-Total' ), 10 );

            return response.json().then( function ( found ) {
                return {
                    items: Array.isArray( found ) ? found : [],

                    // null, not 0: a proxy that strips the header must not read as "no
                    // results", which would end the list after its first page.
                    total: isNaN( total ) ? null : total
                };
            } );
        } );
    }

    /** The only route on a plain-http admin: navigator.clipboard is secure-context only. */
    function copyByCommand( text ) {
        var field = document.createElement( 'textarea' );
        var done = false;

        field.value = text;
        field.setAttribute( 'readonly', 'readonly' );
        field.style.position = 'fixed';
        field.style.top = '-1000px';
        document.body.appendChild( field );
        field.select();

        try {
            done = true === document.execCommand( 'copy' );
        } catch ( error ) {
            done = false;
        }

        field.blur();
        field.parentNode.removeChild( field );

        return done;
    }

    /**
     * Resolves true only if the clipboard took it: writeText rejects when denied or
     * unfocused, and the fallback may have outlived its transient activation by then.
     */
    function copy( text ) {
        if ( window.navigator && window.navigator.clipboard && window.navigator.clipboard.writeText ) {
            return window.navigator.clipboard.writeText( text ).then( function () {
                return true;
            } ).catch( function () {
                return copyByCommand( text );
            } );
        }

        return window.Promise.resolve( copyByCommand( text ) );
    }

    /** icon.svg is injected as it arrives: the route already ran it through the whitelist. */
    function IconTile( props ) {
        var icon = props.icon;

        var glyph = icon.svg
            ? el( 'span', {
                className: 'ks-icon-manager-grid__svg',
                dangerouslySetInnerHTML: { __html: icon.svg }
            } )
            : el( 'span', { className: 'ks-icon-manager-grid__svg is-missing', 'aria-hidden': true }, '—' );

        return el(
            'li',
            { className: 'ks-icon-manager-grid__item' },
            el(
                'button',
                {
                    type: 'button',
                    className: 'ks-icon-manager-grid__button',
                    // translators: %s: an icon id, such as heroicons:academic-cap:outline.
                    title: sprintf( __( 'Copy %s', 'ks-icon-manager' ), icon.id ),
                    onClick: function () {
                        props.onCopy( icon.id, icon.id );
                    }
                },
                glyph,
                el( 'span', { className: 'ks-icon-manager-grid__name' }, icon.name )
            ),
            el(
                'span',
                { className: 'ks-icon-manager-grid__actions' },
                el(
                    Button,
                    {
                        variant: 'link',
                        // translators: %s: an icon id, such as heroicons:academic-cap:outline.
                        'aria-label': sprintf( __( 'Copy the id %s', 'ks-icon-manager' ), icon.id ),
                        onClick: function () {
                            props.onCopy( icon.id, icon.id );
                        }
                    },
                    _x( 'id', 'copy button, next to an icon', 'ks-icon-manager' )
                ),
                el(
                    Button,
                    {
                        variant: 'link',
                        // translators: %s: an icon id, such as heroicons:academic-cap:outline.
                        'aria-label': sprintf( __( 'Copy a PHP call for %s', 'ks-icon-manager' ), icon.id ),
                        onClick: function () {
                            props.onCopy( sprintf( PHP_CALL, icon.id ), icon.id );
                        }
                    },
                    _x( 'PHP', 'copy button, next to an icon', 'ks-icon-manager' )
                )
            )
        );
    }

    /** Compared, never shown. Newline joins because neither a slug nor a query can hold one. */
    function signature( q, scope ) {
        return scope + '\n' + q;
    }

    /**
     * Panel one: search and copy. The grid grows by sentinel or by button; the button
     * stays for keyboards and for browsers without IntersectionObserver.
     */
    function Browse( props ) {
        var query = useField( '' );
        var scope = useField( '' );
        var items = useField( [] );
        var total = useField( 0 );

        // True from the first paint: the first page is only scheduled after the debounce.
        var busy = useField( true );
        var exhausted = useField( false );
        var error = useField( '' );
        var spoken = useField( '' );

        // Only the newest request may write state.
        var ticket = useRef( 0 );

        // Refs, not state: the observer fires between a response landing and React repainting.
        var run = useRef( { pending: false, key: null, count: 0, page: 0, finished: false } );

        var sentinel = useRef( null );
        var next = useRef( null );

        function allShown( count ) {
            return sprintf(
                // translators: %d: how many icons are on screen.
                _n( 'All %d icon shown.', 'All %d icons shown.', count, 'ks-icon-manager' ),
                count
            );
        }

        function load( wanted, append ) {
            var key = signature( query.value, scope.value );
            var mine = ticket.current + 1;

            // The signature guard closes the window a ticket alone leaves open: the sentinel can fire between a keystroke and its debounced reload.
            if ( append && key !== run.current.key ) {
                return;
            }

            ticket.current = mine;
            run.current.pending = true;
            busy.set( true );
            error.set( '' );

            icons( {
                q: query.value,
                set: scope.value,
                page: wanted,
                per_page: data.limits.perPage
            } ).then( function ( result ) {
                if ( mine !== ticket.current ) {
                    return;
                }

                var count = ( append ? run.current.count : 0 ) + result.items.length;
                var told = null !== result.total;
                var found = told ? ( result.total || count ) : count;

                // The empty page guards an overstated total; a merely short page means the index changed mid-request, not the end.
                // Untold, the page itself decides: a full one may have more behind it.
                var last = 0 === result.items.length
                    || ( told ? count >= found : result.items.length < data.limits.perPage );

                run.current = { pending: false, key: key, count: count, page: wanted, finished: last };

                items.set( append ? function ( previous ) {
                    return previous.concat( result.items );
                } : result.items );

                total.set( found );
                exhausted.set( last );
                busy.set( false );

                // Appends only, as a total. A fresh search clears it so the next append reads as a change: the same sentence twice is read once.
                if ( ! append ) {
                    spoken.set( '' );
                } else if ( last ) {
                    spoken.set( allShown( count ) );
                } else {
                    spoken.set( sprintf(
                        // translators: 1: icons on screen, 2: icons found in total.
                        _n( '%1$d of %2$d icon loaded.', '%1$d of %2$d icons loaded.', found, 'ks-icon-manager' ),
                        count,
                        found
                    ) );
                }
            } ).catch( function ( failure ) {
                if ( mine !== ticket.current ) {
                    return;
                }

                // Only pending is cleared, so the next scroll may retry the same page.
                run.current.pending = false;
                error.set( failure.message || __( 'The icons could not be loaded.', 'ks-icon-manager' ) );
                busy.set( false );
            } );
        }

        function more() {
            if ( run.current.pending || run.current.finished ) {
                return;
            }

            load( run.current.page + 1, true );
        }

        useEffect( function () {
            var timer = window.setTimeout( function () {
                load( 1, false );
            }, DEBOUNCE );

            return function () {
                window.clearTimeout( timer );
            };
        }, [ query.value, scope.value ] );

        useEffect( function () {
            next.current = more;
        } );

        useEffect( function () {
            var node = sentinel.current;

            if ( ! window.IntersectionObserver || ! node || exhausted.value ) {
                return;
            }

            var watcher = new window.IntersectionObserver( function ( entries ) {
                var showing = entries.some( function ( entry ) {
                    return entry.isIntersecting;
                } );

                if ( showing && next.current ) {
                    next.current();
                }
            }, { rootMargin: LOOKAHEAD } );

            watcher.observe( node );

            return function () {
                watcher.disconnect();
            };
        }, [ exhausted.value, items.value.length ] );

        function copied( text, id ) {
            copy( text ).then( function ( done ) {
                if ( done ) {
                    // translators: %s: an icon id.
                    props.onNotice( 'success', sprintf( __( 'Copied: %s', 'ks-icon-manager' ), id ) );

                    return;
                }

                // translators: %s: an icon id.
                props.onNotice( 'error', sprintf( __( 'The clipboard refused %s. The id is on screen — select it and copy it by hand.', 'ks-icon-manager' ), id ) );
            } );
        }

        var enabled = sets.filter( function ( set ) {
            return set.enabled;
        } );

        return el(
            'div',
            { className: 'ks-icon-manager-panel' },
            el(
                'div',
                { className: 'ks-icon-manager-panel__tools' },
                el( SearchControl, {
                    label: __( 'Search icons', 'ks-icon-manager' ),
                    placeholder: __( 'arrow, shield, calendar…', 'ks-icon-manager' ),
                    value: query.value,
                    onChange: query.set,
                    __nextHasNoMarginBottom: true
                } ),
                el( SelectControl, {
                    label: __( 'Set', 'ks-icon-manager' ),
                    value: scope.value,
                    // Same msgid the picker modal and the block use for this filter.
                    options: [ { label: __( 'All sets', 'ks-icon-manager' ), value: '' } ].concat( options( enabled ) ),
                    onChange: scope.set,
                    __next40pxDefaultSize: true,
                    __nextHasNoMarginBottom: true
                } )
            ),
            error.value
                ? el( Notice, { status: 'error', isDismissible: false }, error.value )
                : null,
            el(
                'ul',
                { className: 'ks-icon-manager-grid' },
                items.value.map( function ( icon ) {
                    return el( IconTile, { key: icon.id, icon: icon, onCopy: copied } );
                } )
            ),
            el( 'div', {
                ref: sentinel,
                className: 'ks-icon-manager-panel__sentinel',
                'aria-hidden': true
            } ),
            ! busy.value && 0 === items.value.length
                ? el( 'p', { className: 'ks-icon-manager-panel__empty' }, __( 'Nothing matches. A set has to be installed and switched on before its icons show up here.', 'ks-icon-manager' ) )
                : null,
            busy.value
                ? el(
                    'p',
                    { className: 'ks-icon-manager-panel__loading' },
                    el( Spinner, null ),
                    __( 'Loading icons…', 'ks-icon-manager' )
                )
                : null,
            el(
                'p',
                { className: 'ks-icon-manager-panel__count' },
                sprintf(
                    // translators: 1: icons on screen, 2: icons found in total.
                    __( 'Showing %1$d of %2$d.', 'ks-icon-manager' ),
                    items.value.length,
                    total.value
                ),
                ' ',
                total.value > 0
                    ? el(
                        Button,
                        {
                            variant: 'secondary',
                            disabled: busy.value || exhausted.value,
                            // aria-disabled, not the attribute: a real disable drops the focus on it. more() refuses the clicks it still takes.
                            accessibleWhenDisabled: true,
                            onClick: more
                        },
                        exhausted.value ? allShown( items.value.length ) : __( 'Load more', 'ks-icon-manager' )
                    )
                    : null
            ),
            // In the tree from the first paint: a live region that arrives already carrying its first sentence is not reliably announced.
            el(
                'p',
                {
                    className: 'ks-icon-manager-panel__live screen-reader-text',
                    'aria-live': 'polite'
                },
                spoken.value
            )
        );
    }

    /**
     * Panel two: every set the site has. Libraries carry the download controls; the
     * site's own sets carry the switch only and are deleted one icon at a time.
     */
    function Libraries( props ) {
        var rows = useField( sets.slice() );
        var counts = useField( {} );
        var running = useField( '' );
        var task = useField( '' );
        var progress = useField( '' );
        var saving = useField( false );

        // The localised payload counts files for downloadable sets only, so the icons route fills
        // the gap. Both numbers are floors: that route answers nothing for a set switched off.
        useEffect( function () {
            var live = true;

            sets.filter( isOwn ).forEach( function ( set ) {
                icons( { q: '', set: set.slug, page: 1, per_page: 1 } ).then( function ( result ) {
                    if ( ! live ) {
                        return;
                    }

                    counts.set( function ( previous ) {
                        var found = {};

                        found[ set.slug ] = result.total;

                        return assign( previous, found );
                    } );
                } ).catch( function () {
                    // A count is not worth a notice; the row keeps the number it arrived with.
                } );
            } );

            return function () {
                live = false;
            };
        }, [] );

        function countOf( set ) {
            var found = counts.value[ set.slug ];

            return Math.max( set.files, 'number' === typeof found ? found : 0 );
        }

        function locked() {
            return '' !== running.value || ! data.paths.writable;
        }

        function begin( set, which, message ) {
            running.set( set.slug );
            task.set( which );
            progress.set( message );
        }

        function finish() {
            running.set( '' );
            task.set( '' );
            progress.set( '' );
        }

        /**
         * The row repaints only once the write returns, so a refused save leaves the checkbox
         * alone; the flip applies to the newest list, since install and delete rewrite rows mid-save.
         */
        function toggle( slug, enabled ) {
            var body = {};

            body[ data.option.disabledSets ] = rows.value.filter( function ( row ) {
                return row.slug === slug ? ! enabled : ! row.enabled;
            } ).map( function ( row ) {
                return row.slug;
            } );

            saving.set( true );

            apiFetch( { path: '/wp/v2/settings', method: 'POST', data: body } ).then( function () {
                rows.set( function ( previous ) {
                    return previous.map( function ( row ) {
                        return row.slug === slug ? assign( row, { enabled: enabled } ) : row;
                    } );
                } );

                // The module-level list too: Browse builds its set filter from it, and a set
                // switched off here would otherwise stay on offer there until a page reload.
                sets.forEach( function ( set, index ) {
                    if ( set.slug === slug ) {
                        sets[ index ] = assign( set, { enabled: enabled } );
                    }
                } );

                props.onNotice( 'success', __( 'Saved.', 'ks-icon-manager' ) );
            } ).catch( function ( failure ) {
                props.onNotice( 'error', failure.message || __( 'The setting could not be saved.', 'ks-icon-manager' ) );
            } ).then( function () {
                saving.set( false );
            } );
        }

        function install( set ) {
            begin(
                set,
                'install',
                // translators: %s: an icon set's name.
                sprintf( __( 'Downloading %s. This takes a while and must not be interrupted.', 'ks-icon-manager' ), set.title )
            );

            post( 'install', { set: set.slug } ).then( function ( result ) {
                rows.set( function ( previous ) {
                    return previous.map( function ( row ) {
                        return row.slug === set.slug
                            ? assign( row, {
                                installed: true,
                                installedVersion: set.version,
                                files: result.files || row.files
                            } )
                            : row;
                    } );
                } );

                props.onNotice( 'success', result.message || __( 'The library was installed.', 'ks-icon-manager' ) );
            } ).catch( function ( failure ) {
                props.onNotice( 'error', failure.message );
            } ).then( finish );
        }

        function remove( set ) {
            var count = set.files;

            // Named and counted: Delete stands beside Install, and the misclick costs a re-download.
            var warning = sprintf(
                // translators: 1: an icon set's name, 2: number of files that will be deleted.
                _n(
                    'Delete %1$s? %2$d file is removed from this site\'s uploads, and anything already drawn from the set renders nothing until it is installed again.',
                    'Delete %1$s? %2$d files are removed from this site\'s uploads, and anything already drawn from the set renders nothing until it is installed again.',
                    count,
                    'ks-icon-manager'
                ),
                set.title,
                count
            );

            if ( ! window.confirm( warning ) ) {
                return;
            }

            begin(
                set,
                'remove',
                // translators: %s: an icon set's name.
                sprintf( __( 'Removing %s. Its files are being deleted.', 'ks-icon-manager' ), set.title )
            );

            post( 'remove', { set: set.slug } ).then( function ( result ) {
                rows.set( function ( previous ) {
                    return previous.map( function ( row ) {
                        return row.slug === set.slug
                            ? assign( row, {
                                installed: false,
                                installedVersion: '',
                                files: 0,
                                updatedAt: 0,
                                updatedAtText: ''
                            } )
                            : row;
                    } );
                } );

                props.onNotice( 'success', result.message || __( 'The library was removed.', 'ks-icon-manager' ) );
            } ).catch( function ( failure ) {
                props.onNotice( 'error', failure.message );
            } ).then( finish );
        }

        function switchFor( set ) {
            return el( CheckboxControl, {
                label: set.title,
                help: [ set.typeLabel, set.slug ].join( ' · ' ),
                checked: set.enabled,
                disabled: saving.value,
                onChange: function ( checked ) {
                    toggle( set.slug, checked );
                },
                __nextHasNoMarginBottom: true
            } );
        }

        function libraryRow( set ) {
            var installed = set.installed;
            var mine = running.value === set.slug;

            return el(
                'li',
                { key: set.slug, className: 'ks-icon-manager-library' },
                el(
                    'div',
                    { className: 'ks-icon-manager-library__facts' },
                    switchFor( set ),
                    el(
                        'p',
                        { className: 'ks-icon-manager-library__state' },
                        installed
                            ? sprintf(
                                // translators: 1: version number, 2: number of files.
                                _n( 'Version %1$s, %2$d file.', 'Version %1$s, %2$d files.', set.files, 'ks-icon-manager' ),
                                set.installedVersion || set.version,
                                set.files
                            )
                            : __( 'Not installed.', 'ks-icon-manager' ),
                        set.updatedAtText
                            ? ' ' + sprintf(
                                // translators: %s: a formatted date and time.
                                __( 'Last updated %s.', 'ks-icon-manager' ),
                                set.updatedAtText
                            )
                            : '',
                        installed && set.version && set.installedVersion && set.version !== set.installedVersion
                            ? ' ' + sprintf(
                                // translators: %s: the version the plugin pins.
                                __( 'This plugin pins %s.', 'ks-icon-manager' ),
                                set.version
                            )
                            : ''
                    ),
                    el(
                        'p',
                        { className: 'ks-icon-manager-library__licence' },
                        [ set.license, set.attribution ].filter( Boolean ).join( ' — ' ),
                        set.homepage ? ' ' : null,
                        set.homepage
                            ? el( 'a', { href: set.homepage, target: '_blank', rel: 'noreferrer noopener' }, set.homepage )
                            : null
                    )
                ),
                el(
                    'div',
                    { className: 'ks-icon-manager-library__actions' },
                    el(
                        Button,
                        {
                            variant: 'primary',
                            isBusy: mine && 'install' === task.value,
                            disabled: locked(),
                            onClick: function () {
                                install( set );
                            }
                        },
                        installed ? __( 'Update', 'ks-icon-manager' ) : __( 'Install', 'ks-icon-manager' )
                    ),
                    installed
                        ? el(
                            Button,
                            {
                                variant: 'secondary',
                                isDestructive: true,
                                isBusy: mine && 'remove' === task.value,
                                disabled: locked(),
                                onClick: function () {
                                    remove( set );
                                }
                            },
                            __( 'Delete', 'ks-icon-manager' )
                        )
                        : null
                )
            );
        }

        function ownRow( set ) {
            var count = countOf( set );

            return el(
                'li',
                { key: set.slug, className: 'ks-icon-manager-set' },
                switchFor( set ),
                el(
                    'p',
                    { className: 'ks-icon-manager-set__count' },
                    sprintf(
                        // translators: %d: how many icons a set holds.
                        _n( '%d icon', '%d icons', count, 'ks-icon-manager' ),
                        count
                    )
                )
            );
        }

        var libraries = rows.value.filter( isLibrary );
        var own = rows.value.filter( isOwn );

        return el(
            'div',
            { className: 'ks-icon-manager-panel' },
            el(
                Notice,
                { status: 'warning', isDismissible: false },
                __( 'Switching a set off hides it from search and from every picker. Icons already placed from it keep rendering, so no live page goes blank — but nobody can choose a new one until the set is switched back on.', 'ks-icon-manager' )
            ),
            libraries.length
                ? el(
                    'section',
                    { className: 'ks-icon-manager-group' },
                    el( 'h2', { className: 'ks-icon-manager-group__title' }, __( 'Downloadable libraries', 'ks-icon-manager' ) ),
                    // Names the host an egress proxy has to allow; licences differ per set and are named per row.
                    el( 'p', { className: 'ks-icon-manager-panel__lead' }, __( 'Libraries are downloaded from the npm registry (registry.npmjs.org) at the version this plugin pins, one at a time. Each archive is checked against a recorded byte count and SHA-256 before anything is written. The licence and attribution beside each library stay on this screen because its licence asks for them.', 'ks-icon-manager' ) ),
                    progress.value
                        ? el( Notice, { status: 'info', isDismissible: false }, progress.value )
                        : null,
                    el( 'ul', { className: 'ks-icon-manager-libraries' }, libraries.map( libraryRow ) )
                )
                : null,
            own.length
                ? el(
                    'section',
                    { className: 'ks-icon-manager-group' },
                    el( 'h2', { className: 'ks-icon-manager-group__title' }, __( 'This site\'s own sets', 'ks-icon-manager' ) ),
                    el( 'p', { className: 'ks-icon-manager-group__note' }, __( 'These hold drawings uploaded here, so nothing on this screen deletes them: icons come off one at a time under My icons.', 'ks-icon-manager' ) ),
                    el( 'ul', { className: 'ks-icon-manager-sets' }, own.map( ownRow ) )
                )
                : null
        );
    }

    /** Panel three: the site's own drawings — upload, rename, delete. */
    function Own( props ) {
        var writable = writableSets();
        var target = useField( writable.length ? writable[ 0 ].slug : 'custom' );
        var replace = useField( false );
        var dragging = useField( false );
        var busy = useField( false );
        var report = useField( [] );
        var list = useField( [] );
        var loading = useField( false );
        var more = useField( false );
        var picker = useRef( null );

        // Same guard Browse carries: switching sets faster than the round trip would
        // otherwise let the previous set's answer land under the new set's label.
        var ticket = useRef( 0 );
        var page = useRef( 1 );
        var shown = useRef( 0 );

        function fetchPage( wanted, append ) {
            var mine = ticket.current + 1;

            ticket.current = mine;
            loading.set( true );

            // OWN_PER_PAGE is the ceiling the route's schema allows, so a set with more
            // than that needs the button below — without it the rest could be neither
            // renamed nor deleted.
            icons( { q: '', set: target.value, page: wanted, per_page: OWN_PER_PAGE } ).then( function ( result ) {
                if ( mine !== ticket.current ) {
                    return;
                }

                page.current = wanted;
                shown.current = ( append ? shown.current : 0 ) + result.items.length;

                list.set( append ? function ( previous ) {
                    return previous.concat( result.items );
                } : result.items );

                more.set( null === result.total
                    ? result.items.length >= OWN_PER_PAGE
                    : shown.current < result.total );

                loading.set( false );
            } ).catch( function () {
                if ( mine !== ticket.current ) {
                    return;
                }

                if ( ! append ) {
                    list.set( [] );
                    shown.current = 0;
                }

                more.set( false );
                loading.set( false );
            } );
        }

        function refresh() {
            fetchPage( 1, false );
        }

        useEffect( refresh, [ target.value ] );

        /** One request per file, in sequence: each "what was removed" report names one icon. */
        function upload( files ) {
            var queue = Array.prototype.slice.call( files || [] );

            // The same two conditions that disable the button: a drop bypasses it, and a
            // second batch mid-flight would clear the first batch's report.
            if ( ! queue.length || busy.value || ! data.paths.writable ) {
                return;
            }

            busy.set( true );
            report.set( [] );

            queue.reduce( function ( chain, file ) {
                return chain.then( function () {
                    return post( 'upload', {
                        set: target.value,
                        overwrite: replace.value ? '1' : ''
                    }, file ).then( function ( result ) {
                        report.set( function ( previous ) {
                            return previous.concat( [ {
                                ok: true,
                                name: result.name || file.name,
                                removed: result.removed || []
                            } ] );
                        } );
                    } ).catch( function ( failure ) {
                        report.set( function ( previous ) {
                            return previous.concat( [ {
                                ok: false,
                                name: file.name,
                                removed: [],
                                message: failure.message
                            } ] );
                        } );
                    } );
                } );
            }, window.Promise.resolve() ).then( function () {
                busy.set( false );
                refresh();
            } );
        }

        function rename( icon ) {
            var wanted = window.prompt( __( 'A new name — lower-case letters, digits and hyphens.', 'ks-icon-manager' ), icon.name );

            if ( ! wanted || wanted === icon.name ) {
                return;
            }

            post( 'rename', { id: icon.id, name: wanted } ).then( function ( result ) {
                props.onNotice( 'success', result.message );
                refresh();
            } ).catch( function ( failure ) {
                props.onNotice( 'error', failure.message );
            } );
        }

        function remove( icon ) {
            // translators: %s: an icon id.
            if ( ! window.confirm( sprintf( __( 'Delete %s? Pages already using it will render nothing.', 'ks-icon-manager' ), icon.id ) ) ) {
                return;
            }

            post( 'delete', { id: icon.id } ).then( function ( result ) {
                props.onNotice( 'success', result.message );
                refresh();
            } ).catch( function ( failure ) {
                props.onNotice( 'error', failure.message );
            } );
        }

        var chosen = setBySlug( target.value );

        return el(
            'div',
            { className: 'ks-icon-manager-panel' },
            el(
                'div',
                { className: 'ks-icon-manager-panel__tools' },
                el( SelectControl, {
                    label: __( 'Set', 'ks-icon-manager' ),
                    value: target.value,
                    options: options( writable ),
                    onChange: target.set,
                    __next40pxDefaultSize: true,
                    __nextHasNoMarginBottom: true
                } ),
                el( CheckboxControl, {
                    label: __( 'Replace an icon of the same name', 'ks-icon-manager' ),
                    checked: replace.value,
                    onChange: replace.set,
                    __nextHasNoMarginBottom: true
                } )
            ),
            chosen && ! chosen.enabled
                ? el( Notice, { status: 'warning', isDismissible: false }, __( 'This set is switched off, so its icons are hidden from search and from the pickers. They still render where they are already used.', 'ks-icon-manager' ) )
                : null,
            el(
                'div',
                {
                    className: 'ks-icon-manager-drop' + ( dragging.value ? ' is-dragging' : '' ),
                    onDragOver: function ( event ) {
                        event.preventDefault();
                        dragging.set( true );
                    },
                    onDragLeave: function () {
                        dragging.set( false );
                    },
                    onDrop: function ( event ) {
                        event.preventDefault();
                        dragging.set( false );
                        upload( event.dataTransfer && event.dataTransfer.files );
                    }
                },
                el( 'p', null, sprintf(
                    // translators: %s: a file size, such as 256 KB.
                    __( 'Drop .svg files here, up to %s each. Every file is rebuilt from a whitelist before it is stored, and you are shown what came out.', 'ks-icon-manager' ),
                    data.limits.maxUploadText
                ) ),
                el(
                    Button,
                    {
                        variant: 'secondary',
                        isBusy: busy.value,
                        disabled: busy.value || ! data.paths.writable,
                        onClick: function () {
                            if ( picker.current ) {
                                picker.current.click();
                            }
                        }
                    },
                    __( 'Choose files', 'ks-icon-manager' )
                ),
                el( 'input', {
                    ref: picker,
                    type: 'file',
                    accept: '.svg,image/svg+xml',
                    multiple: true,
                    className: 'ks-icon-manager-drop__input',
                    onChange: function ( event ) {
                        upload( event.target.files );
                        event.target.value = '';
                    }
                } )
            ),
            // Focus stays on the button that started the upload, so this region is the report's only route to a screen reader.
            el(
                'ul',
                { className: 'ks-icon-manager-report', 'aria-live': 'polite' },
                report.value.map( function ( entry, index ) {
                    return el(
                        'li',
                        { key: entry.name + index, className: entry.ok ? 'is-ok' : 'is-refused' },
                        el( 'strong', null, entry.name ),
                        ' ',
                        entry.ok
                            ? ( entry.removed.length
                                ? sprintf(
                                    // translators: %s: a comma-separated list of removed elements and attributes.
                                    __( 'stored. Removed: %s.', 'ks-icon-manager' ),
                                    entry.removed.join( ', ' )
                                )
                                : __( 'stored, with nothing removed.', 'ks-icon-manager' ) )
                            : entry.message
                    );
                } )
            ),
            loading.value ? el( Spinner, null ) : null,
            el(
                'ul',
                { className: 'ks-icon-manager-own' },
                list.value.map( function ( icon ) {
                    return el(
                        'li',
                        { key: icon.id, className: 'ks-icon-manager-own__item' },
                        icon.svg
                            ? el( 'span', {
                                className: 'ks-icon-manager-grid__svg',
                                dangerouslySetInnerHTML: { __html: icon.svg }
                            } )
                            : null,
                        el( 'code', null, icon.id ),
                        el( Button, { variant: 'link', onClick: function () {
                            rename( icon );
                        } }, __( 'Rename', 'ks-icon-manager' ) ),
                        el( Button, { variant: 'link', isDestructive: true, onClick: function () {
                            remove( icon );
                        } }, __( 'Delete', 'ks-icon-manager' ) )
                    );
                } )
            ),
            more.value
                ? el( Button, {
                    variant: 'secondary',
                    disabled: loading.value,
                    onClick: function () {
                        fetchPage( page.current + 1, true );
                    }
                }, __( 'Show more', 'ks-icon-manager' ) )
                : null,
            ! loading.value && 0 === list.value.length
                ? el( 'p', { className: 'ks-icon-manager-panel__empty' }, __( 'This set has no icons of yours yet.', 'ks-icon-manager' ) )
                : null
        );
    }

    function App() {
        var notice = useField( null );

        function announce( status, text ) {
            notice.set( { status: status, text: text } );
        }

        var tabs = [
            { name: 'browse', title: __( 'Browse', 'ks-icon-manager' ) },
            { name: 'libraries', title: __( 'Libraries', 'ks-icon-manager' ) },
            { name: 'own', title: __( 'My icons', 'ks-icon-manager' ) }
        ];

        return el(
            Fragment,
            null,
            data.paths.writable
                ? null
                : el(
                    Notice,
                    { status: 'error', isDismissible: false },
                    sprintf(
                        // translators: %s: an absolute directory path.
                        __( '%s is not writable. Nothing can be downloaded or uploaded until that changes.', 'ks-icon-manager' ),
                        data.paths.root
                    )
                ),
            notice.value
                ? el(
                    Notice,
                    {
                        status: notice.value.status,
                        onRemove: function () {
                            notice.set( null );
                        }
                    },
                    notice.value.text
                )
                : null,
            el(
                TabPanel,
                { className: 'ks-icon-manager-tabs', tabs: tabs },
                function ( tab ) {
                    if ( 'libraries' === tab.name ) {
                        return el( Libraries, { onNotice: announce } );
                    }

                    if ( 'own' === tab.name ) {
                        return el( Own, { onNotice: announce } );
                    }

                    return el( Browse, { onNotice: announce } );
                }
            )
        );
    }

    var node = document.getElementById( 'ksIconManagerApp' );

    if ( ! node ) {
        return;
    }

    // createRoot empties the node, which is what makes the no-JS paragraph inside it a fallback.
    if ( wp.element.createRoot ) {
        wp.element.createRoot( node ).render( el( App ) );
    } else {
        wp.element.render( el( App ), node );
    }
}( window.wp, window.ksIconManagerData ) );
