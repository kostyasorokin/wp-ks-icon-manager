<?php
/**
 * REST: searching the icon library, and rendering one id from it.
 *
 * @author  Konstantin Sorokin
 * @link    https://konstantinsorokin.com
 * @package ks-icon-manager
 */

declare( strict_types=1 );

namespace KonstantinSorokin\IconManager\Rest;

use KonstantinSorokin\IconManager\Attribute\Hook;
use KonstantinSorokin\IconManager\Icon;
use KonstantinSorokin\IconManager\IconId;
use KonstantinSorokin\IconManager\Registry\SetRegistry;
use KonstantinSorokin\IconManager\Storage\Index;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

final class IconsController {

    /** Both controllers register under it, and Picker builds its URL from it. */
    public const string REST_NAMESPACE = 'ks-icon-manager/v1';
    public const string ROUTE          = '/icons';
    public const string ICON_ROUTE     = '/icon';
    /** Results carry their drawing at this size: a picker tile is the icon the front end will draw. */
    private const int PREVIEW_SIZE = 32;
    private const int PER_PAGE     = 60;
    private const int MAX_PER_PAGE = 200;
    /** What MAX_PER_PAGE is to a page: a crafted size must not answer with a 100000px square. */
    private const int MAX_SIZE = 512;
    #[Hook( 'rest_api_init' )]
    public function register(): void {
        $this->registerSearch();
        $this->registerIcon();
    }

    private function registerSearch(): void {
        register_rest_route(
            self::REST_NAMESPACE,
            self::ROUTE,
            [
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => $this->search( ... ),
                'permission_callback' => $this->permitted( ... ),
                'args'                => [
                    'q'        => [
                        'description'       => __( 'Text to match against icon names.', 'ks-icon-manager' ),
                        'type'              => 'string',
                        'default'           => '',
                        'sanitize_callback' => 'sanitize_text_field',
                    ],
                    'set'      => [
                        'description'       => __( 'One set slug, or empty for every enabled set.', 'ks-icon-manager' ),
                        'type'              => 'string',
                        'default'           => '',
                        'sanitize_callback' => 'sanitize_key',
                    ],
                    // No sanitize_callback on the numbers: naming one replaces
                    // rest_parse_request_arg(), and with it the schema bounds check.
                    'page'     => [
                        'description' => __( 'Page of results to return.', 'ks-icon-manager' ),
                        'type'        => 'integer',
                        'default'     => 1,
                        'minimum'     => 1,
                    ],
                    'per_page' => [
                        'description' => __( 'Results per page.', 'ks-icon-manager' ),
                        'type'        => 'integer',
                        'default'     => self::PER_PAGE,
                        'minimum'     => 1,
                        'maximum'     => self::MAX_PER_PAGE,
                    ],
                ],
            ]
        );
    }

    /**
     * Previewing an id through the search route would answer with a page of near-matches and
     * cost a manifest scan; this is what a field being typed into needs.
     */
    private function registerIcon(): void {
        register_rest_route(
            self::REST_NAMESPACE,
            self::ICON_ROUTE,
            [
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => $this->icon( ... ),
                'permission_callback' => $this->permitted( ... ),
                'args'                => [
                    'id'    => [
                        'description'       => __( 'The icon to render: set:name, or set:name:variant.', 'ks-icon-manager' ),
                        'type'              => 'string',
                        'required'          => true,
                        'sanitize_callback' => 'sanitize_text_field',
                    ],
                    // No sanitize_callback on the number, for the reason given on the collection.
                    'size'  => [
                        'description' => __( 'Width and height of the rendered SVG, in px.', 'ks-icon-manager' ),
                        'type'        => 'integer',
                        'default'     => self::PREVIEW_SIZE,
                        'minimum'     => 1,
                        'maximum'     => self::MAX_SIZE,
                    ],
                    'class' => [
                        'description'       => __( 'Classes to add to the rendered SVG.', 'ks-icon-manager' ),
                        'type'              => 'string',
                        'default'           => '',
                        'sanitize_callback' => 'sanitize_text_field',
                    ],
                ],
            ]
        );
    }

    /** Left open, this would page anyone through the names of every file under uploads/icons. */
    private function permitted(): bool {
        return current_user_can( 'edit_posts' );
    }

    private function search( WP_REST_Request $request ): WP_REST_Response {
        $slug = (string) $request->get_param( 'set' );

        // Floored, not left to the schema: only a dispatched request carries the declared
        // defaults, and a per_page of zero divides by zero below.
        $page    = max( 1, (int) $request->get_param( 'page' ) );
        $perPage = max( 1, (int) $request->get_param( 'per_page' ) );

        // Nothing rather than everything: a picker narrowed to one set must not widen on a typo.
        if ( '' !== $slug && ! SetRegistry::isEnabled( $slug ) ) {
            return self::paginated( [], 0, $perPage );
        }

        $found = Index::search(
            (string) $request->get_param( 'q' ),
            '' !== $slug ? $slug : null,
            $perPage,
            ( $page - 1 ) * $perPage
        );

        $items = [];

        foreach ( $found['items'] as $item ) {
            $items[] = [
                'id'      => $item['id'],
                'set'     => $item['set'],
                'name'    => $item['name'],
                'variant' => $item['variant'],
                'svg'     => self::preview( $item['id'] ),
            ];
        }

        return self::paginated( $items, $found['total'], $perPage );
    }

    /**
     * 200 even for an id that does not parse, with exists false and no drawing: the caller is a
     * field mid-keystroke, where half an id is the normal state and a 400 says nothing new.
     */
    private function icon( WP_REST_Request $request ): WP_REST_Response {
        // Echoed back as asked for, not as the parsed id spells itself, so a caller can drop the
        // answers that arrive after the field has moved on.
        $id     = (string) $request->get_param( 'id' );
        $parsed = IconId::parse( $id );

        if ( ! $parsed instanceof IconId ) {
            return new WP_REST_Response(
                [
                    'id'      => $id,
                    'set'     => null,
                    'name'    => null,
                    'variant' => null,
                    'svg'     => '',
                    'exists'  => false,
                ]
            );
        }

        // Bounded here as well as in the schema: only a dispatched request carries the default.
        $size = (int) $request->get_param( 'size' );

        return new WP_REST_Response(
            [
                'id'      => $id,
                'set'     => $parsed->set,
                'name'    => $parsed->name,
                'variant' => $parsed->variant,
                'svg'     => self::preview(
                    $id,
                    [
                        'size'  => $size > 0 ? min( $size, self::MAX_SIZE ) : self::PREVIEW_SIZE,
                        'class' => (string) $request->get_param( 'class' ),
                    ]
                ),
                'exists'  => Icon::exists( $id ),
            ]
        );
    }

    /**
     * Filtered though the markup is this site's own: the client hands it to innerHTML, and a set
     * added through `ksIconManagerSets` may point at a directory nobody here sanitised.
     *
     * @param array<string, mixed> $args See Renderer::render(); size falls back to the tile size.
     */
    private static function preview( string $id, array $args = [] ): string {
        return wp_kses( Icon::svg( $id, $args + [ 'size' => self::PREVIEW_SIZE ] ), Icon::allowedTags() );
    }

    /** @param list<array<string, mixed>> $items */
    private static function paginated( array $items, int $total, int $perPage ): WP_REST_Response {
        $response = new WP_REST_Response( $items );

        $response->header( 'X-WP-Total', (string) $total );
        $response->header( 'X-WP-TotalPages', (string) (int) ceil( $total / $perPage ) );

        return $response;
    }
}
