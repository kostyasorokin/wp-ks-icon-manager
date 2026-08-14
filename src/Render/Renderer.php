<?php
/**
 * Turns a stored SVG into markup for this page.
 *
 * @author  Konstantin Sorokin
 * @link    https://konstantinsorokin.com
 * @package ks-icon-manager
 */

declare( strict_types=1 );

namespace KonstantinSorokin\IconManager\Render;

use DOMCdataSection;
use DOMComment;
use DOMDocument;
use DOMElement;
use DOMText;
use KonstantinSorokin\IconManager\IconId;
use KonstantinSorokin\IconManager\Registry\SetDefinition;
use KonstantinSorokin\IconManager\Registry\SetRegistry;
use KonstantinSorokin\IconManager\Sanitizer\AllowList;
use KonstantinSorokin\IconManager\Sanitizer\SvgSanitizer;
use KonstantinSorokin\IconManager\Storage\Paths;
use KonstantinSorokin\IconManager\Storage\Reader;

defined( 'ABSPATH' ) || exit;

/**
 * Contract with assets/icons.css: the stylesheet sizes `.ks-icon:not(:where([width]))`, so
 * the width and height printed here switch its 1em default off. A CSS rule outranks a
 * presentation attribute, so neither that selector nor size() below may be simplified.
 */
final class Renderer {

    private const string CLASS_BASE = 'ks-icon';
    /**
     * Spelled as wp_kses_attr_check() spells its wildcard: the block, the picker and the
     * REST preview run this markup back through wp_kses(), which drops anything past it.
     */
    private const string EXTRA_ATTRIBUTE = '/^data-[a-z0-9_-]+$/';
    /** The REST route's cap, applied here too: only a dispatched request carries that schema. */
    private const int MAX_SIZE = 512;
    /** @var array<string, true> Reported ids: one missing icon in a loop of fifty writes one line. */
    private static array $logged = [];
    /**
     * @var array<string, string> Built markup, keyed by root, id and arguments.
     *
     * The root is part of the key so a filtered `ksIconManagerRoot` is a different icon, not
     * a stale one.
     */
    private static array $built = [];

    /**
     * One icon, as inline SVG. Empty when there is nothing to draw.
     *
     * @param array<string, mixed> $args {
     *     @type string                $class      Added to the base classes.
     *     @type int                   $size       Width and height in px; without one the stylesheet's 1em decides.
     *     @type string                $label      Accessible name; without one the icon is hidden from assistive technology.
     *     @type string                $title      A <title> child: a hover tooltip, and a name only for a labelled icon.
     *     @type array<string, string> $attributes Extra data-*, and the aria-* AllowList::aria() names.
     * }
     */
    public static function render( IconId $id, array $args = [] ): string {
        $key = self::cacheKey( $id, $args );

        // Before the registry, so a repeat costs a hash lookup and the filter, nothing else.
        if ( null !== $key && isset( self::$built[ $key ] ) ) {
            Assets::enqueue();

            return self::filter( self::$built[ $key ], $id, $args );
        }

        $set = SetRegistry::get( $id->set );

        if ( ! $set instanceof SetDefinition ) {
            return self::fail( $id, 'unknown set', $args );
        }

        $svg = Reader::raw( $id, $set );

        // loadXML() raises a ValueError on an empty string rather than returning false.
        if ( '' === trim( $svg ) ) {
            return self::fail( $id, 'no file on disk', $args );
        }

        $document = new DOMDocument();

        // Warnings would land in the middle of the page; LIBXML_NONET so a DOCTYPE naming
        // a URL cannot turn this into a fetch.
        $quiet  = libxml_use_internal_errors( true );
        $loaded = $document->loadXML( $svg, LIBXML_NONET );
        libxml_clear_errors();
        libxml_use_internal_errors( $quiet );

        $root = $document->documentElement;

        if ( ! $loaded || ! $root instanceof DOMElement || 'svg' !== $root->localName ) {
            return self::fail( $id, 'not parseable SVG', $args );
        }

        self::prune( $root );
        self::viewBox( $root, $set );
        self::size( $root, $args );
        self::classes( $root, $set, $args );

        $paint = $set->colorModeFor( $id->variant )->paintsWith();

        // The root and nothing below it: two dozen Lucide icons paint inner elements with
        // fill="currentColor" over a stroked root, and painting descendants would flatten
        // those drawings. Fixed sets neither, so a mark keeps the palette it was drawn in.
        if ( null !== $paint ) {
            $root->setAttribute( $paint, 'currentColor' );
        }

        self::extraAttributes( $root, $args );
        self::title( $root, $args );

        // Last on purpose: a caller's aria-* must not decide hidden against named.
        self::accessibility( $root, $args );

        Assets::enqueue();

        $markup = (string) $document->saveXML( $root );

        // The filter stays outside the cache: it is the site's own code and may answer
        // differently for the same icon twice on one page.
        if ( null !== $key ) {
            self::$built[ $key ] = $markup;
        }

        return self::filter( $markup, $id, $args );
    }

    /**
     * Null for arguments that will not encode, which then simply go uncached.
     *
     * @param array<string, mixed> $args
     */
    private static function cacheKey( IconId $id, array $args ): ?string {
        $encoded = wp_json_encode( $args );

        return is_string( $encoded ) ? Paths::root() . '|' . $id . '|' . $encoded : null;
    }

    /**
     * The allow list applied to what came off disk. Every writer this plugin owns sanitises
     * before it writes, but an older release, another plugin, or a directory reached through
     * `ksIconManagerRoot` may have left a drawing nobody checked — and Icon::svg() is the one
     * consumer that does not run its answer back through wp_kses().
     *
     * Not SvgSanitizer::sanitize(): that parses and rebuilds a second document, and this runs
     * once per icon per page. Names keep their case, so `viewBox` survives where wp_kses()
     * would lower-case it.
     */
    private static function prune( DOMElement $element ): void {
        $name    = AllowList::canonical( AllowList::elements(), $element->localName ?? $element->nodeName );
        $allowed = AllowList::attributes( (string) $name );

        // Snapshots throughout: removing from a live node list while iterating it skips nodes.
        foreach ( iterator_to_array( $element->attributes ) as $attribute ) {
            $written = AllowList::canonical( $allowed, $attribute->nodeName );

            // xlink:href is checked as the href it will be read as.
            $checked = 'xlink:href' === $written ? 'href' : (string) $written;

            if ( null === $written || ! SvgSanitizer::valueIsSafe( $checked, (string) $attribute->nodeValue ) ) {
                $element->removeAttribute( $attribute->nodeName );

                continue;
            }

            // Folded as the sanitiser folds it: wp_kses() protocol-checks href and has no
            // rule for the prefixed spelling, so only one of the two may reach the page.
            if ( 'xlink:href' === $written ) {
                $element->removeAttribute( $attribute->nodeName );
                $element->setAttribute( 'href', (string) $attribute->nodeValue );
            }
        }

        foreach ( iterator_to_array( $element->childNodes ) as $child ) {
            if ( $child instanceof DOMComment ) {
                // Inlined into HTML, where a comment ends at the first `-->`.
                $child->data = SvgSanitizer::commentText( $child->data );

                continue;
            }

            // A CDATA section is a DOMText subclass, but saveXML re-emits it as <![CDATA[…]]>
            // verbatim — and in the HTML the icon is inlined into, that closes at the first
            // `>` and its contents parse as markup. Rebuilt as a plain text node, which
            // serialises escaped. SvgSanitizer does the same on upload; this matches it for a
            // file that reached disk another way.
            if ( $child instanceof DOMCdataSection ) {
                $owner = $element->ownerDocument;

                if ( $owner instanceof DOMDocument ) {
                    $element->replaceChild( $owner->createTextNode( $child->data ), $child );
                }

                continue;
            }

            // A plain text node is escaped on the way out; a processing instruction is neither.
            if ( $child instanceof DOMText ) {
                continue;
            }

            if ( ! $child instanceof DOMElement
                || null === AllowList::canonical( AllowList::elements(), $child->localName ?? $child->nodeName ) ) {
                $element->removeChild( $child );

                continue;
            }

            self::prune( $child );
        }
    }

    /** A file that declares no box is drawn at the set's; with neither it is 300x150. */
    private static function viewBox( DOMElement $root, SetDefinition $set ): void {
        if ( '' === trim( $root->getAttribute( 'viewBox' ) ) && '' !== $set->viewBox ) {
            $root->setAttribute( 'viewBox', $set->viewBox );
        }
    }

    /**
     * Bootstrap Icons bake width="16" height="16" into every file and Lucide bakes 24; both
     * go unless the caller asked for a size of their own.
     *
     * @param array<string, mixed> $args
     */
    private static function size( DOMElement $root, array $args ): void {
        // Numeric rather than int: block and shortcode attributes arrive as strings. Capped
        // because is_numeric() takes exponents, and '1e6' would print a 1000000px square.
        $size = isset( $args['size'] ) && is_numeric( $args['size'] ) ? (int) $args['size'] : 0;

        if ( $size > 0 ) {
            $size = min( $size, self::MAX_SIZE );

            $root->setAttribute( 'width', (string) $size );
            $root->setAttribute( 'height', (string) $size );

            return;
        }

        $root->removeAttribute( 'width' );
        $root->removeAttribute( 'height' );
    }

    /**
     * Merged into what the file carries: Bootstrap ships class="bi bi-alarm", and a second
     * class attribute is invalid markup where the browser keeps the first.
     *
     * @param array<string, mixed> $args
     */
    private static function classes( DOMElement $root, SetDefinition $set, array $args ): void {
        $classes = preg_split( '/\s+/', trim( $root->getAttribute( 'class' ) ), -1, PREG_SPLIT_NO_EMPTY ) ?: [];

        $classes[] = self::CLASS_BASE;
        $classes[] = self::CLASS_BASE . '--' . $set->slug;

        $asked = isset( $args['class'] ) && is_string( $args['class'] ) ? trim( $args['class'] ) : '';

        foreach ( preg_split( '/\s+/', $asked, -1, PREG_SPLIT_NO_EMPTY ) ?: [] as $one ) {
            $classes[] = sanitize_html_class( $one );
        }

        // Explicit test: array_filter() without one drops the class "0", which is legal HTML
        // and what sanitize_html_class() hands back for it.
        $kept = array_filter( array_unique( $classes ), static fn( string $one ): bool => '' !== $one );

        $root->setAttribute( 'class', implode( ' ', $kept ) );
    }

    /** @param array<string, mixed> $args */
    private static function extraAttributes( DOMElement $root, array $args ): void {
        $extra = $args['attributes'] ?? [];

        if ( ! is_array( $extra ) ) {
            return;
        }

        foreach ( $extra as $name => $value ) {
            $name = strtolower( trim( (string) $name ) );

            if ( ! self::isExtraAttribute( $name ) || ! is_scalar( $value ) ) {
                continue;
            }

            // DOM escapes the value on the way out, so it needs no escaper here.
            $root->setAttribute( $name, (string) $value );
        }
    }

    /** data-* by pattern, aria-* by list — together, what Icon::allowedTags() lets back out. */
    private static function isExtraAttribute( string $name ): bool {
        return 1 === preg_match( self::EXTRA_ATTRIBUTE, $name ) || in_array( $name, AllowList::aria(), true );
    }

    /**
     * Only the first <title> counts, so an existing one is replaced rather than joined.
     *
     * @param array<string, mixed> $args
     */
    private static function title( DOMElement $root, array $args ): void {
        $title    = isset( $args['title'] ) && is_string( $args['title'] ) ? trim( $args['title'] ) : '';
        $document = $root->ownerDocument;

        if ( '' === $title || ! $document instanceof DOMDocument ) {
            return;
        }

        // Snapshot: removing from a live DOMNodeList while iterating it skips nodes.
        foreach ( iterator_to_array( $root->childNodes ) as $child ) {
            if ( $child instanceof DOMElement && 'title' === $child->localName ) {
                $root->removeChild( $child );
            }
        }

        $element = $document->createElement( 'title' );

        // createElement()'s second argument is parsed as markup, not text.
        $element->appendChild( $document->createTextNode( $title ) );

        $root->insertBefore( $element, $root->firstChild );
    }

    /** @param array<string, mixed> $args */
    private static function accessibility( DOMElement $root, array $args ): void {
        $label = isset( $args['label'] ) && is_string( $args['label'] ) ? trim( $args['label'] ) : '';

        $root->setAttribute( 'focusable', 'false' );

        // Heroicons ship aria-hidden="true", which a label has to remove, not override.
        if ( '' !== $label ) {
            $root->removeAttribute( 'aria-hidden' );
            $root->setAttribute( 'role', 'img' );
            $root->setAttribute( 'aria-label', $label );

            return;
        }

        $root->removeAttribute( 'role' );
        $root->removeAttribute( 'aria-label' );
        $root->setAttribute( 'aria-hidden', 'true' );
    }

    /** @param array<string, mixed> $args */
    private static function fail( IconId $id, string $reason, array $args ): string {
        self::log( $id, $reason );

        // Filtered too, so a site can supply its own placeholder; the plugin draws none.
        return self::filter( '', $id, $args );
    }

    /** @param array<string, mixed> $args */
    private static function filter( string $html, IconId $id, array $args ): string {
        $filtered = apply_filters( 'ksIconManagerHtml', $html, (string) $id, $args );

        return is_string( $filtered ) ? $filtered : $html;
    }

    private static function log( IconId $id, string $reason ): void {
        if ( ! defined( 'WP_DEBUG' ) || ! WP_DEBUG ) {
            return;
        }

        $line = (string) $id . ': ' . $reason;

        if ( isset( self::$logged[ $line ] ) ) {
            return;
        }

        self::$logged[ $line ] = true;

        // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- WP_DEBUG only.
        error_log( 'KS Icon Manager: ' . $line );
    }
}
