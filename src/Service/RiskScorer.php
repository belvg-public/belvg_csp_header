<?php
/**
 * BelVG CSP Manager
 *
 * @author    Pavel Novitsky <pavel@belvg.com>
 * @copyright Since 2026 BelVG
 * @license   https://opensource.org/licenses/AFL-3.0 Academic Free License 3.0 (AFL-3.0)
 */

declare(strict_types=1);

namespace Belvg\CspHeader\Service;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * Scores how dangerous it would be to whitelist a given (directive, source).
 * This is deliberately about the *cost of approving*, not how often it was seen:
 * it exists to make each manual approval a considered decision, flagging sources
 * that meaningfully weaken the policy (script execution, unsafe-* keywords,
 * wildcards, data:/blob:, insecure origins).
 *
 * Score is 0–100; higher means more dangerous to whitelist.
 */
class RiskScorer
{
    public const LEVEL_LOW = 'low';
    public const LEVEL_MEDIUM = 'medium';
    public const LEVEL_HIGH = 'high';
    public const LEVEL_CRITICAL = 'critical';

    /**
     * Base weight per directive — how much power a source gains by being allowed here.
     */
    private const DIRECTIVE_WEIGHTS = [
        'script-src' => 50,
        'script-src-elem' => 50,
        'script-src-attr' => 50,
        'worker-src' => 50,
        'object-src' => 45,
        'base-uri' => 45,
        'default-src' => 40,
        'frame-src' => 35,
        'child-src' => 35,
        'form-action' => 35,
        'connect-src' => 30,
        'manifest-src' => 20,
        'style-src' => 20,
        'style-src-elem' => 20,
        'style-src-attr' => 20,
        'prefetch-src' => 15,
        'media-src' => 15,
        'font-src' => 10,
        'img-src' => 10,
    ];

    private const DIRECTIVE_DEFAULT_WEIGHT = 25;

    public function score(string $directive, string $value): int
    {
        $score = self::DIRECTIVE_WEIGHTS[strtolower(trim($directive))] ?? self::DIRECTIVE_DEFAULT_WEIGHT;
        $score += $this->sourceModifier($value);

        return (int) max(0, min(100, $score));
    }

    public function level(int $score): string
    {
        if ($score >= 70) {
            return self::LEVEL_CRITICAL;
        }
        if ($score >= 45) {
            return self::LEVEL_HIGH;
        }
        if ($score >= 20) {
            return self::LEVEL_MEDIUM;
        }

        return self::LEVEL_LOW;
    }

    private function sourceModifier(string $value): int
    {
        $v = strtolower(trim($value));

        // Keywords that broadly defeat the point of a policy.
        if (strpos($v, "'unsafe-inline'") !== false || strpos($v, "'unsafe-eval'") !== false) {
            return 45;
        }
        if (strpos($v, "'wasm-unsafe-eval'") !== false) {
            return 20;
        }

        // data:/blob: sources are a classic injection vector.
        if ($v === 'data:' || $v === 'blob:' || strpos($v, 'data:') === 0 || strpos($v, 'blob:') === 0) {
            return 25;
        }

        // Wildcard hosts allow a whole family of origins.
        if (strpos($v, '*') !== false) {
            return 20;
        }

        // Insecure origin.
        if (strpos($v, 'http://') === 0) {
            return 15;
        }

        // Explicitly safe keywords.
        if ($v === "'self'" || $v === "'none'") {
            return -10;
        }

        // A specific https host — the normal, comparatively safe case.
        return 0;
    }
}
