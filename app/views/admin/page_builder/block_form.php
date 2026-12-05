<?php
/** Built-in block (Home / Store): title, devices, schedule, on / off. Vars: $s (row), $key (block key), $style */
$page = $s['page_key'];
$dt = static fn(?string $v) => $v ? date('Y-m-d\TH:i', strtotime($v)) : '';
?>
<div class="mb-3">
    <a href="<?= e(url('admin/page-builder?page=' . rawurlencode($page))) ?>" class="small text-decoration-none"><i class="bi bi-arrow-left"></i> <?= e(__('page_builder')) ?> · <?= e(__('pb_page_' . $page)) ?></a>
    <h1 class="h4 mb-0"><i class="bi <?= e(PageBlocks::icon($page, $key)) ?>"></i> <?= e(PageBlocks::label($page, $key)) ?> <span class="badge text-bg-info align-middle fs-6"><?= e(__('pb_builtin')) ?></span></h1>
</div>
<form method="post" action="<?= e(url('admin/page-builder/' . (int) $s['id'])) ?>" id="pbForm" style="max-width:820px">
    <?= csrf_field() ?>
    <?php $back = (string) ($_GET['back'] ?? ''); if ($back !== '' && str_starts_with($back, '/') && !str_starts_with($back, '//')): ?><input type="hidden" name="back" value="<?= e($back) ?>"><?php endif; ?>
    <div class="card border-0 shadow-sm mb-3">
        <div class="card-body row g-3">
            <div class="col-12"><div class="alert alert-light border small mb-0"><i class="bi bi-info-circle"></i> <?= e(__('pb_block_help')) ?></div></div>
            <div class="col-md-6">
                <label class="form-label" for="tbn"><?= e(__('pb_heading')) ?> (বাংলা)</label>
                <input class="form-control" id="tbn" name="title_bn" value="<?= e((string) $s['title_bn']) ?>" maxlength="200" placeholder="<?= e(__('pb_block_title_ph')) ?>">
            </div>
            <div class="col-md-6">
                <label class="form-label" for="ten"><?= e(__('pb_heading')) ?> (English)</label>
                <input class="form-control" id="ten" name="title_en" value="<?= e((string) $s['title_en']) ?>" maxlength="200" placeholder="<?= e(__('pb_block_title_ph')) ?>">
            </div>
            <div class="col-md-4">
                <label class="form-label" for="sso"><?= e(__('pb_show_on')) ?></label>
                <select class="form-select" id="sso" name="show_on">
                    <?php foreach (['all', 'desktop', 'mobile'] as $o): ?><option value="<?= $o ?>" <?= ($style['show_on'] ?? 'all') === $o ? 'selected' : '' ?>><?= e(__('pb_show_' . $o)) ?></option><?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-4">
                <label class="form-label" for="sa"><?= e(__('pb_starts')) ?></label>
                <input class="form-control" type="datetime-local" id="sa" name="starts_at" value="<?= e($dt($s['starts_at'])) ?>">
            </div>
            <div class="col-md-4">
                <label class="form-label" for="ea"><?= e(__('pb_ends')) ?></label>
                <input class="form-control" type="datetime-local" id="ea" name="ends_at" value="<?= e($dt($s['ends_at'])) ?>">
            </div>
            <div class="col-12">
                <div class="form-check form-switch">
                    <input class="form-check-input" type="checkbox" role="switch" id="ia" name="is_active" value="1" <?= (int) $s['is_active'] ? 'checked' : '' ?>>
                    <label class="form-check-label" for="ia"><?= e(__('pb_visible')) ?></label>
                </div>
            </div>
            <?php $where = PageBlocks::whereToEdit($page, $key); if ($where): ?>
                <div class="col-12 small"><i class="bi bi-pencil-square"></i> <?= e(__('pb_block_content_in')) ?> <a href="<?= e(url($where[0])) ?>"><?= e($where[1]) ?></a></div>
            <?php endif; ?>
        </div>
        <div class="card-footer bg-white d-flex gap-2 justify-content-end">
            <a class="btn btn-outline-secondary" href="<?= e(url('admin/page-builder?page=' . rawurlencode($page))) ?>"><?= e(__('cancel')) ?></a>
            <button class="btn btn-brand"><i class="bi bi-check2"></i> <?= e(__('save')) ?></button>
        </div>
    </div>
</form>

<?= View::partial('admin/partials/live_preview', [
    'form'     => '#pbForm',
    'endpoint' => url('admin/page-builder/preview'),
    'modes'    => ['page' => __('lp_mode_page')],
    'extra'    => ['_pv_id' => (int) $s['id'], 'page_key' => $s['page_key'], 'position' => $s['position']],
    'kind'     => 'section',
]) ?>
