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

class CspApprovalHandler
{
    private CspPolicyEngine $engine;

    public function __construct(CspPolicyEngine $engine)
    {
        $this->engine = $engine;
    }

    /**
     * Approves a raw violation directly.
     *
     * @param int $violationId
     *
     * @return string
     *
     * @throws \Exception
     */
    public function approveViolation(int $violationId): string
    {
        $db = \Db::getInstance();
        $violation = $db->getRow('SELECT directive, blocked_uri FROM `' . _DB_PREFIX_ . 'belvg_csp_violation` WHERE id = ' . (int) $violationId);

        if (!$violation) {
            throw new \Exception('Violation not found.');
        }

        $rawUri = $violation['blocked_uri'];
        $finalValue = $this->normalizeUri($rawUri);
        $directive = pSQL($violation['directive']);
        $allowedDomain = pSQL($finalValue);

        $db->insert('belvg_csp_rule', [
            'directive' => $directive,
            'allowed_domain' => $allowedDomain,
            'source' => 'manual',
        ], false, true, \Db::INSERT_IGNORE);

        $db->update('belvg_csp_rule_candidate', ['status' => 'approved'], 'directive = "' . $directive . '" AND value = "' . $allowedDomain . '"');
        $db->delete('belvg_csp_violation', 'directive = "' . $directive . '" AND blocked_uri = "' . pSQL($rawUri) . '"');

        $this->engine->clearCache();

        return $finalValue;
    }

    /**
     * Approves a candidate and cleans up matching violations.
     *
     * @param int $candidateId
     *
     * @throws \Exception
     */
    public function approveCandidate(int $candidateId): void
    {
        $db = \Db::getInstance();
        $candidate = $db->getRow('SELECT * FROM `' . _DB_PREFIX_ . 'belvg_csp_rule_candidate` WHERE id = ' . (int) $candidateId);

        if (!$candidate) {
            throw new \Exception('Candidate not found.');
        }

        $db->insert('belvg_csp_rule', [
            'directive' => pSQL($candidate['directive']),
            'allowed_domain' => pSQL($candidate['value']),
            'source' => 'candidate',
        ], false, true, \Db::INSERT_IGNORE);

        $db->update('belvg_csp_rule_candidate', ['status' => 'approved'], 'id = ' . (int) $candidateId);

        $this->cleanupViolations($candidate['directive'], $candidate['value']);
        $this->engine->clearCache();
    }

    private function cleanupViolations(string $directive, string $candidateValue): void
    {
        $db = \Db::getInstance();
        $violations = $db->executeS('SELECT id, blocked_uri FROM `' . _DB_PREFIX_ . 'belvg_csp_violation` WHERE directive = "' . pSQL($directive) . '"');

        if (empty($violations)) {
            return;
        }

        $idsToDelete = [];
        foreach ($violations as $v) {
            $normalizedValue = $this->normalizeUri($v['blocked_uri']);

            if ($normalizedValue === $candidateValue
                || ($candidateValue === 'data:' && strpos($v['blocked_uri'], 'data:') === 0)
                || ($candidateValue === 'blob:' && strpos($v['blocked_uri'], 'blob:') === 0)
            ) {
                $idsToDelete[] = (int) $v['id'];
            }
        }

        if (!empty($idsToDelete)) {
            $db->execute('DELETE FROM `' . _DB_PREFIX_ . 'belvg_csp_violation` WHERE id IN (' . implode(',', $idsToDelete) . ')');
        }
    }

    public function normalizeUri(string $rawUri): string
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

        // Handle special schemes
        if (in_array($rawUri, ['data', 'blob', 'mediastream', 'filesystem'])) {
            return $rawUri . ':';
        }

        // Handle full data/blob URIs sent by some browsers
        if (strpos($rawUri, 'data:') === 0) {
            return 'data:';
        }
        if (strpos($rawUri, 'blob:') === 0) {
            return 'blob:';
        }

        // Extract host for standard URLs
        $host = parse_url($rawUri, PHP_URL_HOST);

        return $host ?: $rawUri;
    }
}
