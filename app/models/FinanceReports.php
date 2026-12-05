<?php
declare(strict_types=1);

/**
 * Business finance dashboard figures and the financial reports (same array shape as Reports, so the report page and
 * the CSV / Excel / PDF export are shared). Every figure is read from the database:
 *   investment      fin_investments (confirmed)            expenses   account_entries type expense, status approved
 *   money in / out  fin_transactions (posted, reversals and what they reversed both left out - they cancel)
 *   balances        FinLedger (opening + in - out)          revenue / profit   Finance::profitLoss (recognised on delivery)
 *   COD             fin_cod_collections (synced from shipments + courier settlements)
 * Not revenue: investment, COD deposits, transfers. Not double counted: a COD parcel is one row (unique shipment);
 * product purchases are paid money but not an operating expense (cost of goods is counted when sold).
 */
final class FinanceReports
{
    /** key => [icon, filters] - all need fin_reports.view */
    public const LIST = [
        'finsummary'     => ['bi-clipboard-data', ['range']],
        'investors'      => ['bi-person-vcard', ['range']],
        'investments'    => ['bi-piggy-bank', ['range', 'investor', 'pay_method']],
        'expenses'       => ['bi-wallet2', ['range', 'exp_category', 'exp_status', 'pay_method']],
        'expcategories'  => ['bi-pie-chart', ['range']],
        'codcollections' => ['bi-cash-stack', ['range', 'courier', 'cod_status']],
        'codcouriers'    => ['bi-truck', ['range']],
        'cashflow'       => ['bi-arrow-left-right', ['range', 'account']],
        'monthlypnl'     => ['bi-calculator', ['range']],
    ];

    private static function db(): Database
    {
        return Database::getInstance();
    }

    private static function subtitle(array $f): string
    {
        return __('rp_range', ['from' => dt($f['from'], 'd M Y'), 'to' => dt($f['to'], 'd M Y')]);
    }

    private static function sum(array $rows, array $keys, array $base = []): array
    {
        foreach ($keys as $k) {
            $base[$k] = round(array_sum(array_map(static fn($r) => (float) ($r[$k] ?? 0), $rows)), 2);
        }
        return $base;
    }

    /** Months (Y-m) from $from to $to, at most the last 24. */
    private static function months(string $from, string $to): array
    {
        $out = [];
        for ($m = strtotime(substr($from, 0, 7) . '-01'); $m <= strtotime($to); $m = strtotime('+1 month', $m)) {
            $out[] = date('Y-m', $m);
        }
        return array_slice($out, -24);
    }

    /* ======================================================================
     * Dashboard
     * ==================================================================== */

    /** Money that came in from / went out to outside the business in a period (transfers are inside, reversed pairs cancel). */
    public static function moneyFlow(string $from, string $to): array
    {
        $r = self::db()->fetch(
            "SELECT COALESCE(SUM(CASE WHEN from_account_id IS NULL THEN amount END), 0) AS money_in,
                    COALESCE(SUM(CASE WHEN to_account_id IS NULL THEN amount END), 0) AS money_out
               FROM fin_transactions WHERE status = 'posted' AND type <> 'reversal' AND txn_date BETWEEN :f AND :t",
            ['f' => $from, 't' => $to]
        );
        return ['in' => round((float) $r['money_in'], 2), 'out' => round((float) $r['money_out'], 2)];
    }

    public static function dashboard(string $from, string $to): array
    {
        CodCollection::sync();
        $db = self::db();
        $p = ['f' => $from, 't' => $to];
        $inv = $db->fetch(
            "SELECT COALESCE(SUM(CASE WHEN kind = 'investment' THEN amount END), 0) AS invested, COALESCE(SUM(CASE WHEN kind = 'withdrawal' THEN amount END), 0) AS withdrawn,
                    COALESCE(SUM(CASE WHEN kind = 'investment' AND invest_date BETWEEN :f AND :t THEN amount END), 0) AS invested_period
               FROM fin_investments WHERE status = 'confirmed'",
            $p
        );
        $exp = $db->fetch(
            "SELECT COALESCE(SUM(e.amount), 0) AS total, COALESCE(SUM(CASE WHEN c.in_pnl = 1 THEN e.amount END), 0) AS opex
               FROM account_entries e JOIN account_categories c ON c.id = e.category_id
              WHERE e.type = 'expense' AND e.deleted_at IS NULL AND e.status = 'approved' AND e.entry_date BETWEEN :f AND :t",
            $p
        );
        $pendingExp = (float) $db->fetchColumn("SELECT COALESCE(SUM(amount), 0) FROM account_entries WHERE type = 'expense' AND deleted_at IS NULL AND status = 'pending'");
        $cod = CodCollection::totals();
        $codPeriod = $db->fetch(
            "SELECT COALESCE(SUM(CASE WHEN status IN ('submitted','deposited','reconciled') THEN collected_amount END), 0) AS received,
                    COALESCE(SUM(CASE WHEN status = 'reconciled' THEN collected_amount END), 0) AS reconciled
               FROM fin_cod_collections WHERE collected_at BETWEEN :f AND :t",
            ['f' => $from . ' 00:00:00', 't' => $to . ' 23:59:59']
        );
        $pl = Finance::profitLoss($from, $to);
        $revenue = array_sum(array_column($pl['income'], 1));
        $flow = self::moneyFlow($from, $to);
        $bal = FinLedger::balancesByType();
        $payables = [
            'fin_pay_sellers'  => (float) $db->fetchColumn('SELECT COALESCE(SUM(balance + pending_balance), 0) FROM vendor_wallets'),
            'fin_pay_refunds'  => (float) $db->fetchColumn("SELECT COALESCE(SUM(amount), 0) FROM refunds WHERE status = 'approved'"),
            'fin_pay_expenses' => $pendingExp,
        ];
        $receivables = [
            'fin_rec_courier' => $cod['collected']['amount'],
            'fin_rec_staff'   => $cod['submitted']['amount'],
        ];
        return [
            'cards' => [
                'investment'   => (float) $inv['invested'] - (float) $inv['withdrawn'],
                'invested'     => (float) $inv['invested'],
                'withdrawn'    => (float) $inv['withdrawn'],
                'invested_period' => (float) $inv['invested_period'],
                'expenses'     => (float) $exp['total'],
                'opex'         => (float) $exp['opex'],
                'cod_received' => (float) $codPeriod['received'],
                'cod_reconciled' => (float) $codPeriod['reconciled'],
                'cod_pending'  => $cod['pending']['amount'] + $cod['collected']['amount'] + $cod['submitted']['amount'],
                'revenue'      => round($revenue, 2),
                'net_profit'   => $pl['net_profit'],
                'money_in'     => $flow['in'],
                'money_out'    => $flow['out'],
                'cash'         => $bal['cash'],
                'bank'         => $bal['bank'],
                'mobile'       => round($bal['bkash'] + $bal['nagad'] + $bal['rocket'] + $bal['other'], 2),
                'payables'     => round(array_sum($payables), 2),
                'receivables'  => round(array_sum($receivables), 2),
            ],
            'payables'    => $payables,
            'receivables' => $receivables,
            'cod'         => $cod,
            'charts'      => self::charts($from, $to),
        ];
    }

    private static function charts(string $from, string $to): array
    {
        $db = self::db();
        $months = self::months(date('Y-m-d', strtotime('-11 months', strtotime(substr($to, 0, 7) . '-01'))) < $from ? date('Y-m-01', strtotime('-11 months', strtotime(substr($to, 0, 7) . '-01'))) : $from, $to);
        $labels = array_map(static fn($m) => dt($m . '-01', 'M y'), $months);
        $first = $months[0] . '-01';
        $byMonth = static function (string $sql, array $p) use ($db, $months): array {
            $rows = array_column($db->fetchAll($sql, $p), 'v', 'm');
            return array_map(static fn($m) => round((float) ($rows[$m] ?? 0), 2), $months);
        };
        $p = ['f' => $first, 't' => $to];
        $invested = $byMonth("SELECT DATE_FORMAT(invest_date, '%Y-%m') AS m, SUM(amount) AS v FROM fin_investments WHERE status = 'confirmed' AND kind = 'investment' AND invest_date BETWEEN :f AND :t GROUP BY m", $p);
        $withdrawn = $byMonth("SELECT DATE_FORMAT(invest_date, '%Y-%m') AS m, SUM(amount) AS v FROM fin_investments WHERE status = 'confirmed' AND kind = 'withdrawal' AND invest_date BETWEEN :f AND :t GROUP BY m", $p);
        $expenses = $byMonth("SELECT DATE_FORMAT(entry_date, '%Y-%m') AS m, SUM(amount) AS v FROM account_entries WHERE type = 'expense' AND deleted_at IS NULL AND status = 'approved' AND entry_date BETWEEN :f AND :t GROUP BY m", $p);
        $pc = ['f' => $first . ' 00:00:00', 't' => $to . ' 23:59:59'];
        $codCollected = $byMonth("SELECT DATE_FORMAT(collected_at, '%Y-%m') AS m, SUM(collected_amount) AS v FROM fin_cod_collections WHERE status NOT IN ('pending','cancelled') AND collected_at BETWEEN :f AND :t GROUP BY m", $pc);
        $codDeposited = $byMonth("SELECT DATE_FORMAT(deposited_at, '%Y-%m') AS m, SUM(handover_amount) AS v FROM fin_cod_collections WHERE status IN ('deposited','reconciled') AND deposited_at BETWEEN :f AND :t GROUP BY m", $pc);
        $income = [];
        foreach ($months as $i => $m) {
            $mf = $m . '-01';
            $mt = min(date('Y-m-t', strtotime($mf)), $to);
            $pl = Finance::profitLoss($mf, $mt);
            $income[] = round(array_sum(array_column($pl['income'], 1)) + array_sum(array_column($pl['other_income'], 1)), 2);
        }
        $methods = $db->fetchAll(
            "SELECT method, SUM(amount) AS v FROM fin_transactions WHERE status = 'posted' AND type NOT IN ('reversal','transfer') AND txn_date BETWEEN :f AND :t GROUP BY method ORDER BY v DESC",
            ['f' => $from, 't' => $to]
        );
        $investors = $db->fetchAll(
            "SELECT i.name, SUM(CASE WHEN iv.kind = 'investment' THEN iv.amount ELSE -iv.amount END) AS v
               FROM fin_investments iv JOIN fin_investors i ON i.id = iv.investor_id WHERE iv.status = 'confirmed' GROUP BY i.id, i.name HAVING v > 0 ORDER BY v DESC LIMIT 10"
        );
        $cats = $db->fetchAll(
            "SELECT c.name_en, c.name_bn, SUM(e.amount) AS v FROM account_entries e JOIN account_categories c ON c.id = e.category_id
              WHERE e.type = 'expense' AND e.deleted_at IS NULL AND e.status = 'approved' AND e.entry_date BETWEEN :f AND :t GROUP BY c.id, c.name_en, c.name_bn ORDER BY v DESC LIMIT 10",
            ['f' => $from, 't' => $to]
        );
        $dough = static fn(array $rows, callable $label) => [
            'type' => 'doughnut', 'money' => true, 'moneyDoughnut' => true, 'labels' => array_map($label, $rows),
            'datasets' => [['label' => __('amount'), 'data' => array_map(static fn($r) => round((float) $r['v'], 2), $rows)]],
        ];
        return [
            'investment' => ['type' => 'bar', 'money' => true, 'labels' => $labels, 'datasets' => [
                ['label' => __('fin_invested'), 'data' => $invested, 'kind' => 'bar'], ['label' => __('fin_withdrawn'), 'data' => $withdrawn, 'kind' => 'bar']]],
            'expense' => ['type' => 'bar', 'money' => true, 'labels' => $labels, 'datasets' => [['label' => __('fin_expenses'), 'data' => $expenses, 'kind' => 'bar']]],
            'income_expense' => ['type' => 'bar', 'money' => true, 'labels' => $labels, 'datasets' => [
                ['label' => __('fin_income'), 'data' => $income, 'kind' => 'bar'], ['label' => __('fin_expenses'), 'data' => $expenses, 'kind' => 'bar']]],
            'cod' => ['type' => 'bar', 'money' => true, 'labels' => $labels, 'datasets' => [
                ['label' => __('fin_cod_collected'), 'data' => $codCollected, 'kind' => 'bar'], ['label' => __('fcod_deposited'), 'data' => $codDeposited, 'kind' => 'bar']]],
            'methods'   => $dough($methods, static fn($r) => __('acc_pm_' . $r['method'])),
            'investors' => $dough($investors, static fn($r) => $r['name']),
            'categories' => $dough($cats, static fn($r) => tr($r['name_bn'], $r['name_en'])),
        ];
    }

    /* ======================================================================
     * Reports
     * ==================================================================== */

    public static function build(string $key, array $f): array
    {
        if (in_array($key, ['codcollections', 'codcouriers', 'finsummary'], true)) {
            CodCollection::sync();
        }
        $r = match ($key) {
            'finsummary'     => self::summary($f),
            'investors'      => self::investors($f),
            'investments'    => self::investments($f),
            'expenses'       => self::expenses($f),
            'expcategories'  => self::expenseCategories($f),
            'codcollections' => self::codCollections($f),
            'codcouriers'    => self::codCouriers($f),
            'cashflow'       => self::cashflow($f),
            'monthlypnl'     => self::monthlyPnl($f),
        };
        return $r + ['title' => __('rp_' . $key), 'subtitle' => self::subtitle($f), 'cards' => [], 'notes' => [], 'chart' => null];
    }

    private static function summary(array $f): array
    {
        $d = self::dashboard($f['from'], $f['to']);
        $c = $d['cards'];
        $pl = Finance::profitLoss($f['from'], $f['to']);
        $rows = [
            ['section' => __('fin_sec_capital'), 'line' => __('fin_total_invested'), 'amount' => $c['invested']],
            ['section' => __('fin_sec_capital'), 'line' => __('fin_total_withdrawn'), 'amount' => -$c['withdrawn']],
            ['section' => __('fin_sec_capital'), 'line' => __('fin_net_investment'), 'amount' => $c['investment']],
            ['section' => __('fin_sec_profit'), 'line' => __('fin_sales_revenue'), 'amount' => $c['revenue']],
            ['section' => __('fin_sec_profit'), 'line' => __('pl_total_income'), 'amount' => $pl['total_income']],
            ['section' => __('fin_sec_profit'), 'line' => __('pl_direct_costs'), 'amount' => -$pl['direct_costs']],
            ['section' => __('fin_sec_profit'), 'line' => __('fin_operating_expenses'), 'amount' => -$pl['total_expenses']],
            ['section' => __('fin_sec_profit'), 'line' => __('pl_net_profit'), 'amount' => $pl['net_profit']],
            ['section' => __('fin_sec_cash'), 'line' => __('fin_money_in'), 'amount' => $c['money_in']],
            ['section' => __('fin_sec_cash'), 'line' => __('fin_money_out'), 'amount' => -$c['money_out']],
            ['section' => __('fin_sec_cash'), 'line' => __('fin_cash_in_hand'), 'amount' => $c['cash']],
            ['section' => __('fin_sec_cash'), 'line' => __('fin_bank_balance'), 'amount' => $c['bank']],
            ['section' => __('fin_sec_cash'), 'line' => __('fin_mobile_balance'), 'amount' => $c['mobile']],
            ['section' => __('fin_sec_cod'), 'line' => __('fin_cod_collected'), 'amount' => $c['cod_received']],
            ['section' => __('fin_sec_cod'), 'line' => __('fin_cod_reconciled'), 'amount' => $c['cod_reconciled']],
            ['section' => __('fin_sec_cod'), 'line' => __('fin_cod_pending'), 'amount' => $c['cod_pending']],
        ];
        foreach ($d['payables'] as $k => $v) {
            $rows[] = ['section' => __('fin_payables'), 'line' => __($k), 'amount' => $v];
        }
        foreach ($d['receivables'] as $k => $v) {
            $rows[] = ['section' => __('fin_receivables'), 'line' => __($k), 'amount' => $v];
        }
        return [
            'cards'  => [
                [__('fin_net_investment'), $c['investment'], 'money'], [__('fin_sales_revenue'), $c['revenue'], 'money'],
                [__('fin_expenses'), $c['expenses'], 'money'], [__('pl_net_profit'), $pl['net_profit'], 'money'],
                [__('fin_cash_in_hand'), $c['cash'], 'money'], [__('fin_bank_balance'), $c['bank'], 'money'],
            ],
            'tables' => [['title' => __('rp_finsummary'), 'columns' => [['section', __('pl_section'), 'text'], ['line', __('description'), 'text'], ['amount', __('amount'), 'money']], 'rows' => $rows, 'totals' => null]],
            'notes'  => [__('fin_note_not_revenue'), __('fin_note_balances_now')],
        ];
    }

    private static function investors(array $f): array
    {
        $rows = self::db()->fetchAll(
            "SELECT i.name, i.phone,
                    COALESCE(SUM(CASE WHEN iv.status = 'confirmed' AND iv.kind = 'investment' THEN iv.amount END), 0) AS invested,
                    COALESCE(SUM(CASE WHEN iv.status = 'confirmed' AND iv.kind = 'withdrawal' THEN iv.amount END), 0) AS withdrawn,
                    COALESCE(SUM(CASE WHEN iv.status = 'confirmed' AND iv.kind = 'investment' AND iv.invest_date BETWEEN :f AND :t THEN iv.amount END), 0) AS invested_period,
                    COALESCE(SUM(CASE WHEN iv.status = 'confirmed' AND iv.kind = 'withdrawal' AND iv.invest_date BETWEEN :f2 AND :t2 THEN iv.amount END), 0) AS withdrawn_period,
                    COUNT(CASE WHEN iv.status = 'confirmed' THEN 1 END) AS records, MAX(CASE WHEN iv.status = 'confirmed' THEN iv.invest_date END) AS last_date
               FROM fin_investors i LEFT JOIN fin_investments iv ON iv.investor_id = i.id GROUP BY i.id, i.name, i.phone ORDER BY invested DESC, i.name",
            ['f' => $f['from'], 't' => $f['to'], 'f2' => $f['from'], 't2' => $f['to']]
        );
        $total = array_sum(array_map(static fn($r) => (float) $r['invested'] - (float) $r['withdrawn'], $rows));
        foreach ($rows as &$r) {
            $r['balance'] = round((float) $r['invested'] - (float) $r['withdrawn'], 2);
            $r['share'] = $total > 0 ? round($r['balance'] / $total * 100, 1) : null;
        }
        unset($r);
        $t = self::sum($rows, ['invested', 'withdrawn', 'balance', 'invested_period', 'withdrawn_period', 'records'], ['name' => __('total')]);
        return [
            'cards'  => [[__('fin_total_invested'), $t['invested'], 'money'], [__('fin_total_withdrawn'), $t['withdrawn'], 'money'], [__('fin_net_investment'), $t['balance'], 'money'], [__('fin_investors'), count($rows), 'int']],
            'chart'  => ['type' => 'doughnut', 'labels' => array_column($rows, 'name'), 'datasets' => [['label' => __('fin_balance'), 'data' => array_map(static fn($r) => max(0, $r['balance']), $rows)]]],
            'tables' => [['title' => __('rp_investors'), 'columns' => [
                ['name', __('name'), 'text'], ['phone', __('phone'), 'text'], ['invested', __('fin_total_invested'), 'money'], ['withdrawn', __('fin_total_withdrawn'), 'money'],
                ['balance', __('fin_balance'), 'money'], ['share', __('fin_share'), 'pct'], ['invested_period', __('fin_invested_in_range'), 'money'],
                ['withdrawn_period', __('fin_withdrawn_in_range'), 'money'], ['records', __('rp_count'), 'int'], ['last_date', __('fin_last_date'), 'date'],
            ], 'rows' => $rows, 'totals' => $t]],
            'notes'  => [__('fin_note_not_revenue')],
        ];
    }

    private static function investments(array $f): array
    {
        [$w, $p] = Investment::where(['from' => $f['from'], 'to' => $f['to'], 'investor' => $f['investor'], 'method' => $f['pay_method'], 'status' => 'confirmed']);
        $rows = self::db()->fetchAll(
            "SELECT iv.invest_date, iv.investment_no, i.name AS investor, iv.kind, iv.payment_method, a.name AS account, iv.reference, iv.purpose, u.name AS created_name,
                    CASE WHEN iv.kind = 'investment' THEN iv.amount END AS amount_in, CASE WHEN iv.kind = 'withdrawal' THEN iv.amount END AS amount_out
               FROM fin_investments iv JOIN fin_investors i ON i.id = iv.investor_id JOIN fin_accounts a ON a.id = iv.account_id LEFT JOIN users u ON u.id = iv.created_by
              WHERE {$w} ORDER BY iv.invest_date, iv.id",
            $p
        );
        $daily = [];
        foreach ($rows as &$r) {
            $r['kind_label'] = __('fin_kind_' . $r['kind']);
            $r['method'] = __('acc_pm_' . $r['payment_method']);
            $daily[$r['invest_date']] ??= ['date' => $r['invest_date'], 'amount_in' => 0.0, 'amount_out' => 0.0, 'count' => 0];
            $daily[$r['invest_date']]['amount_in'] += (float) $r['amount_in'];
            $daily[$r['invest_date']]['amount_out'] += (float) $r['amount_out'];
            $daily[$r['invest_date']]['count']++;
        }
        unset($r);
        $t = self::sum($rows, ['amount_in', 'amount_out'], ['invest_date' => null, 'investment_no' => __('total')]);
        $daily = array_values($daily);
        return [
            'cards'  => [[__('fin_invested'), $t['amount_in'], 'money'], [__('fin_withdrawn'), $t['amount_out'], 'money'], [__('fin_net'), $t['amount_in'] - $t['amount_out'], 'money'], [__('rp_count'), count($rows), 'int']],
            'chart'  => $daily ? ['type' => 'bar', 'labels' => array_map(static fn($d) => dt($d['date'], 'd M'), $daily), 'datasets' => [
                ['label' => __('fin_invested'), 'data' => array_column($daily, 'amount_in'), 'kind' => 'bar'], ['label' => __('fin_withdrawn'), 'data' => array_column($daily, 'amount_out'), 'kind' => 'bar']]] : null,
            'tables' => [
                ['title' => __('fin_by_date'), 'columns' => [['date', __('date'), 'date'], ['count', __('rp_count'), 'int'], ['amount_in', __('fin_invested'), 'money'], ['amount_out', __('fin_withdrawn'), 'money']],
                 'rows' => $daily, 'totals' => self::sum($daily, ['count', 'amount_in', 'amount_out'], ['date' => null])],
                ['title' => __('rp_investments'), 'columns' => [
                    ['invest_date', __('date'), 'date'], ['investment_no', __('fin_record_no'), 'text'], ['investor', __('fin_investor'), 'text'], ['kind_label', __('type'), 'text'],
                    ['method', __('rp_method'), 'text'], ['account', __('fin_account'), 'text'], ['reference', __('fin_txn_ref'), 'text'], ['purpose', __('fin_purpose'), 'text'],
                    ['created_name', __('fin_created_by'), 'text'], ['amount_in', __('fin_invested'), 'money'], ['amount_out', __('fin_withdrawn'), 'money'],
                ], 'rows' => $rows, 'totals' => $t],
            ],
            'notes'  => [__('fin_note_confirmed_only')],
        ];
    }

    private static function expenses(array $f): array
    {
        [$w, $p] = Expense::where(['from' => $f['from'], 'to' => $f['to'], 'category' => $f['exp_category'], 'method' => $f['pay_method'], 'status' => $f['exp_status'] ?: 'approved']);
        $rows = self::db()->fetchAll(
            "SELECT e.entry_date, e.entry_no, e.title, c.name_en, c.name_bn, e.paid_to, e.payment_method, a.name AS account, e.reference, e.status,
                    cu.name AS created_name, au.name AS approved_name, e.amount
               FROM account_entries e JOIN account_categories c ON c.id = e.category_id LEFT JOIN fin_accounts a ON a.id = e.account_id
               LEFT JOIN users cu ON cu.id = e.created_by LEFT JOIN users au ON au.id = e.approved_by
              WHERE {$w} ORDER BY e.entry_date, e.id",
            $p
        );
        foreach ($rows as &$r) {
            $r['category'] = tr($r['name_bn'], $r['name_en']);
            $r['method'] = __('acc_pm_' . $r['payment_method']);
            $r['status_label'] = __('fexp_' . $r['status']);
        }
        unset($r);
        $t = self::sum($rows, ['amount'], ['entry_date' => null, 'entry_no' => __('total')]);
        return [
            'cards'  => [[__('fin_expenses'), $t['amount'], 'money'], [__('rp_count'), count($rows), 'int']],
            'tables' => [['title' => __('rp_expenses'), 'columns' => [
                ['entry_date', __('date'), 'date'], ['entry_no', __('fin_record_no'), 'text'], ['title', __('fin_exp_title'), 'text'], ['category', __('category'), 'text'],
                ['paid_to', __('fin_paid_to'), 'text'], ['method', __('rp_method'), 'text'], ['account', __('fin_account'), 'text'], ['reference', __('fin_txn_ref'), 'text'],
                ['status_label', __('status'), 'text'], ['created_name', __('fin_created_by'), 'text'], ['approved_name', __('fin_approved_by'), 'text'], ['amount', __('amount'), 'money'],
            ], 'rows' => $rows, 'totals' => $t]],
            'notes'  => [__('fin_note_approved_default')],
        ];
    }

    private static function expenseCategories(array $f): array
    {
        $db = self::db();
        $p = ['f' => $f['from'], 't' => $f['to']];
        $rows = $db->fetchAll(
            "SELECT c.name_en, c.name_bn, c.in_pnl, COUNT(*) AS count, SUM(e.amount) AS amount
               FROM account_entries e JOIN account_categories c ON c.id = e.category_id
              WHERE e.type = 'expense' AND e.deleted_at IS NULL AND e.status = 'approved' AND e.entry_date BETWEEN :f AND :t
              GROUP BY c.id, c.name_en, c.name_bn, c.in_pnl ORDER BY amount DESC",
            $p
        );
        $total = array_sum(array_column($rows, 'amount'));
        foreach ($rows as &$r) {
            $r['category'] = tr($r['name_bn'], $r['name_en']);
            $r['share'] = $total > 0 ? round((float) $r['amount'] / $total * 100, 1) : null;
            $r['in_pl'] = (int) $r['in_pnl'] ? __('yes') : __('fin_not_in_pl');
        }
        unset($r);
        $monthly = $db->fetchAll(
            "SELECT DATE_FORMAT(e.entry_date, '%Y-%m') AS m, COUNT(*) AS count, SUM(e.amount) AS amount,
                    SUM(CASE WHEN c.in_pnl = 1 THEN e.amount ELSE 0 END) AS opex
               FROM account_entries e JOIN account_categories c ON c.id = e.category_id
              WHERE e.type = 'expense' AND e.deleted_at IS NULL AND e.status = 'approved' AND e.entry_date BETWEEN :f AND :t GROUP BY m ORDER BY m",
            $p
        );
        foreach ($monthly as &$m) {
            $m['month'] = dt($m['m'] . '-01', 'M Y');
        }
        unset($m);
        $yearly = $db->fetchAll(
            "SELECT YEAR(e.entry_date) AS year, COUNT(*) AS count, SUM(e.amount) AS amount FROM account_entries e
              WHERE e.type = 'expense' AND e.deleted_at IS NULL AND e.status = 'approved' AND e.entry_date BETWEEN :f AND :t GROUP BY year ORDER BY year",
            $p
        );
        return [
            'cards'  => [[__('fin_expenses'), $total, 'money'], [__('fin_operating_expenses'), array_sum(array_column($monthly, 'opex')), 'money']],
            'chart'  => ['type' => 'doughnut', 'labels' => array_column($rows, 'category'), 'datasets' => [['label' => __('amount'), 'data' => array_map('floatval', array_column($rows, 'amount'))]]],
            'tables' => [
                ['title' => __('rp_by_category'), 'columns' => [['category', __('category'), 'text'], ['count', __('rp_count'), 'int'], ['amount', __('amount'), 'money'], ['share', __('fin_share'), 'pct'], ['in_pl', __('fin_in_pl'), 'text']],
                 'rows' => $rows, 'totals' => self::sum($rows, ['count', 'amount'], ['category' => __('total')])],
                ['title' => __('fin_monthly'), 'columns' => [['month', __('fin_month'), 'text'], ['count', __('rp_count'), 'int'], ['amount', __('fin_expenses'), 'money'], ['opex', __('fin_operating_expenses'), 'money']],
                 'rows' => $monthly, 'totals' => self::sum($monthly, ['count', 'amount', 'opex'], ['month' => __('total')])],
                ['title' => __('fin_yearly'), 'columns' => [['year', __('fin_year'), 'text'], ['count', __('rp_count'), 'int'], ['amount', __('fin_expenses'), 'money']], 'rows' => $yearly, 'totals' => null],
            ],
            'notes'  => [__('fin_note_product_purchase')],
        ];
    }

    private static function codCollections(array $f): array
    {
        [$w, $p] = CodCollection::where(['from' => $f['from'], 'to' => $f['to'], 'courier' => $f['courier'], 'status' => $f['cod_status']]);
        $rows = self::db()->fetchAll(
            "SELECT o.order_no, o.shipping_name AS customer, o.shipping_phone AS phone, COALESCE(c.name, '') AS courier, f.delivery_person, f.holder_name, f.status,
                    f.cod_amount, f.collected_amount, f.courier_fee, f.handover_amount, f.collected_at, f.submitted_at, f.payment_method, f.reference
               FROM fin_cod_collections f JOIN orders o ON o.id = f.order_id LEFT JOIN couriers c ON c.id = f.courier_id
              WHERE {$w} ORDER BY COALESCE(f.collected_at, f.created_at), f.id",
            $p
        );
        $daily = [];
        foreach ($rows as &$r) {
            $r['status_label'] = __('fcod_' . $r['status']);
            $r['method'] = $r['payment_method'] ? __('acc_pm_' . $r['payment_method']) : '';
            if ($r['collected_at']) {
                $d = substr($r['collected_at'], 0, 10);
                $daily[$d] ??= ['date' => $d, 'count' => 0, 'collected' => 0.0];
                $daily[$d]['count']++;
                $daily[$d]['collected'] += (float) $r['collected_amount'];
            }
        }
        unset($r);
        ksort($daily);
        $daily = array_values($daily);
        $t = self::sum($rows, ['cod_amount', 'collected_amount', 'courier_fee', 'handover_amount'], ['order_no' => __('total')]);
        return [
            'cards'  => [[__('fin_cod_amount'), $t['cod_amount'], 'money'], [__('fin_cod_collected'), $t['collected_amount'], 'money'], [__('rp_courier_fees'), $t['courier_fee'], 'money'], [__('fin_handover'), $t['handover_amount'], 'money']],
            'chart'  => $daily ? ['type' => 'bar', 'labels' => array_map(static fn($d) => dt($d['date'], 'd M'), $daily), 'datasets' => [['label' => __('fin_cod_collected'), 'data' => array_column($daily, 'collected'), 'kind' => 'bar']]] : null,
            'tables' => [
                ['title' => __('fin_daily'), 'columns' => [['date', __('date'), 'date'], ['count', __('rp_count'), 'int'], ['collected', __('fin_cod_collected'), 'money']], 'rows' => $daily, 'totals' => self::sum($daily, ['count', 'collected'], ['date' => null])],
                ['title' => __('rp_codcollections'), 'columns' => [
                    ['order_no', __('order'), 'text'], ['customer', __('customer'), 'text'], ['phone', __('phone'), 'text'], ['courier', __('courier'), 'text'],
                    ['delivery_person', __('fin_delivery_person'), 'text'], ['holder_name', __('fin_holder'), 'text'], ['status_label', __('status'), 'text'],
                    ['collected_at', __('fin_collected_on'), 'date'], ['submitted_at', __('fin_received_on'), 'date'], ['method', __('rp_method'), 'text'], ['reference', __('fin_txn_ref'), 'text'],
                    ['cod_amount', __('fin_cod_amount'), 'money'], ['collected_amount', __('fin_cod_collected'), 'money'], ['courier_fee', __('rp_courier_fees'), 'money'], ['handover_amount', __('fin_handover'), 'money'],
                ], 'rows' => $rows, 'totals' => $t],
            ],
            'notes'  => [__('fin_note_cod')],
        ];
    }

    private static function codCouriers(array $f): array
    {
        $rows = self::db()->fetchAll(
            "SELECT COALESCE(c.name, :own) AS courier, COUNT(*) AS parcels, SUM(f.cod_amount) AS cod_amount,
                    SUM(CASE WHEN f.status = 'pending' THEN f.cod_amount ELSE 0 END) AS pending,
                    SUM(CASE WHEN f.status = 'collected' THEN f.collected_amount ELSE 0 END) AS with_courier,
                    SUM(CASE WHEN f.status = 'submitted' THEN f.handover_amount ELSE 0 END) AS submitted,
                    SUM(CASE WHEN f.status = 'deposited' THEN f.handover_amount ELSE 0 END) AS deposited,
                    SUM(CASE WHEN f.status = 'reconciled' THEN f.handover_amount ELSE 0 END) AS reconciled,
                    SUM(f.courier_fee) AS courier_fee
               FROM fin_cod_collections f LEFT JOIN couriers c ON c.id = f.courier_id
              WHERE f.status <> 'cancelled' AND COALESCE(f.collected_at, f.created_at) BETWEEN :f AND :t
              GROUP BY courier ORDER BY cod_amount DESC",
            ['own' => __('own_delivery'), 'f' => $f['from'] . ' 00:00:00', 't' => $f['to'] . ' 23:59:59']
        );
        $t = self::sum($rows, ['parcels', 'cod_amount', 'pending', 'with_courier', 'submitted', 'deposited', 'reconciled', 'courier_fee'], ['courier' => __('total')]);
        return [
            'cards'  => [[__('fin_cod_amount'), $t['cod_amount'], 'money'], [__('fin_with_courier'), $t['with_courier'], 'money'], [__('fcod_deposited'), $t['deposited'] + $t['reconciled'], 'money'], [__('rp_courier_fees'), $t['courier_fee'], 'money']],
            'chart'  => $rows ? ['type' => 'bar', 'labels' => array_column($rows, 'courier'), 'datasets' => [
                ['label' => __('fin_with_courier'), 'data' => array_map('floatval', array_column($rows, 'with_courier')), 'kind' => 'bar'],
                ['label' => __('fcod_deposited'), 'data' => array_map(static fn($r) => (float) $r['deposited'] + (float) $r['reconciled'], $rows), 'kind' => 'bar']]] : null,
            'tables' => [['title' => __('rp_codcouriers'), 'columns' => [
                ['courier', __('courier'), 'text'], ['parcels', __('rp_shipments'), 'int'], ['cod_amount', __('fin_cod_amount'), 'money'], ['pending', __('fcod_pending'), 'money'],
                ['with_courier', __('fin_with_courier'), 'money'], ['submitted', __('fcod_submitted'), 'money'], ['deposited', __('fcod_deposited'), 'money'],
                ['reconciled', __('fcod_reconciled'), 'money'], ['courier_fee', __('rp_courier_fees'), 'money'],
            ], 'rows' => $rows, 'totals' => $t]],
            'notes'  => [__('fin_note_cod')],
        ];
    }

    private static function cashflow(array $f): array
    {
        $db = self::db();
        $accounts = FinLedger::accounts();
        if ($f['account']) {
            $accounts = array_values(array_filter($accounts, static fn($a) => (int) $a['id'] === (int) $f['account']));
        }
        $before = date('Y-m-d', strtotime($f['from'] . ' -1 day'));
        $byAccount = [];
        foreach ($accounts as $a) {
            $id = (int) $a['id'];
            $m = $db->fetch(
                'SELECT COALESCE(SUM(CASE WHEN to_account_id = :a THEN amount END), 0) AS money_in, COALESCE(SUM(CASE WHEN from_account_id = :a2 THEN amount END), 0) AS money_out
                   FROM fin_transactions WHERE (to_account_id = :a3 OR from_account_id = :a4) AND txn_date BETWEEN :f AND :t',
                ['a' => $id, 'a2' => $id, 'a3' => $id, 'a4' => $id, 'f' => $f['from'], 't' => $f['to']]
            );
            $opening = FinLedger::balanceAt($id, $before);
            $openedInRange = $a['opening_date'] >= $f['from'] && $a['opening_date'] <= $f['to'] ? (float) $a['opening_balance'] : 0.0;
            $byAccount[] = [
                'account' => $a['name'], 'type' => __('fin_acct_' . $a['type']), 'opening' => $opening + $openedInRange,
                'money_in' => (float) $m['money_in'], 'money_out' => (float) $m['money_out'], 'closing' => FinLedger::balanceAt($id, $f['to']),
            ];
        }
        $p = ['f' => $f['from'], 't' => $f['to']];
        $w = '';
        if ($f['account']) {
            $w = ' AND (t.from_account_id = :a OR t.to_account_id = :a2)';
            $p += ['a' => (int) $f['account'], 'a2' => (int) $f['account']];
        }
        $byType = $db->fetchAll(
            "SELECT t.type, COUNT(*) AS count,
                    SUM(CASE WHEN t.from_account_id IS NULL THEN t.amount ELSE 0 END) AS money_in,
                    SUM(CASE WHEN t.to_account_id IS NULL THEN t.amount ELSE 0 END) AS money_out,
                    SUM(CASE WHEN t.from_account_id IS NOT NULL AND t.to_account_id IS NOT NULL THEN t.amount ELSE 0 END) AS moved
               FROM fin_transactions t WHERE t.txn_date BETWEEN :f AND :t {$w} GROUP BY t.type ORDER BY FIELD(t.type, 'investment','cod_deposit','receipt','expense','withdrawal','payment','transfer','reversal')",
            $p
        );
        foreach ($byType as &$r) {
            $r['type_label'] = __('fin_tt_' . $r['type']);
        }
        unset($r);
        $txns = $db->fetchAll(
            "SELECT t.txn_date, t.txn_no, t.type, t.method, fa.name AS from_name, ta.name AS to_name, t.reference, t.notes, t.status, u.name AS by_name,
                    CASE WHEN t.from_account_id IS NULL THEN t.amount END AS money_in, CASE WHEN t.to_account_id IS NULL THEN t.amount END AS money_out,
                    CASE WHEN t.from_account_id IS NOT NULL AND t.to_account_id IS NOT NULL THEN t.amount END AS moved
               FROM fin_transactions t LEFT JOIN fin_accounts fa ON fa.id = t.from_account_id LEFT JOIN fin_accounts ta ON ta.id = t.to_account_id
               LEFT JOIN users u ON u.id = t.created_by
              WHERE t.txn_date BETWEEN :f AND :t {$w} ORDER BY t.txn_date, t.id",
            $p
        );
        foreach ($txns as &$r) {
            $r['type_label'] = __('fin_tt_' . $r['type']);
            $r['method'] = __('acc_pm_' . $r['method']);
            $r['status_label'] = __('fin_ts_' . $r['status']);
        }
        unset($r);
        $ta = self::sum($byAccount, ['opening', 'money_in', 'money_out', 'closing'], ['account' => __('total')]);
        return [
            'cards'  => [[__('fin_opening'), $ta['opening'], 'money'], [__('fin_money_in'), $ta['money_in'], 'money'], [__('fin_money_out'), $ta['money_out'], 'money'], [__('fin_closing'), $ta['closing'], 'money']],
            'tables' => [
                ['title' => __('fin_by_account'), 'columns' => [['account', __('fin_account'), 'text'], ['type', __('type'), 'text'], ['opening', __('fin_opening'), 'money'], ['money_in', __('fin_money_in'), 'money'], ['money_out', __('fin_money_out'), 'money'], ['closing', __('fin_closing'), 'money']],
                 'rows' => $byAccount, 'totals' => $ta],
                ['title' => __('fin_by_type'), 'columns' => [['type_label', __('type'), 'text'], ['count', __('rp_count'), 'int'], ['money_in', __('fin_money_in'), 'money'], ['money_out', __('fin_money_out'), 'money'], ['moved', __('fin_moved'), 'money']],
                 'rows' => $byType, 'totals' => null],
                ['title' => __('fin_transactions'), 'columns' => [
                    ['txn_date', __('date'), 'date'], ['txn_no', __('fin_txn_no'), 'text'], ['type_label', __('type'), 'text'], ['method', __('rp_method'), 'text'],
                    ['from_name', __('fin_from_account'), 'text'], ['to_name', __('fin_to_account'), 'text'], ['reference', __('fin_txn_ref'), 'text'], ['notes', __('notes'), 'text'],
                    ['status_label', __('status'), 'text'], ['by_name', __('fin_created_by'), 'text'], ['money_in', __('fin_money_in'), 'money'], ['money_out', __('fin_money_out'), 'money'], ['moved', __('fin_moved'), 'money'],
                ], 'rows' => $txns, 'totals' => self::sum($txns, ['money_in', 'money_out', 'moved'], ['txn_date' => null, 'txn_no' => __('total')])],
            ],
            'notes'  => [__('fin_note_cashflow')],
        ];
    }

    private static function monthlyPnl(array $f): array
    {
        $rows = [];
        foreach (self::months($f['from'], $f['to']) as $m) {
            $mf = max($m . '-01', $f['from']);
            $mt = min(date('Y-m-t', strtotime($m . '-01')), $f['to']);
            $pl = Finance::profitLoss($mf, $mt);
            $rows[] = [
                'month' => dt($m . '-01', 'M Y'), 'revenue' => round(array_sum(array_column($pl['income'], 1)), 2),
                'other_income' => round(array_sum(array_column($pl['other_income'], 1)), 2), 'cogs' => (float) $pl['costs'][0][1],
                'direct_other' => round($pl['direct_costs'] - (float) $pl['costs'][0][1], 2), 'gross' => $pl['gross_profit'],
                'opex' => $pl['total_expenses'], 'net' => $pl['net_profit'], 'margin' => $pl['margin'],
            ];
        }
        $t = self::sum($rows, ['revenue', 'other_income', 'cogs', 'direct_other', 'gross', 'opex', 'net'], ['month' => __('total')]);
        $inc = $t['revenue'] + $t['other_income'];
        $t['margin'] = $inc > 0 ? round($t['net'] / $inc * 100, 1) : null;
        return [
            'cards'  => [[__('fin_sales_revenue'), $t['revenue'], 'money'], [__('pl_cogs'), $t['cogs'], 'money'], [__('fin_operating_expenses'), $t['opex'], 'money'], [__('pl_net_profit'), $t['net'], 'money']],
            'chart'  => ['type' => 'bar', 'labels' => array_column($rows, 'month'), 'datasets' => [
                ['label' => __('fin_sales_revenue'), 'data' => array_column($rows, 'revenue'), 'kind' => 'bar'], ['label' => __('pl_net_profit'), 'data' => array_column($rows, 'net'), 'kind' => 'bar']]],
            'tables' => [['title' => __('rp_monthlypnl'), 'columns' => [
                ['month', __('fin_month'), 'text'], ['revenue', __('fin_sales_revenue'), 'money'], ['other_income', __('fin_other_income'), 'money'], ['cogs', __('pl_cogs'), 'money'],
                ['direct_other', __('fin_other_direct'), 'money'], ['gross', __('pl_gross_profit'), 'money'], ['opex', __('fin_operating_expenses'), 'money'],
                ['net', __('pl_net_profit'), 'money'], ['margin', __('fin_margin'), 'pct'],
            ], 'rows' => $rows, 'totals' => $t]],
            'notes'  => [__('fin_note_pnl'), __('pl_note')],
        ];
    }
}
