<?php
/**
 * Variant option groups (Size, Color, ...):
 *  products.variant_options  JSON list of groups: [{name_en, name_bn, style: button|color, values: [{en, bn, hex}]}]
 *  product_variants.options  JSON list of the variant's value per group (English value), e.g. ["16FR", "Red"]
 * Products without groups keep working as before (their variant names are shown as one chip group).
 * Safe to re-run.
 */
declare(strict_types=1);

return function (PDO $pdo): void {
    $st = $pdo->prepare('SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?');
    $st->execute(['products', 'variant_options']);
    if (!(int) $st->fetchColumn()) {
        $pdo->exec('ALTER TABLE products ADD COLUMN variant_options TEXT NULL AFTER has_variants');
    }
    $st->execute(['product_variants', 'options']);
    if (!(int) $st->fetchColumn()) {
        $pdo->exec('ALTER TABLE product_variants ADD COLUMN options VARCHAR(500) NULL AFTER name_bn');
    }
};
