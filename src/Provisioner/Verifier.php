<?php
/**
 * Checking a download against the pinned release.
 *
 * @author  Konstantin Sorokin
 * @link    https://konstantinsorokin.com
 * @package ks-icon-manager
 */

declare( strict_types=1 );

namespace KonstantinSorokin\IconManager\Provisioner;

defined( 'ABSPATH' ) || exit;

/** A verdict plus what was measured: both are shown to the admin when they disagree with the Source. */
final readonly class Verifier {

    private function __construct(
        public bool $ok,
        public ?string $error = null,
        public int $sizeBytes = 0,
        public string $sha256 = '',
    ) {
    }

    /** Size first: a stat rejects a truncated or redirected download without hashing megabytes. */
    #[\NoDiscard( 'discarding the verdict is the same as not verifying at all' )]
    public static function check( Source $source, string $path ): self {
        if ( ! is_readable( $path ) ) {
            return new self( false, __( 'The downloaded file could not be read.', 'ks-icon-manager' ) );
        }

        $size = filesize( $path );

        if ( false === $size ) {
            return new self( false, __( 'The size of the downloaded file could not be determined.', 'ks-icon-manager' ) );
        }

        if ( $size !== $source->sizeBytes ) {
            return new self(
                false,
                sprintf(
                    /* translators: 1: size of the downloaded file in bytes, 2: expected size in bytes. */
                    __( 'The download is %1$d bytes where the pinned release is %2$d. Nothing was unpacked.', 'ks-icon-manager' ),
                    $size,
                    $source->sizeBytes
                ),
                $size
            );
        }

        $hash = hash_file( 'sha256', $path );

        if ( ! is_string( $hash ) ) {
            return new self( false, __( 'The downloaded file could not be hashed.', 'ks-icon-manager' ), $size );
        }

        if ( ! hash_equals( $source->sha256, $hash ) ) {
            return new self(
                false,
                sprintf(
                    /* translators: 1: SHA-256 of the downloaded file, 2: expected SHA-256. */
                    __( 'The download hashes to %1$s where the pinned release is %2$s. Nothing was unpacked.', 'ks-icon-manager' ),
                    $hash,
                    $source->sha256
                ),
                $size,
                $hash
            );
        }

        return new self( true, null, $size, $hash );
    }
}
