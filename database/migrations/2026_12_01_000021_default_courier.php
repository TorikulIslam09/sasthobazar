<?php
/**
 * Default courier (Admin → Couriers → "Make default"): shown first and pre-selected when booking a shipment.
 * Setting courier.default_courier = courier code. Starts as Pathao. Safe to re-run.
 */
declare(strict_types=1);

return function (PDO $pdo): void {
    $pdo->prepare("INSERT IGNORE INTO settings (`group`, `key`, `value`, `type`, `label`, `is_public`) VALUES ('courier', 'default_courier', 'pathao', 'string', 'Default courier', 0)")->execute();
};
