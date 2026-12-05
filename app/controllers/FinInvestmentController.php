<?php
declare(strict_types=1);

/** Business finance: investors (investors.*) and investments / withdrawals (investments.*). */
class FinInvestmentController extends FinanceBaseController
{
    /* ---------------- investors ---------------- */

    public function investors(): void
    {
        [$input, $errors] = $this->formState(['is_active' => '1']);
        $rows = Investment::investors(mb_substr(Helpers::str('q'), 0, 80));
        $this->view('admin/finance/investors', [
            'title'  => __('fin_investors'),
            'rows'   => $rows,
            'total'  => array_sum(array_column($rows, 'balance')),
            'input'  => $input,
            'errors' => $errors,
        ], 'admin');
    }

    public function investor(string $id): void
    {
        $i = Investment::investor((int) $id);
        if (!$i) {
            $this->notFound();
        }
        [$input, $errors] = $this->formState($i);
        $this->view('admin/finance/investor', [
            'title'   => $i['name'],
            'i'       => $i,
            'history' => $this->db->fetchAll(
                'SELECT iv.*, a.name AS account_name, u.name AS created_name FROM fin_investments iv JOIN fin_accounts a ON a.id = iv.account_id
                   LEFT JOIN users u ON u.id = iv.created_by WHERE iv.investor_id = :id ORDER BY iv.invest_date DESC, iv.id DESC',
                ['id' => (int) $id]
            ),
            'input'   => $input,
            'errors'  => $errors,
        ], 'admin');
    }

    public function saveInvestor(): void
    {
        $in = $this->postData();
        $id = (int) ($in['id'] ?? 0) ?: null;
        $back = $id ? 'admin/finance/investors/' . $id : 'admin/finance/investors';
        $e = $this->validate($in, ['name' => 'required|max:150', 'phone' => 'required|phone', 'email' => 'email|max:150', 'address' => 'max:255', 'notes' => 'max:2000']);
        if ($e) {
            $this->fail($e, $in, $back);
        }
        if ($id && !Investment::investor($id)) {
            $this->notFound();
        }
        try {
            $id = Investment::saveInvestor($id, $in, (int) Auth::id());
        } catch (FinanceException $ex) {
            $this->fail(['phone' => $ex->getMessage()], $in, $back);
        }
        flash('success', __('fin_investor_saved'));
        redirect('admin/finance/investors/' . $id);
    }

    /* ---------------- investments ---------------- */

    private function filters(): array
    {
        $f = $this->listFilters('2000-01-01');
        $f['investor'] = (int) Helpers::str('investor') ?: null;
        $f['method'] = in_array(Helpers::str('method'), FinLedger::METHODS, true) ? Helpers::str('method') : '';
        $f['kind'] = in_array(Helpers::str('kind'), ['investment', 'withdrawal'], true) ? Helpers::str('kind') : '';
        $f['status'] = in_array(Helpers::str('status'), ['confirmed', 'reversed'], true) ? Helpers::str('status') : '';
        return $f;
    }

    public function index(): void
    {
        $f = $this->filters();
        $count = Investment::search($f, 1, 0);
        $pg = new Paginator($count['total'], 25);
        $res = Investment::search($f, $pg->perPage, $pg->offset());
        $this->view('admin/finance/investments', [
            'title'     => __('fin_investments'),
            'f'         => $f,
            'res'       => $res,
            'pg'        => $pg,
            'investors' => $this->db->fetchAll('SELECT id, name FROM fin_investors ORDER BY name'),
            'allTime'   => $this->db->fetch("SELECT COALESCE(SUM(CASE WHEN kind = 'investment' THEN amount END), 0) AS invested, COALESCE(SUM(CASE WHEN kind = 'withdrawal' THEN amount END), 0) AS withdrawn FROM fin_investments WHERE status = 'confirmed'"),
        ], 'admin');
    }

    public function create(): void
    {
        $this->form(null, [
            'kind' => Helpers::str('kind') === 'withdrawal' ? 'withdrawal' : 'investment', 'investor_id' => Helpers::str('investor'),
            'invest_date' => date('Y-m-d'), 'payment_method' => 'cash',
        ]);
    }

    public function edit(string $id): void
    {
        $iv = Investment::find((int) $id);
        if (!$iv) {
            $this->notFound();
        }
        if ($iv['status'] !== 'confirmed') {
            flash('error', __('fin_reversed_locked'));
            redirect('admin/finance/investments/' . (int) $id);
        }
        $iv['amount'] = (string) ((float) $iv['amount'] + 0);
        $this->form($iv, $iv);
    }

    private function form(?array $iv, array $defaults): void
    {
        [$input, $errors] = $this->formState($defaults);
        $this->view('admin/finance/investment_form', [
            'title'     => __($iv ? 'fin_edit_investment' : ($input['kind'] === 'withdrawal' ? 'fin_add_withdrawal' : 'fin_add_investment')),
            'iv'        => $iv,
            'input'     => $input,
            'errors'    => $errors,
            'investors' => Investment::investors('', true),
            'accounts'  => FinLedger::accounts(true),
        ], 'admin');
    }

    private function validated(string $back): array
    {
        $in = $this->postData();
        $e = $this->moneyErrors($in, 'amount', 'invest_date');
        $e += $this->validate($in, ['investor_id' => 'required|integer', 'account_id' => 'required|integer', 'purpose' => 'max:255', 'notes' => 'max:2000']);
        if (!in_array($in['kind'] ?? '', ['investment', 'withdrawal'], true)) {
            $e['kind'] = __('v_in');
        }
        if (($in['payment_method'] ?? '') !== 'cash' && trim($in['reference'] ?? '') === '' && empty($in['no_reference'])) {
            $e['reference'] = __('fin_reference_needed');
        }
        if ($e) {
            $this->fail($e, $in, $back);
        }
        return [
            'investor_id' => (int) $in['investor_id'], 'kind' => $in['kind'], 'amount' => $in['amount'], 'invest_date' => $in['invest_date'],
            'payment_method' => $in['payment_method'], 'account_id' => (int) $in['account_id'],
            'reference' => trim($in['reference'] ?? '') ?: null, 'purpose' => trim($in['purpose'] ?? '') ?: null, 'notes' => trim($in['notes'] ?? '') ?: null,
        ];
    }

    public function store(): void
    {
        $back = 'admin/finance/investments/create?kind=' . (($_POST['kind'] ?? '') === 'withdrawal' ? 'withdrawal' : 'investment');
        $d = $this->validated($back);
        try {
            $receipt = FinLedger::storeReceipt();
            try {
                $id = Investment::create($d, $receipt, (int) Auth::id());
            } catch (Throwable $ex) {
                PrivateFile::delete($receipt['path'] ?? null);
                throw $ex;
            }
        } catch (FinanceException $ex) {
            $this->fail(['_' => $ex->getMessage()], $this->postData(), $back);
        }
        $iv = Investment::find($id);
        flash('success', __('fin_investment_saved', ['no' => $iv['investment_no']]));
        redirect('admin/finance/investments/' . $id);
    }

    public function update(string $id): void
    {
        $back = 'admin/finance/investments/' . (int) $id . '/edit';
        if (!Investment::find((int) $id)) {
            $this->notFound();
        }
        $d = $this->validated($back);
        try {
            $receipt = FinLedger::storeReceipt();
            try {
                Investment::update((int) $id, $d, $receipt, !empty($_POST['remove_receipt']), (int) Auth::id());
            } catch (Throwable $ex) {
                PrivateFile::delete($receipt['path'] ?? null);
                throw $ex;
            }
        } catch (FinanceException $ex) {
            $this->fail(['_' => $ex->getMessage()], $this->postData(), $back);
        }
        flash('success', __('fin_record_updated'));
        redirect('admin/finance/investments/' . (int) $id);
    }

    public function show(string $id): void
    {
        $iv = Investment::find((int) $id);
        if (!$iv) {
            $this->notFound();
        }
        $this->view('admin/finance/investment', [
            'title'  => $iv['investment_no'],
            'iv'     => $iv,
            'ledger' => FinLedger::forSource('investment', (int) $id),
            'audit'  => $this->db->fetchAll(
                "SELECT a.*, u.name AS user_name FROM audit_logs a LEFT JOIN users u ON u.id = a.user_id
                  WHERE a.entity_type = 'fin_investments' AND a.entity_id = :id ORDER BY a.id DESC LIMIT 30",
                ['id' => (int) $id]
            ),
        ], 'admin');
    }

    public function reverse(string $id): void
    {
        try {
            Investment::reverse((int) $id, Helpers::str('reason'), (int) Auth::id());
            flash('success', __('fin_record_reversed'));
        } catch (FinanceException $e) {
            flash('error', $e->getMessage());
        }
        redirect('admin/finance/investments/' . (int) $id);
    }

    public function receipt(string $id): void
    {
        $iv = Investment::find((int) $id);
        $this->streamReceipt($iv['receipt_path'] ?? null, $iv['receipt_name'] ?? null);
    }
}
