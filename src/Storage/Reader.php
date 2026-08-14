<?php
/**
 * One SVG off disk, read at most once per request.
 *
 * @author  Konstantin Sorokin
 * @link    https://konstantinsorokin.com
 * @package ks-icon-manager
 */

declare( strict_types=1 );

namespace KonstantinSorokin\IconManager\Storage;

use KonstantinSorokin\IconManager\IconId;
use KonstantinSorokin\IconManager\Registry\SetDefinition;

defined( 'ABSPATH' ) || exit;

final class Reader {

    /** @var array<string, string> File contents keyed by id string. */
    private static array $files = [];

    /**
     * The file as it sits on disk, or '' when there is none.
     *
     * Plain file_get_contents(): WP_Filesystem is the write API, initialised from wp-admin,
     * and a front-end read either fails or prompts for FTP credentials. is_readable() keeps
     * a missing icon from warning mid-page.
     */
    public static function raw( IconId $id, SetDefinition $set ): string {
        $key = (string) $id;

        if ( isset( self::$files[ $key ] ) ) {
            return self::$files[ $key ];
        }

        $path = Paths::file( $id, $set );
        $svg  = is_readable( $path )
            ? file_get_contents( $path ) // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a local file, not HTTP.
            : false;

        self::$files[ $key ] = is_string( $svg ) ? $svg : '';

        return self::$files[ $key ];
    }
}
