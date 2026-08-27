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
    private const TABLE = 'belvg_csp_rule';

    /**
     * Fetches and formats the approved CSP rules from the database.
     *
     * @return array<string, string[]>
     *
     * @throws \PrestaShopDatabaseException|\PrestaShopException
     */
    public function getApprovedRules(): array
    {
        $rules = \Db::getInstance()->executeS(
            'SELECT directive, allowed_domain FROM `' . _DB_PREFIX_ . self::TABLE . '`'
        );

        $formatted = [];
        if (!empty($rules)) {
            foreach ($rules as $rule) {
                $formatted[$rule['directive']][] = $rule['allowed_domain'];
            }
        }

        return $formatted;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findById(int $id): ?array
    {
        $row = \Db::getInstance()->getRow(
            'SELECT directive, allowed_domain FROM `' . _DB_PREFIX_ . self::TABLE . '` WHERE id = ' . $id
        );

        return $row ?: null;
    }

    /**
     * Inserts a whitelist rule, ignoring duplicates (uniq_rule).
     */
    public function insert(string $directive, string $allowedDomain, string $source): void
    {
        \Db::getInstance()->insert(
            self::TABLE,
            [
                'directive' => pSQL($directive),
                'allowed_domain' => pSQL($allowedDomain),
                'source' => pSQL($source),
            ],
            false,
            true,
            \Db::INSERT_IGNORE
        );
    }

    public function deleteById(int $id): bool
    {
        return (bool) \Db::getInstance()->delete(self::TABLE, 'id = ' . $id);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getAllForExport(): array
    {
        return \Db::getInstance()->executeS(
            'SELECT id, directive, allowed_domain, source, created_at
             FROM `' . _DB_PREFIX_ . self::TABLE . '` ORDER BY id DESC'
        ) ?: [];
    }
}
