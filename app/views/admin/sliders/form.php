<?php
/** Slider settings form. Vars: $slider (null = new), $input, $errors */
$err = static fn(string $f) => isset($errors[$f]) ? '<div class="invalid-feedback d-block">' . e($errors[$f]) . '</div>' : '';
$cls = static fn(string $f, string $base = 'form-control') => $base . (isset($errors[$f]) ? ' is-invalid' : '');
$val = static fn(string $f) => (string) ($input[$f] ?? '');
$back = $slider ? url('admin/sliders/' . (int) $slider['id']) : url('admin/sliders');
?>
<div class="d-flex justify-content-between align-items-center mb-3">
    <h1 class="h4 mb-0"><i class="bi bi-collection-play"></i> <?= e($title) ?></h1>
    <a class="btn btn-outline-secondary btn-sm" href="<?= e($back) ?>"><i class="bi bi-arrow-left"></i> <?= e(__('back')) ?></a>
</div>
<form method="post" action="<?= e($slider ? url('admin/sliders/' . (int) $slider['id']) : url('admin/sliders')) ?>" class="card border-0 shadow-sm" style="max-width: 760px" novalidate>
    <?= csrf_field() ?>
    <div class="card-body row g-3">
        <div class="col-md-8">
            <label class="form-label" for="sn"><?= e(__('slider_name')) ?> *</label>
            <input class="<?= $cls('name') ?>" id="sn" name="name" value="<?= e($val('name')) ?>" maxlength="120" required placeholder="<?= e(__('slider_name_ph')) ?>" autofocus>
            <?= $err('name') ?>
        </div>
        <div class="col-md-4">
            <label class="form-label" for="so"><?= e(__('sort_order')) ?></label>
            <input class="<?= $cls('sort_order') ?>" id="so" name="sort_order" value="<?= e($val('sort_order')) ?>" inputmode="numeric">
            <?= $err('sort_order') ?>
        </div>
        <div class="col-12">
            <label class="form-label" for="nt"><?= e(__('slider_note')) ?></label>
            <input class="<?= $cls('note') ?>" id="nt" name="note" value="<?= e($val('note')) ?>" maxlength="255" placeholder="<?= e(__('slider_note_ph')) ?>">
            <?= $err('note') ?>
        </div>
        <div class="col-12">
            <div class="form-label"><?= e(__('slider_show_on')) ?></div>
            <div class="row g-2">
                <?php foreach (Slider::SHOW_ON as $o): ?>
                    <div class="col-md-4">
                        <label class="sl-opt">
                            <input class="form-check-input" type="radio" name="show_on" value="<?= $o ?>" <?= $val('show_on') === $o ? 'checked' : '' ?>>
                            <span><b><?= e(__('slider_show_' . $o)) ?></b><small><?= e(__('slider_show_' . $o . '_help')) ?></small></span>
                        </label>
                    </div>
                <?php endforeach; ?>
            </div>
            <?= $err('show_on') ?>
        </div>
        <div class="col-12">
            <div class="form-check form-switch"><input class="form-check-input" type="checkbox" role="switch" name="is_active" value="1" id="ia" <?= $val('is_active') ? 'checked' : '' ?>><label class="form-check-label" for="ia"><?= e(__('slider_active')) ?></label></div>
        </div>
    </div>
    <div class="card-footer bg-white d-flex gap-2">
        <button class="btn btn-brand"><i class="bi bi-check2"></i> <?= e(__($slider ? 'save' : 'slider_create_next')) ?></button>
        <a class="btn btn-outline-secondary" href="<?= e($back) ?>"><?= e(__('cancel')) ?></a>
    </div>
</form>
