<?php
/**
 * Contact form (Contact page): messages from visitors, answered in Admin → Contact messages.
 * The visitor gets a confirmation email; the shop's contact email gets a copy. Permission contact_messages.*.
 * Safe to re-run.
 */
declare(strict_types=1);

return function (PDO $pdo): void {
    $pdo->exec("CREATE TABLE IF NOT EXISTS contact_messages (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        name VARCHAR(100) NOT NULL,
        email VARCHAR(190) NOT NULL,
        phone VARCHAR(20) NOT NULL,
        message TEXT NOT NULL,
        status ENUM('new','read','replied','closed') NOT NULL DEFAULT 'new',
        admin_note VARCHAR(1000) NULL,
        user_id BIGINT UNSIGNED NULL,
        ip VARCHAR(45) NULL,
        user_agent VARCHAR(255) NULL,
        handled_by BIGINT UNSIGNED NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
        KEY idx_contact_status (status, id),
        KEY idx_contact_email (email)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    Permission::sync($pdo);
};
