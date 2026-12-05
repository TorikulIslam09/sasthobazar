<?php
/**
 * Email templates: the text of every automatic email (welcome customer / vendor, order emails, vendor & admin
 * new-order emails, shop status, contact confirmation) is edited by the super admin in Settings → Email templates.
 * Filled with the default Bangla + English text. Safe to re-run.
 */
declare(strict_types=1);

return function (PDO $pdo): void {
    $pdo->exec("CREATE TABLE IF NOT EXISTS email_templates (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        event_key VARCHAR(40) NOT NULL,
        subject_bn VARCHAR(200) NOT NULL DEFAULT '',
        subject_en VARCHAR(200) NOT NULL DEFAULT '',
        body_bn TEXT NULL,
        body_en TEXT NULL,
        button_bn VARCHAR(60) NOT NULL DEFAULT '',
        button_en VARCHAR(60) NOT NULL DEFAULT '',
        updated_by BIGINT UNSIGNED NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY uq_email_tpl_event (event_key)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    EmailTemplate::seed();
};
