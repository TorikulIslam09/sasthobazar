<?php
declare(strict_types=1);

/** Admin order management: list with filters, bulk status / print, detail actions, invoice, CSV export. */
class AdminOrderController extends Controller
{
    private function filters(): array
    {
        $date = static fn(string $k) => preg_match('/^\d{4}-\d{2}-\d{2}$/', Helpers::str($k)) ? Helpers::str($k) : '';
        return [
            'status'         => in_array(Helpers::str('status'), Order::STATUSES, true) ? Helpers::str('status') : '',
            'group'          => isset(OrderView::GROUPS[Helpers::str('group')]) ? Helpers::str('group') : '',
            'q'              => mb_substr(Helpers::str('q'), 0, 100),
            'payment_method' => in_array(Helpers::str('payment_method'), Order::PAYMENT_METHODS, true) ? Helpers::str('payment_method') : '',
            'payment_status' => isset(OrderView::PAY_BADGES[Helpers::str('payment_status')]) ? Helpers::str('payment_status') : '',
            'from'           => $date('from'),
            'to'             => $date('to'),
            'rx'             => Helpers::str('rx') === '1' ? '1' : '',
            'return'         => Helpers::str('return') === '1' ? '1' : '',
            'unverified'     => Helpers::str('unverified') === '1' ? '1' : '',
        ];
    }

    public function index(): void
    {
        $f = $this->filters();
        $pager = new Paginator(OrderView::countFiltered($f), OrderView::PER_PAGE);
        $this->view('admin/orders/index', [
            'title'   => __('orders'),
            'filters' => $f,
            'orders'  => OrderView::filtered($f, $pager->perPage, $pager->offset()),
            'pager'   => $pager,
            'counts'  => OrderView::statusCounts($f),
        ], 'admin');
    }

    public function show(string $id): void
    {
        $o = Order::find((int) $id);
        if (!$o) {
            $this->notFound();
        }
        $history = OrderView::history((int) $o['id']);
        $this->view('admin/orders/show', [
            'title'        => __('order') . ' ' . $o['order_no'],
            'o'            => $o,
            'items'        => OrderView::items((int) $o['id']),
            'history'      => $history,
            'timeline'     => OrderView::timeline($o, $history),
            'payments'     => OrderView::payments((int) $o['id']),
            'refunds'      => OrderView::refunds((int) $o['id']),
            'splits'       => OrderView::splits((int) $o['id']),
            'prescription' => OrderView::prescription($o['prescription_id'] ? (int) $o['prescription_id'] : null),
            'area'         => OrderView::area($o),
            'customer'     => $o['user_id'] ? $this->db->fetch(
                "SELECT u.id, u.name, u.phone, u.email, u.created_at,
                        (SELECT COUNT(*) FROM orders WHERE user_id = u.id) AS orders_count,
                        (SELECT COUNT(*) FROM orders WHERE user_id = u.id AND status = 'cancelled') AS cancelled_count
                   FROM users u WHERE u.id = :id",
                ['id' => (int) $o['user_id']]
            ) : null,
        ], 'admin');
    }

    public function status(string $id): void
    {
        $to = Helpers::str('status');
        if (!in_array($to, Order::STATUSES, true)) {
            flash('error', __('v_in'));
            back();
        }
        if ($to === 'cancelled') {
            $this->authorize('orders.cancel');
        }
        try {
            Order::changeStatus((int) $id, $to, mb_substr(Helpers::str('note'), 0, 500) ?: null, Helpers::str('notify') === '1', (int) Auth::id());
            flash('success', __('order_status_saved', ['status' => __('os_' . $to)]));
        } catch (OrderException | InventoryException $e) {
            flash('error', $e->getMessage());
        }
        redirect('admin/orders/' . (int) $id);
    }

    /** Status of one vendor sub-order. */
    public function splitStatus(string $id, string $splitId): void
    {
        $to = Helpers::str('status');
        if (!in_array($to, Order::STATUSES, true)) {
            flash('error', __('v_in'));
            back();
        }
        if ($to === 'cancelled') {
            $this->authorize('orders.cancel');
        }
        $belongs = $this->db->fetchColumn('SELECT 1 FROM order_vendor_splits WHERE id = :s AND order_id = :o', ['s' => (int) $splitId, 'o' => (int) $id]);
        if (!$belongs) {
            $this->notFound();
        }
        try {
            Order::changeSplitStatus((int) $splitId, $to, mb_substr(Helpers::str('note'), 0, 500) ?: null, Helpers::str('notify') === '1', (int) Auth::id());
            flash('success', __('order_status_saved', ['status' => __('os_' . $to)]));
        } catch (OrderException | InventoryException $e) {
            flash('error', $e->getMessage());
        }
        redirect('admin/orders/' . (int) $id . '#splits');
    }

    public function note(string $id): void
    {
        $note = trim(Helpers::str('note'));
        if ($note === '' || mb_strlen($note) > 500) {
            flash('error', __('v_required'));
            redirect('admin/orders/' . (int) $id);
        }
        try {
            Order::addNote((int) $id, $note, Helpers::str('notify') === '1', (int) Auth::id());
            flash('success', __('note_added'));
        } catch (OrderException $e) {
            flash('error', $e->getMessage());
        }
        redirect('admin/orders/' . (int) $id . '#history');
    }

    /** Correct the customer / delivery details (before the parcel is booked). */
    public function details(string $id): void
    {
        $in = [];
        foreach (['customer_name', 'customer_phone', 'customer_email', 'shipping_name', 'shipping_phone', 'shipping_address', 'postcode', 'customer_note'] as $k) {
            $in[$k] = trim(Helpers::str($k));
        }
        $errors = $this->validate($in, [
            'customer_name' => 'required|max:150', 'customer_email' => 'email|max:191', 'shipping_name' => 'required|max:150',
            'shipping_address' => 'required|max:500', 'postcode' => 'max:10', 'customer_note' => 'max:500',
        ]);
        foreach (['customer_phone', 'shipping_phone'] as $k) {
            if (!Auth::isValidBdPhone($in[$k])) {
                $errors[$k] = __('v_phone');
            } else {
                $in[$k] = Auth::normalizePhone($in[$k]);
            }
        }
        if ($errors) {
            flash('error', implode(' · ', array_unique($errors)));
            redirect('admin/orders/' . (int) $id . '#edit-details');
        }
        try {
            OrderEdit::details((int) $id, $in, (int) Auth::id());
            flash('success', __('oe_details_saved'));
        } catch (OrderException $e) {
            flash('error', $e->getMessage());
        }
        redirect('admin/orders/' . (int) $id);
    }

    /** Change item quantities / remove items (unpaid order, not shipped yet). */
    public function items(string $id): void
    {
        $qtys = [];
        foreach ((array) ($_POST['qty'] ?? []) as $itemId => $q) {
            if (!ctype_digit((string) $itemId) || !is_scalar($q) || !preg_match('/^\d{1,6}$/', trim((string) $q))) {
                flash('error', __('oe_qty_bad'));
                redirect('admin/orders/' . (int) $id);
            }
            $qtys[(int) $itemId] = (int) trim((string) $q);
        }
        foreach ((array) ($_POST['remove'] ?? []) as $itemId => $on) {
            if (ctype_digit((string) $itemId) && $on === '1') {
                $qtys[(int) $itemId] = 0;
            }
        }
        try {
            OrderEdit::items((int) $id, $qtys, (int) Auth::id());
            flash('success', __('oe_items_saved'));
        } catch (OrderException|InventoryException $e) {
            flash('error', $e->getMessage());
        }
        redirect('admin/orders/' . (int) $id);
    }

    /** Delete an order completely (test / wrong orders; not once money or a real parcel is involved). */
    public function destroy(string $id): void
    {
        $o = Order::find((int) $id);
        if (!$o) {
            $this->notFound();
        }
        if (strcasecmp(trim(Helpers::str('confirm_no')), (string) $o['order_no']) !== 0) {
            flash('error', __('oe_del_confirm_wrong'));
            redirect('admin/orders/' . (int) $id . '#delete');
        }
        try {
            $no = OrderEdit::delete((int) $id, (int) Auth::id());
            flash('success', __('oe_deleted', ['no' => $no]));
            redirect('admin/orders');
        } catch (OrderException $e) {
            flash('error', $e->getMessage());
            redirect('admin/orders/' . (int) $id);
        }
    }

    public function prescription(string $id): void
    {
        $approve = Helpers::str('decision') === 'approve';
        $note = mb_substr(Helpers::str('note'), 0, 500) ?: null;
        if (!$approve && $note === null) {
            flash('error', __('rx_reject_reason'));
            redirect('admin/orders/' . (int) $id);
        }
        try {
            Order::reviewPrescription((int) $id, $approve, $note, (int) Auth::id());
            flash('success', __($approve ? 'rx_approved_msg' : 'rx_rejected_msg'));
        } catch (OrderException | InventoryException $e) {
            flash('error', $e->getMessage());
        }
        redirect('admin/orders/' . (int) $id);
    }

    public function payment(string $id, string $paymentId): void
    {
        try {
            Order::verifyPayment((int) $id, (int) $paymentId, Helpers::str('decision') === 'ok', mb_substr(Helpers::str('note'), 0, 255) ?: null, (int) Auth::id());
            flash('success', __('payment_saved'));
        } catch (OrderException $e) {
            flash('error', $e->getMessage());
        }
        redirect('admin/orders/' . (int) $id);
    }

    public function returnDecision(string $id): void
    {
        $approve = Helpers::str('decision') === 'approve';
        $note = mb_substr(Helpers::str('note'), 0, 500) ?: null;
        try {
            Order::decideReturn((int) $id, $approve, Helpers::str('restock') === '1', $note, (int) Auth::id());
            flash('success', __($approve ? 'return_approved_msg' : 'return_rejected_msg'));
        } catch (OrderException | InventoryException $e) {
            flash('error', $e->getMessage());
        }
        redirect('admin/orders/' . (int) $id . '#returns');
    }

    public function refunded(string $id): void
    {
        $ref = trim(Helpers::str('reference_no'));
        if ($ref === '' || mb_strlen($ref) > 100) {
            flash('error', __('refund_ref_required'));
            redirect('admin/orders/' . (int) $id . '#returns');
        }
        try {
            $sum = Order::markRefunded((int) $id, $ref, (int) Auth::id());
            flash('success', __('refund_done', ['amount' => money($sum)]));
        } catch (OrderException $e) {
            flash('error', $e->getMessage());
        }
        redirect('admin/orders/' . (int) $id . '#returns');
    }

    /** Staff-made refund from the order page. */
    public function refund(string $id): void
    {
        $o = Order::find((int) $id);
        if (!$o) {
            $this->notFound();
        }
        $amount = Helpers::str('amount');
        $method = Helpers::str('method');
        $reason = trim(Helpers::str('reason'));
        $account = trim(Helpers::str('account_details'));
        $ref = Helpers::str('sent_now') === '1' ? trim(Helpers::str('reference_no')) : '';
        $back = 'admin/orders/' . (int) $id . '#returns';
        $error = null;
        if (!is_numeric($amount) || (float) $amount <= 0) {
            $error = __('refund_amount_invalid');
        } elseif (!in_array($method, array_merge(['original'], Order::REFUND_METHODS), true)) {
            $error = __('refund_method_invalid');
        } elseif ($reason === '' || mb_strlen($reason) > 500) {
            $error = __('refund_reason_required');
        } elseif (mb_strlen($account) > 255) {
            $error = __('refund_account') . ': max 255';
        } elseif (Helpers::str('sent_now') === '1' && ($ref === '' || mb_strlen($ref) > 100)) {
            $error = __('refund_ref_required');
        }
        if ($error !== null) {
            flash('error', $error);
            redirect($back);
        }
        try {
            $sum = Order::issueRefund((int) $id, (float) $amount, $method, $account, $reason, $ref !== '' ? $ref : null, (int) Auth::id());
            flash('success', __($ref !== '' ? 'refund_done' : 'refund_created', ['amount' => money($sum)]));
        } catch (OrderException $e) {
            flash('error', $e->getMessage());
        }
        redirect($back);
    }

    /** Bulk: change status of the ticked orders, or print their invoices. */
    public function bulk(): void
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', (array) ($_POST['ids'] ?? [])))));
        $ids = array_slice($ids, 0, 100);
        $action = Helpers::str('bulk_action');
        if (!$ids) {
            flash('warning', __('bulk_none'));
            back();
        }
        if ($action === 'print') {
            redirect('admin/orders/invoices?ids=' . implode(',', $ids));
        }
        if ($action === 'courier') {
            $this->authorize('shipments.create');
            sort($ids);
            $this->courierMany($ids);
            back();
        }
        if (!in_array($action, ['confirmed', 'processing', 'shipped', 'delivered', 'cancelled'], true)) {
            flash('error', __('v_in'));
            back();
        }
        $this->authorize('orders.update_status');
        if ($action === 'cancelled') {
            $this->authorize('orders.cancel');
        }
        sort($ids); // same lock order as everything else
        $ok = 0;
        $failed = [];
        foreach ($ids as $id) {
            try {
                Order::changeStatus($id, $action, __('hist_bulk'), true, (int) Auth::id());
                $ok++;
            } catch (OrderException | InventoryException $e) {
                $no = $this->db->fetchColumn('SELECT order_no FROM orders WHERE id = :id', ['id' => $id]);
                $failed[] = ($no ?: '#' . $id) . ': ' . $e->getMessage();
            }
        }
        if ($ok) {
            flash('success', __('bulk_done', ['n' => num($ok), 'status' => __('os_' . $action)]));
        }
        foreach (array_slice($failed, 0, 10) as $f) {
            flash('error', $f);
        }
        back();
    }

    /* ---------------- Send to courier (one click from the list) ---------------- */

    /** POST admin/orders/{id}/courier: book the order's shipment(s) with the default courier. */
    public function courier(string $id): void
    {
        $this->courierMany([(int) $id]);
        back();
    }

    /** Book every waiting shipment of these orders with the default courier; a new order is confirmed first. */
    private function courierMany(array $ids): void
    {
        $code = Courier::defaultCode();
        $courier = Courier::findByCode($code);
        if (!$courier || !(int) $courier['is_active'] || $code === 'self') {
            flash('error', __('courier_default_missing'));
            return;
        }
        $booked = [];
        $failed = [];
        $mock = 0;
        foreach ($ids as $id) {
            $o = Order::find((int) $id);
            if (!$o) {
                continue;
            }
            try {
                if ($o['status'] === 'prescription_review') {
                    throw new OrderException(__('courier_rx_first'));
                }
                if (!in_array($o['status'], OrderView::COURIER_READY, true)) {
                    throw new OrderException(__('courier_not_ready', ['status' => __('os_' . $o['status'])]));
                }
                if ($o['status'] === 'pending') { // new order: confirm it first (same as the Confirm button)
                    if (!can('orders.update_status')) {
                        throw new OrderException(__('courier_confirm_first'));
                    }
                    Order::changeStatus((int) $o['id'], 'confirmed', __('hist_courier_confirm'), true, (int) Auth::id());
                }
                $waiting = $this->db->fetchAll(
                    "SELECT id FROM shipments WHERE order_id = :o AND status IN ('pending','cancelled') AND delivery_option <> 'pickup' ORDER BY id",
                    ['o' => (int) $o['id']]
                );
                if (!$waiting) {
                    throw new OrderException(__('courier_nothing_waiting'));
                }
                foreach ($waiting as $sh) {
                    $res = Shipment::book((int) $sh['id'], $code, [], (int) Auth::id());
                    $booked[] = $o['order_no'] . ' → ' . $res['tracking_no'];
                    $mock += (int) $res['is_mock'];
                }
            } catch (OrderException | InventoryException $e) {
                $failed[] = $o['order_no'] . ': ' . $e->getMessage();
            }
        }
        if ($booked) {
            flash('success', __('courier_sent', ['courier' => $courier['name'], 'list' => implode(', ', array_slice($booked, 0, 10))]));
        }
        Courier::flashIfMock($code, $mock);
        foreach (array_slice($failed, 0, 10) as $m) {
            flash('error', $m);
        }
    }

    /** One or many invoices on the print layout. */
    public function invoices(): void
    {
        $ids = Storefront::intList(Helpers::str('ids'));
        $out = [];
        foreach (array_slice($ids, 0, 50) as $id) {
            if ($o = Order::find($id)) {
                $out[] = ['o' => $o, 'items' => OrderView::items($id), 'area' => OrderView::area($o), 'payments' => OrderView::payments($id)];
            }
        }
        if (!$out) {
            $this->notFound();
        }
        $this->view('orders/invoice', ['title' => __('invoice'), 'orders' => $out], 'print');
    }

    public function invoice(string $id): void
    {
        redirect('admin/orders/invoices?ids=' . (int) $id);
    }

    public function export(): void
    {
        $f = $this->filters();
        $rows = OrderView::filtered($f, 5000, 0);
        Helpers::csvDownload('orders-' . date('Ymd-His') . '.csv',
            ['Order no', 'Placed', 'Status', 'Customer', 'Phone', 'District', 'Items', 'Subtotal', 'Discount', 'Delivery', 'COD charge', 'Total', 'Paid', 'Refunded', 'Payment', 'Payment status', 'Rx', 'Coupon'],
            (static function () use ($rows) {
                foreach ($rows as $o) {
                    yield [$o['order_no'], $o['placed_at'], $o['status'], $o['customer_name'], $o['customer_phone'], $o['district_en'],
                        $o['items'], $o['subtotal'], $o['discount_total'], $o['shipping_total'], $o['cod_charge'], $o['grand_total'],
                        $o['paid_amount'], $o['refunded_amount'], $o['payment_method'], $o['payment_status'], $o['requires_prescription'] ? 'yes' : 'no', $o['coupon_code']];
                }
            })()
        );
    }
}
