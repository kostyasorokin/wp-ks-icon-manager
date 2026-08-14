<?php
/**
 * The icon field other plugins embed. Brings its own assets; posts the id back as a plain string:
 *
 *     Picker::field( 'myIcon', (string) get_post_meta( $post->ID, 'myIcon', true ) );
 *     // save handler, after your own nonce and capability checks:
 *     update_post_meta( $post->ID, 'myIcon', sanitize_text_field( wp_unslash( $_POST['myIcon'] ?? '' ) ) );
 *
 * @author  Konstantin Sorokin
 * @link    https://konstantinsorokin.com
 * @package ks-icon-manager
 */

declare( strict_types=1 );

namespace KonstantinSorokin\IconManager\Picker;

use KonstantinSorokin\IconManager\Attribute\Hook;
use KonstantinSorokin\IconManager\Icon;
use KonstantinSorokin\IconManager\Registry\SetRegistry;
use KonstantinSorokin\IconManager\Rest\IconsController;

defined( 'ABSPATH' ) || exit;

final class Picker {

    /** One handle for both the script and the stylesheet. */
    public const string HANDLE  = 'ks-icon-manager-picker';
    private const string SCRIPT = 'assets/picker.js';
    private const string STYLE  = 'assets/picker.css';
    /** Matches the size IconsController renders its results at. */
    private const int PREVIEW_SIZE = 32;
    /** On every admin screen — registration prints nothing — so callers can enqueue by handle without racing this hook. */
    #[Hook( 'admin_enqueue_scripts', 5 )]
    public function registerAssets(): void {
        self::register();
    }

    public static function enqueue(): void {
        self::register();

        wp_enqueue_style( self::HANDLE );
        wp_enqueue_script( self::HANDLE );
    }

    /**
     * @param string $name  Posted back untouched, brackets and all.
     * @param string $value The stored id.
     * @param array{
     *     label?: string,
     *     description?: string,
     *     sets?: list<string>,
     *     allow_empty?: bool,
     * } $args
     */
    public static function field( string $name, string $value = '', array $args = [] ): void {
        self::enqueue();

        $elementId = self::elementId( $name );

        // `data-restricted` is the flag, `data-sets` the survivors: a field whose named sets are
        // all switched off stays restricted rather than widening back to the whole library.
        printf(
            '<div class="ks-icon-picker" role="group" aria-labelledby="%1$s-label" data-ks-icon-picker="field" data-sets="%2$s"%3$s>'
            . '<span class="ks-icon-picker__label" id="%1$s-label">%4$s</span>',
            esc_attr( $elementId ),
            esc_attr( implode( ',', self::allowedSets( $args['sets'] ?? null ) ) ),
            isset( $args['sets'] ) ? ' data-restricted' : '',
            // _x(): "Icon" is also a set type, contrasted with "Logo", and one msgid cannot be both.
            esc_html( isset( $args['label'] ) ? (string) $args['label'] : _x( 'Icon', 'label of the icon field', 'ks-icon-manager' ) )
        );

        self::preview( $value );

        printf(
            '<input type="hidden" id="%s" name="%s" value="%s" data-ks-icon-picker="input">',
            esc_attr( $elementId ),
            esc_attr( $name ),
            esc_attr( $value )
        );

        self::buttons( $value, ! isset( $args['allow_empty'] ) || (bool) $args['allow_empty'] );

        if ( isset( $args['description'] ) && '' !== (string) $args['description'] ) {
            printf( '<p class="description">%s</p>', esc_html( (string) $args['description'] ) );
        }

        echo '</div>';
    }

    /**
     * A missing file is named rather than blanked and the hidden input keeps the id: saving an
     * unrelated part of the form must not drop the choice. aria-live because selection closes the
     * modal and returns focus to a button still labelled "Choose"; structure matches picker.js.
     */
    private static function preview( string $value ): void {
        echo '<div class="ks-icon-picker__preview" data-ks-icon-picker="preview" aria-live="polite">';

        if ( '' === $value ) {
            printf( '<span class="ks-icon-picker__empty">%s</span>', esc_html__( 'No icon chosen', 'ks-icon-manager' ) );
        } elseif ( ! Icon::exists( $value ) ) {
            printf(
                '<span class="ks-icon-picker__missing">%s</span>',
                esc_html( sprintf( /* translators: %s: the stored icon id. */ __( '%s — not found', 'ks-icon-manager' ), $value ) )
            );
        } else {
            printf(
                '<span class="ks-icon-picker__art">%s</span><code class="ks-icon-picker__id">%s</code>',
                wp_kses( Icon::svg( $value, [ 'size' => self::PREVIEW_SIZE ] ), Icon::allowedTags() ),
                esc_html( $value )
            );
        }

        echo '</div>';
    }

    private static function buttons( string $value, bool $allowEmpty ): void {
        printf(
            '<p class="ks-icon-picker__actions"><button type="button" class="button" data-ks-icon-picker="choose">%s</button>',
            esc_html__( 'Choose', 'ks-icon-manager' )
        );

        if ( $allowEmpty ) {
            printf(
                '<button type="button" class="button-link ks-icon-picker__clear" data-ks-icon-picker="clear"%s>%s</button>',
                '' === $value ? ' hidden' : '',
                esc_html__( 'Clear', 'ks-icon-manager' )
            );
        }

        echo '</p>';
    }

    /** @return list<string> Switched-off sets drop out here rather than in the modal. */
    private static function allowedSets( mixed $requested ): array {
        if ( ! is_array( $requested ) ) {
            return [];
        }

        $enabled = SetRegistry::enabled();
        $allowed = [];

        foreach ( $requested as $slug ) {
            if ( is_string( $slug ) && isset( $enabled[ $slug ] ) ) {
                $allowed[] = $slug;
            }
        }

        return $allowed;
    }

    /** A DOM id out of a field name that may carry brackets, so the label can point at it. */
    private static function elementId( string $name ): string {
        return 'ksIconPicker-' . (string) preg_replace( '/[^A-Za-z0-9_-]+/', '-', $name );
    }

    private static function register(): void {
        if ( wp_script_is( self::HANDLE, 'registered' ) ) {
            return;
        }

        $script = KS_ICON_MANAGER_PATH . self::SCRIPT;
        $style  = KS_ICON_MANAGER_PATH . self::STYLE;

        if ( ! file_exists( $script ) || ! file_exists( $style ) ) {
            return;
        }

        wp_register_style( self::HANDLE, KS_ICON_MANAGER_URL . self::STYLE, [], (string) filemtime( $style ) );
        wp_register_script( self::HANDLE, KS_ICON_MANAGER_URL . self::SCRIPT, [], (string) filemtime( $script ), true );

        wp_localize_script( self::HANDLE, 'ksIconManagerPicker', self::settings() );
    }

    /**
     * Endpoint and nonce from here, not wp-api-fetch: the picker runs on classic screens with no
     * block editor. Sets ride along so the modal costs one request; strings pass through __().
     *
     * @return array<string, mixed>
     */
    private static function settings(): array {
        $sets = [];

        foreach ( SetRegistry::enabled() as $slug => $set ) {
            $sets[] = [
                'slug'  => $slug,
                'title' => $set->title,
            ];
        }

        return [
            'endpoint' => esc_url_raw( rest_url( IconsController::REST_NAMESPACE . IconsController::ROUTE ) ),
            'nonce'    => wp_create_nonce( 'wp_rest' ),
            'sets'     => $sets,
            'i18n'     => [
                'title'   => __( 'Choose an icon', 'ks-icon-manager' ),
                'search'  => __( 'Search icons', 'ks-icon-manager' ),
                'allSets' => __( 'All sets', 'ks-icon-manager' ),
                'close'   => __( 'Close', 'ks-icon-manager' ),
                'loading' => __( 'Loading…', 'ks-icon-manager' ),
                'more'    => __( 'Load more', 'ks-icon-manager' ),
                'none'    => __( 'Nothing matched.', 'ks-icon-manager' ),
                'noSets'  => __( 'No icon sets are available here.', 'ks-icon-manager' ),
                'failed'  => __( 'The icon library could not be read.', 'ks-icon-manager' ),
                'empty'   => __( 'No icon chosen', 'ks-icon-manager' ),
            ],
        ];
    }
}
