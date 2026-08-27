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

use Belvg\CspHeader\Repository\CandidateRepository;
use Belvg\CspHeader\Repository\ViolationRepository;

if (!defined('_PS_VERSION_')) {
    exit;
}

class ViolationIngestor
{
    private CspReportParser $parser;
    private UriNormalizer $normalizer;
    private ViolationRepository $violationRepository;
    private CandidateRepository $candidateRepository;
    private RiskScorer $riskScorer;

    public function __construct(
        CspReportParser $parser,
        UriNormalizer $normalizer,
        ViolationRepository $violationRepository,
        CandidateRepository $candidateRepository,
        RiskScorer $riskScorer
    ) {
        $this->parser = $parser;
        $this->normalizer = $normalizer;
        $this->violationRepository = $violationRepository;
        $this->candidateRepository = $candidateRepository;
        $this->riskScorer = $riskScorer;
    }

    public function ingest(array $payload): void
    {
        // Handles both report-uri (single) and report-to/reports+json (batch) formats.
        $reports = $this->parser->parse($payload);
        if (empty($reports)) {
            return;
        }

        // Throttle once per request (a reports+json batch may carry several reports).
        if (!$this->passesThrottle()) {
            return;
        }

        foreach ($reports as $report) {
            $this->processReport($report['directive'], $report['blockedUri'], $report['documentUri']);
        }
    }

    private function processReport(string $directiveRaw, string $blockedUriRaw, string $documentUriRaw): void
    {
        if ($blockedUriRaw === '') {
            return;
        }

        // Immediately reject browser extensions or internal schemes.
        if (preg_match('/^(chrome-extension|moz-extension|about|blob|data):/i', $blockedUriRaw)) {
            return;
        }

        // Strip query parameters from both URIs to ensure correct aggregation.
        $documentUriStripped = strtok($documentUriRaw, '?') ?: '';
        $normalizedBlockedUriRaw = strtok($blockedUriRaw, '?') ?: $blockedUriRaw;

        $directive = substr($directiveRaw, 0, 64);
        $blockedUri = substr($normalizedBlockedUriRaw, 0, 255);
        $documentUri = substr($documentUriStripped, 0, 255);

        $host = parse_url($blockedUriRaw, PHP_URL_HOST);
        $checkValue = $host ?: $blockedUriRaw;
        $trustedPattern = '/(^|\.)(prestashop\.com|prestashop-project\.org)$/i';

        if (preg_match($trustedPattern, $checkValue)) {
            return;
        }

        $normalizedValue = $this->normalizer->normalize($blockedUriRaw);
        $userAgentHash = md5($_SERVER['HTTP_USER_AGENT'] ?? 'Unknown');

        $this->violationRepository->record($directive, $blockedUri, $documentUri, $userAgentHash);

        try {
            $riskScore = $this->riskScorer->score($directive, $normalizedValue);
            $this->candidateRepository->upsert($directive, $normalizedValue, $this->resolveContext(), $riskScore);
        } catch (\Throwable $e) {
            if (defined('_PS_MODE_DEV_') && _PS_MODE_DEV_) {
                \PrestaShopLogger::addLog('CSP Candidate update failed: ' . $e->getMessage(), 3);
            }
        }
    }

    /**
     * Basic per-IP throttle to protect the DB from report spam. Skipped in the
     * back office and in dev mode.
     */
    private function passesThrottle(): bool
    {
        if (defined('_PS_ADMIN_DIR_') || (defined('_PS_MODE_DEV_') && _PS_MODE_DEV_)) {
            return true;
        }

        $ipAddress = \Tools::getRemoteAddr();
        $cache = \Cache::getInstance();
        $throttleKey = 'BelvgCspThrottle_' . md5($ipAddress);

        if ($cache->exists($throttleKey)) {
            return false;
        }
        $cache->set($throttleKey, true, 5);

        return true;
    }

    private function resolveContext(): ?string
    {
        return \Context::getContext()->controller->php_self ?? null;
    }
}
