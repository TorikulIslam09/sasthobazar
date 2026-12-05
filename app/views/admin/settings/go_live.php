<?php
/** Go-live check. Vars: $checks, $summary */
$icon = ['ok' => ['bi-check-circle-fill', 'success'], 'warn' => ['bi-exclamation-triangle-fill', 'warning'], 'fail' => ['bi-x-circle-fill', 'danger']];
$groups = [];
foreach ($checks as $c) {
    $groups[$c['group']][] = $c;
}
$ready = $summary['fail'] === 0;
?>
<?= View::partial('admin/settings/_nav', ['active' => 'go_live']) ?>
<div class="card border-0 shadow-sm mb-3">
    <div class="card-body d-flex flex-wrap align-items-center gap-3">
        <i class="bi <?= $ready ? 'bi-rocket-takeoff-fill text-success' : 'bi-cone-striped text-danger' ?>" style="font-size: 2.4rem"></i>
        <div class="flex-grow-1">
            <div class="h5 mb-1"><?= e(__($ready ? 'gl_ready' : 'gl_not_ready')) ?></div>
            <div class="small text-muted"><?= e(__('gl_intro')) ?></div>
        </div>
        <div class="d-flex gap-2">
            <span class="badge text-bg-success fs-6"><?= e(num($summary['ok'])) ?> ✓</span>
            <span class="badge text-bg-warning fs-6"><?= e(num($summary['warn'])) ?> !</span>
            <span class="badge text-bg-danger fs-6"><?= e(num($summary['fail'])) ?> ✕</span>
        </div>
    </div>
</div>
<div class="row g-3">
    <?php foreach ($groups as $g => $list): ?>
        <div class="col-xl-6">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-header bg-white fw-semibold"><?= e($g) ?></div>
                <ul class="list-group list-group-flush small">
                    <?php foreach ($list as $c): [$ic, $col] = $icon[$c['status']]; ?>
                        <li class="list-group-item d-flex gap-2 align-items-start">
                            <i class="bi <?= $ic ?> text-<?= $col ?> mt-1"></i>
                            <div class="flex-grow-1 min-w-0">
                                <div class="fw-semibold"><?= e($c['title']) ?></div>
                                <?php if ($c['detail'] !== ''): ?><div class="text-muted text-break"><?= e($c['detail']) ?></div><?php endif; ?>
                            </div>
                            <?php if ($c['fix'] !== '' && $c['status'] !== 'ok'): ?>
                                <a class="btn btn-sm btn-outline-<?= $col ?> text-nowrap" href="<?= e(url($c['fix'])) ?>"><?= e(__('gl_fix')) ?> →</a>
                            <?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>
        </div>
    <?php endforeach; ?>
</div>
