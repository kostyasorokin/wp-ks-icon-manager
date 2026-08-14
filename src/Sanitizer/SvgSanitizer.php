<?php
/**
 * Rebuilds an uploaded SVG out of what the allow list permits.
 *
 * @author  Konstantin Sorokin
 * @link    https://konstantinsorokin.com
 * @package ks-icon-manager
 */

declare( strict_types=1 );

namespace KonstantinSorokin\IconManager\Sanitizer;

use DOMComment;
use DOMDocument;
use DOMElement;
use DOMText;
use KonstantinSorokin\IconManager\IconId;

defined( 'ABSPATH' ) || exit;

final class SvgSanitizer {

    private const string SVG_NS = 'http://www.w3.org/2000/svg';
    /** Becomes a file name, with the set directory, the variant and `.svg` on top of it. */
    private const int MAX_NAME = 100;
    /**
     * Rebuilt, not filtered: nothing is copied unless the allow list names it, so a rejected
     * element takes its subtree with it. The output is echoed inline into a page.
     */
    #[\NoDiscard( 'the sanitised markup is the whole result; nothing is written here' )]
    public static function sanitize( string $svg ): SanitizeResult {
        $markup = trim( $svg );

        if ( '' === $markup ) {
            return SanitizeResult::failed( __( 'The file is empty.', 'ks-icon-manager' ) );
        }

        // Billion laughs and XXE arrive as a DOCTYPE; refused before the parser sees it.
        // LIBXML_NOENT stays off below, but the declaration alone rejects the upload.
        if ( 1 === preg_match( '/<!(?:DOCTYPE|ENTITY)/i', $markup ) ) {
            return self::refuseDoctype();
        }

        $document                     = new DOMDocument();
        $document->preserveWhiteSpace = false;

        // Captured, not printed: libxml warnings must not land halfway down an admin page.
        $quiet  = libxml_use_internal_errors( true );
        $loaded = $document->loadXML( $markup, LIBXML_NONET );
        libxml_clear_errors();
        libxml_use_internal_errors( $quiet );

        if ( ! $loaded ) {
            return SanitizeResult::failed( __( 'The file is not well-formed SVG.', 'ks-icon-manager' ) );
        }

        // The parser's own verdict, which holds if the string match above is ever loosened.
        if ( null !== $document->doctype ) {
            return self::refuseDoctype();
        }

        $root = $document->documentElement;

        if ( ! $root instanceof DOMElement || 0 !== strcasecmp( 'svg', self::localName( $root ) ) ) {
            return SanitizeResult::failed( __( 'The file does not start with an <svg> element.', 'ks-icon-manager' ) );
        }

        $removed = [];
        $clean   = new DOMDocument( '1.0', 'UTF-8' );
        $rebuilt = self::copyElement( $root, 'svg', $clean, $removed );

        $clean->appendChild( $rebuilt );
        self::normaliseRoot( $rebuilt );

        // saveXML() on the node, not the document: keeps the <?xml declaration out.
        $output = $clean->saveXML( $rebuilt );

        if ( ! is_string( $output ) || '' === $output ) {
            return SanitizeResult::failed( __( 'The sanitised icon could not be written out.', 'ks-icon-manager' ) );
        }

        // Unique: forty dropped <image> elements are one line in the report, not forty.
        return SanitizeResult::cleaned( $output, array_values( array_unique( $removed ) ) );
    }

    /** The icon name a file may be stored under, or null when nothing legal survives. */
    #[\NoDiscard( 'the name is the result; the file is not touched' )]
    public static function nameFromFilename( string $filename ): ?string {
        $base = remove_accents( wp_basename( $filename ) );
        $base = (string) preg_replace( '/\.svg$/i', '', $base );
        $name = trim( (string) preg_replace( '/[^a-z0-9]+/', '-', strtolower( $base ) ), '-' );

        if ( '' === $name || strlen( $name ) > self::MAX_NAME ) {
            return null;
        }

        // Checked by IconId, not by a second copy of its pattern: the two must not drift.
        return null === IconId::parse( 'custom:' . $name ) ? null : $name;
    }

    /**
     * @param string       $name    Canonical spelling from the allow list.
     * @param list<string> $removed Appended to.
     */
    private static function copyElement( DOMElement $source, string $name, DOMDocument $target, array &$removed ): DOMElement {
        // createElementNS throughout: mixing in createElement() under a namespaced root
        // makes libxml stamp xmlns="" on every child.
        $element = $target->createElementNS( self::SVG_NS, $name );
        $allowed = AllowList::attributes( $name );

        foreach ( $source->attributes as $attribute ) {
            $written = self::attributeName( $attribute->nodeName, $allowed );
            $value   = (string) $attribute->nodeValue;

            if ( null === $written || ! self::valueIsSafe( $written, $value ) ) {
                $removed[] = self::attributeNote( $attribute->nodeName, $name );

                continue;
            }

            $element->setAttribute( $written, $value );
        }

        foreach ( $source->childNodes as $child ) {
            if ( $child instanceof DOMElement ) {
                $childName = AllowList::canonical( AllowList::elements(), self::localName( $child ) );

                if ( null === $childName ) {
                    $removed[] = self::elementNote( self::localName( $child ) );

                    continue;
                }

                $element->appendChild( self::copyElement( $child, $childName, $target, $removed ) );

                continue;
            }

            // Kept because a licence lives in one: Font Awesome's CC BY credit is the first
            // comment inside <svg>, and dropping it would strip the attribution. Neutralised
            // first — this markup is inlined into HTML, where a comment ends at the first
            // `-->`, so a payload could otherwise close it and continue as elements.
            if ( $child instanceof DOMComment ) {
                $element->appendChild( $target->createComment( self::commentText( $child->data ) ) );

                continue;
            }

            // CDATA is a DOMText too and comes across escaped; processing instructions
            // fall through, unreported.
            if ( $child instanceof DOMText ) {
                $element->appendChild( $target->createTextNode( $child->data ) );
            }
        }

        return $element;
    }

    /** No two hyphens in a row, so neither `-->` nor `--!>` can form inside the comment. */
    public static function commentText( string $data ): string {
        while ( str_contains( $data, '--' ) ) {
            $data = str_replace( '--', '- -', $data );
        }

        return $data;
    }

    /** @param list<string> $allowed */
    private static function attributeName( string $name, array $allowed ): ?string {
        $match = AllowList::canonical( $allowed, $name );

        // xlink:href folds into href: SVG 2 retired the namespace, and the prefixed form
        // would oblige the root to declare xmlns:xlink to stay well-formed.
        return 'xlink:href' === $match ? 'href' : $match;
    }

    /**
     * Public for Renderer::prune(), which applies the same rule to a file this class never
     * saw. @param string $name Canonical name, so href is href whatever the file spelled it.
     */
    public static function valueIsSafe( string $name, string $value ): bool {
        // The parser has already decoded character references, so this is the string a
        // browser would act on; stripping whitespace closes the last way to hide a scheme.
        $flat = strtolower( (string) preg_replace( '/\s+/', '', $value ) );

        if ( str_contains( $flat, 'javascript:' ) || str_contains( $flat, 'vbscript:' ) ) {
            return false;
        }

        // <use> may only point inside this document: an external or data: href renders
        // markup of the sender's choosing.
        if ( 'href' === $name ) {
            return str_starts_with( $flat, '#' ) && '#' !== $flat;
        }

        // A presentation attribute is read by the CSS tokeniser, which unescapes an ident
        // before deciding it has a url() — so `u\72 l(` is a url() the scan below cannot
        // see. No SVG attribute value needs a backslash, so the whole value goes.
        if ( str_contains( $value, '\\' ) ) {
            return false;
        }

        // url(#gradient) reaches a <defs> entry; url(https://…) and url(data:…) are
        // not references but requests.
        if ( preg_match_all( '/url\(\s*[\'"]?([^)\'"]*)/i', $value, $matches ) > 0 ) {
            foreach ( $matches[1] as $target ) {
                if ( ! str_starts_with( trim( $target ), '#' ) ) {
                    return false;
                }
            }
        }

        return true;
    }

    /**
     * Size off, geometry kept: Bootstrap Icons bake width="16" height="16" into every file,
     * which would pin the drawing at 16px whatever the CSS asks for.
     */
    private static function normaliseRoot( DOMElement $root ): void {
        $viewBox = self::viewBox( $root );

        $root->removeAttribute( 'width' );
        $root->removeAttribute( 'height' );

        if ( '' === $viewBox ) {
            $root->removeAttribute( 'viewBox' );

            return;
        }

        $root->setAttribute( 'viewBox', $viewBox );
    }

    /** Normalised viewBox; derived from width and height when absent; '' when neither is usable. */
    private static function viewBox( DOMElement $root ): string {
        $numbers = preg_split( '/[\s,]+/', trim( $root->getAttribute( 'viewBox' ) ), -1, PREG_SPLIT_NO_EMPTY );

        if ( is_array( $numbers ) && 4 === count( $numbers ) && 4 === count( array_filter( $numbers, is_numeric( ... ) ) ) ) {
            return implode( ' ', $numbers );
        }

        // Without this, a file carrying only width and height lays out at 300x150.
        $width  = self::length( $root->getAttribute( 'width' ) );
        $height = self::length( $root->getAttribute( 'height' ) );

        return null === $width || null === $height ? '' : '0 0 ' . $width . ' ' . $height;
    }

    /** A CSS length as the bare number a viewBox takes; null for real units, which cannot be converted here. */
    private static function length( string $value ): ?string {
        return 1 === preg_match( '/^([0-9]*\.?[0-9]+)(?:px)?$/', trim( $value ), $matches ) ? $matches[1] : null;
    }

    /** Prefix dropped, so `svg:path` matches `path`. DOMNode types localName nullable; on an element it is not. */
    private static function localName( DOMElement $element ): string {
        return $element->localName ?? $element->nodeName;
    }

    private static function refuseDoctype(): SanitizeResult {
        return SanitizeResult::failed(
            __( 'The file declares a DOCTYPE or an entity. An icon needs neither, and both are how XML attacks arrive.', 'ks-icon-manager' )
        );
    }

    private static function elementNote( string $element ): string {
        return sprintf(
            /* translators: %s: SVG element name, e.g. script. */
            __( '<%s> element', 'ks-icon-manager' ),
            $element
        );
    }

    private static function attributeNote( string $attribute, string $element ): string {
        return sprintf(
            /* translators: 1: attribute name, e.g. onload. 2: SVG element name, e.g. svg. */
            __( '%1$s attribute on <%2$s>', 'ks-icon-manager' ),
            $attribute,
            $element
        );
    }
}
