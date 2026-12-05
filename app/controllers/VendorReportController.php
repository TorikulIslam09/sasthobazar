<?php
declare(strict_types=1);

/**
 * Vendor panel → Reports: one week, one month or one year at a time (with previous / next).
 *   Sales    = orders placed in the period (not cancelled): products price − discounts
 *   Earning  = sub-orders delivered in the period: commission taken by the shop and the seller's earning
 *   Chart, top products, commission by category, every sub-order of the period (CSV download),
 *   and the commission rates that apply to this seller.
 */
class VendorReportController extends VendorBaseController
{
    public const PERIODS = ['week', 'month', 'year'];

    /** [from, to (exclusive), label, prev anchor, next anchor, buckets [key => label], bucket SQL format] */
    public static function range(string $period, string $at): array
    {
        $t = strtotime($at) ?: time();
        switch ($period) {
            case 'week':
                $from = strtotime('monday this week', $t);
                $to = strtotime('+7 days', $from);
                $buckets = [];
                for ($d = $from; $d < $to; $d = strtotime('+1 day', $d)) {
                    $buckets[date('Y-m-d', $d)] = dt(date('Y-m-d', $d), 'D d');
                }
                return [$from, $to, dt(date('Y-m-d', $from), 'd M') . ' – ' . dt(date('Y-m-d', $to - 86400), 'd M Y'),
                        date('Y-m-d', strtotime('-7 days', $from)), date('Y-m-d', $to), $buckets, '%Y-%m-%d'];
            case 'year':
                $from = mktime(0, 0, 0, 1, 1, (int) date('Y', $t));
                $to = mktime(0, 0, 0, 1, 1, (int) date('Y', $t) + 1);
                $buckets = [];
                for ($m = 1; $m <= 12; $m++) {
                    $buckets[sprintf('%s-%02d', date('Y', $from), $m)] = dt(sprintf('%s-%02d-01', date('Y', $from), $m), 'M');
                }
                return [$from, $to, num((int) date('Y', $from)), date('Y-m-d', strtotime('-1 year', $from)), date('Y-m-d', $to), $buckets, '%Y-%m'];
            default:
                $from = mktime(0, 0, 0, (int) date('n', $t), 1, (int) date('Y', $t));
                $to = strtotime('+1 month', $from);
                $buckets = [];
                for ($d = $from; $d < $to; $d = strtotime('+1 day', $d)) {
                    $buckets[date('Y-m-d', $d)] = num((int) date('j', $d));
                }
                return [$from, $to, dt(date('Y-m-d', $from), 'F Y'), date('Y-m-d', strtotime('-1 month', $from)), date('Y-m-d', $to), $buckets, '%Y-%m-%d'];
        }
    }

    /** English month / day names → Bangla on the Bangla screen. */
    public static function months(string $s): string
    {
        if (lang() !== 'bn') {
            return $s;
        }
        static $map = null;
        $map ??= [
            'January' => 'জানুয়ারি', 'February' => 'ফেব্রুয়ারি', 'March' => 'মার্চ', 'April' => 'এপ্রিল', 'June' => 'জুন', 'July' => 'জুলাই',
            'August' => 'আগস্ট', 'September' => 'সেপ্টেম্বর', 'October' => 'অক্টোবর', 'November' => 'নভেম্বর', 'December' => 'ডিসেম্বর',
            'Jan' => 'জানু', 'Feb' => 'ফেব্রু', 'Mar' => 'মার্চ', 'Apr' => 'এপ্রি', 'May' => 'মে', 'Jun' => 'জুন', 'Jul' => 'জুলাই', 'Aug' => 'আগ',
            'Sep' => 'সেপ্টে', 'Oct' => 'অক্টো', 'Nov' => 'নভে', 'Dec' => 'ডিসে',
            'Mon' => 'সোম', 'Tue' => 'মঙ্গল', 'Wed' => 'বুধ', 'Thu' => 'বৃহঃ', 'Fri' => 'শুক্র', 'Sat' => 'শনি', 'Sun' => 'রবি',
        ];
        return strtr($s, $map);
    }

    private function params(): array
    {
        $period = in_array(Helpers::str('period'), self::PERIODS, true) ? Helpers::str('period') : 'month';
        $at = preg_match('/^\d{4}-\d{2}-\d{2}$/', Helpers::str('at')) ? Helpers::str('at') : date('Y-m-d');
        return [$period, $at];
    }

    public function index(): void
    {
        $v = $this->activeVendor();
        $vid = (int) $v['id'];
        [$period, $at] = $this->params();
        [$from, $to, $label, $prev, $next, $buckets, $fmt] = self::range($period, $at);
        $label = self::months($label);
        $buckets = array_map([self::class, 'months'], $buckets);
        $p = ['v' => $vid, 'f' => date('Y-m-d H:i:s', $from), 't' => date('Y-m-d H:i:s', $to)];
        $db = $this->db;

        $placed = $db->fetch(
            "SELECT COUNT(*) AS orders,
                    COALESCE(SUM(s.status <> 'cancelled'), 0) AS active_orders,
                    COALESCE(SUM(s.status = 'cancelled'), 0) AS cancelled,
                    COALESCE(SUM(CASE WHEN s.status <> 'cancelled' THEN s.subtotal - s.discount_total END), 0) AS sales
               FROM order_vendor_splits s JOIN orders o ON o.id = s.order_id
              WHERE s.vendor_id = :v AND o.placed_at >= :f AND o.placed_at < :t", $p);
        $items = (int) $db->fetchColumn(
            "SELECT COALESCE(SUM(i.quantity), 0) FROM order_items i JOIN order_vendor_splits s ON s.id = i.split_id JOIN orders o ON o.id = s.order_id
              WHERE s.vendor_id = :v AND o.placed_at >= :f AND o.placed_at < :t AND i.status <> 'cancelled' AND s.status <> 'cancelled'", $p);
        $earned = $db->fetch(
            "SELECT COUNT(*) AS delivered, COALESCE(SUM(subtotal - discount_total), 0) AS delivered_sales,
                    COALESCE(SUM(commission_amount), 0) AS commission, COALESCE(SUM(vendor_earning), 0) AS earning
               FROM order_vendor_splits WHERE vendor_id = :v AND delivered_at >= :f AND delivered_at < :t
                AND settlement_status IN ('pending','eligible','settled')", $p);
        $refunds = $db->fetch(
            "SELECT COUNT(*) AS n, COALESCE(SUM(r.amount), 0) AS amount FROM refunds r JOIN order_vendor_splits s ON s.id = r.split_id
              WHERE s.vendor_id = :v AND r.created_at >= :f AND r.created_at < :t AND r.status <> 'rejected'", $p);

        // chart: sales by day / month (placed) and earning (delivered)
        $sales = array_column($db->fetchAll(
            "SELECT DATE_FORMAT(o.placed_at, '{$fmt}') AS k, SUM(s.subtotal - s.discount_total) AS amt FROM order_vendor_splits s JOIN orders o ON o.id = s.order_id
              WHERE s.vendor_id = :v AND o.placed_at >= :f AND o.placed_at < :t AND s.status <> 'cancelled' GROUP BY k", $p), 'amt', 'k');
        $earn = array_column($db->fetchAll(
            "SELECT DATE_FORMAT(delivered_at, '{$fmt}') AS k, SUM(vendor_earning) AS amt FROM order_vendor_splits
              WHERE vendor_id = :v AND delivered_at >= :f AND delivered_at < :t AND settlement_status IN ('pending','eligible','settled') GROUP BY k", $p), 'amt', 'k');
        $chart = ['type' => 'bar', 'money' => true, 'labels' => array_values($buckets), 'datasets' => [
            ['label' => __('vr_sales'), 'data' => array_map(static fn($k) => round((float) ($sales[$k] ?? 0), 2), array_keys($buckets)), 'kind' => 'bar'],
            ['label' => __('vr_earning'), 'data' => array_map(static fn($k) => round((float) ($earn[$k] ?? 0), 2), array_keys($buckets)), 'kind' => 'bar'],
        ]];

        $top = $db->fetchAll(
            "SELECT i.product_id, i.product_name, SUM(i.quantity) AS qty, SUM(i.line_total) AS amount
               FROM order_items i JOIN order_vendor_splits s ON s.id = i.split_id JOIN orders o ON o.id = s.order_id
              WHERE s.vendor_id = :v AND o.placed_at >= :f AND o.placed_at < :t AND i.status <> 'cancelled' AND s.status <> 'cancelled'
           GROUP BY i.product_id, i.product_name ORDER BY qty DESC, amount DESC LIMIT 10", $p);
        $byCategory = $db->fetchAll(
            "SELECT COALESCE(c.name_en, '-') AS cat_en, c.name_bn AS cat_bn, i.commission_rate AS rate, SUM(i.line_total) AS sales, SUM(i.commission_amount) AS commission
               FROM order_items i JOIN order_vendor_splits s ON s.id = i.split_id LEFT JOIN products pr ON pr.id = i.product_id LEFT JOIN categories c ON c.id = pr.category_id
              WHERE s.vendor_id = :v AND s.delivered_at >= :f AND s.delivered_at < :t AND s.settlement_status IN ('pending','eligible','settled') AND i.status <> 'cancelled'
           GROUP BY c.id, c.name_en, c.name_bn, i.commission_rate ORDER BY commission DESC", $p);

        $this->view('vendor/reports', [
            'title'   => __('vr_title'),
            'vendor'  => $v,
            'period'  => $period, 'at' => $at, 'label' => $label, 'prev' => $prev, 'next' => $next, 'isCurrent' => $to > time(),
            'placed'  => $placed + ['items' => $items], 'earned' => $earned, 'refunds' => $refunds,
            'chart'   => $chart, 'top' => $top, 'byCategory' => $byCategory,
            'orders'  => $this->orders($vid, $p, 300),
            'rates'   => $this->rates($vid),
            'wallet'  => Wallet::forVendor($vid),
        ], 'vendor');
    }

    /** Sub-orders placed in the period. */
    private function orders(int $vid, array $p, int $limit): array
    {
        return $this->db->fetchAll(
            "SELECT s.id, s.sub_order_no, s.status, s.subtotal, s.discount_total, s.commission_amount, s.vendor_earning, s.settlement_status, s.delivered_at,
                    o.placed_at, o.payment_method,
                    (SELECT SUM(i.quantity) FROM order_items i WHERE i.split_id = s.id AND i.status <> 'cancelled') AS qty
               FROM order_vendor_splits s JOIN orders o ON o.id = s.order_id
              WHERE s.vendor_id = :v AND o.placed_at >= :f AND o.placed_at < :t ORDER BY o.placed_at DESC LIMIT " . $limit, $p);
    }

    /** The seller's rate + every category with its own rate (a category rate wins over the seller rate). */
    private function rates(int $vid): array
    {
        [$rate, $scope] = Commission::rateFor(['vendor_id' => $vid, 'commission_rate' => null, 'category_id' => null]);
        $cats = $this->db->fetchAll(
            "SELECT c.id, c.name_en, c.name_bn, c.commission_rate,
                    (SELECT COUNT(*) FROM products p WHERE p.vendor_id = :v AND p.category_id = c.id AND p.deleted_at IS NULL) AS mine
               FROM categories c WHERE c.commission_rate IS NOT NULL AND c.is_active = 1 ORDER BY mine DESC, c.name_en", ['v' => $vid]);
        $own = $this->db->fetchAll(
            'SELECT id, name_en, name_bn, commission_rate FROM products WHERE vendor_id = :v AND commission_rate IS NOT NULL AND deleted_at IS NULL ORDER BY name_en LIMIT 50', ['v' => $vid]);
        return ['rate' => $rate, 'scope' => $scope, 'categories' => $cats, 'products' => $own];
    }

    /** CSV of the period's sub-orders (opens in Excel). */
    public function export(): void
    {
        $v = $this->activeVendor();
        [$period, $at] = $this->params();
        [$from, $to] = self::range($period, $at);
        $rows = $this->orders((int) $v['id'], ['v' => (int) $v['id'], 'f' => date('Y-m-d H:i:s', $from), 't' => date('Y-m-d H:i:s', $to)], 100000);
        $name = 'sales-' . $period . '-' . date('Y-m-d', $from) . '.csv';
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $name . '"');
        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF"); // Excel: UTF-8
        fputcsv($out, [__('order_no'), __('date'), __('status'), __('quantity'), __('vr_sales'), __('commission'), __('vr_earning'), __('payment_method'), __('vr_settlement')]);
        foreach ($rows as $r) {
            fputcsv($out, [$r['sub_order_no'], $r['placed_at'], __('os_' . $r['status']), (int) $r['qty'],
                number_format((float) $r['subtotal'] - (float) $r['discount_total'], 2, '.', ''), number_format((float) $r['commission_amount'], 2, '.', ''),
                number_format((float) $r['vendor_earning'], 2, '.', ''), __('pm_' . $r['payment_method']), __('vr_set_' . $r['settlement_status'])]);
        }
        fclose($out);
        exit;
    }
}
