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

class ViolationIngestor
{
    private CspApprovalHandler $approvalHandler;

    public function __construct(CspApprovalHandler $approvalHandler)
    {
        $this->approvalHandler = $approvalHandler;
    }

    public function ingest(array $payload): void
    {
        $report = $payload['csp-report'] ?? null;
        if (!$report) {
            return;
        }

        $directiveRaw = $report['violated-directive'] ?? '';
        $blockedUriRaw = $report['blocked-uri'] ?? '';

        // Immediately reject browser extensions or internal schemes
        if (preg_match('/^(chrome-extension|moz-extension|about|blob|data):/i', $blockedUriRaw)) {
            return;
        }

        $isDevMode = defined('_PS_MODE_DEV_') && _PS_MODE_DEV_;

        // Basic IP throttle to protect the DB from spam
        if (!defined('_PS_ADMIN_DIR_') && !$isDevMode) {
            $ipAddress = \Tools::getRemoteAddr();
            $cache = \Cache::getInstance();
            $throttleKey = 'BelvgCspThrottle_' . md5($ipAddress);

            if ($cache->exists($throttleKey)) {
                return;
            }
            $cache->set($throttleKey, true, 5);
        }

        // Strip query parameters from both URIs to ensure correct aggregation
        $documentUriRaw = strtok($report['document-uri'] ?? '', '?') ?: '';
        $normalizedBlockedUriRaw = strtok($blockedUriRaw, '?') ?: $blockedUriRaw;

        $directive = \substr($directiveRaw, 0, 64);
        $blockedUri = \substr($normalizedBlockedUriRaw, 0, 255);
        $documentUri = \substr($documentUriRaw, 0, 255);

        $host = \parse_url($blockedUriRaw, PHP_URL_HOST);
        $checkValue = $host ?: $blockedUriRaw;
        $trustedPattern = '/(^|\.)(prestashop\.com|prestashop-project\.org)$/i';

        if (\preg_match($trustedPattern, $checkValue)) {
            return;
        }

        $normalizedValue = $this->approvalHandler->normalizeUri($blockedUriRaw);
        $userAgentHash = \md5($_SERVER['HTTP_USER_AGENT'] ?? 'Unknown');
        $db = \Db::getInstance();

        $db->insert(
            'belvg_csp_violation',
            [
                'directive' => pSQL($directive),
                'blocked_uri' => pSQL($blockedUri),
                'document_uri' => pSQL($documentUri),
                'user_agent_hash' => pSQL($userAgentHash),
                'occurrences' => 1,
                'created_at' => \date('Y-m-d H:i:s'),
                'updated_at' => \date('Y-m-d H:i:s'),
            ],
            false,
            true,
            \Db::INSERT_IGNORE
        );

        if ($db->Affected_Rows() === 0) {
            $db->update(
                'belvg_csp_violation',
                [
                    'user_agent_hash' => pSQL($userAgentHash),
                    'occurrences' => ['type' => 'sql', 'value' => 'occurrences + 1'],
                    'updated_at' => \date('Y-m-d H:i:s'),
                ],
                "directive = '" . pSQL($directive) . "' 
                 AND blocked_uri = '" . pSQL($blockedUri) . "' 
                 AND document_uri = '" . pSQL($documentUri) . "'"
            );
        }

        try {
            $candidateBuilder = new \Belvg\CspHeader\Service\CspRuleCandidateBuilder();
            $candidateBuilder->upsert(
                $directive,
                $normalizedValue,
                $this->resolveContext()
            );
        } catch (\Throwable $e) {
            if (_PS_MODE_DEV_) {
                \PrestaShopLogger::addLog('CSP Candidate update failed: ' . $e->getMessage(), 3);
            }
        }
    }

    private function resolveContext(): ?string
    {
        return \Context::getContext()->controller->php_self ?? null;
    }
}
