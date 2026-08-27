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

use Belvg\CspHeader\Service\UriNormalizer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class UriNormalizerTest extends TestCase
{
    private UriNormalizer $normalizer;

    protected function setUp(): void
    {
        $this->normalizer = new UriNormalizer();
    }

    #[DataProvider('normalizeProvider')]
    public function testNormalize(string $raw, string $expected): void
    {
        self::assertSame($expected, $this->normalizer->normalize($raw));
    }

    public static function normalizeProvider(): array
    {
        return [
            // keyword sources
            'inline keyword' => ['inline', "'unsafe-inline'"],
            'eval keyword' => ['eval', "'unsafe-eval'"],
            'self keyword' => ['self', "'self'"],
            'none keyword' => ['none', "'none'"],
            'wasm keyword' => ['wasm-unsafe-eval', "'wasm-unsafe-eval'"],

            // bare schemes get a trailing colon
            'bare data' => ['data', 'data:'],
            'bare blob' => ['blob', 'blob:'],
            'bare mediastream' => ['mediastream', 'mediastream:'],
            'bare filesystem' => ['filesystem', 'filesystem:'],

            // full data/blob URIs collapse to the scheme
            'full data uri' => ['data:text/javascript;base64,AAAA', 'data:'],
            'full blob uri' => ['blob:https://shop.example/uuid', 'blob:'],

            // real URLs reduce to the host
            'https host' => ['https://cdn.example.com/app.js', 'cdn.example.com'],
            'host with port' => ['https://cdn.example.com:8443/app.js', 'cdn.example.com'],
            'host with credentials' => ['http://user:pass@host.example.com/x', 'host.example.com'],
            'subdomain preserved' => ['https://a.b.c.example.com/x', 'a.b.c.example.com'],

            // no scheme -> parse_url yields no host -> raw value preserved
            'bare host no scheme' => ['evil.example.com', 'evil.example.com'],
        ];
    }
}
