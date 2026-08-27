<?php
/**
 * BelVG CSP Manager
 *
 * @author    Pavel Novitsky <pavel@belvg.com>
 * @copyright Since 2026 BelVG
 * @license   https://opensource.org/licenses/AFL-3.0 Academic Free License 3.0 (AFL-3.0)
 */

declare(strict_types=1);

namespace Belvg\CspHeader\Controller\Admin;

use Belvg\CspHeader\Repository\CandidateRepository;
use Belvg\CspHeader\Repository\CspRuleRepository;
use Belvg\CspHeader\Service\CspPolicyEngine;
use PrestaShop\PrestaShop\Core\Grid\GridFactoryInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

if (!defined('_PS_VERSION_')) {
    exit;
}

class RuleController extends AbstractCspController
{
    private const INDEX_ROUTE = 'belvg_csp_header_rules_index';

    public function indexAction(Request $request, GridFactoryInterface $cspRuleGridFactory): Response
    {
        $searchCriteria = $this->buildSearchCriteria($request, 'id', 'asc', 50);
        $grid = $cspRuleGridFactory->getGrid($searchCriteria);

        return $this->render('@Modules/belvg_csp_header/views/templates/admin/rules.html.twig', [
            'grid' => $this->presentGrid($grid),
        ]);
    }

    public function deleteAction(
        int $ruleId,
        Request $request,
        CspRuleRepository $ruleRepository,
        CandidateRepository $candidateRepository,
        CspPolicyEngine $engine
    ): Response {
        if ($redirectResponse = $this->validateCsrfOrRedirect($request, self::INDEX_ROUTE)) {
            return $redirectResponse;
        }

        $rule = $ruleRepository->findById($ruleId);

        if ($rule && $ruleRepository->deleteById($ruleId)) {
            // Revert the matching candidate so it can be suggested again.
            $candidateRepository->updateStatusByDirectiveValue($rule['directive'], $rule['allowed_domain'], 'pending');
            $engine->clearCache();
            $this->addFlash('success', 'Rule revoked successfully. Candidate reverted to pending.');
        }

        return $this->redirectToRoute(self::INDEX_ROUTE);
    }

    public function exportAction(CspRuleRepository $ruleRepository): Response
    {
        $rules = $ruleRepository->getAllForExport();

        $csvFile = fopen('php://temp', 'r+');
        // UTF-8 BOM for proper Excel display.
        fwrite($csvFile, chr(0xEF) . chr(0xBB) . chr(0xBF));

        fputcsv($csvFile, ['ID', 'Directive', 'Allowed Domain', 'Source', 'Created At'], ';');

        foreach ($rules as $rule) {
            fputcsv($csvFile, [
                $rule['id'],
                $rule['directive'],
                $rule['allowed_domain'],
                $rule['source'],
                $rule['created_at'],
            ], ';');
        }

        rewind($csvFile);
        $content = stream_get_contents($csvFile);
        fclose($csvFile);

        $response = new Response($content);
        $response->headers->set('Content-Type', 'text/csv; charset=utf-8');
        $response->headers->set('Content-Disposition', 'attachment; filename="csp_whitelisted_rules.csv"');

        return $response;
    }
}
