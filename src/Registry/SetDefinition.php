<?php
/**
 * One icon set: what it is called, how it is drawn, and who it belongs to.
 *
 * @author  Konstantin Sorokin
 * @link    https://konstantinsorokin.com
 * @package ks-icon-manager
 */

declare( strict_types=1 );

namespace KonstantinSorokin\IconManager\Registry;

use KonstantinSorokin\IconManager\ColorMode;
use KonstantinSorokin\IconManager\IconType;

defined( 'ABSPATH' ) || exit;

final readonly class SetDefinition {

    /**
     * @param string                   $viewBox           Fallback for a file that declares none.
     * @param list<string>             $variants
     * @param string                   $license           Shown on the manager page.
     * @param array<string, ColorMode> $variantColorModes Per-variant override of $colorMode: Heroicons outline is stroked where solid is filled.
     */
    public function __construct(
        public string $slug,
        public string $title,
        public IconType $type,
        public ColorMode $colorMode,
        public SetSource $source,
        public string $viewBox,
        public array $variants = [],
        public ?string $defaultVariant = null,
        public string $license = '',
        public string $attribution = '',
        public ?string $homepage = null,
        public ?string $version = null,
        public array $variantColorModes = [],
    ) {
    }

    public function hasVariants(): bool {
        return [] !== $this->variants;
    }

    /** The one asked for, else the default, else the first. */
    public function resolveVariant( ?string $requested ): ?string {
        if ( null !== $requested && in_array( $requested, $this->variants, true ) ) {
            return $requested;
        }

        return $this->defaultVariant ?? ( $this->variants[0] ?? null );
    }

    public function colorModeFor( ?string $variant ): ColorMode {
        $resolved = $this->resolveVariant( $variant );

        return null === $resolved
            ? $this->colorMode
            : ( $this->variantColorModes[ $resolved ] ?? $this->colorMode );
    }

    public function isWritable(): bool {
        return SetSource::Custom === $this->source;
    }

    /** `optimized/24/outline` and `optimized/24/solid` in the archive. */
    public static function heroicons(): self {
        return new self(
            slug: 'heroicons',
            title: 'Heroicons',
            type: IconType::Icon,
            colorMode: ColorMode::Stroke,
            source: SetSource::Library,
            viewBox: '0 0 24 24',
            variants: [ 'outline', 'solid' ],
            defaultVariant: 'outline',
            license: 'MIT',
            attribution: '© Tailwind Labs',
            homepage: 'https://heroicons.com',
            version: '2.2.0',
            variantColorModes: [
                'outline' => ColorMode::Stroke,
                'solid'   => ColorMode::Fill,
            ],
        );
    }

    /** No variants: -fill and -square are part of the name. */
    public static function bootstrap(): self {
        return new self(
            slug: 'bootstrap',
            title: 'Bootstrap Icons',
            type: IconType::Icon,
            colorMode: ColorMode::Fill,
            source: SetSource::Library,
            viewBox: '0 0 16 16',
            license: 'MIT',
            attribution: '© The Bootstrap Authors',
            homepage: 'https://icons.getbootstrap.com',
            version: '1.13.1',
        );
    }

    /**
     * No variants: one flat `icons/` directory. Stroke set-wide — every file carries
     * `fill="none" stroke="currentColor"`.
     */
    public static function lucide(): self {
        return new self(
            slug: 'lucide',
            title: 'Lucide',
            type: IconType::Icon,
            colorMode: ColorMode::Stroke,
            source: SetSource::Library,
            viewBox: '0 0 24 24',
            license: 'ISC',
            attribution: 'Lucide Icons and Contributors',
            homepage: 'https://lucide.dev',
            version: '1.31.0',
        );
    }

    /**
     * `svgs/solid` and `svgs/regular`. Not square: trimmed to width at height 512, so the
     * stylesheet sizes by height. Fill for both variants — `regular` is hollowed with
     * even-odd paths, not stroked. CC BY credit is the first child inside each `<svg>`,
     * where the renderer and wp_kses leave it standing.
     */
    public static function fontawesome(): self {
        return new self(
            slug: 'fontawesome',
            title: 'Font Awesome',
            type: IconType::Icon,
            colorMode: ColorMode::Fill,
            source: SetSource::Library,
            viewBox: '0 0 512 512',
            variants: [ 'solid', 'regular' ],
            defaultVariant: 'solid',
            license: 'CC BY 4.0',
            attribution: 'Font Awesome by Fonticons, Inc.',
            homepage: 'https://fontawesome.com',
            version: '7.3.1',
        );
    }

    /**
     * The company marks of the fontawesome() download, a set of their own so a site can
     * switch every trademark off in one click: installing either set installs both.
     * Icon and not Logo — monochrome `currentColor` drawings set apart legally, not
     * visually, hence the attribution.
     */
    public static function fontawesomeBrands(): self {
        return new self(
            slug: 'fontawesome-brands',
            title: 'Font Awesome Brands',
            type: IconType::Icon,
            colorMode: ColorMode::Fill,
            source: SetSource::Library,
            viewBox: '0 0 512 512',
            license: 'CC BY 4.0',
            attribution: __( 'Font Awesome by Fonticons, Inc. — the CC BY 4.0 licence covers the drawings only, and each mark remains the trademark of its owner, whose own terms govern its use.', 'ks-icon-manager' ),
            homepage: 'https://fontawesome.com',
            version: '7.3.1',
        );
    }

    public static function custom(): self {
        return new self(
            slug: 'custom',
            title: __( 'Custom icons', 'ks-icon-manager' ),
            type: IconType::Icon,
            colorMode: ColorMode::Fill,
            source: SetSource::Custom,
            viewBox: '0 0 24 24',
            license: 'Site-owned',
        );
    }

    /** The viewBox is a fallback: marks are drawn at whatever size their author chose. */
    public static function logo(): self {
        return new self(
            slug: 'logo',
            title: __( 'Logos', 'ks-icon-manager' ),
            type: IconType::Logo,
            colorMode: ColorMode::Fixed,
            source: SetSource::Custom,
            viewBox: '0 0 24 24',
            license: 'Site-owned',
            attribution: __( 'Trademarks belong to their owners.', 'ks-icon-manager' ),
        );
    }
}
