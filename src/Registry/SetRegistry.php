<?php
/**
 * Every set the site knows about.
 *
 * @author  Konstantin Sorokin
 * @link    https://konstantinsorokin.com
 * @package ks-icon-manager
 */

declare( strict_types=1 );

namespace KonstantinSorokin\IconManager\Registry;

use KonstantinSorokin\IconManager\IconId;

defined( 'ABSPATH' ) || exit;

final class SetRegistry {

    /**
     * Slugs hidden from the editor. A disabled list, not an enabled one: a set added
     * later is live without a write.
     */
    public const string OPTION_DISABLED = 'ksIconManagerDisabledSets';
    /**
     * The shipped sets, then whatever `ksIconManagerSets` makes of them — a filter and
     * nothing else, with no option stored under that name.
     *
     * @return array<string, SetDefinition> Keyed by slug.
     */
    public static function all(): array {
        $sets = [];

        foreach ( [ SetDefinition::heroicons(), SetDefinition::bootstrap(), SetDefinition::lucide(), SetDefinition::fontawesome(), SetDefinition::fontawesomeBrands(), SetDefinition::custom(), SetDefinition::logo() ] as $set ) {
            $sets[ $set->slug ] = $set;
        }

        $filtered = apply_filters( 'ksIconManagerSets', $sets );

        if ( ! is_array( $filtered ) ) {
            return $sets;
        }

        // Checked one by one: a filter returning the wrong shape would fatal on every page with an icon.
        $checked = [];

        // Keyed by the definition's own slug, not by the array key a filter chose: Paths::set()
        // builds the directory from the slug while everything else looks a set up by key, and
        // the two disagreeing means indexing one directory and reading another. The slug goes
        // into a path, so IconId decides whether it may — one pattern, not a second copy.
        foreach ( $filtered as $set ) {
            if ( $set instanceof SetDefinition && null !== IconId::parse( $set->slug . ':x' ) ) {
                $checked[ $set->slug ] = $set;
            }
        }

        return $checked;
    }

    public static function get( string $slug ): ?SetDefinition {
        return self::all()[ $slug ] ?? null;
    }

    /**
     * The sets search and the pickers offer. A disabled set still renders: off is not
     * gone, or icons already on live pages would blank.
     *
     * @return array<string, SetDefinition> Keyed by slug.
     */
    public static function enabled(): array {
        $stored = get_option( self::OPTION_DISABLED, [] );

        // Filtered, not cast: a stored value of the wrong shape is not a slug.
        $disabled = is_array( $stored ) ? array_filter( $stored, is_string( ... ) ) : [];

        return array_diff_key( self::all(), array_flip( $disabled ) );
    }

    public static function isEnabled( string $slug ): bool {
        return isset( self::enabled()[ $slug ] );
    }
}
