CREATE TABLE IF NOT EXISTS `_DB_PREFIX_belvg_csp_violation` (
                                                                `id` INT AUTO_INCREMENT PRIMARY KEY,

                                                                `directive` VARCHAR(64) NOT NULL,
                                                                `blocked_uri` VARCHAR(255) NOT NULL,
                                                                `document_uri` VARCHAR(255) NOT NULL,

                                                                `page_type` VARCHAR(64) DEFAULT NULL,
                                                                `context` VARCHAR(32) DEFAULT NULL,
                                                                `user_agent_hash` VARCHAR(64) DEFAULT NULL,

                                                                `occurrences` INT UNSIGNED NOT NULL DEFAULT 1,

                                                                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                                                                `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

                                                                UNIQUE KEY `uniq_violation` (`directive`, `blocked_uri`, `document_uri`),
                                                                KEY `idx_directive` (`directive`),
                                                                KEY `idx_updated_at` (`updated_at`)
) ENGINE=_MYSQL_ENGINE_ DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;


CREATE TABLE IF NOT EXISTS `_DB_PREFIX_belvg_csp_rule_candidate` (
                                                                     `id` INT AUTO_INCREMENT PRIMARY KEY,

                                                                     `directive` VARCHAR(64) NOT NULL,
                                                                     `value` VARCHAR(512) NOT NULL,

                                                                     `occurrences` INT UNSIGNED NOT NULL DEFAULT 1,
                                                                     `pages` INT UNSIGNED NOT NULL DEFAULT 1,

                                                                     `first_seen` DATETIME NOT NULL,
                                                                     `last_seen` DATETIME NOT NULL,

                                                                     `context` VARCHAR(32) DEFAULT NULL,

                                                                     `risk_score` INT UNSIGNED NOT NULL DEFAULT 0,

                                                                     `status` ENUM('pending', 'approved', 'rejected') DEFAULT 'pending',

                                                                     UNIQUE KEY `uniq_candidate` (`directive`, `value`, `context`),
                                                                     KEY `idx_status` (`status`),
                                                                     KEY `idx_directive` (`directive`)
) ENGINE=_MYSQL_ENGINE_ DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;


CREATE TABLE IF NOT EXISTS `_DB_PREFIX_belvg_csp_rule` (
                                                           `id` INT AUTO_INCREMENT PRIMARY KEY,

                                                           `directive` VARCHAR(64) NOT NULL,
                                                           `allowed_domain` VARCHAR(255) NOT NULL,

                                                           `source` ENUM('manual', 'candidate') NOT NULL DEFAULT 'candidate',

                                                           `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

                                                           UNIQUE KEY `uniq_rule` (`directive`, `allowed_domain`),
                                                           KEY `idx_directive` (`directive`),
                                                           KEY `idx_source` (`source`)
) ENGINE=_MYSQL_ENGINE_ DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
