<?php /** Popups list + switches. Vars: $popups */
$now = date('Y-m-d H:i:s');
$on = static fn(string $k, bool $d): bool => (bool) setting($k, $d);
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <h1 class="h4 mb-0"><i class="bi bi-window-stack"></i> <?= e(__('popups')) ?></h1>
    <?php if (can('banners.create')): ?>
        <div class="d-flex gap-2">
            <a class="btn btn-outline-secondary btn-sm" href="<?= e(url('admin/popups/create?type=age')) ?>"><i class="bi bi-shield-lock"></i> <?= e(__('pop_add_age')) ?></a>
            <a class="btn btn-brand btn-sm" href="<?= e(url('admin/popups/create?type=promo')) ?>"><i class="bi bi-plus-lg"></i> <?= e(__('pop_add_promo')) ?></a>
        </div>
    <?php endif; ?>
</div>
<p class="text-muted small"><?= e(__('pop_intro')) ?></p>

<?php if (can('banners.edit')): ?>
<form method="post" action="<?= e(url('admin/popups/settings')) ?>" class="card border-0 shadow-sm mb-3">
    <?= csrf_field() ?>
    <div class="card-header bg-white fw-semibold"><i class="bi bi-sliders"></i> <?= e(__('pop_settings')) ?></div>
    <div class="card-body d-flex flex-wrap align-items-center gap-4">
        <div class="form-check form-switch"><input class="form-check-input" type="checkbox" role="switch" name="popups_enabled" value="1" id="pse" <?= $on('popups_enabled', true) ? 'checked' : '' ?>><label class="form-check-label" for="pse"><?= e(__('pop_set_enabled')) ?></label></div>
        <div class="form-check form-switch"><input class="form-check-input" type="checkbox" role="switch" name="popups_skip_checkout" value="1" id="psc" <?= $on('popups_skip_checkout', true) ? 'checked' : '' ?>><label class="form-check-label" for="psc"><?= e(__('pop_set_checkout')) ?></label></div>
        <div class="form-check form-switch"><input class="form-check-input" type="checkbox" role="switch" name="popups_skip_staff" value="1" id="pss" <?= $on('popups_skip_staff', false) ? 'checked' : '' ?>><label class="form-check-label" for="pss"><?= e(__('pop_set_staff')) ?></label></div>
        <button class="btn btn-brand btn-sm ms-auto"><i class="bi bi-check2"></i> <?= e(__('save')) ?></button>
    </div>
</form>
<?php endif; ?>

<div class="card border-0 shadow-sm">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0 small">
            <thead class="table-light"><tr>
                <th style="width: 110px"><?= e(__('image')) ?></th><th><?= e(__('name')) ?></th><th><?= e(__('pop_type')) ?></th><th><?= e(__('pop_show_on')) ?></th>
                <th><?= e(__('pop_when')) ?></th><th><?= e(__('schedule')) ?></th><th><?= e(__('status')) ?></th><th class="text-end"><?= e(__('actions')) ?></th>
            </tr></thead>
            <tbody>
            <?php if (!$popups): ?><tr><td colspan="8" class="text-center text-muted py-4"><?= e(__('pop_none')) ?></td></tr><?php endif; ?>
            <?php foreach ($popups as $p):
                $state = !(int) $p['is_active'] ? [__('inactive'), 'secondary']
                    : (($p['ends_at'] && $p['ends_at'] <= $now) ? [__('offer_expired'), 'dark'] : (($p['starts_at'] && $p['starts_at'] > $now) ? [__('offer_scheduled'), 'info'] : [__('active'), 'success']));
                $pid = (int) $p['id']; ?>
                <tr>
                    <td><?php if ($p['image']): ?><img src="<?= e(url($p['image'])) ?>" alt="" style="width: 96px; height: 54px; object-fit: cover; border-radius: 6px"><?php else: ?><span class="text-muted"><i class="bi <?= $p['type'] === 'age' ? 'bi-shield-lock' : 'bi-card-text' ?>"></i> <?= e(__('text_only')) ?></span><?php endif; ?></td>
                    <td><div class="fw-semibold"><?= e($p['name']) ?></div><?php if ($p['title']): ?><div class="text-muted text-truncate" style="max-width: 240px"><?= e($p['title']) ?></div><?php endif; ?></td>
                    <td><span class="badge <?= $p['type'] === 'age' ? 'text-bg-warning' : 'bg-info-subtle text-info-emphasis' ?>"><?= e(__('pop_type_' . $p['type'])) ?></span></td>
                    <td style="max-width: 240px"><?= e(Popup::placeLabel($p)) ?></td>
                    <td><?php if ($p['type'] === 'age'): ?><?= e(__('pop_age_remember_n', ['n' => num((int) $p['remember_days'])])) ?><?php else: ?><?= e(__('pop_trg_' . $p['trigger_type'])) ?><?= $p['trigger_type'] !== 'exit' ? ' · ' . e(num((int) $p['trigger_value'])) . ($p['trigger_type'] === 'scroll' ? '%' : 's') : '' ?><div class="text-muted"><?= e(__('pop_freq_' . $p['frequency'])) ?></div><?php endif; ?></td>
                    <td class="text-nowrap"><?= $p['starts_at'] ? e(dt($p['starts_at'], 'd M y')) : '—' ?> → <?= $p['ends_at'] ? e(dt($p['ends_at'], 'd M y')) : '∞' ?></td>
                    <td><span class="badge text-bg-<?= $state[1] ?>"><?= e($state[0]) ?></span></td>
                    <td class="text-end text-nowrap">
                        <a class="btn btn-sm btn-outline-secondary" href="<?= e(url('?popup_preview=' . $pid)) ?>" target="_blank" rel="noopener" data-no-modal title="<?= e(__('preview')) ?>"><i class="bi bi-play-circle"></i></a>
                        <?php if (can('banners.edit')): ?>
                            <form method="post" action="<?= e(url('admin/popups/' . $pid . '/toggle')) ?>" class="d-inline"><?= csrf_field() ?>
                                <button class="btn btn-sm btn-outline-secondary" title="<?= e(__((int) $p['is_active'] ? 'pause' : 'resume')) ?>"><i class="bi <?= (int) $p['is_active'] ? 'bi-eye-slash' : 'bi-eye' ?>"></i></button>
                            </form>
                            <a class="btn btn-sm btn-outline-secondary" href="<?= e(url('admin/popups/' . $pid . '/edit')) ?>" title="<?= e(__('edit')) ?>"><i class="bi bi-pencil"></i></a>
                        <?php endif; ?>
                        <?php if (can('banners.delete')): ?>
                            <?= View::partial('partials/delete_button', ['action' => url('admin/popups/' . $pid . '/delete'), 'message' => __('confirm_delete_named', ['name' => $p['name']])]) ?>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<p class="small text-muted mt-3"><i class="bi bi-info-circle"></i> <?= e(__('pop_help')) ?></p>
