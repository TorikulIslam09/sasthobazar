<?php
/**
 * Welcome email for new employees (staff accounts): adds its default text to Settings → Email templates.
 * Inserts only templates that have no row yet, so text the admin edited is kept. Safe to re-run.
 */
declare(strict_types=1);

return function (PDO $pdo): void {
    EmailTemplate::seed();
};
