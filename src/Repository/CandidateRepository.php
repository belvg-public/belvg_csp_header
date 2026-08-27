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

class CandidateRepository
{
    private const TABLE = 'belvg_csp_rule_candidate';

    /**
     * @return array<string, mixed>|null
     */
    public function findById(int $id): ?array
    {
        $row = \Db::getInstance()->getRow(
            'SELECT * FROM `' . _DB_PREFIX_ . self::TABLE . '` WHERE id = ' . $id
        );

        return $row ?: null;
    }

    /**
     * Upserts a candidate rule keyed by (directive, value, context).
     */
    public function upsert(string $directive, string $value, ?string $context = null, int $riskScore = 0): void
    {
        $db = \Db::getInstance();
        $now = date('Y-m-d H:i:s');

        $existing = $db->getRow(
            'SELECT id FROM `' . _DB_PREFIX_ . self::TABLE . '`
             WHERE directive = "' . pSQL($directive) . '"
               AND value = "' . pSQL($value) . '"
               AND (context <=> ' . ($context !== null ? '"' . pSQL($context) . '"' : 'NULL') . ')'
        );

        if ($existing) {
            $db->update(
                self::TABLE,
                [
                    'occurrences' => ['type' => 'sql', 'value' => 'occurrences + 1'],
                    'last_seen' => $now,
                    // Backfill/refresh the score so candidates created before scoring existed
                    // get a real value as they recur (it's a pure function of directive+value).
                    'risk_score' => $riskScore,
                ],
                'id = ' . (int) $existing['id']
            );

            return;
        }

        $db->insert(self::TABLE, [
            'directive' => pSQL($directive),
            'value' => pSQL($value),
            // Store a real NULL (not '') so the <=> NULL lookup above matches on the next hit.
            'context' => $context !== null ? pSQL($context) : ['type' => 'sql', 'value' => 'NULL'],
            'occurrences' => 1,
            'pages' => 1,
            'first_seen' => $now,
            'last_seen' => $now,
            'risk_score' => $riskScore,
            'status' => 'pending',
        ]);
    }

    public function updateStatus(int $id, string $status): bool
    {
        return (bool) \Db::getInstance()->update(
            self::TABLE,
            ['status' => pSQL($status)],
            'id = ' . $id
        );
    }

    /**
     * @param int[] $ids
     *
     * @return int number of candidates updated
     */
    public function rejectByIds(array $ids): int
    {
        $ids = array_filter(array_map('intval', $ids));
        if (empty($ids)) {
            return 0;
        }

        \Db::getInstance()->update(
            self::TABLE,
            ['status' => 'rejected'],
            'id IN (' . implode(',', $ids) . ')'
        );

        return count($ids);
    }

    public function updateStatusByDirectiveValue(string $directive, string $value, string $status): void
    {
        \Db::getInstance()->update(
            self::TABLE,
            ['status' => pSQL($status)],
            'directive = "' . pSQL($directive) . '" AND value = "' . pSQL($value) . '"'
        );
    }
}
