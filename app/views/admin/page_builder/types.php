<?php /** Choose the type of the new section. Vars: $page, $pages, $position */ ?>
<div class="mb-3">
    <a href="<?= e(url('admin/page-builder?page=' . rawurlencode($page))) ?>" class="small text-decoration-none"><i class="bi bi-arrow-left"></i> <?= e(__('page_builder')) ?></a>
    <h1 class="h4 mb-0"><?= e(__('pb_add_section')) ?></h1>
    <div class="small text-muted"><?= e($pages[$page] ?? $page) ?> · <?= e(__('pb_pos_' . $position)) ?></div>
</div>
<?php $tplCount = (int) Database::getInstance()->fetchColumn('SELECT COUNT(*) FROM section_templates'); if ($tplCount): ?>
    <a class="alert alert-info d-flex align-items-center gap-2 text-decoration-none" href="<?= e(url('admin/page-builder/templates?' . http_build_query(['page' => $page, 'position' => $position]))) ?>">
        <i class="bi bi-collection fs-4"></i><span><b><?= e(__('tpl_use_saved', ['n' => num($tplCount)])) ?></b></span><i class="bi bi-arrow-right ms-auto"></i>
    </a>
<?php endif; ?>
<div class="row g-3 row-cols-2 row-cols-md-3 row-cols-xl-4">
    <?php foreach (Section::types() as $type => [$icon]): if ($type === 'block') { continue; } ?>
        <div class="col">
            <a class="card border-0 shadow-sm h-100 text-decoration-none pb-type" href="<?= e(url('admin/page-builder/create?' . http_build_query(array_filter(['page' => $page, 'position' => $position, 'type' => $type, 'after' => $after ?? 0, 'back' => $back ?? null])))) ?>">
                <div class="card-body">
                    <i class="bi <?= e($icon) ?> fs-2 text-brand"></i>
                    <div class="fw-semibold mt-1 text-body"><?= e(__('pb_type_' . $type)) ?></div>
                    <div class="small text-muted"><?= e(__('pb_desc_' . $type)) ?></div>
                </div>
            </a>
        </div>
    <?php endforeach; ?>
</div>
