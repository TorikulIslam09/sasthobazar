<?php
declare(strict_types=1);

/**
 * Investors and their investments / withdrawals (fin_investors, fin_investments).
 * An investment puts money into one of the business accounts (ledger 'investment'); a withdrawal takes it out
 * ('withdrawal'). Neither is revenue or expense - they are the owners' capital. Confirmed records are never deleted:
 * they are reversed (ledger reversal + status 'reversed'). Changing the amount / date / account / method of a
 * confirmed record reverses its ledger row and posts a new one, so the ledger stays a true history.
 */
final class Investment
{
    private static function db(): Database
    {
        return Database::getInstance();
    }

    /* ---------------- investors ---------------- */

    /** SQL: totals per investor (confirmed records only). */
    private const TOTALS = "COALESCE(SUM(CASE WHEN iv.status = 'confirmed' AND iv.kind = 'investment' THEN iv.amount END), 0) AS invested,
                            COALESCE(SUM(CASE WHEN iv.status = 'confirmed' AND iv.kind = 'withdrawal' THEN iv.amount END), 0) AS withdrawn,
                            COUNT(CASE WHEN iv.status = 'confirmed' THEN 1 END) AS records,
                            MAX(CASE WHEN iv.status = 'confirmed' THEN iv.invest_date END) AS last_date";

    public static function investors(string $q = '', bool $activeOnly = false): array
    {
        $w = '1 = 1';
        $p = [];
        if ($q !== '') {
            $w .= ' AND (i.name LIKE :q OR i.phone LIKE :q2 OR i.email LIKE :q3)';
            $p = ['q' => '%' . $q . '%', 'q2' => '%' . $q . '%', 'q3' => '%' . $q . '%'];
        }
        if ($activeOnly) {
            $w .= ' AND i.is_active = 1';
        }
        $rows = self::db()->fetchAll(
            'SELECT i.*, ' . self::TOTALS . " FROM fin_investors i LEFT JOIN fin_investments iv ON iv.investor_id = i.id
              WHERE {$w} GROUP BY i.id ORDER BY invested DESC, i.name",
            $p
        );
        foreach ($rows as &$r) {
            $r['balance'] = round((float) $r['invested'] - (float) $r['withdrawn'], 2);
        }
        return $rows;
    }

    public static function investor(int $id): ?array
    {
        $r = self::db()->fetch(
            'SELECT i.*, ' . self::TOTALS . ' FROM fin_investors i LEFT JOIN fin_investments iv ON iv.investor_id = i.id WHERE i.id = :id GROUP BY i.id',
            ['id' => $id]
        );
        if (!$r) {
            return null;
        }
        $r['balance'] = round((float) $r['invested'] - (float) $r['withdrawn'], 2);
        return $r;
    }

    /** Create / update an investor. $in validated by the controller. @return int id */
    public static function saveInvestor(?int $id, array $in, int $by): int
    {
        $phone = Auth::normalizePhone($in['phone']);
        $dup = self::db()->fetchColumn('SELECT id FROM fin_investors WHERE phone = :p' . ($id ? ' AND id <> :id' : ''), ['p' => $phone] + ($id ? ['id' => $id] : []));
        if ($dup) {
            throw new FinanceException(__('fin_investor_phone_taken'));
        }
        $data = [
            'name'      => trim($in['name']),
            'phone'     => $phone,
            'email'     => trim((string) ($in['email'] ?? '')) ?: null,
            'address'   => trim((string) ($in['address'] ?? '')) ?: null,
            'notes'     => trim((string) ($in['notes'] ?? '')) ?: null,
            'is_active' => !empty($in['is_active']) || $id === null ? 1 : 0,
        ];
        if ($id) {
            $old = self::db()->fetch('SELECT * FROM fin_investors WHERE id = :id', ['id' => $id]);
            self::db()->update('fin_investors', $data, 'id = :id', ['id' => $id]);
            Audit::log('finance.investor_update', 'fin_investors', $id, $old ?: null, $data);
            return $id;
        }
        $data['created_by'] = $by;
        $id = self::db()->insert('fin_investors', $data);
        Audit::log('finance.investor_create', 'fin_investors', $id, null, $data);
        return $id;
    }

    /* ---------------- investments ---------------- */

    public static function find(int $id): ?array
    {
        return self::db()->fetch(
            'SELECT iv.*, i.name AS investor_name, i.phone AS investor_phone, a.name AS account_name, a.type AS account_type,
                    cu.name AS created_name, uu.name AS updated_name, ru.name AS reversed_name, t.txn_no
               FROM fin_investments iv JOIN fin_investors i ON i.id = iv.investor_id JOIN fin_accounts a ON a.id = iv.account_id
               LEFT JOIN users cu ON cu.id = iv.created_by LEFT JOIN users uu ON uu.id = iv.updated_by LEFT JOIN users ru ON ru.id = iv.reversed_by
               LEFT JOIN fin_transactions t ON t.id = iv.txn_id
              WHERE iv.id = :id',
            ['id' => $id]
        ) ?: null;
    }

    private static function newNumber(string $kind, string $date): string
    {
        $prefix = ($kind === 'withdrawal' ? 'WD' : 'IV') . date('ym', strtotime($date) ?: time());
        $n = (int) self::db()->fetchColumn('SELECT COUNT(*) FROM fin_investments WHERE investment_no LIKE :p', ['p' => $prefix . '%']);
        do {
            $no = $prefix . '-' . str_pad((string) ++$n, 4, '0', STR_PAD_LEFT);
        } while (self::db()->fetchColumn('SELECT 1 FROM fin_investments WHERE investment_no = :n', ['n' => $no]));
        return $no;
    }

    /** Validate the money fields shared by create and update. Throws FinanceException. */
    private static function check(array $d, ?array $current): void
    {
        $inv = self::investor((int) $d['investor_id']);
        if (!$inv || (!$inv['is_active'] && (int) ($current['investor_id'] ?? 0) !== (int) $d['investor_id'])) {
            throw new FinanceException(__('fin_pick_investor'));
        }
        if ($dup = FinLedger::duplicateReference($d['payment_method'], $d['reference'], $current ? ['investment', (int) $current['id']] : null)) {
            throw new FinanceException(__('fin_duplicate_reference', ['no' => $dup]));
        }
        if ($d['kind'] === 'withdrawal') {
            // cannot take out more than the investor has in (the record being edited does not count)
            $balance = (float) $inv['balance'];
            if ($current && $current['status'] === 'confirmed' && (int) $current['investor_id'] === (int) $d['investor_id']) {
                $balance += (float) $current['amount'];
            }
            if ((float) $d['amount'] > $balance + 0.009) {
                throw new FinanceException(__('fin_withdraw_too_much', ['amount' => money($balance)]));
            }
        }
    }

    private static function ledgerRow(array $d, int $id): array
    {
        $acc = (int) $d['account_id'];
        return [
            'type'            => $d['kind'],
            'txn_date'        => $d['invest_date'],
            'amount'          => $d['amount'],
            'method'          => $d['payment_method'],
            'from_account_id' => $d['kind'] === 'withdrawal' ? $acc : null,
            'to_account_id'   => $d['kind'] === 'withdrawal' ? null : $acc,
            'reference'       => $d['reference'],
            'source_type'     => 'investment',
            'source_id'       => $id,
            'notes'           => $d['purpose'],
        ];
    }

    /** $d: investor_id, kind, amount, invest_date, payment_method, account_id, reference, purpose, notes. @return int id */
    public static function create(array $d, ?array $receipt, int $by): int
    {
        return self::db()->transaction(static function (Database $db) use ($d, $receipt, $by): int {
            self::check($d, null);
            $row = $d + [
                'investment_no' => self::newNumber($d['kind'], $d['invest_date']),
                'receipt_path'  => $receipt['path'] ?? null,
                'receipt_name'  => $receipt['name'] ?? null,
                'created_by'    => $by,
            ];
            $id = $db->insert('fin_investments', $row);
            $txn = FinLedger::post(self::ledgerRow($d, $id), $by);
            $db->update('fin_investments', ['txn_id' => $txn], 'id = :id', ['id' => $id]);
            Audit::log('finance.investment_create', 'fin_investments', $id, null, $row + ['txn_id' => $txn]);
            return $id;
        });
    }

    public static function update(int $id, array $d, ?array $receipt, bool $removeReceipt, int $by): void
    {
        $oldFile = null;
        self::db()->transaction(static function (Database $db) use ($id, $d, $receipt, $removeReceipt, $by, &$oldFile): void {
            $cur = $db->fetch('SELECT * FROM fin_investments WHERE id = :id FOR UPDATE', ['id' => $id]);
            if (!$cur) {
                throw new FinanceException(__('fin_not_found'));
            }
            if ($cur['status'] !== 'confirmed') {
                throw new FinanceException(__('fin_reversed_locked'));
            }
            $d['kind'] = $cur['kind']; // an investment cannot turn into a withdrawal
            self::check($d, $cur);
            $money = ['amount', 'invest_date', 'payment_method', 'account_id'];
            $changed = false;
            foreach ($money as $k) {
                if ((string) $cur[$k] !== (string) $d[$k] && !($k === 'amount' && abs((float) $cur[$k] - (float) $d[$k]) < 0.001)) {
                    $changed = true;
                }
            }
            if ((string) $cur['reference'] !== (string) $d['reference']) {
                $changed = true;
            }
            $set = $d + ['updated_by' => $by];
            if ($receipt) {
                $set['receipt_path'] = $receipt['path'];
                $set['receipt_name'] = $receipt['name'];
                $oldFile = $cur['receipt_path'];
            } elseif ($removeReceipt && $cur['receipt_path']) {
                $set['receipt_path'] = $set['receipt_name'] = null;
                $oldFile = $cur['receipt_path'];
            }
            if ($changed) {
                if ($cur['txn_id']) {
                    FinLedger::reverse((int) $cur['txn_id'], __('fin_corrected_record', ['no' => $cur['investment_no']]), $by);
                }
                $set['txn_id'] = FinLedger::post(self::ledgerRow($d, $id), $by);
            }
            $db->update('fin_investments', $set, 'id = :id', ['id' => $id]);
            Audit::log('finance.investment_update', 'fin_investments', $id, $cur, $set);
        });
        if ($oldFile) {
            PrivateFile::delete($oldFile);
        }
    }

    public static function reverse(int $id, string $reason, int $by): void
    {
        self::db()->transaction(static function (Database $db) use ($id, $reason, $by): void {
            $cur = $db->fetch('SELECT * FROM fin_investments WHERE id = :id FOR UPDATE', ['id' => $id]);
            if (!$cur || $cur['status'] !== 'confirmed') {
                throw new FinanceException(__('fin_already_reversed'));
            }
            if (trim($reason) === '') {
                throw new FinanceException(__('fin_reason_required'));
            }
            if ($cur['kind'] === 'investment') {
                // reversing an investment must not leave the investor with more withdrawn than invested
                $inv = self::investor((int) $cur['investor_id']);
                if ($inv && (float) $inv['balance'] - (float) $cur['amount'] < -0.009) {
                    throw new FinanceException(__('fin_reverse_withdrawn_first'));
                }
            }
            if ($cur['txn_id']) {
                FinLedger::reverse((int) $cur['txn_id'], $reason, $by);
            }
            $set = ['status' => 'reversed', 'reversed_at' => date('Y-m-d H:i:s'), 'reversed_by' => $by, 'reverse_reason' => mb_substr(trim($reason), 0, 255)];
            $db->update('fin_investments', $set, 'id = :id', ['id' => $id]);
            Audit::log('finance.investment_reverse', 'fin_investments', $id, ['status' => 'confirmed'], $set);
        });
    }

    /** Filtered list: from, to, investor, method, kind, status, q. @return array{rows: array, total: int, sum_in: float, sum_out: float} */
    public static function search(array $f, int $limit, int $offset): array
    {
        [$w, $p] = self::where($f);
        $db = self::db();
        $agg = $db->fetch(
            "SELECT COUNT(*) AS n,
                    COALESCE(SUM(CASE WHEN iv.status = 'confirmed' AND iv.kind = 'investment' THEN iv.amount END), 0) AS sum_in,
                    COALESCE(SUM(CASE WHEN iv.status = 'confirmed' AND iv.kind = 'withdrawal' THEN iv.amount END), 0) AS sum_out
               FROM fin_investments iv JOIN fin_investors i ON i.id = iv.investor_id WHERE {$w}",
            $p
        );
        $rows = $db->fetchAll(
            "SELECT iv.*, i.name AS investor_name, i.phone AS investor_phone, a.name AS account_name, u.name AS created_name
               FROM fin_investments iv JOIN fin_investors i ON i.id = iv.investor_id JOIN fin_accounts a ON a.id = iv.account_id
               LEFT JOIN users u ON u.id = iv.created_by
              WHERE {$w} ORDER BY iv.invest_date DESC, iv.id DESC LIMIT {$limit} OFFSET {$offset}",
            $p
        );
        return ['rows' => $rows, 'total' => (int) $agg['n'], 'sum_in' => (float) $agg['sum_in'], 'sum_out' => (float) $agg['sum_out']];
    }

    /** WHERE for the list / report. */
    public static function where(array $f): array
    {
        $w = 'iv.invest_date BETWEEN :f AND :t';
        $p = ['f' => $f['from'], 't' => $f['to']];
        if (!empty($f['investor'])) {
            $w .= ' AND iv.investor_id = :inv';
            $p['inv'] = (int) $f['investor'];
        }
        if (!empty($f['method'])) {
            $w .= ' AND iv.payment_method = :m';
            $p['m'] = $f['method'];
        }
        if (!empty($f['kind'])) {
            $w .= ' AND iv.kind = :k';
            $p['k'] = $f['kind'];
        }
        if (!empty($f['status'])) {
            $w .= ' AND iv.status = :st';
            $p['st'] = $f['status'];
        }
        if (($f['q'] ?? '') !== '') {
            $w .= ' AND (iv.investment_no LIKE :q OR iv.reference LIKE :q2 OR iv.purpose LIKE :q3 OR i.name LIKE :q4)';
            foreach (['q', 'q2', 'q3', 'q4'] as $k) {
                $p[$k] = '%' . $f['q'] . '%';
            }
        }
        return [$w, $p];
    }
}
