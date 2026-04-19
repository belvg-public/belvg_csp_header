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

class CspRuleCandidateQueryBuilder extends AbstractDoctrineQueryBuilder
{
    public function getSearchQueryBuilder(SearchCriteriaInterface $searchCriteria): QueryBuilder
    {
        $qb = $this->connection->createQueryBuilder()
            ->select('c.id, c.directive, c.value, c.occurrences, c.risk_score, c.status')
            ->from($this->dbPrefix . 'belvg_csp_rule_candidate', 'c')
            ->orderBy($searchCriteria->getOrderBy(), $searchCriteria->getOrderWay());

        $qb->setFirstResult((int) $searchCriteria->getOffset());

        if (null !== $searchCriteria->getLimit()) {
            $qb->setMaxResults((int) $searchCriteria->getLimit());
        }

        return $qb;
    }

    public function getCountQueryBuilder(SearchCriteriaInterface $searchCriteria): QueryBuilder
    {
        return $this->connection->createQueryBuilder()
            ->select('COUNT(c.id)')
            ->from($this->dbPrefix . 'belvg_csp_rule_candidate', 'c');
    }
}
