<?php
/**
 * Admin notices away from the Icons screen: nowhere to put icons, or no library installed.
 *
 * @author  Konstantin Sorokin
 * @link    https://konstantinsorokin.com
 * @package ks-icon-manager
 */

declare( strict_types=1 );

namespace KonstantinSorokin\IconManager\Admin;

use KonstantinSorokin\IconManager\Attribute\Hook;
use KonstantinSorokin\IconManager\Provisioner\Provisioner;
use KonstantinSorokin\IconManager\Storage\Paths;
use WP_Screen;

defined( 'ABSPATH' ) || exit;

final class Notices {

    #[Hook( 'admin_notices' )]
    public function render(): void {
        if ( ! current_user_can( ManagerPage::CAPABILITY ) || $this->onManagerPage() ) {
            return;
        }

        // An unwritable directory is why nothing is installed; the install button below would fail on the spot.
        if ( ! Paths::isWritable() ) {
            $this->unwritable();

            return;
        }

        if ( ! $this->anyLibraryInstalled() ) {
            $this->noLibraries();
        }
    }

    /** The screen itself says both of these in place, next to the buttons that act on them. */
    private function onManagerPage(): bool {
        if ( ! function_exists( 'get_current_screen' ) ) {
            return false;
        }

        $screen = get_current_screen();

        return $screen instanceof WP_Screen && ManagerPage::HOOK === $screen->id;
    }

    private function anyLibraryInstalled(): bool {
        foreach ( Provisioner::status() as $set ) {
            if ( ! empty( $set['installed'] ) ) {
                return true;
            }
        }

        return false;
    }

    private function unwritable(): void {
        printf(
            '<div class="notice notice-error"><p><strong>%s</strong> %s</p></div>',
            esc_html__( 'KS Icon Manager', 'ks-icon-manager' ),
            esc_html(
                sprintf(
                    /* translators: %s: an absolute directory path. */
                    __( 'cannot write to %s. Icons can be neither downloaded nor uploaded until that directory exists and is writable.', 'ks-icon-manager' ),
                    untrailingslashit( Paths::root() )
                )
            )
        );
    }

    private function noLibraries(): void {
        printf(
            '<div class="notice notice-info is-dismissible"><p>%s <a class="button button-primary" href="%s">%s</a></p></div>',
            esc_html__( 'KS Icon Manager has no icon library yet, so every icon it is asked for renders as nothing.', 'ks-icon-manager' ),
            esc_url( ManagerPage::url() ),
            esc_html__( 'Install icons', 'ks-icon-manager' )
        );
    }
}
