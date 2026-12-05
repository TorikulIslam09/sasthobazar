<?php
declare(strict_types=1);

/**
 * Staff → customers: a custom SMS and / or email to one customer, the ticked customers, or a whole group
 * (all active customers, buyers, customers without orders, guest buyers).
 * Placeholders in the text: {name}, {phone}, {shop}. Everything goes through Messenger, so it appears in
 * Admin → SMS & Email log (event "admin_message") and is only logged while the gateway is switched off.
 */
final class CustomerMessage
{
    public const AUDIENCES = ['selected', 'all', 'buyers', 'no_orders', 'guests'];
    public const MAX = 1000;          // recipients per send (larger lists: narrow the group)
    public const PLACEHOLDERS = ['{name}', '{phone}', '{shop}'];

    private static function db(): Database
    {
        return Database::getInstance();
    }

    /**
     * Recipients as [key => ['name','phone','email','user_id']] (key = phone or email, so nobody gets it twice).
     * @param int[] $ids registered customers   @param string[] $guestPhones guest buyers (by phone)
     */
    public static function recipients(string $audience, array $ids, array $guestPhones, int $limit = self::MAX + 1): array
    {
        $db = self::db();
        $rows = [];
        $active = "u.user_type = 'customer' AND u.deleted_at IS NULL AND u.status = 'active'";
        $buyer = "EXISTS (SELECT 1 FROM orders o WHERE o.user_id = u.id AND o.status <> 'cancelled')";
        if ($audience === 'selected') {
            $ids = array_slice(array_values(array_unique(array_filter(array_map('intval', $ids)))), 0, $limit);
            if ($ids) {
                $rows = $db->fetchAll("SELECT u.id AS user_id, u.name, u.phone, u.email FROM users u WHERE {$active} AND u.id IN (" . implode(',', $ids) . ')');
            }
            $phones = array_slice(array_values(array_unique(array_filter(array_map(static fn($p) => Auth::normalizePhone((string) $p), $guestPhones), [Auth::class, 'isValidBdPhone']))), 0, $limit);
            if ($phones) {
                $in = implode(',', array_fill(0, count($phones), '?'));
                $rows = array_merge($rows, $db->fetchAll(
                    "SELECT NULL AS user_id, MAX(customer_name) AS name, customer_phone AS phone, MAX(customer_email) AS email
                       FROM orders WHERE user_id IS NULL AND customer_phone IN ({$in}) GROUP BY customer_phone",
                    $phones
                ));
            }
        } elseif ($audience === 'guests') {
            $rows = $db->fetchAll(
                "SELECT NULL AS user_id, MAX(customer_name) AS name, customer_phone AS phone, MAX(customer_email) AS email
                   FROM orders WHERE user_id IS NULL AND customer_phone IS NOT NULL AND status <> 'cancelled'
               GROUP BY customer_phone ORDER BY MAX(id) DESC LIMIT {$limit}"
            );
        } else {
            $extra = ['all' => '', 'buyers' => " AND {$buyer}", 'no_orders' => " AND NOT {$buyer}"][$audience] ?? null;
            if ($extra !== null) {
                $rows = $db->fetchAll("SELECT u.id AS user_id, u.name, u.phone, u.email FROM users u WHERE {$active}{$extra} ORDER BY u.id DESC LIMIT {$limit}");
            }
        }
        $out = [];
        foreach ($rows as $r) {
            $key = (string) ($r['phone'] ?: $r['email']);
            if ($key !== '' && !isset($out[$key])) {
                $out[$key] = $r;
            }
        }
        return $out;
    }

    /** How many recipients have a mobile / an email address. */
    public static function reach(array $recipients): array
    {
        $sms = $mail = 0;
        foreach ($recipients as $r) {
            $sms += Auth::isValidBdPhone((string) $r['phone']) ? 1 : 0;
            $mail += filter_var((string) $r['email'], FILTER_VALIDATE_EMAIL) ? 1 : 0;
        }
        return ['total' => count($recipients), 'sms' => $sms, 'email' => $mail];
    }

    /** Text with {name} / {phone} / {shop} filled in for one recipient. */
    public static function fill(string $text, array $r): string
    {
        $name = trim((string) $r['name']) !== '' ? trim((string) $r['name']) : __('cmsg_customer');
        return strtr($text, ['{name}' => $name, '{phone}' => (string) $r['phone'], '{shop}' => __('app_name')]);
    }

    /**
     * Queue the messages (delivered after the page has been sent).
     * @return array{sms: int, email: int}
     */
    public static function send(array $recipients, bool $sms, bool $email, string $subject, string $text): array
    {
        $done = ['sms' => 0, 'email' => 0];
        foreach ($recipients as $r) {
            $body = self::fill($text, $r);
            $uid = $r['user_id'] !== null ? (int) $r['user_id'] : null;
            if ($sms && Auth::isValidBdPhone((string) $r['phone'])) {
                $done['sms'] += Messenger::sms((string) $r['phone'], $body, 'admin_message', $uid) ? 1 : 0;
            }
            if ($email && filter_var((string) $r['email'], FILTER_VALIDATE_EMAIL)) {
                $html = '<div style="font-size:15px;line-height:1.6">' . nl2br(htmlspecialchars($body, ENT_QUOTES, 'UTF-8')) . '</div>';
                $done['email'] += Messenger::email((string) $r['email'], self::fill($subject, $r), $html, 'admin_message', $uid) ? 1 : 0;
            }
        }
        return $done;
    }
}
