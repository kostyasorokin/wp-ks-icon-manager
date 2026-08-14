<?php
/**
 * Turns #[Hook] attributes into WordPress registrations.
 *
 * @author  Konstantin Sorokin
 * @link    https://konstantinsorokin.com
 * @package ks-icon-manager
 */

declare( strict_types=1 );

namespace KonstantinSorokin\IconManager\Support;

use KonstantinSorokin\IconManager\Attribute\Hook;
use ReflectionMethod;
use ReflectionObject;

defined( 'ABSPATH' ) || exit;

final class HookBinder {

    /** Inherited methods included: a base class can declare a hook for all its subclasses. */
    public static function bind( object $service ): void {
        foreach ( ( new ReflectionObject( $service ) )->getMethods( ReflectionMethod::IS_PUBLIC ) as $method ) {
            foreach ( $method->getAttributes( Hook::class ) as $attribute ) {
                $hook = $attribute->newInstance();

                // add_filter, not add_action: one registry, and a returning method then works either way.
                add_filter(
                    $hook->name,
                    $method->getClosure( $service ),
                    $hook->priority,
                    $hook->args
                );
            }
        }
    }
}
