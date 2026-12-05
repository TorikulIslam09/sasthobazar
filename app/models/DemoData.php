<?php
declare(strict_types=1);

/**
 * "Remove demo data" (Settings → Backup, super admin only).
 * Clears test orders / customers / products / ... before going live, in the order the foreign keys need.
 * Shop setup is never touched: settings, pages, menus, banners, roles, staff, categories, brands, locations,
 * couriers, shipping rates, product types, email templates.
 * A full database backup is taken first; uploaded files (product photos, prescriptions) stay on disk.
 */
final class DemoData
{
    /** group => tables counted on the page. "needs": groups that must go with it (foreign keys). */
    public const GROUPS = [
        'orders'     => ['icon' => 'bi-bag', 'needs' => [], 'tables' => ['orders', 'order_items', 'payments', 'refunds', 'shipments', 'fin_cod_collections', 'vendor_wallet_transactions', 'vendor_payouts']],
        'customers'  => ['icon' => 'bi-people', 'needs' => ['orders'], 'tables' => ['users:customer', 'addresses', 'carts', 'wishlists', 'reviews', 'prescriptions']],
        'products'   => ['icon' => 'bi-capsule', 'needs' => ['purchasing'], 'tables' => ['products', 'product_variants', 'product_images', 'inventory_batches', 'stock_movements']],
        'purchasing' => ['icon' => 'bi-truck', 'needs' => [], 'tables' => ['purchase_orders', 'grns', 'suppliers']],
        'sellers'    => ['icon' => 'bi-shop', 'needs' => ['orders', 'purchasing'], 'tables' => []],
        'finance'    => ['icon' => 'bi-cash-stack', 'needs' => [], 'tables' => ['account_entries', 'fin_transactions', 'fin_investments', 'fin_investors']],
        'messages'   => ['icon' => 'bi-chat-left-text', 'needs' => [], 'tables' => ['support_tickets', 'contact_messages', 'notifications', 'message_logs']],
        'logs'       => ['icon' => 'bi-journal-text', 'needs' => [], 'tables' => ['audit_logs', 'rate_limits', 'otp_codes']],
    ];

    private static function db(): Database
    {
        return Database::getInstance();
    }

    /** Row count per table of each group (for the page). */
    public static function counts(): array
    {
        $db = self::db();
        $out = [];
        foreach (self::GROUPS as $g => $def) {
            foreach ($def['tables'] as $t) {
                if ($t === 'users:customer') {
                    $out[$g]['users'] = (int) $db->fetchColumn("SELECT COUNT(*) FROM users WHERE user_type = 'customer'");
                } else {
                    $out[$g][$t] = (int) $db->fetchColumn('SELECT COUNT(*) FROM `' . $t . '`');
                }
            }
        }
        return $out;
    }

    /** Sellers that can be removed, with their product counts. */
    public static function sellers(): array
    {
        return self::db()->fetchAll(
            'SELECT v.id, v.shop_name, v.status, u.name AS owner,
                    (SELECT COUNT(*) FROM products p WHERE p.vendor_id = v.id) AS products
               FROM vendors v JOIN users u ON u.id = v.user_id ORDER BY v.id'
        );
    }

    /** Chosen groups plus the groups they need. */
    public static function expand(array $groups, array $sellerIds): array
    {
        $groups = array_values(array_intersect(array_keys(self::GROUPS), $groups));
        if ($sellerIds && !in_array('sellers', $groups, true)) {
            $groups[] = 'sellers';
        }
        if (!$sellerIds) {
            $groups = array_values(array_diff($groups, ['sellers']));
        }
        do {
            $before = count($groups);
            foreach ($groups as $g) {
                $groups = array_values(array_unique(array_merge($groups, self::GROUPS[$g]['needs'])));
            }
        } while (count($groups) !== $before);
        return $groups;
    }

    /**
     * Delete the chosen groups in one transaction. Returns rows removed per table.
     * @param int[] $sellerIds sellers to remove (group "sellers")
     */
    public static function wipe(array $groups, array $sellerIds): array
    {
        $groups = self::expand($groups, $sellerIds);
        $has = static fn(string $g): bool => in_array($g, $groups, true);
        $done = [];
        $db = self::db();
        $run = static function (string $label, string $sql, array $params = []) use ($db, &$done): void {
            $n = $db->query($sql, $params)->rowCount();
            $done[$label] = ($done[$label] ?? 0) + $n;
        };

        $db->transaction(static function () use ($has, $run, $sellerIds, $db): void {
            if ($has('orders')) {
                $run('fin_transactions', "DELETE FROM fin_transactions WHERE source_type = 'cod'");
                $run('fin_cod_events', 'DELETE FROM fin_cod_events');
                $run('fin_cod_collections', 'DELETE FROM fin_cod_collections');
                $run('cod_settlements', 'DELETE FROM cod_settlements');
                $run('refunds', 'DELETE FROM refunds');
                $run('payments', 'DELETE FROM payments');
                $run('shipment_events', 'DELETE FROM shipment_events');
                $run('shipments', 'DELETE FROM shipments');
                $run('commissions', 'DELETE FROM commissions');
                $run('vendor_wallet_transactions', 'DELETE FROM vendor_wallet_transactions');
                $run('vendor_payouts', 'DELETE FROM vendor_payouts');
                $run('coupon_usages', 'DELETE FROM coupon_usages');
                $run('order_status_history', 'DELETE FROM order_status_history');
                $run('order_items', 'DELETE FROM order_items');
                $run('order_vendor_splits', 'DELETE FROM order_vendor_splits');
                $run('orders', 'DELETE FROM orders');
                $db->query('UPDATE vendor_wallets SET balance = 0, pending_balance = 0, total_earned = 0, total_withdrawn = 0');
                $db->query('UPDATE products SET sold_count = 0, updated_at = updated_at');
                $db->query('UPDATE coupons SET used_count = 0');
            }
            if ($has('customers')) {
                // addresses, carts, wishlists, reviews, prescriptions, tickets, notifications go with the user (ON DELETE CASCADE)
                foreach (['addresses', 'wishlists', 'reviews', 'prescriptions'] as $t) {
                    $run($t, "DELETE x FROM `{$t}` x JOIN users u ON u.id = x.user_id WHERE u.user_type = 'customer'");
                }
                $run('carts', "DELETE c FROM carts c LEFT JOIN users u ON u.id = c.user_id WHERE c.user_id IS NULL OR u.user_type = 'customer'");
                $run('users', "DELETE FROM users WHERE user_type = 'customer'");
            }
            if ($has('purchasing')) {
                $run('grn_items', 'DELETE FROM grn_items');
                $run('grns', 'DELETE FROM grns');
                $run('purchase_order_items', 'DELETE FROM purchase_order_items');
                $run('purchase_orders', 'DELETE FROM purchase_orders');
                $db->query('UPDATE inventory_batches SET supplier_id = NULL WHERE supplier_id IS NOT NULL');
                $run('suppliers', 'DELETE FROM suppliers');
            }
            if ($has('sellers') && $sellerIds) {
                $in = implode(',', array_map('intval', $sellerIds));
                $run('products', "DELETE FROM products WHERE vendor_id IN ({$in})");
                $userIds = array_map('intval', array_column($db->fetchAll("SELECT user_id FROM vendors WHERE id IN ({$in})"), 'user_id'));
                $run('vendors', "DELETE FROM vendors WHERE id IN ({$in})");
                if ($userIds) {
                    $run('users', "DELETE FROM users WHERE user_type = 'vendor' AND id IN (" . implode(',', $userIds) . ')');
                }
            }
            if ($has('products')) {
                foreach (['product_attributes', 'product_images', 'product_variants', 'stock_movements', 'inventory_batches', 'flash_sale_items', 'carts', 'wishlists', 'reviews'] as $t) {
                    $run($t, "DELETE FROM `{$t}` WHERE product_id IS NOT NULL");
                }
                $run('commission_rules', 'DELETE FROM commission_rules WHERE product_id IS NOT NULL');
                $run('products', 'DELETE FROM products');
            }
            if ($has('finance')) {
                $run('account_entries', 'DELETE FROM account_entries');
                $run('fin_transactions', 'DELETE FROM fin_transactions');
                $run('fin_investments', 'DELETE FROM fin_investments');
                $run('fin_investors', 'DELETE FROM fin_investors');
            }
            if ($has('messages')) {
                $run('support_ticket_replies', 'DELETE FROM support_ticket_replies');
                $run('support_tickets', 'DELETE FROM support_tickets');
                $run('contact_messages', 'DELETE FROM contact_messages');
                $run('notifications', 'DELETE FROM notifications');
                $run('message_logs', 'DELETE FROM message_logs');
            }
            if ($has('logs')) {
                $run('audit_logs', 'DELETE FROM audit_logs');
                $run('rate_limits', 'DELETE FROM rate_limits');
                $run('otp_codes', 'DELETE FROM otp_codes');
            }
            if ($has('customers') || $has('products')) {
                $db->query('UPDATE products p SET rating_count = (SELECT COUNT(*) FROM reviews r WHERE r.product_id = p.id),
                                                rating_avg = COALESCE((SELECT AVG(r.rating) FROM reviews r WHERE r.product_id = p.id), 0), updated_at = updated_at');
            }
        });
        // tidy the numbering (after the transaction: ALTER TABLE commits on its own); MySQL keeps it above the highest id left
        foreach (array_keys($done) as $t) {
            try {
                $db->query('ALTER TABLE `' . $t . '` AUTO_INCREMENT = 1');
            } catch (Throwable $e) {
                // not essential
            }
        }
        return array_filter($done);
    }
}
