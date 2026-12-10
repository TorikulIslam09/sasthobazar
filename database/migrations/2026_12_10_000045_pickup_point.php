<?php
/**
 * Where the courier collects a seller's parcel.
 *  vendors.pickup_at   seller (default) = the seller's own pickup address; main = the company's main address
 *                      (for sellers who hand their stock to the company warehouse).
 *  shipments.pickup_at NULL = follow the seller's setting; seller / main = admin chose for this one parcel.
 * Safe to re-run.
 */
declare(strict_types=1);

return function (PDO $pdo): void {
    if (!$pdo->query("SHOW COLUMNS FROM vendors LIKE 'pickup_at'")->fetch()) {
        $pdo->exec("ALTER TABLE vendors ADD COLUMN pickup_at ENUM('seller','main') NOT NULL DEFAULT 'seller' AFTER pickup_phone");
    }
    if (!$pdo->query("SHOW COLUMNS FROM shipments LIKE 'pickup_at'")->fetch()) {
        $pdo->exec("ALTER TABLE shipments ADD COLUMN pickup_at ENUM('seller','main') NULL AFTER delivery_option");
    }
};
