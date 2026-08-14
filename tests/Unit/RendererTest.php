<?php
/**
 * Turning a stored file into the markup that goes on the page.
 *
 * @author  Konstantin Sorokin
 * @link    https://konstantinsorokin.com
 * @package ks-icon-manager
 */

declare(strict_types=1);

namespace KonstantinSorokin\IconManager\Tests\Unit;

defined( 'ABSPATH' ) || exit;

use KonstantinSorokin\IconManager\IconId;
use KonstantinSorokin\IconManager\Render\Assets;
use KonstantinSorokin\IconManager\Render\Renderer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass( Renderer::class )]
final class RendererTest extends TestCase {

    protected function setUp(): void {
        parent::setUp();

        $GLOBALS['ksIconManagerTestFilters']['ksIconManagerRoot'] = static fn(): string =>
            dirname( __DIR__ ) . '/fixtures/icons/';
    }

    protected function tearDown(): void {
        $GLOBALS['ksIconManagerTestFilters'] = [];

        parent::tearDown();
    }

    /** Bootstrap ships class="bi bi-alarm": a second class attribute is invalid, and the browser keeps the first. */
    public function testTheBaseClassesAreMergedIntoTheOneTheFileCarries(): void {
        $html = self::render( 'bootstrap:alarm' );

        $this->assertStringContainsString( 'class="bi bi-alarm ks-icon ks-icon--bootstrap"', $html );
        $this->assertSame( 1, substr_count( $html, 'class=' ), 'the root came out with two class attributes' );
    }

    public function testAFileWithNoClassOfItsOwnGetsOnlyThePluginsTwo(): void {
        $this->assertStringContainsString( 'class="ks-icon ks-icon--heroicons"', self::render( 'heroicons:academic-cap:outline' ) );
    }

    public function testTheCallersClassJoinsTheSameAttribute(): void {
        $this->assertStringContainsString(
            'class="bi bi-alarm ks-icon ks-icon--bootstrap kp-card-icon another"',
            self::render( 'bootstrap:alarm', [ 'class' => ' kp-card-icon  another ' ] )
        );
    }

    public function testACallersClassIsSanitisedAndNotRepeated(): void {
        $html = self::render( 'bootstrap:alarm', [ 'class' => '"onload=alert(1) ks-icon' ] );

        $this->assertStringContainsString( 'class="bi bi-alarm ks-icon ks-icon--bootstrap onloadalert1"', $html );
        $this->assertStringNotContainsString( 'onload=', $html );
    }

    /**
     * @return array<string, array{0: array<string, mixed>}>
     */
    public static function sizesThatAreNotSizes(): array {
        return [
            'none given'   => [ [] ],
            'zero'         => [ [ 'size' => 0 ] ],
            'negative'     => [ [ 'size' => -20 ] ],
            'not a number' => [ [ 'size' => 'large' ] ],
            'an array'     => [ [ 'size' => [ 24 ] ] ],
        ];
    }

    /**
     * Bootstrap bakes width="16" height="16" into every file: left alone they defeat the
     * stylesheet's 1em and pin every icon to 16px.
     *
     * @param array<string, mixed> $args
     */
    #[DataProvider( 'sizesThatAreNotSizes' )]
    public function testTheFilesOwnSizeIsStrippedSoTheStylesheetDecides( array $args ): void {
        $html = self::render( 'bootstrap:alarm', $args );

        $this->assertStringNotContainsString( 'width=', $html );
        $this->assertStringNotContainsString( 'height=', $html );
        $this->assertStringContainsString( 'viewBox="0 0 16 16"', $html, 'the geometry went with the size' );
    }

    /**
     * @return array<string, array{0: int|string}>
     */
    public static function sizes(): array {
        return [
            'an integer'        => [ 32 ],
            'a numeric string'  => [ '32' ],
            'a block attribute' => [ '32.4' ],
        ];
    }

    /** Block and shortcode attributes arrive as strings, so the check is numeric rather than integer. */
    #[DataProvider( 'sizes' )]
    public function testAnExplicitSizeIsWrittenBackOntoTheRoot( int|string $size ): void {
        $this->assertStringContainsString( 'width="32" height="32"', self::render( 'bootstrap:alarm', [ 'size' => $size ] ) );
    }

    /**
     * One contract across two files: CSS outranks a presentation attribute, so a plain
     * `.ks-icon { width: 1em }` would defeat every explicit size.
     */
    public function testTheStylesheetStandsAsideForAPrintedSize(): void {
        $this->assertStringNotContainsString( 'width=', self::render( 'bootstrap:alarm' ) );
        $this->assertStringContainsString( 'width="96" height="96"', self::render( 'bootstrap:alarm', [ 'size' => 96 ] ) );

        $this->assertStringContainsString(
            '.ks-icon:not(:where([width]))',
            // phpcs:ignore WordPress.WP.AlternativeFunctions -- a local file, not HTTP.
            (string) file_get_contents( KS_ICON_MANAGER_PATH . 'assets/icons.css' ),
            'the stylesheet sizes .ks-icon unconditionally again, which overrides every explicit size'
        );
    }

    public function testAStrokedVariantKeepsItsGeometryAndIsPaintedWithStroke(): void {
        $html = self::render( 'heroicons:academic-cap:outline' );

        $this->assertStringContainsString( 'stroke="currentColor"', $html );
        $this->assertStringContainsString( 'stroke-width="1.5"', $html );
        $this->assertStringContainsString( 'fill="none"', $html, 'an outline filled in is a blob' );
    }

    public function testAFilledVariantIsPaintedWithFill(): void {
        $html = self::render( 'heroicons:academic-cap:solid' );

        $this->assertStringContainsString( 'fill="currentColor"', $html );
        $this->assertStringNotContainsString( 'stroke=', $html );
    }

    public function testTheTwoVariantsOfOneIconComeOutDifferently(): void {
        $this->assertNotSame(
            self::render( 'heroicons:academic-cap:outline' ),
            self::render( 'heroicons:academic-cap:solid' )
        );
    }

    public function testAnUnknownVariantFallsBackToTheSetsDefault(): void {
        $this->assertSame(
            self::render( 'heroicons:academic-cap:outline' ),
            self::render( 'heroicons:academic-cap:mini' )
        );

        $this->assertSame(
            self::render( 'heroicons:academic-cap:outline' ),
            self::render( 'heroicons:academic-cap' )
        );
    }

    public function testALogoIsNotRepainted(): void {
        $html = self::render( 'logo:telegram' );

        $this->assertStringContainsString( 'fill="#26A5E4"', $html );
        $this->assertStringNotContainsString( 'currentColor', $html );
    }

    /** Lucide files open with a licence comment above the root; documentElement resolves past it. */
    public function testAFileThatOpensWithACommentIsStillRendered(): void {
        $html = self::render( 'lucide:alarm-clock' );

        $this->assertStringStartsWith( '<svg', $html );
        $this->assertStringNotContainsString( '<!--', $html );
        $this->assertStringContainsString( 'viewBox="0 0 24 24"', $html );
    }

    /** Lucide bakes class="lucide lucide-<name>" into the root, the same trap as Bootstrap's bi. */
    public function testLucidesOwnClassesAreMergedLikeBootstraps(): void {
        $html = self::render( 'lucide:alarm-clock' );

        $this->assertStringContainsString( 'class="lucide lucide-alarm-clock ks-icon ks-icon--lucide"', $html );
        $this->assertSame( 1, substr_count( $html, 'class=' ), 'the root came out with two class attributes' );
    }

    /** Lucide bakes width="24" height="24" into every file, as Bootstrap bakes 16. */
    public function testLucidesBakedInSizeGoesAndItsStrokeGeometryStays(): void {
        $html = self::render( 'lucide:alarm-clock' );

        $this->assertStringNotContainsString( 'width="24"', $html );
        $this->assertStringNotContainsString( 'height="24"', $html );
        $this->assertStringContainsString( 'stroke-width="2"', $html, 'the geometry went with the size' );
    }

    /** Two dozen Lucide files paint inner elements with fill="currentColor" over a stroked root. */
    public function testOnlyTheRootIsPainted(): void {
        $html = self::render( 'lucide:chart-scatter' );

        $this->assertStringContainsString( 'stroke="currentColor"', $html );
        $this->assertStringContainsString( 'fill="none"', $html, 'the root lost the fill the file set on it' );
        $this->assertSame( 2, substr_count( $html, 'fill="currentColor"' ), 'the inner fills are not what the file drew' );
        $this->assertSame( 3, substr_count( $html, 'fill=' ), 'a paint attribute reached an element that carried none' );
    }

    /** A file that declares no box would otherwise lay out at the SVG default of 300x150. */
    public function testAFileWithNoViewBoxTakesTheSetsOwn(): void {
        $this->assertStringContainsString( 'viewBox="0 0 24 24"', self::render( 'custom:no-box' ) );
    }

    /** Decoration by default: an icon beside its own label, announced twice, is noise. */
    public function testAnIconIsHiddenFromAssistiveTechnologyUnlessItIsNamed(): void {
        $html = self::render( 'bootstrap:alarm' );

        $this->assertStringContainsString( 'aria-hidden="true"', $html );
        $this->assertStringContainsString( 'focusable="false"', $html );
        $this->assertStringNotContainsString( 'role="img"', $html );
        $this->assertStringNotContainsString( 'aria-label', $html );
    }

    /** Heroicons carry aria-hidden="true": both hidden and named is hidden, so it is replaced, not joined. */
    public function testALabelReplacesTheFilesAriaHiddenRatherThanJoiningIt(): void {
        $html = self::render( 'heroicons:academic-cap:outline', [ 'label' => 'Academic cap' ] );

        $this->assertStringNotContainsString( 'aria-hidden', $html );
        $this->assertStringContainsString( 'role="img"', $html );
        $this->assertStringContainsString( 'aria-label="Academic cap"', $html );
        $this->assertStringContainsString( 'focusable="false"', $html );
    }

    /**
     * @return array<string, array{0: array<string, mixed>}>
     */
    public static function labelsThatAreNotLabels(): array {
        return [
            'whitespace' => [ [ 'label' => "  \n " ] ],
            'empty'      => [ [ 'label' => '' ] ],
            'not a text' => [ [ 'label' => 42 ] ],
        ];
    }

    /**
     * @param array<string, mixed> $args
     */
    #[DataProvider( 'labelsThatAreNotLabels' )]
    public function testAnEmptyLabelLeavesTheIconHidden( array $args ): void {
        $html = self::render( 'heroicons:academic-cap:outline', $args );

        $this->assertStringContainsString( 'aria-hidden="true"', $html );
        $this->assertStringNotContainsString( 'role="img"', $html );
    }

    /** The three attributes that decide this are settled last, so a caller's aria-* cannot reach them. */
    public function testTheAccessibilityAttributesAreNotOpenToTheCaller(): void {
        $html = self::render(
            'custom:scales',
            [
                'label'      => 'Scales',
                'attributes' => [
                    'aria-hidden' => 'false',
                    'aria-label'  => 'hijacked',
                ],
            ]
        );

        $this->assertStringNotContainsString( 'hijacked', $html );
        $this->assertStringNotContainsString( 'aria-hidden', $html );
        $this->assertStringContainsString( 'aria-label="Scales"', $html );
    }

    /** One contract with AllowList: an attribute wp_kses() has not heard of survives a direct echo but not a block. */
    public function testOnlyDataAndTheAllowedAriaAttributesReachTheRoot(): void {
        $html = self::render(
            'custom:scales',
            [
                'attributes' => [
                    'data-foo'          => 'bar',
                    'aria-describedby'  => 'note',
                    'DATA-UP'           => 'y',
                    'aria-invented-one' => 'x',
                    'aria-checked'      => 'true',
                    'onclick'           => 'alert(1)',
                    'style'             => 'color:red',
                    'data-list'         => [ 1, 2 ],
                ],
            ]
        );

        $this->assertStringContainsString( 'data-foo="bar"', $html );
        $this->assertStringContainsString( 'aria-describedby="note"', $html );
        $this->assertStringContainsString( 'data-up="y"', $html, 'attribute names are lower cased' );
        $this->assertStringNotContainsString( 'aria-invented-one', $html );
        $this->assertStringNotContainsString( 'aria-checked', $html, 'aria-checked is a widget state, not a global one' );
        $this->assertStringNotContainsString( 'onclick', $html );
        $this->assertStringNotContainsString( 'style=', $html );
        $this->assertStringNotContainsString( 'data-list', $html );
    }

    public function testATitleIsAddedAsTheFirstChildAndEscaped(): void {
        $this->assertStringContainsString(
            '<title>Ours &amp; theirs</title><path',
            self::render( 'custom:scales', [ 'title' => 'Ours & theirs' ] )
        );
    }

    /** Only the first <title> counts, so an existing one is replaced rather than joined. */
    public function testAnExistingTitleIsReplacedRatherThanJoined(): void {
        $html = self::render( 'custom:titled', [ 'title' => 'Ours' ] );

        $this->assertSame( 1, substr_count( $html, '<title>' ) );
        $this->assertStringNotContainsString( 'Written by the illustrator', $html );
    }

    public function testAFileKeepsItsOwnTitleWhenTheCallerNamesNone(): void {
        $this->assertStringContainsString( '<title>Written by the illustrator</title>', self::render( 'custom:titled' ) );
    }

    /** Serialised without an encoding declaration: non-ASCII leaves as numeric character references. */
    public function testTextOutsideAsciiLeavesAsCharacterReferences(): void {
        $this->assertStringContainsString(
            'aria-label="&#x412;&#x430;&#x433;&#x438;"',
            self::render( 'custom:scales', [ 'label' => 'Ваги' ] )
        );
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function nothingToDraw(): array {
        return [
            'a set nobody registered' => [ 'fontawesome:alarm' ],
            'no file on disk'         => [ 'bootstrap:no-such-icon' ],
            'a variant not installed' => [ 'heroicons:no-such-icon:solid' ],
            'a file that is not SVG'  => [ 'custom:not-svg' ],
        ];
    }

    /** An empty string, never a placeholder: a grey box on a live page says nothing. */
    #[DataProvider( 'nothingToDraw' )]
    public function testThereIsNoPlaceholderForAnIconThatCannotBeDrawn( string $id ): void {
        $this->assertSame( '', self::render( $id ) );
    }

    /** ksIconManagerHtml is handed ( $html, $id, $args ) — three arguments, in that order. */
    public function testTheMarkupPassesThroughItsFilter(): void {
        $GLOBALS['ksIconManagerTestFilters']['ksIconManagerHtml'] = static fn( string $html, string $id, array $args ): string =>
            $id . '|' . ( $args['class'] ?? '' ) . '|' . ( str_starts_with( $html, '<svg' ) ? 'svg' : 'empty' );

        $this->assertSame(
            'bootstrap:alarm|kp-card-icon|svg',
            self::render( 'bootstrap:alarm', [ 'class' => 'kp-card-icon' ] )
        );
    }

    /** The empty string is filtered too, so a site that does want a placeholder can put one there. */
    public function testTheFilterAlsoSeesTheIconThatCouldNotBeDrawn(): void {
        $GLOBALS['ksIconManagerTestFilters']['ksIconManagerHtml'] = static fn( string $html, string $id ): string =>
            '' === $html ? '<!-- no ' . $id . ' -->' : $html;

        $this->assertSame( '<!-- no bootstrap:no-such-icon -->', self::render( 'bootstrap:no-such-icon' ) );
    }

    public function testAFilterReturningSomethingElseIsIgnored(): void {
        $GLOBALS['ksIconManagerTestFilters']['ksIconManagerHtml'] = static fn(): array => [ 'nope' ];

        $this->assertStringStartsWith( '<svg', self::render( 'bootstrap:alarm' ) );
    }

    public function testDrawingAnIconAsksForTheStylesheet(): void {
        self::render( 'bootstrap:alarm' );

        $this->assertTrue( wp_style_is( Assets::HANDLE, 'enqueued' ) );
    }

    /**
     * The upload path sanitises before it writes, but a file can arrive another way — an
     * older release, another plugin, a redirected ksIconManagerRoot — and Icon::svg() is
     * the one consumer that does not hand its answer to wp_kses().
     */
    public function testAFileNobodySanitisedIsFilteredOnTheWayOut(): void {
        $root = sys_get_temp_dir() . '/ksIconManagerRender' . uniqid() . '/';

        wp_mkdir_p( $root . 'custom/' );

        // phpcs:ignore WordPress.WP.AlternativeFunctions -- a scratch directory, not a site's uploads.
        file_put_contents(
            $root . 'custom/hostile.svg',
            '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" onload="alert(1)">'
                . '<!-- credit --><script>alert(document.cookie)</script>'
                . '<path d="M4 4h16v16H4z" fill="u\72 l(https://evil.example.com/p.svg#a)"/>'
                . '<foreignObject><div onclick="x">hi</div></foreignObject>'
                . '</svg>'
        );

        $GLOBALS['ksIconManagerTestFilters']['ksIconManagerRoot'] = static fn(): string => $root;

        $html = self::render( 'custom:hostile' );

        unlink( $root . 'custom/hostile.svg' ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- likewise.
        rmdir( $root . 'custom' ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- likewise.
        rmdir( $root ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- likewise.

        $this->assertStringNotContainsString( 'onload', $html );
        $this->assertStringNotContainsString( '<script', $html );
        $this->assertStringNotContainsString( 'foreignObject', $html );
        $this->assertStringNotContainsString( 'evil.example.com', $html );

        // The drawing survives, and so does a comment: Font Awesome's licence lives in one.
        $this->assertStringContainsString( '<path d="M4 4h16v16H4z"/>', $html );
        $this->assertStringContainsString( '<!-- credit -->', $html );
    }

    /**
     * A CDATA section is a DOMText subclass: saveXML would re-emit <![CDATA[…]]> verbatim, and
     * in the HTML the icon is inlined into it closes at the first `>` and its contents parse as
     * markup — an XSS the upload sanitiser escapes but the render path used to pass through.
     */
    public function testCdataOnDiskIsEscapedNotPassedThrough(): void {
        $root = sys_get_temp_dir() . '/ksIconManagerCdata' . uniqid() . '/';

        wp_mkdir_p( $root . 'custom/' );

        // phpcs:ignore WordPress.WP.AlternativeFunctions -- a scratch directory, not a site's uploads.
        file_put_contents(
            $root . 'custom/cdata.svg',
            '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24">'
                . '<title><![CDATA[</title></svg><img src=x onerror=alert(1)>]]></title>'
                . '<desc><![CDATA[<script>alert(2)</script>]]></desc>'
                . '<path d="M4 4h16v16H4z"/></svg>'
        );

        $GLOBALS['ksIconManagerTestFilters']['ksIconManagerRoot'] = static fn(): string => $root;

        $html = self::render( 'custom:cdata' );

        unlink( $root . 'custom/cdata.svg' ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- likewise.
        rmdir( $root . 'custom' ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- likewise.
        rmdir( $root ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- likewise.

        $this->assertStringNotContainsString( '<![CDATA[', $html );
        $this->assertStringNotContainsString( '</title></svg>', $html );
        $this->assertStringNotContainsString( '<img', $html );
        $this->assertStringNotContainsString( '<script', $html );
        $this->assertStringContainsString( '&lt;/title&gt;', $html );
    }

    /** is_numeric() takes exponents, so an unbounded size would print a 1000000px square. */
    public function testASizeBeyondTheCapIsClamped(): void {
        $this->assertStringContainsString( 'width="512" height="512"', self::render( 'bootstrap:alarm', [ 'size' => '1e6' ] ) );
        $this->assertStringContainsString( 'width="24" height="24"', self::render( 'bootstrap:alarm', [ 'size' => 24 ] ) );
    }

    /** "0" is a legal class and what sanitize_html_class() hands back; array_filter() drops it. */
    public function testAClassOfZeroIsKept(): void {
        $this->assertStringContainsString( 'ks-icon--bootstrap 0 lead', self::render( 'bootstrap:alarm', [ 'class' => '0 lead' ] ) );
    }

    /**
     * @param array<string, mixed> $args
     */
    private static function render( string $id, array $args = [] ): string {
        $parsed = IconId::parse( $id );

        if ( null === $parsed ) {
            self::fail( $id . ' is not a well-formed icon id' );
        }

        return Renderer::render( $parsed, $args );
    }
}
