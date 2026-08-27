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
use Belvg\CspHeader\Repository\CspRuleRepository;
use Belvg\CspHeader\Repository\ViolationRepository;
use PrestaShop\PrestaShop\Adapter\Configuration as LegacyConfiguration;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * Manual wiring for legacy contexts where the Symfony container is not available
 * (e.g. front-office hook / webhook). Keeps the dependency graph defined in one
 * place instead of duplicated across every fallback call site.
 */
class ServiceFactory
{
    public static function createPolicyEngine(): CspPolicyEngine
    {
        return new CspPolicyEngine(
            new ContextResolver(),
            new CspRuleRepository(),
            new LegacyConfiguration()
        );
    }

    public static function createHeaderBuilder(): CspHeaderBuilder
    {
        return new CspHeaderBuilder(self::createPolicyEngine());
    }

    public static function createViolationIngestor(): ViolationIngestor
    {
        return new ViolationIngestor(
            new CspReportParser(),
            new UriNormalizer(),
            new ViolationRepository(),
            new CandidateRepository(),
            new RiskScorer()
        );
    }
}
