<?php
declare(strict_types=1);

/**
 * CSV import for the simple lists: categories, brands, suppliers.
 * The file is the same one "Export CSV" makes, so export → change in Excel → import works; columns that only inform
 * (id, products, path ...) are skipped. A row is matched to an existing record by slug (categories, brands) or name
 * (brands, suppliers): found = updated, not found = created. On an update an empty cell keeps the current value.
 * All or nothing: when any row has a problem nothing is saved. Pictures / logos are not part of the file.
 */
class ListImport
{
    public const KINDS = ['categories', 'brands', 'suppliers'];
    public const MAX_BYTES = 2097152;
    public const MAX_ROWS = 5000;
    private const MAX_ERRORS = 200;

    /** kind => column => rule (see check()) */
    private const COLUMNS = [
        'categories' => [
            'name_en' => 'text:150', 'name_bn' => 'text:150', 'slug' => 'slug', 'parent_slug' => 'slug', 'icon' => 'text:100', 'description' => 'text:5000',
            'requires_prescription' => 'bool', 'commission_rate' => 'percent', 'sort_order' => 'int', 'is_featured' => 'bool', 'is_active' => 'bool',
            'meta_title' => 'text:255', 'meta_title_bn' => 'text:255', 'meta_description' => 'text:500', 'meta_description_bn' => 'text:500',
        ],
        'brands' => [
            'name' => 'text:150', 'name_bn' => 'text:150', 'slug' => 'slug', 'is_manufacturer' => 'bool', 'country' => 'text:80', 'website' => 'url', 'description' => 'text:5000',
            'is_featured' => 'bool', 'is_active' => 'bool',
            'meta_title' => 'text:255', 'meta_title_bn' => 'text:255', 'meta_description' => 'text:500', 'meta_description_bn' => 'text:500',
        ],
        'suppliers' => [
            'name' => 'text:150', 'contact_person' => 'text:150', 'phone' => 'text:20', 'email' => 'email', 'address' => 'text:255',
            'drug_license_no' => 'text:100', 'tin_no' => 'text:50', 'payment_terms' => 'text:100', 'notes' => 'text:5000', 'is_active' => 'bool',
        ],
    ];
    /** columns of our own export that are information only */
    private const IGNORED = ['id', 'parent_id', 'path', 'products', 'created_at', 'purchase_orders', 'received_value', 'last_received'];
    private const ALIASES = ['active' => 'is_active', 'name' => 'name', 'category' => 'name_en', 'parent' => 'parent_slug', 'featured' => 'is_featured'];

    private string $kind;
    private array $errors = [];
    private int $errorsTotal = 0;
    private array $warnings = [];

    public function __construct(string $kind)
    {
        $this->kind = in_array($kind, self::KINDS, true) ? $kind : 'brands';
    }

    public static function nameColumn(string $kind): string
    {
        return $kind === 'categories' ? 'name_en' : 'name';
    }

    /** @return string[] columns of the template / accepted in a file */
    public static function columns(string $kind): array
    {
        return array_keys(self::COLUMNS[$kind]);
    }

    /** Example rows for the template file. */
    public static function sampleRows(string $kind): array
    {
        return [
            'categories' => [
                ['Skin Care', 'ত্বকের যত্ন', 'skin-care', '', 'bi-droplet', '', '0', '', '10', '0', '1', '', '', '', ''],
                ['Face Wash', 'ফেস ওয়াশ', 'face-wash', 'skin-care', '', '', '0', '8', '1', '0', '1', '', '', '', ''],
            ],
            'brands' => [
                ['Example Pharma Ltd.', 'এক্সাম্পল ফার্মা', 'example-pharma', '1', 'Bangladesh', 'https://example.com', '', '0', '1', '', '', '', ''],
            ],
            'suppliers' => [
                ['Example Distribution', 'Mr. Rahim', '01700000000', 'sales@example.com', 'Mitford Road, Dhaka', 'DL-12345', '', '30 days credit', '', '1'],
            ],
        ][$kind];
    }

    public static function validateUpload(array $f): ?string
    {
        if (in_array($f['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) || $f['size'] > self::MAX_BYTES) {
            return __('import_file_too_large', ['mb' => self::MAX_BYTES / 1048576]);
        }
        if ($f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) {
            return __('upload_failed', ['name' => basename($f['name'])]);
        }
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']) ?: '';
        $okMime = str_starts_with($mime, 'text/') || in_array($mime, ['application/csv', 'application/vnd.ms-excel', 'application/octet-stream'], true);
        if (!in_array(strtolower(pathinfo($f['name'], PATHINFO_EXTENSION)), ['csv', 'txt'], true) || !$okMime) {
            return __('import_not_csv');
        }
        return (int) $f['size'] === 0 ? __('import_empty') : null;
    }

    /**
     * @param array $o dry_run, update_existing, can_create, can_edit
     * @return array{fatal:?string, errors:array, errors_total:int, warnings:array, total:int, created:int, updated:int, skipped:int, dry_run:bool}
     */
    public function import(string $path, array $o): array
    {
        $res = ['fatal' => null, 'errors' => [], 'errors_total' => 0, 'warnings' => [], 'total' => 0, 'created' => 0, 'updated' => 0, 'skipped' => 0, 'dry_run' => !empty($o['dry_run'])];
        [$rows, $fatal] = $this->read($path);
        if ($fatal) {
            return ['fatal' => $fatal, 'warnings' => $this->warnings] + $res;
        }
        $res['total'] = count($rows);
        $plan = $this->plan($rows, $o, $res);
        $res['warnings'] = $this->warnings;
        if ($this->errors) {
            return ['errors' => $this->errors, 'errors_total' => $this->errorsTotal] + $res;
        }
        if ($res['dry_run']) {
            return $res;
        }
        try {
            Database::getInstance()->transaction(fn(Database $db) => $this->save($db, $plan));
        } catch (Throwable $e) {
            error_log('[list-import ' . $this->kind . '] ' . $e->getMessage());
            return ['fatal' => __('import_db_error')] + $res;
        }
        Category::clearCache();
        return $res;
    }

    /* ---------------- reading ---------------- */

    /** @return array{0: array<int, array{0:int, 1:array}>, 1: ?string} [[line, row], ...], fatal message */
    private function read(string $path): array
    {
        $content = (string) preg_replace('/^\xEF\xBB\xBF/', '', (string) file_get_contents($path));
        if (!mb_check_encoding($content, 'UTF-8')) {
            $content = mb_convert_encoding($content, 'UTF-8', 'Windows-1252');
            $this->warnings[] = __('import_encoding_converted');
        }
        if (trim($content) === '') {
            return [[], __('import_empty')];
        }
        $first = (string) strtok($content, "\r\n");
        $delims = [',' => substr_count($first, ','), ';' => substr_count($first, ';'), "\t" => substr_count($first, "\t")];
        arsort($delims);
        $delim = (string) array_key_first($delims);
        $h = fopen('php://temp', 'r+');
        fwrite($h, $content);
        rewind($h);
        $known = self::COLUMNS[$this->kind];
        $header = [];
        foreach (fgetcsv($h, 0, $delim) ?: [] as $i => $col) {
            $key = strtolower(trim((string) preg_replace('/\s+/', '_', trim((string) $col))));
            $key = isset($known[$key]) ? $key : (self::ALIASES[$key] ?? $key);
            if (isset($known[$key])) {
                if (in_array($key, $header, true)) {
                    return [[], __('import_duplicate_column', ['col' => $key])];
                }
                $header[$i] = $key;
            } elseif ($key !== '' && !in_array($key, self::IGNORED, true)) {
                $this->warnings[] = __('import_unknown_column', ['col' => mb_substr((string) $col, 0, 50)]);
            }
        }
        if (!in_array(self::nameColumn($this->kind), $header, true)) {
            return [[], __('limp_missing_name', ['col' => self::nameColumn($this->kind)])];
        }
        $rows = [];
        $line = 1;
        while (($cells = fgetcsv($h, 0, $delim)) !== false) {
            $line++;
            if ($cells === [null] || implode('', array_map('trim', array_map('strval', $cells))) === '') {
                continue;
            }
            if (count($rows) >= self::MAX_ROWS) {
                return [[], __('import_too_many_rows', ['n' => num(self::MAX_ROWS)])];
            }
            $row = [];
            foreach ($header as $i => $key) {
                $v = trim((string) ($cells[$i] ?? ''));
                if (strlen($v) > 1 && $v[0] === "'" && in_array($v[1], ['=', '+', '-', '@'], true)) {
                    $v = substr($v, 1); // undo the formula guard of our own export
                }
                $row[$key] = $v;
            }
            $rows[] = [$line, $row];
        }
        fclose($h);
        return $rows ? [$rows, null] : [[], __('import_no_rows')];
    }

    private function err(int $line, string $field, string $msg): void
    {
        $this->errorsTotal++;
        if (count($this->errors) < self::MAX_ERRORS) {
            $this->errors[] = ['line' => $line, 'field' => $field, 'message' => $msg];
        }
    }

    /** One cell → value for the database, or false after reporting a problem. Empty cells give null. */
    private function check(int $line, string $col, string $rule, string $v): mixed
    {
        if ($v === '') {
            return null;
        }
        [$type, $arg] = array_pad(explode(':', $rule), 2, '');
        switch ($type) {
            case 'text':
                if (mb_strlen($v) > (int) $arg) {
                    $this->err($line, $col, __('v_max', ['n' => num((int) $arg)]));
                    return false;
                }
                return $v;
            case 'slug':
                $s = Helpers::slugify($v);
                if ($s === '' || mb_strlen($s) > 180) {
                    $this->err($line, $col, __('limp_bad_slug'));
                    return false;
                }
                return $s;
            case 'bool':
                $l = strtolower($v);
                if (in_array($l, ['1', 'yes', 'y', 'true', 'active', 'হ্যাঁ'], true)) {
                    return 1;
                }
                if (in_array($l, ['0', 'no', 'n', 'false', 'inactive', 'না'], true)) {
                    return 0;
                }
                $this->err($line, $col, __('import_bool'));
                return false;
            case 'int':
                if (!preg_match('/^-?\d{1,6}$/', $v)) {
                    $this->err($line, $col, __('limp_bad_number'));
                    return false;
                }
                return (int) $v;
            case 'percent':
                $n = rtrim($v, '% ');
                if (!is_numeric($n) || (float) $n < 0 || (float) $n > 100) {
                    $this->err($line, $col, __('limp_bad_percent'));
                    return false;
                }
                return number_format((float) $n, 2, '.', '');
            case 'email':
                if (!filter_var($v, FILTER_VALIDATE_EMAIL) || mb_strlen($v) > 191) {
                    $this->err($line, $col, __('limp_bad_email'));
                    return false;
                }
                return $v;
            case 'url':
                if (!preg_match('#^https?://[^\s<>"]+$#i', $v) || mb_strlen($v) > 255) {
                    $this->err($line, $col, __('limp_bad_url'));
                    return false;
                }
                return $v;
        }
        return $v;
    }

    /* ---------------- planning ---------------- */

    /** @return array<int, array> planned writes: ['line', 'id' (0 = new), 'data', 'parent_slug' (categories)] */
    private function plan(array $rows, array $o, array &$res): array
    {
        $kind = $this->kind;
        $nameCol = self::nameColumn($kind);
        $db = Database::getInstance();
        $existing = $db->fetchAll('SELECT * FROM `' . $kind . '`');
        $bySlug = $byName = [];
        foreach ($existing as $e) {
            if (isset($e['slug'])) {
                $bySlug[(string) $e['slug']] = $e;
            }
            $byName[mb_strtolower(trim((string) $e[$nameCol]))] = $e;
        }
        $plan = [];
        $seen = [];      // match key → line (duplicates inside the file)
        $newSlugs = [];  // slugs this file creates
        foreach ($rows as [$line, $r]) {
            $data = [];
            $ok = true;
            foreach (self::COLUMNS[$kind] as $col => $rule) {
                if (!array_key_exists($col, $r)) {
                    continue;
                }
                $v = $this->check($line, $col, $rule, $r[$col]);
                if ($v === false) {
                    $ok = false;
                } elseif ($v !== null) {
                    $data[$col] = $v;
                }
            }
            $name = (string) ($data[$nameCol] ?? '');
            if ($name === '') {
                $this->err($line, $nameCol, __('v_required'));
                $ok = false;
            }
            if (!$ok) {
                continue;
            }
            // find the record this row belongs to
            $slug = (string) ($data['slug'] ?? '');
            $found = null;
            if ($kind !== 'suppliers' && $slug !== '' && isset($bySlug[$slug])) {
                $found = $bySlug[$slug];
            } elseif ($kind !== 'categories' && $slug === '' && isset($byName[mb_strtolower($name)])) {
                $found = $byName[mb_strtolower($name)]; // categories may share a name under different parents: slug only
            } elseif ($kind === 'suppliers' && isset($byName[mb_strtolower($name)])) {
                $found = $byName[mb_strtolower($name)];
            }
            $key = $found ? 'id:' . $found['id'] : 'new:' . ($slug !== '' ? $slug : mb_strtolower($name) . '|' . ($data['parent_slug'] ?? ''));
            if (isset($seen[$key])) {
                $this->err($line, $nameCol, __('limp_dup_in_file', ['line' => num($seen[$key])]));
                continue;
            }
            $seen[$key] = $line;

            $parentSlug = null;
            if ($kind === 'categories') {
                $parentSlug = array_key_exists('parent_slug', $r) ? (string) ($data['parent_slug'] ?? '') : null; // null = column not in the file
                unset($data['parent_slug']);
            }
            if ($found) {
                if (empty($o['update_existing'])) {
                    $res['skipped']++;
                    continue;
                }
                if (empty($o['can_edit'])) {
                    $this->err($line, $nameCol, __('limp_no_edit'));
                    continue;
                }
                // the name of another record must stay unique where the table demands it
                if ($kind !== 'categories' && isset($byName[mb_strtolower($name)]) && (int) $byName[mb_strtolower($name)]['id'] !== (int) $found['id']) {
                    $this->err($line, $nameCol, __('limp_name_taken', ['name' => $name]));
                    continue;
                }
                unset($data['slug']); // matched by it, or (matched by name) the web address stays as it is
                $res['updated']++;
                $plan[] = ['line' => $line, 'id' => (int) $found['id'], 'data' => $data, 'parent_slug' => $parentSlug, 'slug' => (string) ($found['slug'] ?? '')];
                continue;
            }
            if (empty($o['can_create'])) {
                $this->err($line, $nameCol, __('limp_no_create'));
                continue;
            }
            if ($kind !== 'suppliers') {
                // a new record: its own web address, unique in the table and in this file
                $base = $slug !== '' ? $slug : (Helpers::slugify($name) ?: $kind . '-' . $line);
                $try = $base;
                for ($i = 2; isset($bySlug[$try]) || isset($newSlugs[$try]); $i++) {
                    $try = $base . '-' . $i;
                }
                $data['slug'] = $try;
                $newSlugs[$try] = $line;
            }
            $res['created']++;
            $plan[] = ['line' => $line, 'id' => 0, 'data' => $data, 'parent_slug' => $parentSlug, 'slug' => (string) ($data['slug'] ?? '')];
        }
        if ($kind === 'categories' && !$this->errors) {
            $this->checkParents($plan, $bySlug);
        }
        return $plan;
    }

    /** Every parent_slug must be an existing category or one this file creates, and no category may end up inside itself. */
    private function checkParents(array $plan, array $bySlug): void
    {
        $inFile = array_column($plan, null, 'slug');
        // parent of every category after the import, by slug
        $parentOf = [];
        $slugById = [];
        foreach ($bySlug as $slug => $c) {
            $slugById[(int) $c['id']] = $slug;
        }
        foreach ($bySlug as $slug => $c) {
            $parentOf[$slug] = $c['parent_id'] !== null ? ($slugById[(int) $c['parent_id']] ?? '') : '';
        }
        foreach ($plan as $p) {
            if ($p['parent_slug'] === null) {
                $parentOf[$p['slug']] = $parentOf[$p['slug']] ?? '';
                continue;
            }
            if ($p['parent_slug'] !== '' && !isset($bySlug[$p['parent_slug']]) && !isset($inFile[$p['parent_slug']])) {
                $this->err($p['line'], 'parent_slug', __('import_not_found', ['value' => $p['parent_slug']]));
                continue;
            }
            $parentOf[$p['slug']] = $p['parent_slug'];
        }
        foreach ($plan as $p) {
            $cur = $p['slug'];
            for ($i = 0; $i < 30 && $cur !== ''; $i++) {
                $cur = $parentOf[$cur] ?? '';
                if ($cur === $p['slug']) {
                    $this->err($p['line'], 'parent_slug', __('limp_parent_loop'));
                    break;
                }
            }
        }
    }

    /* ---------------- saving ---------------- */

    private function save(Database $db, array $plan): void
    {
        $kind = $this->kind;
        $ids = []; // slug → id, for parents created by this file
        if ($kind === 'categories') {
            foreach ($db->fetchAll('SELECT id, slug FROM categories') as $c) {
                $ids[(string) $c['slug']] = (int) $c['id'];
            }
        }
        $defaults = [
            'categories' => ['requires_prescription' => 0, 'sort_order' => 0, 'is_featured' => 0, 'is_active' => 1],
            'brands'     => ['is_manufacturer' => 0, 'is_featured' => 0, 'is_active' => 1],
            'suppliers'  => ['is_active' => 1, 'created_by' => Auth::id()],
        ][$kind];
        foreach ($plan as $p) {
            if ($p['id']) {
                if ($p['data']) {
                    $db->update($kind, $p['data'], 'id = :_id', ['_id' => $p['id']]);
                }
            } else {
                $newId = (int) $db->insert($kind, $p['data'] + $defaults);
                if ($kind === 'categories') {
                    $ids[$p['slug']] = $newId;
                }
            }
        }
        if ($kind === 'categories') { // parents last: a parent may come later in the file than its child
            foreach ($plan as $p) {
                if ($p['parent_slug'] === null) {
                    continue;
                }
                $db->update('categories', ['parent_id' => $p['parent_slug'] === '' ? null : $ids[$p['parent_slug']]], 'id = :_id', ['_id' => $ids[$p['slug']]]);
            }
        }
    }
}
