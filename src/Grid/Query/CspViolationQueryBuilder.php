<?php
/**
 * BelVG CSP Manager
 *
 * @author    Pavel Novitsky <pavel@belvg.com>
 * @copyright Since 2026 BelVG
 * @license   https://opensource.org/licenses/AFL-3.0 Academic Free License 3.0 (AFL-3.0)
 */

declare(strict_types=1);

namespace Belvg\CspHeader\Grid\Query;

use Doctrine\DBAL\Query\QueryBuilder;
use PrestaShop\PrestaShop\Core\Grid\Query\AbstractDoctrineQueryBuilder;
use PrestaShop\PrestaShop\Core\Grid\Search\SearchCriteriaInterface;

if (!defined('_PS_VERSION_')) {
    exit;
}

class CspViolationQueryBuilder extends AbstractDoctrineQueryBuilder
{
    public function getSearchQueryBuilder(SearchCriteriaInterface $searchCriteria): QueryBuilder
    {
        $qb = $this->connection->createQueryBuilder()
            ->select('v.id, v.directive, v.blocked_uri, v.document_uri, v.occurrences, v.updated_at')
            ->from($this->dbPrefix . 'belvg_csp_violation', 'v');

        // Doctrine's orderBy() does not escape identifiers, so the column/direction
        // coming from the request must be validated against a whitelist to avoid SQLi.
        $qb->orderBy('v.' . $this->resolveOrderColumn($searchCriteria), $this->resolveOrderWay($searchCriteria));

        $qb->setFirstResult((int) $searchCriteria->getOffset());

        if (null !== $searchCriteria->getLimit()) {
            $qb->setMaxResults((int) $searchCriteria->getLimit());
        }

        return $qb;
    }

    public function getCountQueryBuilder(SearchCriteriaInterface $searchCriteria): QueryBuilder
    {
        return $this->connection->createQueryBuilder()
            ->select('COUNT(v.id)')
            ->from($this->dbPrefix . 'belvg_csp_violation', 'v');
    }

    private function resolveOrderColumn(SearchCriteriaInterface $searchCriteria): string
    {
        $allowed = ['id', 'directive', 'blocked_uri', 'document_uri', 'occurrences', 'updated_at'];
        $orderBy = (string) $searchCriteria->getOrderBy();
        // Accept both "column" and "alias.column" forms coming from the grid.
        $column = strpos($orderBy, '.') !== false ? substr(strrchr($orderBy, '.'), 1) : $orderBy;

        return in_array($column, $allowed, true) ? $column : 'id';
    }

    private function resolveOrderWay(SearchCriteriaInterface $searchCriteria): string
    {
        return strtoupper((string) $searchCriteria->getOrderWay()) === 'ASC' ? 'ASC' : 'DESC';
    }
}
