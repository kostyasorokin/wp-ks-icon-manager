<?php
/**
 * What one set declares about itself.
 *
 * @author  Konstantin Sorokin
 * @link    https://konstantinsorokin.com
 * @package ks-icon-manager
 */

declare(strict_types=1);

namespace KonstantinSorokin\IconManager\Tests\Unit;

defined( 'ABSPATH' ) || exit;

use KonstantinSorokin\IconManager\ColorMode;
use KonstantinSorokin\IconManager\IconType;
use KonstantinSorokin\IconManager\Registry\SetDefinition;
use KonstantinSorokin\IconManager\Registry\SetSource;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass( SetDefinition::class )]
#[CoversClass( SetSource::class )]
#[CoversClass( ColorMode::class )]
#[CoversClass( IconType::class )]
final class SetDefinitionTest extends TestCase {

    /**
     * @return array<string, array{0: string|null, 1: string|null}>
     */
    public static function variants(): array {
        return [
            'the one asked for'     => [ 'solid', 'solid' ],
            'the default asked for' => [ 'outline', 'outline' ],
            'nothing asked for'     => [ null, 'outline' ],
            'an unknown variant'    => [ 'mini', 'outline' ],
            'the empty string'      => [ '', 'outline' ],
            'a variant of a case'   => [ 'Solid', 'outline' ],
        ];
    }

    /** A stored id may name a variant that no longer exists; the default keeps the icon on the page. */
    #[DataProvider( 'variants' )]
    public function testAVariantResolvesToOneThatExistsOrToTheDefault( ?string $requested, ?string $expected ): void {
        $this->assertSame( $expected, SetDefinition::heroicons()->resolveVariant( $requested ) );
    }

    public function testASetWithoutVariantsResolvesToNothingAtAll(): void {
        $bootstrap = SetDefinition::bootstrap();

        $this->assertFalse( $bootstrap->hasVariants() );
        $this->assertNull( $bootstrap->resolveVariant( null ) );
        $this->assertNull( $bootstrap->resolveVariant( 'solid' ) );
    }

    public function testHeroiconsDeclaresItsVariants(): void {
        $heroicons = SetDefinition::heroicons();

        $this->assertTrue( $heroicons->hasVariants() );
        $this->assertSame( [ 'outline', 'solid' ], $heroicons->variants );
        $this->assertSame( 'outline', $heroicons->defaultVariant );
    }

    public function testTheFirstVariantStandsInForAnUndeclaredDefault(): void {
        $set = new SetDefinition(
            slug: 'flags',
            title: 'Flags',
            type: IconType::Logo,
            colorMode: ColorMode::Fixed,
            source: SetSource::Custom,
            viewBox: '0 0 16 12',
            variants: [ 'rectangular', 'round' ],
        );

        $this->assertSame( 'rectangular', $set->resolveVariant( null ) );
        $this->assertSame( 'round', $set->resolveVariant( 'round' ) );
    }

    /**
     * @return array<string, array{0: string|null, 1: ColorMode}>
     */
    public static function heroiconsColors(): array {
        return [
            'outline is stroked' => [ 'outline', ColorMode::Stroke ],
            'solid is filled'    => [ 'solid', ColorMode::Fill ],
            'the default one'    => [ null, ColorMode::Stroke ],
            'an unknown variant' => [ 'mini', ColorMode::Stroke ],
        ];
    }

    #[DataProvider( 'heroiconsColors' )]
    public function testTheColourModeIsDecidedPerVariant( ?string $variant, ColorMode $expected ): void {
        $this->assertSame( $expected, SetDefinition::heroicons()->colorModeFor( $variant ) );
    }

    public function testASetWithoutAVariantTableAnswersWithItsOwnMode(): void {
        $this->assertSame( ColorMode::Fill, SetDefinition::bootstrap()->colorModeFor( null ) );
        $this->assertSame( ColorMode::Fill, SetDefinition::bootstrap()->colorModeFor( 'solid' ) );
        $this->assertSame( ColorMode::Fill, SetDefinition::custom()->colorModeFor( null ) );
        $this->assertSame( ColorMode::Fixed, SetDefinition::logo()->colorModeFor( null ) );
    }

    /**
     * @return array<string, array{0: SetDefinition, 1: bool}>
     */
    public static function sources(): array {
        return [
            'heroicons is downloaded' => [ SetDefinition::heroicons(), false ],
            'bootstrap is downloaded' => [ SetDefinition::bootstrap(), false ],
            'lucide is downloaded'    => [ SetDefinition::lucide(), false ],
            'font awesome likewise'   => [ SetDefinition::fontawesome(), false ],
            'and its brand marks'     => [ SetDefinition::fontawesomeBrands(), false ],
            'custom is the site\'s'   => [ SetDefinition::custom(), true ],
            'logo is the site\'s'     => [ SetDefinition::logo(), true ],
        ];
    }

    #[DataProvider( 'sources' )]
    public function testOnlyASetTheSiteOwnsIsWritable( SetDefinition $set, bool $writable ): void {
        $this->assertSame( $writable, $set->isWritable() );
        $this->assertSame( $writable, SetSource::Custom === $set->source );
    }

    public function testALogoIsPaintedWithNeitherStrokeNorFill(): void {
        $logo = SetDefinition::logo();

        $this->assertSame( IconType::Logo, $logo->type );
        $this->assertNull( $logo->colorModeFor( null )->paintsWith() );
    }

    public function testAnIconIsPaintedWithTheOneAttributeItsModeNames(): void {
        $this->assertSame( 'stroke', ColorMode::Stroke->paintsWith() );
        $this->assertSame( 'fill', ColorMode::Fill->paintsWith() );
    }

    /** Measured from the libraries: a wrong viewBox scales every icon of the set. */
    public function testTheShippedSetsCarryTheirOwnGeometryAndProvenance(): void {
        $this->assertSame( '0 0 24 24', SetDefinition::heroicons()->viewBox );
        $this->assertSame( '0 0 16 16', SetDefinition::bootstrap()->viewBox );
        $this->assertSame( '0 0 24 24', SetDefinition::lucide()->viewBox );
        $this->assertSame( '2.2.0', SetDefinition::heroicons()->version );
        $this->assertSame( '1.13.1', SetDefinition::bootstrap()->version );
        $this->assertSame( '1.31.0', SetDefinition::lucide()->version );
        $this->assertSame( 'MIT', SetDefinition::heroicons()->license );
        $this->assertSame( 'MIT', SetDefinition::bootstrap()->license );
    }

    public function testFontAwesomeIsFilledInBothVariantsAndDefaultsToSolid(): void {
        $set = SetDefinition::fontawesome();

        $this->assertSame( '0 0 512 512', $set->viewBox );
        $this->assertSame( [ 'solid', 'regular' ], $set->variants );
        $this->assertSame( 'solid', $set->defaultVariant );
        $this->assertTrue( $set->hasVariants() );

        $this->assertSame( 'solid', $set->resolveVariant( null ) );
        $this->assertSame( 'solid', $set->resolveVariant( 'solid' ) );
        $this->assertSame( 'regular', $set->resolveVariant( 'regular' ) );
        $this->assertSame( 'solid', $set->resolveVariant( 'brands' ), 'brands is a set of its own, not a variant of this one' );
        $this->assertSame( 'solid', $set->resolveVariant( 'light' ) );

        $this->assertSame( ColorMode::Fill, $set->colorModeFor( null ) );
        $this->assertSame( ColorMode::Fill, $set->colorModeFor( 'solid' ) );
        $this->assertSame( ColorMode::Fill, $set->colorModeFor( 'regular' ) );
        $this->assertSame( [], $set->variantColorModes );

        $this->assertSame( IconType::Icon, $set->type );
        $this->assertSame( SetSource::Library, $set->source );
        $this->assertSame( '7.3.1', $set->version );
        $this->assertSame( 'https://fontawesome.com', $set->homepage );
    }

    public function testBothFontAwesomeSetsAreCcByAndSayWhoDrewThem(): void {
        foreach ( [ SetDefinition::fontawesome(), SetDefinition::fontawesomeBrands() ] as $set ) {
            $this->assertSame( 'CC BY 4.0', $set->license );
            $this->assertNotSame( 'MIT', $set->license );
            $this->assertStringContainsString( 'Fonticons', $set->attribution );
            $this->assertSame( '7.3.1', $set->version );
            $this->assertSame( '0 0 512 512', $set->viewBox );
        }
    }

    public function testTheBrandMarksAreFlatIconsWhoseAttributionNamesTheTrademarks(): void {
        $brands = SetDefinition::fontawesomeBrands();

        $this->assertSame( [], $brands->variants );
        $this->assertFalse( $brands->hasVariants() );
        $this->assertNull( $brands->resolveVariant( null ) );
        $this->assertNull( $brands->resolveVariant( 'brands' ) );
        $this->assertNull( $brands->resolveVariant( 'solid' ) );

        $this->assertSame( ColorMode::Fill, $brands->colorModeFor( null ) );
        $this->assertSame( ColorMode::Fill, $brands->colorModeFor( 'brands' ) );

        $this->assertSame( IconType::Icon, $brands->type );
        $this->assertNotSame( IconType::Logo, $brands->type );
        $this->assertSame( 'fill', $brands->colorModeFor( null )->paintsWith() );

        $this->assertStringContainsString( 'trademark', $brands->attribution );
    }

    public function testLucideIsStrokedIscAndCarriesNoVariants(): void {
        $lucide = SetDefinition::lucide();

        $this->assertSame( ColorMode::Stroke, $lucide->colorMode );
        $this->assertSame( ColorMode::Stroke, $lucide->colorModeFor( null ) );
        $this->assertSame( ColorMode::Stroke, $lucide->colorModeFor( 'outline' ) );
        $this->assertSame( 'ISC', $lucide->license );
        $this->assertNotSame( 'MIT', $lucide->license );
        $this->assertSame( [], $lucide->variants );
        $this->assertFalse( $lucide->hasVariants() );
        $this->assertNull( $lucide->resolveVariant( 'outline' ) );
        $this->assertSame( IconType::Icon, $lucide->type );
        $this->assertSame( SetSource::Library, $lucide->source );
        $this->assertSame( 'https://lucide.dev', $lucide->homepage );
    }

    /** Matched without a default arm elsewhere: a new case must be noticed here, not at runtime. */
    public function testEveryModeAndTypeIsAccountedFor(): void {
        $this->assertCount( 3, ColorMode::cases() );
        $this->assertCount( 2, IconType::cases() );
        $this->assertCount( 2, SetSource::cases() );
    }
}
