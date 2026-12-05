<?php
declare(strict_types=1);

/**
 * Courier adapter base (adapter pattern). Each courier implements:
 *   configured()                        are the API credentials filled in?
 *   realCreate(array $payload): array   ['tracking_no', 'consignment_id', 'fee', 'raw']
 *   realCancel(string $consignment): bool
 *   realTrack(string $consignment, string $tracking): ?array  ['status' => our status, 'note', 'raw']
 *   webhookEvents(array $payload): array of ['ref' => consignment or tracking, 'status' => our status, 'note']
 *
 * MOCK MODE (setting courier_mock_mode, or the courier's "mock" option, or missing credentials):
 * no network calls; booking returns a fake tracking number, tracking moves one step per sync.
 * Endpoints / field names follow the couriers' public merchant API docs - check them against your
 * merchant account docs before switching mock mode off.
 */
abstract class CourierBase
{
    /** Our shipment statuses, in delivery order (used by mock tracking). */
    protected const MOCK_FLOW = ['booked', 'picked_up', 'in_transit', 'out_for_delivery', 'delivered'];

    /** Keys whose values never go into the log. */
    private const SECRET_KEYS = ['client_secret', 'password', 'access_token', 'refresh_token', 'token', 'api_key', 'api_secret', 'secret', 'authorization'];

    /** HTTP status of the last API call (0 = no answer). */
    protected int $lastStatus = 0;

    public function __construct(protected array $courier, protected array $config)
    {
    }

    abstract public function configured(): bool;

    abstract protected function realCreate(array $p): array;

    abstract protected function realCancel(string $consignment, string $tracking): bool;

    abstract protected function realTrack(string $consignment, string $tracking): ?array;

    /** Courier status text -> our status. Override for courier-specific words. */
    protected array $statusMap = [];

    public function code(): string
    {
        return (string) $this->courier['code'];
    }

    public function isMock(): bool
    {
        return (bool) setting('courier_mock_mode', false) || !empty($this->config['mock']) || !$this->configured();
    }

    /** Labels of the settings still empty (shown to staff). Override per courier. */
    public function missing(): array
    {
        return $this->configured() ? [] : [__('api_key'), __('api_secret')];
    }

    /**
     * Why bookings with this courier are fake (mock) - nothing is sent to the courier then.
     * Empty = real bookings. Shown on the Couriers page and after a booking, so a silent mock booking cannot happen.
     */
    public function mockReasons(): array
    {
        $r = [];
        if (!$this->isMock()) {
            return $r;
        }
        if ((bool) setting('courier_mock_mode', false)) {
            $r[] = __('mock_why_global');
        }
        if (!empty($this->config['mock'])) {
            $r[] = __('mock_why_courier');
        }
        if (!$this->configured()) {
            $r[] = __('mock_why_missing', ['list' => implode(', ', $this->missing())]);
        }
        return $r;
    }

    /* ---------------- public API used by Shipment ---------------- */

    public function createParcel(array $p): array
    {
        if ($this->isMock()) {
            $prefix = strtoupper(substr($this->code(), 0, 3));
            $tracking = $prefix . date('ymd') . strtoupper(bin2hex(random_bytes(3)));
            return [
                'tracking_no'    => $tracking,
                'consignment_id' => 'MOCK-' . $tracking,
                'fee'            => $p['shipping_fee'],
                'raw'            => ['mock' => true, 'courier' => $this->code(), 'invoice' => $p['invoice'], 'cod' => $p['cod_amount']],
                'mock'           => true,
            ];
        }
        $r = $this->realCreate($p);
        $r['mock'] = false;
        return $r;
    }

    /** true = cancelled at the courier; false = this courier cannot cancel by API; throws when the courier refused. */
    public function cancelParcel(string $consignment, string $tracking): bool
    {
        if (str_starts_with($consignment, 'MOCK-')) {
            return true;
        }
        if ($this->isMock()) {
            // a REAL parcel while the site is in test mode: cancelling only here would leave the parcel alive at the courier
            throw new OrderException(__('shipment_cancel_mock_real', ['courier' => $this->courier['name']]));
        }
        return $this->realCancel($consignment, $tracking);
    }

    /** @return array|null ['status', 'note', 'raw'] */
    public function track(string $consignment, string $tracking, string $current): ?array
    {
        if (str_starts_with($consignment, 'MOCK-')) {
            $i = array_search($current, self::MOCK_FLOW, true);
            $next = $i === false ? null : (self::MOCK_FLOW[$i + 1] ?? null);
            return $next ? ['status' => $next, 'note' => 'mock tracking', 'raw' => ['mock' => true, 'status' => $next]] : null;
        }
        if ($this->isMock()) {
            return null; // real parcel, but the API is switched off: do not invent a status
        }
        return $this->realTrack($consignment, $tracking);
    }

    /**
     * Webhook body -> events. Our generic format is always accepted too (useful for tests and own riders):
     *   {"tracking": "...", "status": "delivered", "note": "..."}
     */
    public function webhookEvents(array $payload): array
    {
        if (isset($payload['tracking'], $payload['status'])) {
            return [['ref' => (string) $payload['tracking'], 'status' => $this->mapStatus((string) $payload['status']), 'note' => $payload['note'] ?? null]];
        }
        return $this->parseWebhook($payload);
    }

    protected function parseWebhook(array $payload): array
    {
        return [];
    }

    /* ---------------- helpers ---------------- */

    /** Map a courier's status text to ours (exact map first, then keywords). */
    public function mapStatus(string $text): ?string
    {
        $t = strtolower(trim($text));
        if (isset($this->statusMap[$t])) {
            return $this->statusMap[$t];
        }
        if (in_array($t, Shipment::STATUSES, true)) {
            return $t;
        }
        return match (true) {
            str_contains($t, 'partial')                                  => 'partial_delivered',
            str_contains($t, 'return') && (str_contains($t, 'ing') || str_contains($t, 'transit') || str_contains($t, 'pending')) => 'returning',
            str_contains($t, 'return')                                   => 'returned',
            str_contains($t, 'out_for') || str_contains($t, 'out for') || str_contains($t, 'assigned') => 'out_for_delivery',
            str_contains($t, 'deliver') && !str_contains($t, 'fail')     => 'delivered',
            str_contains($t, 'fail') || str_contains($t, 'unreach') || str_contains($t, 'resched') => 'failed',
            str_contains($t, 'hold')                                     => 'on_hold',
            str_contains($t, 'cancel')                                   => 'cancelled',
            str_contains($t, 'lost')                                     => 'lost',
            str_contains($t, 'pick')                                     => 'picked_up',
            str_contains($t, 'transit') || str_contains($t, 'hub') || str_contains($t, 'sort') => 'in_transit',
            str_contains($t, 'pending') || str_contains($t, 'creat') || str_contains($t, 'accept') || str_contains($t, 'review') => 'booked',
            default                                                      => null,
        };
    }

    /** JSON HTTP call. Every call is written to storage/logs/courier-api.log (credentials removed). @throws OrderException with the courier's message */
    protected function http(string $method, string $url, array $headers = [], ?array $body = null, bool $form = false): array
    {
        $hdr = array_merge(['Accept: application/json'], $headers);
        $payload = null;
        if ($body !== null) {
            $payload = $form ? http_build_query($body) : json_encode($body, JSON_UNESCAPED_UNICODE);
            $hdr[] = 'Content-Type: ' . ($form ? 'application/x-www-form-urlencoded' : 'application/json');
        }
        $t0 = microtime(true);
        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_CUSTOMREQUEST  => $method,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_HTTPHEADER     => $hdr,
                CURLOPT_TIMEOUT        => 20,
                CURLOPT_CONNECTTIMEOUT => 8,
                CURLOPT_SSL_VERIFYPEER => true,
            ]);
            if ($payload !== null) {
                curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
            }
            $resp = curl_exec($ch);
            $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $err = curl_error($ch);
            curl_close($ch);
        } else {
            $ctx = stream_context_create(['http' => ['method' => $method, 'header' => implode("\r\n", $hdr), 'content' => $payload ?? '', 'timeout' => 20, 'ignore_errors' => true]]);
            $resp = @file_get_contents($url, false, $ctx);
            $code = isset($http_response_header[0]) && preg_match('/\s(\d{3})\s/', $http_response_header[0], $m) ? (int) $m[1] : 0;
            $err = $resp === false ? 'connection failed' : '';
        }
        $this->lastStatus = $resp === false ? 0 : $code;
        $json = $resp === false ? null : json_decode((string) $resp, true);
        $this->logCall($method, $url, $body, $code, $resp === false ? 'ERROR ' . $err : (is_array($json) ? $json : (string) $resp), microtime(true) - $t0);
        if ($resp === false || $code === 0) {
            throw new OrderException(__('courier_api_error', ['courier' => $this->courier['name'], 'msg' => $err ?: 'no response']));
        }
        if ($code >= 400) {
            $msg = is_array($json) ? self::errorText($json) : mb_substr(trim(strip_tags((string) $resp)), 0, 200);
            throw new OrderException(__('courier_api_error', ['courier' => $this->courier['name'], 'msg' => 'HTTP ' . $code . ' - ' . mb_substr($msg, 0, 400)]));
        }
        return is_array($json) ? $json : ['body' => mb_substr((string) $resp, 0, 1000)];
    }

    /** The courier's error message WITH the field details ("recipient_phone: The recipient phone must be 11 characters."). */
    protected static function errorText(array $json): string
    {
        $msg = (string) ($json['message'] ?? $json['error_description'] ?? (is_string($json['error'] ?? null) ? $json['error'] : ''));
        $details = [];
        foreach ((array) ($json['errors'] ?? []) as $field => $list) {
            $details[] = (is_string($field) ? $field . ': ' : '') . implode(' ', array_map('strval', (array) $list));
        }
        $text = trim($msg . ($details ? ' - ' . implode(' | ', $details) : ''));
        return $text !== '' ? $text : mb_substr((string) json_encode($json, JSON_UNESCAPED_UNICODE), 0, 300);
    }

    private static function redact(mixed $v): mixed
    {
        if (!is_array($v)) {
            return $v;
        }
        foreach ($v as $k => $x) {
            $v[$k] = is_string($k) && in_array(strtolower($k), self::SECRET_KEYS, true) ? '***' : self::redact($x);
        }
        return $v;
    }

    /** One line per API call in storage/logs/courier-api.log: endpoint, HTTP status, time, request and response (credentials removed). */
    private function logCall(string $method, string $url, ?array $body, int $code, mixed $resp, float $secs): void
    {
        try {
            $file = STORAGE_PATH . '/logs/courier-api.log';
            if (is_file($file) && filesize($file) > 5 * 1048576) {
                @rename($file, $file . '.1'); // keep it small: one old copy
            }
            $line = json_encode([
                'time'     => date('Y-m-d H:i:s'),
                'courier'  => $this->code(),
                'call'     => $method . ' ' . (string) parse_url($url, PHP_URL_PATH),
                'status'   => $code,
                'ms'       => (int) round($secs * 1000),
                'request'  => self::redact($body),
                'response' => is_string($resp) ? mb_substr($resp, 0, 1500) : self::redact($resp),
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            @file_put_contents($file, mb_substr((string) $line, 0, 6000) . "\n", FILE_APPEND | LOCK_EX);
        } catch (Throwable) {
            // logging must never break a booking
        }
    }

    protected function base(): string
    {
        return rtrim((string) $this->courier['api_base_url'], '/');
    }

    protected function cfg(string $k, string $default = ''): string
    {
        return trim((string) ($this->config[$k] ?? $default));
    }
}
