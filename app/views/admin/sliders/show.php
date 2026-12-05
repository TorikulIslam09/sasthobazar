<?php
/** One slider: its slides. Vars: $slider, $slides */
$sid = (int) $slider['id'];
$now = date('Y-m-d H:i:s');
$canEdit = can('banners.edit');
$liveN = 0;
foreach ($slides as $b) {
    if ((int) $b['is_active'] && (!$b['starts_at'] || $b['starts_at'] <= $now) && (!$b['ends_at'] || $b['ends_at'] > $now)) {
        $liveN++;
    }
}
?>
<div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
    <div>
        <div class="small"><a href="<?= e(url('admin/sliders')) ?>" class="text-decoration-none"><i class="bi bi-arrow-left"></i> <?= e(__('sliders')) ?></a></div>
        <h1 class="h4 mb-1 d-flex flex-wrap align-items-center gap-2"><i class="bi bi-collection-play"></i> <?= e($slider['name']) ?>
            <span class="badge text-bg-<?= (int) $slider['is_active'] ? 'success' : 'secondary' ?> fs-6 fw-normal"><?= e(__((int) $slider['is_active'] ? 'active' : 'inactive')) ?></span>
            <?php if ($slider['show_on'] !== 'none'): ?><span class="badge bg-brand-soft fs-6 fw-normal"><i class="bi bi-star-fill"></i> <?= e(__('slider_show_' . $slider['show_on'])) ?></span><?php endif; ?>
        </h1>
        <div class="small text-muted"><?= e(__('slider_slides_count', ['n' => num(count($slides)), 'a' => num($liveN)])) ?><?= $slider['note'] ? ' · ' . e($slider['note']) : '' ?></div>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <?php if ($canEdit): ?><a class="btn btn-outline-secondary btn-sm" href="<?= e(url('admin/sliders/' . $sid . '/edit')) ?>"><i class="bi bi-gear"></i> <?= e(__('slider_settings')) ?></a><?php endif; ?>
        <?php if (can('banners.create')): ?><a class="btn btn-brand btn-sm" href="<?= e(url('admin/banners/create?slider=' . $sid)) ?>"><i class="bi bi-plus-lg"></i> <?= e(__('slider_add_slides')) ?></a><?php endif; ?>
    </div>
</div>

<?php if (!(int) $slider['is_active']): ?>
    <div class="alert alert-warning small py-2"><i class="bi bi-eye-slash"></i> <?= e(__('slider_off_note')) ?></div>
<?php endif; ?>

<?php if (!$slides): ?>
    <div class="card border-0 shadow-sm"><div class="card-body text-center py-5">
        <i class="bi bi-images display-6 text-brand"></i>
        <p class="text-muted mt-2 mb-3"><?= e(__('slider_no_slides_help')) ?></p>
        <?php if (can('banners.create')): ?><a class="btn btn-brand" href="<?= e(url('admin/banners/create?slider=' . $sid)) ?>"><i class="bi bi-plus-lg"></i> <?= e(__('slider_add_slides')) ?></a><?php endif; ?>
    </div></div>
<?php else: ?>
    <?php if ($canEdit && count($slides) > 1): ?><div class="small text-muted mb-2"><i class="bi bi-arrows-move"></i> <?= e(__('slider_drag_help')) ?> <span class="text-success ms-1" data-sl-saved hidden><i class="bi bi-check2-circle"></i> <?= e(__('slider_order_saved')) ?></span></div><?php endif; ?>
    <div class="sl-list" data-sl-list="<?= e(url('admin/sliders/' . $sid . '/reorder')) ?>">
        <?php foreach ($slides as $i => $b):
            $state = !(int) $b['is_active'] ? [__('inactive'), 'secondary']
                : (($b['ends_at'] && $b['ends_at'] <= $now) ? [__('offer_expired'), 'dark'] : (($b['starts_at'] && $b['starts_at'] > $now) ? [__('offer_scheduled'), 'info'] : [__('active'), 'success']));
            $bid = (int) $b['id']; ?>
            <div class="sl-item card border-0 shadow-sm<?= $state[1] === 'success' ? '' : ' is-off' ?>" data-sl-id="<?= $bid ?>"<?= $canEdit ? ' draggable="true"' : '' ?>>
                <?php if ($canEdit): ?>
                    <div class="sl-handle" title="<?= e(__('slider_drag_help')) ?>">
                        <button type="button" class="btn btn-link btn-sm p-0" data-sl-move="-1" aria-label="<?= e(__('move_up')) ?>"><i class="bi bi-chevron-up"></i></button>
                        <span class="sl-no" data-sl-no><?= e(num($i + 1)) ?></span>
                        <button type="button" class="btn btn-link btn-sm p-0" data-sl-move="1" aria-label="<?= e(__('move_down')) ?>"><i class="bi bi-chevron-down"></i></button>
                    </div>
                <?php endif; ?>
                <div class="sl-thumb">
                    <img src="<?= e(url($b['image'])) ?>" alt="" loading="lazy">
                    <?php if ($b['image_mobile']): ?><img class="sl-thumb-m" src="<?= e(url($b['image_mobile'])) ?>" alt="" loading="lazy" title="<?= e(__('image_mobile')) ?>"><?php endif; ?>
                </div>
                <div class="sl-info min-w-0">
                    <div class="fw-semibold text-truncate"><?= e(Banner::title($b) ?: __('slider_untitled', ['n' => num($i + 1)])) ?></div>
                    <?php if (Banner::subtitle($b) !== ''): ?><div class="small text-muted text-truncate"><?= e(Banner::subtitle($b)) ?></div><?php endif; ?>
                    <div class="small d-flex flex-wrap gap-2 mt-1 align-items-center">
                        <span class="badge text-bg-<?= $state[1] ?>"><?= e($state[0]) ?></span>
                        <?php if ($b['link_url']): ?><span class="text-muted text-truncate" style="max-width: 240px"><i class="bi bi-link-45deg"></i> <?= e($b['link_url']) ?></span><?php endif; ?>
                        <?php if ($b['lang'] !== 'all'): ?><span class="text-muted"><i class="bi bi-translate"></i> <?= e(__('blang_' . $b['lang'])) ?></span><?php endif; ?>
                        <?php if ($b['starts_at'] || $b['ends_at']): ?><span class="text-muted"><i class="bi bi-calendar-event"></i> <?= $b['starts_at'] ? e(dt($b['starts_at'], 'd M y')) : '—' ?> → <?= $b['ends_at'] ? e(dt($b['ends_at'], 'd M y')) : '∞' ?></span><?php endif; ?>
                    </div>
                </div>
                <div class="sl-actions">
                    <?php if ($canEdit): ?>
                        <form method="post" action="<?= e(url('admin/banners/' . $bid . '/toggle')) ?>" class="d-inline"><?= csrf_field() ?>
                            <button class="btn btn-sm btn-outline-secondary" title="<?= e(__((int) $b['is_active'] ? 'pause' : 'resume')) ?>"><i class="bi <?= (int) $b['is_active'] ? 'bi-eye-slash' : 'bi-eye' ?>"></i></button>
                        </form>
                        <a class="btn btn-sm btn-outline-secondary" href="<?= e(url('admin/banners/' . $bid . '/edit')) ?>" title="<?= e(__('edit')) ?>"><i class="bi bi-pencil"></i></a>
                    <?php endif; ?>
                    <?php if (can('banners.delete')): ?>
                        <?= View::partial('partials/delete_button', ['action' => url('admin/banners/' . $bid . '/delete'), 'message' => __('confirm_delete_named', ['name' => Banner::title($b) ?: __('slider_untitled', ['n' => num($i + 1)])])]) ?>
                    <?php endif; ?>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<div class="card border-0 shadow-sm mt-3">
    <div class="card-body small">
        <div class="fw-semibold mb-1"><i class="bi bi-signpost-split text-brand"></i> <?= e(__('slider_where_title')) ?></div>
        <?php if ($slider['show_on'] !== 'none'): ?>
            <div class="mb-1"><i class="bi bi-check-circle-fill text-success"></i> <?= e(__('slider_where_main', ['page' => __('slider_show_' . $slider['show_on'])])) ?></div>
        <?php endif; ?>
        <div class="text-muted"><?= e(__('slider_where_builder')) ?><?php if (can('page_builder.view')): ?> <a href="<?= e(url('admin/builder')) ?>"><?= e(__('page_builder')) ?> →</a><?php endif; ?></div>
    </div>
</div>
