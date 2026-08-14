<?php
/**
 * What an SVG is allowed to contain.
 *
 * @author  Konstantin Sorokin
 * @link    https://konstantinsorokin.com
 * @package ks-icon-manager
 */

declare( strict_types=1 );

namespace KonstantinSorokin\IconManager\Sanitizer;

defined( 'ABSPATH' ) || exit;

final class AllowList {

    /** Carried by every allowed element; paint included, being legal on anything that draws. */
    private const array SHARED = [
        'id',
        'class',
        'role',
        'focusable',
        'aria-hidden',
        'aria-label',
        'data-slot',
        'transform',
        'fill',
        'fill-rule',
        'fill-opacity',
        'stroke',
        'stroke-width',
        'stroke-linecap',
        'stroke-linejoin',
        'stroke-dasharray',
        'stroke-dashoffset',
        'stroke-opacity',
        'opacity',
        'color',
        'clip-path',
        'clip-rule',
        'mask',
    ];

    /**
     * WAI-ARIA globals a caller may put on a rendered root, on top of the two in SHARED.
     * A list, not a pattern: wp_kses() wildcards data-* and nothing else, so this is the
     * contract between Renderer::extraAttributes() and wpKses().
     */
    private const array ARIA = [
        'aria-atomic',
        'aria-busy',
        'aria-controls',
        'aria-current',
        'aria-describedby',
        'aria-description',
        'aria-details',
        'aria-flowto',
        'aria-hidden',
        'aria-keyshortcuts',
        'aria-label',
        'aria-labelledby',
        'aria-live',
        'aria-owns',
        'aria-relevant',
        'aria-roledescription',
    ];

    /**
     * Element => the geometry attributes only that element takes, on top of SHARED.
     *
     * Absent means forbidden; the omissions that matter: `script` and every `on*` execute;
     * `style` carries `@import`; `foreignObject` smuggles HTML past an SVG-shaped check;
     * `image`, `animate`, `set`, `handler` and `iframe` fetch a URL — as does an external
     * `href` on `use`, allowed here but narrowed to `#local` by valueIsSafe().
     *
     * `xmlns` never arrives as an attribute (libxml reports namespaces separately) but
     * stays listed for wpKses(), which guards rendered markup where the root carries it.
     *
     * @var array<string, list<string>>
     */
    private const array ELEMENTS = [
        'svg'            => [ 'xmlns', 'viewBox', 'preserveAspectRatio', 'width', 'height', 'x', 'y' ],
        'g'              => [],
        'path'           => [ 'd' ],
        'circle'         => [ 'cx', 'cy', 'r' ],
        'ellipse'        => [ 'cx', 'cy', 'rx', 'ry' ],
        'rect'           => [ 'x', 'y', 'width', 'height', 'rx', 'ry' ],
        'line'           => [ 'x1', 'y1', 'x2', 'y2' ],
        'polyline'       => [ 'points' ],
        'polygon'        => [ 'points' ],
        'defs'           => [],
        'clipPath'       => [],
        'mask'           => [ 'x', 'y', 'width', 'height' ],
        'use'            => [ 'x', 'y', 'width', 'height', 'href', 'xlink:href' ],
        'title'          => [],
        'desc'           => [],
        'linearGradient' => [ 'x1', 'y1', 'x2', 'y2', 'gradientUnits', 'gradientTransform' ],
        'radialGradient' => [ 'cx', 'cy', 'r', 'gradientUnits', 'gradientTransform' ],
        'stop'           => [ 'offset', 'stop-color', 'stop-opacity' ],
        'symbol'         => [ 'viewBox', 'preserveAspectRatio', 'x', 'y', 'width', 'height' ],
    ];

    /** @return list<string> Canonical SVG spelling, `clipPath` and `linearGradient` camelCase included. */
    public static function elements(): array {
        return array_keys( self::ELEMENTS );
    }

    /** @return list<string> */
    public static function aria(): array {
        return self::ARIA;
    }

    /** @return list<string> Empty for an element that is not allowed at all. */
    public static function attributes( string $element ): array {
        return isset( self::ELEMENTS[ $element ] )
            ? array_merge( self::SHARED, self::ELEMENTS[ $element ] )
            : [];
    }

    /**
     * This list's own spelling of $name, or null when it holds no such entry. Matched
     * case-insensitively: an SVG round-tripped through an HTML parser arrives lower case,
     * where `viewbox` and `clippath` would read as unknown.
     *
     * @param list<string> $names
     */
    public static function canonical( array $names, string $name ): ?string {
        foreach ( $names as $candidate ) {
            if ( 0 === strcasecmp( $candidate, $name ) ) {
                return $candidate;
            }
        }

        return null;
    }

    /**
     * The same list in the shape wp_kses() reads, for Icon::allowedTags(). Lowercased: KSES
     * compares names in lower case, so `viewBox` as written would be dropped from every icon.
     *
     * @return array<string, array<string, bool>>
     */
    public static function wpKses(): array {
        // Derived from constants alone, so one build answers every call.
        if ( null !== self::$kses ) {
            return self::$kses;
        }

        $tags = [];

        // xlink:href is left out on purpose: wp_kses_uri_attributes() does not list it, so
        // KSES would let any scheme through it. Both writers of rendered markup — the
        // sanitiser and Renderer::prune() — rewrite it to href, which KSES does check.
        foreach ( self::elements() as $element ) {
            $names = array_diff( array_map( strtolower( ... ), self::attributes( $element ) ), [ 'xlink:href' ] );

            $tags[ strtolower( $element ) ] = array_fill_keys( $names, true );
        }

        // The root alone takes what a caller adds. KSES matches the data-* wildcard itself
        // (wp_kses_attr_check()); for aria-* it has none, so they are listed one by one.
        $tags['svg']['data-*'] = true;

        foreach ( self::ARIA as $name ) {
            $tags['svg'][ $name ] = true;
        }

        self::$kses = $tags;

        return $tags;
    }

    /** @var array<string, array<string, bool>>|null Built once per request. */
    private static ?array $kses = null;
}
