<?php
declare(strict_types=1);

/**
 * "Ready to go live?" - checks everything a public shop needs (Admin → Settings → Go-live check).
 * Each check: [status ok|warn|fail, group, title, detail, fix link (admin path or '')].
 * fail = must fix before customers use the site; warn = recommended.
 */
final class GoLiveCheck
{
    private static function db(): Database
    {
        return Database::getInstance();
    }

    public static function run(): array
    {
        $out = [];
        $add = static function (string $status, string $group, string $title, string $detail = '', string $fix = '') use (&$out): void {
            $out[] = compact('status', 'group', 'title', 'detail', 'fix');
        };
        $db = self::db();
        $root = ROOT_PATH;

        /* ---------- Server & security ---------- */
        $g = __('gl_g_server');
        $add(config('app.debug') ? 'fail' : 'ok', $g, __('gl_debug'), config('app.debug') ? __('gl_debug_fix') : '');
        $url = (string) config('app.url', '');
        $add(str_starts_with($url, 'https://') ? 'ok' : 'fail', $g, __('gl_url'), $url !== '' ? $url : __('gl_url_fix'));
        $add(IS_HTTPS ? 'ok' : 'fail', $g, __('gl_https'), IS_HTTPS ? '' : __('gl_https_fix'));
        $ht = (string) @file_get_contents($root . '/.htaccess');
        $forced = (bool) preg_match('/^\s*RewriteCond %\{HTTPS\} !=on/m', $ht);
        $add($forced ? 'ok' : 'warn', $g, __('gl_force_https'), $forced ? '' : __('gl_force_https_fix'));
        $add(is_dir($root . '/install') ? 'fail' : 'ok', $g, __('gl_install'), is_dir($root . '/install') ? __('gl_install_fix') : '');
        $add(version_compare(PHP_VERSION, '8.1', '>=') ? 'ok' : 'warn', $g, __('gl_php', ['v' => PHP_VERSION]), version_compare(PHP_VERSION, '8.1', '>=') ? '' : __('gl_php_fix'));
        $missing = array_values(array_filter(['pdo_mysql', 'mbstring', 'fileinfo', 'curl', 'openssl', 'gd', 'zip'], static fn($x) => !extension_loaded($x)));
        $add($missing ? 'fail' : 'ok', $g, __('gl_ext'), $missing ? implode(', ', $missing) : '');
        $notWritable = array_values(array_filter(['storage', 'storage/logs', 'storage/backups', 'storage/private', 'public/uploads'], static fn($d) => !is_writable($root . '/' . $d)));
        $add($notWritable ? 'fail' : 'ok', $g, __('gl_writable'), $notWritable ? implode(', ', $notWritable) : '');
        $beat = strtotime((string) setting('cron_last_heartbeat', '')) ?: 0;
        $add($beat > time() - 1800 ? 'ok' : 'fail', $g, __('gl_cron'), $beat ? __('cron_last_run', ['date' => dt(date('Y-m-d H:i:s', $beat), 'd M Y, h:i A')]) : __('gl_cron_fix'), 'admin/settings/backup');
        $lastBackup = strtotime((string) setting('cron_last_backup', '')) ?: 0;
        $add($lastBackup > time() - 2 * 86400 ? 'ok' : 'warn', $g, __('gl_backup'), $lastBackup ? dt(date('Y-m-d H:i:s', $lastBackup), 'd M Y') : __('gl_backup_fix'), 'admin/settings/backup');

        /* ---------- Shop information ---------- */
        $g = __('gl_g_shop');
        $phone = trim((string) setting('contact_phone', ''));
        $add($phone !== '' && !preg_match('/0{6,}/', $phone) ? 'ok' : 'fail', $g, __('gl_phone'), $phone, 'admin/settings/general');
        $add(filter_var((string) setting('contact_email', ''), FILTER_VALIDATE_EMAIL) ? 'ok' : 'fail', $g, __('gl_email_addr'), (string) setting('contact_email', ''), 'admin/settings/general');
        $add(trim((string) setting('contact_address', '')) !== '' ? 'ok' : 'warn', $g, __('gl_address'), '', 'admin/settings/general');
        $add((string) setting('site_logo', '') !== '' ? 'ok' : 'warn', $g, __('gl_logo'), '', 'admin/settings/general');
        $add((string) setting('site_favicon', '') !== '' ? 'ok' : 'warn', $g, __('gl_favicon'), '', 'admin/settings/general');
        $social = array_filter([setting('facebook_url', ''), setting('whatsapp_number', '')]);
        $add($social ? 'ok' : 'warn', $g, __('gl_social'), '', 'admin/settings/general');
        $needPages = ['privacy-policy', 'terms-conditions', 'return-refund-policy', 'contact-us'];
        $have = array_column($db->fetchAll('SELECT slug FROM pages WHERE is_active = 1'), 'slug');
        $lack = array_values(array_diff($needPages, $have));
        $add($lack ? 'fail' : 'ok', $g, __('gl_pages'), $lack ? implode(', ', $lack) : '', 'admin/pages');

        /* ---------- Catalogue ---------- */
        $g = __('gl_g_catalog');
        $demo = setting('demo_data', '');
        $hasDemo = is_array($demo) ? (bool) array_filter($demo) : trim((string) $demo, " []{}\"") !== '';
        $add($hasDemo ? 'fail' : 'ok', $g, __('gl_demo'), $hasDemo ? __('gl_demo_fix') : '');
        $active = (int) $db->fetchColumn("SELECT COUNT(*) FROM products WHERE status = 'active' AND deleted_at IS NULL");
        $drafts = (int) $db->fetchColumn("SELECT COUNT(*) FROM products WHERE status = 'draft' AND deleted_at IS NULL");
        $add($active >= 20 ? 'ok' : 'fail', $g, __('gl_products', ['n' => num($active)]), $drafts ? __('gl_drafts', ['n' => num($drafts)]) : '', 'admin/products?status=draft');
        $noImg = (int) $db->fetchColumn("SELECT COUNT(*) FROM products p WHERE p.status = 'active' AND p.deleted_at IS NULL AND NOT EXISTS (SELECT 1 FROM product_images i WHERE i.product_id = p.id)");
        $add($noImg ? 'warn' : 'ok', $g, __('gl_no_image'), $noImg ? __('gl_no_image_n', ['n' => num($noImg)]) : '', 'admin/products');
        $banners = (int) $db->fetchColumn("SELECT COUNT(*) FROM banners WHERE is_active = 1 AND position = 'home_slider'");
        $add($banners ? 'ok' : 'warn', $g, __('gl_banners'), '', 'admin/banners?position=home_slider');
        $testOrders = (int) $db->fetchColumn('SELECT COUNT(*) FROM orders');
        $add($testOrders ? 'warn' : 'ok', $g, __('gl_orders'), $testOrders ? __('gl_orders_n', ['n' => num($testOrders)]) : '', 'admin/orders');

        /* ---------- Orders, payment, delivery ---------- */
        $g = __('gl_g_orders');
        $pays = array_filter(['cod' => setting('cod_enabled', true), 'bkash' => setting('bkash_enabled'), 'nagad' => setting('nagad_enabled'), 'rocket' => setting('rocket_enabled'), 'sslcommerz' => setting('sslcommerz_enabled')]);
        $add($pays ? 'ok' : 'fail', $g, __('gl_payments'), implode(', ', array_map(static fn($k) => __('pm_' . $k), array_keys($pays))), 'admin/settings/orders');
        $mock = (bool) setting('courier_mock_mode', false);
        $add($mock ? 'fail' : 'ok', $g, __('gl_courier_mock'), $mock ? __('gl_courier_mock_fix') : '', 'admin/couriers');
        $c = Courier::findByCode(Courier::defaultCode());
        $cfg = $c ? Courier::config($c) : [];
        $ready = $c && (int) $c['is_active'] && ($c['code'] !== 'pathao' || (($cfg['password'] ?? '') !== '' && ($cfg['store_id'] ?? '') !== ''));
        $add($ready ? 'ok' : 'fail', $g, __('gl_courier', ['name' => $c['name'] ?? Courier::defaultCode()]), $ready ? '' : __('gl_courier_fix'), 'admin/couriers');
        $zones = (int) $db->fetchColumn('SELECT COUNT(*) FROM shipping_zones');
        $add($zones ? 'ok' : 'fail', $g, __('gl_shipping'), '', 'admin/shipping');

        /* ---------- Messages ---------- */
        $g = __('gl_g_messages');
        $mailOn = Messenger::mailDriver() !== 'log';
        $add($mailOn ? 'ok' : 'fail', $g, __('gl_mail'), $mailOn ? (string) setting('mail_from_address', '') : __('gl_mail_fix'), 'admin/settings/email');
        $smsOn = Messenger::smsDriver() !== 'log';
        $add($smsOn ? 'ok' : 'warn', $g, __('gl_sms'), $smsOn ? '' : __('gl_sms_fix'), 'admin/settings/sms');
        $failed = (int) $db->fetchColumn("SELECT COUNT(*) FROM message_logs WHERE status = 'failed' AND created_at > NOW() - INTERVAL 2 DAY");
        $add($failed ? 'warn' : 'ok', $g, __('gl_msg_failed'), $failed ? __('gl_msg_failed_n', ['n' => num($failed)]) : '', 'admin/messages?status=failed');

        /* ---------- SEO & tracking ---------- */
        $g = __('gl_g_seo');
        $add(SiteCode::valid('google_verification') !== '' ? 'ok' : 'warn', $g, __('gl_search_console'), __('gl_search_console_fix'), 'admin/settings/code');
        $add(SiteCode::valid('fb_pixel_id') !== '' ? 'ok' : 'warn', $g, __('gl_pixel'), '', 'admin/settings/code');
        $add(SiteCode::valid('gtm_id') !== '' || SiteCode::valid('ga4_id') !== '' ? 'ok' : 'warn', $g, __('gl_analytics'), '', 'admin/settings/code');
        $add(trim((string) setting('meta_description', '')) !== '' ? 'ok' : 'warn', $g, __('gl_meta'), '', 'admin/settings/general');

        /* ---------- People ---------- */
        $g = __('gl_g_people');
        $admins = $db->fetchAll("SELECT email, phone FROM users WHERE user_type = 'super_admin' AND status = 'active' AND deleted_at IS NULL");
        $realMail = array_filter($admins, static fn($a) => filter_var((string) $a['email'], FILTER_VALIDATE_EMAIL) && !preg_match('/^admin@(example|sasthobazar)\./', (string) $a['email']));
        $add($realMail ? 'ok' : 'warn', $g, __('gl_admin_email'), __('gl_admin_email_fix'), 'admin/profile');
        $add('warn', $g, __('gl_admin_password'), __('gl_admin_password_fix'), 'admin/profile#password');
        return $out;
    }

    /** [ok, warn, fail] counts. */
    public static function summary(array $checks): array
    {
        $n = ['ok' => 0, 'warn' => 0, 'fail' => 0];
        foreach ($checks as $c) {
            $n[$c['status']]++;
        }
        return $n;
    }
}
