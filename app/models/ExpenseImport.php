<?php
declare(strict_types=1);

/**
 * CSV import of business expenses (Finance -> Expenses). Same columns as the expense export.
 * Every row goes through Expense::create(), so numbering, account and duplicate-reference checks are the same as the form.
 * All-or-nothing: one bad row and nothing is saved. A row whose entry_no already exists is skipped (re-importing an export
 * file does not double the expenses).
 */
final class ExpenseImport
{
    public const COLUMNS = ['entry_date', 'category', 'title', 'amount', 'payment_method', 'account', 'paid_to', 'reference', 'description', 'notes'];
    public const REQUIRED = ['entry_date', 'category', 'title', 'amount', 'payment_method', 'account'];
    private const ALIASES = ['date' => 'entry_date', 'expense_date' => 'entry_date', 'method' => 'payment_method', 'category_name' => 'category',
                             'account_name' => 'account', 'name' => 'title', 'expense' => 'title', 'note' => 'notes', 'paid_by' => 'account'];
    private const MAX_ROWS = 5000;
    private const MAX_ERRORS = 200;

    /**
     * @param array $o dry_run, approve (approve now), by (user id)
     * @return array{fatal:?string, errors:array, errors_total:int, total:int, created:int, skipped:int, amount:float, dry_run:bool}
     */
    public static function run(string $path, array $o): array
    {
        $res = ['fatal' => null, 'errors' => [], 'errors_total' => 0, 'total' => 0, 'created' => 0, 'skipped' => 0, 'amount' => 0.0, 'dry_run' => !empty($o['dry_run'])];
        [$rows, $fatal] = self::read($path);
        if ($fatal) {
            return ['fatal' => $fatal] + $res;
        }
        $res['total'] = count($rows);
        $db = Database::getInstance();

        $cats = [];
        foreach (Expense::categories(true) as $c) {
            $cats[(string) $c['id']] = (int) $c['id'];
            $cats[mb_strtolower(trim((string) $c['name_en']))] = (int) $c['id'];
            if (trim((string) ($c['name_bn'] ?? '')) !== '') {
                $cats[mb_strtolower(trim((string) $c['name_bn']))] = (int) $c['id'];
            }
        }
        $accs = [];
        foreach (FinLedger::accounts(true) as $a) {
            $accs[(string) $a['id']] = (int) $a['id'];
            $accs[mb_strtolower(trim((string) $a['name']))] = (int) $a['id'];
        }
        $known = array_flip(array_map('strval', array_column($db->fetchAll("SELECT entry_no FROM account_entries WHERE type = 'expense'"), 'entry_no')));

        $errors = [];
        $err = static function (int $line, string $field, string $msg) use (&$errors, &$res): void {
            $res['errors_total']++;
            if (count($errors) < self::MAX_ERRORS) {
                $errors[] = ['line' => $line, 'field' => $field, 'message' => $msg];
            }
        };
        $plan = [];
        $refs = [];
        foreach ($rows as [$line, $r]) {
            if (($r['entry_no'] ?? '') !== '' && isset($known[$r['entry_no']])) {
                $res['skipped']++;
                continue;
            }
            $before = $res['errors_total'];
            foreach (self::REQUIRED as $c) {
                if (($r[$c] ?? '') === '') {
                    $err($line, $c, __('v_required'));
                }
            }
            if ($res['errors_total'] > $before) {
                continue;
            }
            $date = self::date($r['entry_date']);
            if (!$date || !FinLedger::validDate($date)) {
                $err($line, 'entry_date', __('fin_bad_date') . ' (YYYY-MM-DD)');
            }
            $amount = str_replace([',', '৳', ' '], '', strtr($r['amount'], ['০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4', '৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9']));
            if (!FinLedger::validAmount($amount)) {
                $err($line, 'amount', __('fin_amount_positive'));
            }
            $method = mb_strtolower($r['payment_method']);
            if (!in_array($method, FinLedger::METHODS, true)) {
                $err($line, 'payment_method', __('v_in') . ': ' . implode(', ', FinLedger::METHODS));
            }
            $cat = $cats[mb_strtolower($r['category'])] ?? null;
            if (!$cat) {
                $err($line, 'category', __('import_not_found', ['value' => $r['category']]));
            }
            $acc = $accs[mb_strtolower($r['account'])] ?? null;
            if (!$acc) {
                $err($line, 'account', __('import_not_found', ['value' => $r['account']]));
            }
            foreach (['title' => 150, 'paid_to' => 150, 'reference' => 100, 'description' => 500, 'notes' => 2000] as $c => $max) {
                if (mb_strlen($r[$c] ?? '') > $max) {
                    $err($line, $c, __('v_max', ['n' => $max]));
                }
            }
            $ref = trim($r['reference'] ?? '');
            if ($ref !== '' && $method !== 'cash') {
                $rk = $method . '|' . mb_strtolower($ref);
                if (isset($refs[$rk])) {
                    $err($line, 'reference', __('limp_dup_in_file', ['line' => num($refs[$rk])]));
                }
                $refs[$rk] = $line;
            }
            if ($res['errors_total'] > $before) {
                continue;
            }
            $plan[] = [$line, [
                'title' => $r['title'], 'category_id' => $cat, 'amount' => $amount, 'entry_date' => $date, 'payment_method' => $method,
                'account_id' => $acc, 'paid_to' => ($r['paid_to'] ?? '') ?: null, 'reference' => $ref ?: null,
                'description' => ($r['description'] ?? '') ?: null, 'notes' => ($r['notes'] ?? '') ?: null,
            ]];
            $res['amount'] += (float) $amount;
        }
        if ($errors) {
            return ['errors' => $errors] + $res;
        }
        if (!$plan) {
            return $res;
        }
        // write inside one transaction; a dry run does the same work and then rolls it back
        $line = 0;
        try {
            $db->transaction(static function () use ($plan, $o, &$line, &$res): void {
                foreach ($plan as [$line, $d]) {
                    Expense::create($d, null, !empty($o['approve']), (int) $o['by']);
                    $res['created']++;
                }
                if (!empty($o['dry_run'])) {
                    throw new ExpenseImportDryRun();
                }
            });
        } catch (ExpenseImportDryRun) {
            return $res;
        } catch (FinanceException $e) {
            return ['errors' => [['line' => $line, 'field' => 'reference', 'message' => $e->getMessage()]], 'errors_total' => 1, 'created' => 0] + $res;
        } catch (Throwable $e) {
            error_log('[expense-import] ' . $e->getMessage());
            return ['fatal' => __('import_db_error'), 'created' => 0] + $res;
        }
        return $res;
    }

    /** Accepts 2027-01-31, 31/01/2027, 31-01-2027 and Excel's 1/31/2027 is not guessed (day first). */
    private static function date(string $v): ?string
    {
        $v = trim($v);
        if (preg_match('/^\d{4}-\d{2}-\d{2}/', $v)) {
            return substr($v, 0, 10);
        }
        if (preg_match('#^(\d{1,2})[/.-](\d{1,2})[/.-](\d{4})$#', $v, $m)) {
            return sprintf('%04d-%02d-%02d', $m[3], $m[2], $m[1]);
        }
        return null;
    }

    /** @return array{0: array<int, array{0:int, 1:array}>, 1: ?string} */
    private static function read(string $path): array
    {
        $fh = fopen($path, 'rb');
        if (!$fh) {
            return [[], __('import_read_error')];
        }
        $head = fgetcsv($fh);
        if (!$head) {
            fclose($fh);
            return [[], __('import_empty')];
        }
        $head[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $head[0]);
        $cols = [];
        foreach ($head as $h) {
            $h = strtolower(trim(str_replace([' ', '-'], '_', (string) $h)));
            $cols[] = self::ALIASES[$h] ?? $h;
        }
        if (array_diff(['amount', 'title'], $cols) && array_diff(['amount', 'category'], $cols)) {
            fclose($fh);
            return [[], __('exi_bad_header', ['cols' => implode(', ', self::REQUIRED)])];
        }
        $rows = [];
        $line = 1;
        while (($row = fgetcsv($fh)) !== false) {
            $line++;
            if (count(array_filter($row, static fn($c) => trim((string) $c) !== '')) === 0) {
                continue;
            }
            if (count($rows) >= self::MAX_ROWS) {
                fclose($fh);
                return [[], __('import_too_many_rows', ['n' => num(self::MAX_ROWS)])];
            }
            $r = [];
            foreach ($cols as $i => $c) {
                $r[$c] = trim((string) ($row[$i] ?? ''));
            }
            $rows[] = [$line, $r];
        }
        fclose($fh);
        return [$rows, null];
    }
}

final class ExpenseImportDryRun extends RuntimeException
{
}
