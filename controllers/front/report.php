<?php
/**
 * BelVG CSP Manager
 *
 * @author    Pavel Novitsky <pavel@belvg.com>
 * @copyright Since 2026 BelVG
 * @license   https://opensource.org/licenses/AFL-3.0 Academic Free License 3.0 (AFL-3.0)
 */

declare(strict_types=1);

use Belvg\CspHeader\Repository\CspRuleRepository;
use Belvg\CspHeader\Service\ContextResolver;
use PrestaShop\PrestaShop\Adapter\SymfonyContainer;

if (!defined('_PS_VERSION_')) {
    exit;
}

class Belvg_csp_headerReportModuleFrontController extends ModuleFrontController
{
    /**
     * Disable front-office rendering since this is an API webhook
     */
    public function init(): void
    {
        $this->ajax = true;
        parent::init();
    }

    public function displayAjax(): void
    {
        $rawInput = \Tools::file_get_contents('php://input');
        $payload = json_decode($rawInput, true);

        if (is_array($payload)) {
            $container = SymfonyContainer::getInstance();
            $ingestor = null;

            if ($container !== null && $container->has('belvg_csp_header.service.violation_ingestor')) {
                $ingestor = $container->get('belvg_csp_header.service.violation_ingestor');
            }

            if (!$ingestor) {
                $resolver = new ContextResolver();
                $repository = new CspRuleRepository();
                $configuration = new \PrestaShop\PrestaShop\Adapter\Configuration();

                $engine = new \Belvg\CspHeader\Service\CspPolicyEngine($resolver, $repository, $configuration);
                $approvalHandler = new \Belvg\CspHeader\Service\CspApprovalHandler($engine);

                $ingestor = new \Belvg\CspHeader\Service\ViolationIngestor($approvalHandler);
            }

            $ingestor->ingest($payload);
        }

        http_response_code(204);
        exit;
    }
}
