<?php
/**
 * BelVG CSP Manager
 *
 * @author    Pavel Novitsky <pavel@belvg.com>
 * @copyright Since 2026 BelVG
 * @license   https://opensource.org/licenses/AFL-3.0 Academic Free License 3.0 (AFL-3.0)
 */

declare(strict_types=1);

namespace Belvg\CspHeader\Tests\Unit;

use Belvg\CspHeader\Service\CspReportParser;
use PHPUnit\Framework\TestCase;

class CspReportParserTest extends TestCase
{
    private CspReportParser $parser;

    protected function setUp(): void
    {
        $this->parser = new CspReportParser();
    }

    public function testParsesLegacyReportUriFormat(): void
    {
        $reports = $this->parser->parse([
            'csp-report' => [
                'violated-directive' => 'script-src',
                'blocked-uri' => 'https://evil.example.com/x.js',
                'document-uri' => 'https://shop.example/page',
            ],
        ]);

        self::assertSame([[
            'directive' => 'script-src',
            'blockedUri' => 'https://evil.example.com/x.js',
            'documentUri' => 'https://shop.example/page',
        ]], $reports);
    }

    public function testParsesModernReportToBatchFormat(): void
    {
        $reports = $this->parser->parse([
            [
                'type' => 'csp-violation',
                'url' => 'https://shop.example/page',
                'body' => [
                    'effectiveDirective' => 'script-src-elem',
                    'blockedURL' => 'https://evil.example.com/a.js',
                    'documentURL' => 'https://shop.example/page',
                ],
            ],
            [
                'type' => 'csp-violation',
                'body' => [
                    'effectiveDirective' => 'img-src',
                    'blockedURL' => 'https://cdn.example.com/b.png',
                    'documentURL' => 'https://shop.example/other',
                ],
            ],
        ]);

        self::assertCount(2, $reports);
        self::assertSame('script-src-elem', $reports[0]['directive']);
        self::assertSame('https://evil.example.com/a.js', $reports[0]['blockedUri']);
        self::assertSame('img-src', $reports[1]['directive']);
    }

    public function testModernFormatFallsBackToViolatedDirective(): void
    {
        $reports = $this->parser->parse([
            ['type' => 'csp-violation', 'body' => [
                'violatedDirective' => 'style-src',
                'blockedURL' => 'https://x.example/s.css',
                'documentURL' => 'https://shop.example/p',
            ]],
        ]);

        self::assertSame('style-src', $reports[0]['directive']);
    }

    public function testIgnoresNonCspReportsInBatch(): void
    {
        $reports = $this->parser->parse([
            ['type' => 'deprecation', 'body' => ['id' => 'x']],
            ['type' => 'csp-violation', 'body' => [
                'effectiveDirective' => 'script-src',
                'blockedURL' => 'https://evil.example/x.js',
                'documentURL' => 'https://shop.example/p',
            ]],
            ['type' => 'intervention', 'body' => ['id' => 'y']],
        ]);

        self::assertCount(1, $reports);
        self::assertSame('script-src', $reports[0]['directive']);
    }

    public function testReturnsEmptyForUnrecognizedPayloads(): void
    {
        self::assertSame([], $this->parser->parse([]));
        self::assertSame([], $this->parser->parse(['foo' => 'bar']));
        self::assertSame([], $this->parser->parse([['type' => 'csp-violation']])); // no body
        self::assertSame([], $this->parser->parse([['no-type' => true]]));
    }

    public function testMissingFieldsBecomeEmptyStrings(): void
    {
        $reports = $this->parser->parse(['csp-report' => []]);

        self::assertSame([[
            'directive' => '',
            'blockedUri' => '',
            'documentUri' => '',
        ]], $reports);
    }
}
