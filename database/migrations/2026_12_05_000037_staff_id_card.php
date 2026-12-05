<?php
/**
 * Staff ID card: designation (job title, e.g. "Pharmacist") and blood group on user accounts.
 * Both are shown on the printable ID card (Admin → My profile / Employees). Safe to re-run.
 */
declare(strict_types=1);

return function (PDO $pdo): void {
    $has = static fn(string $c) => (bool) $pdo->query("SHOW COLUMNS FROM users LIKE " . $pdo->quote($c))->fetch();
    if (!$has('designation')) {
        $pdo->exec("ALTER TABLE users ADD COLUMN designation VARCHAR(100) NULL AFTER avatar");
    }
    if (!$has('blood_group')) {
        $pdo->exec("ALTER TABLE users ADD COLUMN blood_group VARCHAR(3) NULL AFTER designation");
    }
};
