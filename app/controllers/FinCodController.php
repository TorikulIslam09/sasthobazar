<?php
declare(strict_types=1);

/** Business finance: COD money from the customer to the bank (cod_collections.view / cod_collections.edit). */
class FinCodController extends FinanceBaseController
{
    public function index(): void
    {
        CodCollection::sync();
        $status = in_array(Helpers::str('status'), CodCollection::STATUSES, true) ? Helpers::str('status') : '';
        $f = $this->listFilters('2000-01-01') + [
            'status'  => $status,
            'courier' => Helpers::str('courier') === 'own' ? 'own' : ((int) Helpers::str('courier') ?: ''),
            'holder'  => (int) Helpers::str('holder') ?: null,
        ];
        $dated = Helpers::str('from') !== '' || Helpers::str('to') !== '';
        $pg = new Paginator(CodCollection::search($f, 1, 0, $dated)['total'], 50);
        $db = $this->db;
        $this->view('admin/finance/cod', [
            'title'    => __('fin_cod_title'),
            'f'        => $f,
            'dated'    => $dated,
            'res'      => CodCollection::search($f, $pg->perPage, $pg->offset(), $dated),
            'pg'       => $pg,
            'totals'   => CodCollection::totals(),
            'couriers' => $db->fetchAll('SELECT id, name, code FROM couriers ORDER BY name'),
            'holders'  => $db->fetchAll(
                "SELECT f.holder_user_id AS id, f.holder_name AS name, COUNT(*) AS n, SUM(f.handover_amount) AS amount FROM fin_cod_collections f
                  WHERE f.status = 'submitted' AND f.holder_user_id IS NOT NULL GROUP BY f.holder_user_id, f.holder_name ORDER BY amount DESC"
            ),
            'byCourier' => $db->fetchAll(
                "SELECT COALESCE(c.name, :own) AS name, f.courier_id, SUM(f.status = 'collected') AS n, SUM(CASE WHEN f.status = 'collected' THEN f.collected_amount END) AS amount
                   FROM fin_cod_collections f LEFT JOIN couriers c ON c.id = f.courier_id WHERE f.status = 'collected' GROUP BY f.courier_id, c.name ORDER BY amount DESC",
                ['own' => __('own_delivery')]
            ),
            'periods'  => $db->fetch(
                "SELECT COALESCE(SUM(CASE WHEN collected_at >= CURDATE() THEN collected_amount END), 0) AS today,
                        COALESCE(SUM(CASE WHEN collected_at >= CURDATE() - INTERVAL 6 DAY THEN collected_amount END), 0) AS week,
                        COALESCE(SUM(CASE WHEN collected_at >= DATE_FORMAT(CURDATE(), '%Y-%m-01') THEN collected_amount END), 0) AS month
                   FROM fin_cod_collections WHERE status NOT IN ('pending','cancelled')"
            ),
            'staff'    => $db->fetchAll("SELECT id, name FROM users WHERE user_type IN ('super_admin','employee') AND status = 'active' AND deleted_at IS NULL ORDER BY name"),
            'accounts' => FinLedger::accounts(true),
        ], 'admin');
    }

    public function show(string $id): void
    {
        CodCollection::sync();
        $c = CodCollection::find((int) $id);
        if (!$c) {
            $this->notFound();
        }
        $c['courier_code'] = $c['courier_id'] ? $this->db->fetchColumn('SELECT code FROM couriers WHERE id = :id', ['id' => (int) $c['courier_id']]) : null;
        $this->view('admin/finance/cod_show', [
            'title'    => __('fin_cod_title') . ' · ' . $c['order_no'],
            'c'        => $c,
            'events'   => CodCollection::events((int) $id),
            'problems' => $c['status'] === 'deposited' ? CodCollection::problems($c) : [],
        ], 'admin');
    }

    private function ids(): array
    {
        $ids = $_POST['ids'] ?? [];
        return is_array($ids) ? array_values(array_filter(array_map('intval', array_filter($ids, 'is_scalar')))) : [];
    }

    private function back(): never
    {
        $q = Helpers::str('return_qs');
        redirect('admin/finance/cod' . (preg_match('/^[A-Za-z0-9_=&%.\-]*$/', $q) && $q !== '' ? '?' . $q : ''));
    }

    public function handover(): void
    {
        $in = $this->postData();
        $date = $in['date'] ?? '';
        if (!FinLedger::validDate($date) || !in_array($in['method'] ?? '', FinLedger::METHODS, true)
            || (($in['amount'] ?? '') !== '' && !preg_match('/^\d{1,10}(\.\d{1,2})?$/', $in['amount'])) || mb_strlen($in['reference'] ?? '') > 100) {
            flash('error', __('form_has_errors'));
            $this->back();
        }
        try {
            $n = CodCollection::handover($this->ids(), [
                'received_by' => (int) ($in['received_by'] ?? 0), 'date' => $date, 'method' => $in['method'], 'reference' => $in['reference'] ?? '',
                'amount' => $in['amount'] ?? '', 'note' => mb_substr($in['note'] ?? '', 0, 255),
            ], (int) Auth::id());
            flash('success', __('fin_cod_handed', ['n' => num($n)]));
        } catch (FinanceException | OrderException $e) {
            flash('error', $e->getMessage());
        }
        $this->back();
    }

    public function deposit(): void
    {
        $in = $this->postData();
        if (!FinLedger::validDate($in['date'] ?? '') || mb_strlen($in['reference'] ?? '') > 100) {
            flash('error', __('form_has_errors'));
            $this->back();
        }
        try {
            CodCollection::deposit($this->ids(), (int) ($in['account_id'] ?? 0), $in['date'], ($in['reference'] ?? '') ?: null, mb_substr($in['note'] ?? '', 0, 200) ?: null, (int) Auth::id());
            flash('success', __('fin_cod_deposited_msg'));
        } catch (FinanceException $e) {
            flash('error', $e->getMessage());
        }
        $this->back();
    }

    public function reconcile(): void
    {
        try {
            $r = CodCollection::reconcile($this->ids(), (int) Auth::id());
            if ($r['ok']) {
                flash('success', __('fin_cod_reconciled_msg', ['n' => num($r['ok'])]));
            }
            if ($r['failed']) {
                $lines = [];
                foreach ($r['failed'] as $no => $why) {
                    $lines[] = $no . ': ' . implode('; ', $why);
                }
                flash('warning', __('fin_cod_not_reconciled') . ' ' . implode(' | ', array_slice($lines, 0, 5)));
            }
        } catch (FinanceException $e) {
            flash('error', $e->getMessage());
        }
        $this->back();
    }

    public function undoDeposit(string $id): void
    {
        $c = CodCollection::find((int) $id);
        if (!$c || !$c['deposit_txn_id']) {
            $this->notFound();
        }
        try {
            $n = CodCollection::undoDeposit((int) $c['deposit_txn_id'], Helpers::str('reason'), (int) Auth::id());
            flash('success', __('fin_cod_deposit_undone', ['n' => num($n)]));
        } catch (FinanceException $e) {
            flash('error', $e->getMessage());
        }
        redirect('admin/finance/cod/' . (int) $id);
    }

    public function unreconcile(string $id): void
    {
        try {
            CodCollection::unreconcile((int) $id, (int) Auth::id());
            flash('success', __('fin_cod_unreconciled'));
        } catch (FinanceException $e) {
            flash('error', $e->getMessage());
        }
        redirect('admin/finance/cod/' . (int) $id);
    }
}
