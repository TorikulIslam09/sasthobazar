<?php
declare(strict_types=1);

/** Business finance: dashboard, cash & bank accounts, the transaction ledger, financial reports. */
class FinanceController extends FinanceBaseController
{
    /* ---------------- dashboard ---------------- */

    public function dashboard(): void
    {
        $f = $this->listFilters(date('Y-m-01'));
        $this->view('admin/finance/dashboard', [
            'title'    => __('fin_dashboard'),
            'f'        => $f,
            'd'        => FinanceReports::dashboard($f['from'], $f['to']),
            'accounts' => can('fin_accounts.view') ? FinLedger::accounts(true) : [],
            'recent'   => can('fin_accounts.view') ? $this->txnRows(['from' => '2000-01-01', 'to' => date('Y-m-d', strtotime('+1 year'))], 8, 0)['rows'] : [],
        ], 'admin');
    }

    /* ---------------- accounts ---------------- */

    /** Calculator + quick money tools (cash count, profit, percentage, investor share). Nothing is saved. */
    public function calculator(): void
    {
        $this->view('admin/finance/calculator', ['title' => __('fin_calculator')], 'admin');
    }

    public function accounts(): void
    {
        [$input, $errors] = $this->formState(['type' => 'cash', 'opening_date' => date('Y-m-d'), 'opening_balance' => '0', 'txn_date' => date('Y-m-d')]);
        $this->view('admin/finance/accounts', [
            'title'    => __('fin_cash_bank'),
            'accounts' => FinLedger::accounts(),
            'input'    => $input,
            'errors'   => $errors,
        ], 'admin');
    }

    public function saveAccount(): void
    {
        $in = $this->postData();
        $id = (int) ($in['id'] ?? 0);
        $e = $this->validate($in, [
            'name' => 'required|max:100', 'type' => 'required|in:' . implode(',', FinLedger::ACCOUNT_TYPES), 'account_no' => 'max:50',
            'bank_name' => 'max:100', 'branch' => 'max:100', 'note' => 'max:255', 'opening_date' => 'required|date',
        ]);
        if (!preg_match('/^-?\d{1,11}(\.\d{1,2})?$/', $in['opening_balance'] ?? '')) {
            $e['opening_balance'] = __('v_decimal');
        }
        if (!$e && $this->db->fetchColumn('SELECT 1 FROM fin_accounts WHERE name = :n' . ($id ? ' AND id <> :id' : ''), ['n' => $in['name']] + ($id ? ['id' => $id] : []))) {
            $e['name'] = __('fin_account_name_taken');
        }
        if ($e) {
            $this->fail($e, $in + ['_form' => 'account'], 'admin/finance/accounts');
        }
        $data = [
            'name' => $in['name'], 'type' => $in['type'], 'account_no' => $in['account_no'] ?: null, 'bank_name' => $in['bank_name'] ?: null,
            'branch' => $in['branch'] ?: null, 'note' => $in['note'] ?: null, 'opening_balance' => $in['opening_balance'], 'opening_date' => $in['opening_date'],
        ];
        if ($id) {
            $old = $this->db->fetch('SELECT * FROM fin_accounts WHERE id = :id', ['id' => $id]);
            if (!$old) {
                $this->notFound();
            }
            $data['is_active'] = !empty($in['is_active']) ? 1 : 0;
            $this->db->update('fin_accounts', $data, 'id = :id', ['id' => $id]);
            Audit::log('finance.account_update', 'fin_accounts', $id, $old, $data); // opening balance changes are in the audit log
        } else {
            $data['created_by'] = Auth::id();
            $id = $this->db->insert('fin_accounts', $data);
            Audit::log('finance.account_create', 'fin_accounts', $id, null, $data);
        }
        flash('success', __('fin_account_saved'));
        redirect('admin/finance/accounts');
    }

    /** Account statement with running balance. */
    public function account(string $id): void
    {
        $a = FinLedger::account((int) $id);
        if (!$a) {
            $this->notFound();
        }
        $f = $this->listFilters(date('Y-m-01'));
        $p = ['a' => (int) $id, 'a2' => (int) $id, 'f' => $f['from'], 't' => $f['to']];
        $rows = $this->db->fetchAll(
            'SELECT t.*, fa.name AS from_name, ta.name AS to_name, u.name AS by_name FROM fin_transactions t
               LEFT JOIN fin_accounts fa ON fa.id = t.from_account_id LEFT JOIN fin_accounts ta ON ta.id = t.to_account_id LEFT JOIN users u ON u.id = t.created_by
              WHERE (t.from_account_id = :a OR t.to_account_id = :a2) AND t.txn_date BETWEEN :f AND :t ORDER BY t.txn_date, t.id',
            $p
        );
        $before = date('Y-m-d', strtotime($f['from'] . ' -1 day'));
        $opening = FinLedger::balanceAt((int) $id, $before);
        $openedInRange = $a['opening_date'] >= $f['from'] && $a['opening_date'] <= $f['to'];
        if ($openedInRange) {
            $opening += (float) $a['opening_balance'];
        }
        $run = $opening;
        foreach ($rows as &$r) {
            $r['in'] = (int) $r['to_account_id'] === (int) $id ? (float) $r['amount'] : 0.0;
            $r['out'] = (int) $r['from_account_id'] === (int) $id ? (float) $r['amount'] : 0.0;
            $run = round($run + $r['in'] - $r['out'], 2);
            $r['running'] = $run;
        }
        unset($r);
        $this->view('admin/finance/account', [
            'title'   => $a['name'],
            'a'       => $a,
            'f'       => $f,
            'rows'    => $rows,
            'opening' => $opening,
            'closing' => $run,
        ], 'admin');
    }

    /** Transfer between accounts, or other money in / out (loan, owner, seller payout, refund...). */
    public function storeTxn(): void
    {
        $in = $this->postData();
        $kind = $in['kind'] ?? '';
        $back = 'admin/finance/accounts';
        if (!in_array($kind, ['transfer', 'receipt', 'payment'], true)) {
            $this->fail(['_' => __('v_in')], $in, $back);
        }
        $e = $this->moneyErrors($in, 'amount', 'txn_date');
        if (mb_strlen($in['notes'] ?? '') > 500) {
            $e['notes'] = __('v_max', ['n' => 500]);
        }
        $from = (int) ($in['from_account_id'] ?? 0);
        $to = (int) ($in['to_account_id'] ?? 0);
        if ($kind === 'transfer' && (!$from || !$to)) {
            $e['to_account_id'] = __('fin_account_required');
        }
        if ($kind === 'receipt' && !$to) {
            $e['to_account_id'] = __('fin_account_required');
        }
        if ($kind === 'payment' && !$from) {
            $e['from_account_id'] = __('fin_account_required');
        }
        if ($kind !== 'transfer' && !in_array($in['purpose'] ?? '', FinLedger::PURPOSES, true)) {
            $e['purpose'] = __('v_in');
        }
        if ($kind !== 'transfer' && trim($in['notes'] ?? '') === '') {
            $e['notes'] = __('v_required');
        }
        if ($e) {
            $this->fail($e, $in + ['_form' => $kind], $back);
        }
        if ($dup = FinLedger::duplicateReference($in['payment_method'], $in['reference'] ?? null)) {
            $this->fail(['_' => __('fin_duplicate_reference', ['no' => $dup])], $in + ['_form' => $kind], $back);
        }
        if ($kind !== 'receipt' && ($acc = FinLedger::account($from)) && (float) $acc['balance'] < (float) $in['amount'] && empty($in['allow_negative'])) {
            $this->fail(['_' => __('fin_not_enough_balance', ['account' => $acc['name'], 'amount' => money($acc['balance'])])], $in + ['_form' => $kind, 'ask_negative' => 1], $back);
        }
        try {
            $id = $this->db->transaction(fn() => FinLedger::post([
                'type' => $kind, 'txn_date' => $in['txn_date'], 'amount' => $in['amount'], 'method' => $in['payment_method'],
                'from_account_id' => $kind === 'receipt' ? null : $from, 'to_account_id' => $kind === 'payment' ? null : $to,
                'reference' => $in['reference'] ?? null, 'purpose' => $kind === 'transfer' ? null : $in['purpose'], 'source_type' => 'manual', 'notes' => $in['notes'] ?? null,
            ], (int) Auth::id()));
        } catch (FinanceException $ex) {
            $this->fail(['_' => $ex->getMessage()], $in + ['_form' => $kind], $back);
        }
        $no = (string) $this->db->fetchColumn('SELECT txn_no FROM fin_transactions WHERE id = :id', ['id' => $id]);
        flash('success', __('fin_txn_saved', ['no' => $no]));
        redirect($back);
    }

    /** Reverse a manual ledger row (investments / expenses / COD deposits are reversed from their own pages). */
    public function reverseTxn(string $id): void
    {
        $t = $this->db->fetch('SELECT * FROM fin_transactions WHERE id = :id', ['id' => (int) $id]);
        if (!$t) {
            $this->notFound();
        }
        $back = Helpers::str('back') === 'ledger' ? 'admin/finance/transactions' : 'admin/finance/accounts';
        if ($t['source_type'] !== 'manual') {
            flash('error', __('fin_reverse_from_source'));
            redirect($back);
        }
        try {
            $this->db->transaction(fn() => FinLedger::reverse((int) $id, Helpers::str('reason'), (int) Auth::id()));
            flash('success', __('fin_txn_reversed', ['no' => $t['txn_no']]));
        } catch (FinanceException $e) {
            flash('error', $e->getMessage());
        }
        redirect($back);
    }

    /* ---------------- ledger ---------------- */

    private function txnRows(array $f, int $limit, int $offset): array
    {
        $w = 't.txn_date BETWEEN :f AND :t';
        $p = ['f' => $f['from'], 't' => $f['to']];
        if (!empty($f['type']) && in_array($f['type'], FinLedger::TYPES, true)) {
            $w .= ' AND t.type = :ty';
            $p['ty'] = $f['type'];
        }
        if (!empty($f['account'])) {
            $w .= ' AND (t.from_account_id = :a OR t.to_account_id = :a2)';
            $p += ['a' => (int) $f['account'], 'a2' => (int) $f['account']];
        }
        if (!empty($f['method']) && in_array($f['method'], FinLedger::METHODS, true)) {
            $w .= ' AND t.method = :m';
            $p['m'] = $f['method'];
        }
        if (($f['q'] ?? '') !== '') {
            $w .= ' AND (t.txn_no LIKE :q OR t.reference LIKE :q2 OR t.notes LIKE :q3)';
            $p += ['q' => '%' . $f['q'] . '%', 'q2' => '%' . $f['q'] . '%', 'q3' => '%' . $f['q'] . '%'];
        }
        $total = (int) $this->db->fetchColumn("SELECT COUNT(*) FROM fin_transactions t WHERE {$w}", $p);
        $rows = $this->db->fetchAll(
            "SELECT t.*, fa.name AS from_name, ta.name AS to_name, u.name AS by_name, au.name AS approved_name, rv.txn_no AS reversal_no, og.txn_no AS original_no
               FROM fin_transactions t LEFT JOIN fin_accounts fa ON fa.id = t.from_account_id LEFT JOIN fin_accounts ta ON ta.id = t.to_account_id
               LEFT JOIN users u ON u.id = t.created_by LEFT JOIN users au ON au.id = t.approved_by
               LEFT JOIN fin_transactions rv ON rv.id = t.reversed_by_txn LEFT JOIN fin_transactions og ON og.id = t.reversal_of
              WHERE {$w} ORDER BY t.txn_date DESC, t.id DESC LIMIT {$limit} OFFSET {$offset}",
            $p
        );
        return ['rows' => $rows, 'total' => $total];
    }

    public function transactions(): void
    {
        $f = $this->listFilters(date('Y-m-01')) + ['type' => Helpers::str('type'), 'account' => (int) Helpers::str('account'), 'method' => Helpers::str('method')];
        $count = $this->txnRows($f, 1, 0)['total'];
        $pg = new Paginator($count, 30);
        $this->view('admin/finance/transactions', [
            'title'    => __('fin_transactions'),
            'f'        => $f,
            'rows'     => $this->txnRows($f, $pg->perPage, $pg->offset())['rows'],
            'pg'       => $pg,
            'accounts' => FinLedger::accounts(),
        ], 'admin');
    }

    /* ---------------- reports ---------------- */

    public function reports(): void
    {
        $this->view('admin/finance/reports', ['title' => __('fin_reports')], 'admin');
    }

    private function reportDef(string $key): array
    {
        $def = FinanceReports::LIST[$key] ?? null;
        if (!$def) {
            $this->notFound();
        }
        return $def;
    }

    public function report(string $key): void
    {
        [$icon, $filters] = $this->reportDef($key);
        $f = Reports::filters();
        $this->view('admin/reports/show', [
            'title'   => __('rp_' . $key),
            'key'     => $key,
            'group'   => 'fin_reports',
            'icon'    => $icon,
            'filters' => $filters,
            'f'       => $f,
            'report'  => FinanceReports::build($key, $f),
            'options' => [
                'investors'     => $this->db->fetchAll('SELECT id, name FROM fin_investors ORDER BY name'),
                'expCategories' => Expense::categories(false),
                'accounts'      => $this->db->fetchAll('SELECT id, name FROM fin_accounts ORDER BY name'),
                'couriers'      => $this->db->fetchAll('SELECT id, name FROM couriers ORDER BY name'),
            ],
        ], 'admin');
    }

    public function exportReport(string $key): void
    {
        $this->reportDef($key);
        $format = in_array(Helpers::str('format'), Export::FORMATS, true) ? Helpers::str('format') : 'csv';
        $f = Reports::filters();
        $lang = $_SESSION['lang'] ?? null;
        if ($format === 'pdf') {
            $_SESSION['lang'] = 'en'; // PDF core fonts are Latin only
        }
        try {
            $report = FinanceReports::build($key, $f);
        } finally {
            if ($format === 'pdf') {
                if ($lang === null) {
                    unset($_SESSION['lang']);
                } else {
                    $_SESSION['lang'] = $lang;
                }
            }
        }
        Audit::log('reports.export', 'reports', null, null, ['report' => 'finance.' . $key, 'format' => $format, 'from' => $f['from'], 'to' => $f['to']]);
        Export::download($report, $format, $key . '-' . $f['from'] . '-to-' . $f['to']);
    }
}
