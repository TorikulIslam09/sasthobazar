<?php
/** Expense CSV import. Vars: $result, $o (dry_run, approve), $categories, $accounts */
$cols = [
    'entry_date'     => [true, '2027-01-31 / 31/01/2027'],
    'category'       => [true, __('exi_col_category')],
    'title'          => [true, __('exi_col_title')],
    'amount'         => [true, '15000'],
    'payment_method' => [true, implode(' / ', FinLedger::METHODS)],
    'account'        => [true, __('exi_col_account')],
    'paid_to'        => [false, ''],
    'reference'      => [false, __('exi_col_reference')],
    'description'    => [false, ''],
    'notes'          => [false, ''],
];
?>
<h1 class="h4 mb-3">
    <a href="<?= e(url('admin/finance/expenses')) ?>" class="text-decoration-none text-muted"><i class="bi bi-arrow-left"></i></a>
    <i class="bi bi-upload"></i> <?= e($title) ?>
</h1>

<?php if ($result): ?>
    <?php if (!empty($result['fatal'])): ?>
        <div class="alert alert-danger"><i class="bi bi-x-octagon"></i> <?= e($result['fatal']) ?></div>
    <?php elseif (!empty($result['errors'])): ?>
        <div class="alert alert-danger">
            <i class="bi bi-x-octagon"></i> <strong><?= e(__('import_failed_rows', ['n' => num($result['errors_total']), 'total' => num($result['total'])])) ?></strong>
            <div class="small"><?= e(__('import_nothing_saved')) ?></div>
        </div>
        <div class="card border-0 shadow-sm mb-3"><div class="table-responsive">
            <table class="table table-sm small mb-0">
                <thead class="table-light"><tr><th><?= e(__('line')) ?></th><th><?= e(__('column')) ?></th><th><?= e(__('problem')) ?></th></tr></thead>
                <tbody>
                <?php foreach ($result['errors'] as $er): ?>
                    <tr><td><?= e(num($er['line'])) ?></td><td class="font-monospace"><?= e($er['field']) ?></td><td><?= e($er['message']) ?></td></tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div></div>
    <?php elseif ($result['dry_run']): ?>
        <div class="alert alert-info">
            <i class="bi bi-clipboard-check"></i> <strong><?= e(__('import_dry_ok')) ?></strong>
            <div class="small"><?= e(__('exi_would', ['n' => num($result['created']), 'amount' => money($result['amount'])])) ?><?= $result['skipped'] ? ' ' . e(__('exi_skipped', ['n' => num($result['skipped'])])) : '' ?></div>
        </div>
    <?php else: ?>
        <div class="alert alert-success">
            <i class="bi bi-check-circle"></i> <strong><?= e(__('exi_done', ['n' => num($result['created']), 'amount' => money($result['amount'])])) ?></strong>
            <?php if ($result['skipped']): ?><div class="small"><?= e(__('exi_skipped', ['n' => num($result['skipped'])])) ?></div><?php endif; ?>
            <div class="mt-1"><a href="<?= e(url('admin/finance/expenses?from=2000-01-01')) ?>"><?= e(__('fin_expenses')) ?> →</a></div>
        </div>
    <?php endif; ?>
<?php endif; ?>

<div class="row g-3">
    <div class="col-lg-6">
        <form method="post" action="<?= e(url('admin/finance/expenses/import')) ?>" enctype="multipart/form-data" class="card border-0 shadow-sm" novalidate>
            <?= csrf_field() ?>
            <div class="card-body">
                <label class="form-label fw-semibold" for="exiFile"><?= e(__('csv_file')) ?></label>
                <input class="form-control mb-3" type="file" id="exiFile" name="file" accept=".csv,text/csv" required>
                <div class="form-check mb-2">
                    <input class="form-check-input" type="checkbox" name="dry_run" value="1" id="exiDry" <?= !empty($o['dry_run']) ? 'checked' : '' ?>>
                    <label class="form-check-label" for="exiDry"><?= e(__('import_dry_run')) ?></label>
                </div>
                <?php if (can('expenses.approve')): ?>
                    <div class="form-check mb-2">
                        <input class="form-check-input" type="checkbox" name="approve" value="1" id="exiApprove" <?= !empty($o['approve']) ? 'checked' : '' ?>>
                        <label class="form-check-label" for="exiApprove"><?= e(__('exi_approve')) ?></label>
                        <div class="form-text"><?= e(__('exi_approve_help')) ?></div>
                    </div>
                <?php else: ?>
                    <p class="small text-muted"><?= e(__('exi_pending_note')) ?></p>
                <?php endif; ?>
            </div>
            <div class="card-footer bg-white d-flex flex-wrap gap-2">
                <button class="btn btn-brand"><i class="bi bi-upload"></i> <?= e(__('import_start')) ?></button>
                <a class="btn btn-outline-secondary" href="<?= e(url('admin/finance/expenses/import-template')) ?>" data-no-modal><i class="bi bi-file-earmark-arrow-down"></i> <?= e(__('download_template')) ?></a>
            </div>
        </form>
    </div>
    <div class="col-lg-6">
        <div class="card border-0 shadow-sm small">
            <div class="card-header bg-white fw-semibold"><?= e(__('exi_how')) ?></div>
            <div class="card-body">
                <ul class="mb-3 ps-3">
                    <li><?= e(__('exi_step_same')) ?></li>
                    <li><?= e(__('exi_step_all')) ?></li>
                    <li><?= e(__('exi_step_skip')) ?></li>
                </ul>
                <div class="table-responsive">
                    <table class="table table-sm mb-3">
                        <thead class="table-light"><tr><th><?= e(__('column')) ?></th><th><?= e(__('dx_accepts')) ?></th></tr></thead>
                        <tbody>
                        <?php foreach ($cols as $c => [$req, $hint]): ?>
                            <tr><td class="font-monospace"><?= e($c) ?><?= $req ? ' <span class="text-danger">*</span>' : '' ?></td><td class="text-muted"><?= e($hint) ?></td></tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <div class="mb-1 fw-semibold"><?= e(__('exi_categories')) ?></div>
                <div class="mb-2 text-muted"><?= e(implode(' · ', array_map(static fn($c) => $c['name_en'], $categories))) ?></div>
                <div class="mb-1 fw-semibold"><?= e(__('exi_accounts')) ?></div>
                <div class="text-muted"><?= e(implode(' · ', array_map(static fn($a) => $a['name'], $accounts))) ?></div>
            </div>
        </div>
    </div>
</div>
