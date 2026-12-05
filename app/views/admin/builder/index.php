<?php
/** Page builder: pages that can be built + "New page". Vars: $pages [key, name, url, icon, active, state{live, changed, updated_at, published_at}, id?] */
$canEdit = can('page_builder.edit');
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
        <h1 class="h4 mb-1"><i class="bi bi-grid-1x2"></i> <?= e(__('page_builder')) ?></h1>
        <p class="text-muted small mb-0"><?= e(__('pbe_index_intro')) ?></p>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <a class="btn btn-outline-secondary btn-sm" href="<?= e(url('admin/page-builder?page=products')) ?>"><i class="bi bi-layers"></i> <?= e(__('pbe_other_sections')) ?></a>
        <?php if (can('page_builder.create')): ?>
            <button class="btn btn-primary btn-sm" type="button" data-bs-toggle="collapse" data-bs-target="#pbeNewPage" aria-expanded="false"><i class="bi bi-plus-lg"></i> <?= e(__('pbe_new_page')) ?></button>
        <?php endif; ?>
    </div>
</div>

<?php if (can('page_builder.create')): ?>
<div class="collapse mb-3" id="pbeNewPage">
    <form method="post" action="<?= e(url('admin/builder/pages')) ?>" class="card border-0 shadow-sm">
        <?= csrf_field() ?>
        <div class="card-body row g-3 align-items-end">
            <div class="col-md-4">
                <label class="form-label small" for="npTitleEn"><?= e(__('title_en')) ?> *</label>
                <input class="form-control" id="npTitleEn" name="title_en" maxlength="200" required placeholder="Eid offer">
            </div>
            <div class="col-md-4">
                <label class="form-label small" for="npTitleBn"><?= e(__('title_bn')) ?></label>
                <input class="form-control" id="npTitleBn" name="title_bn" maxlength="200" placeholder="ঈদ অফার">
            </div>
            <div class="col-md-4">
                <label class="form-label small" for="npSlug"><?= e(__('pbe_page_address')) ?></label>
                <div class="input-group"><span class="input-group-text small">/page/</span><input class="form-control" id="npSlug" name="slug" maxlength="180" pattern="[a-z0-9-]+" placeholder="eid-offer"></div>
            </div>
            <div class="col-md-8">
                <div class="form-check"><input class="form-check-input" type="checkbox" name="show_in_footer" value="1" id="npFooter"><label class="form-check-label small" for="npFooter"><?= e(__('pbe_show_in_footer')) ?></label></div>
                <div class="form-text"><?= e(__('pbe_new_page_help')) ?></div>
            </div>
            <div class="col-md-4 text-md-end"><button class="btn btn-primary"><i class="bi bi-magic"></i> <?= e(__('pbe_create_open')) ?></button></div>
        </div>
    </form>
</div>
<?php endif; ?>

<div class="row g-3">
    <?php foreach ($pages as $p): $st = $p['state']; $live = $st && (int) $st['live']; $changed = $st && (int) $st['changed']; ?>
        <div class="col-md-6 col-xl-4">
            <div class="card border-0 shadow-sm h-100 pbe-page-card">
                <div class="card-body d-flex gap-3">
                    <span class="pbe-page-icon"><i class="bi <?= e($p['icon']) ?>"></i></span>
                    <div class="min-w-0 flex-grow-1">
                        <h2 class="h6 fw-semibold mb-1 text-truncate"><?= e($p['name']) ?></h2>
                        <div class="small text-muted text-truncate mb-2"><?= e(parse_url($p['url'], PHP_URL_PATH) ?: '/') ?></div>
                        <div class="d-flex flex-wrap gap-1 small">
                            <?php if ($live): ?>
                                <span class="badge text-bg-success"><i class="bi bi-broadcast"></i> <?= e(__('pbe_state_live')) ?></span>
                                <?php if ($changed): ?><span class="badge text-bg-warning"><?= e(__('pbe_state_unpublished')) ?></span><?php endif; ?>
                            <?php elseif ($st): ?>
                                <span class="badge text-bg-light border"><?= e(__('pbe_state_draft')) ?></span>
                            <?php else: ?>
                                <span class="badge text-bg-light border"><?= e(__('pbe_state_old')) ?></span>
                            <?php endif; ?>
                            <?php if (!$p['active']): ?><span class="badge text-bg-secondary"><?= e(__('inactive')) ?></span><?php endif; ?>
                        </div>
                    </div>
                </div>
                <div class="card-footer bg-white d-flex gap-2">
                    <?php if ($canEdit): ?><a class="btn btn-primary btn-sm flex-grow-1" href="<?= e(url('admin/builder/edit?page=' . rawurlencode($p['key']))) ?>" data-no-modal><i class="bi bi-pencil-square"></i> <?= e(__('pbe_open_editor')) ?></a><?php endif; ?>
                    <a class="btn btn-outline-secondary btn-sm" href="<?= e($p['url']) ?>" target="_blank" rel="noopener" title="<?= e(__('pb_view_page')) ?>"><i class="bi bi-box-arrow-up-right"></i></a>
                </div>
            </div>
        </div>
    <?php endforeach; ?>
</div>
<p class="small text-muted mt-3 mb-0"><i class="bi bi-info-circle"></i> <?= e(__('pbe_index_note')) ?></p>
