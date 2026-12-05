<?php
declare(strict_types=1);

/**
 * Meta WhatsApp Business Cloud API (Graph API) - send text replies, check webhook signatures, read incoming messages.
 *
 * Settings (Settings → AI Chat):
 *   wa_phone_number_id  the "Phone number ID" from Meta → WhatsApp → API setup
 *   wa_access_token     a permanent System User access token (secret)
 *   wa_app_secret       the Meta app's App secret - checks the X-Hub-Signature-256 header of every webhook call (secret)
 *   wa_verify_token     any text you choose; Meta sends it back once when you add the webhook URL
 *   wa_api_version      Graph API version, e.g. v21.0
 * Tokens are never logged or shown.
 *
 * WhatsApp rule: a business may send free-form messages only within 24 hours of the customer's last message.
 */
final class WhatsApp
{
    public const MAX_TEXT = 4000;

    public static function configured(): bool
    {
        return trim((string) setting('wa_phone_number_id', '')) !== '' && trim((string) setting('wa_access_token', '')) !== ''
            && trim((string) setting('wa_app_secret', '')) !== '' && function_exists('curl_init');
    }

    public static function apiVersion(): string
    {
        $v = trim((string) setting('wa_api_version', 'v21.0'));
        return preg_match('/^v\d{1,2}\.\d$/', $v) ? $v : 'v21.0';
    }

    /** 8801712345678 -> 01712345678 ('' when it is not a Bangladeshi mobile). */
    public static function localPhone(string $wa): string
    {
        $d = preg_replace('/\D/', '', $wa) ?? '';
        if (str_starts_with($d, '880')) {
            $d = substr($d, 2);
        }
        return preg_match('/^01[3-9]\d{8}$/', $d) ? $d : '';
    }

    /** Is the X-Hub-Signature-256 header valid for this raw request body? */
    public static function validSignature(string $raw, string $header): bool
    {
        $secret = trim((string) setting('wa_app_secret', ''));
        if ($secret === '' || !str_starts_with($header, 'sha256=')) {
            return false;
        }
        return hash_equals('sha256=' . hash_hmac('sha256', $raw, $secret), $header);
    }

    /**
     * Incoming customer messages of a webhook payload.
     * @return list<array{id: string, from: string, name: string, text: string}>
     */
    public static function incoming(array $payload): array
    {
        $out = [];
        foreach ((array) ($payload['entry'] ?? []) as $entry) {
            foreach ((array) ($entry['changes'] ?? []) as $ch) {
                $v = $ch['value'] ?? [];
                if (!is_array($v) || empty($v['messages'])) {
                    continue; // status updates (sent / delivered / read) are ignored
                }
                $names = [];
                foreach ((array) ($v['contacts'] ?? []) as $c) {
                    $names[(string) ($c['wa_id'] ?? '')] = (string) ($c['profile']['name'] ?? '');
                }
                foreach ((array) $v['messages'] as $m) {
                    $from = preg_replace('/\D/', '', (string) ($m['from'] ?? '')) ?? '';
                    $id = (string) ($m['id'] ?? '');
                    if ($from === '' || $id === '') {
                        continue;
                    }
                    $type = (string) ($m['type'] ?? '');
                    $text = match ($type) {
                        'text'        => (string) ($m['text']['body'] ?? ''),
                        'button'      => (string) ($m['button']['text'] ?? ''),
                        'interactive' => (string) ($m['interactive']['button_reply']['title'] ?? $m['interactive']['list_reply']['title'] ?? ''),
                        'image', 'document' => '[The customer sent a ' . $type . (isset($m[$type]['caption']) ? ' with the caption: ' . $m[$type]['caption'] : '') . '. You cannot see files: if it is a prescription, ask them to upload it on the website checkout or hand over to staff.]',
                        default       => '[The customer sent a ' . ($type ?: 'message') . ' that is not text. You can only read text: ask them to type their question.]',
                    };
                    if (trim($text) === '') {
                        continue;
                    }
                    $out[] = ['id' => mb_substr($id, 0, 128), 'from' => mb_substr($from, 0, 20), 'name' => $names[$from] ?? '', 'text' => $text];
                }
            }
        }
        return $out;
    }

    /** WhatsApp formatting: **bold** -> *bold*, [text](url) -> text: url, no headings. */
    public static function plain(string $text): string
    {
        $text = preg_replace('/\*\*(.+?)\*\*/su', '*$1*', $text) ?? $text;
        $text = preg_replace('/\[([^\]]+)\]\((https?:[^)\s]+)\)/u', '$1: $2', $text) ?? $text;
        $text = preg_replace('/^#{1,6}\s*/mu', '', $text) ?? $text;
        return trim($text);
    }

    /**
     * Send a text message (long text is split). Returns the WhatsApp message id of the last part.
     * @throws RuntimeException with a short, safe message
     */
    public static function send(string $to, string $text): string
    {
        $phoneId = trim((string) setting('wa_phone_number_id', ''));
        $token = trim((string) setting('wa_access_token', ''));
        if ($phoneId === '' || $token === '') {
            throw new RuntimeException('WhatsApp is not set up.');
        }
        $to = preg_replace('/\D/', '', $to) ?? '';
        $parts = [];
        $text = self::plain($text);
        while (mb_strlen($text) > self::MAX_TEXT) {
            $cut = mb_strrpos(mb_substr($text, 0, self::MAX_TEXT), "\n") ?: self::MAX_TEXT;
            $parts[] = mb_substr($text, 0, $cut);
            $text = ltrim(mb_substr($text, $cut));
        }
        $parts[] = $text;
        $last = '';
        foreach ($parts as $p) {
            $res = self::post('https://graph.facebook.com/' . self::apiVersion() . '/' . rawurlencode($phoneId) . '/messages', $token, [
                'messaging_product' => 'whatsapp', 'recipient_type' => 'individual', 'to' => $to,
                'type' => 'text', 'text' => ['preview_url' => true, 'body' => $p],
            ]);
            $last = (string) ($res['messages'][0]['id'] ?? '');
        }
        return $last;
    }

    /** Check the token / phone number id (Settings → Test). Returns the display phone number. */
    public static function check(): string
    {
        $phoneId = trim((string) setting('wa_phone_number_id', ''));
        $token = trim((string) setting('wa_access_token', ''));
        if ($phoneId === '' || $token === '') {
            throw new RuntimeException('WhatsApp is not set up.');
        }
        $res = self::post('https://graph.facebook.com/' . self::apiVersion() . '/' . rawurlencode($phoneId) . '?fields=display_phone_number,verified_name', $token, null);
        return trim((string) ($res['verified_name'] ?? '') . ' ' . (string) ($res['display_phone_number'] ?? ''));
    }

    private static function post(string $url, string $token, ?array $body): array
    {
        if (!function_exists('curl_init')) {
            throw new RuntimeException('The PHP cURL extension is not enabled on this server.');
        }
        $ch = curl_init($url);
        $opts = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT        => 30,
            CURLOPT_HTTPHEADER     => ['Authorization: Bearer ' . $token, 'Content-Type: application/json'],
        ];
        if ($body !== null) {
            $opts[CURLOPT_POST] = true;
            $opts[CURLOPT_POSTFIELDS] = json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }
        curl_setopt_array($ch, $opts);
        $raw = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $net = $raw === false ? curl_error($ch) : '';
        curl_close($ch);
        if ($raw === false) {
            throw new RuntimeException('Could not reach WhatsApp: ' . mb_substr($net, 0, 120));
        }
        $res = json_decode((string) $raw, true);
        if ($code < 200 || $code >= 300 || !is_array($res)) {
            $msg = is_array($res) ? (string) ($res['error']['message'] ?? '') : '';
            throw new RuntimeException('WhatsApp error ' . $code . ($msg !== '' ? ': ' . mb_substr($msg, 0, 160) : ''));
        }
        return $res;
    }
}
