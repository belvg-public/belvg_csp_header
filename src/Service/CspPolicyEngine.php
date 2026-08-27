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

use Belvg\CspHeader\Repository\CspRuleRepository;
use PrestaShop\PrestaShop\Core\ConfigurationInterface;

if (!defined('_PS_VERSION_')) {
    exit;
}

class CspPolicyEngine
{
    private ContextResolver $contextResolver;
    private CspRuleRepository $ruleRepository;
    private ConfigurationInterface $configuration;

    public function __construct(
        ContextResolver $contextResolver,
        CspRuleRepository $ruleRepository,
        ConfigurationInterface $configuration
    ) {
        $this->contextResolver = $contextResolver;
        $this->ruleRepository = $ruleRepository;
        $this->configuration = $configuration;
    }

    public function getPolicy(): array
    {
        $reportUri = \Context::getContext()->link->getModuleLink('belvg_csp_header', 'report');

        $isEnforceEnabled = (bool) $this->configuration->get('BELVG_CSP_MODE');
        $frontMode = $isEnforceEnabled ? 'enforce' : 'report';

        $dbRules = $this->getDbRules();

        if ($this->contextResolver->isAdmin()) {
            $mode = 'report';
            $base = [
                'default-src' => ["'self'"],
                'script-src' => ["'self'", "'unsafe-inline'", "'unsafe-eval'", 'https://storage.googleapis.com', 'https://assets.prestashop3.com'],
                'style-src' => ["'self'", "'unsafe-inline'", 'https://fonts.googleapis.com'],
                'font-src' => ["'self'", 'data:', 'https://fonts.gstatic.com'],
                'img-src' => ["'self'", 'data:', 'https://*.prestashop.com', 'https://*.prestashop-project.org', 'https://*.gravatar.com'],
                'frame-src' => ['https://*.prestashop.com'],
                'report-uri' => [$reportUri],
                // Modern Reporting API: references the "csp-endpoint" group defined
                // by the Reporting-Endpoints header. report-uri stays for browsers
                // (Firefox/Safari) that don't support report-to.
                'report-to' => ['csp-endpoint'],
            ];
        } elseif ($this->contextResolver->isCheckout()) {
            // Checkout keeps a tighter base policy, but must still honor the global
            // Report-Only / Enforce toggle. Forcing 'enforce' here would block payment
            // gateways during the documented Report-Only training period.
            $mode = $frontMode;
            $base = [
                'default-src' => ["'self'"],
                'script-src' => ["'self'", "'unsafe-inline'"],
                'style-src' => ["'self'", "'unsafe-inline'"],
                'img-src' => ["'self'", 'data:'],
                'connect-src' => ["'self'"],
                'frame-src' => ["'self'"],
                'report-uri' => [$reportUri],
                // Modern Reporting API: references the "csp-endpoint" group defined
                // by the Reporting-Endpoints header. report-uri stays for browsers
                // (Firefox/Safari) that don't support report-to.
                'report-to' => ['csp-endpoint'],
            ];
        } else {
            $mode = $frontMode;
            $base = [
                'default-src' => ["'self'"],
                'script-src' => ["'self'", "'unsafe-inline'"],
                'style-src' => ["'self'", "'unsafe-inline'"],
                'img-src' => ["'self'"],
                'report-uri' => [$reportUri],
                // Modern Reporting API: references the "csp-endpoint" group defined
                // by the Reporting-Endpoints header. report-uri stays for browsers
                // (Firefox/Safari) that don't support report-to.
                'report-to' => ['csp-endpoint'],
            ];
        }

        // Baseline hardening, applied to every context (array union only adds keys
        // not already defined above):
        //  - frame-ancestors 'self'  -> clickjacking protection (who may frame us)
        //  - object-src 'none'       -> blocks <object>/<embed> plugin injection
        //  - base-uri 'self'         -> blocks <base>-tag hijacking (an XSS vector)
        $base += [
            'base-uri' => ["'self'"],
            'frame-ancestors' => ["'self'"],
            'object-src' => ["'none'"],
        ];

        $directives = $this->mergeRules($base, $dbRules);
        $directives = $this->applyPolicyHook($directives, $mode);

        return [
            'mode' => $mode,
            'directives' => $directives,
        ];
    }

    /**
     * Fires the `actionCspPolicyAlter` hook so other modules can contribute CSP
     * sources (e.g. a payment module adding its gateway domains).
     *
     * Listeners implement:
     *   public function hookActionCspPolicyAlter(array $params): array
     * receiving ['directives' => array, 'mode' => string, 'context' => string]
     * and returning a directive => [sources] map to merge in. Contributions are
     * additive (union) only — a module cannot remove sources or change the mode.
     */
    private function applyPolicyHook(array $directives, string $mode): array
    {
        if (!class_exists('Hook')) {
            return $directives;
        }

        $results = \Hook::exec(
            'actionCspPolicyAlter',
            [
                'directives' => $directives,
                'mode' => $mode,
                'context' => $this->contextResolver->getContext(),
            ],
            null,
            true
        );

        if (is_array($results)) {
            foreach ($results as $returned) {
                if (is_array($returned) && $returned !== []) {
                    $directives = $this->mergeRules($directives, $returned);
                }
            }
        }

        return $directives;
    }

    private function mergeRules(array $base, array $custom): array
    {
        foreach ($custom as $directive => $domains) {
            if (!isset($base[$directive])) {
                $base[$directive] = ["'self'"];
            }
            $base[$directive] = array_unique(array_merge($base[$directive], $domains));
        }

        return $base;
    }

    private function getDbRules(): array
    {
        $cacheId = 'BelvgCspApprovedRules';
        $cache = \Cache::getInstance();

        if ($cache->exists($cacheId)) {
            return $cache->get($cacheId);
        }

        $formatted = $this->ruleRepository->getApprovedRules();

        $cache->set($cacheId, $formatted);

        return $formatted;
    }

    public function getContextResolver(): ContextResolver
    {
        return $this->contextResolver;
    }

    public function clearCache(): void
    {
        $cache = \Cache::getInstance();
        $cache->delete('BelvgCspApprovedRules');
        $modes = ['0', '1'];
        foreach ([
                     ContextResolver::CONTEXT_ADMIN,
                     ContextResolver::CONTEXT_CHECKOUT,
                     ContextResolver::CONTEXT_FRONT,
                 ] as $context) {
            foreach ($modes as $mode) {
                $cacheId = 'BelvgCspFinalHeader_' . $mode . '_' . $context;
                $cache->delete($cacheId);
            }
        }
    }
}
