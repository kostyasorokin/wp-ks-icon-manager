<?php
/**
 * How a drawing takes its colour, and therefore what the renderer may touch.
 *
 * @author  Konstantin Sorokin
 * @link    https://konstantinsorokin.com
 * @package ks-icon-manager
 */

declare( strict_types=1 );

namespace KonstantinSorokin\IconManager;

defined( 'ABSPATH' ) || exit;

enum ColorMode {

    case Stroke;

    case Fill;

    case Fixed;

    /** The attribute the renderer sets to currentColor; null for neither. */
    public function paintsWith(): ?string {
        return match ( $this ) {
            self::Stroke => 'stroke',
            self::Fill   => 'fill',
            self::Fixed  => null,
        };
    }
}
