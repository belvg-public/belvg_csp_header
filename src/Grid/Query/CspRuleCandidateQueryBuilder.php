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
            // Bootstrap badge colour for the risk score. Thresholds mirror
            // Belvg\CspHeader\Service\RiskScorer::level() (critical/high/medium/low).
            ->addSelect(
                "CASE
                    WHEN c.risk_score >= 70 THEN 'danger'
                    WHEN c.risk_score >= 45 THEN 'warning'
                    WHEN c.risk_score >= 20 THEN 'info'
                    ELSE 'success'
                END AS risk_badge_type"
            )
            ->from($this->dbPrefix . 'belvg_csp_rule_candidate', 'c');

        $this->applyFilters($qb, $searchCriteria);

        // Doctrine's orderBy() does not escape identifiers, so the column/direction
        // coming from the request must be validated against a whitelist to avoid SQLi.
        $qb->orderBy('c.' . $this->resolveOrderColumn($searchCriteria), $this->resolveOrderWay($searchCriteria));

        $qb->setFirstResult((int) $searchCriteria->getOffset());

        if (null !== $searchCriteria->getLimit()) {
            $qb->setMaxResults((int) $searchCriteria->getLimit());
        }

        return $qb;
    }

    public function getCountQueryBuilder(SearchCriteriaInterface $searchCriteria): QueryBuilder
    {
        $qb = $this->connection->createQueryBuilder()
            ->select('COUNT(c.id)')
            ->from($this->dbPrefix . 'belvg_csp_rule_candidate', 'c');

        $this->applyFilters($qb, $searchCriteria);

        return $qb;
    }

    /**
     * Applies the supported candidate filters (status, min_risk) as bound,
     * validated parameters. Powers the "high-risk pending" preset.
     */
    private function applyFilters(QueryBuilder $qb, SearchCriteriaInterface $searchCriteria): void
    {
        $filters = $searchCriteria->getFilters();

        if (!empty($filters['status']) && in_array($filters['status'], ['pending', 'approved', 'rejected'], true)) {
            $qb->andWhere('c.status = :status')->setParameter('status', $filters['status']);
        }

        if (isset($filters['min_risk']) && is_numeric($filters['min_risk'])) {
            $qb->andWhere('c.risk_score >= :min_risk')->setParameter('min_risk', (int) $filters['min_risk']);
        }
    }

    private function resolveOrderColumn(SearchCriteriaInterface $searchCriteria): string
    {
        $allowed = ['id', 'directive', 'value', 'occurrences', 'risk_score', 'status'];
        $orderBy = (string) $searchCriteria->getOrderBy();
        $column = strpos($orderBy, '.') !== false ? substr(strrchr($orderBy, '.'), 1) : $orderBy;

        return in_array($column, $allowed, true) ? $column : 'id';
    }

    private function resolveOrderWay(SearchCriteriaInterface $searchCriteria): string
    {
        return strtoupper((string) $searchCriteria->getOrderWay()) === 'DESC' ? 'DESC' : 'ASC';
    }
}
