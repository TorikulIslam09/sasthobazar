<?php
/** Popup form. Vars: $popup (null = new), $input, $errors, $categories (tree rows with depth) */
$err = static fn(string $f) => isset($errors[$f]) ? '<div class="invalid-feedback d-block">' . e($errors[$f]) . '</div>' : '';
$cls = static fn(string $f, string $base = 'form-control') => $base . (isset($errors[$f]) ? ' is-invalid' : '');
$val = static fn(string $f) => is_scalar($input[$f] ?? null) ? (string) $input[$f] : '';
$action = $popup ? url('admin/popups/' . (int) $popup['id']) : url('admin/popups');
$sel = static function (string $name, array $options, string $prefix) use ($val, $cls): string {
    $h = '<select class="' . $cls($name, 'form-select') . '" id="f_' . $name . '" name="' . $name . '">';
    foreach ($options as $o) {
        $h .= '<option value="' . e($o) . '"' . ($val($name) === $o ? ' selected' : '') . '>' . e(__($prefix . $o)) . '</option>';
    }
    return $h . '</select>';
};
$picked = $input['category_ids'] ?? [];
$isAge = $val('type') === 'age';
?>
<div class="d-flex justify-content-between align-items-center mb-3">
    <h1 class="h4 mb-0"><i class="bi <?= $isAge ? 'bi-shield-lock' : 'bi-window-stack' ?>"></i> <?= e($title) ?></h1>
    <a class="btn btn-outline-secondary btn-sm" href="<?= e(url('admin/popups')) ?>"><i class="bi bi-arrow-left"></i> <?= e(__('back')) ?></a>
</div>
<form method="post" action="<?= e($action) ?>" enctype="multipart/form-data" novalidate>
    <?= csrf_field() ?>
    <div class="card border-0 shadow-sm mb-3">
        <div class="card-header bg-white fw-semibold"><i class="bi bi-card-heading"></i> <?= e(__('pop_sec_content')) ?></div>
        <div class="card-body row g-3">
            <div class="col-md-5">
                <label class="form-label" for="f_name"><?= e(__('pop_name')) ?> *</label>
                <input class="<?= $cls('name') ?>" id="f_name" name="name" value="<?= e($val('name')) ?>" maxlength="150" placeholder="<?= e(__('pop_name_ph')) ?>">
                <div class="form-text"><?= e(__('pop_name_help')) ?></div>
                <?= $err('name') ?>
            </div>
            <div class="col-6 col-md-4">
                <label class="form-label" for="f_type"><?= e(__('pop_type')) ?> *</label>
                <?= $sel('type', Popup::TYPES, 'pop_type_') ?>
                <?= $err('type') ?>
            </div>
            <div class="col-6 col-md-3">
                <label class="form-label" for="f_lang"><?= e(__('language')) ?></label>
                <?= $sel('lang', Popup::LANGS, 'blang_') ?>
            </div>

            <div class="col-12" data-show-when="type:age"><div class="alert alert-warning small mb-0"><i class="bi bi-shield-lock"></i> <?= e(__('pop_age_note')) ?></div></div>

            <div class="col-md-6">
                <label class="form-label" for="f_title"><?= e(__('title_en')) ?></label>
                <input class="<?= $cls('title') ?>" id="f_title" name="title" value="<?= e($val('title')) ?>" maxlength="200">
                <?= $err('title') ?>
            </div>
            <div class="col-md-6">
                <label class="form-label" for="f_title_bn"><?= e(__('title_bn')) ?></label>
                <input class="<?= $cls('title_bn') ?>" id="f_title_bn" name="title_bn" value="<?= e($val('title_bn')) ?>" maxlength="200" lang="bn">
                <?= $err('title_bn') ?>
            </div>
            <div class="col-md-6">
                <label class="form-label" for="f_body"><?= e(__('pop_body_en')) ?></label>
                <textarea class="<?= $cls('body') ?>" id="f_body" name="body" rows="3" maxlength="2000"><?= e($val('body')) ?></textarea>
                <?= $err('body') ?>
            </div>
            <div class="col-md-6">
                <label class="form-label" for="f_body_bn"><?= e(__('pop_body_bn')) ?></label>
                <textarea class="<?= $cls('body_bn') ?>" id="f_body_bn" name="body_bn" rows="3" maxlength="2000" lang="bn"><?= e($val('body_bn')) ?></textarea>
                <?= $err('body_bn') ?>
            </div>
            <div class="col-12" data-show-when="type:age"><div class="form-text mt-0"><?= e(__('pop_age_text_help')) ?></div></div>

            <div class="col-md-6">
                <label class="form-label" for="f_image"><?= e(__('pop_image')) ?></label>
                <input class="<?= $cls('image') ?>" type="file" id="f_image" name="image" accept="image/jpeg,image/png,image/webp,image/gif">
                <div class="form-text"><?= e(__('pop_image_help')) ?></div>
                <?= $err('image') ?>
                <?php if (!empty($popup['image'])): ?>
                    <div class="d-flex align-items-center gap-2 mt-2">
                        <img src="<?= e(url($popup['image'])) ?>" alt="" style="height: 70px; border-radius: 6px">
                        <div class="form-check"><input class="form-check-input" type="checkbox" name="remove_image" value="1" id="ri"><label class="form-check-label small" for="ri"><?= e(__('remove')) ?></label></div>
                    </div>
                <?php endif; ?>
            </div>
            <div class="col-md-6">
                <label class="form-label" for="f_link_url"><span data-show-when="type:promo"><?= e(__('link_url')) ?></span><span data-show-when="type:age"><?= e(__('pop_no_url')) ?></span></label>
                <input class="<?= $cls('link_url') ?>" id="f_link_url" name="link_url" value="<?= e($val('link_url')) ?>" maxlength="255" placeholder="offers">
                <div class="form-text" data-show-when="type:promo"><?= e(__('banner_link_help')) ?></div>
                <div class="form-text" data-show-when="type:age"><?= e(__('pop_no_url_help')) ?></div>
                <?= $err('link_url') ?>
            </div>
            <div class="col-6 col-md-3" data-show-when="type:promo">
                <label class="form-label" for="f_button_text"><?= e(__('pop_button_en')) ?></label>
                <input class="<?= $cls('button_text') ?>" id="f_button_text" name="button_text" value="<?= e($val('button_text')) ?>" maxlength="60" placeholder="Shop now">
                <?= $err('button_text') ?>
            </div>
            <div class="col-6 col-md-3" data-show-when="type:promo">
                <label class="form-label" for="f_button_text_bn"><?= e(__('pop_button_bn')) ?></label>
                <input class="<?= $cls('button_text_bn') ?>" id="f_button_text_bn" name="button_text_bn" value="<?= e($val('button_text_bn')) ?>" maxlength="60" lang="bn">
                <?= $err('button_text_bn') ?>
            </div>
            <div class="col-6 col-md-3" data-show-when="type:age">
                <label class="form-label" for="f_min_age"><?= e(__('pop_min_age')) ?></label>
                <input class="<?= $cls('min_age') ?>" id="f_min_age" name="min_age" value="<?= e($val('min_age')) ?>" inputmode="numeric">
                <?= $err('min_age') ?>
            </div>
            <div class="col-6 col-md-3" data-show-when="type:age">
                <label class="form-label" for="f_remember_days"><?= e(__('pop_remember_days')) ?></label>
                <input class="<?= $cls('remember_days') ?>" id="f_remember_days" name="remember_days" value="<?= e($val('remember_days')) ?>" inputmode="numeric">
                <div class="form-text"><?= e(__('pop_remember_help')) ?></div>
                <?= $err('remember_days') ?>
            </div>
        </div>
    </div>

    <div class="card border-0 shadow-sm mb-3">
        <div class="card-header bg-white fw-semibold"><i class="bi bi-geo-alt"></i> <?= e(__('pop_sec_where')) ?></div>
        <div class="card-body row g-3">
            <div class="col-md-4">
                <label class="form-label" for="f_show_on"><?= e(__('pop_show_on')) ?> *</label>
                <?= $sel('show_on', Popup::SHOW_ON, 'pop_on_') ?>
                <?= $err('show_on') ?>
            </div>
            <div class="col-6 col-md-4" data-show-when="type:promo">
                <label class="form-label" for="f_device"><?= e(__('pop_device')) ?></label>
                <?= $sel('device', Popup::DEVICES, 'pop_dev_') ?>
            </div>
            <div class="col-6 col-md-4">
                <label class="form-label" for="f_sort_order"><?= e(__('sort_order')) ?></label>
                <input class="<?= $cls('sort_order') ?>" id="f_sort_order" name="sort_order" value="<?= e($val('sort_order')) ?>" inputmode="numeric">
                <div class="form-text"><?= e(__('pop_sort_help')) ?></div>
                <?= $err('sort_order') ?>
            </div>
            <div class="col-12" data-show-when="show_on:categories">
                <label class="form-label"><?= e(__('pop_categories')) ?> *</label>
                <div class="border rounded p-2" style="max-height: 240px; overflow: auto">
                    <?php foreach ($categories as $c): $cid = (int) $c['id']; ?>
                        <div class="form-check" style="margin-left: <?= (int) $c['depth'] * 20 ?>px">
                            <input class="form-check-input" type="checkbox" name="category_ids[]" value="<?= $cid ?>" id="pc<?= $cid ?>" <?= in_array($cid, $picked, true) ? 'checked' : '' ?>>
                            <label class="form-check-label<?= (int) $c['depth'] === 0 ? ' fw-semibold' : '' ?>" for="pc<?= $cid ?>"><?= e(Category::label($c)) ?></label>
                        </div>
                    <?php endforeach; ?>
                </div>
                <div class="form-text"><?= e(__('pop_categories_help')) ?></div>
                <?= $err('category_ids') ?>
            </div>
            <div class="col-12" data-show-when="show_on:pages">
                <label class="form-label" for="f_paths"><?= e(__('pop_paths')) ?> *</label>
                <textarea class="<?= $cls('paths') ?>" id="f_paths" name="paths" rows="3" maxlength="2000" placeholder="offers&#10;page/about-us&#10;product/napa*"><?= e($val('paths')) ?></textarea>
                <div class="form-text"><?= e(__('pop_paths_help')) ?></div>
                <?= $err('paths') ?>
            </div>
        </div>
    </div>

    <div class="card border-0 shadow-sm mb-3">
        <div class="card-header bg-white fw-semibold"><i class="bi bi-magic"></i> <?= e(__('pop_sec_behaviour')) ?></div>
        <div class="card-body row g-3">
            <div class="col-6 col-md-3" data-show-when="type:promo">
                <label class="form-label" for="f_trigger_type"><?= e(__('pop_trigger')) ?></label>
                <?= $sel('trigger_type', Popup::TRIGGERS, 'pop_trg_') ?>
            </div>
            <div class="col-6 col-md-3" data-show-when="type:promo">
                <label class="form-label" for="f_trigger_value"><?= e(__('pop_trigger_value')) ?></label>
                <input class="<?= $cls('trigger_value') ?>" id="f_trigger_value" name="trigger_value" value="<?= e($val('trigger_value')) ?>" inputmode="numeric">
                <div class="form-text"><?= e(__('pop_trigger_help')) ?></div>
                <?= $err('trigger_value') ?>
            </div>
            <div class="col-6 col-md-3" data-show-when="type:promo">
                <label class="form-label" for="f_frequency"><?= e(__('pop_frequency')) ?></label>
                <?= $sel('frequency', Popup::FREQUENCIES, 'pop_freq_') ?>
            </div>
            <div class="col-6 col-md-3" data-show-when="type:promo">
                <label class="form-label" for="f_layout"><?= e(__('pop_layout')) ?></label>
                <?= $sel('layout', Popup::LAYOUTS, 'pop_lay_') ?>
            </div>
            <div class="col-6 col-md-3">
                <label class="form-label" for="f_size"><?= e(__('pop_size')) ?></label>
                <?= $sel('size', Popup::SIZES, 'pop_size_') ?>
            </div>
            <div class="col-6 col-md-3">
                <label class="form-label" for="f_animation"><?= e(__('pop_animation')) ?></label>
                <?= $sel('animation', Popup::ANIMATIONS, 'pop_anim_') ?>
            </div>
            <div class="col-6 col-md-3">
                <label class="form-label" for="f_starts_at"><?= e(__('coupon_starts')) ?></label>
                <input class="<?= $cls('starts_at') ?>" type="datetime-local" id="f_starts_at" name="starts_at" value="<?= e($val('starts_at')) ?>">
                <?= $err('starts_at') ?>
            </div>
            <div class="col-6 col-md-3">
                <label class="form-label" for="f_ends_at"><?= e(__('coupon_ends')) ?></label>
                <input class="<?= $cls('ends_at') ?>" type="datetime-local" id="f_ends_at" name="ends_at" value="<?= e($val('ends_at')) ?>">
                <?= $err('ends_at') ?>
            </div>
            <div class="col-12">
                <div class="form-check form-switch"><input class="form-check-input" type="checkbox" role="switch" name="is_active" value="1" id="ia" <?= $val('is_active') ? 'checked' : '' ?>><label class="form-check-label" for="ia"><?= e(__('active')) ?></label></div>
            </div>
        </div>
        <div class="card-footer bg-white d-flex gap-2">
            <button class="btn btn-brand"><i class="bi bi-check2"></i> <?= e(__('save')) ?></button>
            <a class="btn btn-outline-secondary" href="<?= e(url('admin/popups')) ?>"><?= e(__('cancel')) ?></a>
            <?php if ($popup): ?><a class="btn btn-outline-secondary ms-auto" href="<?= e(url('?popup_preview=' . (int) $popup['id'])) ?>" target="_blank" rel="noopener" data-no-modal><i class="bi bi-play-circle"></i> <?= e(__('preview')) ?></a><?php endif; ?>
        </div>
    </div>
</form>
