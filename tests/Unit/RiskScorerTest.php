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

use Belvg\CspHeader\Service\RiskScorer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class RiskScorerTest extends TestCase
{
    private RiskScorer $scorer;

    protected function setUp(): void
    {
        $this->scorer = new RiskScorer();
    }

    #[DataProvider('scoreProvider')]
    public function testScore(string $directive, string $value, int $expected): void
    {
        self::assertSame($expected, $this->scorer->score($directive, $value));
    }

    public static function scoreProvider(): array
    {
        return [
            // directive weight + source modifier
            'script + unsafe-inline (critical)' => ['script-src', "'unsafe-inline'", 95],
            'script + unsafe-eval' => ['script-src', "'unsafe-eval'", 95],
            'style + unsafe-inline' => ['style-src', "'unsafe-inline'", 65],
            'script + specific https host' => ['script-src', 'cdn.example.com', 50],
            'script + data:' => ['script-src', 'data:', 75],
            'script + wildcard host' => ['script-src', '*.evil.com', 70],
            'script + insecure http host' => ['script-src', 'http://cdn.example.com', 65],
            'connect + host' => ['connect-src', 'api.example.com', 30],
            'img + host (low)' => ['img-src', 'cdn.example.com', 10],
            'font + host (low)' => ['font-src', 'fonts.example.com', 10],
            "img + 'self' (clamped to 0)" => ['img-src', "'self'", 0],
            'unknown directive falls back to default weight' => ['made-up-src', 'x.example.com', 25],
            'directive case-insensitive' => ['SCRIPT-SRC', 'cdn.example.com', 50],
            'never exceeds 100' => ['script-src', "https://*.x.com 'unsafe-inline'", 95],
        ];
    }

    #[DataProvider('levelProvider')]
    public function testLevel(int $score, string $expected): void
    {
        self::assertSame($expected, $this->scorer->level($score));
    }

    public static function levelProvider(): array
    {
        return [
            [95, RiskScorer::LEVEL_CRITICAL],
            [70, RiskScorer::LEVEL_CRITICAL],
            [69, RiskScorer::LEVEL_HIGH],
            [45, RiskScorer::LEVEL_HIGH],
            [44, RiskScorer::LEVEL_MEDIUM],
            [20, RiskScorer::LEVEL_MEDIUM],
            [19, RiskScorer::LEVEL_LOW],
            [0, RiskScorer::LEVEL_LOW],
        ];
    }

    public function testScoreIsAlwaysWithinBounds(): void
    {
        foreach (['script-src', 'img-src', 'style-src', 'weird'] as $d) {
            foreach (["'unsafe-inline'", "'self'", 'data:', '*.x.com', 'http://x.com', 'https://x.com'] as $v) {
                $score = $this->scorer->score($d, $v);
                self::assertGreaterThanOrEqual(0, $score);
                self::assertLessThanOrEqual(100, $score);
            }
        }
    }
}
