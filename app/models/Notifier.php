<?php
declare(strict_types=1);

/**
 * SMS / email for account events. Notification::send(..., $event) calls Notifier::user() so every in-app
 * notification of a known event can also go out by SMS and / or email - each switched on or off per event
 * (Settings → Notifications). Messages are delivered by Messenger (log only until a gateway is configured).
 */
final class Notifier
{
    public const EVENTS = ['order_placed', 'order_confirmed', 'order_shipped', 'order_delivered', 'order_cancelled',
                           'refund_update', 'prescription', 'ticket_reply', 'payout_update', 'vendor_status', 'vendor_new_order', 'vendor_order_update', 'admin_new_order',
                           'welcome_customer', 'welcome_vendor', 'welcome_employee'];
    /** events that send email until the admin switches them off (new events, not yet in the saved settings) */
    private const DEFAULT_EMAIL = ['vendor_new_order', 'vendor_order_update', 'admin_new_order', 'welcome_customer', 'welcome_vendor', 'welcome_employee'];

    /** Extra placeholder values for the email template of the next message ({order_no}, {items} ...). */
    private static array $context = [];

    /** Run $fn with template placeholder values available to every email it sends. */
    public static function withContext(array $vars, callable $fn): void
    {
        $before = self::$context;
        self::$context = $vars + $before;
        try {
            $fn();
        } finally {
            self::$context = $before;
        }
    }

    /** Email from the admin's template (Settings → Email templates); null = no template, use the built-in text. */
    private static function templated(string $event, string $name, string $title, ?string $message, ?string $link, ?string $lang): ?array
    {
        return EmailTemplate::compose($event, self::$context + ['name' => $name, 'title' => $title, 'note' => (string) $message, 'link' => $link], $lang);
    }

    /** Settings → Notifications → admin email(s) for new orders (any address - not a login). Empty = use super admin emails. */
    public static function adminEmails(): array
    {
        $list = preg_split('/[\s,;]+/', strtolower((string) setting('admin_notify_emails', '')), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        return array_values(array_unique(array_filter($list, static fn($e) => (bool) filter_var($e, FILTER_VALIDATE_EMAIL))));
    }

    /** event => ['sms' => bool, 'email' => bool] */
    public static function matrix(): array
    {
        $raw = setting('notify_events', []);
        $set = is_array($raw) ? $raw : (json_decode((string) $raw, true) ?: []);
        $out = [];
        foreach (self::EVENTS as $e) {
            $out[$e] = isset($set[$e])
                ? ['sms' => !empty($set[$e]['sms']), 'email' => !empty($set[$e]['email'])]
                : ['sms' => false, 'email' => in_array($e, self::DEFAULT_EMAIL, true)];
        }
        return $out;
    }

    /** Map an order status to its event (null = no SMS / email for this status). */
    public static function orderEvent(string $status): ?string
    {
        $e = 'order_' . ($status === 'out_for_delivery' ? 'shipped' : $status);
        return in_array($e, self::EVENTS, true) ? $e : null;
    }

    /** SMS / email to a contact that has no account (guest orders). */
    public static function contact(string $phone, string $email, string $event, string $title, ?string $message = null, ?string $link = null): void
    {
        if (!in_array($event, self::EVENTS, true)) {
            return;
        }
        $m = self::matrix()[$event];
        if ($m['sms'] && Auth::isValidBdPhone($phone)) {
            Messenger::sms($phone, __('app_name') . ': ' . $title . ($message ? ' - ' . Html::excerpt($message, 120) : ''), $event);
        }
        if ($m['email'] && filter_var($email, FILTER_VALIDATE_EMAIL) && ($tpl = self::templated($event, (string) (self::$context['name'] ?? ''), $title, $message, $link, null))) {
            Messenger::email($email, $tpl[0], $tpl[1], $event);
        } elseif ($m['email'] && filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $body = '<p>' . htmlspecialchars($title, ENT_QUOTES, 'UTF-8') . '</p>'
                . ($message ? '<p style="color:#6b7a7a">' . nl2br(htmlspecialchars($message, ENT_QUOTES, 'UTF-8')) . '</p>' : '')
                . ($link ? '<p><a href="' . htmlspecialchars(Helpers::absoluteUrl($link), ENT_QUOTES, 'UTF-8') . '" style="display:inline-block;background:#0e7673;color:#fff;padding:9px 16px;border-radius:6px;text-decoration:none">' . htmlspecialchars(__('track_order'), ENT_QUOTES, 'UTF-8') . '</a></p>' : '');
            Messenger::email($email, $title, $body, $event);
        }
    }

    public static function user(int $userId, string $event, string $title, ?string $message = null, ?string $link = null): void
    {
        if (!in_array($event, self::EVENTS, true)) {
            return;
        }
        $m = self::matrix()[$event];
        if (!$m['sms'] && !$m['email']) {
            return;
        }
        $u = Database::getInstance()->fetch('SELECT id, name, phone, email, status, lang FROM users WHERE id = :id AND deleted_at IS NULL', ['id' => $userId]);
        if (!$u || $u['status'] !== 'active') {
            return;
        }
        $site = __('app_name');
        if ($m['sms'] && $u['phone']) {
            $text = $site . ': ' . $title . ($message ? ' - ' . Html::excerpt($message, 120) : '');
            Messenger::sms((string) $u['phone'], $text, $event, (int) $u['id']);
        }
        if ($m['email'] && $u['email'] && ($tpl = self::templated($event, (string) $u['name'], $title, $message, $link, $u['lang'] ?: null))) {
            Messenger::email((string) $u['email'], $tpl[0], $tpl[1], $event, (int) $u['id']);
        } elseif ($m['email'] && $u['email']) {
            $body = '<p>' . htmlspecialchars(__('email_hello', ['name' => $u['name']]), ENT_QUOTES, 'UTF-8') . '</p>'
                . '<p>' . htmlspecialchars($title, ENT_QUOTES, 'UTF-8') . '</p>'
                . ($message ? '<p style="color:#6b7a7a">' . nl2br(htmlspecialchars($message, ENT_QUOTES, 'UTF-8')) . '</p>' : '')
                . ($link ? '<p><a href="' . htmlspecialchars(Helpers::absoluteUrl($link), ENT_QUOTES, 'UTF-8') . '" style="display:inline-block;background:#0e7673;color:#fff;padding:9px 16px;border-radius:6px;text-decoration:none">' . htmlspecialchars(__('view_details'), ENT_QUOTES, 'UTF-8') . '</a></p>' : '');
            Messenger::email((string) $u['email'], $title, $body, $event, (int) $u['id']);
        }
    }
}
