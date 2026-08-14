<?php
/**
 * Every set the site knows about, and the difference between "off" and "gone".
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
use KonstantinSorokin\IconManager\Registry\SetRegistry;
use KonstantinSorokin\IconManager\Registry\SetSource;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass( SetRegistry::class )]
final class SetRegistryTest extends TestCase {

    private const array SHIPPED = [ 'heroicons', 'bootstrap', 'lucide', 'fontawesome', 'fontawesome-brands', 'custom', 'logo' ];
    protected function tearDown(): void {
        $GLOBALS['ksIconManagerTestOptions'] = [];
        $GLOBALS['ksIconManagerTestFilters'] = [];

        parent::tearDown();
    }

    public function testTheSevenShippedSetsAreKeyedBySlug(): void {
        $this->assertSame( self::SHIPPED, array_keys( SetRegistry::all() ) );

        foreach ( SetRegistry::all() as $slug => $set ) {
            $this->assertSame( $slug, $set->slug, 'a set is filed under a key that is not its own slug' );
        }
    }

    /** The manager and the provisioner branch on the source: a wrong one makes a set installable or deletable by mistake. */
    public function testTheShippedSetsSplitIntoLibrariesAndWritableOnes(): void {
        $bySource = [];

        foreach ( SetRegistry::all() as $slug => $set ) {
            $bySource[ $set->source->name ][] = $slug;
        }

        $this->assertSame( [ 'heroicons', 'bootstrap', 'lucide', 'fontawesome', 'fontawesome-brands' ], $bySource[ SetSource::Library->name ] );
        $this->assertSame( [ 'custom', 'logo' ], $bySource[ SetSource::Custom->name ] );
    }

    public function testGetAnswersBySlugAndWithNullForAStrangerOne(): void {
        $this->assertSame( 'heroicons', SetRegistry::get( 'heroicons' )?->slug );
        $this->assertSame( 'fontawesome-brands', SetRegistry::get( 'fontawesome-brands' )?->slug );
        $this->assertNull( SetRegistry::get( 'material' ) );
        $this->assertNull( SetRegistry::get( 'fontawesome-solid' ), 'a variant directory is not a set' );
        $this->assertNull( SetRegistry::get( '' ) );
    }

    public function testADisabledSetLeavesTheSearchButKeepsRendering(): void {
        $this->disable( [ 'bootstrap' ] );

        $this->assertArrayNotHasKey( 'bootstrap', SetRegistry::enabled() );
        $this->assertArrayHasKey( 'bootstrap', SetRegistry::all() );
        $this->assertFalse( SetRegistry::isEnabled( 'bootstrap' ) );
        $this->assertTrue( SetRegistry::isEnabled( 'heroicons' ) );
    }

    public function testEverySetIsOnWhenNothingWasSwitchedOff(): void {
        $this->assertSame( self::SHIPPED, array_keys( SetRegistry::enabled() ) );
    }

    public function testSeveralSetsCanBeOffAtOnce(): void {
        $this->disable( [ 'bootstrap', 'logo' ] );

        $this->assertSame( [ 'heroicons', 'lucide', 'fontawesome', 'fontawesome-brands', 'custom' ], array_keys( SetRegistry::enabled() ) );
    }

    public function testTheBrandMarksAreSwitchedOffWithoutTheRestOfFontAwesome(): void {
        $this->disable( [ 'fontawesome-brands' ] );

        $this->assertFalse( SetRegistry::isEnabled( 'fontawesome-brands' ) );
        $this->assertTrue( SetRegistry::isEnabled( 'fontawesome' ) );
        $this->assertArrayHasKey( 'fontawesome-brands', SetRegistry::all() );
        $this->assertSame( [ 'heroicons', 'bootstrap', 'lucide', 'fontawesome', 'custom', 'logo' ], array_keys( SetRegistry::enabled() ) );
    }

    /**
     * @return array<string, array{0: mixed}>
     */
    public static function junkOptions(): array {
        return [
            'a bare string'  => [ 'bootstrap' ],
            'a number'       => [ 42 ],
            'a boolean'      => [ true ],
            'null'           => [ null ],
            'an object'      => [ new \stdClass() ],
            'a nested array' => [ [ [ 'bootstrap' ] ] ],
            'slugs and junk' => [ [ 'bootstrap', 42, null, [ 'logo' ] ] ],
        ];
    }

    #[DataProvider( 'junkOptions' )]
    public function testAnOptionOfTheWrongShapeCannotSwitchASetOff( mixed $stored ): void {
        $GLOBALS['ksIconManagerTestOptions'][ SetRegistry::OPTION_DISABLED ] = $stored;

        $enabled = array_keys( SetRegistry::enabled() );
        $expect  = is_array( $stored ) && in_array( 'bootstrap', $stored, true )
            ? [ 'heroicons', 'lucide', 'fontawesome', 'fontawesome-brands', 'custom', 'logo' ]
            : self::SHIPPED;

        $this->assertSame( $expect, $enabled );
    }

    public function testDisablingASetThatDoesNotExistChangesNothing(): void {
        $this->disable( [ 'material' ] );

        $this->assertSame( self::SHIPPED, array_keys( SetRegistry::enabled() ) );
    }

    public function testTheFilterMayAddASet(): void {
        $extra = new SetDefinition(
            slug: 'flags',
            title: 'Flags',
            type: IconType::Logo,
            colorMode: ColorMode::Fixed,
            source: SetSource::Custom,
            viewBox: '0 0 16 12',
        );

        $GLOBALS['ksIconManagerTestFilters']['ksIconManagerSets'] = static function ( array $sets ) use ( $extra ): array {
            $sets['flags'] = $extra;

            return $sets;
        };

        $this->assertSame( [ ...self::SHIPPED, 'flags' ], array_keys( SetRegistry::all() ) );
        $this->assertSame( $extra, SetRegistry::get( 'flags' ) );
    }

    public function testTheFilterCannotSmuggleInSomethingThatIsNotASet(): void {
        $GLOBALS['ksIconManagerTestFilters']['ksIconManagerSets'] = static function ( array $sets ): array {
            $sets['junk']   = 'not a set';
            $sets['nulled'] = null;

            return $sets;
        };

        $this->assertSame( self::SHIPPED, array_keys( SetRegistry::all() ) );
    }

    public function testAFilterReturningSomethingElseIsIgnored(): void {
        $GLOBALS['ksIconManagerTestFilters']['ksIconManagerSets'] = static fn(): string => 'heroicons';

        $this->assertSame( self::SHIPPED, array_keys( SetRegistry::all() ) );
    }

    public function testTheFilterMayRemoveASetEntirely(): void {
        $GLOBALS['ksIconManagerTestFilters']['ksIconManagerSets'] = static function ( array $sets ): array {
            unset( $sets['logo'] );

            return $sets;
        };

        $this->assertSame( [ 'heroicons', 'bootstrap', 'lucide', 'fontawesome', 'fontawesome-brands', 'custom' ], array_keys( SetRegistry::all() ) );
        $this->assertNull( SetRegistry::get( 'logo' ) );
    }

    /**
     * @param list<string> $slugs
     */
    private function disable( array $slugs ): void {
        $GLOBALS['ksIconManagerTestOptions'][ SetRegistry::OPTION_DISABLED ] = $slugs;
    }
}
