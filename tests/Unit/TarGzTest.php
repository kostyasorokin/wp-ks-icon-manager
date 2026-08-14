<?php
/**
 * The streaming tar reader: what it extracts, what it refuses, and where it stops.
 *
 * @author  Konstantin Sorokin
 * @link    https://konstantinsorokin.com
 * @package ks-icon-manager
 */

declare(strict_types=1);

namespace KonstantinSorokin\IconManager\Tests\Unit;

defined( 'ABSPATH' ) || exit;

use KonstantinSorokin\IconManager\Provisioner\TarGz;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass( TarGz::class )]
final class TarGzTest extends TestCase {

    private const int BLOCK = 512;
    /** What bootstrap-icons needs: one prefix, everything landing in the set root. */
    private const array FLAT_MAP = [
        [
            'prefix' => 'package/icons/',
            'target' => '',
        ],
    ];

    /** What heroicons needs: two prefixes, each into a variant directory of its own. */
    private const array VARIANT_MAP = [
        [
            'prefix' => 'package/24/outline/',
            'target' => 'outline',
        ],
        [
            'prefix' => 'package/24/solid/',
            'target' => 'solid',
        ],
    ];

    private const string DRAWING = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 16 16"><path d="M4 4h8v8H4z"/></svg>';
    private string $workspace    = '';

    private string $root = '';

    protected function setUp(): void {
        parent::setUp();

        $this->workspace = sys_get_temp_dir() . '/ksIconManagerTarGz' . bin2hex( random_bytes( 6 ) );
        $this->root      = $this->workspace . '/icons';

        // phpcs:ignore WordPress.WP.AlternativeFunctions -- a temp directory of this test's own.
        mkdir( $this->workspace, 0777, true );
    }

    protected function tearDown(): void {
        self::remove( $this->workspace );

        parent::tearDown();
    }

    public function testAFileInsideTheMapIsWrittenUnderTheSetRoot(): void {
        $archive = $this->archive( [ self::entry( 'package/icons/alarm.svg', self::DRAWING ) ] );

        $result = TarGz::extract( $archive, self::FLAT_MAP, $this->root, self::basename( ... ) );

        $this->assertSame( 1, $result['files'] );
        $this->assertSame( [], $result['errors'] );
        $this->assertSame( [ 'alarm.svg' ], $this->written() );
        $this->assertSame( self::DRAWING, $this->contents( 'alarm.svg' ) );
    }

    public function testEachPrefixLandsInItsOwnTargetDirectory(): void {
        $archive = $this->archive(
            [
                self::entry( 'package/24/outline/academic-cap.svg', self::DRAWING ),
                self::entry( 'package/24/solid/academic-cap.svg', self::DRAWING ),
            ]
        );

        $result = TarGz::extract( $archive, self::VARIANT_MAP, $this->root, self::basename( ... ) );

        $this->assertSame( 2, $result['files'] );
        $this->assertSame( [ 'outline/academic-cap.svg', 'solid/academic-cap.svg' ], $this->written() );
    }

    public function testADirectoryRecordIsSkippedAndTheNextEntryStillReads(): void {
        $archive = $this->archive(
            [
                self::entry( 'package/icons/', '', '5' ),
                self::entry( 'package/icons/alarm.svg', self::DRAWING ),
            ]
        );

        $result = TarGz::extract( $archive, self::FLAT_MAP, $this->root, self::basename( ... ) );

        $this->assertSame( 1, $result['files'] );
        $this->assertSame( [ 'alarm.svg' ], $this->written() );
    }

    /** A name over the 100-byte field arrives as a GNU 'L' record whose body is the real name. */
    public function testAGnuLongNameRecordNamesTheEntryThatFollows(): void {
        $name    = 'package/icons/' . str_repeat( 'file-earmark-', 8 ) . 'arrow-up.svg';
        $archive = $this->archive(
            [
                self::entry( '././@LongLink', $name . "\0", 'L' ),
                self::entry( substr( $name, 0, 100 ), self::DRAWING ),
            ]
        );

        $this->assertGreaterThan( 100, strlen( $name ), 'the fixture is too short to need a long-name record' );

        $result = TarGz::extract( $archive, self::FLAT_MAP, $this->root, self::basename( ... ) );

        $this->assertSame( 1, $result['files'] );
        $this->assertSame( [ basename( $name ) ], $this->written() );
    }

    public function testAPaxExtendedRecordNamesTheEntryThatFollows(): void {
        $name    = 'package/icons/' . str_repeat( 'exclamation-', 9 ) . 'triangle.svg';
        $archive = $this->archive(
            [
                self::entry( 'PaxHeaders/0/triangle', self::pax( 'path', $name ), 'x' ),
                self::entry( 'package/icons/truncated-name.svg', self::DRAWING ),
            ]
        );

        $result = TarGz::extract( $archive, self::FLAT_MAP, $this->root, self::basename( ... ) );

        $this->assertSame( 1, $result['files'] );
        $this->assertSame( [ basename( $name ) ], $this->written(), 'the truncated header name won over the pax record' );
    }

    /** The real archives carry a sprite and a font nobody wants. */
    public function testAnEntryOutsideTheMapIsLeftWhereItIs(): void {
        $archive = $this->archive(
            [
                self::entry( 'package/bootstrap-icons.svg', str_repeat( 'x', 4096 ) ),
                self::entry( 'package/font/bootstrap-icons.woff2', str_repeat( 'y', 1000 ) ),
                self::entry( 'package/icons/alarm.svg', self::DRAWING ),
            ]
        );

        $result = TarGz::extract( $archive, self::FLAT_MAP, $this->root, self::basename( ... ) );

        $this->assertSame( 1, $result['files'], 'the payload of a skipped entry was not consumed cleanly' );
        $this->assertSame( [], $result['errors'] );
        $this->assertSame( [ 'alarm.svg' ], $this->written() );
    }

    /** Null from the namer is the caller saying "not this one": no file, and nothing to report. */
    public function testANamerRefusingAnEntrySkipsItWithoutAnError(): void {
        $archive = $this->archive(
            [
                self::entry( 'package/icons/notes.json', '{"a":1}' ),
                self::entry( 'package/icons/alarm.svg', self::DRAWING ),
            ]
        );

        $namer = static fn( string $entry ): ?string =>
            str_ends_with( $entry, '.svg' ) ? basename( $entry ) : null;

        $result = TarGz::extract( $archive, self::FLAT_MAP, $this->root, $namer );

        $this->assertSame( 1, $result['files'] );
        $this->assertSame( [], $result['errors'] );
        $this->assertSame( [ 'alarm.svg' ], $this->written() );
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function unsafeNames(): array {
        return [
            'empty'             => [ '' ],
            'climbing out'      => [ '../../escape.svg' ],
            'one directory up'  => [ '../escape.svg' ],
            'into a directory'  => [ 'sub/escape.svg' ],
            'a windows path'    => [ '..\\escape.svg' ],
            'the parent itself' => [ '..' ],
            'dots inside'       => [ 'alarm..svg' ],
        ];
    }

    /** The tar-slip case: an entry name is attacker data, so even the caller's namer is checked. */
    #[DataProvider( 'unsafeNames' )]
    public function testANameThatCouldLeaveTheRootIsRefused( string $unsafe ): void {
        $entry   = 'package/icons/../../escape.svg';
        $archive = $this->archive( [ self::entry( $entry, self::DRAWING ) ] );

        $result = TarGz::extract( $archive, self::FLAT_MAP, $this->root, static fn(): string => $unsafe );

        $this->assertSame( 0, $result['files'] );
        $this->assertCount( 1, $result['errors'] );
        $this->assertStringContainsString( 'unsafe file name', $result['errors'][0] );
        $this->assertStringContainsString( $entry, $result['errors'][0], 'the report has to name the entry it refused' );
        $this->assertSame( [], $this->escaped(), 'something was written outside the destination root' );
    }

    /** The destination is rebuilt from the namer's basename, so a traversal flattens rather than climbs. */
    public function testATraversalEntryLandsInsideTheRootWhenTheNamerTakesItsBasename(): void {
        $archive = $this->archive( [ self::entry( 'package/icons/../../escape.svg', self::DRAWING ) ] );

        $result = TarGz::extract( $archive, self::FLAT_MAP, $this->root, self::basename( ... ) );

        $this->assertSame( 1, $result['files'] );
        $this->assertSame( [ 'escape.svg' ], $this->written() );
        $this->assertSame( [], $this->escaped() );
    }

    public function testAnEntryNamedNothingButATraversalCannotClimbOut(): void {
        $map = [
            [
                'prefix' => '../',
                'target' => '',
            ],
        ];

        $archive = $this->archive( [ self::entry( '../../escape.svg', self::DRAWING ) ] );

        $result = TarGz::extract( $archive, $map, $this->root, static fn( string $entry ): string => $entry );

        $this->assertSame( 0, $result['files'] );
        $this->assertSame( [], $this->written() );
        $this->assertSame( [], $this->escaped() );
    }

    /** The finished files stay; the half-written one is deleted rather than left to render. */
    public function testATruncatedArchiveStopsCleanly(): void {
        $body = str_repeat( 'z', 4096 );
        $tar  = self::entry( 'package/icons/alarm.svg', self::DRAWING )
            . self::header( 'package/icons/half.svg', strlen( $body ) )
            . substr( $body, 0, 600 );

        $archive = $this->write( 'truncated.tar.gz', (string) gzencode( $tar ) );
        $result  = TarGz::extract( $archive, self::FLAT_MAP, $this->root, self::basename( ... ) );

        $this->assertSame( 1, $result['files'] );
        $this->assertCount( 1, $result['errors'] );
        $this->assertStringContainsString( 'half.svg', $result['errors'][0] );
        $this->assertSame( [ 'alarm.svg' ], $this->written(), 'the half-written file was left behind' );
    }

    /** A size field that is not octal means the reader has lost the stream. */
    public function testAHeaderThatCannotBeReadStopsTheReader(): void {
        $header = substr_replace( self::header( 'package/icons/alarm.svg', 128 ), str_pad( '12x45', 12, "\0" ), 124, 12 );
        $tar    = $header . str_repeat( "\0", self::BLOCK ) . self::entry( 'package/icons/late.svg', self::DRAWING );

        $archive = $this->write( 'damaged.tar.gz', (string) gzencode( $tar ) );
        $result  = TarGz::extract( $archive, self::FLAT_MAP, $this->root, self::basename( ... ) );

        $this->assertSame( 0, $result['files'] );
        $this->assertCount( 1, $result['errors'] );
        $this->assertStringContainsString( 'damaged', $result['errors'][0] );
        $this->assertSame( [], $this->written() );
    }

    /** A broken archive must not paste two thousand lines into an admin notice. */
    public function testTheReportStopsAtTenErrors(): void {
        $entries = [];

        for ( $i = 0; $i < 14; $i++ ) {
            $entries[] = self::entry( 'package/icons/icon-' . $i . '.svg', self::DRAWING );
        }

        $result = TarGz::extract(
            $this->archive( $entries ),
            self::FLAT_MAP,
            $this->root,
            static fn( string $entry ): string => '../' . basename( $entry )
        );

        $this->assertCount( 10, $result['errors'] );
    }

    /** An empty archive is not an error. */
    public function testAnArchiveHoldingNothingYieldsNothing(): void {
        $result = TarGz::extract( $this->archive( [] ), self::FLAT_MAP, $this->root, self::basename( ... ) );

        $this->assertSame(
            [
                'files'  => 0,
                'errors' => [],
            ],
            $result
        );
    }

    /** The extract map addresses prefixes; an empty one would otherwise match every entry there is. */
    public function testAnEmptyPrefixMatchesNothing(): void {
        $map = [
            [
                'prefix' => '',
                'target' => '',
            ],
        ];

        $archive = $this->archive( [ self::entry( 'package/icons/alarm.svg', self::DRAWING ) ] );

        $this->assertSame( 0, TarGz::extract( $archive, $map, $this->root, self::basename( ... ) )['files'] );
    }

    private static function basename( string $entry ): string {
        return basename( $entry );
    }

    /** One 512-byte ustar header; the checksum is computed rather than faked. */
    private static function header( string $name, int $size, string $type = '0' ): string {
        $header = str_pad( substr( $name, 0, 100 ), 100, "\0" )
            . "0000644\0"
            . "0000000\0"
            . "0000000\0"
            . sprintf( '%011o', $size ) . "\0"
            . sprintf( '%011o', 0 ) . "\0"
            . '        '
            . $type
            . str_repeat( "\0", 100 )
            . "ustar\0" . '00'
            . str_repeat( "\0", 32 )
            . str_repeat( "\0", 32 )
            . str_repeat( "\0", 8 )
            . str_repeat( "\0", 8 )
            . str_repeat( "\0", 155 )
            . str_repeat( "\0", 12 );

        $sum = 0;

        for ( $i = 0; $i < self::BLOCK; $i++ ) {
            $sum += ord( $header[ $i ] );
        }

        return substr_replace( $header, sprintf( '%06o', $sum ) . "\0 ", 148, 8 );
    }

    /** Header, payload, and the padding that puts the next header back on a block boundary. */
    private static function entry( string $name, string $body, string $type = '0' ): string {
        $padding = ( self::BLOCK - strlen( $body ) % self::BLOCK ) % self::BLOCK;

        return self::header( $name, strlen( $body ), $type ) . $body . str_repeat( "\0", $padding );
    }

    /** "<length> <key>=<value>\n", where <length> counts its own digits — hence the loop. */
    private static function pax( string $key, string $value ): string {
        $tail   = ' ' . $key . '=' . $value . "\n";
        $digits = 1;

        while ( strlen( (string) ( strlen( $tail ) + $digits ) ) !== $digits ) {
            ++$digits;
        }

        return ( strlen( $tail ) + $digits ) . $tail;
    }

    /**
     * @param list<string> $entries
     */
    private function archive( array $entries ): string {
        // The two zero blocks that end every tar.
        $tar = implode( '', $entries ) . str_repeat( "\0", self::BLOCK * 2 );

        return $this->write( 'archive.tar.gz', (string) gzencode( $tar ) );
    }

    private function write( string $name, string $bytes ): string {
        $path = $this->workspace . '/' . $name;

        // phpcs:ignore WordPress.WP.AlternativeFunctions -- a temp file of this test's own.
        file_put_contents( $path, $bytes );

        return $path;
    }

    /** @return list<string> Everything under the destination root, relative and sorted. */
    private function written(): array {
        $found = [];

        foreach ( self::walk( $this->root ) as $path ) {
            $found[] = substr( $path, strlen( $this->root ) + 1 );
        }

        sort( $found );

        return $found;
    }

    /** @return list<string> Anything in the workspace outside the destination root: it escaped. */
    private function escaped(): array {
        $found = [];

        foreach ( self::walk( $this->workspace ) as $path ) {
            if ( ! str_starts_with( $path, $this->root . '/' ) && ! str_ends_with( $path, '.tar.gz' ) ) {
                $found[] = $path;
            }
        }

        sort( $found );

        return $found;
    }

    private function contents( string $relative ): string {
        // phpcs:ignore WordPress.WP.AlternativeFunctions -- a temp file of this test's own.
        return (string) file_get_contents( $this->root . '/' . $relative );
    }

    /**
     * @return list<string> Absolute paths of every file below $directory.
     */
    private static function walk( string $directory ): array {
        if ( ! is_dir( $directory ) ) {
            return [];
        }

        $found = [];

        foreach ( (array) scandir( $directory ) as $entry ) {
            if ( '.' === $entry || '..' === $entry ) {
                continue;
            }

            $path = $directory . '/' . $entry;

            if ( is_dir( $path ) ) {
                $found = array_merge( $found, self::walk( $path ) );

                continue;
            }

            $found[] = $path;
        }

        return $found;
    }

    // phpcs:disable WordPress.WP.AlternativeFunctions -- a temp directory of this test's own.
    private static function remove( string $directory ): void {
        if ( ! is_dir( $directory ) ) {
            return;
        }

        foreach ( (array) scandir( $directory ) as $entry ) {
            if ( '.' === $entry || '..' === $entry ) {
                continue;
            }

            $path = $directory . '/' . $entry;

            if ( is_dir( $path ) ) {
                self::remove( $path );

                continue;
            }

            unlink( $path );
        }

        rmdir( $directory );
    }
    // phpcs:enable WordPress.WP.AlternativeFunctions
}
