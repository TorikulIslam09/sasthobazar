<?php
declare(strict_types=1);

/** Vendor panel → Shop profile → my seller ID card: photo + blood group, and the printable card. */
class VendorIdCardController extends VendorBaseController
{
    public function show(): void
    {
        $this->vendor();
        $u = User::find((int) Auth::id());
        AdminIdCardController::render($u, true, 'vendor-panel/profile', 'vendor-panel/profile#idcard');
    }

    /** Owner's photo (falls back to the shop logo on the card) and blood group. */
    public function save(): void
    {
        $this->vendor();
        $u = User::find((int) Auth::id());
        $in = $this->postData();
        $errors = $this->validate($in, ['blood_group' => 'in:' . implode(',', IdCard::BLOOD_GROUPS)]);
        $photo = Upload::files('avatar')[0] ?? null;
        if ($photo && ($err = Upload::validateImage($photo, Upload::AVATAR_MAX_BYTES))) {
            $errors['avatar'] = $err;
        }
        if ($errors) {
            $_SESSION['_errors'] = $errors;
            flash('error', __('form_has_errors'));
            redirect('vendor-panel/profile#idcard');
        }
        $set = ['blood_group' => in_array($in['blood_group'] ?? '', IdCard::BLOOD_GROUPS, true) ? $in['blood_group'] : null];
        if ($photo) {
            $set['avatar'] = Upload::storeAvatar($photo);
        } elseif (!empty($in['remove_avatar'])) {
            $set['avatar'] = null;
        }
        User::updateById((int) $u['id'], $set);
        if (array_key_exists('avatar', $set) && $u['avatar']) {
            Upload::delete($u['avatar']);
        }
        flash('success', __('profile_saved'));
        redirect('vendor-panel/profile#idcard');
    }
}
