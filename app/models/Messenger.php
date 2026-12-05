<?php
declare(strict_types=1);

/**
 * SMS / email outbox. Every message is written to message_logs first, then delivered at the end of the request
 * (after the page is sent) by the configured driver, so a slow gateway never slows down checkout.
 *
 * SMS drivers (Settings → SMS):
 *   log   default - nothing is sent, the message is only logged (status "logged")
 *   http  any HTTP SMS gateway (SSL Wireless, BulkSMSBD, Alpha, Twilio-compatible ...):
 *         sms_api_url with placeholders {to} {message} {api_key} {sender}, GET or POST (form fields from the URL query)
 *         success = HTTP 2xx and, when set, the response contains sms_success_keyword
 * Email drivers (Settings → Email):
 *   log   default - only logged;  mail - PHP mail();  smtp - SmtpClient (host, port, tls/ssl, username, password)
 *
 * Adding a gateway later = one more case in deliverSms() / deliverEmail().
 */
final class Messenger
{
    public const SMS_DRIVERS = ['log', 'http'];
    public const MAIL_DRIVERS = ['log', 'mail', 'smtp'];

    private static array $queue = [];
    private static bool $hooked = false;

    private static function db(): Database
    {
        return Database::getInstance();
    }

    /** Bangladeshi mobile number -> 8801XXXXXXXXX (other numbers unchanged, digits only). */
    public static function msisdn(string $phone): string
    {
        $d = (string) preg_replace('/\D/', '', $phone);
        if (preg_match('/^01[3-9]\d{8}$/', $d)) {
            return '88' . $d;
        }
        return $d;
    }

    public static function sms(string $to, string $text, ?string $event = null, ?int $userId = null, bool $now = false): int
    {
        return self::queue('sms', self::msisdn($to), null, mb_substr($text, 0, 1000), $event, $userId, $now);
    }

    public static function email(string $to, string $subject, string $html, ?string $event = null, ?int $userId = null, bool $now = false): int
    {
        return self::queue('email', trim($to), mb_substr($subject, 0, 255), $html, $event, $userId, $now);
    }

    private static function queue(string $channel, string $to, ?string $subject, string $body, ?string $event, ?int $userId, bool $now): int
    {
        if ($to === '' || ($channel === 'email' && !filter_var($to, FILTER_VALIDATE_EMAIL))) {
            return 0;
        }
        $id = self::db()->insert('message_logs', [
            'channel' => $channel, 'recipient' => mb_substr($to, 0, 190), 'subject' => $subject, 'body' => $body,
            'event' => $event, 'user_id' => $userId, 'status' => 'queued',
        ]);
        if ($now) {
            self::deliver($id);
            return $id;
        }
        self::$queue[] = $id;
        if (!self::$hooked) {
            self::$hooked = true;
            register_shutdown_function([self::class, 'flush']);
        }
        return $id;
    }

    /** Deliver this request's queued messages (runs after the response when possible). */
    public static function flush(): void
    {
        if (!self::$queue) {
            return;
        }
        if (function_exists('fastcgi_finish_request')) {
            @fastcgi_finish_request();
        }
        ignore_user_abort(true);
        @set_time_limit(60);
        $ids = self::$queue;
        self::$queue = [];
        foreach ($ids as $id) {
            try {
                self::deliver($id);
            } catch (Throwable $e) {
                error_log('Messenger: ' . $e->getMessage());
            }
        }
    }

    /** Send one logged message now (also used for retries). Returns the new status. */
    public static function deliver(int $id): string
    {
        $m = self::db()->fetch('SELECT * FROM message_logs WHERE id = :id', ['id' => $id]);
        if (!$m || $m['status'] === 'sent') {
            return $m['status'] ?? 'missing';
        }
        try {
            [$status, $provider, $response] = $m['channel'] === 'sms' ? self::deliverSms($m) : self::deliverEmail($m);
        } catch (Throwable $e) {
            [$status, $provider, $response] = ['failed', $m['channel'] === 'sms' ? self::smsDriver() : self::mailDriver(), $e->getMessage()];
        }
        self::db()->update('message_logs', [
            'status'   => $status,
            'provider' => $provider,
            'response' => mb_substr((string) $response, 0, 1000),
            'attempts' => (int) $m['attempts'] + 1,
            'sent_at'  => $status === 'sent' ? date('Y-m-d H:i:s') : null,
        ], 'id = :id', ['id' => $id]);
        return $status;
    }

    public static function smsDriver(): string
    {
        $d = (string) setting('sms_driver', 'log');
        return (bool) setting('sms_enabled', false) && in_array($d, self::SMS_DRIVERS, true) ? $d : 'log';
    }

    public static function mailDriver(): string
    {
        $d = (string) setting('mail_driver', 'log');
        return (bool) setting('mail_enabled', false) && in_array($d, self::MAIL_DRIVERS, true) ? $d : 'log';
    }

    /** @return array{0: string, 1: string, 2: string} [status, provider, response] */
    private static function deliverSms(array $m): array
    {
        $driver = self::smsDriver();
        if ($driver === 'log') {
            return ['logged', 'log', 'SMS sending is off - message logged only'];
        }
        $url = trim((string) setting('sms_api_url', ''));
        if ($url === '' || !preg_match('#^https?://#i', $url)) {
            throw new RuntimeException('SMS API URL is not set');
        }
        $vars = [
            '{to}' => $m['recipient'], '{message}' => $m['body'],
            '{api_key}' => (string) setting('sms_api_key', ''), '{sender}' => (string) setting('sms_sender_id', ''),
        ];
        $method = strtoupper((string) setting('sms_api_method', 'GET')) === 'POST' ? 'POST' : 'GET';
        if ($method === 'GET') {
            $final = strtr($url, array_map('rawurlencode', $vars));
            [$code, $body] = self::http('GET', $final, null);
        } else {
            $parts = parse_url($url);
            parse_str($parts['query'] ?? '', $fields);
            foreach ($fields as $k => $v) {
                $fields[$k] = strtr((string) $v, $vars);
            }
            $base = strtok($url, '?');
            [$code, $body] = self::http('POST', (string) $base, http_build_query($fields));
        }
        $keyword = trim((string) setting('sms_success_keyword', ''));
        $ok = $code >= 200 && $code < 300 && ($keyword === '' || stripos($body, $keyword) !== false);
        return [$ok ? 'sent' : 'failed', 'http', 'HTTP ' . $code . ': ' . mb_substr(trim($body), 0, 900)];
    }

    /** @return array{0: int, 1: string} */
    private static function http(string $method, string $url, ?string $postBody): array
    {
        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10, CURLOPT_CONNECTTIMEOUT => 5,
                CURLOPT_FOLLOWLOCATION => false, CURLOPT_USERAGENT => 'SasthoBazar/1.0',
            ]);
            if ($method === 'POST') {
                curl_setopt($ch, CURLOPT_POST, true);
                curl_setopt($ch, CURLOPT_POSTFIELDS, (string) $postBody);
            }
            $body = curl_exec($ch);
            $err = curl_error($ch);
            $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            curl_close($ch);
            if ($body === false) {
                throw new RuntimeException('HTTP error: ' . $err);
            }
            return [$code, (string) $body];
        }
        $ctx = stream_context_create(['http' => ['method' => $method, 'timeout' => 10, 'ignore_errors' => true,
            'header' => "Content-Type: application/x-www-form-urlencoded\r\nUser-Agent: SasthoBazar/1.0\r\n", 'content' => (string) $postBody]]);
        $body = @file_get_contents($url, false, $ctx);
        $code = isset($http_response_header[0]) && preg_match('/\s(\d{3})\s/', $http_response_header[0], $mm) ? (int) $mm[1] : 0;
        if ($body === false) {
            throw new RuntimeException('HTTP error');
        }
        return [$code, $body];
    }

    /** @return array{0: string, 1: string, 2: string} */
    private static function deliverEmail(array $m): array
    {
        $driver = self::mailDriver();
        if ($driver === 'log') {
            return ['logged', 'log', 'Email sending is off - message logged only'];
        }
        $from = trim((string) setting('mail_from_address', '')) ?: (string) setting('contact_email', '');
        $fromName = trim((string) setting('mail_from_name', '')) ?: __('app_name');
        if (!filter_var($from, FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('From address is not set');
        }
        $html = self::layout((string) $m['subject'], (string) $m['body']);
        if ($driver === 'mail') {
            $msg = SmtpClient::message($from, $fromName, $m['recipient'], (string) $m['subject'], $html);
            [$head, $body] = explode("\r\n\r\n", $msg, 2);
            $headers = implode("\r\n", array_filter(explode("\r\n", $head), static fn($h) => !preg_match('/^(To|Subject):/i', $h)));
            $ok = @mail($m['recipient'], '=?UTF-8?B?' . base64_encode((string) $m['subject']) . '?=', $body, $headers);
            return [$ok ? 'sent' : 'failed', 'mail', $ok ? 'Accepted by mail()' : 'mail() returned false'];
        }
        $smtp = new SmtpClient((string) setting('mail_host', ''), (int) setting('mail_port', 587), (string) setting('mail_encryption', 'tls'),
            (string) setting('mail_username', ''), (string) setting('mail_password', ''));
        return ['sent', 'smtp', $smtp->send($from, $fromName, $m['recipient'], (string) $m['subject'], $html)];
    }

    /** Branded HTML wrapper for emails. */
    /**
     * Branded HTML wrapper for every email: logo + hotline header, coloured top line, the message card,
     * a "need help?" bar (call / WhatsApp / website) and a footer. Tables + inline styles only (Gmail, Outlook, phones).
     */
    public static function layout(string $subject, string $body): string
    {
        $esc = static fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
        $name = __('app_name');
        $brand = EmailBlocks::brand();
        $home = Helpers::absoluteUrl(url('/'));
        $logo = (string) setting('site_logo', '');
        // an uploaded PNG / JPG logo; otherwise the heart mark (same as the website header) + the shop name
        $logoHtml = $logo !== '' && preg_match('/\.(png|jpe?g|gif|webp)$/i', $logo)
            ? '<img src="' . $esc(Helpers::absoluteUrl($logo)) . '" alt="' . $esc($name) . '" style="display:block;max-height:44px;max-width:220px;border:0">'
            : '<table role="presentation" cellpadding="0" cellspacing="0"><tr><td style="padding-right:10px"><img src="' . $esc(Helpers::absoluteUrl('assets/img/email-mark.png')) . '" width="40" height="40" alt="" style="display:block;border:0;border-radius:10px"></td>'
                . '<td style="font-size:22px;font-weight:bold;color:' . $brand . ';white-space:nowrap">' . $esc($name) . '</td></tr></table>';
        $phone = trim((string) setting('contact_phone', ''));
        $wa = preg_replace('/\D/', '', bn_to_en_digits((string) setting('whatsapp_number', ''))) ?? '';
        $wa = str_starts_with($wa, '01') ? '88' . $wa : $wa;
        $mail = trim((string) setting('contact_email', ''));
        $help = [];
        if ($phone !== '') {
            $help[] = '<a href="tel:' . $esc($phone) . '" style="display:inline-block;margin:3px;padding:8px 14px;border-radius:20px;background:#fff;color:' . $brand . ';text-decoration:none;font-weight:bold;font-size:13px;border:1px solid #d5e3e3">📞 ' . $esc($phone) . '</a>';
        }
        if ($wa !== '') {
            $help[] = '<a href="https://wa.me/' . $esc($wa) . '" style="display:inline-block;margin:3px;padding:8px 14px;border-radius:20px;background:#fff;color:#1a8a4a;text-decoration:none;font-weight:bold;font-size:13px;border:1px solid #d5e3e3">💬 WhatsApp</a>';
        }
        $help[] = '<a href="' . $esc($home) . '" style="display:inline-block;margin:3px;padding:8px 14px;border-radius:20px;background:#fff;color:' . $brand . ';text-decoration:none;font-weight:bold;font-size:13px;border:1px solid #d5e3e3">🌐 ' . $esc(__('em_visit_shop')) . '</a>';
        $font = "'Hind Siliguri','Noto Sans Bengali',Segoe UI,Arial,sans-serif";
        return '<!doctype html><html><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>' . $esc($subject) . '</title></head>'
            . '<body style="margin:0;padding:0;background:#eef3f3;font-family:' . $font . ';color:#1f2a2a">'
            . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#eef3f3"><tr><td align="center" style="padding:24px 12px">'
            . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:600px;border-collapse:separate">'
            // header
            . '<tr><td style="background:#fff;border-radius:14px 14px 0 0;padding:18px 22px;border-bottom:4px solid ' . $brand . '">'
            . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr><td><a href="' . $esc($home) . '" style="text-decoration:none">' . $logoHtml . '</a></td>'
            . ($phone !== '' ? '<td align="right" style="font-size:12px;color:#6b7a7a;white-space:nowrap">' . $esc(__('hotline')) . '<br><a href="tel:' . $esc($phone) . '" style="font-size:15px;font-weight:bold;color:' . $brand . ';text-decoration:none">📞 ' . $esc($phone) . '</a></td>' : '')
            . '</tr></table></td></tr>'
            // message
            . '<tr><td style="background:#fff;padding:22px 22px 18px;border-radius:0 0 14px 14px">'
            . '<h1 style="font-size:20px;line-height:1.35;margin:0 0 14px;color:#1f2a2a">' . $esc($subject) . '</h1>'
            . $body . '</td></tr>'
            // need help?
            . '<tr><td style="padding:18px 10px 6px;text-align:center;font-size:13px;color:#4f6262">' . $esc(__('em_need_help')) . '<br>' . implode('', $help) . '</td></tr>'
            // footer
            . '<tr><td style="padding:8px 10px 0;text-align:center;font-size:12px;color:#8a9a9a;line-height:1.6">'
            . $esc($name) . ($mail !== '' ? ' · <a href="mailto:' . $esc($mail) . '" style="color:#8a9a9a">' . $esc($mail) . '</a>' : '') . '<br>'
            . $esc(__('em_auto_note')) . ' © ' . date('Y') . ' ' . $esc($name)
            . '</td></tr></table></td></tr></table></body></html>';
    }
}
