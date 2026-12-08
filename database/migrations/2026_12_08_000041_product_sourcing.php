<?php
/**
 * "Sourcing" text of a product: where it comes from (importer, country, authorised distributor, how it is stored).
 * Customers read it in the Sourcing tab on the product page; it is written in the admin product form.
 * Not the same as source_type / source_name / source_ref / source_notes, which stay internal. Safe to re-run.
 */
declare(strict_types=1);

return function (PDO $pdo): void {
    $has = $pdo->query("SHOW COLUMNS FROM products LIKE 'sourcing_info'")->fetch();
    if (!$has) {
        $pdo->exec('ALTER TABLE products ADD COLUMN sourcing_info TEXT NULL AFTER description');
    }
};
