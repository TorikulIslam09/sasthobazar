<?php
/**
 * Admin → Vendors → Add vendor: new permission vendors.create (super admins have every permission anyway).
 * Roles that could already edit vendors also get it. Safe to re-run.
 */
declare(strict_types=1);

return function (PDO $pdo): void {
    Permission::sync($pdo);
    $pdo->exec("INSERT IGNORE INTO role_permissions (role_id, permission_id)
                SELECT rp.role_id, pc.id FROM role_permissions rp
                  JOIN permissions pe ON pe.id = rp.permission_id AND pe.`key` = 'vendors.edit'
                  JOIN permissions pc ON pc.`key` = 'vendors.create'");
};
