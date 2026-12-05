<?php
/**
 * SasthoBazar - build the live (production) package in ONE step.
 *
 *   C:\xampp\php\php.exe deploy\build-release.php
 *   options:  --url=https://sasthobazar.com   (the live address, default below)
 *             --out=C:\path\to\folder          (default: your Desktop\sasthobazar-live-YYYYMMDD)
 *             --no-db                          (files only, no database copy)
 *
 * It makes, in the output folder:
 *   sasthobazar-site.zip      the website, ready for public_html (debug off, https forced, secure cookies,
 *                             no local passwords, no logs / old backups / test files, no installer)
 *   sasthobazar-database.sql.gz  a copy of your shop's database (products, settings, pages, banners, users …)
 *   database.php              the database settings file to fill in with the cPanel database name / user / password
 *   GO-LIVE-STEPS.txt         what to do next (short version of docs/GO-LIVE.md)
 * Your local project is NOT changed.
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
$root = dirname(__DIR__);
$opt = getopt('', ['url::', 'out::', 'no-db']);
$liveUrl = rtrim((string) ($opt['url'] ?? 'https://sasthobazar.com'), '/');
if (!preg_match('#^https://[a-z0-9.-]+(/[A-Za-z0-9._/-]*)?$#i', $liveUrl)) {
    fwrite(STDERR, "--url must start with https:// (e.g. https://sasthobazar.com)\n");
    exit(1);
}
// the Desktop the person sees: with OneDrive backup on, Windows shows OneDrive\Desktop, not the plain Desktop
$home = getenv('USERPROFILE') ?: getenv('HOME') ?: $root;
$desktop = $home . DIRECTORY_SEPARATOR . 'Desktop';
foreach ([getenv('OneDrive') ?: '', $home . DIRECTORY_SEPARATOR . 'OneDrive'] as $od) {
    if ($od !== '' && is_dir($od . DIRECTORY_SEPARATOR . 'Desktop')) {
        $desktop = $od . DIRECTORY_SEPARATOR . 'Desktop';
        break;
    }
}
$out = (string) ($opt['out'] ?? ((is_dir($desktop) ? $desktop : dirname($root)) . DIRECTORY_SEPARATOR . 'sasthobazar-live-' . date('Ymd-Hi')));
if (!is_dir($out) && !mkdir($out, 0775, true)) {
    fwrite(STDERR, "Cannot create {$out}\n");
    exit(1);
}
if (!class_exists(ZipArchive::class)) {
    fwrite(STDERR, "The PHP zip extension is needed (php.ini: extension=zip)\n");
    exit(1);
}
$say = static fn(string $m) => print('  ' . $m . "\n");
echo "SasthoBazar release → {$out}\n";

/* ---------- 1. which files go live ---------- */
$skip = [
    '#^\.git(/|$)#', '#^\.claude(/|$)#', '#^\.vscode(/|$)#', '#^\.idea(/|$)#', '#^node_modules(/|$)#',
    '#^databaseBackup(/|$)#',                     // local SQL copies
    '#^install(/|$)#',                            // the installer resets the database - never on a live site
    '#^storage/logs/.+#', '#^storage/backups/.+#', '#^storage/cron\.lock$#', '#^storage/private/cache/.+#',
    '#^config/database\.php$#',                   // local database password - the server gets its own
    '#^(index\.html|admin\.html|db\.js)$#',       // old prototypes
    '#^dist(/|$)#', '#^deploy/build-release\.php$#',
    '#(^|/)(Thumbs\.db|\.DS_Store|desktop\.ini)$#i',
];
$files = [];
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST);
foreach ($it as $f) {
    $rel = str_replace('\\', '/', substr((string) $f, strlen($root) + 1));
    foreach ($skip as $re) {
        if (preg_match($re, $rel)) {
            continue 2;
        }
    }
    if ($f->isFile()) {
        $files[$rel] = (string) $f;
    }
}

/* ---------- 2. production versions of three files ---------- */
$override = [];
$cfg = (string) file_get_contents($root . '/config/config.php');
$cfg = preg_replace("/'debug'\s*=>\s*true/", "'debug'     => false", $cfg, 1);
$cfg = preg_replace("/'url'\s*=>\s*'[^']*'/", "'url'       => '" . $liveUrl . "'", $cfg, 1);
$cfg = preg_replace("/('session'\s*=>\s*\[[^\]]*?'secure'\s*=>\s*)false/s", '${1}true', $cfg, 1);
$override['config/config.php'] = $cfg;
$ht = (string) file_get_contents($root . '/.htaccess');
$ht = preg_replace('/^\s*#\s*(RewriteCond %\{HTTPS\} !=on)/m', '    $1', $ht, 1);
$ht = preg_replace('/^\s*#\s*(RewriteCond %\{HTTP:X-Forwarded-Proto\} !=https)/m', '    $1', $ht, 1);
$ht = preg_replace('/^\s*#\s*(RewriteRule \^ https:\/\/%\{HTTP_HOST\}%\{REQUEST_URI\} \[L,R=301\])/m', '    $1', $ht, 1);
$override['.htaccess'] = $ht;
$override['config/installed.lock'] = 'installed ' . date('c') . "\n";
$override['storage/logs/.gitkeep'] = '';
$override['storage/backups/.gitkeep'] = '';
foreach (['debug' => "'debug'     => false", 'url' => $liveUrl, 'secure' => 'secure'] as $k => $needle) {
    if (!str_contains($cfg, $needle)) {
        fwrite(STDERR, "Warning: could not set '{$k}' in config.php - check it by hand.\n");
    }
}
if (!preg_match('/^\s*RewriteCond %\{HTTPS\} !=on/m', $ht)) {
    fwrite(STDERR, "Warning: could not switch on 'force HTTPS' in .htaccess - check it by hand.\n");
}

/* ---------- 3. zip ---------- */
$zipPath = $out . DIRECTORY_SEPARATOR . 'sasthobazar-site.zip';
@unlink($zipPath);
$zip = new ZipArchive();
if ($zip->open($zipPath, ZipArchive::CREATE) !== true) {
    fwrite(STDERR, "Cannot write {$zipPath}\n");
    exit(1);
}
$n = 0;
foreach ($files as $rel => $abs) {
    if (isset($override[$rel])) {
        continue;
    }
    $zip->addFile($abs, $rel);
    $n++;
}
foreach ($override as $rel => $content) {
    $zip->addFromString($rel, $content);
    $n++;
}
$zip->close();
$say(sprintf('sasthobazar-site.zip      %d files, %.1f MB', $n, filesize($zipPath) / 1048576));

/* ---------- 4. database copy ---------- */
if (!isset($opt['no-db'])) {
    define('SKIP_INSTALL_CHECK', true);
    require $root . '/core/bootstrap.php';
    $name = Backup::create('release');
    $src = Backup::path($name);
    copy($src, $out . DIRECTORY_SEPARATOR . 'sasthobazar-database.sql.gz');
    @unlink($src); // only in the release folder, not left in storage/backups
    $say(sprintf('sasthobazar-database.sql.gz  %.1f MB', filesize($out . DIRECTORY_SEPARATOR . 'sasthobazar-database.sql.gz') / 1048576));
}

/* ---------- 5. database settings file to fill in + steps ---------- */
file_put_contents($out . DIRECTORY_SEPARATOR . 'database.php', <<<'PHP'
<?php
/**
 * Database connection for the LIVE site. Fill in the values from cPanel → MySQL Databases,
 * then upload this file to public_html/config/database.php (permission 600).
 */
return [
    'host'     => 'localhost',
    'port'     => 3306,
    'database' => 'CPANELUSER_sasthobazar',   // the database you created
    'username' => 'CPANELUSER_sbuser',        // the database user you created
    'password' => 'THE-STRONG-PASSWORD',      // that user's password
    'charset'  => 'utf8mb4',
    'collation'=> 'utf8mb4_unicode_ci',
];
PHP);
$built = date('Y-m-d H:i');
file_put_contents($out . DIRECTORY_SEPARATOR . 'GO-LIVE-STEPS.txt', <<<TXT
SasthoBazar - go live at {$liveUrl}
Built: {$built}   (full guide with pictures of each step: docs/GO-LIVE.md)

1. cPanel → MultiPHP Manager: PHP 8.2 for sasthobazar.com.
2. cPanel → MySQL Databases: create a database + a user (strong password), add the user to the database with ALL PRIVILEGES.
3. cPanel → phpMyAdmin → that database → Import → sasthobazar-database.sql.gz → Go.
4. cPanel → File Manager → public_html → Upload sasthobazar-site.zip → Extract → delete the zip.
5. Fill in database.php (database name, user, password) → upload it to public_html/config/ → permission 600.
6. cPanel → SSL/TLS Status → Run AutoSSL. Open {$liveUrl} - you should see the padlock.
7. cPanel → Cron Jobs → every 5 minutes:
   /usr/local/bin/php /home/CPANELUSER/public_html/cron/cron.php >> /home/CPANELUSER/public_html/storage/logs/cron.log 2>&1
8. cPanel → Terminal (if you have it):  cd public_html && php database/migrate.php
9. Log in at {$liveUrl}/admin → Settings → Go-live check (লাইভ চেকলিস্ট) and fix every red item:
   change the admin password, hotline, logo, SMTP email, Pathao live password + Store ID + mock mode off,
   remove demo data, publish products.
10. Place one real test order (cash on delivery), check the emails, then cancel it.
TXT
);
$say('database.php              fill in, then upload to public_html/config/');
$say('GO-LIVE-STEPS.txt         the steps');
echo "Done. Keep sasthobazar-database.sql.gz private (it contains customer data).\n";
