<?php
declare(strict_types=1);

/**
 * Business expenses = expense rows of the existing account_entries table (so the P&L, the Accounting pages and the
 * entries report keep working), with approval, receipt, payee and the account the money was paid from.
 *
 *   pending  --approve-->  approved (ledger 'expense' out of the account; counted in the P&L by expense date)
 *   pending  --reject--->  rejected  (edit it to send it for approval again)
 *   approved --reverse-->  reversed  (ledger reversal; leaves the P&L). Approved expenses are never deleted.
 *   pending / rejected can be deleted (soft: deleted_at) - no money moved yet.
 * Categories with in_pnl = 0 (Product Purchase) are paid out of an account but not counted as operating expenses:
 * stock bought is counted as cost of goods when it is sold (Finance::profitLoss), counting it here as well would double it.
 */
final class Expense
{
    public const STATUSES = ['pending', 'approved', 'rejected', 'reversed'];

    private static function db(): Database
    {
        return Database::getInstance();
    }

    public static function categories(bool $activeOnly = true): array
    {
        return self::db()->fetchAll(
            "SELECT * FROM account_categories WHERE type = 'expense'" . ($activeOnly ? ' AND is_active = 1' : '') . ' ORDER BY is_active DESC, sort_order, name_en'
        );
    }

    public static function find(int $id): ?array
    {
        return self::db()->fetch(
            "SELECT e.*, c.name_en, c.name_bn, c.in_pnl, a.name AS account_name, cu.name AS created_name, au.name AS approved_name,
                    ru.name AS reversed_name, t.txn_no
               FROM account_entries e JOIN account_categories c ON c.id = e.category_id LEFT JOIN fin_accounts a ON a.id = e.account_id
               LEFT JOIN users cu ON cu.id = e.created_by LEFT JOIN users au ON au.id = e.approved_by LEFT JOIN users ru ON ru.id = e.reversed_by
               LEFT JOIN fin_transactions t ON t.id = e.txn_id
              WHERE e.id = :id AND e.type = 'expense' AND e.deleted_at IS NULL",
            ['id' => $id]
        ) ?: null;
    }

    private static function newNumber(): string
    {
        $prefix = 'EX' . date('ym');
        $n = (int) self::db()->fetchColumn('SELECT COUNT(*) FROM account_entries WHERE entry_no LIKE :p', ['p' => $prefix . '%']);
        do {
            $no = $prefix . '-' . str_pad((string) ++$n, 4, '0', STR_PAD_LEFT);
        } while (self::db()->fetchColumn('SELECT 1 FROM account_entries WHERE entry_no = :n', ['n' => $no]));
        return $no;
    }

    private static function check(array $d, ?array $cur): void
    {
        $cat = self::db()->fetch("SELECT is_active FROM account_categories WHERE id = :id AND type = 'expense'", ['id' => (int) $d['category_id']]);
        if (!$cat || (!(int) $cat['is_active'] && (int) ($cur['category_id'] ?? 0) !== (int) $d['category_id'])) {
            throw new FinanceException(__('acc_category_mismatch'));
        }
        $acc = FinLedger::account((int) $d['account_id']);
        if (!$acc || (!(int) $acc['is_active'] && (int) ($cur['account_id'] ?? 0) !== (int) $d['account_id'])) {
            throw new FinanceException(__('fin_account_required'));
        }
        if ($dup = FinLedger::duplicateReference($d['payment_method'], $d['reference'], $cur ? ['expense', (int) $cur['id']] : null)) {
            throw new FinanceException(__('fin_duplicate_reference', ['no' => $dup]));
        }
    }

    private static function ledgerRow(array $e, int $id): array
    {
        return [
            'type'            => 'expense',
            'txn_date'        => $e['entry_date'],
            'amount'          => $e['amount'],
            'method'          => $e['payment_method'],
            'from_account_id' => (int) $e['account_id'],
            'reference'       => $e['reference'],
            'source_type'     => 'expense',
            'source_id'       => $id,
            'notes'           => mb_substr(trim(($e['title'] ?? '') . ($e['paid_to'] ? ' → ' . $e['paid_to'] : '')), 0, 500),
        ];
    }

    /** $d: title, category_id, amount, entry_date, payment_method, account_id, paid_to, reference, description, notes. */
    public static function create(array $d, ?array $receipt, bool $approveNow, int $by): int
    {
        return self::db()->transaction(static function (Database $db) use ($d, $receipt, $approveNow, $by): int {
            self::check($d, null);
            $row = $d + [
                'entry_no'     => self::newNumber(),
                'type'         => 'expense',
                'status'       => 'pending',
                'receipt_path' => $receipt['path'] ?? null,
                'receipt_name' => $receipt['name'] ?? null,
                'created_by'   => $by,
            ];
            $id = $db->insert('account_entries', $row);
            Audit::log('finance.expense_create', 'account_entries', $id, null, $row);
            if ($approveNow) {
                self::approve($id, $by);
            }
            return $id;
        });
    }

    public static function approve(int $id, int $by): void
    {
        self::db()->transaction(static function (Database $db) use ($id, $by): void {
            $e = $db->fetch("SELECT * FROM account_entries WHERE id = :id AND type = 'expense' AND deleted_at IS NULL FOR UPDATE", ['id' => $id]);
            if (!$e || $e['status'] !== 'pending') {
                throw new FinanceException(__('fin_not_pending'));
            }
            if (!$e['account_id']) {
                throw new FinanceException(__('fin_account_required'));
            }
            $txn = FinLedger::post(self::ledgerRow($e, $id) + ['approved_by' => $by], $by);
            $set = ['status' => 'approved', 'approved_by' => $by, 'approved_at' => date('Y-m-d H:i:s'), 'reject_reason' => null, 'txn_id' => $txn];
            $db->update('account_entries', $set, 'id = :id', ['id' => $id]);
            Audit::log('finance.expense_approve', 'account_entries', $id, ['status' => 'pending'], $set);
        });
    }

    public static function reject(int $id, string $reason, int $by): void
    {
        $e = self::find($id);
        if (!$e || $e['status'] !== 'pending') {
            throw new FinanceException(__('fin_not_pending'));
        }
        if (trim($reason) === '') {
            throw new FinanceException(__('fin_reason_required'));
        }
        $set = ['status' => 'rejected', 'reject_reason' => mb_substr(trim($reason), 0, 255), 'approved_by' => $by, 'approved_at' => date('Y-m-d H:i:s')];
        self::db()->update('account_entries', $set, 'id = :id', ['id' => $id]);
        Audit::log('finance.expense_reject', 'account_entries', $id, ['status' => 'pending'], $set);
    }

    /** Edit. Pending / rejected: free (a rejected one goes back to pending). Approved: the ledger row is reversed and re-posted when money fields change. */
    public static function update(int $id, array $d, ?array $receipt, bool $removeReceipt, int $by): void
    {
        $oldFile = null;
        self::db()->transaction(static function (Database $db) use ($id, $d, $receipt, $removeReceipt, $by, &$oldFile): void {
            $cur = $db->fetch("SELECT * FROM account_entries WHERE id = :id AND type = 'expense' AND deleted_at IS NULL FOR UPDATE", ['id' => $id]);
            if (!$cur) {
                throw new FinanceException(__('fin_not_found'));
            }
            if ($cur['status'] === 'reversed') {
                throw new FinanceException(__('fin_reversed_locked'));
            }
            self::check($d, $cur);
            $set = $d + ['updated_by' => $by];
            if ($receipt) {
                $set['receipt_path'] = $receipt['path'];
                $set['receipt_name'] = $receipt['name'];
                $oldFile = $cur['receipt_path'];
            } elseif ($removeReceipt && $cur['receipt_path']) {
                $set['receipt_path'] = $set['receipt_name'] = null;
                $oldFile = $cur['receipt_path'];
            }
            if ($cur['status'] === 'rejected') {
                $set['status'] = 'pending';
                $set['reject_reason'] = null;
            }
            if ($cur['status'] === 'approved') {
                $changed = abs((float) $cur['amount'] - (float) $d['amount']) >= 0.001;
                foreach (['entry_date', 'payment_method', 'account_id', 'reference'] as $k) {
                    $changed = $changed || (string) $cur[$k] !== (string) $d[$k];
                }
                if ($changed) {
                    if ($cur['txn_id']) {
                        FinLedger::reverse((int) $cur['txn_id'], __('fin_corrected_record', ['no' => $cur['entry_no']]), $by);
                    }
                    $set['txn_id'] = FinLedger::post(self::ledgerRow($d + ['title' => $cur['title']], $id), $by);
                }
            }
            $db->update('account_entries', $set, 'id = :id', ['id' => $id]);
            Audit::log('finance.expense_update', 'account_entries', $id, $cur, $set);
        });
        if ($oldFile) {
            PrivateFile::delete($oldFile);
        }
    }

    public static function reverse(int $id, string $reason, int $by): void
    {
        self::db()->transaction(static function (Database $db) use ($id, $reason, $by): void {
            $cur = $db->fetch("SELECT * FROM account_entries WHERE id = :id AND type = 'expense' AND deleted_at IS NULL FOR UPDATE", ['id' => $id]);
            if (!$cur || $cur['status'] !== 'approved') {
                throw new FinanceException(__('fin_already_reversed'));
            }
            if (trim($reason) === '') {
                throw new FinanceException(__('fin_reason_required'));
            }
            if ($cur['txn_id']) {
                FinLedger::reverse((int) $cur['txn_id'], $reason, $by);
            }
            $set = ['status' => 'reversed', 'reversed_at' => date('Y-m-d H:i:s'), 'reversed_by' => $by, 'reverse_reason' => mb_substr(trim($reason), 0, 255)];
            $db->update('account_entries', $set, 'id = :id', ['id' => $id]);
            Audit::log('finance.expense_reverse', 'account_entries', $id, ['status' => 'approved'], $set);
        });
    }

    /** Only pending / rejected (no money moved). Soft delete, kept for the audit trail. */
    public static function delete(int $id, int $by): void
    {
        $e = self::find($id);
        if (!$e || !in_array($e['status'], ['pending', 'rejected'], true)) {
            throw new FinanceException(__('fin_cannot_delete_approved'));
        }
        self::db()->update('account_entries', ['deleted_at' => date('Y-m-d H:i:s'), 'updated_by' => $by], 'id = :id', ['id' => $id]);
        Audit::log('finance.expense_delete', 'account_entries', $id, $e, null);
    }

    /** WHERE for list / report: from, to, category, method, status, account, q. */
    public static function where(array $f): array
    {
        $w = "e.type = 'expense' AND e.deleted_at IS NULL AND e.entry_date BETWEEN :f AND :t";
        $p = ['f' => $f['from'], 't' => $f['to']];
        foreach (['category' => 'e.category_id', 'account' => 'e.account_id'] as $k => $col) {
            if (!empty($f[$k])) {
                $w .= " AND {$col} = :{$k}";
                $p[$k] = (int) $f[$k];
            }
        }
        if (!empty($f['method'])) {
            $w .= ' AND e.payment_method = :m';
            $p['m'] = $f['method'];
        }
        if (!empty($f['status'])) {
            $w .= ' AND e.status = :st';
            $p['st'] = $f['status'];
        }
        if (($f['q'] ?? '') !== '') {
            $w .= ' AND (e.entry_no LIKE :q OR e.title LIKE :q2 OR e.paid_to LIKE :q3 OR e.reference LIKE :q4 OR e.description LIKE :q5)';
            foreach (['q', 'q2', 'q3', 'q4', 'q5'] as $k) {
                $p[$k] = '%' . $f['q'] . '%';
            }
        }
        return [$w, $p];
    }

    public static function search(array $f, int $limit, int $offset): array
    {
        [$w, $p] = self::where($f);
        $db = self::db();
        $agg = $db->fetch(
            "SELECT COUNT(*) AS n, COALESCE(SUM(CASE WHEN e.status = 'approved' THEN e.amount END), 0) AS approved,
                    COALESCE(SUM(CASE WHEN e.status = 'pending' THEN e.amount END), 0) AS pending
               FROM account_entries e WHERE {$w}",
            $p
        );
        $rows = $db->fetchAll(
            "SELECT e.*, c.name_en, c.name_bn, c.in_pnl, a.name AS account_name, u.name AS created_name
               FROM account_entries e JOIN account_categories c ON c.id = e.category_id LEFT JOIN fin_accounts a ON a.id = e.account_id
               LEFT JOIN users u ON u.id = e.created_by
              WHERE {$w} ORDER BY e.entry_date DESC, e.id DESC LIMIT {$limit} OFFSET {$offset}",
            $p
        );
        return ['rows' => $rows, 'total' => (int) $agg['n'], 'approved' => (float) $agg['approved'], 'pending' => (float) $agg['pending']];
    }
}
