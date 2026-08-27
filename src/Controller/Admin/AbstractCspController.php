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

use PrestaShop\PrestaShop\Core\Grid\Search\SearchCriteria;
use PrestaShopBundle\Controller\Admin\PrestaShopAdminController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * Shared plumbing for the three CSP admin grids (violations, rules, candidates):
 * CSRF validation and request → SearchCriteria mapping.
 */
abstract class AbstractCspController extends PrestaShopAdminController
{
    protected const CSRF_TOKEN_ID = 'belvg_csp_action';

    /**
     * Validates the CSRF token from the request.
     * Returns a RedirectResponse to $fallbackRoute if invalid, or null if valid.
     */
    protected function validateCsrfOrRedirect(Request $request, string $fallbackRoute): ?Response
    {
        $token = $request->request->get('_token');

        if (!$this->isCsrfTokenValid(self::CSRF_TOKEN_ID, $token)) {
            $this->addFlash('error', 'Invalid CSRF token. Action aborted for security reasons.');

            return $this->redirectToRoute($fallbackRoute);
        }

        return null;
    }

    /**
     * Extracts grid pagination, sorting, and filters from the HTTP Request.
     */
    protected function buildSearchCriteria(
        Request $request,
        string $defaultOrderBy = 'id',
        string $defaultOrderWay = 'desc',
        int $defaultLimit = 10
    ): SearchCriteria {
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
