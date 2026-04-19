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

        $orderBy = $searchCriteria->getOrderBy();
        $orderBy = strpos($orderBy, '.') === false ? 'v.' . $orderBy : $orderBy;

        $qb->orderBy($orderBy, $searchCriteria->getOrderWay());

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
}
