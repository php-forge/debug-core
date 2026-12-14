<?php

declare(strict_types=1);

namespace PHPForge\Debug\Tests\Panel\Request;

use DOMDocument;
use DOMXPath;
use PHPForge\Debug\Helper\CellMore;
use PHPForge\Debug\Panel\Request\RequestHeadersRenderer;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

use function str_repeat;

use const LIBXML_NOERROR;
use const LIBXML_NOWARNING;

/**
 * Unit tests for the directional Request header exchange.
 */
#[Group('panel')]
#[Group('request')]
final class RequestHeadersRendererTest extends TestCase
{
    public function testRenderBindsBothLanesToOneLiveFilter(): void
    {
        $html = RequestHeadersRenderer::render(
            ['Accept' => 'text/html'],
            ['Content-Type' => 'text/html'],
        );

        if ($html === '') {
            self::fail(
                'The header exchange must not be empty.',
            );
        }

        $document = new DOMDocument();

        self::assertTrue(
            $document->loadHTML($html, LIBXML_NOERROR | LIBXML_NOWARNING),
            'Header markup must parse.',
        );

        $xpath = new DOMXPath($document);

        $target = '//*[@data-yii-debug-filter-target="true"]';

        self::assertSame(
            1.0,
            $xpath->evaluate('count(//input[@data-yii-debug-filter="true"])'),
            'One search input must control the exchange.',
        );
        self::assertSame(
            2.0,
            $xpath->evaluate("count({$target}//section[@data-yii-debug-filter-group='true'])"),
            'Both directions must be independently filterable within the shared target.',
        );
        self::assertSame(
            1.0,
            $xpath->evaluate("count({$target}//*[@data-yii-debug-filter-empty='true' and @hidden])"),
            'The shared no-match message must start hidden.',
        );
    }

    public function testRenderBuildsOneSearchableInboundAndOutboundLedger(): void
    {
        $html = RequestHeadersRenderer::render(
            [
                'Accept' => 'text/html',
                'X-Empty' => '',
            ],
            [
                'Set-Cookie' => ['theme=dark', 'session=redacted'],
                0 => 'HTTP/1.1 200 OK',
            ],
        );

        self::assertStringContainsString(
            'yii-debug-header-exchange',
            $html,
            'Headers need one exchange shell.',
        );
        self::assertStringContainsString(
            'Header exchange',
            $html,
            'The shell must identify the HTTP subject.',
        );
        self::assertStringContainsString(
            '2</span> inbound',
            $html,
            'Inbound fields need an explicit count.',
        );
        self::assertStringContainsString(
            '2</span> outbound',
            $html,
            'Outbound fields need an explicit count.',
        );
        self::assertStringContainsString(
            'aria-label="Filter request and response headers"',
            $html,
            'One filter must search the complete exchange.',
        );
        self::assertSame(
            1,
            substr_count($html, 'data-yii-debug-filter-target="true"'),
            'Both directions must live in one filter target.',
        );
        self::assertMatchesRegularExpression(
            '~Inbound.*Request headers.*Accept.*text/html.*Outbound.*Response headers.*Set-Cookie~s',
            $html,
            'The exchange must read from inbound request to outbound response.',
        );
        self::assertStringNotContainsString(
            '&#039;text/html&#039;',
            $html,
            'Header strings must not be wrapped in PHP dump quotes.',
        );
        self::assertStringContainsString(
            'Empty value',
            $html,
            'An empty header value must remain explicit.',
        );
        self::assertStringContainsString(
            '2 values',
            $html,
            'Repeated values need an honest count.',
        );
        self::assertMatchesRegularExpression(
            '~theme=dark.*session=redacted~s',
            $html,
            'Repeated header values must remain separate and ordered.',
        );
        self::assertStringContainsString(
            'Raw response line 0',
            $html,
            'Colonless SAPI response lines must remain inspectable.',
        );
        self::assertMatchesRegularExpression(
            '~<div class="yii-debug-diagnostic-row yii-debug-header-raw-row"[^>]*>\s*<dt>\s*Raw response line 0~',
            $html,
            'Colonless lines must keep their dedicated raw-row class.',
        );
        self::assertMatchesRegularExpression(
            '~<div class="yii-debug-diagnostic-row"[^>]*>\s*<dt>\s*Accept~',
            $html,
            'Named fields must keep the plain diagnostic-row class.',
        );
        self::assertStringNotContainsString('<th', $html, 'The exchange must not regress to a generic table header.');
    }

    public function testRenderDumpsAHeaderListThatMixesStringsWithOtherScalars(): void
    {
        $html = RequestHeadersRenderer::render(['X-Mixed' => ['text/html', 7]], []);

        self::assertStringNotContainsString(
            'yii-debug-diagnostic-value-list',
            $html,
            'A list with a non-string entry must not render as repeated header lines.',
        );
        self::assertStringContainsString(
            'text/html',
            $html,
            'The dumped fallback must keep the captured entries visible.',
        );
    }

    public function testRenderEscapesMalformedAndLongDiagnosticsWithoutDroppingThem(): void
    {
        $long = str_repeat('a', CellMore::THRESHOLD + 1);

        $html = RequestHeadersRenderer::render(
            ["X-<script>-\xFF" => "<script>alert(1)</script>\xFF"],
            [
                'X-Long' => $long,
                'X-Legacy' => ['nested' => '<value>'],
            ],
        );

        self::assertStringNotContainsString(
            '<script>',
            $html,
            'Header diagnostics must never become executable.',
        );
        self::assertStringContainsString(
            '&lt;script&gt;',
            $html,
            'Escaped diagnostics must remain readable.',
        );
        self::assertStringContainsString(
            "\u{FFFD}",
            $html,
            'Malformed UTF-8 must degrade to a visible replacement.',
        );
        self::assertStringContainsString(
            'yii-debug-cell-more',
            $html,
            'Long header values must use the shared visual clamp.',
        );
        self::assertStringContainsString(
            'nested',
            $html,
            'Malformed legacy arrays must remain inspectable.',
        );
        self::assertStringContainsString(
            '&lt;value&gt;',
            $html,
            'Nested legacy values must remain escaped.',
        );
    }

    public function testRenderKeepsBothDirectionalEmptyStatesWithoutADeadFilter(): void
    {
        $html = RequestHeadersRenderer::render([], []);

        self::assertStringContainsString(
            'No request headers captured.',
            $html,
            'Inbound absence must be explicit.',
        );
        self::assertStringContainsString(
            'No response headers captured.',
            $html,
            'Outbound absence must be explicit.',
        );
        self::assertStringNotContainsString(
            'data-yii-debug-filter="true"',
            $html,
            'An empty exchange must not expose an inert search control.',
        );
    }

    public function testRenderLabelsOneRequestFieldAndAnEmptyResponse(): void
    {
        $html = RequestHeadersRenderer::render(
            ['Accept' => 'text/html'],
            [],
        );

        self::assertStringContainsString(
            '>1 field</span>',
            $html,
            'One header needs a singular count.',
        );
        self::assertStringContainsString(
            '>0 fields</span>',
            $html,
            'An empty lane needs a plural count.',
        );
        self::assertStringContainsString(
            'No response headers captured.',
            $html,
            'The absence message must identify the missing direction.',
        );
    }
}
