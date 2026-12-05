<?php
/**
 * Cash on delivery per product: products.cod_available (1 = COD allowed, the default for every product).
 * When a cart holds a product with COD off, checkout hides Cash on Delivery and the customer pays online.
 * Safe to re-run.
 */
declare(strict_types=1);

return function (PDO $pdo): void {
    $st = $pdo->prepare('SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?');
    $st->execute(['products', 'cod_available']);
    if (!(int) $st->fetchColumn()) {
        $pdo->exec('ALTER TABLE products ADD COLUMN cod_available TINYINT(1) NOT NULL DEFAULT 1 AFTER requires_prescription');
    }
};
