<?php
/** Import customers exported from another copy of this shop. Vars: $result (null | CustomerTransfer::import() result | ['fatal' => msg]) */
?>
<h1 class="h4 mb-3">
    <a href="<?= e(url('admin/customers')) ?>" class="text-decoration-none text-muted"><i class="bi bi-arrow-left"></i></a>
    <?= e(__('xfer_cust_import')) ?>
</h1>

<?php if ($result): ?>
    <?php if (!empty($result['fatal'])): ?>
        <div class="alert alert-danger"><i class="bi bi-x-octagon"></i> <?= e($result['fatal']) ?></div>
    <?php elseif (!empty($result['errors_total'])): ?>
        <div class="alert alert-danger">
            <i class="bi bi-x-octagon"></i> <strong><?= e(__('xfer_cust_failed', ['n' => num($result['errors_total']), 'total' => num($result['total'])])) ?></strong>
            <div class="small"><?= e(__('import_nothing_saved')) ?></div>
        </div>
    <?php else: ?>
        <div class="alert alert-<?= $result['dry_run'] ? 'info' : 'success' ?>">
            <i class="bi <?= $result['dry_run'] ? 'bi-clipboard-check' : 'bi-check-circle' ?>"></i>
            <strong><?= e(__($result['dry_run'] ? 'xfer_cust_would' : 'xfer_cust_done', ['c' => num($result['created']), 'a' => num($result['addresses'])])) ?></strong>
            <?php if ($result['skipped']): ?><div class="small"><?= e(__('xfer_cust_skipped', ['n' => num($result['skipped'])])) ?>
                <span class="text-muted"><?= e(implode(', ', $result['skipped_list'])) ?><?= $result['skipped'] > count($result['skipped_list']) ? ' …' : '' ?></span></div><?php endif; ?>
            <?php if ($result['no_password']): ?><div class="small"><?= e(__('xfer_cust_no_password', ['n' => num($result['no_password'])])) ?></div><?php endif; ?>
            <?php if (!$result['dry_run']): ?><div class="mt-1"><a class="alert-link" href="<?= e(url('admin/customers')) ?>"><?= e(__('customers')) ?> →</a></div><?php endif; ?>
        </div>
    <?php endif; ?>

    <?php if (!empty($result['errors'])): ?>
        <div class="card border-0 shadow-sm mb-3">
            <div class="card-header bg-white fw-semibold text-danger"><?= e(__('import_errors')) ?></div>
            <div class="table-responsive" style="max-height: 420px">
                <table class="table table-sm table-striped mb-0 small">
                    <thead class="table-light sticky-top"><tr><th style="width:80px"><?= e(__('line')) ?></th><th style="width:160px"><?= e(__('column')) ?></th><th><?= e(__('problem')) ?></th></tr></thead>
                    <tbody>
                    <?php foreach ($result['errors'] as $er): ?>
                        <tr><td><?= e(num($er['line'])) ?></td><td class="font-monospace"><?= e($er['field']) ?></td><td><?= e($er['message']) ?></td></tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>
<?php endif; ?>

<div class="row g-3">
    <div class="col-lg-6">
        <form method="post" action="<?= e(url('admin/customers/import')) ?>" enctype="multipart/form-data" class="card border-0 shadow-sm">
            <?= csrf_field() ?>
            <div class="card-body">
                <label class="form-label" for="file"><?= e(__('csv_file')) ?> *</label>
                <input class="form-control" type="file" id="file" name="file" accept=".csv,text/csv" required>
                <div class="form-text"><?= e(__('xfer_cust_file_help', ['mb' => CustomerTransfer::MAX_BYTES / 1048576])) ?></div>
                <div class="form-check mt-3">
                    <input class="form-check-input" type="checkbox" id="dry_run" name="dry_run" value="1" <?= $result === null ? 'checked' : '' ?>>
                    <label class="form-check-label" for="dry_run"><?= e(__('import_dry_run')) ?></label>
                    <div class="form-text mt-0"><?= e(__('import_dry_run_help')) ?></div>
                </div>
            </div>
            <div class="card-footer bg-white">
                <button class="btn btn-brand"><i class="bi bi-upload"></i> <?= e(__('import_start')) ?></button>
            </div>
        </form>
    </div>
    <div class="col-lg-6">
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white fw-semibold"><i class="bi bi-question-circle"></i> <?= e(__('how_import_works')) ?></div>
            <div class="card-body small">
                <ol class="ps-3 mb-2">
                    <li><?= e(__('xfer_cust_how_1')) ?></li>
                    <li><?= e(__('xfer_cust_how_2')) ?></li>
                    <li><?= e(__('xfer_cust_how_3')) ?></li>
                    <li><?= e(__('xfer_cust_how_4')) ?></li>
                </ol>
                <div class="alert alert-warning small mb-0 py-2"><i class="bi bi-shield-lock"></i> <?= e(__('xfer_cust_private')) ?></div>
            </div>
        </div>
    </div>
</div>
