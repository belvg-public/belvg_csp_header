<?php
/**
 * BelVG CSP Manager
 *
 * @author    Pavel Novitsky <pavel@belvg.com>
 * @copyright Since 2026 BelVG
 * @license   https://opensource.org/licenses/AFL-3.0 Academic Free License 3.0 (AFL-3.0)
 */

declare(strict_types=1);

namespace Belvg\CspHeader\Service;

if (!defined('_PS_VERSION_')) {
    exit;
}

class CspRuleCandidateBuilder
{
    /**
     * Upserts a CSP rule candidate based on detected violations.
     *
     * @param string $directive
     * @param string $value
     * @param string|null $context
     *
     * @return void
     */
    public function upsert(string $directive, string $value, ?string $context = null): void
    {
        $db = \Db::getInstance();
        $table = _DB_PREFIX_ . 'belvg_csp_rule_candidate';
        $now = \date('Y-m-d H:i:s');

        // check existing candidate
        $existing = $db->getRow('
            SELECT * FROM `' . $table . '`
            WHERE directive = "' . pSQL($directive) . '"
              AND value = "' . pSQL($value) . '"
              AND (context <=> ' . ($context ? '"' . pSQL($context) . '"' : 'NULL') . ')
        ');

        if ($existing) {
            $db->execute('
                UPDATE `' . $table . '`
                SET occurrences = occurrences + 1,
                    last_seen = "' . $now . '"
                WHERE id = ' . (int) $existing['id']
            );

            return;
        }

        $db->insert('belvg_csp_rule_candidate', [
            'directive' => pSQL($directive),
            'value' => pSQL($value),
            'context' => pSQL($context),
            'occurrences' => 1,
            'pages' => 1,
            'first_seen' => $now,
            'last_seen' => $now,
            'risk_score' => 0, // @TODO: define risk scoring logic
            'status' => 'pending',
        ]);
    }
}
