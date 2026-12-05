<?php
/** Template library. Vars: $templates, $pages, $page (preselected), $position (preselected) */
$canAdd = can('page_builder.create');
$canEdit = can('page_builder.edit');
$canDel = can('page_builder.delete');
$types = Section::types();
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
        <a href="<?= e(url('admin/page-builder?page=' . rawurlencode($page))) ?>" class="small text-decoration-none"><i class="bi bi-arrow-left"></i> <?= e(__('page_builder')) ?></a>
        <h1 class="h4 mb-0"><i class="bi bi-collection"></i> <?= e(__('tpl_title')) ?></h1>
    </div>
    <?php if ($canAdd): ?>
        <form method="post" action="<?= e(url('admin/page-builder/templates/import')) ?>" enctype="multipart/form-data" class="d-flex gap-2 align-items-center">
            <?= csrf_field() ?>
            <input class="form-control form-control-sm" type="file" name="file" accept=".json,application/json" required aria-label="<?= e(__('tpl_import')) ?>">
            <button class="btn btn-outline-primary btn-sm text-nowrap"><i class="bi bi-upload"></i> <?= e(__('tpl_import')) ?></button>
        </form>
    <?php endif; ?>
</div>
<div class="alert alert-light border small"><i class="bi bi-info-circle"></i> <?= e(__('tpl_help')) ?></div>

<?php if (!$templates): ?>
    <div class="card border-0 shadow-sm"><div class="card-body text-center text-muted py-5"><i class="bi bi-collection fs-1 d-block mb-2"></i><?= e(__('tpl_empty')) ?></div></div>
<?php endif; ?>

<div class="row g-3">
    <?php foreach ($templates as $t):
        $tid = (int) $t['id'];
        $secs = json_decode((string) $t['data'], true) ?: []; ?>
        <div class="col-lg-6">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-header bg-white d-flex justify-content-between align-items-center gap-2">
                    <span class="fw-semibold text-truncate"><i class="bi <?= $t['kind'] === 'page' ? 'bi-file-earmark-richtext' : 'bi-bookmark' ?> text-brand"></i> <?= e($t['name']) ?></span>
                    <span class="badge <?= $t['kind'] === 'page' ? 'text-bg-primary' : 'text-bg-light border' ?>"><?= e(__('tpl_kind_' . $t['kind'])) ?></span>
                </div>
                <div class="card-body small">
                    <div class="d-flex flex-wrap gap-1 mb-2">
                        <?php foreach (array_slice($secs, 0, 12) as $sec): $ty = (string) ($sec['type'] ?? ''); ?>
                            <span class="badge text-bg-light border"><i class="bi <?= e($types[$ty][0] ?? 'bi-square') ?>"></i> <?= e(($sec['admin_label'] ?? '') ?: (tr($sec['title_bn'] ?? null, $sec['title_en'] ?? null) ?: __('pb_type_' . $ty))) ?></span>
                        <?php endforeach; ?>
                    </div>
                    <div class="text-muted mb-2"><?= e(__('rev_sections_n', ['n' => num((int) $t['section_count'])])) ?> · <?= e(dt($t['created_at'])) ?><?= $t['user_name'] ? ' · ' . e($t['user_name']) : '' ?></div>
                    <?php if ($canAdd): ?>
                        <form method="post" action="<?= e(url('admin/page-builder/templates/' . $tid . '/insert')) ?>" class="row g-2 align-items-end" data-tpl-insert>
                            <?= csrf_field() ?>
                            <div class="col-sm-5">
                                <label class="form-label mb-0" for="tp<?= $tid ?>"><?= e(__('tpl_insert_into')) ?></label>
                                <select class="form-select form-select-sm" id="tp<?= $tid ?>" name="page_key" data-tpl-page>
                                    <?php foreach ($pages as $k => $label): ?><option value="<?= e($k) ?>" data-positions="<?= e(implode(',', Section::positionsFor($k))) ?>" <?= $k === $page ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-sm-4">
                                <label class="form-label mb-0" for="tq<?= $tid ?>"><?= e(__('pb_position')) ?></label>
                                <select class="form-select form-select-sm" id="tq<?= $tid ?>" name="position" data-tpl-pos>
                                    <?php foreach (Section::HOME_POSITIONS as $p): ?><option value="<?= $p ?>" <?= $p === ($position ?: 'main') ? 'selected' : '' ?>><?= e(__('pb_pos_' . $p)) ?></option><?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-sm-3"><button class="btn btn-brand btn-sm w-100"><i class="bi bi-plus-lg"></i> <?= e(__('tpl_insert')) ?></button></div>
                            <?php if ($t['kind'] === 'page'): ?>
                                <div class="col-12"><div class="form-check"><input class="form-check-input" type="checkbox" name="keep_positions" value="1" id="kp<?= $tid ?>" checked><label class="form-check-label" for="kp<?= $tid ?>"><?= e(__('tpl_keep_positions')) ?></label></div></div>
                            <?php endif; ?>
                        </form>
                    <?php endif; ?>
                </div>
                <div class="card-footer bg-white d-flex flex-wrap gap-2 align-items-center">
                    <?php if ($canEdit): ?>
                        <form method="post" action="<?= e(url('admin/page-builder/templates/' . $tid . '/rename')) ?>" class="d-flex gap-1 flex-grow-1">
                            <?= csrf_field() ?>
                            <input class="form-control form-control-sm" name="name" value="<?= e($t['name']) ?>" maxlength="150" aria-label="<?= e(__('name')) ?>">
                            <button class="btn btn-sm btn-outline-secondary" title="<?= e(__('tpl_rename')) ?>"><i class="bi bi-check2"></i></button>
                        </form>
                    <?php endif; ?>
                    <a class="btn btn-sm btn-outline-secondary" href="<?= e(url('admin/page-builder/templates/' . $tid . '/export')) ?>" title="<?= e(__('tpl_export')) ?>"><i class="bi bi-download"></i> JSON</a>
                    <?php if ($canDel): ?>
                        <form method="post" action="<?= e(url('admin/page-builder/templates/' . $tid . '/delete')) ?>" data-confirm="<?= e(__('confirm_delete_named', ['name' => $t['name']])) ?>">
                            <?= csrf_field() ?><button class="btn btn-sm btn-outline-danger" title="<?= e(__('delete')) ?>"><i class="bi bi-trash"></i></button>
                        </form>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    <?php endforeach; ?>
</div>
