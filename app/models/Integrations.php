<?php
declare(strict_types=1);

/**
 * Permanent defaults for the email (SMTP) and courier (Pathao ...) setup.
 *
 * "Save as permanent default" (Settings → Messages / Couriers) copies the working setup from the database into
 * config/integrations.php on this server. From then on, whenever the database is missing a value - after a
 * database re-import, a restore from an old backup, a fresh install - the site uses the saved one instead, so the
 * integrations never have to be set up again. Values in the database always win while they are there.
 *
 * The file holds passwords: it lives in config/ (blocked from the web by .htaccess), is written with 0600
 * permissions and is listed in .gitignore. It is never shown on screen and never logged.
 */
final class Integrations
{
    /** Settings that are part of the email / courier setup. */
    public const SETTING_KEYS = [
        'mail_enabled', 'mail_driver', 'mail_host', 'mail_port', 'mail_encryption', 'mail_username', 'mail_password',
        'mail_from_address', 'mail_from_name', 'admin_notify_emails', 'notify_events', 'courier_mock_mode',
        'ai_api_key', 'wa_phone_number_id', 'wa_access_token', 'wa_app_secret', 'wa_verify_token', 'wa_api_version',
    ];
    /** Courier columns that are copied. */
    private const COURIER_COLUMNS = ['api_base_url', 'api_key', 'api_secret', 'api_config', 'is_active'];

    private static ?array $data = null;

    public static function file(): string
    {
        return ROOT_PATH . '/config/integrations.php';
    }

    /** @return array{saved_at?: string, settings: array, couriers: array} */
    public static function load(): array
    {
        if (self::$data !== null) {
            return self::$data;
        }
        $d = is_file(self::file()) ? @include self::file() : null;
        return self::$data = is_array($d) ? $d + ['settings' => [], 'couriers' => []] : ['settings' => [], 'couriers' => []];
    }

    public static function savedAt(): ?string
    {
        return self::load()['saved_at'] ?? null;
    }

    /** Saved value for a setting that the database does not have (null = none saved). */
    public static function setting(string $key): mixed
    {
        return in_array($key, self::SETTING_KEYS, true) ? (self::load()['settings'][$key] ?? null) : null;
    }

    /** A courier row with the saved credentials filled in where the database has none. */
    public static function courier(array $c): array
    {
        $saved = self::load()['couriers'][(string) ($c['code'] ?? '')] ?? null;
        if (!$saved) {
            return $c;
        }
        $cfg = json_decode((string) ($c['api_config'] ?? ''), true);
        $hasCreds = trim((string) ($c['api_key'] ?? '')) !== '' || trim((string) ($c['api_secret'] ?? '')) !== '' || (is_array($cfg) && array_filter($cfg, static fn($v, $k) => $k !== 'mock' && $k !== 'webhook_token' && $v !== '' && $v !== null, ARRAY_FILTER_USE_BOTH));
        if ($hasCreds) {
            return $c; // the database has its own setup - it wins
        }
        foreach (self::COURIER_COLUMNS as $col) {
            if (array_key_exists($col, $saved) && $col !== 'is_active') {
                $c[$col] = $saved[$col];
            }
        }
        return $c;
    }

    /**
     * Copy the current email + courier setup from the database into the defaults file.
     * @return array{mail: bool, couriers: string[]} what was saved
     */
    public static function save(): array
    {
        $db = Database::getInstance();
        $settings = [];
        foreach ($db->fetchAll('SELECT `key`, `value`, `type` FROM settings WHERE `key` IN (' . implode(',', array_fill(0, count(self::SETTING_KEYS), '?')) . ')', self::SETTING_KEYS) as $r) {
            $settings[$r['key']] = Helpers::setting($r['key']); // typed value
        }
        $couriers = [];
        foreach ($db->fetchAll('SELECT code, ' . implode(', ', self::COURIER_COLUMNS) . " FROM couriers WHERE code <> 'self'") as $c) {
            $cfg = json_decode((string) ($c['api_config'] ?? ''), true);
            $configured = trim((string) $c['api_key']) !== '' || trim((string) $c['api_secret']) !== '' || (is_array($cfg) && count(array_filter($cfg, static fn($v) => $v !== '' && $v !== null && $v !== false)) > 1);
            if ($configured) {
                $couriers[$c['code']] = $c;
            }
        }
        $data = ['saved_at' => date('Y-m-d H:i:s'), 'settings' => $settings, 'couriers' => $couriers];
        $php = "<?php\n// Permanent email + courier defaults - written by Settings → \"Save as permanent default\".\n"
            . "// Contains passwords: keep it private, never commit it, never upload it anywhere public.\n"
            . 'return ' . var_export($data, true) . ";\n";
        $tmp = self::file() . '.tmp' . bin2hex(random_bytes(4));
        if (@file_put_contents($tmp, $php, LOCK_EX) === false || !@rename($tmp, self::file())) {
            @unlink($tmp);
            throw new RuntimeException(__('integ_write_failed'));
        }
        @chmod(self::file(), 0600);
        if (function_exists('opcache_invalidate')) {
            @opcache_invalidate(self::file(), true);
        }
        self::$data = null;
        Audit::log('settings.integrations_saved', 'settings', null, null, ['mail' => !empty($settings['mail_enabled']), 'couriers' => array_keys($couriers)]); // names only, never values
        return ['mail' => !empty($settings['mail_enabled']), 'couriers' => array_keys($couriers)];
    }
}
