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

use Belvg\CspHeader\Service\CspApprovalHandler;
use Belvg\CspHeader\Service\CspPolicyEngine;
use PrestaShop\PrestaShop\Core\Grid\GridFactoryInterface;
use PrestaShop\PrestaShop\Core\Grid\Presenter\GridPresenterInterface;
use PrestaShop\PrestaShop\Core\Grid\Search\SearchCriteria;
use PrestaShopBundle\Controller\Admin\FrameworkBundleAdminController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

if (!defined('_PS_VERSION_')) {
    exit;
}

class CspViolationController extends FrameworkBundleAdminController
{
    public function indexAction(Request $request, GridFactoryInterface $cspViolationGridFactory, GridPresenterInterface $gridPresenter): Response
    {
        $searchCriteria = $this->buildSearchCriteria($request, 'id', 'desc', 10);
        $grid = $cspViolationGridFactory->getGrid($searchCriteria);

        return $this->render('@Modules/belvg_csp_header/views/templates/admin/violations.html.twig', [
            'grid' => $gridPresenter->present($grid),
        ]);
    }

    public function deleteAction(int $violationId, Request $request): Response
    {
        if ($redirectResponse = $this->validateCsrfOrRedirect($request)) {
            return $redirectResponse;
        }

        $sql = 'DELETE FROM `' . _DB_PREFIX_ . 'belvg_csp_violation` WHERE `id` = ' . (int) $violationId;

        if (\Db::getInstance()->execute($sql)) {
            $this->addFlash('success', 'Violation log successfully deleted.');
        } else {
            $this->addFlash('error', 'Could not delete the violation log.');
        }

        return $this->redirectToRoute('belvg_csp_header_violations_index');
    }

    public function approveAction(int $violationId, Request $request, CspApprovalHandler $approvalHandler): Response
    {
        if ($redirectResponse = $this->validateCsrfOrRedirect($request)) {
            return $redirectResponse;
        }

        try {
            $whitelistedValue = $approvalHandler->approveViolation($violationId);
            $this->addFlash('success', 'Whitelisted: ' . $whitelistedValue);
        } catch (\Exception $e) {
            \PrestaShopLogger::addLog('CSP Approval Error: ' . $e->getMessage(), 3);
            $this->addFlash('error', 'Failed to update policy: ' . $e->getMessage());
        }

        return $this->redirectToRoute('belvg_csp_header_violations_index');
    }

    public function rulesAction(Request $request, GridFactoryInterface $cspRuleGridFactory, GridPresenterInterface $gridPresenter): Response
    {
        $searchCriteria = $this->buildSearchCriteria($request, 'id', 'asc', 50);
        $grid = $cspRuleGridFactory->getGrid($searchCriteria);

        return $this->render('@Modules/belvg_csp_header/views/templates/admin/rules.html.twig', [
            'grid' => $gridPresenter->present($grid),
        ]);
    }

    public function deleteRuleAction(int $ruleId, Request $request, CspPolicyEngine $engine): Response
    {
        if ($redirectResponse = $this->validateCsrfOrRedirect($request)) {
            return $redirectResponse;
        }

        $db = \Db::getInstance();
        $rule = $db->getRow('SELECT directive, allowed_domain FROM `' . _DB_PREFIX_ . 'belvg_csp_rule` WHERE id = ' . (int) $ruleId);

        if ($rule) {
            if ($db->delete('belvg_csp_rule', 'id = ' . (int) $ruleId)) {
                $db->update(
                    'belvg_csp_rule_candidate',
                    ['status' => 'pending'],
                    'directive = "' . pSQL($rule['directive']) . '" AND value = "' . pSQL($rule['allowed_domain']) . '"'
                );

                $engine->clearCache();
                $this->addFlash('success', 'Rule revoked successfully. Candidate reverted to pending.');
            }
        }

        return $this->redirectToRoute('belvg_csp_header_rules_index');
    }

    public function candidatesAction(Request $request, GridFactoryInterface $cspCandidateGridFactory, GridPresenterInterface $gridPresenter): Response
    {
        $searchCriteria = $this->buildSearchCriteria($request, 'id', 'asc', 50);
        $grid = $cspCandidateGridFactory->getGrid($searchCriteria);

        return $this->render('@Modules/belvg_csp_header/views/templates/admin/candidates.html.twig', [
            'grid' => $gridPresenter->present($grid),
        ]);
    }

    public function approveCandidateAction(int $candidateId, Request $request, CspApprovalHandler $approvalHandler): Response
    {
        if ($redirectResponse = $this->validateCsrfOrRedirect($request)) {
            return $redirectResponse;
        }

        try {
            $approvalHandler->approveCandidate($candidateId);
            $this->addFlash('success', 'CSP rule approved and associated violation logs cleared.');
        } catch (\Exception $e) {
            \PrestaShopLogger::addLog('CSP Candidate Approval Error: ' . $e->getMessage(), 3);
            $this->addFlash('error', 'Failed to approve candidate: ' . $e->getMessage());
        }

        return $this->redirectToRoute('belvg_csp_header_candidates_index');
    }

    public function rejectCandidateAction(int $candidateId, Request $request): Response
    {
        if ($redirectResponse = $this->validateCsrfOrRedirect($request)) {
            return $redirectResponse;
        }

        $db = \Db::getInstance();
        $updated = $db->update(
            'belvg_csp_rule_candidate',
            ['status' => 'rejected'],
            'id = ' . (int) $candidateId
        );

        if ($updated) {
            $this->addFlash('success', 'CSP rule candidate rejected.');
        } else {
            $this->addFlash('error', 'Could not reject the CSP rule candidate.');
        }

        return $this->redirectToRoute('belvg_csp_header_candidates_index');
    }

    public function clearAllAction(Request $request): Response
    {
        if ($redirectResponse = $this->validateCsrfOrRedirect($request)) {
            return $redirectResponse;
        }

        $db = \Db::getInstance();

        // Truncate completely empties the table and resets the ID auto-increment
        if ($db->execute('TRUNCATE TABLE `' . _DB_PREFIX_ . 'belvg_csp_violation`')) {
            $this->addFlash('success', 'All violation logs have been cleared.');
        } else {
            $this->addFlash('error', 'Could not clear violation logs.');
        }

        return $this->redirectToRoute('belvg_csp_header_violations_index');
    }

    public function exportRulesAction(): Response
    {
        $db = \Db::getInstance();
        $rules = $db->executeS('SELECT id, directive, allowed_domain, source, created_at FROM `' . _DB_PREFIX_ . 'belvg_csp_rule` ORDER BY id DESC');

        // Create a temporary file in memory
        $csvFile = fopen('php://temp', 'r+');
        // Add UTF-8 BOM for proper Excel display
        fputs($csvFile, $bom = (chr(0xEF) . chr(0xBB) . chr(0xBF)));

        // Write Headers
        fputcsv($csvFile, ['ID', 'Directive', 'Allowed Domain', 'Source', 'Created At'], ';');

        // Write Rows
        if ($rules) {
            foreach ($rules as $rule) {
                fputcsv($csvFile, [
                    $rule['id'],
                    $rule['directive'],
                    $rule['allowed_domain'],
                    $rule['source'],
                    $rule['created_at'],
                ], ';');
            }
        }

        rewind($csvFile);
        $content = stream_get_contents($csvFile);
        fclose($csvFile);

        $response = new Response($content);
        $response->headers->set('Content-Type', 'text/csv; charset=utf-8');
        $response->headers->set('Content-Disposition', 'attachment; filename="csp_whitelisted_rules.csv"');

        return $response;
    }

    public function exportViolationsAction(): Response
    {
        $db = \Db::getInstance();
        $violations = $db->executeS('SELECT id, directive, blocked_uri, document_uri, occurrences, updated_at FROM `' . _DB_PREFIX_ . 'belvg_csp_violation` ORDER BY id DESC');

        $csvFile = fopen('php://temp', 'r+');
        fputs($csvFile, $bom = (chr(0xEF) . chr(0xBB) . chr(0xBF)));

        fputcsv($csvFile, ['ID', 'Directive', 'Blocked URI', 'Found On Page', 'Hits', 'Last Seen'], ';');

        if ($violations) {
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
        }

        rewind($csvFile);
        $content = stream_get_contents($csvFile);
        fclose($csvFile);

        $response = new Response($content);
        $response->headers->set('Content-Type', 'text/csv; charset=utf-8');
        $response->headers->set('Content-Disposition', 'attachment; filename="csp_violations_log.csv"');

        return $response;
    }

    /**
     * Validates the CSRF token from the request.
     * Returns a RedirectResponse if invalid, or null if valid.
     */
    private function validateCsrfOrRedirect(Request $request, string $tokenId = 'belvg_csp_action'): ?Response
    {
        $token = $request->request->get('_token');

        if (!$this->isCsrfTokenValid($tokenId, $token)) {
            $this->addFlash('error', 'Invalid CSRF token. Action aborted for security reasons.');

            // Default fallback route if validation fails
            return $this->redirectToRoute('belvg_csp_header_violations_index');
        }

        return null;
    }

    /**
     * Extracts grid pagination, sorting, and filters from the HTTP Request.
     */
    private function buildSearchCriteria(Request $request, string $defaultOrderBy = 'id', string $defaultOrderWay = 'desc', int $defaultLimit = 10): SearchCriteria
    {
        $query = $request->query->all();

        return new SearchCriteria(
            $query['filters'] ?? [],
            $query['orderBy'] ?? $defaultOrderBy,
            $query['orderWay'] ?? $defaultOrderWay,
            (int) ($query['offset'] ?? 0),
            (int) ($query['limit'] ?? $defaultLimit)
        );
    }
}
