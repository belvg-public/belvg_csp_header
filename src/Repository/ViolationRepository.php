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

class ViolationRepository
{
    private const TABLE = 'belvg_csp_violation';

    /**
     * @return array<string, mixed>|null
     */
    public function findById(int $id): ?array
    {
        $row = \Db::getInstance()->getRow(
            'SELECT directive, blocked_uri FROM `' . _DB_PREFIX_ . self::TABLE . '` WHERE id = ' . $id
        );

        return $row ?: null;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function findByDirective(string $directive): array
    {
        return \Db::getInstance()->executeS(
            'SELECT id, blocked_uri FROM `' . _DB_PREFIX_ . self::TABLE . '`
             WHERE directive = "' . pSQL($directive) . '"'
        ) ?: [];
    }

    /**
     * Records a violation, aggregating occurrences on the unique key.
     */
    public function record(string $directive, string $blockedUri, string $documentUri, string $userAgentHash): void
    {
        $db = \Db::getInstance();
        $now = date('Y-m-d H:i:s');

        $db->insert(
            self::TABLE,
            [
                'directive' => pSQL($directive),
                'blocked_uri' => pSQL($blockedUri),
                'document_uri' => pSQL($documentUri),
                'user_agent_hash' => pSQL($userAgentHash),
                'occurrences' => 1,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            false,
            true,
            \Db::INSERT_IGNORE
        );

        if ($db->Affected_Rows() === 0) {
            $db->update(
                self::TABLE,
                [
                    'user_agent_hash' => pSQL($userAgentHash),
                    'occurrences' => ['type' => 'sql', 'value' => 'occurrences + 1'],
                    'updated_at' => $now,
                ],
                'directive = "' . pSQL($directive) . '"
                 AND blocked_uri = "' . pSQL($blockedUri) . '"
                 AND document_uri = "' . pSQL($documentUri) . '"'
            );
        }
    }

    public function deleteById(int $id): bool
    {
        return (bool) \Db::getInstance()->delete(self::TABLE, 'id = ' . $id);
    }

    /**
     * @param int[] $ids
     */
    public function deleteByIds(array $ids): void
    {
        $ids = array_filter(array_map('intval', $ids));
        if (empty($ids)) {
            return;
        }

        \Db::getInstance()->execute(
            'DELETE FROM `' . _DB_PREFIX_ . self::TABLE . '` WHERE id IN (' . implode(',', $ids) . ')'
        );
    }

    public function deleteByDirectiveAndBlockedUri(string $directive, string $blockedUri): void
    {
        \Db::getInstance()->delete(
            self::TABLE,
            'directive = "' . pSQL($directive) . '" AND blocked_uri = "' . pSQL($blockedUri) . '"'
        );
    }

    public function truncate(): bool
    {
        // TRUNCATE fully empties the table and resets the auto-increment.
        return (bool) \Db::getInstance()->execute('TRUNCATE TABLE `' . _DB_PREFIX_ . self::TABLE . '`');
    }

    /**
     * Counts violation logs last updated more than $days days ago.
     */
    public function countOlderThan(int $days): int
    {
        $days = max(0, $days);

        return (int) \Db::getInstance()->getValue(
            'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . self::TABLE . '`
             WHERE updated_at < DATE_SUB(NOW(), INTERVAL ' . $days . ' DAY)'
        );
    }

    /**
     * Deletes violation logs last updated more than $days days ago.
     *
     * @return int number of rows removed
     */
    public function deleteOlderThan(int $days): int
    {
        $days = max(0, $days);
        $db = \Db::getInstance();

        $db->execute(
            'DELETE FROM `' . _DB_PREFIX_ . self::TABLE . '`
             WHERE updated_at < DATE_SUB(NOW(), INTERVAL ' . $days . ' DAY)'
        );

        return (int) $db->Affected_Rows();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getAllForExport(): array
    {
        return \Db::getInstance()->executeS(
            'SELECT id, directive, blocked_uri, document_uri, occurrences, updated_at
             FROM `' . _DB_PREFIX_ . self::TABLE . '` ORDER BY id DESC'
        ) ?: [];
    }
}
