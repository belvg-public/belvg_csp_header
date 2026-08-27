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
use Belvg\CspHeader\Service\CspApprovalHandler;
use PrestaShop\PrestaShop\Core\Grid\GridFactoryInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

if (!defined('_PS_VERSION_')) {
    exit;
}

class CandidateController extends AbstractCspController
{
    private const INDEX_ROUTE = 'belvg_csp_header_candidates_index';

    public function indexAction(Request $request, GridFactoryInterface $cspCandidateGridFactory): Response
    {
        $searchCriteria = $this->buildSearchCriteria($request, 'id', 'asc', 50);
        $grid = $cspCandidateGridFactory->getGrid($searchCriteria);

        return $this->render('@Modules/belvg_csp_header/views/templates/admin/candidates.html.twig', [
            'grid' => $this->presentGrid($grid),
        ]);
    }

    public function approveAction(int $candidateId, Request $request, CspApprovalHandler $approvalHandler): Response
    {
        if ($redirectResponse = $this->validateCsrfOrRedirect($request, self::INDEX_ROUTE)) {
            return $redirectResponse;
        }

        try {
            $approvalHandler->approveCandidate($candidateId);
            $this->addFlash('success', 'CSP rule approved and associated violation logs cleared.');
        } catch (\Exception $e) {
            \PrestaShopLogger::addLog('CSP Candidate Approval Error: ' . $e->getMessage(), 3);
            $this->addFlash('error', 'Failed to approve candidate: ' . $e->getMessage());
        }

        return $this->redirectToRoute(self::INDEX_ROUTE);
    }

    public function rejectAction(int $candidateId, Request $request, CandidateRepository $candidateRepository): Response
    {
        if ($redirectResponse = $this->validateCsrfOrRedirect($request, self::INDEX_ROUTE)) {
            return $redirectResponse;
        }

        if ($candidateRepository->updateStatus($candidateId, 'rejected')) {
            $this->addFlash('success', 'CSP rule candidate rejected.');
        } else {
            $this->addFlash('error', 'Could not reject the CSP rule candidate.');
        }

        return $this->redirectToRoute(self::INDEX_ROUTE);
    }

    /**
     * Bulk reject. Safe by design — rejecting never widens the policy, so unlike
     * approval it is offered as a bulk action. CSRF is enforced by the grid's
     * admin route token (the same protection core uses for its bulk actions).
     */
    public function bulkRejectAction(Request $request, CandidateRepository $candidateRepository): Response
    {
        // Field name is "<grid_id>_<bulk_column_id>" = csp_rule_candidate + _bulk.
        $ids = $request->request->all('csp_rule_candidate_bulk');

        $count = $candidateRepository->rejectByIds(is_array($ids) ? $ids : []);

        if ($count > 0) {
            $this->addFlash('success', sprintf('%d CSP rule candidate(s) rejected.', $count));
        } else {
            $this->addFlash('warning', 'No candidates were selected.');
        }

        return $this->redirectToRoute(self::INDEX_ROUTE);
    }
}
