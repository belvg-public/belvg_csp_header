<?php
/**
 * BelVG CSP Manager
 *
 * @author    Pavel Novitsky <pavel@belvg.com>
 * @copyright Since 2026 BelVG
 * @license   https://opensource.org/licenses/AFL-3.0 Academic Free License 3.0 (AFL-3.0)
 */

declare(strict_types=1);

namespace Belvg\CspHeader\Repository;

if (!defined('_PS_VERSION_')) {
    exit;
}

class CspRuleRepository
{
    /**
     * Fetches and formats the approved CSP rules from the database.
     *
     * @return array
     *
     * @throws \PrestaShopDatabaseException|\PrestaShopException
     */
    public function getApprovedRules(): array
    {
        $rules = \Db::getInstance()->executeS(
            'SELECT directive, allowed_domain FROM `' . _DB_PREFIX_ . 'belvg_csp_rule`'
        );

        $formatted = [];
        if (!empty($rules)) {
            foreach ($rules as $rule) {
                $formatted[$rule['directive']][] = $rule['allowed_domain'];
            }
        }

        return $formatted;
    }
}
