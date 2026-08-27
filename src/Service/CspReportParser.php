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
 * Parses an incoming CSP report payload into a normalized list of violations,
 * supporting both delivery formats:
 *
 *  - report-uri (CSP2):  {"csp-report": { "violated-directive", "blocked-uri", "document-uri" }}
 *  - report-to  (CSP3):  [ { "type": "csp-violation", "body": { "effectiveDirective",
 *                            "blockedURL", "documentURL" } }, ... ]  (application/reports+json)
 *
 * Pure, side-effect-free — this is the untrusted-input boundary, kept isolated
 * and unit-tested.
 *
 * @phpstan-type NormalizedReport array{directive: string, blockedUri: string, documentUri: string}
 */
class CspReportParser
{
    /**
     * @return array<int, array{directive: string, blockedUri: string, documentUri: string}>
     */
    public function parse(array $payload): array
    {
        // CSP Level 2 — a single report under the "csp-report" key.
        if (isset($payload['csp-report']) && is_array($payload['csp-report'])) {
            return [$this->fromLegacy($payload['csp-report'])];
        }

        // CSP Level 3 / Reporting API — a batch array of reports of mixed types.
        $reports = [];
        foreach ($payload as $entry) {
            if (!is_array($entry) || ($entry['type'] ?? '') !== 'csp-violation') {
                continue;
            }
            $body = $entry['body'] ?? null;
            if (is_array($body)) {
                $reports[] = $this->fromModern($body);
            }
        }

        return $reports;
    }

    /**
     * @param array<string, mixed> $report
     *
     * @return array{directive: string, blockedUri: string, documentUri: string}
     */
    private function fromLegacy(array $report): array
    {
        return [
            'directive' => (string) ($report['violated-directive'] ?? $report['effective-directive'] ?? ''),
            'blockedUri' => (string) ($report['blocked-uri'] ?? ''),
            'documentUri' => (string) ($report['document-uri'] ?? ''),
        ];
    }

    /**
     * @param array<string, mixed> $body
     *
     * @return array{directive: string, blockedUri: string, documentUri: string}
     */
    private function fromModern(array $body): array
    {
        return [
            'directive' => (string) ($body['effectiveDirective'] ?? $body['violatedDirective'] ?? ''),
            'blockedUri' => (string) ($body['blockedURL'] ?? ''),
            'documentUri' => (string) ($body['documentURL'] ?? ''),
        ];
    }
}
