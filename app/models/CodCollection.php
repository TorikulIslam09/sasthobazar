<?php
declare(strict_types=1);

/**
 * COD money tracking: one fin_cod_collections row per cash-on-delivery shipment (unique shipment_id, so a parcel can
 * never be counted twice), following the cash from the customer to the bank:
 *
 *   pending     parcel not delivered yet                         holder: -
 *   collected   delivered, the courier / delivery man has the cash  holder: courier or rider
 *   submitted   handed over to the office (courier settlement / rider handover)  holder: the staff member who received it
 *   deposited   put into a business account (one ledger 'cod_deposit' row per deposit)  holder: the account
 *   reconciled  checked against the order payment, the courier settlement and the deposit
 *   cancelled   parcel returned / cancelled before the cash was collected
 *
 * Rows are created and moved to pending / collected / submitted / cancelled automatically from the shipments and the
 * courier settlements (sync()); handover, deposit and reconcile are done by staff. COD is never sales revenue here: the
 * sale was counted when the order was delivered (Finance::profitLoss); the deposit only moves money into an account.
 * Mock (test) parcels are left out.
 */
final class CodCollection
{
    public const STATUSES = ['pending', 'collected', 'submitted', 'deposited', 'reconciled', 'cancelled'];

    private static function db(): Database
    {
        return Database::getInstance();
    }

    private static function event(int $id, ?string $from, string $to, ?string $holder, ?float $amount, ?string $note, ?int $by): void
    {
        self::db()->insert('fin_cod_events', [
            'collection_id' => $id, 'from_status' => $from, 'to_status' => $to, 'holder_name' => $holder !== null ? mb_substr($holder, 0, 150) : null,
            'amount' => $amount, 'note' => $note !== null ? mb_substr($note, 0, 255) : null, 'created_by' => $by,
        ]);
    }

    /** Bring the collection rows up to date with shipments and courier settlements. Cheap; run before showing figures. */
    public static function sync(): void
    {
        $db = self::db();
        $db->transaction(static function (Database $db): void {
            // new COD parcels
            $db->query(
                "INSERT IGNORE INTO fin_cod_collections (shipment_id, order_id, courier_id, delivery_person, cod_amount, status)
                 SELECT sh.id, sh.order_id, sh.courier_id, NULLIF(sh.rider_name, ''), sh.cod_amount, 'pending'
                   FROM shipments sh LEFT JOIN fin_cod_collections f ON f.shipment_id = sh.id
                  WHERE f.id IS NULL AND sh.cod_amount > 0 AND sh.is_mock = 0 AND sh.cod_status <> 'none'"
            );
            $rows = $db->fetchAll(
                "SELECT f.id, f.status, f.courier_fee, sh.status AS sh_status, sh.cod_status, sh.cod_amount, sh.collected_amount, sh.delivered_at,
                        sh.cod_settlement_id, sh.courier_id, sh.rider_name, c.name AS courier_name, c.code AS courier_code,
                        cs.received_at AS cs_date, cs.reference_no AS cs_ref, cs.created_by AS cs_by, cs.amount_expected AS cs_expected,
                        cs.courier_fees AS cs_fees, u.name AS cs_by_name
                   FROM fin_cod_collections f JOIN shipments sh ON sh.id = f.shipment_id LEFT JOIN couriers c ON c.id = sh.courier_id
                   LEFT JOIN cod_settlements cs ON cs.id = sh.cod_settlement_id LEFT JOIN users u ON u.id = cs.created_by
                  WHERE f.status IN ('pending','collected','cancelled') FOR UPDATE"
            );
            foreach ($rows as $r) {
                $id = (int) $r['id'];
                $courierHolder = ($r['courier_code'] ?? '') === 'self' || !$r['courier_id']
                    ? ['rider', trim((string) $r['rider_name']) !== '' ? $r['rider_name'] : ($r['courier_name'] ?: __('own_delivery'))]
                    : ['courier', $r['courier_name']];
                $set = ['courier_id' => $r['courier_id'], 'cod_amount' => $r['cod_amount'], 'delivery_person' => trim((string) $r['rider_name']) !== '' ? $r['rider_name'] : null];
                $to = $r['status'];
                if (in_array($r['sh_status'], ['cancelled', 'returned', 'lost'], true) && in_array($r['cod_status'], ['pending', 'none'], true)) {
                    $to = 'cancelled';
                } elseif ($r['cod_status'] === 'pending') {
                    $to = 'pending';
                } elseif ($r['cod_status'] === 'collected' || ($r['cod_status'] === 'settled' && !$r['cod_settlement_id'])) {
                    $to = 'collected'; // own delivery is marked "settled" on delivery, but the rider still has the cash
                } elseif ($r['cod_status'] === 'settled' && $r['cod_settlement_id']) {
                    $to = 'submitted';
                }
                if ($to === 'collected' || $to === 'submitted') {
                    $set += ['collected_amount' => $r['collected_amount'], 'collected_at' => $r['delivered_at']];
                }
                if ($to === 'collected' && $r['status'] !== 'collected') {
                    $set += ['holder_type' => $courierHolder[0], 'holder_name' => $courierHolder[1], 'holder_user_id' => null];
                }
                if ($to === 'submitted') {
                    // courier paid us for this parcel in a settlement: its share of the courier fee comes off
                    $share = (float) $r['cs_expected'] > 0 ? round((float) $r['cs_fees'] * (float) $r['collected_amount'] / (float) $r['cs_expected'], 2) : 0.0;
                    $set += [
                        'courier_fee' => $share, 'handover_amount' => round((float) $r['collected_amount'] - $share, 2),
                        'cod_settlement_id' => $r['cod_settlement_id'], 'submitted_at' => $r['cs_date'] . ' 00:00:00', 'received_by' => $r['cs_by'],
                        'reference' => $r['cs_ref'], 'payment_method' => 'bank',
                        'holder_type' => 'staff', 'holder_user_id' => $r['cs_by'], 'holder_name' => $r['cs_by_name'] ?: __('fin_office'),
                    ];
                }
                if ($to === 'pending' && $r['status'] !== 'pending') {
                    $set += ['holder_type' => null, 'holder_name' => null, 'holder_user_id' => null, 'collected_amount' => 0, 'collected_at' => null];
                }
                $set['status'] = $to;
                $db->update('fin_cod_collections', $set, 'id = :id', ['id' => $id]);
                if ($to !== $r['status']) {
                    self::event($id, $r['status'], $to, $set['holder_name'] ?? null, $to === 'submitted' ? (float) $set['handover_amount'] : (float) $r['collected_amount'], $to === 'submitted' ? __('fin_cod_from_settlement', ['ref' => $r['cs_ref']]) : null, null);
                }
            }
            // settlement rounding: the fee shares of one settlement must add up to its fee exactly
            foreach ($db->fetchAll(
                "SELECT f.cod_settlement_id AS sid, cs.courier_fees, SUM(f.courier_fee) AS shares, MAX(f.id) AS last_id
                   FROM fin_cod_collections f JOIN cod_settlements cs ON cs.id = f.cod_settlement_id
                  WHERE f.status = 'submitted' GROUP BY f.cod_settlement_id, cs.courier_fees HAVING ABS(SUM(f.courier_fee) - cs.courier_fees) >= 0.01"
            ) as $s) {
                $diff = round((float) $s['courier_fees'] - (float) $s['shares'], 2);
                $db->query('UPDATE fin_cod_collections SET courier_fee = courier_fee + :d, handover_amount = handover_amount - :d2 WHERE id = :id', ['d' => $diff, 'd2' => $diff, 'id' => (int) $s['last_id']]);
            }
        });
    }

    public static function find(int $id): ?array
    {
        return self::db()->fetch(
            "SELECT f.*, o.order_no, o.shipping_name AS customer_name, o.shipping_phone AS customer_phone, o.payment_status, sh.tracking_no, sh.status AS sh_status,
                    c.name AS courier_name, a.name AS account_name, t.txn_no AS deposit_txn_no, t.status AS deposit_txn_status, ru.name AS received_name, cu.name AS reconciled_name
               FROM fin_cod_collections f JOIN orders o ON o.id = f.order_id JOIN shipments sh ON sh.id = f.shipment_id
               LEFT JOIN couriers c ON c.id = f.courier_id LEFT JOIN fin_accounts a ON a.id = f.account_id
               LEFT JOIN fin_transactions t ON t.id = f.deposit_txn_id LEFT JOIN users ru ON ru.id = f.received_by LEFT JOIN users cu ON cu.id = f.reconciled_by
              WHERE f.id = :id",
            ['id' => $id]
        ) ?: null;
    }

    public static function events(int $id): array
    {
        return self::db()->fetchAll(
            'SELECT ev.*, u.name AS by_name FROM fin_cod_events ev LEFT JOIN users u ON u.id = ev.created_by WHERE ev.collection_id = :id ORDER BY ev.id',
            ['id' => $id]
        );
    }

    /** WHERE for list / report. f: from, to (collection date, or creation date while pending), courier, status, holder, q. */
    public static function where(array $f, bool $dated = true): array
    {
        $w = '1 = 1';
        $p = [];
        if ($dated) {
            $w .= ' AND COALESCE(f.collected_at, f.created_at) BETWEEN :f AND :t';
            $p = ['f' => $f['from'] . ' 00:00:00', 't' => $f['to'] . ' 23:59:59'];
        }
        if (($f['courier'] ?? '') === 'own') {
            $w .= " AND (f.courier_id IS NULL OR f.courier_id IN (SELECT id FROM couriers WHERE code = 'self'))";
        } elseif (!empty($f['courier'])) {
            $w .= ' AND f.courier_id = :c';
            $p['c'] = (int) $f['courier'];
        }
        if (!empty($f['status'])) {
            $w .= ' AND f.status = :st';
            $p['st'] = $f['status'];
        } else {
            $w .= " AND f.status <> 'cancelled'";
        }
        if (!empty($f['holder'])) {
            $w .= ' AND f.holder_user_id = :h';
            $p['h'] = (int) $f['holder'];
        }
        if (($f['q'] ?? '') !== '') {
            $w .= ' AND (o.order_no LIKE :q OR o.shipping_name LIKE :q2 OR o.shipping_phone LIKE :q3 OR f.reference LIKE :q4 OR f.holder_name LIKE :q5)';
            foreach (['q', 'q2', 'q3', 'q4', 'q5'] as $k) {
                $p[$k] = '%' . $f['q'] . '%';
            }
        }
        return [$w, $p];
    }

    public static function search(array $f, int $limit, int $offset, bool $dated = true): array
    {
        [$w, $p] = self::where($f, $dated);
        $db = self::db();
        $total = (int) $db->fetchColumn("SELECT COUNT(*) FROM fin_cod_collections f JOIN orders o ON o.id = f.order_id WHERE {$w}", $p);
        $rows = $db->fetchAll(
            "SELECT f.*, o.order_no, o.shipping_name AS customer_name, o.shipping_phone AS customer_phone, c.name AS courier_name, a.name AS account_name
               FROM fin_cod_collections f JOIN orders o ON o.id = f.order_id LEFT JOIN couriers c ON c.id = f.courier_id LEFT JOIN fin_accounts a ON a.id = f.account_id
              WHERE {$w} ORDER BY FIELD(f.status, 'collected','submitted','deposited','pending','reconciled','cancelled'), COALESCE(f.collected_at, f.created_at) DESC, f.id DESC
              LIMIT {$limit} OFFSET {$offset}",
            $p
        );
        return ['rows' => $rows, 'total' => $total];
    }

    /** Totals by status right now (not date filtered): status => [n, amount]. */
    public static function totals(): array
    {
        $out = array_fill_keys(self::STATUSES, ['n' => 0, 'amount' => 0.0]);
        foreach (self::db()->fetchAll(
            "SELECT status, COUNT(*) AS n, SUM(CASE WHEN status = 'pending' OR status = 'cancelled' THEN cod_amount
                                                   WHEN status = 'collected' THEN collected_amount ELSE handover_amount END) AS amount
               FROM fin_cod_collections GROUP BY status"
        ) as $r) {
            $out[$r['status']] = ['n' => (int) $r['n'], 'amount' => round((float) $r['amount'], 2)];
        }
        return $out;
    }

    /** Lock and load rows, all in $status. */
    private static function lockRows(Database $db, array $ids, string $status): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if (!$ids) {
            throw new FinanceException(__('fin_cod_pick'));
        }
        sort($ids);
        $rows = $db->fetchAll('SELECT f.*, c.code AS courier_code, c.name AS courier_name FROM fin_cod_collections f LEFT JOIN couriers c ON c.id = f.courier_id
                                WHERE f.id IN (' . implode(',', $ids) . ') FOR UPDATE');
        if (count($rows) !== count($ids)) {
            throw new FinanceException(__('fin_cod_pick'));
        }
        foreach ($rows as $r) {
            if ($r['status'] !== $status) {
                throw new FinanceException(__('fin_cod_wrong_status', ['status' => __('fcod_' . $status)]));
            }
        }
        return $rows;
    }

    /**
     * Cash handed over by the courier / delivery man to a staff member.
     * Courier parcels (one courier at a time) are settled through the courier settlement (Shipment::settleCod: the
     * amount actually paid, the difference is the courier's fee). Own-delivery parcels are handed over in full.
     * $d: received_by (user id), date, method, reference, amount (courier only), note
     */
    public static function handover(array $ids, array $d, int $by): int
    {
        return self::db()->transaction(static function (Database $db) use ($ids, $d, $by): int {
            $rows = self::lockRows($db, $ids, 'collected');
            $staff = $db->fetch("SELECT id, name FROM users WHERE id = :id AND user_type IN ('super_admin','admin','employee') AND status = 'active'", ['id' => (int) $d['received_by']]);
            if (!$staff) {
                throw new FinanceException(__('fin_cod_pick_receiver'));
            }
            $couriers = array_unique(array_map(static fn($r) => ($r['courier_code'] ?? '') === 'self' || !$r['courier_id'] ? 'own' : (string) $r['courier_id'], $rows));
            if (count($couriers) > 1) {
                throw new FinanceException(__('fin_cod_one_courier'));
            }
            $expected = round(array_sum(array_map(static fn($r) => (float) $r['collected_amount'], $rows)), 2);
            $isCourier = $couriers[0] !== 'own';
            $received = $isCourier && ($d['amount'] ?? '') !== '' ? round((float) $d['amount'], 2) : $expected;
            if ($received < 0 || $received > $expected + 0.009) {
                throw new FinanceException(__('cod_received_range', ['amount' => money($expected)]));
            }
            if ($isCourier && trim((string) $d['reference']) === '') {
                throw new FinanceException(__('fin_cod_ref_required'));
            }
            $settlementId = null;
            $shipments = array_map(static fn($r) => (int) $r['shipment_id'], $rows);
            if ($isCourier) {
                $settlementId = Shipment::settleCod($shipments, (int) $couriers[0], (string) $d['reference'], $received, $d['note'] ?: null, $d['date'], $by);
            }
            // spread the courier fee (expected - received) over the parcels by amount; the last one takes the rounding
            $fee = round($expected - $received, 2);
            $left = $fee;
            foreach ($rows as $i => $r) {
                $share = $i === count($rows) - 1 ? $left : ($expected > 0 ? round($fee * (float) $r['collected_amount'] / $expected, 2) : 0.0);
                $left = round($left - $share, 2);
                $set = [
                    'status' => 'submitted', 'courier_fee' => $share, 'handover_amount' => round((float) $r['collected_amount'] - $share, 2),
                    'submitted_at' => $d['date'] . ' ' . date('H:i:s'), 'received_by' => (int) $staff['id'], 'payment_method' => $d['method'],
                    'reference' => ($d['reference'] ?? '') !== '' ? mb_substr((string) $d['reference'], 0, 100) : null, 'cod_settlement_id' => $settlementId,
                    'holder_type' => 'staff', 'holder_user_id' => (int) $staff['id'], 'holder_name' => $staff['name'],
                    'notes' => ($d['note'] ?? '') !== '' ? mb_substr((string) $d['note'], 0, 255) : $r['notes'],
                ];
                if (!$isCourier) {
                    // own delivery: keep the shipment in step (it was already "settled" on delivery or is "collected")
                    $db->query("UPDATE shipments SET cod_status = 'settled' WHERE id = :id AND cod_status = 'collected'", ['id' => (int) $r['shipment_id']]);
                }
                $db->update('fin_cod_collections', $set, 'id = :id', ['id' => (int) $r['id']]);
                self::event((int) $r['id'], 'collected', 'submitted', $staff['name'], (float) $set['handover_amount'], $d['note'] ?: null, $by);
            }
            Audit::log('finance.cod_handover', 'fin_cod_collections', null, null, ['ids' => array_column($rows, 'id'), 'received_by' => (int) $staff['id'], 'expected' => $expected, 'received' => $received]);
            return count($rows);
        });
    }

    /** Submitted cash put into an account: one ledger row for the whole deposit. @return int ledger id */
    public static function deposit(array $ids, int $accountId, string $date, ?string $reference, ?string $note, int $by): int
    {
        return self::db()->transaction(static function (Database $db) use ($ids, $accountId, $date, $reference, $note, $by): int {
            $rows = self::lockRows($db, $ids, 'submitted');
            $acc = FinLedger::account($accountId);
            if (!$acc || !(int) $acc['is_active']) {
                throw new FinanceException(__('fin_account_required'));
            }
            $method = FinLedger::methodFor($acc);
            if ($dup = FinLedger::duplicateReference($method, $reference)) {
                throw new FinanceException(__('fin_duplicate_reference', ['no' => $dup]));
            }
            $amount = round(array_sum(array_map(static fn($r) => (float) $r['handover_amount'], $rows)), 2);
            if ($amount <= 0) {
                throw new FinanceException(__('fin_amount_positive'));
            }
            $txn = FinLedger::post([
                'type' => 'cod_deposit', 'txn_date' => $date, 'amount' => $amount, 'method' => $method, 'to_account_id' => $accountId,
                'reference' => $reference, 'source_type' => 'cod', 'source_id' => null,
                'notes' => __('fin_cod_deposit_note', ['n' => count($rows)]) . ($note ? ' - ' . $note : ''),
            ], $by);
            foreach ($rows as $r) {
                $db->update('fin_cod_collections', [
                    'status' => 'deposited', 'account_id' => $accountId, 'deposit_txn_id' => $txn, 'deposited_at' => $date . ' ' . date('H:i:s'),
                    'holder_type' => 'account', 'holder_user_id' => null, 'holder_name' => $acc['name'],
                ], 'id = :id', ['id' => (int) $r['id']]);
                self::event((int) $r['id'], 'submitted', 'deposited', $acc['name'], (float) $r['handover_amount'], $note, $by);
            }
            Audit::log('finance.cod_deposit', 'fin_transactions', $txn, null, ['ids' => array_column($rows, 'id'), 'account' => $accountId, 'amount' => $amount]);
            return $txn;
        });
    }

    /** Undo a deposit: the ledger row is reversed and its parcels go back to "submitted" (with the person who handed them in). */
    public static function undoDeposit(int $txnId, string $reason, int $by): int
    {
        return self::db()->transaction(static function (Database $db) use ($txnId, $reason, $by): int {
            $rows = $db->fetchAll('SELECT f.*, u.name AS received_name FROM fin_cod_collections f LEFT JOIN users u ON u.id = f.received_by WHERE f.deposit_txn_id = :t FOR UPDATE', ['t' => $txnId]);
            if (!$rows) {
                throw new FinanceException(__('fin_txn_not_found'));
            }
            foreach ($rows as $r) {
                if ($r['status'] !== 'deposited') {
                    throw new FinanceException(__('fin_cod_unreconcile_first'));
                }
            }
            FinLedger::reverse($txnId, $reason, $by);
            foreach ($rows as $r) {
                $db->update('fin_cod_collections', [
                    'status' => 'submitted', 'account_id' => null, 'deposit_txn_id' => null, 'deposited_at' => null,
                    'holder_type' => 'staff', 'holder_user_id' => $r['received_by'], 'holder_name' => $r['received_name'] ?: __('fin_office'),
                ], 'id = :id', ['id' => (int) $r['id']]);
                self::event((int) $r['id'], 'deposited', 'submitted', $r['received_name'], (float) $r['handover_amount'], $reason, $by);
            }
            return count($rows);
        });
    }

    /** Problems that stop a deposited row from being reconciled ([] = all matches). */
    public static function problems(array $r): array
    {
        $db = self::db();
        $p = [];
        $sh = $db->fetch('SELECT status, cod_status, collected_amount, cod_settlement_id FROM shipments WHERE id = :id', ['id' => (int) $r['shipment_id']]);
        if (!$sh || !in_array($sh['status'], ['delivered', 'partial_delivered'], true)) {
            $p[] = __('fin_rc_not_delivered');
        }
        $order = $db->fetch('SELECT payment_status FROM orders WHERE id = :id', ['id' => (int) $r['order_id']]);
        if (!$order || !in_array($order['payment_status'], ['paid', 'partially_refunded', 'refunded'], true)) {
            $p[] = __('fin_rc_order_unpaid');
        }
        if ($r['cod_settlement_id'] && !$db->fetchColumn('SELECT 1 FROM cod_settlements WHERE id = :id', ['id' => (int) $r['cod_settlement_id']])) {
            $p[] = __('fin_rc_no_settlement');
        }
        if (($r['courier_code'] ?? '') !== 'self' && $r['courier_id'] && !$r['cod_settlement_id']) {
            $p[] = __('fin_rc_no_settlement');
        }
        $t = $r['deposit_txn_id'] ? $db->fetch('SELECT status, to_account_id FROM fin_transactions WHERE id = :id', ['id' => (int) $r['deposit_txn_id']]) : null;
        if (!$t || $t['status'] !== 'posted') {
            $p[] = __('fin_rc_no_deposit');
        }
        if (abs((float) $r['collected_amount'] - (float) $r['cod_amount']) >= 0.01) {
            $p[] = __('fin_rc_short', ['amount' => money((float) $r['cod_amount'] - (float) $r['collected_amount'])]);
        }
        return $p;
    }

    /** Mark deposited rows reconciled. Rows with problems are skipped. @return array{ok: int, failed: array<string, string[]>} */
    public static function reconcile(array $ids, int $by): array
    {
        return self::db()->transaction(static function (Database $db) use ($ids, $by): array {
            $rows = self::lockRows($db, $ids, 'deposited');
            $ok = 0;
            $failed = [];
            foreach ($rows as $r) {
                if ($problems = self::problems($r)) {
                    $no = (string) $db->fetchColumn('SELECT order_no FROM orders WHERE id = :id', ['id' => (int) $r['order_id']]);
                    $failed[$no] = $problems;
                    continue;
                }
                $db->update('fin_cod_collections', ['status' => 'reconciled', 'reconciled_at' => date('Y-m-d H:i:s'), 'reconciled_by' => $by], 'id = :id', ['id' => (int) $r['id']]);
                self::event((int) $r['id'], 'deposited', 'reconciled', $r['holder_name'], (float) $r['handover_amount'], null, $by);
                $ok++;
            }
            if ($ok) {
                Audit::log('finance.cod_reconcile', 'fin_cod_collections', null, null, ['ids' => array_column($rows, 'id'), 'ok' => $ok]);
            }
            return ['ok' => $ok, 'failed' => $failed];
        });
    }

    /** Reconciled -> back to deposited (to undo a deposit that was wrong). */
    public static function unreconcile(int $id, int $by): void
    {
        $r = self::find($id);
        if (!$r || $r['status'] !== 'reconciled') {
            throw new FinanceException(__('fin_cod_wrong_status', ['status' => __('fcod_reconciled')]));
        }
        self::db()->update('fin_cod_collections', ['status' => 'deposited', 'reconciled_at' => null, 'reconciled_by' => null], 'id = :id', ['id' => $id]);
        self::event($id, 'reconciled', 'deposited', $r['holder_name'], (float) $r['handover_amount'], null, $by);
        Audit::log('finance.cod_unreconcile', 'fin_cod_collections', $id, ['status' => 'reconciled'], ['status' => 'deposited']);
    }
}
