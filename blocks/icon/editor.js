/**
 * The icon block, in the editor.
 *
 * No build step and no JSX: createElement is what JSX compiles to anyway.
 * Its own grid rather than assets/picker.js, which builds a body-level modal for classic screens.
 * Title, attributes and supports come from block.json, which the editor already has.
 */
( function ( wp ) {
    'use strict';

    if (
        ! wp ||
        ! wp.blocks ||
        ! wp.element ||
        ! wp.blockEditor ||
        ! wp.components ||
        ! wp.apiFetch ||
        ! wp.i18n ||
        ! wp.serverSideRender
    ) {
        return;
    }

    var el = wp.element.createElement;
    var Fragment = wp.element.Fragment;
    var useEffect = wp.element.useEffect;
    var useState = wp.element.useState;
    var __ = wp.i18n.__;

    var InspectorControls = wp.blockEditor.InspectorControls;
    var useBlockProps = wp.blockEditor.useBlockProps;

    var Button = wp.components.Button;
    var PanelBody = wp.components.PanelBody;
    var Placeholder = wp.components.Placeholder;
    var RangeControl = wp.components.RangeControl;
    var SelectControl = wp.components.SelectControl;
    var Spinner = wp.components.Spinner;
    var TextControl = wp.components.TextControl;

    var NAME = 'ks-icon-manager/icon';

    var PER_PAGE = 48;

    var DEBOUNCE = 250;

    var MAX_SIZE = 256;

    var GRID = {
        display: 'grid',
        gridTemplateColumns: 'repeat(auto-fill, minmax(40px, 1fr))',
        gap: '4px',
        maxHeight: '260px',
        overflowY: 'auto',
        marginTop: '8px'
    };

    var TILE = {
        display: 'flex',
        alignItems: 'center',
        justifyContent: 'center',
        padding: '4px',
        border: '1px solid transparent',
        borderRadius: '2px',
        background: 'none',
        cursor: 'pointer'
    };

    var CHOSEN = Object.assign( {}, TILE, { borderColor: '#2271b1', background: '#f0f6fc' } );

    var CAPTION = {
        margin: '8px 0 0',
        fontSize: '11px',
        color: '#646970',
        wordBreak: 'break-all'
    };

    /**
     * @param {Object}   props          Component props.
     * @param {string}   props.value    The chosen id.
     * @param {Function} props.onChange Called with the id, or '' when cleared.
     *
     * @return {Object} The browser element.
     */
    function Browser( props ) {
        var queryState = useState( '' );
        var query = queryState[ 0 ];
        var setQuery = queryState[ 1 ];

        var setsState = useState( [] );
        var sets = setsState[ 0 ];
        var setSets = setsState[ 1 ];

        var setState = useState( '' );
        var set = setState[ 0 ];
        var setSet = setState[ 1 ];

        // null is "still asking", [] is "asked, and nothing matched".
        var itemsState = useState( null );
        var items = itemsState[ 0 ];
        var setItems = itemsState[ 1 ];

        useEffect( function () {
            var live = true;

            wp.apiFetch( { path: '/ks-icon-manager/v1/sets' } ).then( function ( found ) {
                if ( live ) {
                    setSets( found.filter( function ( entry ) {
                        return entry.enabled;
                    } ) );
                }
            } ).catch( function () {} );

            return function () {
                live = false;
            };
        }, [] );

        useEffect( function () {
            var live = true;

            setItems( null );

            // Debounced inside the effect: the cleanup below cancels a request that has not left yet.
            var timer = window.setTimeout( function () {
                wp.apiFetch( {
                    path: '/ks-icon-manager/v1/icons?per_page=' + PER_PAGE
                        + '&q=' + encodeURIComponent( query )
                        + '&set=' + encodeURIComponent( set )
                } ).then( function ( found ) {
                    if ( live ) {
                        setItems( found );
                    }
                } ).catch( function () {
                    if ( live ) {
                        setItems( [] );
                    }
                } );
            }, DEBOUNCE );

            return function () {
                live = false;
                window.clearTimeout( timer );
            };
        }, [ query, set ] );

        var options = [ { label: __( 'All sets', 'ks-icon-manager' ), value: '' } ].concat(
            sets.map( function ( entry ) {
                return { label: entry.title, value: entry.slug };
            } )
        );

        var grid;

        if ( null === items ) {
            grid = el( Spinner, null );
        } else if ( ! items.length ) {
            grid = el( 'p', { style: CAPTION }, __( 'Nothing matched.', 'ks-icon-manager' ) );
        } else {
            grid = el( 'div', { style: GRID }, items.map( function ( item ) {
                return el(
                    'button',
                    {
                        key: item.id,
                        type: 'button',
                        title: item.id,
                        'aria-label': item.id,
                        'aria-pressed': item.id === props.value,
                        style: item.id === props.value ? CHOSEN : TILE,
                        onClick: function () {
                            props.onChange( item.id );
                        }
                    },
                    // Filtered through wp_kses by the endpoint; React draws SVG no other way.
                    el( 'span', { dangerouslySetInnerHTML: { __html: item.svg } } )
                );
            } ) );
        }

        return el(
            Fragment,
            null,
            el( TextControl, {
                label: __( 'Search', 'ks-icon-manager' ),
                value: query,
                onChange: setQuery,
                __next40pxDefaultSize: true,
                __nextHasNoMarginBottom: true
            } ),
            el( SelectControl, {
                label: __( 'Set', 'ks-icon-manager' ),
                value: set,
                options: options,
                onChange: setSet,
                __next40pxDefaultSize: true,
                __nextHasNoMarginBottom: true
            } ),
            grid,
            el( 'p', { style: CAPTION }, props.value || __( 'No icon chosen', 'ks-icon-manager' ) ),
            props.value
                ? el(
                    Button,
                    {
                        variant: 'link',
                        isDestructive: true,
                        onClick: function () {
                            props.onChange( '' );
                        }
                    },
                    __( 'Clear', 'ks-icon-manager' )
                )
                : null
        );
    }

    /**
     * @param {Object}   attributes    Current attribute values.
     * @param {Function} setAttributes Setter the editor passed to edit().
     *
     * @return {Object} The inspector element.
     */
    function controls( attributes, setAttributes ) {
        return el(
            InspectorControls,
            null,
            el(
                PanelBody,
                { title: __( 'Icon', 'ks-icon-manager' ) },
                el( Browser, {
                    value: attributes.icon,
                    onChange: function ( icon ) {
                        setAttributes( { icon: icon } );
                    }
                } )
            ),
            el(
                PanelBody,
                { title: __( 'Appearance', 'ks-icon-manager' ), initialOpen: false },
                el( RangeControl, {
                    label: __( 'Size', 'ks-icon-manager' ),
                    help: __( 'In pixels. Zero lets the icon take the size of the text around it.', 'ks-icon-manager' ),
                    value: attributes.size,
                    min: 0,
                    max: MAX_SIZE,
                    // The reset button answers with undefined, which saves as null.
                    onChange: function ( size ) {
                        setAttributes( { size: undefined === size ? 0 : size } );
                    },
                    __next40pxDefaultSize: true,
                    __nextHasNoMarginBottom: true
                } ),
                el( TextControl, {
                    label: __( 'Label', 'ks-icon-manager' ),
                    help: __( 'Read out by screen readers. Leave it empty for an icon that only decorates.', 'ks-icon-manager' ),
                    value: attributes.label,
                    onChange: function ( label ) {
                        setAttributes( { label: label } );
                    },
                    __next40pxDefaultSize: true,
                    __nextHasNoMarginBottom: true
                } )
            )
        );
    }

    wp.blocks.registerBlockType( NAME, {
        edit: function ( props ) {
            // serverSideRender answers an empty icon with "Block rendered as empty", which reads as breakage.
            var body = props.attributes.icon
                ? el( wp.serverSideRender, {
                    block: NAME,
                    attributes: props.attributes
                } )
                : el( Placeholder, {
                    label: __( 'Icon', 'ks-icon-manager' ),
                    instructions: __( 'Choose an icon in the block settings.', 'ks-icon-manager' )
                } );

            return el(
                Fragment,
                null,
                controls( props.attributes, props.setAttributes ),
                el( 'div', useBlockProps(), body )
            );
        },

        save: function () {
            return null;
        }
    } );
}( window.wp ) );
