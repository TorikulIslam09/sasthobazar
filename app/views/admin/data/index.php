<?php /** Data export & import centre. Vars: $sets (DataExchange::sets()) */
$byGroup = [];
foreach ($sets as $key => $s) {
    $byGroup[$s['group']][$key] = $s;
}
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
    <h1 class="h4 mb-0"><i class="bi bi-arrow-down-up"></i> <?= e(__('dx_title')) ?></h1>
    <?php if (can('settings.backup')): ?><a class="btn btn-outline-secondary btn-sm" href="<?= e(url('admin/settings/backup')) ?>"><i class="bi bi-database-down"></i> <?= e(__('dx_backup')) ?></a><?php endif; ?>
</div>
<p class="text-muted small"><?= e(__('dx_intro')) ?></p>
<div class="alert alert-info small"><i class="bi bi-info-circle"></i> <?= e(__('dx_why_no_import')) ?></div>

<?php foreach (DataExchange::GROUPS as $g): if (empty($byGroup[$g])) { continue; } ?>
    <div class="card border-0 shadow-sm mb-3">
        <div class="card-header bg-white fw-semibold"><?= e(__('dx_group_' . $g)) ?></div>
        <div class="table-responsive">
            <table class="table align-middle mb-0 small">
                <tbody>
                <?php foreach ($byGroup[$g] as $key => $s):
                    $own = $s['own'] ?? [];
                    $canEx = DataExchange::canExport($s);
                    $exUrl = isset($s['sql']) ? 'admin/data/' . $key . '/export' : ($own['export'] ?? null);
                    $imUrl = isset($s['import']) ? 'admin/data/' . $key . '/import' : ($own['import'] ?? null);
                    $canIm = $imUrl && can($s['module'] . '.create|' . $s['module'] . '.edit|' . $s['module'] . '.import'); ?>
                    <tr>
                        <td class="fw-semibold"><?= e(DataExchange::label($s)) ?></td>
                        <td class="text-end text-nowrap" style="width: 340px">
                            <?php if (!$canEx): ?>
                                <span class="text-muted"><i class="bi bi-lock"></i> <?= e(__('dx_no_access')) ?></span>
                            <?php else: ?>
                                <?php if (!empty($own['page'])): ?>
                                    <a class="btn btn-sm btn-outline-secondary" href="<?= e(url($own['page'])) ?>"><i class="bi bi-box-arrow-up-right"></i> <?= e(__('dx_open_page')) ?></a>
                                <?php endif; ?>
                                <?php if ($exUrl): ?>
                                    <a class="btn btn-sm btn-outline-secondary" href="<?= e(url($exUrl)) ?>" data-no-modal><i class="bi bi-download"></i> <?= e(__('export_csv')) ?></a>
                                <?php endif; ?>
                                <?php if ($canIm): ?>
                                    <a class="btn btn-sm btn-outline-secondary" href="<?= e(url($imUrl)) ?>"><i class="bi bi-upload"></i> <?= e(__('import_csv')) ?></a>
                                <?php elseif (empty($own['page'])): ?>
                                    <span class="badge text-bg-light border fw-normal ms-1" title="<?= e(__('dx_export_only_why')) ?>"><?= e(__('dx_export_only')) ?></span>
                                <?php endif; ?>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
<?php endforeach; ?>
