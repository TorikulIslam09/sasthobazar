<?php
declare(strict_types=1);

/**
 * Contact form on the Contact page (POST /contact): name, email, phone, message.
 * Saved in contact_messages (Admin → Contact messages), the visitor gets a confirmation email,
 * the shop's contact email gets a copy and staff get an in-app notification.
 * Spam protection: CSRF, a hidden honeypot field, a minimum fill-in time and 5 messages / hour per IP.
 */
class ContactController extends Controller
{
    private const PER_HOUR = 5;
    private const MIN_SECONDS = 3; // humans need longer than this to fill in the form
    private const BACK = 'page/contact-us';

    public function send(): void
    {
        $in = [
            'name'    => trim(mb_substr(Helpers::str('name'), 0, 100)),
            'email'   => mb_strtolower(trim(mb_substr(Helpers::str('email'), 0, 190))),
            'phone'   => Auth::normalizePhone(Helpers::str('phone')),
            'message' => trim(mb_substr((string) ($_POST['message'] ?? ''), 0, 3000)),
        ];
        $back = static fn() => redirect(self::BACK . '#contact-form');

        // bots: the hidden "website" field is filled, or the form came back too fast → pretend it worked
        $started = (int) ($_POST['_t'] ?? 0);
        if (Helpers::str('website') !== '' || ($started > 0 && time() - $started < self::MIN_SECONDS)) {
            flash('success', __('contact_sent', ['email' => $in['email']]));
            $back();
        }

        $errors = [];
        if (mb_strlen($in['name']) < 2) {
            $errors['name'] = __('contact_err_name');
        }
        if (!filter_var($in['email'], FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = __('contact_err_email');
        }
        if (!Auth::isValidBdPhone($in['phone'])) {
            $errors['phone'] = __('contact_err_phone');
        }
        if (mb_strlen($in['message']) < 10) {
            $errors['message'] = __('contact_err_message');
        }
        if ($errors) {
            $_SESSION['_errors'] = $errors;
            Helpers::setOld(['name' => $in['name'], 'email' => $in['email'], 'phone' => Helpers::str('phone'), 'message' => $in['message']]);
            flash('error', __('form_has_errors'));
            $back();
        }

        $key = 'contact:' . ($_SERVER['REMOTE_ADDR'] ?? 'x');
        if (RateLimiter::tooMany($key, self::PER_HOUR)) {
            Helpers::setOld($in);
            flash('error', __('contact_too_many', ['n' => num((int) ceil(RateLimiter::availableIn($key) / 60))]));
            $back();
        }
        RateLimiter::hit($key, 3600);

        $userId = Auth::type() === 'customer' ? (int) Auth::id() : null;
        $id = $this->db->insert('contact_messages', $in + [
            'user_id'    => $userId,
            'ip'         => mb_substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45),
            'user_agent' => mb_substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255),
        ]);
        $ref = 'CM' . str_pad((string) $id, 5, '0', STR_PAD_LEFT);
        $esc = static fn(string $v) => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
        $copy = '<table style="width:100%;border-collapse:collapse;font-size:14px;margin:12px 0">'
            . '<tr><td style="padding:6px 0;color:#6b7a7a;width:110px">' . $esc(__('name')) . '</td><td style="padding:6px 0">' . $esc($in['name']) . '</td></tr>'
            . '<tr><td style="padding:6px 0;color:#6b7a7a">' . $esc(__('email')) . '</td><td style="padding:6px 0">' . $esc($in['email']) . '</td></tr>'
            . '<tr><td style="padding:6px 0;color:#6b7a7a">' . $esc(__('phone')) . '</td><td style="padding:6px 0">' . $esc($in['phone']) . '</td></tr>'
            . '</table><div style="background:#f4f8f8;border-radius:8px;padding:12px 14px;white-space:pre-wrap">' . nl2br($esc($in['message'])) . '</div>';

        // 1. confirmation to the visitor
        $phone = trim((string) setting('contact_phone', ''));
        $tpl = EmailTemplate::compose('contact_confirmation', ['name' => $in['name'], 'ref' => $ref, 'message' => $in['message'], 'phone' => $phone]);
        if ($tpl) { // the admin's own text (Settings → Email templates)
            Messenger::email($in['email'], $tpl[0], $tpl[1], 'contact_confirmation', $userId);
        } else Messenger::email($in['email'], __('contact_mail_subject', ['ref' => $ref, 'site' => __('app_name')]),
            '<p>' . $esc(__('email_hello', ['name' => $in['name']])) . '</p>'
            . '<p>' . $esc(__('contact_mail_thanks', ['site' => __('app_name')])) . '</p>'
            . '<p>' . $esc(__('contact_mail_ref', ['ref' => $ref])) . '</p>'
            . '<p style="color:#6b7a7a;margin-bottom:0">' . $esc(__('contact_mail_your_message')) . '</p>' . $copy
            . ($phone !== '' ? '<p>' . $esc(__('contact_mail_urgent', ['phone' => $phone])) . '</p>' : ''),
            'contact_confirmation', $userId);

        // 2. copy to the shop (Settings → General → contact email) + 3. bell notification for staff
        $shop = trim((string) setting('contact_email', ''));
        if (filter_var($shop, FILTER_VALIDATE_EMAIL)) {
            Messenger::email($shop, __('contact_mail_admin_subject', ['ref' => $ref, 'name' => $in['name']]),
                '<p>' . $esc(__('contact_mail_admin_intro')) . '</p>' . $copy
                . '<p><a href="' . $esc(Helpers::absoluteUrl(url('admin/contact-messages/' . $id))) . '" style="display:inline-block;background:#0e7673;color:#fff;padding:9px 16px;border-radius:6px;text-decoration:none">' . $esc(__('contact_mail_open_admin')) . '</a></p>',
                'contact_admin');
        }
        Notification::toStaff(['contact_messages.view'], 'support', __('contact_notify', ['name' => $in['name']]), Html::excerpt($in['message'], 140), url('admin/contact-messages/' . $id));
        Audit::log('contact.create', 'contact_messages', $id);

        flash('success', __('contact_sent', ['email' => $in['email']]));
        $_SESSION['contact_ref'] = $ref;
        $back();
    }
}
