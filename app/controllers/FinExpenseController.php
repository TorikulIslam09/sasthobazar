<?php
declare(strict_types=1);

/** Business finance: expenses with approval (expenses.view / create / edit / approve / delete). */
class FinExpenseController extends FinanceBaseController
{
    private function filters(): array
    {
        $f = $this->listFilters(date('Y-m-01'));
        $f['category'] = (int) Helpers::str('category') ?: null;
        $f['account'] = (int) Helpers::str('account') ?: null;
        $f['method'] = in_array(Helpers::str('method'), FinLedger::METHODS, true) ? Helpers::str('method') : '';
        $f['status'] = in_array(Helpers::str('status'), Expense::STATUSES, true) ? Helpers::str('status') : '';
        return $f;
    }

    public function index(): void
    {
        $f = $this->filters();
        $pg = new Paginator(Expense::search($f, 1, 0)['total'], 25);
        [$w, $p] = Expense::where($f);
        $this->view('admin/finance/expenses', [
            'title'      => __('fin_expenses'),
            'f'          => $f,
            'res'        => Expense::search($f, $pg->perPage, $pg->offset()),
            'pg'         => $pg,
            'categories' => Expense::categories(false),
            'accounts'   => FinLedger::accounts(),
            'byCategory' => $this->db->fetchAll(
                "SELECT c.name_en, c.name_bn, SUM(e.amount) AS amount FROM account_entries e JOIN account_categories c ON c.id = e.category_id
                  WHERE {$w} AND e.status = 'approved' GROUP BY c.id, c.name_en, c.name_bn ORDER BY amount DESC",
                $p
            ),
            'pendingAll' => (int) $this->db->fetchColumn("SELECT COUNT(*) FROM account_entries WHERE type = 'expense' AND deleted_at IS NULL AND status = 'pending'"),
        ], 'admin');
    }

    /** CSV import of expenses (same columns as the export). */
    public function importForm(): void
    {
        $this->importView(null, ['dry_run' => true, 'approve' => false]);
    }

    public function import(): void
    {
        $o = [
            'dry_run' => Helpers::str('dry_run') === '1',
            'approve' => Helpers::str('approve') === '1' && can('expenses.approve'),
            'by'      => (int) Auth::id(),
        ];
        $files = Upload::files('file');
        $error = $files ? DataExchange::validateUpload($files[0]) : __('import_choose_file');
        if ($error) {
            $this->importView(['fatal' => $error], $o);
            return;
        }
        $res = ExpenseImport::run($files[0]['tmp_name'], $o);
        if (empty($res['fatal']) && !$res['errors'] && !$o['dry_run'] && $res['created']) {
            Audit::log('finance.expense_import', 'account_entries', null, null, ['file' => mb_substr((string) $files[0]['name'], 0, 100), 'created' => $res['created'], 'approved' => $o['approve']]);
        }
        $this->importView($res, $o);
    }

    public function importTemplate(): void
    {
        $cat = Expense::categories()[0]['name_en'] ?? 'Rent';
        $acc = FinLedger::accounts(true)[0]['name'] ?? 'Cash in Hand';
        Helpers::csvDownload('expenses-import-template.csv', ExpenseImport::COLUMNS, [
            [date('Y-m-d'), $cat, 'Shop rent - ' . date('F'), '15000', 'cash', $acc, 'Landlord', '', '', ''],
        ]);
    }

    private function importView(?array $result, array $o): void
    {
        $this->view('admin/finance/expense_import', [
            'title'      => __('exi_title'),
            'result'     => $result,
            'o'          => $o,
            'categories' => Expense::categories(),
            'accounts'   => FinLedger::accounts(true),
        ], 'admin');
    }

    public function create(): void
    {
        $cash = $this->db->fetchColumn("SELECT id FROM fin_accounts WHERE type = 'cash' AND is_active = 1 ORDER BY id LIMIT 1");
        $this->form(null, ['entry_date' => date('Y-m-d'), 'payment_method' => 'cash', 'account_id' => $cash ?: '', 'approve_now' => can('expenses.approve') ? '1' : '']);
    }

    public function edit(string $id): void
    {
        $e = $this->expense((int) $id);
        if ($e['status'] === 'reversed') {
            flash('error', __('fin_reversed_locked'));
            redirect('admin/finance/expenses/' . (int) $id);
        }
        if ($e['status'] === 'approved' && !can('expenses.approve')) {
            Auth::forbidden();
        }
        $e['amount'] = (string) ((float) $e['amount'] + 0);
        $this->form($e, $e);
    }

    private function expense(int $id): array
    {
        $e = Expense::find($id);
        if (!$e) {
            $this->notFound();
        }
        return $e;
    }

    private function form(?array $e, array $defaults): void
    {
        [$input, $errors] = $this->formState($defaults);
        $this->view('admin/finance/expense_form', [
            'title'      => __($e ? 'fin_edit_expense' : 'fin_add_expense'),
            'e'          => $e,
            'input'      => $input,
            'errors'     => $errors,
            'categories' => Expense::categories(),
            'accounts'   => FinLedger::accounts(true),
        ], 'admin');
    }

    private function validated(string $back): array
    {
        $in = $this->postData();
        $e = $this->moneyErrors($in, 'amount', 'entry_date');
        $e += $this->validate($in, [
            'title' => 'required|max:150', 'category_id' => 'required|integer', 'account_id' => 'required|integer', 'paid_to' => 'max:150',
            'description' => 'max:500', 'notes' => 'max:2000',
        ]);
        if ($e) {
            $this->fail($e, $in, $back);
        }
        return [
            'title' => $in['title'], 'category_id' => (int) $in['category_id'], 'amount' => $in['amount'], 'entry_date' => $in['entry_date'],
            'payment_method' => $in['payment_method'], 'account_id' => (int) $in['account_id'], 'paid_to' => trim($in['paid_to'] ?? '') ?: null,
            'reference' => trim($in['reference'] ?? '') ?: null, 'description' => trim($in['description'] ?? '') ?: null, 'notes' => trim($in['notes'] ?? '') ?: null,
        ];
    }

    public function store(): void
    {
        $back = 'admin/finance/expenses/create';
        $d = $this->validated($back);
        try {
            $receipt = FinLedger::storeReceipt();
            try {
                $id = Expense::create($d, $receipt, !empty($_POST['approve_now']) && can('expenses.approve'), (int) Auth::id());
            } catch (Throwable $ex) {
                PrivateFile::delete($receipt['path'] ?? null);
                throw $ex;
            }
        } catch (FinanceException $ex) {
            $this->fail(['_' => $ex->getMessage()], $this->postData(), $back);
        }
        $e = Expense::find($id);
        if ($e['status'] === 'pending') {
            $this->notifyApprovers($e, $id);
        }
        flash('success', __('fin_expense_saved', ['no' => $e['entry_no']]));
        redirect(!empty($_POST['add_another']) ? $back : 'admin/finance/expenses/' . $id);
    }

    /** Tell the people who can approve expenses (not the one who entered it). */
    private function notifyApprovers(array $e, int $id): void
    {
        $staff = $this->db->fetchAll(
            "SELECT DISTINCT u.id FROM users u
              WHERE u.status = 'active' AND u.deleted_at IS NULL AND u.id <> :me AND (u.user_type = 'super_admin' OR (u.user_type = 'employee' AND EXISTS (
                    SELECT 1 FROM role_permissions rp JOIN permissions p ON p.id = rp.permission_id
                     WHERE rp.role_id = u.role_id AND p.`key` = 'expenses.approve')))
              LIMIT 50",
            ['me' => (int) Auth::id()]
        );
        foreach ($staff as $s) {
            Notification::send((int) $s['id'], 'system', __('fin_expense_needs_approval', ['no' => $e['entry_no'], 'amount' => money($e['amount'])]), $e['title'], url('admin/finance/expenses/' . $id));
        }
    }

    public function update(string $id): void
    {
        $e = $this->expense((int) $id);
        if ($e['status'] === 'approved' && !can('expenses.approve')) {
            Auth::forbidden();
        }
        $back = 'admin/finance/expenses/' . (int) $id . '/edit';
        $d = $this->validated($back);
        try {
            $receipt = FinLedger::storeReceipt();
            try {
                Expense::update((int) $id, $d, $receipt, !empty($_POST['remove_receipt']), (int) Auth::id());
            } catch (Throwable $ex) {
                PrivateFile::delete($receipt['path'] ?? null);
                throw $ex;
            }
        } catch (FinanceException $ex) {
            $this->fail(['_' => $ex->getMessage()], $this->postData(), $back);
        }
        flash('success', __('fin_record_updated'));
        redirect('admin/finance/expenses/' . (int) $id);
    }

    public function show(string $id): void
    {
        $e = $this->expense((int) $id);
        $this->view('admin/finance/expense', [
            'title'  => $e['entry_no'],
            'e'      => $e,
            'ledger' => FinLedger::forSource('expense', (int) $id),
            'audit'  => $this->db->fetchAll(
                "SELECT a.*, u.name AS user_name FROM audit_logs a LEFT JOIN users u ON u.id = a.user_id
                  WHERE a.entity_type = 'account_entries' AND a.entity_id = :id ORDER BY a.id DESC LIMIT 30",
                ['id' => (int) $id]
            ),
        ], 'admin');
    }

    private function act(string $id, callable $fn, string $ok): void
    {
        $this->expense((int) $id);
        try {
            $fn();
            flash('success', __($ok));
        } catch (FinanceException $e) {
            flash('error', $e->getMessage());
        }
        redirect(Helpers::str('back') === 'list' ? 'admin/finance/expenses?status=pending' : 'admin/finance/expenses/' . (int) $id);
    }

    public function approve(string $id): void
    {
        $this->act($id, fn() => Expense::approve((int) $id, (int) Auth::id()), 'fin_expense_approved');
    }

    public function reject(string $id): void
    {
        $this->act($id, fn() => Expense::reject((int) $id, Helpers::str('reason'), (int) Auth::id()), 'fin_expense_rejected');
    }

    public function reverse(string $id): void
    {
        $this->act($id, fn() => Expense::reverse((int) $id, Helpers::str('reason'), (int) Auth::id()), 'fin_record_reversed');
    }

    public function destroy(string $id): void
    {
        $this->expense((int) $id);
        try {
            Expense::delete((int) $id, (int) Auth::id());
            flash('success', __('fin_expense_deleted'));
            redirect('admin/finance/expenses');
        } catch (FinanceException $e) {
            flash('error', $e->getMessage());
            redirect('admin/finance/expenses/' . (int) $id);
        }
    }

    public function receipt(string $id): void
    {
        $e = $this->expense((int) $id);
        $this->streamReceipt($e['receipt_path'], $e['receipt_name']);
    }
}
