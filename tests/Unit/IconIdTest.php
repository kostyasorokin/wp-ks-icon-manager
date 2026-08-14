<?php
/**
 * The identifier every stored icon is written down as.
 *
 * @author  Konstantin Sorokin
 * @link    https://konstantinsorokin.com
 * @package ks-icon-manager
 */

declare(strict_types=1);

namespace KonstantinSorokin\IconManager\Tests\Unit;

defined( 'ABSPATH' ) || exit;

use KonstantinSorokin\IconManager\IconId;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass( IconId::class )]
final class IconIdTest extends TestCase {

    /**
     * @return array<string, array{0: string, 1: string, 2: string, 3: string|null}>
     */
    public static function accepted(): array {
        return [
            'library icon with a variant' => [ 'heroicons:academic-cap:outline', 'heroicons', 'academic-cap', 'outline' ],
            'the other variant'           => [ 'heroicons:academic-cap:solid', 'heroicons', 'academic-cap', 'solid' ],
            'a set with no variants'      => [ 'bootstrap:alarm-fill', 'bootstrap', 'alarm-fill', null ],
            'the site\'s own drawing'     => [ 'custom:scales', 'custom', 'scales', null ],
            'a brand mark'                => [ 'logo:telegram', 'logo', 'telegram', null ],
            'digits are names too'        => [ 'bootstrap:1-circle', 'bootstrap', '1-circle', null ],
            'digits alone'                => [ 'bootstrap:123', 'bootstrap', '123', null ],
            'several hyphens'             => [ 'bootstrap:file-earmark-arrow-up', 'bootstrap', 'file-earmark-arrow-up', null ],
        ];
    }

    #[DataProvider( 'accepted' )]
    public function testAWellFormedIdRoundTrips( string $raw, string $set, string $name, ?string $variant ): void {
        $id = IconId::parse( $raw );

        $this->assertInstanceOf( IconId::class, $id );
        $this->assertSame( $set, $id->set );
        $this->assertSame( $name, $id->name );
        $this->assertSame( $variant, $id->variant );
        $this->assertSame( $raw, (string) $id );
    }

    public function testSurroundingWhitespaceIsForgiven(): void {
        $id = IconId::parse( "  heroicons:academic-cap:outline\n" );

        $this->assertInstanceOf( IconId::class, $id );
        $this->assertSame( 'heroicons:academic-cap:outline', (string) $id );
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function refused(): array {
        return [
            'empty'                => [ '' ],
            'whitespace only'      => [ '   ' ],
            'one segment'          => [ 'heroicons' ],
            'four segments'        => [ 'heroicons:academic-cap:outline:24' ],
            'trailing colon'       => [ 'heroicons:academic-cap:' ],
            'leading colon'        => [ ':academic-cap' ],
            'upper case'           => [ 'Heroicons:academic-cap' ],
            'upper case name'      => [ 'heroicons:Academic-Cap' ],
            'underscore'           => [ 'heroicons:academic_cap' ],
            'dot'                  => [ 'heroicons:academic.cap' ],
            'slash'                => [ 'heroicons:sub/academic-cap' ],
            'parent directory'     => [ 'heroicons:..' ],
            'parent as a variant'  => [ 'heroicons:academic-cap:..' ],
            'leading hyphen'       => [ 'heroicons:-academic' ],
            'trailing hyphen'      => [ 'heroicons:academic-' ],
            'double hyphen'        => [ 'heroicons:academic--cap' ],
            'inner space'          => [ 'heroicons:academic cap' ],
            'space around a colon' => [ 'heroicons: academic-cap' ],
            'empty set'            => [ ':academic-cap:outline' ],
            'empty name'           => [ 'heroicons::outline' ],
            'inner null byte'      => [ "heroicons:academic\0cap" ],
            'cyrillic'             => [ 'heroicons:іконка' ],
            'percent escape'       => [ 'heroicons:academic%2Fcap' ],
            'backslash'            => [ 'heroicons:academic\\cap' ],

            // $ matches before a final newline, so these passed until the pattern used \z.
            // Interior only: trim() forgives whitespace around the id, which has its own test.
            'newline in the name'  => [ "heroicons:academic-cap\n:outline" ],
            'newline in the set'   => [ "heroicons\n:academic-cap" ],
        ];
    }

    /** A name that got through would be joined into a path under uploads/icons. */
    #[DataProvider( 'refused' )]
    public function testAnythingElseParsesToNull( string $raw ): void {
        $this->assertNull( IconId::parse( $raw ) );
    }

    public function testTheConstructorTakesTwoOrThreeParts(): void {
        $this->assertSame( 'custom:scales', (string) new IconId( 'custom', 'scales' ) );
        $this->assertSame( 'heroicons:academic-cap:solid', (string) new IconId( 'heroicons', 'academic-cap', 'solid' ) );
    }

    public function testWithVariantSetsOneOnACopy(): void {
        $id      = new IconId( 'heroicons', 'academic-cap' );
        $variant = $id->withVariant( 'solid' );

        $this->assertSame( 'heroicons:academic-cap:solid', (string) $variant );
        $this->assertSame( 'heroicons:academic-cap', (string) $id, 'the original was mutated' );
    }

    public function testWithVariantClearsOneAgain(): void {
        $id = new IconId( 'heroicons', 'academic-cap', 'outline' );

        $this->assertSame( 'heroicons:academic-cap', (string) $id->withVariant( null ) );
    }

    public function testAnIdCannotBeWrittenTo(): void {
        $id = new IconId( 'custom', 'scales' );

        $this->expectException( \Error::class );

        $id->name = 'hijacked';
    }

    /** A missing variant is not the empty one: only one of the two names a file on disk. */
    public function testAbsentAndEmptyVariantsAreDifferentIds(): void {
        $this->assertNotSame(
            (string) new IconId( 'heroicons', 'academic-cap' ),
            (string) new IconId( 'heroicons', 'academic-cap', '' )
        );
    }
}
