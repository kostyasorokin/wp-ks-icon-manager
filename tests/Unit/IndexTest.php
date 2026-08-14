<?php
/**
 * The manifests: the search that reads them, and the rebuild that writes them.
 *
 * @author  Konstantin Sorokin
 * @link    https://konstantinsorokin.com
 * @package ks-icon-manager
 */

declare(strict_types=1);

/*
 * A second, nameless namespace: Index::filesystem() type-checks against WP_Filesystem_Base
 * and calls WP_Filesystem(), neither of which a namespaced file can declare globally.
 */
// phpcs:disable Universal.Namespaces.DisallowCurlyBraceSyntax, Universal.Namespaces.OneDeclarationPerFile, Universal.Namespaces.DisallowDeclarationWithoutName, Generic.Files.OneObjectStructurePerFile

namespace KonstantinSorokin\IconManager\Tests\Unit {

    defined( 'ABSPATH' ) || exit;

    use KonstantinSorokin\IconManager\IconId;
    use KonstantinSorokin\IconManager\Registry\SetRegistry;
    use KonstantinSorokin\IconManager\Storage\Index;
    use KonstantinSorokin\IconManager\Storage\Paths;
    use PHPUnit\Framework\Attributes\CoversClass;
    use PHPUnit\Framework\Attributes\DataProvider;
    use PHPUnit\Framework\TestCase;
    use ReflectionProperty;

    #[CoversClass( Index::class )]
    final class IndexTest extends TestCase {

        /** Every icon of every set that has a usable manifest, in the order search returns them. */
        private const array EVERYTHING = [
            'bootstrap:1-circle',
            'heroicons:academic-cap:outline',
            'heroicons:academic-cap:solid',
            'bootstrap:alarm',
            'bootstrap:alarm-fill',
            'heroicons:beaker:outline',
            'bootstrap:clock',
            'heroicons:clock:outline',
            'heroicons:clock:solid',
            'custom:gavel:outline',
            'custom:scales',
        ];

        private ?string $scratch = null;

        protected function setUp(): void {
            parent::setUp();

            $GLOBALS['ksIconManagerTestFilters']['ksIconManagerRoot'] = static fn(): string =>
                dirname( __DIR__ ) . '/fixtures/icons/';

            self::forgetTheFilesystem();
        }

        /** Both caches are static and live for the process, so every test empties them again. */
        protected function tearDown(): void {
            foreach ( array_keys( SetRegistry::all() ) as $slug ) {
                Index::invalidate( (string) $slug );
            }

            if ( null !== $this->scratch ) {
                self::deleteTree( $this->scratch );

                $this->scratch = null;
            }

            self::forgetTheFilesystem();

            unset( $GLOBALS['wp_filesystem'], $GLOBALS['ksIconManagerTestFilesystemConnects'] );

            $GLOBALS['ksIconManagerTestCache']   = [];
            $GLOBALS['ksIconManagerTestOptions'] = [];
            $GLOBALS['ksIconManagerTestFilters'] = [];

            parent::tearDown();
        }

        public function testAManifestIsReadOffDisk(): void {
            $manifest = Index::read( 'heroicons' );

            $this->assertSame(
                [
                    'set'       => 'heroicons',
                    'version'   => '2.2.0',
                    'generated' => 1755000000,
                    'variants'  => [ 'outline', 'solid' ],
                    'icons'     => [
                        'academic-cap' => [ 'outline', 'solid' ],
                        'beaker'       => [ 'outline' ],
                        'clock'        => [ 'outline', 'solid' ],
                    ],
                ],
                $manifest
            );
        }

        public function testAManifestIsCheckedFieldByFieldOnTheWayIn(): void {
            $manifest = Index::read( 'custom' );

            $this->assertIsArray( $manifest );
            $this->assertSame( 'custom', $manifest['set'], 'a manifest copied under another name would send every path to the wrong directory' );
            $this->assertNull( $manifest['version'] );
            $this->assertSame( 0, $manifest['generated'] );
            $this->assertSame( [ 'outline' ], $manifest['variants'] );
            $this->assertSame(
                [
                    'scales' => [],
                    'gavel'  => [ 'outline' ],
                ],
                $manifest['icons'],
                'a name with a space, a colon or a traversal in it got through'
            );
        }

        /**
         * @return array<string, array{0: string}>
         */
        public static function unusableManifests(): array {
            return [
                'no file at all' => [ 'fontawesome' ],
                'no icons key'   => [ 'logo' ],
            ];
        }

        #[DataProvider( 'unusableManifests' )]
        public function testAManifestThatIsMissingOrUnusableReadsAsNothing( string $slug ): void {
            $this->assertNull( Index::read( $slug ) );
        }

        /** The object cache is asked before the file: 2726 icons must not be a disk read per request. */
        public function testAStoredManifestIsPreferredToTheFile(): void {
            $stored = [
                'set'       => 'flags',
                'version'   => null,
                'generated' => 0,
                'variants'  => [],
                'icons'     => [ 'ua' => [] ],
            ];

            wp_cache_set( 'index:flags', $stored, 'ksIconManager' );

            $this->assertSame( $stored, Index::read( 'flags' ) );
        }

        public function testReadingAManifestFillsTheObjectCacheAndInvalidateEmptiesIt(): void {
            Index::read( 'heroicons' );

            $this->assertIsArray( wp_cache_get( 'index:heroicons', 'ksIconManager' ) );

            Index::invalidate( 'heroicons' );

            $this->assertFalse( wp_cache_get( 'index:heroicons', 'ksIconManager' ) );
        }

        /** A set that takes uploads has no manifest until a write path asks for one. */
        public function testRebuildWritesTheFirstManifestOfASetThatHasNone(): void {
            $root = $this->scratchRoot();

            self::draw( $root . 'custom/', [ 'scales', 'gavel' ] );

            $manifest = Index::rebuild( 'custom' );

            $this->assertIsArray( $manifest );
            $this->assertSame( 'custom', $manifest['set'] );
            $this->assertSame( [], $manifest['variants'] );
            $this->assertSame(
                [
                    'gavel'  => [],
                    'scales' => [],
                ],
                $manifest['icons'],
                'sorted, because the manager lists icons in the order the manifest gives them'
            );
            $this->assertFileExists( $root . '.index/custom.json' );

            // Off the file this time, not out of the caches the rebuild left behind.
            Index::invalidate( 'custom' );

            $this->assertSame( $manifest, Index::read( 'custom' ) );
        }

        /** Declared minus empty: a half-finished download must not advertise a variant whose files are not there. */
        public function testRebuildAdvertisesOnlyTheVariantsThatHaveFiles(): void {
            $root = $this->scratchRoot();

            self::draw( $root . 'heroicons/outline/', [ 'clock' ] );
            self::draw( $root . 'heroicons/solid/', [] );

            $manifest = Index::rebuild( 'heroicons' );

            $this->assertIsArray( $manifest );
            $this->assertSame( [ 'outline' ], $manifest['variants'] );
            $this->assertSame( [ 'clock' => [ 'outline' ] ], $manifest['icons'] );
        }

        /**
         * @return array<string, array{0: bool}>
         */
        public static function emptySets(): array {
            return [
                'an empty directory' => [ true ],
                'no directory yet'   => [ false ],
            ];
        }

        /** Empty is not broken: null is reserved for "nothing could be written". */
        #[DataProvider( 'emptySets' )]
        public function testRebuildWritesAnEmptyManifestForASetWithNothingInIt( bool $exists ): void {
            $root = $this->scratchRoot();

            if ( $exists ) {
                self::draw( $root . 'logo/', [] );
            }

            $manifest = Index::rebuild( 'logo' );

            $this->assertIsArray( $manifest );
            $this->assertSame( [], $manifest['icons'] );
            $this->assertSame( [], $manifest['variants'] );
            $this->assertFileExists( $root . '.index/logo.json' );
            $this->assertSame( 0, Index::sets()['logo']['icons'] );
        }

        public function testRebuildRefusesASetNobodyRegistered(): void {
            $this->scratchRoot();

            $this->assertNull( Index::rebuild( 'material' ) );
        }

        /** WP_Filesystem() can answer false with $wp_filesystem already assigned; nothing may be written then. */
        public function testRebuildWritesNothingWhenWordPressCannotConnect(): void {
            $root = $this->scratchRoot();

            self::draw( $root . 'custom/', [ 'scales' ] );

            $GLOBALS['ksIconManagerTestFilesystemConnects'] = false;

            $this->assertNull( Index::rebuild( 'custom' ) );
            $this->assertFileDoesNotExist( $root . '.index/custom.json' );
        }

        public function testAnEmptyQueryMatchesEverythingOnce(): void {
            $found = Index::search( '' );

            $this->assertSame( self::EVERYTHING, self::ids( $found ) );
            $this->assertSame( count( self::EVERYTHING ), $found['total'] );
        }

        /**
         * @return array<string, array{0: string, 1: list<string>}>
         */
        public static function queries(): array {
            return [
                'one name across two sets' => [
                    'clock',
                    [ 'bootstrap:clock', 'heroicons:clock:outline', 'heroicons:clock:solid' ],
                ],
                'an exact hit ranks first' => [
                    'alarm',
                    [ 'bootstrap:alarm', 'bootstrap:alarm-fill' ],
                ],
                'a substring still counts' => [
                    'cap',
                    [ 'heroicons:academic-cap:outline', 'heroicons:academic-cap:solid' ],
                ],
                'case is ignored'          => [
                    'ALARM-Fill',
                    [ 'bootstrap:alarm-fill' ],
                ],
                'padded'                   => [
                    '  beaker  ',
                    [ 'heroicons:beaker:outline' ],
                ],
                'nothing matches'          => [ 'zzz', [] ],
            ];
        }

        /**
         * Exact before prefix before substring, or the icon somebody meant is never offered first.
         *
         * @param list<string> $expected
         */
        #[DataProvider( 'queries' )]
        public function testSearchRanksExactThenPrefixThenSubstring( string $query, array $expected ): void {
            $found = Index::search( $query );

            $this->assertSame( $expected, self::ids( $found ) );
            $this->assertSame( count( $expected ), $found['total'] );
        }

        public function testSearchNarrowsToOneSet(): void {
            $this->assertSame(
                [
                    'heroicons:academic-cap:outline',
                    'heroicons:academic-cap:solid',
                    'heroicons:beaker:outline',
                    'heroicons:clock:outline',
                    'heroicons:clock:solid',
                ],
                self::ids( Index::search( '', 'heroicons' ) )
            );
        }

        public function testADisabledSetStaysOutOfSearchEvenWhenAskedForByName(): void {
            $GLOBALS['ksIconManagerTestOptions'][ SetRegistry::OPTION_DISABLED ] = [ 'bootstrap' ];

            $this->assertSame(
                [ 'heroicons:clock:outline', 'heroicons:clock:solid' ],
                self::ids( Index::search( 'clock' ) )
            );

            $this->assertSame(
                [
                    'items' => [],
                    'total' => 0,
                ],
                Index::search( 'clock', 'bootstrap' )
            );
        }

        /** Counted before the page is cut: the REST controller sends X-WP-Total without a second pass. */
        public function testAPageIsCutOutOfTheWholeCountedResult(): void {
            $found = Index::search( '', null, 3, 3 );

            $this->assertSame( array_slice( self::EVERYTHING, 3, 3 ), self::ids( $found ) );
            $this->assertSame( count( self::EVERYTHING ), $found['total'] );
        }

        /**
         * @return array<string, array{0: int, 1: int, 2: int}>
         */
        public static function pages(): array {
            return [
                'a crafted per_page' => [ 5000, 0, 11 ],
                'a limit of nothing' => [ 0, 0, 1 ],
                'a negative limit'   => [ -10, 0, 1 ],
                'a negative offset'  => [ 2, -10, 2 ],
                'past the last page' => [ 5, 500, 0 ],
            ];
        }

        /** A crafted per_page must not turn one request into 2726 rows of JSON. */
        #[DataProvider( 'pages' )]
        public function testTheWindowIsClampedBeforeItIsApplied( int $limit, int $offset, int $expected ): void {
            $this->assertCount( $expected, Index::search( '', null, $limit, $offset )['items'] );
        }

        /**
         * @return array<string, array{0: string, 1: bool}>
         */
        public static function existence(): array {
            return [
                'a variant it has'          => [ 'heroicons:academic-cap:solid', true ],
                'a variant it does not'     => [ 'heroicons:beaker:solid', false ],
                'no variant asked for'      => [ 'heroicons:beaker', true ],
                'a variant nobody installs' => [ 'heroicons:academic-cap:mini', true ],
                'a flat set'                => [ 'bootstrap:alarm', true ],
                'a name nobody has'         => [ 'bootstrap:nothing-here', false ],
                'a set with no manifest'    => [ 'logo:telegram', false ],
                'a set nobody registered'   => [ 'fontawesome:alarm', false ],
            ];
        }

        /** Answered through resolveVariant(), so it answers for the file Paths::file() would join. */
        #[DataProvider( 'existence' )]
        public function testExistenceIsAnsweredFromTheManifest( string $id, bool $expected ): void {
            $parsed = IconId::parse( $id );

            $this->assertInstanceOf( IconId::class, $parsed );
            $this->assertSame( $expected, Index::has( $parsed ) );
        }

        /**
         * TODO: documented, not endorsed. custom:gavel would render — Paths::file() ignores
         * the variant for a set with none — but has() says no. Only for a stale manifest.
         */
        public function testAManifestVariantOnASetWithoutVariantsReadsAsAbsent(): void {
            $this->assertFalse( Index::has( new IconId( 'custom', 'gavel' ) ) );
            $this->assertTrue( Index::has( new IconId( 'custom', 'scales' ) ) );
        }

        /** icons counts drawings, files counts files: they differ wherever a set has variants. */
        public function testTheStatusPanelCountsDrawingsAndFilesSeparately(): void {
            $status = Index::sets();

            $this->assertSame( [ 'heroicons', 'bootstrap', 'lucide', 'fontawesome', 'fontawesome-brands', 'custom', 'logo' ], array_keys( $status ) );

            $this->assertSame( 3, $status['heroicons']['icons'] );
            $this->assertSame( 5, $status['heroicons']['files'], 'academic-cap and clock are two files each' );
            $this->assertSame( '2.2.0', $status['heroicons']['version'] );
            $this->assertSame( 1755000000, $status['heroicons']['generated'] );

            $this->assertSame( 4, $status['bootstrap']['icons'] );
            $this->assertSame( 4, $status['bootstrap']['files'], 'a set without variants has one file per drawing' );
        }

        public function testASetWithNoManifestIsStillReported(): void {
            $status = Index::sets();

            $this->assertSame( 0, $status['logo']['icons'] );
            $this->assertSame( 0, $status['logo']['files'] );
            $this->assertSame( [], $status['logo']['variants'] );
            $this->assertNull( $status['logo']['version'] );
            $this->assertNull( $status['logo']['generated'] );
        }

        public function testTheStatusPanelSaysWhichSetsAreOff(): void {
            $GLOBALS['ksIconManagerTestOptions'][ SetRegistry::OPTION_DISABLED ] = [ 'bootstrap' ];

            $status = Index::sets();

            $this->assertFalse( $status['bootstrap']['enabled'] );
            $this->assertTrue( $status['heroicons']['enabled'] );
            $this->assertSame( 4, $status['bootstrap']['icons'], 'a disabled set still has its files' );
        }

        /**
         * @param array{items: list<array{id: string, set: string, name: string, variant: string|null}>, total: int} $found
         *
         * @return list<string>
         */
        private static function ids( array $found ): array {
            return array_map( static fn( array $item ): string => $item['id'], $found['items'] );
        }

        /** rebuild() writes, and the fixtures are read-only by contract. */
        private function scratchRoot(): string {
            $root = sys_get_temp_dir() . '/ksIconManagerRebuild' . uniqid() . '/';

            $this->scratch = $root;

            $GLOBALS['ksIconManagerTestFilters']['ksIconManagerRoot'] = static fn(): string => $root;

            return $root;
        }

        /**
         * @param list<string> $names
         */
        private static function draw( string $directory, array $names ): void {
            wp_mkdir_p( $directory );

            foreach ( $names as $name ) {
                // phpcs:ignore WordPress.WP.AlternativeFunctions -- a scratch directory, not a site's uploads.
                file_put_contents( $directory . $name . '.svg', '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"></svg>' );
            }
        }

        /** scandir rather than glob: the manifests live in a dot directory. */
        private static function deleteTree( string $directory ): void {
            if ( ! is_dir( $directory ) ) {
                return;
            }

            foreach ( array_diff( (array) scandir( $directory ), [ '.', '..' ] ) as $entry ) {
                $path = trailingslashit( $directory ) . $entry;

                if ( is_dir( $path ) ) {
                    self::deleteTree( $path );

                    continue;
                }

                unlink( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- a scratch directory, not a site's uploads.
            }

            // phpcs:ignore WordPress.WP.AlternativeFunctions -- likewise.
            rmdir( $directory );
        }

        /** The connection is cached for the request, in Paths; one test process is not one request. */
        private static function forgetTheFilesystem(): void {
            ( new ReflectionProperty( Paths::class, 'connected' ) )->setValue( null, null );
        }
    }
}

namespace {

    /** Without these, Index::filesystem() would require wp-admin/includes/file.php, which is not here. */
    if ( ! class_exists( 'WP_Filesystem_Base' ) ) {

        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedClassFound -- WordPress's own name is the point: Index type-checks against it.
        class WP_Filesystem_Base {

            public function is_dir( string $path ): bool {
                return is_dir( $path );
            }

            public function exists( string $path ): bool {
                return file_exists( $path );
            }

            public function mkdir( string $path ): bool {
                return wp_mkdir_p( $path );
            }

            public function put_contents( string $file, string $contents ): bool {
                // phpcs:ignore WordPress.WP.AlternativeFunctions -- this is the stand-in for the abstraction.
                return false !== file_put_contents( $file, $contents );
            }
        }
    }

    if ( ! function_exists( 'WP_Filesystem' ) ) {

        /** Assigns the global before it connects, as wp-admin/includes/file.php does: only the boolean says. */
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound -- WordPress's own function, stood in for.
        function WP_Filesystem(): bool {
            // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- likewise.
            $GLOBALS['wp_filesystem'] = new WP_Filesystem_Base();

            return (bool) ( $GLOBALS['ksIconManagerTestFilesystemConnects'] ?? true );
        }
    }
}
