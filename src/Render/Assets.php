<?php
/**
 * The icon stylesheet: registered on every request, enqueued where an icon is drawn.
 *
 * @author  Konstantin Sorokin
 * @link    https://konstantinsorokin.com
 * @package ks-icon-manager
 */

declare( strict_types=1 );

namespace KonstantinSorokin\IconManager\Render;

use KonstantinSorokin\IconManager\Attribute\Hook;

defined( 'ABSPATH' ) || exit;

final class Assets {

    public const string HANDLE = 'ks-icon-manager';

    private const string FILE = 'assets/icons.css';

    private static bool $enqueued = false;

    /**
     * Registration only; Renderer joins the queue, so a page with no icon requests nothing.
     *
     * On `init`, not the enqueue hooks: blocks/icon/block.json names this handle as the
     * block's `style`, and wp_common_block_scripts_and_styles() runs before any plugin on
     * the same hook and priority — enqueueing an unregistered handle is silent. The editor
     * iframe is stricter still: _wp_get_iframed_editor_assets() copies already-registered
     * styles, then fires the enqueue hooks against that copy.
     */
    #[Hook( 'init' )]
    public function register(): void {
        self::registerStyle();
    }

    /** Called by the renderer on the first icon of the request. */
    public static function enqueue(): void {
        if ( self::$enqueued ) {
            return;
        }

        self::$enqueued = true;

        // Again here for a render that beats init — a REST response, a fragment built on
        // init itself: enqueueing an unregistered handle is silent.
        self::registerStyle();

        wp_enqueue_style( self::HANDLE );
    }

    private static function registerStyle(): void {
        if ( wp_style_is( self::HANDLE, 'registered' ) ) {
            return;
        }

        $path = KS_ICON_MANAGER_PATH . self::FILE;

        wp_register_style(
            self::HANDLE,
            KS_ICON_MANAGER_URL . self::FILE,
            [],
            file_exists( $path ) ? (string) filemtime( $path ) : KS_ICON_MANAGER_VERSION
        );
    }
}
