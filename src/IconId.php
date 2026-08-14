<?php
/**
 * An icon identifier: set:name:variant.
 *
 * @author  Konstantin Sorokin
 * @link    https://konstantinsorokin.com
 * @package ks-icon-manager
 */

declare( strict_types=1 );

namespace KonstantinSorokin\IconManager;

use Stringable;

defined( 'ABSPATH' ) || exit;

final readonly class IconId implements Stringable {

    /**
     * Not sanitize_key(): that rewrites what it dislikes where an id has to be rejected.
     * No dot and no slash is what keeps a stored id inside the icon root.
     *
     * \z rather than $: $ also matches before a final newline, so `foo\n` would parse and
     * then name a file the manifest advertises and the disk does not have.
     */
    private const string SEGMENT = '/^[a-z0-9]+(?:-[a-z0-9]+)*\z/';
    public function __construct(
        public string $set,
        public string $name,
        public ?string $variant = null,
    ) {
    }

    /** Null rather than an exception: a typo in a stored id must not take the page down. */
    #[\NoDiscard( 'the parsed id is the only result; discarding it parses for nothing' )]
    public static function parse( string $id ): ?self {
        $parts = explode( ':', trim( $id ) );

        foreach ( $parts as $part ) {
            if ( 1 !== preg_match( self::SEGMENT, $part ) ) {
                return null;
            }
        }

        return match ( count( $parts ) ) {
            2       => new self( $parts[0], $parts[1] ),
            3       => new self( $parts[0], $parts[1], $parts[2] ),
            default => null,
        };
    }

    public function __toString(): string {
        $id = $this->set . ':' . $this->name;

        return null === $this->variant ? $id : $id . ':' . $this->variant;
    }

    #[\NoDiscard( 'readonly: the variant lands on the returned copy, not on this one' )]
    public function withVariant( ?string $variant ): self {
        return new self( $this->set, $this->name, $variant );
    }
}
