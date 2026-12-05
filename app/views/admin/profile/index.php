<?php
/** My profile + change password. Vars: $user, $input, $errors */
$cls = static fn(string $k) => 'form-control' . (isset($errors[$k]) ? ' is-invalid' : '');
$err = static fn(string $k) => View::partial('partials/field_error', ['errors' => $errors, 'field' => $k]);
?>
<h1 class="h4 mb-3"><i class="bi bi-person-gear"></i> <?= e(__('my_profile')) ?></h1>

<?php $hasPhoto = IdCard::ready($user); ?>
<div class="card border-0 shadow-sm mb-3 overflow-hidden">
    <div class="card-body d-flex flex-wrap align-items-center gap-3" style="background: linear-gradient(110deg, #e6f5f3, #ffffff 60%)">
        <span class="d-inline-grid rounded-3 text-white flex-shrink-0" style="width:52px;height:52px;place-items:center;font-size:26px;background:linear-gradient(140deg,#0b5f5c,#19b3a6)"><i class="bi bi-person-vcard"></i></span>
        <div class="flex-grow-1" style="min-width: 220px">
            <div class="fw-semibold"><?= e(__('idc_title')) ?> <span class="badge bg-light text-secondary border ms-1"><?= e(IdCard::number($user)) ?></span></div>
            <div class="small text-muted"><?= e(__($hasPhoto ? 'idc_ready_help' : 'idc_need_photo_mine')) ?></div>
        </div>
        <?php if ($hasPhoto): ?>
            <a class="btn btn-success" href="<?= e(url('admin/profile/id-card')) ?>"><i class="bi bi-person-vcard"></i> <?= e(__('idc_open')) ?></a>
        <?php else: ?>
            <label class="btn btn-outline-success mb-0" for="avatar"><i class="bi bi-camera"></i> <?= e(__('idc_add_photo')) ?></label>
        <?php endif; ?>
    </div>
</div>

<div class="row g-3">
    <div class="col-lg-6">
        <form method="post" action="<?= e(url('admin/profile')) ?>" class="card border-0 shadow-sm h-100" enctype="multipart/form-data" novalidate>
            <?= csrf_field() ?>
            <div class="card-header bg-white fw-semibold"><?= e(__('my_profile')) ?></div>
            <div class="card-body">
                <div class="d-flex align-items-center gap-3 mb-3">
                    <span class="rounded-circle overflow-hidden d-inline-grid flex-shrink-0 bg-light text-secondary border" style="width:76px;height:76px;place-items:center;font-size:34px" data-img-preview-for="avatar">
                        <?php if (!empty($user['avatar'])): ?><img src="<?= e(url($user['avatar'])) ?>" alt="" style="width:100%;height:100%;object-fit:cover"><?php else: ?><i class="bi bi-person"></i><?php endif; ?>
                    </span>
                    <div class="flex-grow-1">
                        <label class="form-label mb-1" for="avatar"><?= e(__('profile_photo')) ?></label>
                        <input class="<?= $cls('avatar') ?> form-control-sm" type="file" id="avatar" name="avatar" accept="image/jpeg,image/png,image/webp" data-img-shrink="1200">
                        <div class="form-text"><?= e(__('avatar_rules')) ?></div>
                        <?= $err('avatar') ?>
                        <?php if (!empty($user['avatar'])): ?>
                            <div class="form-check mt-1">
                                <input class="form-check-input" type="checkbox" name="remove_avatar" value="1" id="rmAvatar">
                                <label class="form-check-label small" for="rmAvatar"><?= e(__('remove_image')) ?></label>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="mb-3">
                    <label class="form-label" for="name"><?= e(__('name')) ?></label>
                    <input class="<?= $cls('name') ?>" id="name" name="name" maxlength="150" value="<?= e($input['name']) ?>" required>
                    <?= $err('name') ?>
                </div>
                <div class="mb-3">
                    <label class="form-label" for="pemail"><?= e(__('email')) ?></label>
                    <input class="<?= $cls('email') ?>" type="email" id="pemail" name="email" maxlength="191" value="<?= e($input['email'] ?? '') ?>" autocomplete="email" data-orig="<?= e((string) $user['email']) ?>">
                    <?= $err('email') ?>
                    <div class="form-text"><?= e(__('profile_email_help')) ?></div>
                </div>
                <div class="mb-3">
                    <label class="form-label" for="pemailpw"><?= e(__('profile_email_pw')) ?></label>
                    <input class="<?= $cls('email_password') ?>" type="password" id="pemailpw" name="email_password" autocomplete="current-password">
                    <?= $err('email_password') ?>
                </div>
                <div class="mb-3">
                    <label class="form-label" for="phone"><?= e(__('phone_optional')) ?></label>
                    <input class="<?= $cls('phone') ?>" id="phone" name="phone" inputmode="tel" value="<?= e($input['phone']) ?>">
                    <?= $err('phone') ?>
                </div>
                <div class="row g-2 mb-3">
                    <div class="col-sm-7">
                        <label class="form-label" for="designation"><?= e(__('designation')) ?></label>
                        <?php if ($user['user_type'] === 'super_admin'): ?>
                            <input class="<?= $cls('designation') ?>" id="designation" name="designation" maxlength="100" value="<?= e($input['designation'] ?? '') ?>" placeholder="<?= e(__('designation_ph')) ?>">
                            <?= $err('designation') ?>
                        <?php else: ?>
                            <input class="form-control" id="designation" value="<?= e($user['designation'] ?: '—') ?>" disabled>
                            <div class="form-text"><?= e(__('designation_by_admin')) ?></div>
                        <?php endif; ?>
                    </div>
                    <div class="col-sm-5">
                        <label class="form-label" for="blood_group"><?= e(__('blood_group')) ?></label>
                        <select class="<?= 'form-select' . (isset($errors['blood_group']) ? ' is-invalid' : '') ?>" id="blood_group" name="blood_group">
                <option value=""><?= e(__('idc_blood_unknown')) ?></option>
                <?php foreach (IdCard::BLOOD_GROUPS as $bg): ?><option value="<?= e($bg) ?>" <?= (string) ($input['blood_group'] ?? '') === $bg ? 'selected' : '' ?>><?= e($bg) ?></option><?php endforeach; ?>
            </select>
                        <?= $err('blood_group') ?>
                    </div>
                </div>
                <div class="mb-3">
                    <label class="form-label" for="lang"><?= e(__('preferred_language')) ?></label>
                    <select class="form-select" id="lang" name="lang">
                        <option value="bn" <?= $user['lang'] === 'bn' ? 'selected' : '' ?>><?= e(__('bangla')) ?></option>
                        <option value="en" <?= $user['lang'] === 'en' ? 'selected' : '' ?>><?= e(__('english')) ?></option>
                    </select>
                </div>
                <div class="small text-muted"><?= e(__('role')) ?>: <strong><?= e(Auth::roleName()) ?></strong> · <?= e(__('last_login')) ?>: <?= e(dt($user['last_login_at'])) ?></div>
            </div>
            <div class="card-footer bg-white"><button class="btn btn-brand"><?= e(__('save')) ?></button></div>
        </form>
    </div>
    <div class="col-lg-6">
        <form method="post" action="<?= e(url('admin/profile/password')) ?>" class="card border-0 shadow-sm h-100" novalidate>
            <?= csrf_field() ?>
            <input type="text" name="username" value="<?= e((string) ($user['email'] ?: $user['phone'])) ?>" autocomplete="username" hidden aria-hidden="true" tabindex="-1" readonly> <?php /* lets the browser replace its saved (old) password */ ?>
            <div class="card-header bg-white fw-semibold"><?= e(__('change_password')) ?></div>
            <div class="card-body">
                <div class="mb-3">
                    <label class="form-label" for="current_password"><?= e(__('current_password')) ?></label>
                    <input class="<?= $cls('current_password') ?>" type="password" id="current_password" name="current_password" autocomplete="current-password" required>
                    <?= $err('current_password') ?>
                </div>
                <div class="mb-3">
                    <label class="form-label" for="password"><?= e(__('new_password')) ?></label>
                    <input class="<?= $cls('password') ?>" type="password" id="password" name="password" minlength="8" maxlength="72" autocomplete="new-password" required>
                    <?= $err('password') ?>
                </div>
                <div class="mb-3">
                    <label class="form-label" for="password_confirmation"><?= e(__('confirm_password')) ?></label>
                    <input class="form-control" type="password" id="password_confirmation" name="password_confirmation" minlength="8" maxlength="72" autocomplete="new-password" required>
                </div>
            </div>
            <div class="card-footer bg-white"><button class="btn btn-warning"><i class="bi bi-key"></i> <?= e(__('change_password')) ?></button></div>
        </form>
    </div>
</div>
