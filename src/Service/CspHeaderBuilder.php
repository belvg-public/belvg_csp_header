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

class CspHeaderBuilder
{
    /**
     * @var \Belvg\CspHeader\Service\CspPolicyEngine
     */
    private CspPolicyEngine $engine;

    public function __construct(CspPolicyEngine $engine)
    {
        $this->engine = $engine;
    }

    /**
     * Single source of truth for the response headers this module emits.
     * Both the legacy front-office hook and the Symfony subscriber consume this
     * so the two emission paths can never drift.
     *
     * @return array<string, string> header name => value
     */
    public function getHeaders(): array
    {
        $csp = $this->build();

        // Defensive: a custom/overridden policy engine could yield a malformed
        // build(). Return nothing rather than emit a broken header or warn.
        if (empty($csp['name']) || empty($csp['content'])) {
            return [];
        }

        $reportUri = \Context::getContext()->link->getModuleLink('belvg_csp_header', 'report');

        return [
            $csp['name'] => $csp['content'],
            'Reporting-Endpoints' => 'csp-endpoint="' . $reportUri . '"',
        ];
    }

    /**
     * Returns an array containing the Header Name and the Policy String
     */
    public function build(): array
    {
        $context = $this->engine->getContextResolver()->getContext();
        $mode = \Configuration::get('BELVG_CSP_MODE');
        $nonceEnabled = (bool) \Configuration::get('BELVG_CSP_NONCE_ENABLED');

        // Generate a fresh nonce for this request
        $nonce = $nonceEnabled ? bin2hex(random_bytes(16)) : null;

        // Only use cache if Nonce is DISABLED
        if (!$nonceEnabled) {
            $cacheId = 'BelvgCspFinalHeader_' . $mode . '_' . $context;
            $cache = \Cache::getInstance();
            if ($cache->exists($cacheId)) {
                return $cache->get($cacheId);
            }
        }

        $policy = $this->engine->getPolicy();

        // Inject the nonce into the policy directives if enabled
        if ($nonceEnabled) {
            foreach (['script-src', 'style-src'] as $directive) {
                if (isset($policy['directives'][$directive])) {
                    $policy['directives'][$directive][] = "'nonce-" . $nonce . "'";
                }
            }
            // Share with Smarty so themes can use {$csp_nonce}
            \Context::getContext()->smarty->assign('csp_nonce', $nonce);
        }

        // Build the header string (existing logic)
        $headerName = ($policy['mode'] === 'report')
            ? 'Content-Security-Policy-Report-Only'
            : 'Content-Security-Policy';

        $parts = [];
        foreach ($policy['directives'] as $directive => $sources) {
            $parts[] = $directive . ' ' . implode(' ', array_filter($sources));
        }
        $headerContent = implode('; ', $parts);

        $result = ['name' => $headerName, 'content' => $headerContent];

        // Only save to cache if Nonce is DISABLED
        if (!$nonceEnabled) {
            $cache->set($cacheId, $result);
        }

        return $result;
    }
}
