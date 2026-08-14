<?php
/**
 * REST: what sets exist, and what of them is on disk.
 *
 * @author  Konstantin Sorokin
 * @link    https://konstantinsorokin.com
 * @package ks-icon-manager
 */

declare( strict_types=1 );

namespace KonstantinSorokin\IconManager\Rest;

use KonstantinSorokin\IconManager\Attribute\Hook;
use KonstantinSorokin\IconManager\Provisioner\Provisioner;
use KonstantinSorokin\IconManager\Registry\SetDefinition;
use KonstantinSorokin\IconManager\Registry\SetRegistry;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

final class SetsController {

    public const string ROUTE = '/sets';
    #[Hook( 'rest_api_init' )]
    public function register(): void {
        register_rest_route(
            IconsController::REST_NAMESPACE,
            self::ROUTE,
            [
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => $this->sets( ... ),
                'permission_callback' => $this->permitted( ... ),
            ]
        );
    }

    /** Same reasoning as the icons route. */
    private function permitted(): bool {
        return current_user_can( 'edit_posts' );
    }

    /** Includes the switched-off sets: the manager switches them back on, and a picker filters on `enabled`. */
    private function sets(): WP_REST_Response {
        $enabled = SetRegistry::enabled();
        $status  = Provisioner::status();
        $sets    = [];

        foreach ( SetRegistry::all() as $slug => $set ) {
            $state = $status[ $slug ] ?? [];

            $sets[] = self::describe( $slug, $set ) + [
                'enabled'          => isset( $enabled[ $slug ] ),
                'installed'        => (bool) ( $state['installed'] ?? false ),
                'installedVersion' => isset( $state['version'] ) ? (string) $state['version'] : null,
                'files'            => (int) ( $state['files'] ?? 0 ),
                'updatedAt'        => isset( $state['updatedAt'] ) ? (int) $state['updatedAt'] : null,
            ];
        }

        return new WP_REST_Response( $sets );
    }

    /**
     * The definition flattened for JSON: enum cases lowercased into machine strings, wording beside them.
     *
     * @return array<string, mixed>
     */
    private static function describe( string $slug, SetDefinition $set ): array {
        return [
            'slug'           => $slug,
            'title'          => $set->title,
            'type'           => strtolower( $set->type->name ),
            'typeLabel'      => $set->type->label(),
            'colorMode'      => strtolower( $set->colorMode->name ),
            'source'         => strtolower( $set->source->name ),
            'writable'       => $set->isWritable(),
            'viewBox'        => $set->viewBox,
            'variants'       => $set->variants,
            'defaultVariant' => $set->defaultVariant,
            'license'        => $set->license,
            'attribution'    => $set->attribution,
            'homepage'       => $set->homepage,

            // The pinned version, not the unpacked one — `installedVersion` carries that.
            'version'        => $set->version,
        ];
    }
}
