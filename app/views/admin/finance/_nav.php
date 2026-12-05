<?php
/** Business finance tabs (only the ones the user may open). Vars: $active */
$tabs = [
    'dashboard'    => ['admin/finance', 'bi-bank', __('fin_dashboard'), 'finance.view'],
    'investors'    => ['admin/finance/investors', 'bi-person-vcard', __('fin_investors'), 'investors.view'],
    'investments'  => ['admin/finance/investments', 'bi-piggy-bank', __('fin_investments'), 'investments.view'],
    'expenses'     => ['admin/finance/expenses', 'bi-wallet2', __('fin_expenses'), 'expenses.view'],
    'cod'          => ['admin/finance/cod', 'bi-cash-stack', __('fin_cod_title'), 'cod_collections.view'],
    'accounts'     => ['admin/finance/accounts', 'bi-safe', __('fin_cash_bank'), 'fin_accounts.view'],
    'transactions' => ['admin/finance/transactions', 'bi-list-columns-reverse', __('fin_transactions'), 'fin_accounts.view'],
    'reports'      => ['admin/finance/reports', 'bi-file-earmark-bar-graph', __('fin_reports'), 'fin_reports.view'],
    'calculator'   => ['admin/finance/calculator', 'bi-calculator', __('fin_calculator'), 'fin_calculator.view'],
];
?>
<ul class="nav nav-pills small mb-3 d-print-none flex-nowrap overflow-auto">
    <?php foreach ($tabs as $k => [$path, $icon, $label, $perm]): if (!can($perm)) { continue; } ?>
        <li class="nav-item"><a class="nav-link text-nowrap<?= $k === $active ? ' active' : '' ?>" href="<?= e(url($path)) ?>"><i class="bi <?= e($icon) ?>"></i> <?= e($label) ?></a></li>
    <?php endforeach; ?>
</ul>
