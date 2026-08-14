<?php
/**
 * Adding, renaming and deleting the site's own drawings.
 *
 * @author  Konstantin Sorokin
 * @link    https://konstantinsorokin.com
 * @package ks-icon-manager
 */

declare( strict_types=1 );

namespace KonstantinSorokin\IconManager\Admin;

use KonstantinSorokin\IconManager\Attribute\Hook;
use KonstantinSorokin\IconManager\IconId;
use KonstantinSorokin\IconManager\Registry\SetDefinition;
use KonstantinSorokin\IconManager\Registry\SetRegistry;
use KonstantinSorokin\IconManager\Sanitizer\SvgSanitizer;
use KonstantinSorokin\IconManager\Storage\Index;
use KonstantinSorokin\IconManager\Storage\Paths;
use WP_Filesystem_Base;

defined( 'ABSPATH' ) || exit;

final class UploadHandler {

    public const string ACTION_UPLOAD = 'ksIconManagerUpload';
    public const string ACTION_RENAME = 'ksIconManagerRename';
    public const string ACTION_DELETE = 'ksIconManagerDelete';
    /** 256 KB. */
    private const int MAX_BYTES = 262144;

    public static function maxBytes(): int {
        $bytes = apply_filters( 'ksIconManagerMaxUploadBytes', self::MAX_BYTES );

        return is_numeric( $bytes ) && (int) $bytes > 0 ? (int) $bytes : self::MAX_BYTES;
    }

    /**
     * Where an uploaded SVG becomes a file: whitelist, size cap, then write. Caller rebuilds the index.
     *
     * @param string $filename The icon name is derived from it.
     *
     * @return array{ok: bool, name: string, removed: list<string>, message: string}
     */
    private static function store( SetDefinition $set, string $filename, string $svg, bool $overwrite ): array {
        $name = SvgSanitizer::nameFromFilename( $filename );

        if ( null === $name ) {
            return self::refused(
                sprintf(
                    /* translators: %s: the rejected file name. */
                    __( '%s has no name an icon can be built from: lower-case letters, digits and hyphens only.', 'ks-icon-manager' ),
                    $filename
                )
            );
        }

        $max = self::maxBytes();

        // Here too, for the restore path: the sanitiser's DOM tree costs several times the
        // source, so an uncapped drawing dies on memory_limit mid-restore.
        if ( strlen( $svg ) > $max ) {
            return self::refused(
                sprintf(
                    /* translators: 1: the rejected file name, 2: a maximum size, such as 256 KB. */
                    __( '%1$s is larger than %2$s, which is the most an icon may weigh.', 'ks-icon-manager' ),
                    $filename,
                    size_format( $max )
                )
            );
        }

        $result = SvgSanitizer::sanitize( $svg );

        if ( ! $result->ok ) {
            return [
                'ok'      => false,
                'name'    => $name,
                'removed' => $result->removed,
                'message' => $result->error ?? __( 'That file is not SVG this plugin can read.', 'ks-icon-manager' ),
            ];
        }

        $filesystem = self::filesystem();

        if ( ! $filesystem instanceof WP_Filesystem_Base || ! Paths::ensure() ) {
            return self::refused( __( 'WordPress could not reach the filesystem, so nothing was written.', 'ks-icon-manager' ) );
        }

        // Through Paths: rename and delete below locate a file the same way.
        $path = Paths::file( new IconId( $set->slug, $name ), $set );

        if ( ! $overwrite && $filesystem->exists( $path ) ) {
            return self::refused(
                sprintf(
                    /* translators: %s: an icon name. */
                    __( '%s is already in this set. Tick "Replace" to overwrite it.', 'ks-icon-manager' ),
                    $name
                )
            );
        }

        if ( ! $filesystem->put_contents( $path, $result->svg ) ) {
            return self::refused(
                sprintf(
                    /* translators: %s: an icon name. */
                    __( '%s could not be written to disk.', 'ks-icon-manager' ),
                    $name
                )
            );
        }

        return [
            'ok'      => true,
            'name'    => $name,
            'removed' => $result->removed,
            'message' => '',
        ];
    }

    #[Hook( 'wp_ajax_' . self::ACTION_UPLOAD )]
    public function ajaxUpload(): void {
        $this->authorise( self::ACTION_UPLOAD );

        $set = $this->requestedSet();

        if ( ! $set instanceof SetDefinition ) {
            wp_send_json_error( [ 'message' => __( 'That set does not take uploads.', 'ks-icon-manager' ) ], 400 );
        }

        $file = $this->postedFile();

        if ( null === $file ) {
            wp_send_json_error( [ 'message' => __( 'No file arrived. Drop a single .svg and try again.', 'ks-icon-manager' ) ], 400 );
        }

        $max = self::maxBytes();

        if ( $file['size'] <= 0 || $file['size'] > $max ) {
            wp_send_json_error(
                [
                    'message' => sprintf(
                        /* translators: %s: a file size, such as 256 KB. */
                        __( 'An icon has to be at most %s.', 'ks-icon-manager' ),
                        size_format( $max )
                    ),
                ],
                400
            );
        }

        if ( 'svg' !== strtolower( (string) pathinfo( $file['name'], PATHINFO_EXTENSION ) ) ) {
            wp_send_json_error( [ 'message' => __( 'Only .svg files can be added to an icon set.', 'ks-icon-manager' ) ], 400 );
        }

        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- PHP upload temp file, local whatever WP_Filesystem is set to.
        $svg = file_get_contents( $file['tmp_name'] );

        if ( false === $svg ) {
            wp_send_json_error( [ 'message' => __( 'The uploaded file could not be read.', 'ks-icon-manager' ) ], 500 );
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- authorise() ran check_ajax_referer.
        $result = self::store( $set, $file['name'], $svg, ! empty( $_POST['overwrite'] ) );

        if ( ! $result['ok'] ) {
            wp_send_json_error( [ 'message' => $result['message'] ], 409 );
        }

        // rebuild(), not invalidate(): nothing else writes a manifest for a set that takes uploads,
        // and a dropped cache leaves the icon invisible to search(), has() and both pickers.
        if ( null === Index::rebuild( $set->slug ) ) {
            wp_send_json_error(
                [
                    'message' => sprintf(
                        /* translators: %s: an icon name. */
                        __( '%s was written, but the search index could not be rebuilt. The icon renders; the manager and the pickers will not find it.', 'ks-icon-manager' ),
                        $result['name']
                    ),
                ],
                500
            );
        }

        wp_send_json_success(
            [
                'id'      => (string) new IconId( $set->slug, $result['name'] ),
                'set'     => $set->slug,
                'name'    => $result['name'],
                'removed' => $result['removed'],
                'message' => sprintf(
                    /* translators: %s: an icon name. */
                    __( '%s was added.', 'ks-icon-manager' ),
                    $result['name']
                ),
            ]
        );
    }

    #[Hook( 'wp_ajax_' . self::ACTION_RENAME )]
    public function ajaxRename(): void {
        $this->authorise( self::ACTION_RENAME );

        $id  = $this->requestedId();
        $set = $id instanceof IconId ? SetRegistry::get( $id->set ) : null;

        if ( ! $id instanceof IconId || ! $set instanceof SetDefinition || ! $set->isWritable() ) {
            wp_send_json_error( [ 'message' => __( 'Only icons of your own can be renamed.', 'ks-icon-manager' ) ], 400 );
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- authorise() ran check_ajax_referer.
        $posted = isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '';

        // The uploader's own rule, extension and all: a rename must not produce a name an upload would refuse.
        $name = SvgSanitizer::nameFromFilename( $posted . '.svg' );

        if ( null === $name ) {
            wp_send_json_error( [ 'message' => __( 'A name has to be lower-case letters, digits and hyphens.', 'ks-icon-manager' ) ], 400 );
        }

        $filesystem = self::filesystem();

        if ( ! $filesystem instanceof WP_Filesystem_Base ) {
            wp_send_json_error( [ 'message' => __( 'WordPress could not reach the filesystem.', 'ks-icon-manager' ) ], 500 );
        }

        $renamed = new IconId( $set->slug, $name, $id->variant );

        $from = Paths::file( $id, $set );
        $to   = Paths::file( $renamed, $set );

        if ( $from === $to ) {
            wp_send_json_success(
                [
                    'id'      => (string) $id,
                    'set'     => $set->slug,
                    'name'    => $name,
                    'message' => '',
                ]
            );
        }

        if ( ! $filesystem->exists( $from ) ) {
            wp_send_json_error( [ 'message' => __( 'That icon is not on disk any more.', 'ks-icon-manager' ) ], 404 );
        }

        // No overwrite: a rename onto an existing name would delete a drawing nobody named here.
        if ( ! $filesystem->move( $from, $to, false ) ) {
            wp_send_json_error(
                [
                    'message' => sprintf(
                        /* translators: %s: an icon name. */
                        __( '%s could not be renamed — a file of that name may already exist.', 'ks-icon-manager' ),
                        $name
                    ),
                ],
                409
            );
        }

        if ( null === Index::rebuild( $set->slug ) ) {
            wp_send_json_error(
                [
                    'message' => sprintf(
                        /* translators: %s: the new icon name. */
                        __( 'The file was renamed to %s, but the search index could not be rebuilt, so the manager and the pickers still offer the old name.', 'ks-icon-manager' ),
                        $name
                    ),
                ],
                500
            );
        }

        wp_send_json_success(
            [
                'id'      => (string) $renamed,
                'set'     => $set->slug,
                'name'    => $name,
                'message' => sprintf(
                    /* translators: 1: the old icon name, 2: the new one. */
                    __( '%1$s is now %2$s.', 'ks-icon-manager' ),
                    $id->name,
                    $name
                ),
            ]
        );
    }

    #[Hook( 'wp_ajax_' . self::ACTION_DELETE )]
    public function ajaxDelete(): void {
        $this->authorise( self::ACTION_DELETE );

        $id  = $this->requestedId();
        $set = $id instanceof IconId ? SetRegistry::get( $id->set ) : null;

        // The next provisioning run rewrites a Library set wholesale, so a deletion there would come back.
        if ( ! $id instanceof IconId || ! $set instanceof SetDefinition || ! $set->isWritable() ) {
            wp_send_json_error( [ 'message' => __( 'Only icons of your own can be deleted.', 'ks-icon-manager' ) ], 400 );
        }

        $filesystem = self::filesystem();

        if ( ! $filesystem instanceof WP_Filesystem_Base ) {
            wp_send_json_error( [ 'message' => __( 'WordPress could not reach the filesystem.', 'ks-icon-manager' ) ], 500 );
        }

        $path = Paths::file( $id, $set );

        if ( ! $filesystem->exists( $path ) ) {
            wp_send_json_error( [ 'message' => __( 'That icon is not on disk any more.', 'ks-icon-manager' ) ], 404 );
        }

        if ( ! $filesystem->delete( $path ) ) {
            wp_send_json_error( [ 'message' => __( 'That icon could not be deleted.', 'ks-icon-manager' ) ], 500 );
        }

        if ( null === Index::rebuild( $set->slug ) ) {
            wp_send_json_error(
                [
                    'message' => sprintf(
                        /* translators: %s: an icon name. */
                        __( '%s was deleted, but the search index could not be rebuilt, so the manager and the pickers still offer it.', 'ks-icon-manager' ),
                        $id->name
                    ),
                ],
                500
            );
        }

        wp_send_json_success(
            [
                'id'      => (string) $id,
                'set'     => $set->slug,
                'message' => sprintf(
                    /* translators: %s: an icon name. */
                    __( '%s was deleted.', 'ks-icon-manager' ),
                    $id->name
                ),
            ]
        );
    }

    private function authorise( string $action ): void {
        check_ajax_referer( $action, 'nonce' );

        if ( ! current_user_can( ManagerPage::CAPABILITY ) ) {
            wp_send_json_error( [ 'message' => __( 'You are not allowed to manage icons.', 'ks-icon-manager' ) ], 403 );
        }
    }

    private function requestedSet(): ?SetDefinition {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- authorise() ran check_ajax_referer.
        $slug = isset( $_POST['set'] ) ? sanitize_key( wp_unslash( $_POST['set'] ) ) : '';
        $set  = SetRegistry::get( $slug );

        return $set instanceof SetDefinition && $set->isWritable() ? $set : null;
    }

    private function requestedId(): ?IconId {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- authorise() ran check_ajax_referer.
        $raw = isset( $_POST['id'] ) ? sanitize_text_field( wp_unslash( $_POST['id'] ) ) : '';

        return IconId::parse( $raw );
    }

    /**
     * A multi-file field is refused: one drawing per request lets the removal report name its icon.
     * $_FILES is not slashed by wp_magic_quotes(), so there is nothing to unslash.
     *
     * @return array{name: string, tmp_name: string, size: int}|null
     */
    private function postedFile(): ?array {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- authorise() ran check_ajax_referer; the members are checked and sanitised one by one below.
        $file = $_FILES['file'] ?? null;

        if ( ! is_array( $file ) || ! isset( $file['name'], $file['tmp_name'], $file['size'], $file['error'] ) ) {
            return null;
        }

        if ( is_array( $file['name'] ) || UPLOAD_ERR_OK !== (int) $file['error'] ) {
            return null;
        }

        $temp = (string) $file['tmp_name'];

        // Refuses a path posted as if it were an upload.
        if ( ! is_uploaded_file( $temp ) ) {
            return null;
        }

        return [
            'name'     => sanitize_file_name( (string) $file['name'] ),
            'tmp_name' => $temp,
            'size'     => (int) $file['size'],
        ];
    }

    /** @return array{ok: false, name: string, removed: list<string>, message: string} */
    private static function refused( string $message ): array {
        return [
            'ok'      => false,
            'name'    => '',
            'removed' => [],
            'message' => $message,
        ];
    }

    /**
     * Null when WordPress wants FTP credentials: an ajax handler has no way to ask for them.
     * One connection for the plugin, not one per class — see Paths::filesystem().
     */
    private static function filesystem(): ?WP_Filesystem_Base {
        return Paths::filesystem();
    }
}
