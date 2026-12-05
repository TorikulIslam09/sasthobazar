<?php
declare(strict_types=1);

/**
 * Staff corrections to an order (Admin → Orders → order page):
 *   details()  customer + delivery details, before the parcel is booked with a courier
 *   items()    change quantities / remove items of an unpaid order that is not shipped yet - stock, line money,
 *              seller sub-order totals, COD amount and the payment record all follow
 *   delete()   remove a test / wrong order completely (stock goes back first); refused once money or a real
 *              courier parcel is involved - cancel those instead, so the books stay right
 * Every change is written to the order history and the audit log.
 */
final class OrderEdit
{
    /** Order statuses where items may still change (nothing is packed or shipped yet). */
    public const ITEM_STATUSES = ['pending', 'prescription_review', 'confirmed', 'processing'];
    private const CLOSED = ['shipped', 'out_for_delivery', 'delivered', 'returned', 'cancelled'];
    /** Money columns of a line that scale with its quantity. */
    private const LINE_MONEY = ['line_total', 'discount_amount', 'offer_discount', 'vendor_funded', 'platform_funded', 'vat_amount', 'commission_amount'];

    private static function db(): Database
    {
        return Database::getInstance();
    }

    private static function lock(int $id): array
    {
        $o = self::db()->fetch('SELECT * FROM orders WHERE id = :id FOR UPDATE', ['id' => $id]);
        if (!$o) {
            throw new OrderException(__('order_not_found'));
        }
        return $o;
    }

    /** A parcel already with a real courier (not a test booking, not cancelled)? */
    public static function hasBookedParcel(int $orderId): bool
    {
        return (bool) self::db()->fetchColumn(
            "SELECT 1 FROM shipments WHERE order_id = :o AND status NOT IN ('pending', 'cancelled') AND is_mock = 0 LIMIT 1", ['o' => $orderId]
        );
    }

    /** Why the details cannot be edited (null = they can). */
    public static function detailsBlock(array $o): ?string
    {
        if (in_array($o['status'], ['delivered', 'returned', 'cancelled'], true)) {
            return __('oe_closed');
        }
        return self::hasBookedParcel((int) $o['id']) ? __('oe_booked') : null;
    }

    /** Why the items cannot be edited (null = they can). */
    public static function itemsBlock(array $o): ?string
    {
        if ($why = self::detailsBlock($o)) {
            return $why;
        }
        if (!in_array($o['status'], self::ITEM_STATUSES, true)) {
            return __('oe_items_status');
        }
        if ($o['payment_status'] !== 'unpaid' || (float) $o['paid_amount'] > 0) {
            return __('oe_items_paid');
        }
        return (int) self::db()->fetchColumn('SELECT COUNT(*) FROM refunds WHERE order_id = :o', ['o' => (int) $o['id']]) ? __('oe_items_refund') : null;
    }

    /** Why the order cannot be deleted (null = it can). */
    public static function deleteBlock(array $o): ?string
    {
        $db = self::db();
        $id = (int) $o['id'];
        if ((float) $o['paid_amount'] > 0 || $db->fetchColumn("SELECT 1 FROM payments WHERE order_id = :o AND status = 'success' LIMIT 1", ['o' => $id])) {
            return __('oe_del_paid');
        }
        if ($db->fetchColumn('SELECT 1 FROM refunds WHERE order_id = :o LIMIT 1', ['o' => $id])) {
            return __('oe_del_refund');
        }
        if (in_array($o['status'], ['shipped', 'out_for_delivery', 'delivered', 'returned'], true) || self::hasBookedParcel($id)) {
            return __('oe_del_shipped');
        }
        if ($db->fetchColumn("SELECT 1 FROM vendor_wallet_transactions t JOIN order_vendor_splits s ON s.id = t.reference_id WHERE s.order_id = :o LIMIT 1", ['o' => $id])) {
            return __('oe_del_wallet');
        }
        return null;
    }

    /* ---------------- customer + delivery details ---------------- */

    public static function details(int $orderId, array $in, ?int $by): void
    {
        self::db()->transaction(static function (Database $db) use ($orderId, $in, $by): void {
            $o = self::lock($orderId);
            if ($why = self::detailsBlock($o)) {
                throw new OrderException($why);
            }
            $set = [
                'customer_name'    => $in['customer_name'],
                'customer_phone'   => $in['customer_phone'],
                'customer_email'   => $in['customer_email'] !== '' ? strtolower($in['customer_email']) : null,
                'shipping_name'    => $in['shipping_name'],
                'shipping_phone'   => $in['shipping_phone'],
                'shipping_address' => $in['shipping_address'],
                'postcode'         => $in['postcode'] !== '' ? $in['postcode'] : null,
                'customer_note'    => $in['customer_note'] !== '' ? $in['customer_note'] : null,
            ];
            $before = array_intersect_key($o, $set);
            $changed = array_keys(array_filter($set, static fn($v, $k) => (string) $v !== (string) ($o[$k] ?? ''), ARRAY_FILTER_USE_BOTH));
            if (!$changed) {
                throw new OrderException(__('oe_nothing'));
            }
            $db->update('orders', $set, 'id = :id', ['id' => $orderId]);
            Order::history($orderId, $o['status'], $o['status'], __('oe_hist_details', ['fields' => implode(', ', array_map(static fn($f) => __('oe_f_' . $f), $changed))]), false, $by);
            Audit::log('orders.edit_details', 'orders', $orderId, array_intersect_key($before, array_flip($changed)), array_intersect_key($set, array_flip($changed)));
        });
    }

    /* ---------------- items ---------------- */

    /** @param array<int,int> $qtys order_item id => new quantity (0 = remove) */
    public static function items(int $orderId, array $qtys, ?int $by): void
    {
        self::db()->transaction(static function (Database $db) use ($orderId, $qtys, $by): void {
            $o = self::lock($orderId);
            if ($why = self::itemsBlock($o)) {
                throw new OrderException($why);
            }
            $items = $db->fetchAll("SELECT * FROM order_items WHERE order_id = :o AND status = 'active' ORDER BY product_id, id FOR UPDATE", ['o' => $orderId]);
            $changes = [];
            $left = 0;
            foreach ($items as $it) {
                $new = $qtys[(int) $it['id']] ?? (int) $it['quantity'];
                if ($new < 0 || $new > 100000) {
                    throw new OrderException(__('oe_qty_bad'));
                }
                $left += $new;
                if ($new !== (int) $it['quantity']) {
                    $changes[] = [$it, $new];
                }
            }
            if (!$changes) {
                throw new OrderException(__('oe_nothing'));
            }
            if ($left === 0) {
                throw new OrderException(__('oe_all_removed'));
            }
            $notes = [];
            foreach ($changes as [$it, $new]) {
                self::changeLine($o, $it, $new);
                $notes[] = OrderView::itemName($it) . ' ' . num((int) $it['quantity']) . '→' . num($new);
            }
            self::recalc($o);
            Order::history($orderId, $o['status'], $o['status'], __('oe_hist_items', ['list' => implode('; ', $notes)]), false, $by);
            Audit::log('orders.edit_items', 'orders', $orderId, ['grand_total' => $o['grand_total']], ['items' => $notes, 'grand_total' => $db->fetchColumn('SELECT grand_total FROM orders WHERE id = :id', ['id' => $orderId])]);
        });
    }

    /** Stock + money of one line to a new quantity (0 = the line is removed). */
    private static function changeLine(array $o, array $it, int $new): void
    {
        $db = self::db();
        $old = (int) $it['quantity'];
        $allocs = json_decode((string) $it['batch_allocations'], true) ?: [];
        $tracked = $allocs || (int) $db->fetchColumn('SELECT track_stock FROM products WHERE id = :id', ['id' => (int) $it['product_id']]);
        $variantId = $it['variant_id'] !== null ? (int) $it['variant_id'] : null;
        if ($it['product_id'] !== null && $tracked) {
            if ($new < $old) { // give stock back, newest batch allocation first
                $give = $old - $new;
                for ($i = count($allocs) - 1; $i >= 0 && $give > 0; $i--) {
                    $avail = (int) $allocs[$i]['qty'] - (int) ($allocs[$i]['returned'] ?? 0);
                    $q = min($avail, $give);
                    if ($q <= 0) {
                        continue;
                    }
                    Inventory::receive(['product_id' => (int) $it['product_id'], 'variant_id' => $variantId, 'batch_no' => $allocs[$i]['batch_no'],
                        'expiry_date' => $allocs[$i]['expiry'] ?? null, 'unit_cost' => $allocs[$i]['cost'] ?? null, 'quantity' => $q, 'type' => 'cancel',
                        'reference_type' => 'order', 'reference_id' => (int) $o['id'], 'note' => $o['order_no'] . ' (edit)']);
                    $allocs[$i]['qty'] = (int) $allocs[$i]['qty'] - $q;
                    $give -= $q;
                }
                $allocs = array_values(array_filter($allocs, static fn($a) => (int) $a['qty'] > 0));
            } else { // take more stock (FEFO)
                foreach (Inventory::remove(['product_id' => (int) $it['product_id'], 'variant_id' => $variantId, 'quantity' => $new - $old, 'type' => 'sale',
                    'reference_type' => 'order', 'reference_id' => (int) $o['id'], 'note' => $o['order_no'] . ' (edit)']) as $tk) {
                    $b = $db->fetch('SELECT batch_no, expiry_date, cost_price FROM inventory_batches WHERE id = :id', ['id' => $tk['batch_id']]);
                    $allocs[] = ['batch_id' => $tk['batch_id'], 'batch_no' => $b['batch_no'], 'expiry' => $b['expiry_date'],
                        'cost' => $b['cost_price'] !== null ? (float) $b['cost_price'] : null, 'qty' => (int) $tk['quantity'], 'returned' => 0];
                }
            }
        }
        $k = $old > 0 ? $new / $old : 0;
        $set = ['quantity' => max($new, 0), 'batch_allocations' => $allocs ? json_encode($allocs) : null];
        foreach (self::LINE_MONEY as $col) {
            $set[$col] = round((float) $it[$col] * $k, 2);
        }
        if ($new === 0) {
            $set['quantity'] = $old; // keep what was ordered for the record; the line no longer counts
            $set['status'] = 'cancelled';
            foreach (self::LINE_MONEY as $col) {
                $set[$col] = $col === 'line_total' ? (float) $it['line_total'] : 0;
            }
            $set['commission_amount'] = 0;
            $set['batch_allocations'] = $it['batch_allocations'] ? json_encode(array_map(static fn($a) => ['returned' => (int) $a['qty']] + $a, json_decode((string) $it['batch_allocations'], true) ?: [])) : null;
        }
        $db->update('order_items', $set, 'id = :id', ['id' => (int) $it['id']]);
        if ($it['product_id'] !== null) {
            $db->query('UPDATE products SET sold_count = GREATEST(CAST(sold_count AS SIGNED) + :d, 0), updated_at = updated_at WHERE id = :id', ['d' => $new - $old, 'id' => (int) $it['product_id']]);
        }
    }

    /** Sub-order + order totals, COD amount and the pending payment from the (changed) lines. */
    private static function recalc(array $o): void
    {
        $db = self::db();
        $id = (int) $o['id'];
        $oldDisc = (float) $o['discount_total'];
        $oldShip = (float) $o['shipping_total'] + (float) $o['cod_charge'];
        $dropShip = 0.0;
        foreach ($db->fetchAll('SELECT * FROM order_vendor_splits WHERE order_id = :o FOR UPDATE', ['o' => $id]) as $s) {
            $sum = $db->fetch(
                "SELECT COUNT(*) n, COALESCE(SUM(line_total),0) sub, COALESCE(SUM(discount_amount),0) disc, COALESCE(SUM(vat_amount),0) vat,
                        COALESCE(SUM(CASE WHEN vat_in_price = 0 THEN vat_amount ELSE 0 END),0) vat_add, COALESCE(SUM(commission_amount),0) com,
                        COALESCE(SUM(line_total - discount_amount + platform_funded),0) base
                   FROM order_items WHERE split_id = :s AND status = 'active'", ['s' => (int) $s['id']]
            );
            if ((int) $sum['n'] === 0) { // every item of this seller removed: the sub-order is cancelled, its delivery fee dropped
                $dropShip += (float) $s['shipping_total'];
                $db->update('order_vendor_splits', ['status' => 'cancelled', 'cancelled_at' => date('Y-m-d H:i:s'), 'subtotal' => 0, 'discount_total' => 0, 'vat_total' => 0,
                    'shipping_total' => 0, 'grand_total' => 0, 'commission_amount' => 0, 'vendor_earning' => 0], 'id = :id', ['id' => (int) $s['id']]);
                $db->query("UPDATE shipments SET status = 'cancelled', cod_amount = 0 WHERE split_id = :s AND status = 'pending'", ['s' => (int) $s['id']]);
                continue;
            }
            $grand = round((float) $sum['sub'] - (float) $sum['disc'] + (float) $s['shipping_total'] + (float) $sum['vat_add'], 2);
            $db->update('order_vendor_splits', [
                'subtotal' => round((float) $sum['sub'], 2), 'discount_total' => round((float) $sum['disc'], 2), 'vat_total' => round((float) $sum['vat'], 2),
                'grand_total' => $grand, 'commission_amount' => round((float) $sum['com'], 2),
                'vendor_earning' => $s['vendor_id'] !== null ? round((float) $sum['base'] - (float) $sum['com'] + (float) $sum['vat_add'], 2) : 0,
            ], 'id = :id', ['id' => (int) $s['id']]);
            if ($o['payment_method'] === 'cod') {
                $db->query("UPDATE shipments SET cod_amount = :a WHERE split_id = :s AND status IN ('pending','cancelled')", ['a' => (string) $grand, 's' => (int) $s['id']]);
            }
        }
        $t = $db->fetch(
            "SELECT COALESCE(SUM(subtotal),0) sub, COALESCE(SUM(discount_total),0) disc, COALESCE(SUM(vat_total),0) vat, COALESCE(SUM(grand_total),0) grand
               FROM order_vendor_splits WHERE order_id = :o AND status <> 'cancelled'", ['o' => $id]
        );
        $k = $oldDisc > 0 ? (float) $t['disc'] / $oldDisc : 0;
        // a removed seller's delivery fee comes off the delivery charge first, then the COD charge
        $ship = (float) $o['shipping_total'];
        $cod = (float) $o['cod_charge'];
        if ($dropShip > 0 && $oldShip > 0) {
            $fromShip = min($ship, $dropShip);
            $ship -= $fromShip;
            $cod = max(0, $cod - ($dropShip - $fromShip));
        }
        $db->update('orders', [
            'subtotal' => round((float) $t['sub'], 2), 'discount_total' => round((float) $t['disc'], 2),
            'coupon_discount' => round((float) $o['coupon_discount'] * $k, 2), 'promo_discount' => round((float) $t['disc'] - (float) $o['coupon_discount'] * $k, 2),
            'vat_total' => round((float) $t['vat'], 2), 'shipping_total' => round($ship, 2), 'cod_charge' => round($cod, 2), 'grand_total' => round((float) $t['grand'], 2),
        ], 'id = :id', ['id' => $id]);
        $db->query("UPDATE payments SET amount = :a WHERE order_id = :o AND status IN ('initiated','pending')", ['a' => (string) round((float) $t['grand'], 2), 'o' => $id]);
        if ($o['coupon_id']) {
            $db->query('UPDATE coupon_usages SET discount = :d WHERE order_id = :o', ['d' => (string) round((float) $o['coupon_discount'] * $k, 2), 'o' => $id]);
        }
        Wallet::recalcOrderCommission($id);
    }

    /* ---------------- delete ---------------- */

    public static function delete(int $orderId, ?int $by): string
    {
        $o = Order::find($orderId);
        if (!$o) {
            throw new OrderException(__('order_not_found'));
        }
        if ($why = self::deleteBlock($o)) {
            throw new OrderException($why);
        }
        if ($o['status'] !== 'cancelled') { // stock, coupon and payment are released the normal way first
            Order::changeStatus($orderId, 'cancelled', __('oe_cancel_for_delete'), false, $by, true);
        }
        self::db()->transaction(static function (Database $db) use ($orderId, $o, $by): void {
            $db->query('DELETE FROM payments WHERE order_id = :o', ['o' => $orderId]);
            $db->query('DELETE FROM orders WHERE id = :o', ['o' => $orderId]); // items, sub-orders, history, shipments, coupon use go with it
            Audit::log('orders.delete', 'orders', $orderId, ['order_no' => $o['order_no'], 'customer' => $o['customer_name'], 'phone' => $o['customer_phone'], 'grand_total' => $o['grand_total'], 'status' => $o['status']], ['deleted' => true]);
        });
        return (string) $o['order_no'];
    }
}
