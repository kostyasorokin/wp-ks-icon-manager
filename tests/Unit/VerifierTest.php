<?php
/**
 * Is the downloaded file the release the code pinned?
 *
 * @author  Konstantin Sorokin
 * @link    https://konstantinsorokin.com
 * @package ks-icon-manager
 */

declare(strict_types=1);

namespace KonstantinSorokin\IconManager\Tests\Unit;

defined( 'ABSPATH' ) || exit;

use KonstantinSorokin\IconManager\Provisioner\Source;
use KonstantinSorokin\IconManager\Provisioner\Verifier;
use KonstantinSorokin\IconManager\Registry\SetRegistry;
use KonstantinSorokin\IconManager\Registry\SetSource;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass( Verifier::class )]
#[CoversClass( Source::class )]
final class VerifierTest extends TestCase {

    private const string PAYLOAD    = 'the bytes the registry served';
    private const string WRONG_HASH = '0000000000000000000000000000000000000000000000000000000000000000';
    private string $directory       = '';

    protected function setUp(): void {
        parent::setUp();

        $this->directory = sys_get_temp_dir() . '/ksIconManagerVerifier' . bin2hex( random_bytes( 6 ) );

        // phpcs:ignore WordPress.WP.AlternativeFunctions -- a temp directory of this test's own.
        mkdir( $this->directory, 0777, true );
    }

    protected function tearDown(): void {
        // phpcs:disable WordPress.WP.AlternativeFunctions -- as above.
        foreach ( (array) glob( $this->directory . '/*' ) as $file ) {
            unlink( (string) $file );
        }

        rmdir( $this->directory );
        // phpcs:enable WordPress.WP.AlternativeFunctions

        parent::tearDown();
    }

    public function testAFileThatCannotBeReadIsRefusedBeforeAnythingElse(): void {
        $result = Verifier::check( self::source( 10, self::WRONG_HASH ), $this->directory . '/never-arrived.tgz' );

        $this->assertFalse( $result->ok );
        $this->assertIsString( $result->error );
        $this->assertStringContainsString( 'could not be read', $result->error );
        $this->assertSame( 0, $result->sizeBytes );
        $this->assertSame( '', $result->sha256 );
    }

    /**
     * @return array<string, array{0: int}>
     */
    public static function wrongSizes(): array {
        return [
            'one byte short' => [ strlen( self::PAYLOAD ) - 1 ],
            'one byte long'  => [ strlen( self::PAYLOAD ) + 1 ],
            'an error page'  => [ 166699 ],
            'nothing at all' => [ 0 ],
        ];
    }

    #[DataProvider( 'wrongSizes' )]
    public function testTheSizeIsCheckedFirstAndShortCircuitsTheHash( int $pinned ): void {
        $result = Verifier::check( self::source( $pinned, self::WRONG_HASH ), $this->file( self::PAYLOAD ) );

        $this->assertFalse( $result->ok );
        $this->assertSame( strlen( self::PAYLOAD ), $result->sizeBytes );
        $this->assertSame( '', $result->sha256, 'the file was hashed after its length had already failed' );

        $this->assertIsString( $result->error );
        $this->assertStringContainsString( (string) strlen( self::PAYLOAD ), $result->error );
        $this->assertStringContainsString( (string) $pinned, $result->error );
    }

    /** Both numbers: comparing them is how a changed pin is told from a bad download. */
    public function testAHashMismatchNamesWhatArrivedAndWhatWasExpected(): void {
        $path   = $this->file( self::PAYLOAD );
        $actual = hash( 'sha256', self::PAYLOAD );

        $result = Verifier::check( self::source( strlen( self::PAYLOAD ), self::WRONG_HASH ), $path );

        $this->assertFalse( $result->ok );
        $this->assertSame( strlen( self::PAYLOAD ), $result->sizeBytes );
        $this->assertSame( $actual, $result->sha256 );

        $this->assertIsString( $result->error );
        $this->assertStringContainsString( $actual, $result->error );
        $this->assertStringContainsString( self::WRONG_HASH, $result->error );
        $this->assertStringContainsString( 'Nothing was unpacked', $result->error );
    }

    public function testAFileOfTheRightLengthAndTheWrongContentIsRefused(): void {
        $tampered = substr( self::PAYLOAD, 0, -1 ) . 'D';

        $result = Verifier::check(
            self::source( strlen( self::PAYLOAD ), hash( 'sha256', self::PAYLOAD ) ),
            $this->file( $tampered )
        );

        $this->assertFalse( $result->ok );
        $this->assertSame( hash( 'sha256', $tampered ), $result->sha256 );
    }

    public function testAMatchingDownloadPassesAndReportsWhatItMeasured(): void {
        $result = Verifier::check(
            self::source( strlen( self::PAYLOAD ), hash( 'sha256', self::PAYLOAD ) ),
            $this->file( self::PAYLOAD )
        );

        $this->assertTrue( $result->ok );
        $this->assertNull( $result->error );
        $this->assertSame( strlen( self::PAYLOAD ), $result->sizeBytes );
        $this->assertSame( hash( 'sha256', self::PAYLOAD ), $result->sha256 );
    }

    /** Upper case is not a different hash to a person, but hash_equals says it is. */
    public function testTheComparisonIsExact(): void {
        $result = Verifier::check(
            self::source( strlen( self::PAYLOAD ), strtoupper( hash( 'sha256', self::PAYLOAD ) ) ),
            $this->file( self::PAYLOAD )
        );

        $this->assertFalse( $result->ok );
    }

    /**
     * Measured from the tarballs, cross-checked against the integrity the registry
     * publishes: the triple moves together or not at all.
     *
     * @return array<string, array{0: Source, 1: string, 2: int, 3: string}>
     */
    public static function pinned(): array {
        return [
            'heroicons' => [
                Source::heroicons(),
                'https://registry.npmjs.org/heroicons/-/heroicons-2.2.0.tgz',
                166699,
                '6c3e9d04b8495c9512a91b0b08804f2c3614a8e5d7df39bbfe02b6450fb7c640',
            ],
            'bootstrap' => [
                Source::bootstrap(),
                'https://registry.npmjs.org/bootstrap-icons/-/bootstrap-icons-1.13.1.tgz',
                873384,
                '5ec2a52a7de279ac2f26d193dd5748343ec00ba613413bd5ab9202b36d06a8e2',
            ],
            'lucide'    => [
                Source::lucide(),
                'https://registry.npmjs.org/lucide-static/-/lucide-static-1.31.0.tgz',
                6413007,
                '6b9dc6c0c67ad5caf07edf52ee8982bdb429d0d81b55babea2de79383daae26f',
            ],
        ];
    }

    #[DataProvider( 'pinned' )]
    public function testTheShippedSourcesCarryTheMeasuredTriple( Source $source, string $url, int $size, string $sha256 ): void {
        $this->assertSame( $url, $source->url );
        $this->assertSame( $size, $source->sizeBytes );
        $this->assertSame( $sha256, $source->sha256 );

        $this->assertArrayHasKey( $source->slug, Source::all(), 'the source is pinned but nothing offers it for download' );
    }

    /**
     * Keyed by destination set, not by source — one archive may fill several. A Source
     * with no Library set behind it downloads an archive nothing can render, and no
     * download may unpack over custom or logo.
     */
    public function testEveryDownloadableSourceIsALibrarySetTheRegistryKnows(): void {
        $sets    = SetRegistry::all();
        $sources = Source::all();

        $this->assertNotSame( [], $sources );

        foreach ( $sources as $slug => $source ) {
            $this->assertContains( $slug, $source->sets(), 'a source is filed under a set its extract map never writes to' );
            $this->assertArrayHasKey( $slug, $sets, $slug . ' can be downloaded but is not a registered set' );
            $this->assertSame( SetSource::Library, $sets[ $slug ]->source, $slug . ' is downloadable but not a Library set' );
        }
    }

    private function file( string $bytes ): string {
        $path = $this->directory . '/download.tgz';

        // phpcs:ignore WordPress.WP.AlternativeFunctions -- a temp file of this test's own.
        file_put_contents( $path, $bytes );

        return $path;
    }

    private static function source( int $sizeBytes, string $sha256 ): Source {
        return new Source(
            slug: 'heroicons',
            version: '2.2.0',
            url: 'https://registry.npmjs.org/heroicons/-/heroicons-2.2.0.tgz',
            sizeBytes: $sizeBytes,
            sha256: $sha256,
            extract: [],
        );
    }
}
