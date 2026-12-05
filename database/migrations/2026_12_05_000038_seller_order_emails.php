<?php
/**
 * Seller order emails: adds the "Order update → vendor" template (Settings → Email templates).
 * The "New order → vendor" text is upgraded to the new default only if it was never edited. Safe to re-run.
 */
declare(strict_types=1);

return function (PDO $pdo): void {
    EmailTemplate::seed();
    EmailTemplate::all(); // upgrades unedited old default texts
};
