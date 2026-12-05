<?php
declare(strict_types=1);

/**
 * Move customer accounts between two copies of this shop (local → live).
 *  - Export: one CSV per customer with the saved addresses (as JSON, places by name) and the password hash,
 *    so customers keep their own password on the other site. The file is personal data: keep it private, delete it after use.
 *  - Import: a customer whose mobile or email is already on this site is left as it is (never overwritten).
 *    No welcome email / SMS is sent for imported accounts.
 */
final class CustomerTransfer
{
    public const COLUMNS = ['name', 'phone', 'email', 'status', 'gender', 'date_of_birth', 'blood_group', 'lang',
                            'email_verified_at', 'phone_verified_at', 'created_at', 'password_hash', 'addresses'];
    public const MAX_ROWS = 20000;
    public const MAX_BYTES = 10 * 1024 * 1024;
    private const MAX_REPORTED = 200;

    /** @return array<int, array<int, string>> rows for the CSV (same order as COLUMNS) */
    public static function exportRows(): array
    {
        $db = Database::getInstance();
        $users = $db->fetchAll("SELECT * FROM users WHERE user_type = 'customer' AND deleted_at IS NULL ORDER BY id");
        $loc = array_column($db->fetchAll('SELECT id, name_en FROM locations'), 'name_en', 'id');
        $addr = [];
        foreach ($db->fetchAll('SELECT a.* FROM addresses a JOIN users u ON u.id = a.user_id WHERE u.user_type = \'customer\' AND u.deleted_at IS NULL ORDER BY a.is_default DESC, a.id') as $a) {
            $addr[(int) $a['user_id']][] = [
                'label' => $a['label'], 'recipient_name' => $a['recipient_name'], 'phone' => $a['phone'], 'alt_phone' => $a['alt_phone'],
                'division' => $loc[$a['division_id']] ?? null, 'district' => $loc[$a['district_id']] ?? null, 'upazila' => $loc[$a['upazila_id']] ?? null,
                'address_line' => $a['address_line'], 'postcode' => $a['postcode'], 'is_default' => (int) $a['is_default'],
            ];
        }
        $rows = [];
        foreach ($users as $u) {
            $row = [];
            foreach (self::COLUMNS as $c) {
                $row[] = $c === 'addresses'
                    ? (isset($addr[(int) $u['id']]) ? json_encode($addr[(int) $u['id']], JSON_UNESCAPED_UNICODE) : '')
                    : (string) ($u[$c] ?? '');
            }
            $rows[] = $row;
        }
        return $rows;
    }

    /** Upload check for the customer file. */
    public static function validateUpload(?array $f): ?string
    {
        if (!$f) {
            return __('import_choose_file');
        }
        if (in_array($f['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) || $f['size'] > self::MAX_BYTES) {
            return __('import_file_too_large', ['mb' => self::MAX_BYTES / 1048576]);
        }
        if ($f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) {
            return __('upload_failed', ['name' => basename((string) $f['name'])]);
        }
        if (strtolower(pathinfo((string) $f['name'], PATHINFO_EXTENSION)) !== 'csv') {
            return __('import_not_csv');
        }
        return null;
    }

    /**
     * @return array{fatal:?string, errors:array, total:int, created:int, skipped:int, addresses:int, no_password:int, dry_run:bool}
     */
    public static function import(string $path, bool $dryRun): array
    {
        $res = ['fatal' => null, 'errors' => [], 'errors_total' => 0, 'total' => 0, 'created' => 0, 'skipped' => 0, 'skipped_list' => [],
                'addresses' => 0, 'no_password' => 0, 'dry_run' => $dryRun];
        $content = preg_replace('/^\xEF\xBB\xBF/', '', (string) file_get_contents($path));
        $h = fopen('php://temp', 'r+');
        fwrite($h, $content);
        rewind($h);
        $header = fgetcsv($h);
        $header = $header ? array_map(static fn($c) => strtolower(trim((string) $c)), $header) : [];
        if (!in_array('name', $header, true) || (!in_array('phone', $header, true) && !in_array('email', $header, true))) {
            fclose($h);
            $res['fatal'] = __('xfer_cust_bad_file');
            return $res;
        }
        $db = Database::getInstance();
        $roleId = $db->fetchColumn("SELECT id FROM roles WHERE slug = 'customer'");
        $locs = [];
        foreach ($db->fetchAll('SELECT id, parent_id, type, name_en FROM locations') as $l) {
            $locs[$l['type']][mb_strtolower(trim((string) $l['name_en']))][] = $l;
        }
        $place = static function (string $type, ?string $name, ?int $parent) use ($locs): ?int {
            $list = $locs[$type][mb_strtolower(trim((string) $name))] ?? [];
            foreach ($list as $l) {
                if ($parent === null || (int) $l['parent_id'] === $parent) {
                    return (int) $l['id'];
                }
            }
            return null;
        };

        $plan = [];
        $seen = [];
        $line = 1;
        $err = static function (int $line, string $field, string $msg) use (&$res): void {
            $res['errors_total']++;
            if (count($res['errors']) < self::MAX_REPORTED) {
                $res['errors'][] = ['line' => $line, 'field' => $field, 'message' => $msg];
            }
        };
        while (($raw = fgetcsv($h)) !== false) {
            $line++;
            if ($raw === [null] || !array_filter($raw, static fn($v) => trim((string) $v) !== '')) {
                continue;
            }
            if (++$res['total'] > self::MAX_ROWS) {
                $res['fatal'] = __('import_too_many_rows', ['n' => num(self::MAX_ROWS)]);
                break;
            }
            $r = [];
            foreach ($header as $i => $k) {
                $v = trim((string) ($raw[$i] ?? ''));
                $r[$k] = preg_match("/^'[=+\\-@]/", $v) ? substr($v, 1) : $v; // undo the export's spreadsheet-formula guard
            }
            $name = mb_substr($r['name'] ?? '', 0, 150);
            $phone = ($r['phone'] ?? '') !== '' ? Auth::normalizePhone(bn_to_en_digits($r['phone'])) : '';
            $email = mb_strtolower($r['email'] ?? '');
            if ($name === '') {
                $err($line, 'name', __('v_required'));
                continue;
            }
            if ($phone === '' && $email === '') {
                $err($line, 'phone', __('xfer_cust_need_contact'));
                continue;
            }
            if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $err($line, 'email', __('v_email'));
                continue;
            }
            if (mb_strlen($phone) > 20) {
                $err($line, 'phone', __('v_phone'));
                continue;
            }
            foreach (array_filter(['p:' . $phone => $phone, 'e:' . $email => $email]) as $key => $v) {
                if (isset($seen[$key])) {
                    $err($line, str_starts_with($key, 'p:') ? 'phone' : 'email', __('xfer_cust_dup', ['line' => num($seen[$key])]));
                    continue 2;
                }
            }
            $exists = $db->fetchColumn('SELECT id FROM users WHERE (phone = :p AND :p2 <> \'\') OR (email = :e AND :e2 <> \'\') LIMIT 1',
                ['p' => $phone, 'p2' => $phone, 'e' => $email, 'e2' => $email]);
            if ($exists) {
                $res['skipped']++;
                if (count($res['skipped_list']) < 50) {
                    $res['skipped_list'][] = $name . ' (' . ($phone ?: $email) . ')';
                }
                continue;
            }
            if ($phone !== '') {
                $seen['p:' . $phone] = $line;
            }
            if ($email !== '') {
                $seen['e:' . $email] = $line;
            }
            $hash = $r['password_hash'] ?? '';
            if ($hash === '' || password_get_info($hash)['algo'] === null || password_get_info($hash)['algoName'] === 'unknown') {
                $hash = password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT); // they use "forgot password" on the new site
                $res['no_password']++;
            }
            $date = static fn(string $k) => ($v = $r[$k] ?? '') !== '' && strtotime($v) ? date('Y-m-d H:i:s', strtotime($v)) : null;
            $user = [
                'role_id' => $roleId ? (int) $roleId : null, 'user_type' => 'customer', 'name' => $name,
                'phone' => $phone !== '' ? $phone : null, 'email' => $email !== '' ? $email : null, 'password_hash' => $hash,
                'status' => in_array($r['status'] ?? '', ['active', 'inactive', 'banned'], true) ? $r['status'] : 'active',
                'gender' => in_array($r['gender'] ?? '', ['male', 'female', 'other'], true) ? $r['gender'] : null,
                'date_of_birth' => ($r['date_of_birth'] ?? '') !== '' && strtotime($r['date_of_birth']) ? date('Y-m-d', strtotime($r['date_of_birth'])) : null,
                'blood_group' => preg_match('/^(A|B|AB|O)[+-]$/', $r['blood_group'] ?? '') ? $r['blood_group'] : null,
                'lang' => ($r['lang'] ?? '') === 'en' ? 'en' : 'bn',
                'email_verified_at' => $date('email_verified_at'), 'phone_verified_at' => $date('phone_verified_at'),
                'created_at' => $date('created_at') ?? date('Y-m-d H:i:s'),
            ];
            $addresses = [];
            $list = ($r['addresses'] ?? '') !== '' ? json_decode($r['addresses'], true) : [];
            if (!is_array($list)) {
                $err($line, 'addresses', __('xfer_cust_bad_addresses'));
                continue;
            }
            foreach (array_slice($list, 0, 20) as $a) {
                if (!is_array($a) || trim((string) ($a['address_line'] ?? '')) === '') {
                    continue;
                }
                $div = $place('division', $a['division'] ?? null, null);
                $dis = $place('district', $a['district'] ?? null, $div);
                $upa = $place('upazila', $a['upazila'] ?? null, $dis);
                $addresses[] = [
                    'label' => mb_substr((string) ($a['label'] ?? ''), 0, 50) ?: null,
                    'recipient_name' => mb_substr((string) ($a['recipient_name'] ?? '') ?: $name, 0, 150),
                    'phone' => mb_substr((string) ($a['phone'] ?? '') ?: $phone, 0, 20),
                    'alt_phone' => mb_substr((string) ($a['alt_phone'] ?? ''), 0, 20) ?: null,
                    'division_id' => $div, 'district_id' => $dis, 'upazila_id' => $upa,
                    'address_line' => mb_substr((string) $a['address_line'], 0, 255),
                    'postcode' => mb_substr((string) ($a['postcode'] ?? ''), 0, 10) ?: null,
                    'is_default' => !empty($a['is_default']) ? 1 : 0,
                ];
            }
            $res['addresses'] += count($addresses);
            $plan[] = [$user, $addresses];
        }
        fclose($h);
        $res['created'] = count($plan);
        if ($res['fatal'] || $res['errors_total'] || $dryRun || !$plan) {
            return $res;
        }
        try {
            $db->transaction(function (Database $db) use ($plan): void {
                foreach ($plan as [$user, $addresses]) {
                    $id = $db->insert('users', $user);
                    foreach ($addresses as $a) {
                        $db->insert('addresses', $a + ['user_id' => $id]);
                    }
                }
            });
        } catch (PDOException $e) {
            error_log('Customer import failed: ' . $e->getMessage());
            $res['fatal'] = __('import_db_error') . ($e->getCode() === '23000' ? ' (' . __('duplicate_value') . ')' : '');
            $res['created'] = 0;
        }
        return $res;
    }
}
