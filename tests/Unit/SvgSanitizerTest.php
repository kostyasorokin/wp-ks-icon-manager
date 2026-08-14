<?php
/**
 * The upload boundary: what an uploaded SVG is allowed to keep.
 *
 * @author  Konstantin Sorokin
 * @link    https://konstantinsorokin.com
 * @package ks-icon-manager
 */

declare(strict_types=1);

namespace KonstantinSorokin\IconManager\Tests\Unit;

defined( 'ABSPATH' ) || exit;

use KonstantinSorokin\IconManager\Sanitizer\AllowList;
use KonstantinSorokin\IconManager\Sanitizer\SanitizeResult;
use KonstantinSorokin\IconManager\Sanitizer\SvgSanitizer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass( SvgSanitizer::class )]
#[CoversClass( SanitizeResult::class )]
#[CoversClass( AllowList::class )]
final class SvgSanitizerTest extends TestCase {

    /** The drawing every attack fixture carries beside its payload. */
    private const string DRAWING = '<path d="M4 4h16v16H4z"/>';
    /**
     * fixture => [ tokens that must not survive, the line the report must carry ].
     *
     * @return array<string, array{0: string, 1: list<string>, 2: string}>
     */
    public static function attacks(): array {
        return [
            'script element'          => [ 'script-element.svg', [ 'script', 'alert(document.cookie)' ], '<script> element' ],
            'on* attribute'           => [ 'event-handlers.svg', [ 'onload', 'onclick', 'onmouseover', 'alert' ], 'onload attribute on <svg>' ],
            'external href on use'    => [ 'use-external-href.svg', [ 'evil.example.com', 'https:' ], 'href attribute on <use>' ],
            'data: href on use'       => [ 'use-data-href.svg', [ 'data:', 'base64' ], 'xlink:href attribute on <use>' ],
            'javascript: in a paint'  => [ 'javascript-paint-url.svg', [ 'javascript', 'alert' ], 'fill attribute on <path>' ],
            'a scheme split by space' => [ 'whitespace-scheme.svg', [ 'SCRIPT', 'alert' ], 'stroke attribute on <path>' ],
            'foreignObject'           => [ 'foreign-object.svg', [ 'foreignObject', '<div', 'smuggled' ], '<foreignObject> element' ],
            'animate'                 => [ 'animate.svg', [ 'animate', 'repeatCount' ], '<animate> element' ],
            'external image'          => [ 'external-image.svg', [ 'image', 'evil.example.com' ], '<image> element' ],
            'style element'           => [ 'style-element.svg', [ '@import', 'evil.example.com' ], '<style> element' ],
            'style attribute'         => [ 'style-element.svg', [ 'style=' ], 'style attribute on <path>' ],
        ];
    }

    /**
     * @param list<string> $forbidden
     */
    #[DataProvider( 'attacks' )]
    public function testAnAttackIsRemovedAndReported( string $fixture, array $forbidden, string $reported ): void {
        $result = self::sanitize( $fixture );

        $this->assertTrue( $result->ok, (string) $result->error );

        foreach ( $forbidden as $token ) {
            $this->assertStringNotContainsString( $token, $result->svg, $token . ' survived sanitising' );
        }

        $this->assertContains( $reported, $result->removed );
        $this->assertTrue( $result->changed(), 'the file was altered but reported as untouched' );
    }

    /**
     * Derived from attacks() so the two lists cannot drift apart.
     *
     * @return array<string, array{0: string}>
     */
    public static function attackFixtures(): array {
        return array_map( static fn( array $attack ): array => [ $attack[0] ], self::attacks() );
    }

    /** Why the sanitiser rebuilds rather than filters: the drawing is kept, the payload is not. */
    #[DataProvider( 'attackFixtures' )]
    public function testTheDrawingItselfSurvivesTheAttack( string $fixture ): void {
        $this->assertStringContainsString( self::DRAWING, self::sanitize( $fixture )->svg );
    }

    public function testADisallowedElementTakesItsChildrenWithIt(): void {
        $result = self::sanitize( 'foreign-object.svg' );

        $this->assertSame( [ '<foreignObject> element' ], $result->removed, 'the children were reported one by one' );
        $this->assertStringNotContainsString( 'onclick', $result->svg );
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function doctypes(): array {
        return [
            'entity expansion' => [ 'billion-laughs.svg' ],
            'SYSTEM entity'    => [ 'xxe-system.svg' ],
        ];
    }

    /** Refused outright rather than cleaned: the parser is never handed the declaration. */
    #[DataProvider( 'doctypes' )]
    public function testADoctypeIsRefusedBeforeAnythingIsParsed( string $fixture ): void {
        $result = self::sanitize( $fixture );

        $this->assertFalse( $result->ok );
        $this->assertSame( '', $result->svg, 'half-sanitised markup must never reach a page' );
        $this->assertSame( [], $result->removed );
        $this->assertIsString( $result->error );
        $this->assertStringContainsString( 'DOCTYPE', $result->error );
    }

    /**
     * @return array<string, array{0: string, 1: list<string>}>
     */
    public static function libraryFiles(): array {
        return [
            'heroicons outline'  => [
                'heroicons-outline.svg',
                [ 'fill="none"', 'viewBox="0 0 24 24"', 'stroke-width="1.5"', 'stroke="currentColor"', 'aria-hidden="true"', 'data-slot="icon"', 'stroke-linecap="round"' ],
            ],
            'heroicons solid'    => [
                'heroicons-solid.svg',
                [ 'viewBox="0 0 24 24"', 'fill="currentColor"', 'aria-hidden="true"', 'data-slot="icon"' ],
            ],
            'a gradient in defs' => [
                'gradient-defs.svg',
                [ '<defs>', '<linearGradient', 'id="sunrise"', 'gradientUnits="objectBoundingBox"', 'stop-color="#ff8a00"', 'stop-opacity="0.75"', '<clipPath', 'fill="url(#sunrise)"', 'clip-path="url(#rounded)"', '<title>Sunrise</title>' ],
            ],
        ];
    }

    /** @param list<string> $kept */
    #[DataProvider( 'libraryFiles' )]
    public function testALegitimateFileComesThroughUntouched( string $fixture, array $kept ): void {
        $result = self::sanitize( $fixture );

        $this->assertTrue( $result->ok );
        $this->assertSame( [], $result->removed );
        $this->assertFalse( $result->changed() );

        foreach ( $kept as $token ) {
            $this->assertStringContainsString( $token, $result->svg );
        }
    }

    /** url(#local) is how a paint reaches a <defs> entry, and is the only url() that survives. */
    public function testALocalPaintReferenceIsNotAnExternalOne(): void {
        $this->assertStringContainsString( 'fill="url(#sunrise)"', self::sanitize( 'gradient-defs.svg' )->svg );
    }

    /** SVG 2 retired the xlink namespace; keeping the prefix would oblige the root to declare it. */
    public function testALocalXlinkHrefIsFoldedIntoHref(): void {
        $result = self::sanitize( 'local-use.svg' );

        $this->assertSame( [], $result->removed );
        $this->assertStringContainsString( 'href="#tile"', $result->svg );
        $this->assertStringNotContainsString( 'xlink', $result->svg );
    }

    public function testTheRootGivesUpItsSizeAndKeepsItsGeometry(): void {
        $result = self::sanitize( 'bootstrap-icon.svg' );

        $this->assertStringNotContainsString( 'width=', $result->svg );
        $this->assertStringNotContainsString( 'height=', $result->svg );
        $this->assertStringContainsString( 'viewBox="0 0 16 16"', $result->svg );
        $this->assertStringContainsString( 'class="bi bi-alarm"', $result->svg, 'the file\'s own class is the renderer\'s problem, not the sanitiser\'s' );
    }

    /** A file carrying only a size would otherwise lose its geometry with it and lay out at 300x150. */
    public function testAViewBoxIsDerivedFromWidthAndHeightWhenThereIsNone(): void {
        $this->assertStringContainsString( 'viewBox="0 0 32 32"', self::sanitize( 'local-use.svg' )->svg );
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function acceptedNames(): array {
        return [
            'already a name'      => [ 'scales.svg', 'scales' ],
            'no extension'        => [ 'scales', 'scales' ],
            'case folded'         => [ 'Academic-Cap.SVG', 'academic-cap' ],
            'spaces bridged'      => [ 'my icon.svg', 'my-icon' ],
            'underscores bridged' => [ '_under_score_.svg', 'under-score' ],
            'a path is a name'    => [ '../../etc/passwd.svg', 'passwd' ],
            'a windows path'      => [ 'C:\\Users\\me\\Scales.svg', 'scales' ],
            'exactly the maximum' => [ str_repeat( 'a', 100 ) . '.svg', str_repeat( 'a', 100 ) ],
        ];
    }

    /** The answer becomes a path on disk; upload, restore and manager must agree on it. */
    #[DataProvider( 'acceptedNames' )]
    public function testAFileNameIsReducedToAnIconName( string $filename, string $expected ): void {
        $this->assertSame( $expected, SvgSanitizer::nameFromFilename( $filename ) );
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function refusedNames(): array {
        return [
            'empty'              => [ '' ],
            'extension only'     => [ '.svg' ],
            'nothing but dashes' => [ '---.svg' ],
            'nothing but dots'   => [ '...svg' ],
            'cyrillic'           => [ 'терези.svg' ],
            'one over the limit' => [ str_repeat( 'a', 101 ) . '.svg' ],
        ];
    }

    /** Null, not a fallback name: a silent rename is how one upload overwrites another. */
    #[DataProvider( 'refusedNames' )]
    public function testANameNothingLegalSurvivesIsRefused( string $filename ): void {
        $this->assertNull( SvgSanitizer::nameFromFilename( $filename ) );
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function malformed(): array {
        return [
            'empty file'           => [ '', 'empty' ],
            'whitespace only'      => [ "\n  \t ", 'empty' ],
            'not XML at all'       => [ 'this is not an icon', 'well-formed' ],
            'unclosed tag'         => [ '<svg xmlns="http://www.w3.org/2000/svg"><path d="M0 0"></svg>', 'well-formed' ],
            'not an svg root'      => [ '<html xmlns="http://www.w3.org/1999/xhtml"><body/></html>', '<svg>' ],
            'a lower case doctype' => [ '<!doctype svg><svg xmlns="http://www.w3.org/2000/svg"/>', 'DOCTYPE' ],

            // LIBXML_NOENT is deliberately absent: an undeclared entity is a parse error, not a substitution.
            'an undeclared entity' => [ '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><desc>&xxe;</desc></svg>', 'well-formed' ],
        ];
    }

    /** The markup is empty whatever went wrong. */
    #[DataProvider( 'malformed' )]
    public function testAFileThatIsNotAnIconIsRefusedWithAReason( string $markup, string $reason ): void {
        $result = SvgSanitizer::sanitize( $markup );

        $this->assertFalse( $result->ok );
        $this->assertSame( '', $result->svg );
        $this->assertIsString( $result->error );
        $this->assertStringContainsString( $reason, $result->error );
    }

    public function testRepeatedRemovalsAreReportedOnce(): void {
        $markup = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24">'
            . str_repeat( '<image href="https://evil.example.com/beacon.png"/>', 40 )
            . '</svg>';

        $this->assertSame( [ '<image> element' ], SvgSanitizer::sanitize( $markup )->removed );
    }

    /** A CDATA section is a DOMText: it comes across as escaped text. */
    public function testMarkupInsideTextStaysText(): void {
        $cdata = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><title><![CDATA[<script>alert(1)</script>]]></title></svg>';

        $this->assertStringContainsString(
            '<title>&lt;script&gt;alert(1)&lt;/script&gt;</title>',
            SvgSanitizer::sanitize( $cdata )->svg
        );
    }

    /** Matched on the local name, so a file namespaced by prefix is not read as a document full of unknown elements. */
    public function testAPrefixedSvgIsRecognisedAndReemittedWithout(): void {
        $prefixed = '<s:svg xmlns:s="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><s:path d="M4 4h16v16H4z"/></s:svg>';
        $result   = SvgSanitizer::sanitize( $prefixed );

        $this->assertSame( [], $result->removed );
        $this->assertStringContainsString( self::DRAWING, $result->svg );
        $this->assertStringNotContainsString( 's:', $result->svg );
    }

    /** wp_kses() lowercases both sides: viewBox listed as written would be stripped from every icon. */
    public function testTheKsesListIsLowerCasedAndCarriesTheDataWildcard(): void {
        $tags = AllowList::wpKses();

        $this->assertArrayHasKey( 'clippath', $tags );
        $this->assertArrayHasKey( 'lineargradient', $tags );
        $this->assertArrayHasKey( 'viewbox', $tags['svg'] );
        $this->assertArrayHasKey( 'data-*', $tags['svg'] );
        $this->assertArrayNotHasKey( 'script', $tags );
        $this->assertArrayNotHasKey( 'foreignobject', $tags );
    }

    public function testAnElementOutsideTheListCarriesNoAttributesAtAll(): void {
        $this->assertSame( [], AllowList::attributes( 'script' ) );
        $this->assertContains( 'd', AllowList::attributes( 'path' ) );
    }

    /**
     * The CSS tokeniser unescapes an ident before it decides it has a url(), so a scan for
     * the three literal characters can be walked straight past.
     *
     * @return array<string, array{0: string}>
     */
    public static function escapedUrls(): array {
        return [
            'escaped u'      => [ 'u\72 l(https://evil.example.com/p.svg#a)' ],
            'escaped url'    => [ '\75 rl(https://evil.example.com/p.svg#a)' ],
            'escaped middle' => [ 'ur\6c (https://evil.example.com/p.svg#a)' ],
        ];
    }

    #[DataProvider( 'escapedUrls' )]
    public function testACssEscapeCannotSmuggleAnExternalUrlPast( string $value ): void {
        $markup = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><path d="M4 4h16v16H4z" fill="' . $value . '"/></svg>';
        $result = SvgSanitizer::sanitize( $markup );

        $this->assertStringNotContainsString( 'evil.example.com', $result->svg );
        $this->assertSame( [ 'fill attribute on <path>' ], $result->removed );
    }

    /** Font Awesome's CC BY credit is a comment inside <svg>: dropping it drops the attribution. */
    public function testAcommentIsKeptSoAnEmbeddedLicenceSurvives(): void {
        $markup = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><!--! Free by @fontawesome, CC BY 4.0 -->' . self::DRAWING . '</svg>';

        $this->assertStringContainsString( '<!--! Free by @fontawesome, CC BY 4.0 -->', SvgSanitizer::sanitize( $markup )->svg );
    }

    /** Inlined into HTML, a comment ends at the first `-->`; two hyphens in a row are broken up. */
    public function testAcommentCannotCloseItselfAndContinueAsMarkup(): void {
        $markup = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><!-- --><script>alert(1)</script><!-- -->' . self::DRAWING . '</svg>';
        $svg    = SvgSanitizer::sanitize( $markup )->svg;

        $this->assertStringNotContainsString( '--><script>', $svg );
        $this->assertStringNotContainsString( '<script', $svg );
    }

    /** xlink:href is folded into href, which is what wp_kses() protocol-checks. */
    public function testTheKsesListLeavesTheXlinkSpellingOut(): void {
        $this->assertArrayHasKey( 'href', AllowList::wpKses()['use'] );
        $this->assertArrayNotHasKey( 'xlink:href', AllowList::wpKses()['use'] );
    }

    private static function sanitize( string $fixture ): SanitizeResult {
        // phpcs:ignore WordPress.WP.AlternativeFunctions -- a fixture beside the test, not HTTP.
        return SvgSanitizer::sanitize( (string) file_get_contents( dirname( __DIR__ ) . '/fixtures/svg/' . $fixture ) );
    }
}
