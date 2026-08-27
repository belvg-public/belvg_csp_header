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

use Belvg\CspHeader\Repository\ViolationRepository;
use Belvg\CspHeader\Service\CspApprovalHandler;
use PrestaShop\PrestaShop\Core\Grid\GridFactoryInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

if (!defined('_PS_VERSION_')) {
    exit;
}

class ViolationController extends AbstractCspController
{
    private const INDEX_ROUTE = 'belvg_csp_header_violations_index';

    public function indexAction(Request $request, GridFactoryInterface $cspViolationGridFactory): Response
    {
        $searchCriteria = $this->buildSearchCriteria($request, 'id', 'desc', 10);
        $grid = $cspViolationGridFactory->getGrid($searchCriteria);

        return $this->render('@Modules/belvg_csp_header/views/templates/admin/violations.html.twig', [
            'grid' => $this->presentGrid($grid),
        ]);
    }

    public function deleteAction(int $violationId, Request $request, ViolationRepository $violationRepository): Response
    {
        if ($redirectResponse = $this->validateCsrfOrRedirect($request, self::INDEX_ROUTE)) {
            return $redirectResponse;
        }

        if ($violationRepository->deleteById($violationId)) {
            $this->addFlash('success', 'Violation log successfully deleted.');
        } else {
            $this->addFlash('error', 'Could not delete the violation log.');
        }

        return $this->redirectToRoute(self::INDEX_ROUTE);
    }

    public function approveAction(int $violationId, Request $request, CspApprovalHandler $approvalHandler): Response
    {
        if ($redirectResponse = $this->validateCsrfOrRedirect($request, self::INDEX_ROUTE)) {
            return $redirectResponse;
        }

        try {
            $whitelistedValue = $approvalHandler->approveViolation($violationId);
            $this->addFlash('success', 'Whitelisted: ' . $whitelistedValue);
        } catch (\Exception $e) {
            \PrestaShopLogger::addLog('CSP Approval Error: ' . $e->getMessage(), 3);
            $this->addFlash('error', 'Failed to update policy: ' . $e->getMessage());
        }

        return $this->redirectToRoute(self::INDEX_ROUTE);
    }

    public function clearAllAction(Request $request, ViolationRepository $violationRepository): Response
    {
        if ($redirectResponse = $this->validateCsrfOrRedirect($request, self::INDEX_ROUTE)) {
            return $redirectResponse;
        }

        if ($violationRepository->truncate()) {
            $this->addFlash('success', 'All violation logs have been cleared.');
        } else {
            $this->addFlash('error', 'Could not clear violation logs.');
        }

        return $this->redirectToRoute(self::INDEX_ROUTE);
    }

    public function exportAction(ViolationRepository $violationRepository): Response
    {
        $violations = $violationRepository->getAllForExport();

        $csvFile = fopen('php://temp', 'r+');
        // UTF-8 BOM for proper Excel display.
        fwrite($csvFile, chr(0xEF) . chr(0xBB) . chr(0xBF));

        fputcsv($csvFile, ['ID', 'Directive', 'Blocked URI', 'Found On Page', 'Hits', 'Last Seen'], ';');

        foreach ($violations as $violation) {
            fputcsv($csvFile, [
                $violation['id'],
                $violation['directive'],
                $violation['blocked_uri'],
                $violation['document_uri'],
                $violation['occurrences'],
                $violation['updated_at'],
            ], ';');
        }

        rewind($csvFile);
        $content = stream_get_contents($csvFile);
        fclose($csvFile);

        $response = new Response($content);
        $response->headers->set('Content-Type', 'text/csv; charset=utf-8');
        $response->headers->set('Content-Disposition', 'attachment; filename="csp_violations_log.csv"');

        return $response;
    }
}
