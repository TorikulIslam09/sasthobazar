<?php
declare(strict_types=1);

/**
 * Cash & bank accounts and the money ledger (fin_transactions).
 *
 * Every money movement into, out of or between the business's accounts is one ledger row:
 *   investment   investor -> account (to)              withdrawal   account (from) -> investor
 *   expense      account (from) -> paid out            cod_deposit  COD cash -> account (to)
 *   transfer     account (from) -> account (to)        receipt / payment  other money in / out (loans, payouts, refunds...)
 *   reversal     undoes one row (from/to swapped); the original is marked 'reversed'. Rows are never deleted or edited.
 *
 * Balance = opening balance + money in (to_account) - money out (from_account), over all rows (a reversal nets its original to 0).
 * The ledger is about money, not profit: investment and COD deposits are not income (the sale was income when delivered,
 * see Finance::profitLoss), transfers move money between accounts and change no totals.
 */
final class FinLedger
{
    public const METHODS = ['cash', 'bkash', 'nagad', 'rocket', 'bank', 'card', 'other'];
    public const ACCOUNT_TYPES = ['cash', 'bank', 'bkash', 'nagad', 'rocket', 'other'];
    public const TYPES = ['investment', 'withdrawal', 'expense', 'cod_deposit', 'transfer', 'receipt', 'payment', 'reversal'];
    /** what a manual "other money in / out" row is for */
    public const PURPOSES = ['loan', 'owner', 'seller_payout', 'customer_refund', 'supplier', 'other'];

    private static function db(): Database
    {
        return Database::getInstance();
    }

    /* ---------------- accounts ---------------- */

    /** SQL expression: current balance of account alias a. */
    private const BALANCE_SQL = 'a.opening_balance
        + COALESCE((SELECT SUM(t.amount) FROM fin_transactions t WHERE t.to_account_id = a.id), 0)
        - COALESCE((SELECT SUM(t.amount) FROM fin_transactions t WHERE t.from_account_id = a.id), 0)';

    /** Accounts with their current balance. */
    public static function accounts(bool $activeOnly = false): array
    {
        return self::db()->fetchAll(
            'SELECT a.*, ' . self::BALANCE_SQL . ' AS balance FROM fin_accounts a' . ($activeOnly ? ' WHERE a.is_active = 1' : '')
            . " ORDER BY a.is_active DESC, FIELD(a.type, 'cash','bank','bkash','nagad','rocket','other'), a.name"
        );
    }

    public static function account(int $id): ?array
    {
        return self::db()->fetch('SELECT a.*, ' . self::BALANCE_SQL . ' AS balance FROM fin_accounts a WHERE a.id = :id', ['id' => $id]) ?: null;
    }

    /** Balance at the end of $date (opening balance counts from its opening date). */
    public static function balanceAt(int $accountId, string $date): float
    {
        $a = self::db()->fetch('SELECT opening_balance, opening_date FROM fin_accounts WHERE id = :id', ['id' => $accountId]);
        if (!$a) {
            return 0.0;
        }
        $open = $a['opening_date'] <= $date ? (float) $a['opening_balance'] : 0.0;
        $in = (float) self::db()->fetchColumn('SELECT COALESCE(SUM(amount), 0) FROM fin_transactions WHERE to_account_id = :a AND txn_date <= :d', ['a' => $accountId, 'd' => $date]);
        $out = (float) self::db()->fetchColumn('SELECT COALESCE(SUM(amount), 0) FROM fin_transactions WHERE from_account_id = :a AND txn_date <= :d', ['a' => $accountId, 'd' => $date]);
        return round($open + $in - $out, 2);
    }

    /** Total current balance by account type: ['cash' => .., 'bank' => .., ...]. */
    public static function balancesByType(): array
    {
        $out = array_fill_keys(self::ACCOUNT_TYPES, 0.0);
        foreach (self::accounts() as $a) {
            $out[$a['type']] += (float) $a['balance'];
        }
        return array_map(static fn($v) => round($v, 2), $out);
    }

    /** Payment method that matches an account (a deposit into a bKash account is a bKash payment). */
    public static function methodFor(array $account): string
    {
        return in_array($account['type'], ['cash', 'bank', 'bkash', 'nagad', 'rocket'], true) ? $account['type'] : 'other';
    }

    /* ---------------- posting ---------------- */

    /**
     * Post one ledger row. $t: type, txn_date, amount, method, from_account_id?, to_account_id?, reference?, purpose?,
     * source_type?, source_id?, notes?, approved_by?. Call inside the caller's transaction. @return int id
     */
    public static function post(array $t, int $by): int
    {
        $db = self::db();
        $amount = round((float) ($t['amount'] ?? 0), 2);
        $from = !empty($t['from_account_id']) ? (int) $t['from_account_id'] : null;
        $to = !empty($t['to_account_id']) ? (int) $t['to_account_id'] : null;
        if ($amount <= 0) {
            throw new FinanceException(__('fin_amount_positive'));
        }
        if (!$from && !$to) {
            throw new FinanceException(__('fin_account_required'));
        }
        if ($from && $from === $to) {
            throw new FinanceException(__('fin_same_account'));
        }
        if (!in_array($t['type'] ?? '', self::TYPES, true) || ($t['type'] ?? '') === 'reversal') {
            throw new InvalidArgumentException('Bad ledger type');
        }
        foreach (array_filter([$from, $to]) as $acc) {
            $active = $db->fetchColumn('SELECT is_active FROM fin_accounts WHERE id = :id FOR UPDATE', ['id' => $acc]);
            if ($active === false || $active === null) {
                throw new FinanceException(__('fin_account_required'));
            }
            if (!(int) $active) {
                throw new FinanceException(__('fin_account_inactive'));
            }
        }
        $row = [
            'txn_no'          => 'TMP' . bin2hex(random_bytes(8)),
            'txn_date'        => $t['txn_date'],
            'type'            => $t['type'],
            'purpose'         => $t['purpose'] ?? null,
            'amount'          => $amount,
            'method'          => in_array($t['method'] ?? '', self::METHODS, true) ? $t['method'] : 'other',
            'from_account_id' => $from,
            'to_account_id'   => $to,
            'reference'       => ($t['reference'] ?? '') !== '' ? mb_substr((string) $t['reference'], 0, 100) : null,
            'source_type'     => $t['source_type'] ?? null,
            'source_id'       => $t['source_id'] ?? null,
            'notes'           => ($t['notes'] ?? '') !== '' ? mb_substr((string) $t['notes'], 0, 500) : null,
            'created_by'      => $by,
            'approved_by'     => $t['approved_by'] ?? $by,
        ];
        $id = $db->insert('fin_transactions', $row);
        $row['txn_no'] = self::number($id, (string) $t['txn_date']);
        $db->update('fin_transactions', ['txn_no' => $row['txn_no']], 'id = :id', ['id' => $id]);
        Audit::log('finance.txn_post', 'fin_transactions', $id, null, $row);
        return $id;
    }

    /** TX-YYMMDD-000123 (the id makes it unique, the date makes it readable). */
    private static function number(int $id, string $date): string
    {
        return 'TX-' . date('ymd', strtotime($date) ?: time()) . '-' . str_pad((string) $id, 6, '0', STR_PAD_LEFT);
    }

    /**
     * Undo a posted row with an opposite row. The original stays (marked 'reversed'). Call inside a transaction.
     * @return int id of the reversal row
     */
    public static function reverse(int $id, string $reason, int $by, ?string $date = null): int
    {
        $db = self::db();
        $t = $db->fetch('SELECT * FROM fin_transactions WHERE id = :id FOR UPDATE', ['id' => $id]);
        if (!$t) {
            throw new FinanceException(__('fin_txn_not_found'));
        }
        if ($t['type'] === 'reversal' || $t['status'] === 'reversed') {
            throw new FinanceException(__('fin_already_reversed'));
        }
        $reason = trim($reason);
        if ($reason === '') {
            throw new FinanceException(__('fin_reason_required'));
        }
        $row = [
            'txn_no'          => 'TMP' . bin2hex(random_bytes(8)),
            'txn_date'        => $date ?? date('Y-m-d'),
            'type'            => 'reversal',
            'purpose'         => $t['type'],
            'amount'          => $t['amount'],
            'method'          => $t['method'],
            'from_account_id' => $t['to_account_id'],
            'to_account_id'   => $t['from_account_id'],
            'reference'       => $t['txn_no'],
            'source_type'     => $t['source_type'],
            'source_id'       => $t['source_id'],
            'reversal_of'     => $id,
            'notes'           => mb_substr($reason, 0, 500),
            'created_by'      => $by,
            'approved_by'     => $by,
        ];
        $rid = $db->insert('fin_transactions', $row);
        $db->update('fin_transactions', ['txn_no' => self::number($rid, $row['txn_date'])], 'id = :id', ['id' => $rid]);
        $db->update('fin_transactions', ['status' => 'reversed', 'reversed_by_txn' => $rid], 'id = :id', ['id' => $id]);
        Audit::log('finance.txn_reverse', 'fin_transactions', $id, ['status' => 'posted'], ['status' => 'reversed', 'reversal_id' => $rid, 'reason' => $reason]);
        return $rid;
    }

    /**
     * Is this payment reference (bKash TrxID, bank ref...) already used by another live record?
     * Returns the number of the record that has it, or null. Empty references are never duplicates.
     * $except = [source_type, id] of the record being edited.
     */
    public static function duplicateReference(string $method, ?string $reference, ?array $except = null): ?string
    {
        $ref = trim((string) $reference);
        if ($ref === '' || $method === 'cash') {
            return null;
        }
        $db = self::db();
        [$xt, $xid] = $except ?? ['', 0];
        $hit = $db->fetchColumn(
            "SELECT investment_no FROM fin_investments WHERE status = 'confirmed' AND payment_method = :m AND reference = :r" . ($xt === 'investment' ? ' AND id <> :x' : '') . ' LIMIT 1',
            ['m' => $method, 'r' => $ref] + ($xt === 'investment' ? ['x' => $xid] : [])
        );
        if (!$hit) {
            $hit = $db->fetchColumn(
                "SELECT entry_no FROM account_entries WHERE deleted_at IS NULL AND status IN ('pending','approved') AND payment_method = :m AND reference = :r"
                . ($xt === 'expense' ? ' AND id <> :x' : '') . ' LIMIT 1',
                ['m' => $method, 'r' => $ref] + ($xt === 'expense' ? ['x' => $xid] : [])
            );
        }
        if (!$hit) {
            $hit = $db->fetchColumn(
                "SELECT txn_no FROM fin_transactions WHERE status = 'posted' AND type IN ('transfer','receipt','payment','cod_deposit') AND method = :m AND reference = :r"
                . ($xt === 'txn' ? ' AND id <> :x' : '') . ' LIMIT 1',
                ['m' => $method, 'r' => $ref] + ($xt === 'txn' ? ['x' => $xid] : [])
            );
        }
        return $hit ?: null;
    }

    /** Ledger rows of a source record (investment / expense...), newest first. */
    public static function forSource(string $type, int $id): array
    {
        return self::db()->fetchAll(
            'SELECT t.*, fa.name AS from_name, ta.name AS to_name, u.name AS by_name FROM fin_transactions t
               LEFT JOIN fin_accounts fa ON fa.id = t.from_account_id LEFT JOIN fin_accounts ta ON ta.id = t.to_account_id
               LEFT JOIN users u ON u.id = t.created_by
              WHERE t.source_type = :s AND t.source_id = :i ORDER BY t.id DESC',
            ['s' => $type, 'i' => $id]
        );
    }

    /* ---------------- shared validation helpers ---------------- */

    public static function validDate(string $d, bool $allowFuture = false): bool
    {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) || !checkdate((int) substr($d, 5, 2), (int) substr($d, 8, 2), (int) substr($d, 0, 4))) {
            return false;
        }
        return $allowFuture || $d <= date('Y-m-d');
    }

    public static function validAmount(string $v): bool
    {
        return (bool) preg_match('/^\d{1,11}(\.\d{1,2})?$/', trim($v)) && (float) $v > 0;
    }

    /** Store a receipt (image / PDF, private). @return array{path:string,name:string}|null; throws FinanceException on a bad file. */
    public static function storeReceipt(string $field = 'receipt'): ?array
    {
        $f = $_FILES[$field] ?? null;
        if (!$f || ($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            return null;
        }
        if ($err = PrivateFile::validate($f)) {
            throw new FinanceException($err);
        }
        $s = PrivateFile::store($f, 'finance');
        return ['path' => $s['path'], 'name' => $s['name']];
    }
}
