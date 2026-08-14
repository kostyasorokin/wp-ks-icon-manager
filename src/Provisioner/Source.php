<?php
/**
 * A downloadable icon set, pinned to a version, a byte count and a hash.
 *
 * @author  Konstantin Sorokin
 * @link    https://konstantinsorokin.com
 * @package ks-icon-manager
 */

declare( strict_types=1 );

namespace KonstantinSorokin\IconManager\Provisioner;

defined( 'ABSPATH' ) || exit;

/**
 * npm registry tarballs, not GitHub: the tags carry no releases, and GitHub's generated
 * source archives are not byte-stable, so they cannot be pinned to a checksum. Version,
 * size and hash were measured from the archive — replace the whole triple or none of it.
 */
final readonly class Source {

    /**
     * @param string                                                   $slug        The set the source is named for, and the first one it fills.
     * @param list<array{prefix: string, set: string, target: string}> $extract     Archive path prefix → a directory under one set: `set` is the destination set, `target` the subdirectory under its root, '' being the root. Anything outside the map stays in the archive.
     * @param string                                                   $licencePath Copied into the root of every set the map fills; under CC BY that is an obligation, not a courtesy.
     */
    public function __construct(
        public string $slug,
        public string $version,
        public string $url,
        public int $sizeBytes,
        public string $sha256,
        public array $extract,
        public string $licencePath = 'package/LICENSE',
    ) {
    }

    /**
     * Every set this archive fills, its own slug first, each named once.
     *
     * @return list<string>
     */
    public function sets(): array {
        $slugs = [ $this->slug ];

        foreach ( $this->extract as $entry ) {
            if ( ! in_array( $entry['set'], $slugs, true ) ) {
                $slugs[] = $entry['set'];
            }
        }

        return $slugs;
    }

    /** 20/solid and 16/solid stay in the archive: SetDefinition::heroicons() declares the 24 pair only. */
    public static function heroicons(): self {
        return new self(
            slug: 'heroicons',
            version: '2.2.0',
            url: 'https://registry.npmjs.org/heroicons/-/heroicons-2.2.0.tgz',
            sizeBytes: 166699,
            sha256: '6c3e9d04b8495c9512a91b0b08804f2c3614a8e5d7df39bbfe02b6450fb7c640',
            extract: [
                [
                    'prefix' => 'package/24/outline/',
                    'set'    => 'heroicons',
                    'target' => 'outline',
                ],
                [
                    'prefix' => 'package/24/solid/',
                    'set'    => 'heroicons',
                    'target' => 'solid',
                ],
            ],
        );
    }

    /** The 1 MB `package/bootstrap-icons.svg` sprite and `package/font/` stay outside the map: the plugin renders inline SVG. */
    public static function bootstrap(): self {
        return new self(
            slug: 'bootstrap',
            version: '1.13.1',
            url: 'https://registry.npmjs.org/bootstrap-icons/-/bootstrap-icons-1.13.1.tgz',
            sizeBytes: 873384,
            sha256: '5ec2a52a7de279ac2f26d193dd5748343ec00ba613413bd5ab9202b36d06a8e2',
            extract: [
                [
                    'prefix' => 'package/icons/',
                    'set'    => 'bootstrap',
                    'target' => '',
                ],
            ],
        );
    }

    /** `lucide-static`, not `lucide`: the latter ships JS modules and no SVG files at all. */
    public static function lucide(): self {
        return new self(
            slug: 'lucide',
            version: '1.31.0',
            url: 'https://registry.npmjs.org/lucide-static/-/lucide-static-1.31.0.tgz',
            sizeBytes: 6413007,
            sha256: '6b9dc6c0c67ad5caf07edf52ee8982bdb429d0d81b55babea2de79383daae26f',
            extract: [
                [
                    'prefix' => 'package/icons/',
                    'set'    => 'lucide',
                    'target' => '',
                ],
            ],
        );
    }

    /**
     * One archive, two sets: the brand marks are trademarks of their owners, so they live
     * in a set a site can switch off whole. all() files this object under both slugs, so
     * either row's Install button brings the pair.
     */
    public static function fontawesome(): self {
        return new self(
            slug: 'fontawesome',
            version: '7.3.1',
            url: 'https://registry.npmjs.org/@fortawesome/fontawesome-free/-/fontawesome-free-7.3.1.tgz',
            sizeBytes: 6612227,
            sha256: 'ca4e32843bd81711894385c2466fb19c55cfd32ef3c58830b2d1df7bd42e6571',
            extract: [
                [
                    'prefix' => 'package/svgs/solid/',
                    'set'    => 'fontawesome',
                    'target' => 'solid',
                ],
                [
                    'prefix' => 'package/svgs/regular/',
                    'set'    => 'fontawesome',
                    'target' => 'regular',
                ],
                [
                    'prefix' => 'package/svgs/brands/',
                    'set'    => 'fontawesome-brands',
                    'target' => '',
                ],
            ],
            licencePath: 'package/LICENSE.txt',
        );
    }

    /**
     * The sets that can be downloaded; `custom` and `logo` are absent, holding the site's
     * own drawings. Keyed by destination set, not by source: a source filling several sets
     * is filed under each of their slugs as the same object.
     *
     * @return array<string, self>
     */
    public static function all(): array {
        $sources = [];

        foreach ( [ self::heroicons(), self::bootstrap(), self::lucide(), self::fontawesome() ] as $source ) {
            foreach ( $source->sets() as $slug ) {
                $sources[ $slug ] = $source;
            }
        }

        return $sources;
    }
}
