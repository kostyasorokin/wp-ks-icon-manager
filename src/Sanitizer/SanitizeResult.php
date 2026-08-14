<?php
/**
 * The result of sanitising one file: the markup, and what was taken out of it.
 *
 * @author  Konstantin Sorokin
 * @link    https://konstantinsorokin.com
 * @package ks-icon-manager
 */

declare( strict_types=1 );

namespace KonstantinSorokin\IconManager\Sanitizer;

defined( 'ABSPATH' ) || exit;

final readonly class SanitizeResult {

    /**
     * @param string       $svg     Rebuilt markup; empty whenever $ok is false.
     * @param list<string> $removed One translated line per thing dropped, plain text; the screen printing it escapes.
     */
    public function __construct(
        public string $svg,
        public array $removed = [],
        public bool $ok = true,
        public ?string $error = null,
    ) {
    }

    /** @param list<string> $removed */
    public static function cleaned( string $svg, array $removed = [] ): self {
        return new self( $svg, $removed );
    }

    /** Empty markup always: half-sanitised output must never reach a page. */
    public static function failed( string $error ): self {
        return new self( '', [], false, $error );
    }

    /** True when the stored file differs from what was uploaded. */
    public function changed(): bool {
        return [] !== $this->removed;
    }
}
