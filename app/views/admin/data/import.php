<?php
/** CSV import of one data set. Vars: $key, $set, $rules (column => rule), $result, $options */
$opt = static fn(string $k) => !empty($options[$k]) ? 'checked' : '';
$imp = $set['import'];
$back = $set['url'] ?? 'admin/data';
$hint = static function (string $rule): string {
    [$t, $a] = array_pad(explode(':', $rule, 2), 2, '');
    return match ($t) {
        'enum' => str_replace(',', ' / ', $a), 'bool' => '1 / 0', 'int' => '123', 'decimal' => '120.50',
        'datetime' => '2027-01-31 18:00', 'date' => '2027-01-31', 'email' => 'name@example.com', 'html' => 'HTML', default => '',
    };
};
?>
<h1 class="h4 mb-3">
    <a href="<?= e(url('admin/data')) ?>" class="text-decoration-none text-muted"><i class="bi bi-arrow-left"></i></a>
    <?= e($title) ?>
</h1>

<?php if ($result): ?>
    <?php if (!empty($result['fatal'])): ?>
        <div class="alert alert-danger"><i class="bi bi-x-octagon"></i> <?= e($result['fatal']) ?></div>
    <?php elseif (!empty($result['errors'])): ?>
        <div class="alert alert-danger">
            <i class="bi bi-x-octagon"></i> <strong><?= e(__('import_failed_rows', ['n' => num($result['errors_total']), 'total' => num($result['total'])])) ?></strong>
            <div class="small"><?= e(__('import_nothing_saved')) ?></div>
        </div>
    <?php elseif ($result['dry_run']): ?>
        <div class="alert alert-info">
            <i class="bi bi-clipboard-check"></i> <strong><?= e(__('import_dry_ok')) ?></strong>
            <div class="small"><?= e(__('limp_would', ['c' => num($result['created']), 'u' => num($result['updated'])])) ?><?= $result['skipped'] ? ' ' . e(__('limp_skipped', ['n' => num($result['skipped'])])) : '' ?></div>
        </div>
    <?php else: ?>
        <div class="alert alert-success">
            <i class="bi bi-check-circle"></i> <strong><?= e(__('import_done', ['c' => num($result['created']), 'u' => num($result['updated'])])) ?></strong>
            <?php if ($result['skipped']): ?><div class="small"><?= e(__('limp_skipped', ['n' => num($result['skipped'])])) ?></div><?php endif; ?>
            <div class="mt-1"><a href="<?= e(url($back)) ?>" class="alert-link"><?= e(__('limp_view_list')) ?> →</a></div>
        </div>
    <?php endif; ?>
    <?php if (!empty($result['warnings'])): ?>
        <div class="alert alert-warning small"><ul class="mb-0"><?php foreach (array_unique($result['warnings']) as $w): ?><li><?= e($w) ?></li><?php endforeach; ?></ul></div>
    <?php endif; ?>
    <?php if (!empty($result['errors'])): ?>
        <div class="card border-0 shadow-sm mb-3">
            <div class="card-header bg-white fw-semibold text-danger"><?= e(__('import_errors')) ?></div>
            <div class="table-responsive" style="max-height: 420px">
                <table class="table table-sm table-striped mb-0 small">
                    <thead class="table-light sticky-top"><tr><th style="width:80px"><?= e(__('line')) ?></th><th style="width:180px"><?= e(__('column')) ?></th><th><?= e(__('problem')) ?></th></tr></thead>
                    <tbody>
                    <?php foreach ($result['errors'] as $er): ?>
                        <tr><td><?= e(num($er['line'])) ?></td><td class="font-monospace"><?= e($er['field']) ?></td><td><?= e($er['message']) ?></td></tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php if ($result['errors_total'] > count($result['errors'])): ?>
                <div class="card-footer bg-white small text-muted"><?= e(__('import_more_errors', ['n' => num($result['errors_total'] - count($result['errors']))])) ?></div>
            <?php endif; ?>
        </div>
    <?php endif; ?>
<?php endif; ?>

<div class="row g-3">
    <div class="col-lg-5">
        <form method="post" action="<?= e(url('admin/data/' . $key . '/import')) ?>" enctype="multipart/form-data" class="card border-0 shadow-sm" novalidate>
            <?= csrf_field() ?>
            <div class="card-body">
                <label class="form-label" for="file"><?= e(__('csv_file')) ?> *</label>
                <input class="form-control" type="file" id="file" name="file" accept=".csv,text/csv,text/plain" required>
                <div class="form-text"><?= e(__('csv_rules', ['mb' => DataExchange::IMPORT_MAX_BYTES / 1048576, 'n' => num(DataExchange::IMPORT_MAX_ROWS)])) ?></div>
                <div class="form-check mt-3">
                    <input class="form-check-input" type="checkbox" id="dry_run" name="dry_run" value="1" <?= $opt('dry_run') ?>>
                    <label class="form-check-label" for="dry_run"><?= e(__('import_dry_run')) ?></label>
                    <div class="form-text mt-0"><?= e(__('import_dry_run_help')) ?></div>
                </div>
                <div class="form-check mt-2">
                    <input class="form-check-input" type="checkbox" id="update_existing" name="update_existing" value="1" <?= $opt('update_existing') ?>>
                    <label class="form-check-label" for="update_existing"><?= e(__('limp_update_existing')) ?></label>
                    <div class="form-text mt-0"><?= e(__('limp_update_existing_help')) ?></div>
                </div>
            </div>
            <div class="card-footer bg-white d-flex flex-wrap gap-2">
                <button class="btn btn-brand"><i class="bi bi-upload"></i> <?= e(__('import_start')) ?></button>
                <a class="btn btn-outline-secondary" href="<?= e(url('admin/data/' . $key . '/template')) ?>" data-no-modal><i class="bi bi-file-earmark-arrow-down"></i> <?= e(__('limp_template')) ?></a>
                <a class="btn btn-outline-secondary" href="<?= e(url('admin/data/' . $key . '/export')) ?>" data-no-modal><i class="bi bi-download"></i> <?= e(__('limp_export_current')) ?></a>
            </div>
        </form>
    </div>
    <div class="col-lg-7">
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white fw-semibold"><i class="bi bi-info-circle"></i> <?= e(__('limp_how')) ?></div>
            <div class="card-body small">
                <ol class="ps-3 mb-3">
                    <li><?= e(__('limp_step_1')) ?></li>
                    <li><?= e(__('dx_step_match', ['col' => implode(' + ', $imp['match'])])) ?></li>
                    <li><?= e(__('limp_step_3')) ?></li>
                </ol>
                <table class="table table-sm mb-2">
                    <thead class="table-light"><tr><th><?= e(__('column')) ?></th><th><?= e(__('dx_accepts')) ?></th></tr></thead>
                    <tbody>
                    <?php foreach ($rules as $col => $rule): $req = in_array($col, $imp['required'] ?? [], true); ?>
                        <tr><td class="font-monospace"><?= e($col) ?><?= $req ? ' <span class="text-danger">*</span>' : '' ?><?= in_array($col, $imp['match'], true) ? ' <i class="bi bi-key text-warning" title="' . e(__('dx_match_col')) . '"></i>' : '' ?></td><td class="text-muted"><?= e($hint($rule)) ?></td></tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                <div class="text-muted"><?= e(__('dx_import_note')) ?></div>
            </div>
        </div>
    </div>
</div>
