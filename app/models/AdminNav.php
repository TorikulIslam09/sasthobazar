<?php
declare(strict_types=1);

/**
 * Live numbers for the admin top bar and sidebar, plus the quick search (Ctrl+K).
 *   badges()  module => [count, colour] for the sidebar (things waiting for someone), only for modules the user can see
 *   today()   today's sales total + order count (orders.view)
 *   search()  orders / products / customers / chats matching a text, permission-aware
 * badges() + today() are cached in the session for 60 seconds so every page load does not run the counts again;
 * the top bar refreshes them every minute through /admin/pulse.
 */
final class AdminNav
{
    private const TTL = 60;

    private static function db(): Database
    {
        return Database::getInstance();
    }

    private static function count(string $sql, array $p = []): int
    {
        try {
            return (int) self::db()->fetchColumn($sql, $p);
        } catch (Throwable $e) {
            return 0; // a table not migrated yet must never break the panel
        }
    }

    /** @return array{badges: array<string, array{0: int, 1: string}>, today: ?array} */
    public static function pulse(bool $fresh = false): array
    {
        $key = '_admin_pulse_' . (int) Auth::id();
        $c = $_SESSION[$key] ?? null;
        if (!$fresh && is_array($c) && ($c['at'] ?? 0) > time() - self::TTL) {
            return $c['data'];
        }
        $data = ['badges' => self::computeBadges(), 'today' => self::computeToday()];
        $_SESSION[$key] = ['at' => time(), 'data' => $data];
        return $data;
    }

    public static function badges(): array
    {
        return self::pulse()['badges'];
    }

    public static function today(): ?array
    {
        return self::pulse()['today'];
    }

    private static function computeBadges(): array
    {
        $b = [];
        $add = static function (string $module, int $n, string $colour) use (&$b): void {
            if ($n > 0 && can($module . '.view')) {
                $b[$module] = [$n, $colour];
            }
        };
        $add('orders', self::count("SELECT COUNT(*) FROM orders WHERE status = 'pending'"), 'danger');
        $add('prescriptions', self::count("SELECT COUNT(*) FROM orders WHERE status = 'prescription_review'"), 'warning');
        $add('ai_chat', self::count("SELECT COUNT(*) FROM ai_conversations WHERE status = 'open' AND needs_staff = 1"), 'danger');
        $add('support', self::count("SELECT COUNT(*) FROM support_tickets WHERE status IN ('open','in_progress')"), 'warning');
        $add('contact_messages', self::count("SELECT COUNT(*) FROM contact_messages WHERE status = 'new'"), 'info');
        $add('reviews', self::count("SELECT COUNT(*) FROM reviews WHERE status = 'pending'"), 'info');
        $add('refunds', self::count("SELECT COUNT(*) FROM refunds WHERE status = 'requested'"), 'warning');
        if (can('products.approve')) { // seller products waiting for approval
            $add('products', self::count("SELECT COUNT(*) FROM products WHERE status = 'pending' AND vendor_id IS NOT NULL AND deleted_at IS NULL"), 'warning');
        }
        $add('categories', self::count("SELECT COUNT(*) FROM vendor_category_requests WHERE status = 'pending'"), 'info');
        $add('vendors', self::count("SELECT COUNT(*) FROM vendors WHERE status = 'pending' AND deleted_at IS NULL"), 'info');
        $add('inventory', self::count(
            "SELECT COUNT(*) FROM products WHERE deleted_at IS NULL AND status = 'active' AND track_stock = 1 AND stock_qty <= 0"
        ), 'secondary');
        return $b;
    }

    private static function computeToday(): ?array
    {
        if (!can('orders.view')) {
            return null;
        }
        try {
            $r = self::db()->fetch(
                "SELECT COUNT(*) AS n, COALESCE(SUM(grand_total), 0) AS total FROM orders
                  WHERE created_at >= CURDATE() AND status NOT IN ('cancelled','failed')"
            );
            return ['orders' => (int) $r['n'], 'total' => (float) $r['total']];
        } catch (Throwable $e) {
            return null;
        }
    }

    /**
     * Quick search. @return list<array{group: string, icon: string, title: string, sub: string, url: string}>
     */
    public static function search(string $q): array
    {
        $q = trim(mb_substr(bn_to_en_digits($q), 0, 60));
        if (mb_strlen($q) < 2) {
            return [];
        }
        $like = '%' . addcslashes($q, '%_\\') . '%';
        $out = [];
        $db = self::db();
        if (can('orders.view')) {
            foreach ($db->fetchAll(
                "SELECT id, order_no, customer_name, customer_phone, grand_total, status FROM orders
                  WHERE order_no LIKE :a OR customer_phone LIKE :b OR customer_name LIKE :c OR shipping_phone LIKE :d
               ORDER BY id DESC LIMIT 5",
                ['a' => $like, 'b' => $like, 'c' => $like, 'd' => $like]
            ) as $o) {
                $out[] = ['group' => __('orders'), 'icon' => 'bi-receipt', 'title' => '#' . $o['order_no'] . ' · ' . $o['customer_name'],
                          'sub' => $o['customer_phone'] . ' · ' . money($o['grand_total']) . ' · ' . __('os_' . $o['status']), 'url' => url('admin/orders/' . (int) $o['id'])];
            }
        }
        if (can('products.view')) {
            foreach ($db->fetchAll(
                "SELECT id, name_en, name_bn, sku, price, stock_qty, track_stock FROM products
                  WHERE deleted_at IS NULL AND (name_en LIKE :a OR name_bn LIKE :b OR sku LIKE :c OR generic_name LIKE :d)
               ORDER BY (name_en LIKE :e) DESC, sold_count DESC LIMIT 5",
                ['a' => $like, 'b' => $like, 'c' => $like, 'd' => $like, 'e' => addcslashes($q, '%_\\') . '%']
            ) as $p) {
                $out[] = ['group' => __('products'), 'icon' => 'bi-capsule', 'title' => tr($p['name_bn'], $p['name_en']),
                          'sub' => ($p['sku'] ? $p['sku'] . ' · ' : '') . money($p['price']) . ((int) $p['track_stock'] ? ' · ' . __('stock') . ' ' . num((int) $p['stock_qty']) : ''),
                          'url' => url('admin/products/' . (int) $p['id'] . '/edit')];
            }
        }
        if (can('customers.view')) {
            foreach ($db->fetchAll(
                "SELECT id, name, phone, email FROM users
                  WHERE user_type = 'customer' AND deleted_at IS NULL AND (name LIKE :a OR phone LIKE :b OR email LIKE :c)
               ORDER BY id DESC LIMIT 5",
                ['a' => $like, 'b' => $like, 'c' => $like]
            ) as $u) {
                $out[] = ['group' => __('customers'), 'icon' => 'bi-person', 'title' => $u['name'],
                          'sub' => trim(($u['phone'] ?? '') . ' · ' . ($u['email'] ?? ''), ' ·'), 'url' => url('admin/customers/' . (int) $u['id'])];
            }
        }
        return $out;
    }
}
