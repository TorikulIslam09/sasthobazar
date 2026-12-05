<?php
declare(strict_types=1);

/** The logged-in staff member's own profile and password. */
class AdminProfileController extends Controller
{
    public function index(): void
    {
        $user = User::find((int) Auth::id());
        $this->view('admin/profile/index', [
            'title'  => __('my_profile'),
            'user'   => $user,
            'input'  => $user,
            'errors' => $_SESSION['_errors'] ?? [],
        ], 'admin');
        unset($_SESSION['_errors']);
    }

    public function update(): void
    {
        $user = User::find((int) Auth::id());
        $in = $this->postData();
        $errors = $this->validate($in, ['name' => 'required|max:150', 'phone' => 'phone', 'lang' => 'required|in:bn,en',
            'designation' => 'max:100', 'blood_group' => 'in:' . implode(',', IdCard::BLOOD_GROUPS)]);
        if (!isset($errors['phone']) && ($in['phone'] ?? '') !== '' && User::phoneExists($in['phone'], (int) $user['id'])) {
            $errors['phone'] = __('phone_taken');
        }
        // email = login + where order / password-reset emails go: changing it needs the current password
        $email = strtolower(trim((string) ($in['email'] ?? '')));
        $emailChanged = $email !== '' && $email !== strtolower((string) $user['email']);
        if ($emailChanged) {
            if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 191) {
                $errors['email'] = __('v_email');
            } elseif (User::emailExists($email, (int) $user['id'])) {
                $errors['email'] = __('email_taken');
            } elseif (!password_verify((string) ($in['email_password'] ?? ''), (string) $user['password_hash'])) {
                $errors['email_password'] = __('wrong_current_password');
            }
        }
        $avatar = Upload::files('avatar')[0] ?? null;
        if ($avatar && ($err = Upload::validateImage($avatar, Upload::AVATAR_MAX_BYTES))) {
            $errors['avatar'] = $err;
        }
        if ($errors) {
            $_SESSION['_errors'] = $errors;
            flash('error', __('form_has_errors'));
            redirect('admin/profile');
        }
        $set = [
            'name'  => $in['name'],
            'phone' => ($in['phone'] ?? '') !== '' ? Auth::normalizePhone($in['phone']) : null,
            'lang'  => $in['lang'],
            'blood_group' => in_array($in['blood_group'] ?? '', IdCard::BLOOD_GROUPS, true) ? $in['blood_group'] : null,
        ];
        if ($user['user_type'] === 'super_admin') { // employees get their job title from the admin (Employees → Edit)
            $set['designation'] = trim((string) ($in['designation'] ?? '')) ?: null;
        }
        if ($emailChanged) {
            $set['email'] = $email;
            Audit::log('profile.email', 'users', (int) $user['id'], ['email' => $user['email']], ['email' => $email]);
        }
        if ($avatar) {
            $set['avatar'] = Upload::storeAvatar($avatar);
        } elseif (!empty($in['remove_avatar'])) {
            $set['avatar'] = null;
        }
        User::updateById((int) $user['id'], $set);
        if (array_key_exists('avatar', $set) && $user['avatar']) {
            Upload::delete($user['avatar']);
        }
        $_SESSION['lang'] = $in['lang'];
        flash('success', __('profile_saved'));
        redirect('admin/profile');
    }

    public function password(): void
    {
        if (Auth::viewingAs()) { // "view as": the admin may look, not change the password
            flash('error', __('va_no_password'));
            back();
        }
        $user = User::find((int) Auth::id());
        $in = $this->postData();
        $errors = $this->validate($in, ['current_password' => 'required', 'password' => 'required|min:8|max:72|confirmed']);
        if (!isset($errors['current_password']) && !password_verify($in['current_password'], $user['password_hash'])) {
            $errors['current_password'] = __('wrong_current_password');
        }
        if (!$errors && password_verify($in['password'], $user['password_hash'])) {
            $errors['password'] = __('password_same');
        }
        if ($errors) {
            $_SESSION['_errors'] = $errors;
            redirect('admin/profile');
        }
        $hash = password_hash($in['password'], PASSWORD_DEFAULT);
        User::updateById((int) $user['id'], ['password_hash' => $hash]);
        Auth::refreshPasswordFingerprint($hash); // keep this session, log out all others
        flash('success', __('password_changed'));
        redirect('admin/profile');
    }
}
