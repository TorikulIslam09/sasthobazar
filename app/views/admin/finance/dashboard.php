<?php
/** Business finance dashboard. Vars: $f, $d (FinanceReports::dashboard), $accounts, $recent */
$c = $d['cards'];
$card = static function (string $label, float $value, string $icon, string $tone, ?string $sub = null, ?string $link = null): string {
    $neg = $value < 0 ? ' text-danger' : '';
    $inner = '<div class="d-flex justify-content-between align-items-start"><div class="small text-muted">' . e($label) . '</div>'
        . '<span class="fin-ico text-' . $tone . ' bg-' . $tone . '-subtle"><i class="bi ' . $icon . '"></i></span></div>'
        . '<div class="fs-5 fw-semibold' . $neg . '">' . e(money($value)) . '</div>'
        . ($sub !== null ? '<div class="small text-muted">' . $sub . '</div>' : '');
    return '<div class="col-6 col-md-4 col-xl-3"><div class="card stat-card border-0 shadow-sm h-100">'
        . ($link ? '<a class="card-body text-reset text-decoration-none" href="' . e(url($link)) . '">' . $inner . '</a>' : '<div class="card-body">' . $inner . '</div>')
        . '</div></div>';
};
$chart = static fn(array $cfg, string $label) => '<canvas data-chart="' . e(json_encode($cfg, JSON_UNESCAPED_UNICODE)) . '" role="img" aria-label="' . e($label) . '"></canvas>';
$empty = static fn(array $cfg) => !array_filter(array_merge(...array_map(static fn($ds) => array_map('floatval', $ds['data']), $cfg['datasets'] ?: [['data' => []]])));
?>
<style>.fin-ico{width:30px;height:30px;border-radius:8px;display:inline-flex;align-items:center;justify-content:center}</style>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
        <h1 class="h4 mb-0"><i class="bi bi-bank"></i> <?= e(__('fin_dashboard')) ?></h1>
        <div class="small text-muted"><?= e(__('rp_range', ['from' => dt($f['from'], 'd M Y'), 'to' => dt($f['to'], 'd M Y')])) ?> · <?= e(__('fin_dash_help')) ?></div>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <?php if (can('investments.create')): ?><a class="btn btn-brand btn-sm" href="<?= e(url('admin/finance/investments/create')) ?>"><i class="bi bi-plus-circle"></i> <?= e(__('fin_add_investment')) ?></a><?php endif; ?>
        <?php if (can('expenses.create')): ?><a class="btn btn-outline-danger btn-sm" href="<?= e(url('admin/finance/expenses/create')) ?>"><i class="bi bi-dash-circle"></i> <?= e(__('fin_add_expense')) ?></a><?php endif; ?>
        <?php if (can('fin_reports.view')): ?><a class="btn btn-outline-secondary btn-sm" href="<?= e(url('admin/finance/reports/finsummary?from=' . $f['from'] . '&to=' . $f['to'])) ?>"><i class="bi bi-file-earmark-bar-graph"></i> <?= e(__('rp_finsummary')) ?></a><?php endif; ?>
        <?php if (can('fin_reports.view')): ?><a class="btn btn-outline-primary btn-sm" href="<?= e(url('admin/finance/reports/monthlypnl?from=' . date('Y') . '-01-01&to=' . date('Y-m-d'))) ?>"><i class="bi bi-calendar3"></i> <?= e(__('rp_monthlypnl')) ?> (<?= e(num(date('Y'))) ?>)</a><?php endif; ?>
    </div>
</div>
<?= View::partial('admin/finance/_nav', ['active' => 'dashboard']) ?>
<?= View::partial('admin/finance/_range', ['f' => $f, 'base' => 'admin/finance']) ?>

<h2 class="h6 text-muted text-uppercase small fw-semibold mb-2"><?= e(__('fin_sec_capital')) ?> &amp; <?= e(__('fin_sec_profit')) ?></h2>
<div class="row g-3 mb-3">
    <?= $card(__('fin_total_investment'), $c['investment'], 'bi-piggy-bank', 'primary', e(__('fin_in_range')) . ': ' . e(money($c['invested_period'])) . ' · ' . e(__('fin_withdrawn')) . ': ' . e(money($c['withdrawn'])), can('investments.view') ? 'admin/finance/investments' : null) ?>
    <?= $card(__('fin_sales_revenue'), $c['revenue'], 'bi-graph-up-arrow', 'success', e(__('fin_revenue_help'))) ?>
    <?= $card(__('fin_total_expenses'), $c['expenses'], 'bi-wallet2', 'danger', e(__('fin_operating_expenses')) . ': ' . e(money($c['opex'])), can('expenses.view') ? 'admin/finance/expenses?from=' . $f['from'] . '&to=' . $f['to'] : null) ?>
    <?= $card(__('pl_net_profit'), $c['net_profit'], 'bi-calculator', $c['net_profit'] < 0 ? 'danger' : 'success', e(__('fin_profit_formula')), can('accounting.view') ? 'admin/accounting/pnl?from=' . $f['from'] . '&to=' . $f['to'] : null) ?>
</div>

<h2 class="h6 text-muted text-uppercase small fw-semibold mb-2"><?= e(__('fin_sec_cash')) ?></h2>
<div class="row g-3 mb-3">
    <?= $card(__('fin_cash_in_hand'), $c['cash'], 'bi-cash-coin', 'success', e(__('fin_now')), can('fin_accounts.view') ? 'admin/finance/accounts' : null) ?>
    <?= $card(__('fin_bank_balance'), $c['bank'], 'bi-bank2', 'primary', e(__('fin_mobile_balance')) . ': ' . e(money($c['mobile'])), can('fin_accounts.view') ? 'admin/finance/accounts' : null) ?>
    <?= $card(__('fin_money_in'), $c['money_in'], 'bi-box-arrow-in-down', 'success', e(__('fin_money_in_help'))) ?>
    <?= $card(__('fin_money_out'), $c['money_out'], 'bi-box-arrow-up', 'danger', e(__('fin_money_out_help'))) ?>
</div>

<h2 class="h6 text-muted text-uppercase small fw-semibold mb-2"><?= e(__('fin_sec_cod')) ?> &amp; <?= e(__('fin_sec_open')) ?></h2>
<div class="row g-3 mb-3">
    <?= $card(__('fin_cod_collected'), $c['cod_received'], 'bi-cash-stack', 'success', e(__('fin_cod_reconciled')) . ': ' . e(money($c['cod_reconciled'])), can('cod_collections.view') ? 'admin/finance/cod' : null) ?>
    <?= $card(__('fin_cod_pending'), $c['cod_pending'], 'bi-hourglass-split', 'warning', e(__('fin_cod_pending_help')), can('cod_collections.view') ? 'admin/finance/cod' : null) ?>
    <?= $card(__('fin_payables'), $c['payables'], 'bi-arrow-up-right-circle', 'danger', implode(' · ', array_map(static fn($k, $v) => e(__($k)) . ': ' . e(money($v)), array_keys($d['payables']), $d['payables']))) ?>
    <?= $card(__('fin_receivables'), $c['receivables'], 'bi-arrow-down-left-circle', 'info', implode(' · ', array_map(static fn($k, $v) => e(__($k)) . ': ' . e(money($v)), array_keys($d['receivables']), $d['receivables']))) ?>
</div>

<div class="row g-3 mb-3">
    <?php foreach ([
        ['income_expense', 'fin_ch_income_expense', 'col-lg-8'], ['methods', 'fin_ch_methods', 'col-lg-4'],
        ['investment', 'fin_ch_investment', 'col-lg-6'], ['expense', 'fin_ch_expense', 'col-lg-6'],
        ['cod', 'fin_ch_cod', 'col-lg-6'], ['categories', 'fin_ch_categories', 'col-lg-6'],
        ['investors', 'fin_ch_investors', 'col-lg-6'],
    ] as [$k, $label, $col]): $cfg = $d['charts'][$k]; ?>
        <div class="col-12 <?= $col ?>">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-header bg-white fw-semibold small"><?= e(__($label)) ?></div>
                <div class="card-body">
                    <?php if ($empty($cfg)): ?>
                        <div class="text-center text-muted small py-5"><i class="bi bi-bar-chart fs-3 d-block mb-1"></i><?= e(__('fin_no_data')) ?></div>
                    <?php else: ?>
                        <div style="height: 240px"><?= $chart($cfg, __($label)) ?></div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    <?php endforeach; ?>

    <?php if ($accounts): ?>
        <div class="col-12 col-lg-6">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-header bg-white d-flex justify-content-between align-items-center small">
                    <span class="fw-semibold"><?= e(__('fin_account_balances')) ?></span>
                    <a href="<?= e(url('admin/finance/accounts')) ?>"><?= e(__('view_all')) ?></a>
                </div>
                <ul class="list-group list-group-flush small">
                    <?php foreach ($accounts as $a): ?>
                        <li class="list-group-item d-flex justify-content-between align-items-center">
                            <a class="text-decoration-none" href="<?= e(url('admin/finance/accounts/' . (int) $a['id'])) ?>"><i class="bi <?= $a['type'] === 'cash' ? 'bi-cash-coin' : ($a['type'] === 'bank' ? 'bi-bank2' : 'bi-phone') ?>"></i> <?= e($a['name']) ?></a>
                            <strong class="<?= (float) $a['balance'] < 0 ? 'text-danger' : '' ?>"><?= e(money($a['balance'])) ?></strong>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>
        </div>
    <?php endif; ?>
</div>

<?php if ($recent): ?>
    <div class="card border-0 shadow-sm mb-3">
        <div class="card-header bg-white d-flex justify-content-between align-items-center small">
            <span class="fw-semibold"><?= e(__('fin_recent_txns')) ?></span>
            <a href="<?= e(url('admin/finance/transactions')) ?>"><?= e(__('view_all')) ?></a>
        </div>
        <?= View::partial('admin/finance/_txn_table', ['rows' => $recent, 'actions' => false]) ?>
    </div>
<?php endif; ?>
<p class="small text-muted"><i class="bi bi-info-circle"></i> <?= e(__('fin_note_not_revenue')) ?></p>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
<script src="<?= e(asset('assets/js/charts.js')) ?>" defer></script>
