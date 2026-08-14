<?php
/**
 * Selective extraction from a .tar.gz, streamed.
 *
 * @author  Konstantin Sorokin
 * @link    https://konstantinsorokin.com
 * @package ks-icon-manager
 */

declare( strict_types=1 );

namespace KonstantinSorokin\IconManager\Provisioner;

defined( 'ABSPATH' ) || exit;

/**
 * WordPress ships no tar reader, and PharData is host-dependent and cannot extract
 * selectively; zlib is the whole dependency.
 *
 * Nothing is written under a name taken from the archive: entry names are attacker data
 * ('../../wp-config.php' is the classic tar-slip), so the destination is rebuilt from
 * the basename $namer whitelists, and a name that could still escape is refused.
 *
 * fopen/fwrite rather than WP_Filesystem, which has no streaming write: an archive of a
 * few megabytes must never become a PHP string.
 */
final class TarGz {

    private const int BLOCK = 512;
    private const int CHUNK = 65536;
    /** A broken archive must not paste two thousand lines into an admin notice. */
    private const int MAX_ERRORS = 10;
    /**
     * @param list<array{prefix: string, target: string}> $map              Archive path prefix → directory under $destinationRoot; target '' writes to the root.
     * @param callable(string): ?string                   $namer            Entry path → basename to write, or null to skip the entry.
     * @return array{files: int, errors: list<string>}
     */
    public static function extract( string $archivePath, array $map, string $destinationRoot, callable $namer ): array {
        // phpcs:disable WordPress.WP.AlternativeFunctions -- WP_Filesystem cannot stream; see the class docblock.
        $handle = gzopen( $archivePath, 'rb' );

        if ( false === $handle ) {
            return [
                'files'  => 0,
                'errors' => [ __( 'The downloaded archive could not be opened.', 'ks-icon-manager' ) ],
            ];
        }

        $root        = trailingslashit( $destinationRoot );
        $files       = 0;
        $errors      = [];
        $directories = [];
        $zeroBlocks  = 0;

        // Set by a long-name record, consumed by the entry that follows it.
        $pending = null;

        while ( true ) {
            $header = self::read( $handle, self::BLOCK );

            if ( self::BLOCK !== strlen( $header ) ) {
                break;
            }

            // The archive ends with two of these; a single one is padding.
            if ( '' === trim( $header, "\0" ) ) {
                ++$zeroBlocks;

                if ( 2 === $zeroBlocks ) {
                    break;
                }

                continue;
            }

            $zeroBlocks = 0;
            $size       = self::octal( substr( $header, 124, 12 ) );

            if ( $size < 0 ) {
                self::note( $errors, __( 'The archive is damaged: an entry header could not be read.', 'ks-icon-manager' ) );
                break;
            }

            $type = $header[156];

            // A name over 100 bytes arrives as its own record, whose body names the entry that follows.
            if ( 'L' === $type ) {
                $pending = rtrim( self::read( $handle, $size ), "\0" );
                self::skip( $handle, self::padding( $size ) );
                continue;
            }

            // An extended header describes the entry that follows it, so a header carrying
            // no path= record leaves the next entry with its own name rather than an older
            // header's. A global header ('g') describes the archive and names nothing.
            if ( 'x' === $type ) {
                $pending = self::paxPath( self::read( $handle, $size ) );
                self::skip( $handle, self::padding( $size ) );
                continue;
            }

            if ( 'g' === $type ) {
                self::skip( $handle, $size + self::padding( $size ) );
                continue;
            }

            // Directories, links and everything else: the map addresses files only. The
            // pending name goes with them — it belongs to the entry that followed its
            // record, and carrying it past a directory would rename the next real file.
            if ( '0' !== $type && "\0" !== $type ) {
                self::skip( $handle, $size + self::padding( $size ) );
                $pending = null;
                continue;
            }

            $name    = $pending ?? self::entryName( $header );
            $pending = null;
            $target  = self::target( $name, $map );

            if ( null === $target ) {
                self::skip( $handle, $size + self::padding( $size ) );
                continue;
            }

            $safe = $namer( $name );

            if ( null === $safe ) {
                self::skip( $handle, $size + self::padding( $size ) );
                continue;
            }

            if ( '' === $safe || str_contains( $safe, '/' ) || str_contains( $safe, '\\' ) || str_contains( $safe, '..' ) ) {
                self::skip( $handle, $size + self::padding( $size ) );
                self::note(
                    $errors,
                    sprintf(
                        /* translators: %s: entry name from the archive. */
                        __( '%s was refused: unsafe file name.', 'ks-icon-manager' ),
                        $name
                    )
                );

                continue;
            }

            $directory                   = $root . ( '' === $target ? '' : trailingslashit( $target ) );
            $directories[ $directory ] ??= wp_mkdir_p( $directory );

            if ( $directories[ $directory ] && self::write( $handle, $size, $directory . $safe ) ) {
                ++$files;
                continue;
            }

            // write() consumes the payload itself; an unmakeable directory leaves it here.
            if ( ! $directories[ $directory ] ) {
                self::skip( $handle, $size + self::padding( $size ) );
            }

            self::note(
                $errors,
                sprintf(
                    /* translators: %s: path of the file being written, relative to the icon set directory. */
                    __( '%s could not be written.', 'ks-icon-manager' ),
                    ( '' === $target ? '' : $target . '/' ) . $safe
                )
            );
        }

        gzclose( $handle );
        // phpcs:enable WordPress.WP.AlternativeFunctions

        return [
            'files'  => $files,
            'errors' => $errors,
        ];
    }

    /**
     * Consumes the payload and its padding whatever happens, so the stream stays aligned
     * on the next header. A half-written file is deleted.
     *
     * @param resource $handle
     */
    private static function write( $handle, int $size, string $destination ): bool {
        // phpcs:disable WordPress.WP.AlternativeFunctions -- see the class docblock.
        // fopen('wb') follows a link and truncates its target. The archive plants none, but
        // anything else with write access to uploads could have, and then this would write
        // an icon over whatever the link points at.
        $out = is_link( $destination ) ? false : fopen( $destination, 'wb' );

        if ( false === $out ) {
            self::skip( $handle, $size + self::padding( $size ) );

            return false;
        }

        $left = $size;
        $ok   = true;

        while ( $left > 0 ) {
            $chunk = self::read( $handle, min( self::CHUNK, $left ) );

            if ( '' === $chunk ) {
                $ok = false;
                break;
            }

            $left -= strlen( $chunk );

            // Reading continues after a failed write: bailing out mid-payload would leave
            // the next header half a file away.
            if ( $ok && strlen( $chunk ) !== fwrite( $out, $chunk ) ) {
                $ok = false;
            }
        }

        fclose( $out );
        // phpcs:enable WordPress.WP.AlternativeFunctions

        self::skip( $handle, self::padding( $size ) );

        if ( ! $ok ) {
            wp_delete_file( $destination );
        }

        return $ok;
    }

    /**
     * gzread may return less than was asked for while the stream continues; only an empty
     * read is the end.
     *
     * @param resource $handle
     */
    private static function read( $handle, int $length ): string {
        $buffer = '';

        while ( strlen( $buffer ) < $length ) {
            // phpcs:ignore WordPress.WP.AlternativeFunctions -- see the class docblock.
            $chunk = gzread( $handle, $length - strlen( $buffer ) );

            if ( ! is_string( $chunk ) || '' === $chunk ) {
                break;
            }

            $buffer .= $chunk;
        }

        return $buffer;
    }

    /**
     * Discard bytes. Read rather than gzseek(): seeking decompresses anyway, and reading
     * leaves a truncated archive detectable at the next header.
     *
     * @param resource $handle
     */
    private static function skip( $handle, int $length ): void {
        while ( $length > 0 ) {
            $chunk = self::read( $handle, min( self::CHUNK, $length ) );

            if ( '' === $chunk ) {
                return;
            }

            $length -= strlen( $chunk );
        }
    }

    private static function padding( int $size ): int {
        return ( self::BLOCK - $size % self::BLOCK ) % self::BLOCK;
    }

    /** -1 for a non-octal field: the reader has lost the stream and must stop. GNU base-256 sizes are not read — no icon approaches 8 GB. */
    private static function octal( string $field ): int {
        $digits = trim( $field, " \0" );

        return 1 === preg_match( '/^[0-7]+$/', $digits ) ? (int) octdec( $digits ) : -1;
    }

    private static function entryName( string $header ): string {
        $name = rtrim( substr( $header, 0, 100 ), "\0" );

        // The prefix field is POSIX ustar only: GNU writes the magic "ustar  \0" and
        // reuses those bytes for timestamps, which would graft binary onto the name.
        if ( "ustar\0" !== substr( $header, 257, 6 ) ) {
            return $name;
        }

        $prefix = rtrim( substr( $header, 345, 155 ), "\0" );

        return '' === $prefix ? $name : $prefix . '/' . $name;
    }

    /** pax records read "<length> <key>=<value>\n", <length> counting itself. Walked by length, not split on newlines: a value may contain one. */
    private static function paxPath( string $body ): ?string {
        $offset = 0;
        $length = strlen( $body );

        while ( $offset < $length ) {
            $space = strpos( $body, ' ', $offset );

            if ( false === $space ) {
                return null;
            }

            $record = (int) substr( $body, $offset, $space - $offset );

            if ( $record <= 0 || $offset + $record > $length ) {
                return null;
            }

            $pair = substr( $body, $space + 1, $offset + $record - $space - 2 );

            if ( str_starts_with( $pair, 'path=' ) ) {
                return substr( $pair, 5 );
            }

            $offset += $record;
        }

        return null;
    }

    /**
     * The directory this entry belongs in, or null when the map does not want it.
     *
     * @param list<array{prefix: string, target: string}> $map
     */
    private static function target( string $name, array $map ): ?string {
        foreach ( $map as $entry ) {
            if ( '' !== $entry['prefix'] && str_starts_with( $name, $entry['prefix'] ) ) {
                return $entry['target'];
            }
        }

        return null;
    }

    /**
     * @param list<string> $errors
     */
    private static function note( array &$errors, string $message ): void {
        if ( count( $errors ) < self::MAX_ERRORS ) {
            $errors[] = $message;
        }
    }
}
