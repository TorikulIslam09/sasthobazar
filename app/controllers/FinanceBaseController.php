<?php
declare(strict_types=1);

/** Shared helpers for the Business finance pages (Admin → Investment & Cash). */
abstract class FinanceBaseController extends Controller
{
    /** Date range + list filters from the query string. */
    protected function listFilters(string $defaultFrom = ''): array
    {
        $ok = static fn(string $d) => FinLedger::validDate($d, true);
        $from = $ok(Helpers::str('from')) ? Helpers::str('from') : ($defaultFrom ?: date('Y-01-01'));
        $to = $ok(Helpers::str('to')) ? Helpers::str('to') : date('Y-m-d');
        if ($from > $to) {
            [$from, $to] = [$to, $from];
        }
        return ['from' => $from, 'to' => $to, 'q' => mb_substr(Helpers::str('q'), 0, 80)];
    }

    /** Back to a form with errors + old input. */
    protected function fail(array $errors, array $in, string $path): never
    {
        $_SESSION['_errors'] = $errors;
        Helpers::setOld($in);
        flash('error', count($errors) === 1 && isset($errors['_']) ? $errors['_'] : __('form_has_errors'));
        redirect($path);
    }

    /** Errors + old input for a form view (and clear them). */
    protected function formState(array $defaults): array
    {
        $old = $_SESSION['_old'] ?? null;
        $errors = $_SESSION['_errors'] ?? [];
        unset($_SESSION['_errors']);
        Helpers::clearOld();
        return [is_array($old) ? array_merge($defaults, $old) : $defaults, $errors];
    }

    /** Validate the money fields every form shares. */
    protected function moneyErrors(array $in, string $amountKey, string $dateKey, bool $needMethod = true): array
    {
        $e = [];
        if (!FinLedger::validAmount((string) ($in[$amountKey] ?? ''))) {
            $e[$amountKey] = __('fin_amount_positive');
        }
        if (!FinLedger::validDate((string) ($in[$dateKey] ?? ''))) {
            $e[$dateKey] = __('fin_bad_date');
        }
        if ($needMethod && !in_array($in['payment_method'] ?? '', FinLedger::METHODS, true)) {
            $e['payment_method'] = __('v_in');
        }
        if (mb_strlen((string) ($in['reference'] ?? '')) > 100) {
            $e['reference'] = __('v_max', ['n' => 100]);
        }
        return $e;
    }

    protected function streamReceipt(?string $path, ?string $name): never
    {
        if (!$path) {
            $this->notFound();
        }
        Audit::log('finance.receipt_view', null, null, null, ['file' => basename($path)]);
        PrivateFile::stream($path, pathinfo($name ?: basename($path), PATHINFO_FILENAME));
        exit;
    }
}
