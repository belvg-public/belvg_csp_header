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
        // 1. Use ContextResolver
        $reportUri = \Context::getContext()->link->getModuleLink('belvg_csp_header', 'report');

        // 2. Use the injected ConfigurationInterface instead of global Configuration::get()
        $isEnforceEnabled = (bool) $this->configuration->get('BELVG_CSP_MODE');
        $frontMode = $isEnforceEnabled ? 'enforce' : 'report';

        // 3. Use the injected Repository
        $dbRules = $this->getDbRules();

        if ($this->contextResolver->isAdmin()) {
            return [
                'mode' => 'report',
                'directives' => $this->mergeRules([
                    'default-src' => ["'self'"],
                    'script-src' => ["'self'", "'unsafe-inline'", "'unsafe-eval'", 'https://storage.googleapis.com', 'https://assets.prestashop3.com'],
                    'style-src' => ["'self'", "'unsafe-inline'", 'https://fonts.googleapis.com'],
                    'font-src' => ["'self'", 'data:', 'https://fonts.gstatic.com'],
                    'img-src' => ["'self'", 'data:', 'https://*.prestashop.com', 'https://*.prestashop-project.org', 'https://*.gravatar.com'],
                    'frame-src' => ['https://*.prestashop.com'],
                    'report-uri' => [$reportUri],
                    //'report-to' => ['csp-endpoint'], // modern csp endpoint header but should be nabled in production only
                ], $dbRules),
            ];
        }

        if ($this->contextResolver->isCheckout()) {
            return [
                'mode' => 'enforce',
                'directives' => $this->mergeRules([
                    'default-src' => ["'self'"],
                    'script-src' => ["'self'", "'unsafe-inline'"],
                    'style-src' => ["'self'", "'unsafe-inline'"],
                    'img-src' => ["'self'", 'data:'],
                    'connect-src' => ["'self'"],
                    'frame-src' => ["'self'"],
                    'report-uri' => [$reportUri],
                    //'report-to' => ['csp-endpoint'],
                ], $dbRules),
            ];
        }

        return [
            'mode' => $frontMode,
            'directives' => $this->mergeRules([
                'default-src' => ["'self'"],
                'script-src' => ["'self'", "'unsafe-inline'"],
                'style-src' => ["'self'", "'unsafe-inline'"],
                'img-src' => ["'self'"],
                'report-uri' => [$reportUri],
                //'report-to' => ['csp-endpoint'],
            ], $dbRules),
        ];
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
