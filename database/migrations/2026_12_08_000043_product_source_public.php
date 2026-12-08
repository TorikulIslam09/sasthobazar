<?php
/**
 * The product source (supplier name + note of an "external" product) can be shown to customers in the Sourcing tab
 * of the product page. source_public = 1 shows it (the default), 0 keeps it for staff only. The supplier reference
 * (source_ref) is never shown. Safe to re-run.
 */
declare(strict_types=1);

return function (PDO $pdo): void {
    if (!$pdo->query("SHOW COLUMNS FROM products LIKE 'source_public'")->fetch()) {
        $pdo->exec('ALTER TABLE products ADD COLUMN source_public TINYINT(1) NOT NULL DEFAULT 1 AFTER source_notes');
    }
};
