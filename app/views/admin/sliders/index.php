<?php /** Named sliders list. Vars: $sliders (with slides, active_slides, cover) */ ?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
        <h1 class="h4 mb-0"><i class="bi bi-collection-play"></i> <?= e(__('sliders')) ?></h1>
        <div class="small text-muted"><?= e(__('sliders_intro')) ?></div>
    </div>
    <div class="d-flex gap-2">
        <a class="btn btn-outline-secondary btn-sm" href="<?= e(url('admin/banners')) ?>"><i class="bi bi-images"></i> <?= e(__('banners')) ?></a>
        <?php if (can('banners.create')): ?><a class="btn btn-brand btn-sm" href="<?= e(url('admin/sliders/create')) ?>"><i class="bi bi-plus-lg"></i> <?= e(__('add_slider')) ?></a><?php endif; ?>
    </div>
</div>

<?php if (!$sliders): ?>
    <div class="card border-0 shadow-sm"><div class="card-body text-center py-5">
        <i class="bi bi-collection-play display-5 text-brand"></i>
        <h2 class="h5 mt-3"><?= e(__('sliders_empty')) ?></h2>
        <p class="text-muted mx-auto" style="max-width: 520px"><?= e(__('sliders_empty_help')) ?></p>
        <?php if (can('banners.create')): ?><a class="btn btn-brand" href="<?= e(url('admin/sliders/create')) ?>"><i class="bi bi-plus-lg"></i> <?= e(__('add_slider')) ?></a><?php endif; ?>
    </div></div>
<?php else: ?>
<div class="row g-3">
    <?php foreach ($sliders as $s): $sid = (int) $s['id']; $on = (int) $s['is_active']; ?>
        <div class="col-sm-6 col-xl-4">
            <div class="card border-0 shadow-sm h-100 sl-card<?= $on ? '' : ' is-off' ?>">
                <a href="<?= e(url('admin/sliders/' . $sid)) ?>" class="sl-cover">
                    <?php if ($s['cover']): ?><img src="<?= e(url($s['cover'])) ?>" alt="" loading="lazy"><?php else: ?><span><i class="bi bi-image"></i><?= e(__('slider_no_slides')) ?></span><?php endif; ?>
                    <span class="sl-count"><i class="bi bi-collection"></i> <?= e(num((int) $s['slides'])) ?></span>
                </a>
                <div class="card-body pb-2">
                    <div class="d-flex align-items-start justify-content-between gap-2">
                        <a class="fw-semibold text-decoration-none text-body" href="<?= e(url('admin/sliders/' . $sid)) ?>"><?= e($s['name']) ?></a>
                        <span class="badge text-bg-<?= $on ? 'success' : 'secondary' ?>"><?= e(__($on ? 'active' : 'inactive')) ?></span>
                    </div>
                    <?php if ($s['show_on'] !== 'none'): ?><div class="mt-1"><span class="badge bg-brand-soft"><i class="bi bi-star-fill"></i> <?= e(__('slider_show_' . $s['show_on'])) ?></span></div><?php endif; ?>
                    <?php if ($s['note']): ?><div class="small text-muted mt-1"><?= e($s['note']) ?></div><?php endif; ?>
                    <div class="small text-muted mt-1"><?= e(__('slider_slides_count', ['n' => num((int) $s['slides']), 'a' => num((int) $s['active_slides'])])) ?></div>
                </div>
                <div class="card-footer bg-white border-0 pt-0 d-flex gap-1">
                    <a class="btn btn-sm btn-brand flex-grow-1" href="<?= e(url('admin/sliders/' . $sid)) ?>"><i class="bi bi-sliders"></i> <?= e(__('slider_manage')) ?></a>
                    <?php if (can('banners.edit')): ?>
                        <a class="btn btn-sm btn-outline-secondary" href="<?= e(url('admin/sliders/' . $sid . '/edit')) ?>" title="<?= e(__('edit')) ?>"><i class="bi bi-pencil"></i></a>
                        <form method="post" action="<?= e(url('admin/sliders/' . $sid . '/toggle')) ?>" class="d-inline"><?= csrf_field() ?>
                            <button class="btn btn-sm btn-outline-secondary" title="<?= e(__($on ? 'pause' : 'resume')) ?>"><i class="bi <?= $on ? 'bi-eye-slash' : 'bi-eye' ?>"></i></button>
                        </form>
                    <?php endif; ?>
                    <?php if (can('banners.delete')): ?>
                        <?= View::partial('partials/delete_button', ['action' => url('admin/sliders/' . $sid . '/delete'), 'message' => __('slider_confirm_delete', ['name' => $s['name'], 'n' => num((int) $s['slides'])])]) ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    <?php endforeach; ?>
</div>
<?php endif; ?>
