<?php
/** SEO titles & descriptions. Vars: $stats, $samples */
$icons = ['products' => 'bi-capsule', 'categories' => 'bi-diagram-3', 'brands' => 'bi-award', 'pages' => 'bi-file-earmark-text', 'blog_posts' => 'bi-journal-richtext'];
$pct = static fn(int $n, int $t) => $t > 0 ? (int) floor($n * 100 / $t) : 100;
// one small form per button ("rewrite" asks first; the confirm box resubmits the form, so the choice sits in hidden fields)
$seoForm = static function (string $type, string $mode, string $cls, string $inner, string $tip = ''): string {
    return '<form method="post" action="' . e(url('admin/settings/seo/write')) . '" class="d-inline"'
        . ($mode === 'all' ? ' data-confirm="' . e(__('seo_rewrite_confirm')) . '" data-confirm-danger="1"' : '') . '>'
        . csrf_field() . '<input type="hidden" name="type" value="' . e($type) . '"><input type="hidden" name="mode" value="' . e($mode) . '">'
        . '<button class="' . e($cls) . '"' . ($tip !== '' ? ' title="' . e($tip) . '" aria-label="' . e($tip) . '"' : '') . '>' . $inner . '</button></form>';
};
?>
<?= View::partial('admin/settings/_nav', ['active' => 'seo']) ?>
<div class="card border-0 shadow-sm mb-3">
    <div class="card-body d-flex flex-wrap align-items-center gap-3">
        <i class="bi bi-search-heart text-primary" style="font-size: 2.2rem"></i>
        <div class="flex-grow-1" style="min-width: 260px">
            <div class="h5 mb-1"><?= e(__('seo_tool_title')) ?></div>
            <div class="small text-muted"><?= e(__('seo_tool_intro')) ?></div>
        </div>
        <?php if (can('settings.edit')): ?>
            <div class="d-flex gap-2 flex-wrap">
                <?= $seoForm('all', 'missing', 'btn btn-primary', '<i class="bi bi-magic"></i> ' . e(__('seo_write_missing'))) ?>
                <?= $seoForm('all', 'all', 'btn btn-outline-danger', '<i class="bi bi-arrow-repeat"></i> ' . e(__('seo_rewrite_all'))) ?>
            </div>
        <?php endif; ?>
    </div>
</div>

<div class="card border-0 shadow-sm mb-3">
    <div class="table-responsive">
        <table class="table align-middle mb-0">
            <thead class="table-light small">
                <tr>
                    <th><?= e(__('seo_col_type')) ?></th>
                    <th class="text-end"><?= e(__('seo_col_items')) ?></th>
                    <th style="min-width: 160px">English</th>
                    <th style="min-width: 160px">বাংলা</th>
                    <?php if (can('settings.edit')): ?><th class="text-end"></th><?php endif; ?>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($stats as $type => $s): ?>
                    <tr>
                        <td class="fw-semibold"><i class="bi <?= e($icons[$type]) ?> text-muted me-1"></i> <?= e(__('seo_type_' . $type)) ?></td>
                        <td class="text-end"><?= e(num($s['total'])) ?></td>
                        <?php foreach (['en', 'bn'] as $l): $p = $pct($s[$l], $s['total']); ?>
                            <td>
                                <div class="d-flex align-items-center gap-2">
                                    <div class="progress flex-grow-1" style="height: 6px"><div class="progress-bar <?= $p === 100 ? 'bg-success' : 'bg-warning' ?>" style="width: <?= $p ?>%"></div></div>
                                    <span class="small text-muted text-nowrap"><?= e(num($s[$l])) ?> / <?= e(num($s['total'])) ?></span>
                                </div>
                            </td>
                        <?php endforeach; ?>
                        <?php if (can('settings.edit')): ?>
                            <td class="text-end">
                                <?= $seoForm($type, 'missing', 'btn btn-sm btn-outline-primary', '<i class="bi bi-magic"></i>', __('seo_write_missing')) ?>
                                <?= $seoForm($type, 'all', 'btn btn-sm btn-outline-secondary', '<i class="bi bi-arrow-repeat"></i>', __('seo_rewrite_all')) ?>
                            </td>
                        <?php endif; ?>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php if ($samples): ?>
    <h6 class="text-muted mb-2"><?= e(__('seo_examples')) ?></h6>
    <div class="row g-3 mb-3">
        <?php foreach ($samples as [$type, $name, $en, $bn]): ?>
            <div class="col-xl-4 col-md-6">
                <div class="card border-0 shadow-sm h-100">
                    <div class="card-header bg-white small"><span class="text-muted"><?= e(__('seo_type_' . $type)) ?>:</span> <strong><?= e($name) ?></strong></div>
                    <div class="card-body">
                        <?php foreach (['en' => $en, 'bn' => $bn] as $lc => [$t, $d]): $l = $lc === 'bn' ? 'বাংলা' : 'English'; ?>
                            <div class="seo-serp mb-3">
                                <div class="small text-muted mb-1"><?= e($l) ?></div>
                                <div class="seo-serp-title"><?= e($t) ?> | <?= e(Helpers::transIn('app_name', $lc)) ?></div>
                                <div class="seo-serp-desc"><?= e($d) ?></div>
                                <div class="small text-muted mt-1"><?= e(__('seo_chars', ['t' => num(mb_strlen($t)), 'd' => num(mb_strlen($d))])) ?></div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
<div class="small text-muted"><i class="bi bi-info-circle"></i> <?= e(__('seo_tool_note')) ?></div>
