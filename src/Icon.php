<?php
/**
 * Public API: a theme or another plugin calls this class and nothing else.
 *
 * @author  Konstantin Sorokin
 * @link    https://konstantinsorokin.com
 * @package ks-icon-manager
 */

declare( strict_types=1 );

namespace KonstantinSorokin\IconManager;

use KonstantinSorokin\IconManager\Registry\SetDefinition;
use KonstantinSorokin\IconManager\Registry\SetRegistry;
use KonstantinSorokin\IconManager\Render\Renderer;
use KonstantinSorokin\IconManager\Sanitizer\AllowList;
use KonstantinSorokin\IconManager\Storage\Index;
use KonstantinSorokin\IconManager\Storage\Paths;

defined( 'ABSPATH' ) || exit;

/**
 * Every method takes the id as a string and answers with nothing rather than throwing: one
 * stale id in someone else's template must not take the page down.
 */
final class Icon {

    private function __construct() {
    }

    /**
     * One icon, as inline SVG, or '' for an id nothing answers to. A screen filtering this
     * through wp_kses() must pass allowedTags(), or the drawing is stripped.
     *
     * @param array<string, mixed> $args class, size, label, title, attributes — see Renderer::render().
     */
    public static function svg( string $id, array $args = [] ): string {
        $parsed = IconId::parse( $id );

        return $parsed instanceof IconId ? Renderer::render( $parsed, $args ) : '';
    }

    /** Answered from the manifest, not by touching the filesystem. */
    public static function exists( string $id ): bool {
        $parsed = IconId::parse( $id );

        return $parsed instanceof IconId && Index::has( $parsed );
    }

    /**
     * The sets a picker may offer. A disabled set is absent here and still renders: the
     * switch decides what an editor is shown, not what is already published.
     *
     * @return array<string, SetDefinition> Keyed by slug.
     */
    public static function sets(): array {
        return SetRegistry::enabled();
    }

    /**
     * @return array{items: list<array{id: string, set: string, name: string, variant: ?string}>, total: int}
     */
    public static function search( string $query, ?string $set = null, int $limit = 50, int $offset = 0 ): array {
        return Index::search( $query, $set, $limit, $offset );
    }

    /** @return list<string> Variants this drawing exists in, in the set's order; empty for a set with none. */
    public static function variants( string $id ): array {
        $parsed = IconId::parse( $id );

        if ( ! $parsed instanceof IconId ) {
            return [];
        }

        $set = SetRegistry::get( $parsed->set );

        if ( ! $set instanceof SetDefinition ) {
            return [];
        }

        $present = [];

        foreach ( $set->variants as $variant ) {
            if ( Index::has( $parsed->withVariant( $variant ) ) ) {
                $present[] = $variant;
            }
        }

        return $present;
    }

    /** The file's address, for the rare caller that wants an <img>; '' for a missing icon. See Paths::url(). */
    public static function url( string $id ): string {
        $parsed = IconId::parse( $id );

        if ( ! $parsed instanceof IconId ) {
            return '';
        }

        $set = SetRegistry::get( $parsed->set );

        if ( ! $set instanceof SetDefinition || ! Index::has( $parsed ) ) {
            return '';
        }

        // What is left after root() is set, variant and name — where url() takes over.
        return Paths::url() . substr( Paths::file( $parsed, $set ), strlen( Paths::root() ) );
    }

    /**
     * What wp_kses() must allow for a rendered icon to survive it: the list the sanitiser
     * rebuilds an upload from, plus the data-* and aria-* the renderer prints on the root.
     *
     * @return array<string, array<string, bool>>
     */
    public static function allowedTags(): array {
        return AllowList::wpKses();
    }
}
