<?php
/**
 * Declares a WordPress hook on the method that answers it.
 *
 * @author  Konstantin Sorokin
 * @link    https://konstantinsorokin.com
 * @package ks-icon-manager
 */

declare( strict_types=1 );

namespace KonstantinSorokin\IconManager\Attribute;

defined( 'ABSPATH' ) || exit;

#[\Attribute( \Attribute::TARGET_METHOD | \Attribute::IS_REPEATABLE )]
final class Hook {

    /** @param string $name Action or filter — they share one registry. */
    public function __construct(
        public readonly string $name,
        public readonly int $priority = 10,
        public readonly int $args = 1,
    ) {
    }
}
