<?php
/**
 * The manifest of a set: what it holds, in which variants, without walking the disk.
 *
 * @author  Konstantin Sorokin
 * @link    https://konstantinsorokin.com
 * @package ks-icon-manager
 */

declare( strict_types=1 );

namespace KonstantinSorokin\IconManager\Storage;

use KonstantinSorokin\IconManager\IconId;
use KonstantinSorokin\IconManager\Registry\SetRegistry;
use WP_Filesystem_Base;

defined( 'ABSPATH' ) || exit;

/**
 * @phpstan-type Manifest array{set: string, version: string|null, generated: int, variants: list<string>, icons: array<string, list<string>>}
 */
final class Index {

    private const string GROUP = 'ksIconManager';
    /** Twelve hours: bounds staleness where an object cache holds files changed behind the plugin's back. */
    private const int TTL = 43200;
    /** A crafted `per_page` must not turn one request into 2726 rows of JSON. */
    private const int MAX_LIMIT = 200;
    /**
     * A file planted in .index/ must not exhaust memory before json_decode sees it.
     * 4 MB is ~80x the largest set this plugin ships.
     */
    private const int MAX_MANIFEST_BYTES = 4194304;
    /**
     * Read manifests, keyed by slug; a null value is a remembered miss, hence
     * array_key_exists() at the lookup.
     *
     * @var array<string, Manifest|null>
     */
    private static array $manifests = [];


    /** @return Manifest|null Null when the manifest is missing or unusable. */
    public static function read( string $slug ): ?array {
        if ( array_key_exists( $slug, self::$manifests ) ) {
            return self::$manifests[ $slug ];
        }

        $cached = wp_cache_get( self::key( $slug ), self::GROUP );

        // Only arrays are stored, so a miss (false) never collides with a stored value.
        if ( is_array( $cached ) ) {
            /** @var Manifest $cached */
            self::$manifests[ $slug ] = $cached;

            return $cached;
        }

        $manifest = self::decode( $slug );

        if ( null !== $manifest ) {
            wp_cache_set( self::key( $slug ), $manifest, self::GROUP, self::TTL );
        }

        self::$manifests[ $slug ] = $manifest;

        return $manifest;
    }

    /**
     * Rescan the set's directory and write its manifest. An empty or missing directory is a
     * set with no icons, not a failure.
     *
     * @return Manifest|null Null when the set is unknown or the manifest could not be written.
     */
    public static function rebuild( string $slug ): ?array {
        $set = SetRegistry::get( $slug );

        if ( null === $set ) {
            return null;
        }

        $directory = Paths::set( $slug );

        $icons    = [];
        $variants = [];

        if ( $set->hasVariants() ) {
            foreach ( $set->variants as $variant ) {
                $names = self::scan( $directory . $variant . '/' );

                if ( [] === $names ) {
                    continue;
                }

                // A half-finished download must not advertise a variant with no files.
                $variants[] = $variant;

                foreach ( $names as $name ) {
                    $icons[ $name ][] = $variant;
                }
            }
        } else {
            foreach ( self::scan( $directory ) as $name ) {
                $icons[ $name ] = [];
            }
        }

        ksort( $icons );

        $manifest = [
            'set'       => $slug,
            'version'   => $set->version,
            'generated' => time(),
            'variants'  => $variants,
            'icons'     => $icons,
        ];

        // One connection for the plugin, not one per class — see Paths::filesystem().
        $filesystem = Paths::filesystem();

        if ( ! $filesystem instanceof WP_Filesystem_Base ) {
            return null;
        }

        $indexDir = Paths::indexDir();

        if ( ! $filesystem->is_dir( $indexDir ) && ! $filesystem->mkdir( $indexDir ) ) {
            return null;
        }

        // Paths::ensure() writes this too, but the upload and archive paths reach rebuild()
        // without calling it, and an unguarded directory lists on a host with autoindex on.
        if ( ! $filesystem->exists( $indexDir . 'index.php' ) ) {
            $filesystem->put_contents( $indexDir . 'index.php', Paths::GUARD );
        }

        $json = wp_json_encode( $manifest );

        if ( false === $json || ! $filesystem->put_contents( Paths::index( $slug ), $json ) ) {
            return null;
        }

        self::invalidate( $slug );

        self::$manifests[ $slug ] = $manifest;
        wp_cache_set( self::key( $slug ), $manifest, self::GROUP, self::TTL );

        return $manifest;
    }

    /**
     * Case-insensitive substring search over icon names. An empty query matches everything;
     * the total is counted before the page is cut, for X-WP-Total without a second pass.
     *
     * @param string|null $set One set, or null for every enabled one.
     *
     * @return array{items: list<array{id: string, set: string, name: string, variant: string|null}>, total: int}
     */
    public static function search( string $query, ?string $set = null, int $limit = 50, int $offset = 0 ): array {
        $limit  = max( 1, min( $limit, self::MAX_LIMIT ) );
        $offset = max( 0, $offset );
        $needle = strtolower( trim( $query ) );

        $sets = SetRegistry::enabled();

        // Narrowed within the enabled: a set switched off stays out even when asked for by name.
        if ( null !== $set ) {
            $sets = array_intersect_key( $sets, [ $set => true ] );
        }

        $matches = [];

        foreach ( array_keys( $sets ) as $slug ) {
            // Both casts: an array key of "42" arrives as an int.
            $slug     = (string) $slug;
            $manifest = self::read( $slug );

            if ( null === $manifest ) {
                continue;
            }

            foreach ( $manifest['icons'] as $name => $variants ) {
                $name     = (string) $name;
                $haystack = strtolower( $name );

                if ( '' !== $needle && ! str_contains( $haystack, $needle ) ) {
                    continue;
                }

                $rank = match ( true ) {
                    $haystack === $needle                 => 0,
                    str_starts_with( $haystack, $needle ) => 1,
                    default                               => 2,
                };

                // One row per variant: outline and solid are separate choices in a picker.
                $offered = [] === $variants ? [ null ] : $variants;

                foreach ( $offered as $variant ) {
                    $matches[] = [
                        'rank'    => $rank,
                        'id'      => (string) new IconId( $slug, $name, $variant ),
                        'set'     => $slug,
                        'name'    => $name,
                        'variant' => $variant,
                    ];
                }
            }
        }

        usort(
            $matches,
            static fn( array $a, array $b ): int =>
                [ $a['rank'], $a['name'], $a['set'], (string) $a['variant'] ]
                <=> [ $b['rank'], $b['name'], $b['set'], (string) $b['variant'] ]
        );

        $items = [];

        foreach ( array_slice( $matches, $offset, $limit ) as $match ) {
            unset( $match['rank'] );

            $items[] = $match;
        }

        return [
            'items' => $items,
            'total' => count( $matches ),
        ];
    }

    /** From the manifest: the front end must not stat 2726 files to draw one. */
    public static function has( IconId $id ): bool {
        $manifest = self::read( $id->set );

        if ( null === $manifest ) {
            return false;
        }

        $variants = $manifest['icons'][ $id->name ] ?? null;

        if ( null === $variants ) {
            return false;
        }

        if ( [] === $variants ) {
            return true;
        }

        // resolveVariant() as Paths::file() does, so this answers for the file the renderer reads.
        $variant = SetRegistry::get( $id->set )?->resolveVariant( $id->variant );

        return null !== $variant && in_array( $variant, $variants, true );
    }

    /** Both caches. Every handler that writes into a set's directory owes a call. */
    public static function invalidate( string $slug ): void {
        unset( self::$manifests[ $slug ] );
        wp_cache_delete( self::key( $slug ), self::GROUP );
    }

    /**
     * Status for every set, disabled ones included. `icons` counts drawings and `files`
     * counts files: they differ wherever a set has variants.
     *
     * @return array<string, array{title: string, enabled: bool, icons: int, files: int, variants: list<string>, version: string|null, generated: int|null}>
     */
    public static function sets(): array {
        $enabled = SetRegistry::enabled();
        $status  = [];

        foreach ( SetRegistry::all() as $slug => $set ) {
            $manifest = self::read( $slug );
            $icons    = $manifest['icons'] ?? [];
            $files    = 0;

            foreach ( $icons as $variants ) {
                $files += max( 1, count( $variants ) );
            }

            $status[ $slug ] = [
                'title'     => $set->title,
                'enabled'   => isset( $enabled[ $slug ] ),
                'icons'     => count( $icons ),
                'files'     => $files,
                'variants'  => $manifest['variants'] ?? [],
                'version'   => $manifest['version'] ?? null,
                'generated' => ( $manifest['generated'] ?? 0 ) ?: null,
            ];
        }

        return $status;
    }

    /**
     * Read and check one manifest. Names are revalidated on the way in: this is a JSON file
     * in uploads, and every path downstream is built from what it says.
     *
     * @return Manifest|null
     */
    private static function decode( string $slug ): ?array {
        $path = Paths::index( $slug );

        if ( ! is_readable( $path ) ) {
            return null;
        }

        // Bounded before the read: a manifest larger than any real set is a tampered file, and
        // reading it in full is the cost this guards against.
        $size = filesize( $path );

        if ( false === $size || $size > self::MAX_MANIFEST_BYTES ) {
            return null;
        }

        $json = file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a local file, not HTTP.

        if ( ! is_string( $json ) ) {
            return null;
        }

        $decoded = json_decode( $json, true );

        if ( ! is_array( $decoded ) || ! isset( $decoded['icons'] ) || ! is_array( $decoded['icons'] ) ) {
            return null;
        }

        $icons = [];

        foreach ( $decoded['icons'] as $name => $variants ) {
            $name = (string) $name;

            if ( ! self::isName( $name ) || ! is_array( $variants ) ) {
                continue;
            }

            $icons[ $name ] = array_values( array_filter( $variants, is_string( ... ) ) );
        }

        $declared = $decoded['variants'] ?? null;
        $version  = $decoded['version'] ?? null;
        $stamp    = $decoded['generated'] ?? null;

        return [
            // The slug asked for, not the one in the file: a manifest copied under another
            // name would send every path to the wrong directory.
            'set'       => $slug,
            'version'   => is_string( $version ) ? $version : null,
            'generated' => is_int( $stamp ) ? $stamp : 0,
            'variants'  => is_array( $declared ) ? array_values( array_filter( $declared, is_string( ... ) ) ) : [],
            'icons'     => $icons,
        ];
    }

    /** @return list<string> The .svg basenames of one directory, unsorted. */
    private static function scan( string $directory ): array {
        $files = glob( $directory . '*.svg', GLOB_NOSORT );

        if ( false === $files ) {
            return [];
        }

        $names = [];

        foreach ( $files as $file ) {
            $name = basename( $file, '.svg' );

            if ( self::isName( $name ) ) {
                $names[] = $name;
            }
        }

        return $names;
    }

    /**
     * Validated through IconId, so the rule that keeps a name inside its directory lives in
     * one place. The colon is rejected first: "a:b" would otherwise parse as name plus variant.
     */
    private static function isName( string $name ): bool {
        return ! str_contains( $name, ':' ) && null !== IconId::parse( 'set:' . $name );
    }

    private static function key( string $slug ): string {
        return 'index:' . $slug;
    }
}
