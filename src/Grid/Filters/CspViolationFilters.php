<?php
/**
 * BelVG CSP Manager
 *
 * @author    Pavel Novitsky <pavel@belvg.com>
 * @copyright Since 2026 BelVG
 * @license   https://opensource.org/licenses/AFL-3.0 Academic Free License 3.0 (AFL-3.0)
 */

declare(strict_types=1);

namespace Belvg\CspHeader\Grid\Filters;

use PrestaShop\PrestaShop\Core\Grid\Search\SearchCriteria;
use PrestaShop\PrestaShop\Core\Search\Filters;

if (!defined('_PS_VERSION_')) {
    exit;
}

class CspViolationFilters extends Filters
{
    /** @var string */
    protected $filterId = 'csp_violation';

    /**
     * Define the default pagination and sorting for the grid.
     */
    public static function getDefaults(): array
    {
        return [
            'limit' => 10,
            'offset' => 0,
            'orderBy' => 'id',
            'orderWay' => 'desc',
            'filters' => [],
        ];
    }

    public function getSearchCriteria(): SearchCriteria
    {
        return new SearchCriteria(
            $this->getFilters(),
            $this->getOrderBy() ?: 'id',
            $this->getOrderWay() ?: 'desc',
            (int) ($this->getOffset() ?: 0),
            (int) ($this->getLimit() ?: 10)
        );
    }
}
