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
 * Normalizes a raw CSP "blocked-uri" into a canonical CSP source expression
 * (keyword, scheme, or host). Pure, side-effect-free logic shared by the
 * ingest path and the admin approval path.
 */
class UriNormalizer
{
    public function normalize(string $rawUri): string
    {
        $keywords = [
            'eval' => "'unsafe-eval'",
            'inline' => "'unsafe-inline'",
            'self' => "'self'",
            'none' => "'none'",
            'wasm-unsafe-eval' => "'wasm-unsafe-eval'",
        ];

        if (isset($keywords[$rawUri])) {
            return $keywords[$rawUri];
        }

        // Handle special schemes reported without the trailing colon.
        if (in_array($rawUri, ['data', 'blob', 'mediastream', 'filesystem'], true)) {
            return $rawUri . ':';
        }

        // Handle full data/blob URIs sent by some browsers.
        if (strpos($rawUri, 'data:') === 0) {
            return 'data:';
        }
        if (strpos($rawUri, 'blob:') === 0) {
            return 'blob:';
        }

        // Extract host for standard URLs.
        $host = parse_url($rawUri, PHP_URL_HOST);

        return $host ?: $rawUri;
    }
}
