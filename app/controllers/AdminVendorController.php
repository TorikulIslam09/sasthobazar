<?php
declare(strict_types=1);

/** Admin: vendor list, details, documents, approve / reject / suspend / reactivate, commission rate, wallet adjustment. */
class AdminVendorController extends Controller
{
    public function index(): void
    {
        $status = in_array(Helpers::str('status'), VendorAccount::STATUSES, true) || Helpers::str('status') === 'deleted' ? Helpers::str('status') : '';
        $q = mb_substr(Helpers::str('q'), 0, 100);
        $w = $status === 'deleted' ? 'v.deleted_at IS NOT NULL' : 'v.deleted_at IS NULL';
        $p = [];
        if ($status !== '' && $status !== 'deleted') {
            $w .= ' AND v.status = :s';
            $p['s'] = $status;
        }
        if ($q !== '') {
            $like = '%' . addcslashes($q, '%_\\') . '%';
            $w .= ' AND (v.shop_name LIKE :q1 OR v.shop_name_bn LIKE :q2 OR v.phone LIKE :q3 OR v.trade_license_no LIKE :q4 OR v.contact_person LIKE :q5)';
            $p += ['q1' => $like, 'q2' => $like, 'q3' => $like, 'q4' => $like, 'q5' => $like];
        }
        $pager = new Paginator((int) $this->db->fetchColumn("SELECT COUNT(*) FROM vendors v WHERE {$w}", $p), 25);
        $rows = $this->db->fetchAll(
            "SELECT v.*, w.balance, w.pending_balance,
                    (SELECT COUNT(*) FROM products pr WHERE pr.vendor_id = v.id AND pr.deleted_at IS NULL) AS products,
                    (SELECT COUNT(*) FROM order_vendor_splits s WHERE s.vendor_id = v.id) AS orders
               FROM vendors v LEFT JOIN vendor_wallets w ON w.vendor_id = v.id
              WHERE {$w} ORDER BY v.status = 'pending' DESC, v.id DESC LIMIT {$pager->perPage} OFFSET {$pager->offset()}",
            $p
        );
        $counts = array_column($this->db->fetchAll('SELECT status, COUNT(*) AS n FROM vendors WHERE deleted_at IS NULL GROUP BY status'), 'n', 'status');
        $deleted = (int) $this->db->fetchColumn('SELECT COUNT(*) FROM vendors WHERE deleted_at IS NOT NULL');
        $this->view('admin/vendors/index', ['title' => __('vendors_label'), 'rows' => $rows, 'pager' => $pager, 'status' => $status, 'q' => $q, 'counts' => $counts, 'deleted' => $deleted], 'admin');
    }

    private function find(string $id, bool $withDeleted = false): array
    {
        $v = $this->db->fetch('SELECT v.*, u.name AS user_name, u.last_login_at FROM vendors v JOIN users u ON u.id = v.user_id WHERE v.id = :id'
            . ($withDeleted ? '' : ' AND v.deleted_at IS NULL'), ['id' => (int) $id]);
        if (!$v) {
            $this->notFound();
        }
        return $v;
    }

    public function show(string $id): void
    {
        $v = $this->find($id, true);
        $vid = (int) $v['id'];
        Wallet::releaseDue($vid);
        $this->view('admin/vendors/show', [
            'title'    => $v['shop_name'],
            'blockers' => $v['deleted_at'] === null ? VendorAccount::deleteBlockers((int) $v['id']) : [],
            'v'        => $v,
            'docs'     => VendorAccount::docs($v),
            'area'     => VendorAccount::areaText($v['location_id'] !== null ? (int) $v['location_id'] : null),
            'stats'    => VendorAccount::stats($vid),
            'wallet'   => Wallet::forVendor($vid),
            'ledger'   => Wallet::ledger($vid, 15, 0),
            'payouts'  => $this->db->fetchAll('SELECT * FROM vendor_payouts WHERE vendor_id = :v ORDER BY id DESC LIMIT 10', ['v' => $vid]),
            'products' => (int) $this->db->fetchColumn('SELECT COUNT(*) FROM products WHERE vendor_id = :v AND deleted_at IS NULL', ['v' => $vid]),
            'recent'   => $this->db->fetchAll(
                'SELECT s.*, o.order_no, o.placed_at FROM order_vendor_splits s JOIN orders o ON o.id = s.order_id WHERE s.vendor_id = :v ORDER BY s.id DESC LIMIT 10',
                ['v' => $vid]
            ),
        ], 'admin');
    }

    public function status(string $id): void
    {
        $v = $this->find($id);
        try {
            $new = VendorAccount::changeStatus((int) $v['id'], Helpers::str('action'), mb_substr(Helpers::str('reason'), 0, 255) ?: null, (int) Auth::id());
            flash('success', __('vendor_status_saved', ['status' => __('vs_' . $new['status'])]));
        } catch (OrderException $e) {
            flash('error', $e->getMessage());
        }
        redirect('admin/vendors/' . (int) $v['id']);
    }

    public function commission(string $id): void
    {
        $v = $this->find($id);
        $rate = Helpers::str('commission_rate');
        if ($rate !== '' && (!preg_match('/^\d{1,3}(\.\d{1,2})?$/', $rate) || (float) $rate > 100)) {
            flash('error', __('v_rate'));
            redirect('admin/vendors/' . (int) $v['id']);
        }
        Vendor::updateById((int) $v['id'], ['commission_rate' => $rate === '' ? null : $rate]);
        flash('success', __('commission_saved'));
        redirect('admin/vendors/' . (int) $v['id']);
    }

    /** Soft delete (needs vendors.delete): history is kept, the shop / products / login are switched off. */
    public function destroy(string $id): void
    {
        $v = $this->find($id);
        if (Helpers::str('confirm_name') !== $v['shop_name']) {
            flash('error', __('vdel_confirm_wrong'));
            redirect('admin/vendors/' . (int) $v['id'] . '#delete');
        }
        try {
            VendorAccount::softDelete((int) $v['id'], mb_substr(Helpers::str('reason'), 0, 200), (int) Auth::id());
            flash('success', __('vdel_done', ['shop' => $v['shop_name']]));
            redirect('admin/vendors?status=deleted');
        } catch (OrderException $e) {
            flash('error', $e->getMessage());
            redirect('admin/vendors/' . (int) $v['id'] . '#delete');
        }
    }

    public function restore(string $id): void
    {
        $v = $this->find($id, true);
        try {
            VendorAccount::restore((int) $v['id'], (int) Auth::id());
            flash('success', __('vdel_restored'));
        } catch (OrderException $e) {
            flash('error', $e->getMessage());
        }
        redirect('admin/vendors/' . (int) $v['id']);
    }

    /** Change the seller's type (documents / rules / commission default follow the type). */
    public function type(string $id): void
    {
        $v = $this->find($id);
        $type = VendorType::get((int) Helpers::str('vendor_type_id'));
        if (!$type) {
            flash('error', __('v_in'));
            redirect('admin/vendors/' . (int) $v['id']);
        }
        Vendor::updateById((int) $v['id'], ['vendor_type_id' => (int) $type['id'], 'vendor_type' => $type['slug']]);
        Audit::log('vendors.type', 'vendors', (int) $v['id'], ['vendor_type_id' => $v['vendor_type_id']], ['vendor_type_id' => (int) $type['id']]);
        $blocked = (int) $this->db->fetchColumn(
            'SELECT COUNT(*) FROM products WHERE vendor_id = :v AND deleted_at IS NULL AND requires_prescription = 1',
            ['v' => (int) $v['id']]
        );
        flash('success', __('saved'));
        if ($blocked && !(int) $type['can_sell_rx']) {
            flash('warning', __('vt_rx_products_warning', ['n' => num($blocked)]));
        }
        redirect('admin/vendors/' . (int) $v['id']);
    }

    public function adjust(string $id): void
    {
        $v = $this->find($id);
        $amount = Helpers::str('amount');
        $note = trim(Helpers::str('note'));
        if (!preg_match('/^-?\d{1,9}(\.\d{1,2})?$/', $amount) || (float) $amount == 0.0 || $note === '') {
            flash('error', __('v_adjustment'));
            redirect('admin/vendors/' . (int) $v['id']);
        }
        Wallet::adjust((int) $v['id'], (float) $amount, mb_substr($note, 0, 255), (int) Auth::id());
        Audit::log('vendors.wallet_adjust', 'vendors', (int) $v['id'], null, ['amount' => $amount, 'note' => $note]);
        flash('success', __('wallet_adjusted'));
        redirect('admin/vendors/' . (int) $v['id']);
    }

    /* ================= Add / edit (staff) ================= */

    /** Number field that goes with a document. */
    private const DOC_NUMBER = ['trade_license' => 'trade_license_no', 'nid' => 'nid_no', 'drug_license' => 'drug_license_no', 'tin' => 'tin_no'];

    public function create(): void
    {
        $this->form(null, $_SESSION['_old'] ?? ['status' => 'approved', 'vendor_type_id' => (string) (array_key_first(VendorType::active()) ?? '')]);
    }

    public function edit(string $id): void
    {
        $v = $this->find($id);
        $chain = VendorAccount::locationChain($v['location_id'] !== null ? (int) $v['location_id'] : null);
        $this->form($v, $_SESSION['_old'] ?? $v + [
            'pickup_address' => $v['address'],
            'division_id'    => $chain['division']['id'] ?? '', 'district_id' => $chain['district']['id'] ?? '', 'upazila_id' => $chain['upazila']['id'] ?? '',
        ]);
    }

    private function form(?array $v, array $input): void
    {
        $this->view('admin/vendors/form', [
            'title'     => $v ? __('vendor_edit') . ' · ' . $v['shop_name'] : __('vendor_add'),
            'v'         => $v,
            'input'     => $input,
            'errors'    => $_SESSION['_errors'] ?? [],
            'types'     => VendorType::all(),
            'docs'      => $v ? VendorAccount::docs($v) : [],
            'divisions' => Location::divisions(),
            'districts' => !empty($input['division_id']) ? Location::children((int) $input['division_id']) : [],
            'upazilas'  => !empty($input['district_id']) ? Location::children((int) $input['district_id']) : [],
        ], 'admin');
        unset($_SESSION['_errors']);
        Helpers::clearOld();
    }

    public function store(): void
    {
        [$in, $type, $uploads, $errors] = $this->check(null);
        if ($errors) {
            $this->back($errors, $in, 'admin/vendors/create');
        }
        $stored = [];
        foreach ($uploads as $doc => $f) {
            $stored[$doc] = PrivateFile::store($f, 'vendor-docs');
        }
        $in['vendor_type_id'] = (int) $type['id'];
        $in['vendor_type'] = (string) $type['slug'];
        try {
            $vendorId = VendorAccount::register($in, $stored, $this->locationOf($in));
            $approved = ($in['status'] ?? '') === 'approved';
            $this->db->update('vendors', [
                'status'          => $approved ? 'approved' : 'pending',
                'approved_by'     => $approved ? Auth::id() : null,
                'approved_at'     => $approved ? date('Y-m-d H:i:s') : null,
                'bin_no'          => ($in['bin_no'] ?? '') ?: null,
                'is_featured'     => !empty($in['is_featured']) ? 1 : 0,
                'commission_rate' => can('commissions.edit') && ($in['commission_rate'] ?? '') !== '' ? $in['commission_rate'] : null,
            ], 'id = :id', ['id' => $vendorId]);
        } catch (Throwable $e) {
            foreach ($stored as $s) {
                PrivateFile::delete($s['path']);
            }
            throw $e;
        }
        Audit::log('vendors.create', 'vendors', $vendorId, null, ['shop_name' => $in['shop_name'], 'by_staff' => true]);
        flash('success', __('vendor_added', ['shop' => $in['shop_name']]));
        redirect('admin/vendors/' . $vendorId);
    }

    public function update(string $id): void
    {
        $v = $this->find($id);
        [$in, $type, $uploads, $errors] = $this->check($v);
        if ($errors) {
            $this->back($errors, $in, 'admin/vendors/' . (int) $v['id'] . '/edit');
        }
        $docs = VendorAccount::docs($v);
        $replaced = [];
        foreach ($uploads as $doc => $f) {
            if (isset($docs[$doc]['path'])) {
                $replaced[] = $docs[$doc]['path'];
            }
            $docs[$doc] = PrivateFile::store($f, 'vendor-docs');
        }
        $nul = static fn(string $k) => trim((string) ($in[$k] ?? '')) !== '' ? trim((string) $in[$k]) : null;
        $phone = Auth::normalizePhone((string) $in['phone']);
        $email = $nul('email') !== null ? strtolower((string) $in['email']) : null;
        $set = [
            'vendor_type_id'          => (int) $type['id'],
            'vendor_type'             => (string) $type['slug'],
            'shop_name'               => trim((string) $in['shop_name']),
            'shop_name_bn'            => $nul('shop_name_bn'),
            'description'             => $nul('description'),
            'contact_person'          => trim((string) $in['contact_person']),
            'phone'                   => $phone,
            'email'                   => $email,
            'address'                 => trim((string) $in['pickup_address']),
            'pickup_phone'            => $nul('pickup_phone') ? Auth::normalizePhone((string) $in['pickup_phone']) : null,
            'pickup_at'               => ($in['pickup_at'] ?? '') === 'main' ? 'main' : 'seller',
            'location_id'             => $this->locationOf($in),
            'trade_license_no'        => $nul('trade_license_no'),
            'drug_license_no'         => $nul('drug_license_no'),
            'drug_license_expiry'     => $nul('drug_license_expiry'),
            'tin_no'                  => $nul('tin_no'),
            'bin_no'                  => $nul('bin_no'),
            'nid_no'                  => $nul('nid_no'),
            'documents'               => json_encode($docs),
            'bank_name'               => $nul('bank_name'),
            'bank_branch'             => $nul('bank_branch'),
            'bank_account_name'       => $nul('bank_account_name'),
            'bank_account_no'         => $nul('bank_account_no'),
            'bank_routing_no'         => $nul('bank_routing_no'),
            'mobile_banking_provider' => $nul('mobile_banking_provider'),
            'mobile_banking_no'       => $nul('mobile_banking_no') ? Auth::normalizePhone((string) $in['mobile_banking_no']) : null,
            'is_featured'             => !empty($in['is_featured']) ? 1 : 0,
        ];
        if (can('commissions.edit')) {
            $set['commission_rate'] = $nul('commission_rate');
        }
        $user = ['name' => $set['contact_person'], 'phone' => $phone, 'email' => $email];
        if (($in['password'] ?? '') !== '') {
            $user['password_hash'] = password_hash((string) $in['password'], PASSWORD_DEFAULT);
            $user['remember_token'] = null; // signed out of "remember me" everywhere
        }
        try {
            $this->db->transaction(function (Database $db) use ($v, $set, $user): void {
                $db->update('vendors', $set, 'id = :id', ['id' => (int) $v['id']]);
                $db->update('users', $user, 'id = :id', ['id' => (int) $v['user_id']]);
            });
        } catch (Throwable $e) {
            foreach ($uploads as $doc => $f) {
                PrivateFile::delete($docs[$doc]['path']);
            }
            throw $e;
        }
        foreach ($replaced as $p) {
            PrivateFile::delete($p); // old file only after the new one is saved
        }
        $before = array_intersect_key($v, $set);
        unset($before['documents'], $set['documents']);
        Audit::log('vendors.update', 'vendors', (int) $v['id'], $before, $set + ['password_changed' => isset($user['password_hash']), 'documents_replaced' => array_keys($uploads)]);
        flash('success', __('vendor_updated', ['shop' => $set['shop_name']]));
        redirect('admin/vendors/' . (int) $v['id']);
    }

    /** @return array{0: array, 1: ?array, 2: array, 3: array} [input, type, uploaded docs, errors] */
    private function check(?array $v): array
    {
        $in = $this->postData();
        foreach (['phone', 'pickup_phone', 'nid_no', 'mobile_banking_no'] as $f) {
            if (isset($in[$f])) {
                $in[$f] = preg_replace('/[\s-]/', '', bn_to_en_digits((string) $in[$f]));
            }
        }
        $userId = $v ? (int) $v['user_id'] : 0;
        $type = VendorType::get((int) ($in['vendor_type_id'] ?? 0));
        $errors = $this->validate($in, [
            'shop_name'               => 'required|max:150',
            'shop_name_bn'            => 'max:150',
            'description'             => 'max:1000',
            'contact_person'          => 'required|max:150',
            'phone'                   => 'required|phone',
            'email'                   => 'email|max:191',
            'password'                => ($v ? '' : 'required|') . 'min:8|max:72',
            'pickup_address'          => 'required|min:5|max:255',
            'pickup_phone'            => 'phone',
            'division_id'             => 'required|integer',
            'district_id'             => 'required|integer',
            'upazila_id'              => 'integer',
            'trade_license_no'        => 'max:100',
            'drug_license_no'         => 'max:100',
            'drug_license_expiry'     => 'date',
            'tin_no'                  => 'max:50',
            'bin_no'                  => 'max:50',
            'bank_name'               => 'max:100',
            'bank_branch'             => 'max:100',
            'bank_account_name'       => 'max:150',
            'bank_account_no'         => 'max:50',
            'bank_routing_no'         => 'max:20',
            'mobile_banking_provider' => 'in:' . implode(',', VendorAccount::MFS),
            'mobile_banking_no'       => 'phone',
        ]);
        if (!$type) {
            $errors['vendor_type_id'] = __('vr_pick_type');
        }
        if (!$v && !in_array($in['status'] ?? '', ['approved', 'pending'], true)) {
            $in['status'] = 'pending';
        }
        if (!isset($errors['phone']) && User::phoneExists((string) $in['phone'], $userId)) {
            $errors['phone'] = __('phone_taken');
        }
        if (!isset($errors['email']) && ($in['email'] ?? '') !== '' && User::emailExists((string) $in['email'], $userId)) {
            $errors['email'] = __('email_taken');
        }
        if (($in['nid_no'] ?? '') !== '' && !preg_match('/^(\d{10}|\d{13}|\d{17})$/', (string) $in['nid_no'])) {
            $errors['nid_no'] = __('v_nid');
        }
        $rate = (string) ($in['commission_rate'] ?? '');
        if ($rate !== '' && (!preg_match('/^\d{1,3}(\.\d{1,2})?$/', $rate) || (float) $rate > 100)) {
            $errors['commission_rate'] = __('v_rate');
        }
        if (!array_intersect_key($errors, array_flip(['division_id', 'district_id', 'upazila_id']))) {
            $errors += Address::validateLocations((int) $in['division_id'], (int) $in['district_id'], ($in['upazila_id'] ?? '') !== '' ? (int) $in['upazila_id'] : null);
        }
        if ($type && (int) $type['needs_drug_license']) {
            if (trim((string) ($in['drug_license_no'] ?? '')) === '' && !isset($errors['drug_license_no'])) {
                $errors['drug_license_no'] = __('v_required');
            }
            if (!isset($errors['drug_license_expiry']) && (($in['drug_license_expiry'] ?? '') === '' || $in['drug_license_expiry'] <= date('Y-m-d'))) {
                $errors['drug_license_expiry'] = __('v_drug_license_expiry');
            }
        }
        // documents: staff may add or replace any of them; none is forced (papers can be added later)
        $uploads = [];
        foreach (VendorAccount::DOCS as $doc) {
            $f = Upload::files($doc . '_file')[0] ?? null;
            if (!$f || ($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            if ($err = PrivateFile::validate($f)) {
                $errors[$doc . '_file'] = $err;
            } else {
                $uploads[$doc] = $f;
            }
        }
        return [$in, $type, $uploads, $errors];
    }

    private function locationOf(array $in): int
    {
        return ($in['upazila_id'] ?? '') !== '' ? (int) $in['upazila_id'] : (int) $in['district_id'];
    }

    /** Back to the form with the errors (files must be chosen again). */
    private function back(array $errors, array $in, string $to): void
    {
        $_SESSION['_errors'] = $errors;
        unset($in['password']);
        Helpers::setOld($in);
        flash('error', __('form_has_errors') . ' ' . __('vendor_reselect_files'));
        redirect($to);
    }

    public function document(string $id, string $doc): void
    {
        $v = $this->find($id, true);
        $file = VendorAccount::docs($v)[$doc] ?? null;
        if (!$file || !in_array($doc, VendorAccount::DOCS, true)) {
            $this->notFound();
        }
        Audit::log('vendors.view_document', 'vendors', (int) $v['id'], null, ['doc' => $doc]);
        PrivateFile::stream($file['path'], $v['slug'] . '-' . $doc);
    }
}
