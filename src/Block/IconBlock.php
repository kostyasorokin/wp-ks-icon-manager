<?php
/**
 * One icon, as a block.
 *
 * @author  Konstantin Sorokin
 * @link    https://konstantinsorokin.com
 * @package ks-icon-manager
 */

declare( strict_types=1 );

namespace KonstantinSorokin\IconManager\Block;

use KonstantinSorokin\IconManager\Attribute\Hook;
use KonstantinSorokin\IconManager\Icon;

defined( 'ABSPATH' ) || exit;

final class IconBlock {

    public const string NAME       = 'ks-icon-manager/icon';
    private const string DIRECTORY = 'blocks/icon';
    /**
     * On `init`: register_block_type() reads block.json's title through the textdomain.
     *
     * block.json's `style` spells out Assets::HANDLE (JSON carries no comments): it puts the icon
     * stylesheet into the editor iframe, and holds only while Assets registers that handle first.
     */
    #[Hook( 'init' )]
    public function register(): void {
        register_block_type(
            KS_ICON_MANAGER_PATH . self::DIRECTORY,
            [ 'render_callback' => $this->render( ... ) ]
        );

        // block.json registers the editor script's translations with no path, so core searches
        // WP_LANG_DIR/plugins alone. Handle is generate_block_asset_handle()'s: block name with
        // `/` → `-`, plus the block.json field the script came from.
        wp_set_script_translations(
            str_replace( '/', '-', self::NAME ) . '-editor-script',
            'ks-icon-manager',
            KS_ICON_MANAGER_PATH . 'languages'
        );
    }

    /** @param array<string, mixed> $attributes Defaults already filled in from block.json. */
    public function render( array $attributes = [] ): string {
        $id = isset( $attributes['icon'] ) ? (string) $attributes['icon'] : '';

        if ( '' === $id ) {
            return '';
        }

        $args  = [];
        $size  = isset( $attributes['size'] ) ? (int) $attributes['size'] : 0;
        $label = isset( $attributes['label'] ) ? trim( (string) $attributes['label'] ) : '';

        // Zero is "inherit", not "no size": the stylesheet sizes .ks-icon in em, and passing it
        // on would print width="0" and draw nothing.
        if ( $size > 0 ) {
            $args['size'] = $size;
        }

        // Without a label the renderer marks the icon aria-hidden.
        if ( '' !== $label ) {
            $args['label'] = $label;
        }

        $svg = Icon::svg( $id, $args );

        // An id whose file is gone takes the wrapper with it: an empty div would still claim the
        // margins the spacing support wrote onto it.
        if ( '' === $svg ) {
            return '';
        }

        return sprintf(
            '<div %s>%s</div>',
            get_block_wrapper_attributes(),
            wp_kses( $svg, Icon::allowedTags() )
        );
    }
}
