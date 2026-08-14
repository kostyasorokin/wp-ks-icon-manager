<?php
/**
 * What a drawing is: an icon the page may colour, or a mark it may not.
 *
 * @author  Konstantin Sorokin
 * @link    https://konstantinsorokin.com
 * @package ks-icon-manager
 */

declare( strict_types=1 );

namespace KonstantinSorokin\IconManager;

defined( 'ABSPATH' ) || exit;

enum IconType {

    /** Monochrome, and drawn in currentColor. */
    case Icon;

    /** A brand mark in its own colours: recolouring one defaces a trademark. */
    case Logo;

    /** A match, not a property: the POT extractor needs literal __() calls. */
    public function label(): string {
        return match ( $this ) {
            self::Icon => __( 'Icon', 'ks-icon-manager' ),
            self::Logo => __( 'Logo', 'ks-icon-manager' ),
        };
    }
}
