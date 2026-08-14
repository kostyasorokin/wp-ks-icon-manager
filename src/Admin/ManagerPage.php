<?php
/**
 * The Icons screen: one admin page, mounted as a React app on WP Components.
 *
 * @author  Konstantin Sorokin
 * @link    https://konstantinsorokin.com
 * @package ks-icon-manager
 */

declare( strict_types=1 );

namespace KonstantinSorokin\IconManager\Admin;

use KonstantinSorokin\IconManager\Attribute\Hook;
use KonstantinSorokin\IconManager\Provisioner\Provisioner;
use KonstantinSorokin\IconManager\Registry\SetRegistry;
use KonstantinSorokin\IconManager\Rest\IconsController;
use KonstantinSorokin\IconManager\Storage\Index;
use KonstantinSorokin\IconManager\Storage\Paths;

defined( 'ABSPATH' ) || exit;

final class ManagerPage {

    public const string SLUG = 'ks-icon-manager';
    /** Screen id and `admin_enqueue_scripts` suffix, as get_plugin_page_hookname() builds it for a non-.php top-level slug. */
    public const string HOOK = 'toplevel_page_' . self::SLUG;
    /** Gate for every handler in this namespace. Not `upload_files`: the screen writes page markup and downloads code from GitHub. */
    public const string CAPABILITY = 'manage_options';
    private const int PER_PAGE     = 60;
    private const string HANDLE    = 'ks-icon-manager-admin';
    private const string SCRIPT    = 'assets/admin.js';
    private const string STYLE     = 'assets/admin.css';
    public static function url(): string {
        return admin_url( 'admin.php?page=' . self::SLUG );
    }

    /** __() not esc_html__(): core escapes both titles where it prints them, and a locale with an ampersand would read `&amp;amp;`. */
    #[Hook( 'admin_menu' )]
    public function addPage(): void {
        add_menu_page(
            __( 'Icons', 'ks-icon-manager' ),
            __( 'Icons', 'ks-icon-manager' ),
            self::CAPABILITY,
            self::SLUG,
            $this->render( ... ),
            'dashicons-art',
            61
        );
    }

    /** On init, before rest_api_init: that is what puts the option in /wp/v2/settings, where the Sets panel writes it. */
    #[Hook( 'init' )]
    public function registerDisabledSets(): void {
        register_setting(
            'ksIconManagerSettings',
            SetRegistry::OPTION_DISABLED,
            [
                'type'              => 'array',
                'default'           => [],
                'sanitize_callback' => $this->sanitiseDisabledSets( ... ),
                'show_in_rest'      => [
                    'schema' => [
                        'type'  => 'array',
                        'items' => [ 'type' => 'string' ],
                    ],
                ],
            ]
        );
    }

    /** @return list<string> */
    private function sanitiseDisabledSets( mixed $value ): array {
        $known = SetRegistry::all();
        $kept  = [];

        foreach ( is_array( $value ) ? $value : [] as $slug ) {
            // An unknown slug would sit in the option for ever and switch off a set a filter registers later.
            if ( is_string( $slug ) && isset( $known[ $slug ] ) ) {
                $kept[] = $slug;
            }
        }

        return array_values( array_unique( $kept ) );
    }

    #[Hook( 'admin_enqueue_scripts' )]
    public function enqueueAssets( string $hook ): void {
        if ( self::HOOK !== $hook ) {
            return;
        }

        $script = KS_ICON_MANAGER_PATH . self::SCRIPT;
        $style  = KS_ICON_MANAGER_PATH . self::STYLE;

        if ( ! file_exists( $script ) ) {
            return;
        }

        wp_enqueue_script(
            self::HANDLE,
            KS_ICON_MANAGER_URL . self::SCRIPT,
            [ 'wp-element', 'wp-components', 'wp-api-fetch', 'wp-i18n', 'wp-url' ],
            (string) filemtime( $script ),
            true
        );

        wp_set_script_translations( self::HANDLE, 'ks-icon-manager', KS_ICON_MANAGER_PATH . 'languages' );

        // No top-level scalars: WP_Scripts::localize() casts them to strings one level down.
        wp_localize_script( self::HANDLE, 'ksIconManagerData', $this->settings() );

        // wp-components ships its stylesheet under its own handle, unenqueued.
        wp_enqueue_style( 'wp-components' );

        if ( file_exists( $style ) ) {
            wp_enqueue_style(
                self::HANDLE,
                KS_ICON_MANAGER_URL . self::STYLE,
                [ 'wp-components' ],
                (string) filemtime( $style )
            );
        }
    }

    /** @return array<string, array<mixed>> */
    private function settings(): array {
        return [
            // Only what admin.js reads. It routes through apiFetch, which supplies the
            // rest root and its own wp_rest nonce — printing a second one put a live
            // token on the page for nothing.
            'rest'    => [
                'icons' => '/' . IconsController::REST_NAMESPACE . IconsController::ROUTE,
            ],
            'paths'   => [
                'root'     => untrailingslashit( Paths::root() ),
                'writable' => Paths::isWritable(),
            ],
            'limits'  => [
                'maxUploadText' => size_format( UploadHandler::maxBytes() ),
                'perPage'       => self::PER_PAGE,
            ],
            'option'  => [
                'disabledSets' => SetRegistry::OPTION_DISABLED,
            ],
            'sets'    => $this->sets(),
            'actions' => $this->actions(),
        ];
    }

    /**
     * One structure for all three panels, in registry order — the order the Libraries panel prints.
     *
     * @return list<array<string, mixed>>
     */
    private function sets(): array {
        $status  = Provisioner::status();
        $counts  = Index::sets();
        $enabled = SetRegistry::enabled();
        $format  = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );
        $rows    = [];

        foreach ( SetRegistry::all() as $slug => $set ) {
            $found     = $status[ $slug ] ?? [];
            $count     = $counts[ $slug ] ?? [];
            $updatedAt = (int) ( $found['updatedAt'] ?? 0 );

            // Only what admin.js reads.
            $rows[] = [
                'slug'             => $set->slug,
                'title'            => $set->title,
                'typeLabel'        => $set->type->label(),
                'source'           => strtolower( $set->source->name ),
                'license'          => $set->license,
                'attribution'      => $set->attribution,
                'homepage'         => $set->homepage,
                'version'          => $set->version,
                'writable'         => $set->isWritable(),
                'enabled'          => isset( $enabled[ $slug ] ),
                'installed'        => (bool) ( $found['installed'] ?? false ),
                'installedVersion' => isset( $found['version'] ) ? (string) $found['version'] : '',

                // Provisioner first — it answers from the recorded install when the manifest is
                // missing. It knows library slugs only, so the site's own sets fall through.
                'files'            => (int) ( $found['files'] ?? $count['files'] ?? 0 ),
                'updatedAtText'    => $updatedAt > 0 ? (string) wp_date( $format, $updatedAt ) : '',
            ];
        }

        return $rows;
    }

    /**
     * A nonce per action, not one for the page: a leaked upload token cannot start a download.
     *
     * @return array<string, mixed>
     */
    private function actions(): array {
        $actions = [ 'ajaxUrl' => admin_url( 'admin-ajax.php' ) ];

        $names = [
            'install' => Provisioner::ACTION,
            'remove'  => Provisioner::ACTION_REMOVE,
            'upload'  => UploadHandler::ACTION_UPLOAD,
            'rename'  => UploadHandler::ACTION_RENAME,
            'delete'  => UploadHandler::ACTION_DELETE,
        ];

        foreach ( $names as $key => $action ) {
            $actions[ $key ] = [
                'action' => $action,
                'nonce'  => wp_create_nonce( $action ),
            ];
        }

        return $actions;
    }

    /** The paragraph inside the mount point is the no-JS state: createRoot() empties the node before its first paint. */
    private function render(): void {
        if ( ! current_user_can( self::CAPABILITY ) ) {
            return;
        }

        ?>
        <div class="wrap ks-icon-manager">
            <h1><?php echo esc_html( get_admin_page_title() ); ?></h1>

            <div id="ksIconManagerApp" class="ks-icon-manager__app">
                <p class="ks-icon-manager__fallback">
                    <?php esc_html_e( 'This screen is built in the browser and needs JavaScript. Icons already on the site keep rendering without it.', 'ks-icon-manager' ); ?>
                </p>
            </div>
        </div>
        <?php
    }
}
