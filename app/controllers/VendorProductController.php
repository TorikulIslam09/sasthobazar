<?php
declare(strict_types=1);

/**
 * Sellers add and edit their own products (Settings → Vendors → "Sellers can add products").
 *  - A new product is saved as "pending" and goes live when staff approve it (Admin → Products, status Active).
 *  - Editing a live product: price and stock changes stay live; any other change sends it back for approval.
 *  - Stock goes through Inventory (stock ledger), never straight into products.stock_qty.
 *  - Seller type rules apply: allowed categories, prescription medicine only for types that may sell it.
 */
class VendorProductController extends VendorBaseController
{
    /** Fields whose change does NOT need a new approval. */
    private const LIVE_FIELDS = ['mrp', 'price'];

    private function manager(): array
    {
        $v = $this->activeVendor();
        $this->requireApproved($v);
        if (!setting('vendor_can_add_products', true)) {
            flash('warning', __('vp_disabled'));
            redirect('vendor-panel/products');
        }
        return $v;
    }

    private function own(array $v, int $id): array
    {
        $p = $this->db->fetch('SELECT * FROM products WHERE id = :id AND vendor_id = :v AND deleted_at IS NULL', ['id' => $id, 'v' => (int) $v['id']]);
        if (!$p) {
            $this->notFound();
        }
        return $p;
    }

    public function create(): void
    {
        $v = $this->manager();
        $this->form($v, null, ['product_type' => '', 'unit' => 'pcs', 'stock' => '', 'track_stock' => '1', 'cod_available' => '1'], []);
    }

    public function edit(string $id): void
    {
        $v = $this->manager();
        $p = $this->own($v, (int) $id);
        $in = array_map(static fn($x) => $x === null ? '' : (string) $x, $p);
        $in['price'] = (string) $p['mrp'];
        $in['sale_price'] = (float) $p['price'] < (float) $p['mrp'] ? (string) $p['price'] : '';
        $in['stock'] = (string) (int) $p['stock_qty'];
        $this->form($v, $p, $in + ProductType::toInput((int) $p['id']), []);
    }

    public function store(): void
    {
        $v = $this->manager();
        $in = $this->input();
        [$errors, $files] = $this->check($v, $in, null);
        if ($errors) {
            $this->form($v, null, $in, $errors);
            return;
        }
        $paths = $this->storeFiles($files);
        try {
            $id = $this->db->transaction(function () use ($v, $in, $paths) {
                $id = Product::create($this->row($in, 0) + [
                    'vendor_id' => (int) $v['id'], 'status' => 'pending', 'created_by' => Auth::id(),
                    'track_stock' => 1, 'min_order_qty' => 1, 'low_stock_threshold' => 5,
                ]);
                ProductType::saveValues($id, $in['product_type'], $in);
                $this->addImages($id, $in['name_en'], $paths, true);
                return $id;
            });
        } catch (PDOException $e) {
            $this->discard($paths);
            if ($e->getCode() === '23000') {
                $this->form($v, null, $in, ['sku' => __('sku_taken')]);
                return;
            }
            throw $e;
        }
        $stockMsg = $this->setStock($id, (int) ($in['stock'] ?: 0), 0, $in['expiry_date'] ?? '');
        Audit::log('vendor.product_create', 'products', $id, null, ['name' => $in['name_en'], 'vendor_id' => (int) $v['id']]);
        $this->notifyStaff($v, $in['name_en'], $id);
        flash('success', __('vp_submitted', ['name' => $in['name_en']]) . ($stockMsg ? ' ' . $stockMsg : ''));
        redirect('vendor-panel/products');
    }

    public function update(string $id): void
    {
        $v = $this->manager();
        $p = $this->own($v, (int) $id);
        $in = $this->input();
        [$errors, $files] = $this->check($v, $in, $p);
        if ($errors) {
            $this->form($v, $p, $in, $errors);
            return;
        }
        $pid = (int) $p['id'];
        $row = $this->row($in, $pid);
        if (Product::variants($pid)) { // admin-made product with sizes: prices live on the sizes, not here
            unset($row['mrp'], $row['price']);
        }
        $deletes = array_map('intval', array_keys(array_filter((array) ($_POST['delete_image'] ?? []), static fn($x) => $x === '1')));
        $changed = array_keys(array_filter($row, static fn($val, $k) => (string) ($p[$k] ?? '') !== (string) ($val ?? ''), ARRAY_FILTER_USE_BOTH));
        $needsReview = $files || $deletes || array_diff($changed, [...self::LIVE_FIELDS, 'slug']) || ProductType::changed($pid, $in['product_type'], $in);
        // a live product edited in content goes back for approval; rejected / draft ones are re-submitted
        if ($needsReview || in_array($p['status'], ['rejected', 'draft'], true)) {
            $row['status'] = $p['status'] === 'inactive' && !$needsReview ? 'inactive' : 'pending';
            $row['rejection_reason'] = null;
        }
        unset($row['slug']); // the address of a product never changes after it is created
        $paths = $this->storeFiles($files);
        $removed = [];
        try {
            $removed = $this->db->transaction(function () use ($pid, $row, $in, $paths, $deletes) {
                Product::updateById($pid, $row);
                ProductType::saveValues($pid, $in['product_type'], $in);
                $gone = [];
                foreach (Product::images($pid) as $img) {
                    if (in_array((int) $img['id'], $deletes, true)) {
                        $this->db->delete('product_images', 'id = :id AND product_id = :p', ['id' => (int) $img['id'], 'p' => $pid]);
                        $gone[] = $img['path'];
                    }
                }
                $this->addImages($pid, $in['name_en'], $paths, false);
                return $gone;
            });
        } catch (PDOException $e) {
            $this->discard($paths);
            if ($e->getCode() === '23000') {
                $this->form($v, $p, $in, ['sku' => __('sku_taken')]);
                return;
            }
            throw $e;
        }
        $this->discard($removed);
        $stockMsg = $in['stock'] !== '' && !Product::variants($pid) ? $this->setStock($pid, (int) $in['stock'], (int) $p['stock_qty'], $in['expiry_date'] ?? '') : null;
        Audit::log('vendor.product_update', 'products', $pid, ['status' => $p['status']], ['status' => $row['status'] ?? $p['status'], 'changed' => $changed]);
        if (($row['status'] ?? '') === 'pending' && $p['status'] !== 'pending') {
            $this->notifyStaff($v, $in['name_en'], $pid);
        }
        $msg = ($row['status'] ?? '') === 'pending' ? __('vp_resubmitted') : __('vp_saved_live');
        flash('success', $msg . ($stockMsg ? ' ' . $stockMsg : ''));
        redirect('vendor-panel/products');
    }

    /** Quick stock update from the products list. */
    public function stock(string $id): void
    {
        $v = $this->manager();
        $p = $this->own($v, (int) $id);
        $qty = Helpers::str('stock');
        if (!ctype_digit($qty) || (int) $qty > 1000000 || Product::variants((int) $p['id'])) {
            flash('error', __('vp_stock_bad'));
            redirect('vendor-panel/products');
        }
        $msg = $this->setStock((int) $p['id'], (int) $qty, (int) $p['stock_qty'], '');
        flash($msg && str_starts_with($msg, '⚠') ? 'error' : 'success', $msg ?? __('vp_stock_same'));
        redirect('vendor-panel/products');
    }

    /* ---------------- helpers ---------------- */

    private function input(): array
    {
        $in = ProductType::readPost($this->postData());
        $in['requires_prescription'] = ($in['requires_prescription'] ?? '') === '1' ? '1' : '0';
        $in['cod_available'] = ($in['cod_available'] ?? '') === '1' ? '1' : '0';
        foreach (['name_en', 'name_bn', 'sku', 'short_description', 'description', 'stock', 'expiry_date', 'price', 'sale_price', 'brand_id', 'category_id', 'product_type', 'unit'] as $k) {
            $in[$k] = trim((string) ($in[$k] ?? ''));
        }
        return $in;
    }

    /** @return array{0: array, 1: array} [errors, validated new photos] */
    private function check(array $v, array $in, ?array $p): array
    {
        $errors = $this->validate($in, [
            'name_en'           => 'required|max:255',
            'name_bn'           => 'max:255',
            'product_type'      => 'required|in:' . implode(',', array_keys(ProductType::options($p['product_type'] ?? null))),
            'category_id'       => 'required|integer',
            'brand_id'          => 'integer',
            'sku'               => 'max:100',
            'unit'              => 'required|in:' . implode(',', Product::UNITS),
            'short_description' => 'max:500',
            'description'       => 'max:20000',
            'price'             => 'required|decimal|gte:0.01',
            'sale_price'        => 'decimal',
            'stock'             => 'integer|gte:0|lte:1000000',
            'expiry_date'       => 'date',
        ]);
        $vt = VendorType::forVendor($v);
        if (!isset($errors['category_id']) && !isset(Category::allById()[(int) $in['category_id']])) {
            $errors['category_id'] = __('v_in');
        } elseif (!isset($errors['category_id']) && $vt && !VendorType::allowsCategory($vt, (int) $in['category_id'])) {
            $errors['category_id'] = __('vt_category_not_allowed', ['type' => VendorType::label($vt)]);
        }
        if (!isset($errors['brand_id']) && $in['brand_id'] !== '' && !Brand::find((int) $in['brand_id'])) {
            $errors['brand_id'] = __('v_in');
        }
        if ($in['requires_prescription'] === '1' && $vt && !(int) $vt['can_sell_rx']) {
            $errors['requires_prescription'] = __('vt_rx_not_allowed', ['type' => VendorType::label($vt)]);
        }
        if (!isset($errors['product_type'])) {
            $errors += ProductType::validate($in['product_type'], $in);
        }
        if (!isset($errors['sale_price']) && !isset($errors['price']) && $in['sale_price'] !== '' && (float) $in['sale_price'] > (float) $in['price']) {
            $errors['sale_price'] = __('sale_gt_price');
        }
        if (!isset($errors['sku']) && $in['sku'] !== '') {
            if (!preg_match('/^[A-Za-z0-9._\/-]+$/', $in['sku'])) {
                $errors['sku'] = __('v_sku');
            } elseif (Product::skuExists($in['sku'], (int) $v['id'], (int) ($p['id'] ?? 0))) {
                $errors['sku'] = __('sku_taken');
            }
        }
        // photos: at least one for a new product
        $kept = 0;
        if ($p) {
            $del = (array) ($_POST['delete_image'] ?? []);
            foreach (Product::images((int) $p['id']) as $img) {
                $kept += ($del[$img['id']] ?? '') === '1' ? 0 : 1;
            }
        }
        $files = [];
        $fileErrors = [];
        foreach (Upload::files('new_images') as $f) {
            $err = Upload::validateImage($f);
            $info = $err ? null : @getimagesize((string) $f['tmp_name']);
            if (!$err && ($info === false || !in_array($info['mime'] ?? '', Product::IMAGE_TYPES, true))) {
                $err = __('product_img_bad_type', ['name' => mb_substr(basename((string) $f['name']), 0, 80)]);
            } elseif (!$err && ($info[0] > Product::IMAGE_MAX_PX || $info[1] > Product::IMAGE_MAX_PX)) {
                $err = __('upload_too_big_dim', ['name' => mb_substr(basename((string) $f['name']), 0, 80), 'px' => Product::IMAGE_MAX_PX]);
            }
            if ($err) {
                $fileErrors[] = $err;
            } else {
                $files[] = $f;
            }
        }
        if ($kept + count($files) > Product::MAX_IMAGES) {
            $fileErrors[] = __('too_many_images', ['n' => Product::MAX_IMAGES]);
        }
        if (!$fileErrors && $kept + count($files) === 0) {
            $fileErrors[] = __('vp_photo_required');
        }
        if ($fileErrors) {
            $errors['new_images'] = implode(' ', $fileErrors);
        }
        if ($errors && $files) {
            $errors['new_images'] = trim(($errors['new_images'] ?? '') . ' ' . __('reselect_files'));
        }
        return [$errors, $errors ? [] : $files];
    }

    private function row(array $in, int $selfId): array
    {
        $nul = static fn(string $k) => $in[$k] !== '' ? $in[$k] : null;
        return [
            'category_id'           => (int) $in['category_id'],
            'brand_id'              => $in['brand_id'] !== '' ? (int) $in['brand_id'] : null,
            'product_type'          => $in['product_type'],
            'name_en'               => $in['name_en'],
            'name_bn'               => $nul('name_bn'),
            'slug'                  => Product::uniqueSlug(Product::slugBase($in['name_en'], ($in['strength'] ?? '') !== '' ? $in['strength'] : null), $selfId),
            'sku'                   => $nul('sku'),
            'unit'                  => $in['unit'],
            'short_description'     => $nul('short_description'),
            'description'           => $nul('description'),
            'mrp'                   => $in['price'],
            'price'                 => $in['sale_price'] !== '' ? $in['sale_price'] : $in['price'],
            'cod_available'         => (int) $in['cod_available'],
        ] + ProductType::columnValues($in['product_type'], $in);
    }

    /** Bring stock to $target through the stock ledger. Returns a message for the seller, or null when nothing changed. */
    private function setStock(int $pid, int $target, int $current, string $expiry): ?string
    {
        $diff = $target - $current;
        if ($diff === 0) {
            return null;
        }
        try {
            if ($diff > 0) {
                Inventory::receive(['product_id' => $pid, 'quantity' => $diff, 'type' => 'stock_in', 'batch_no' => 'VND-' . date('ymd'),
                    'expiry_date' => $expiry !== '' ? $expiry : null, 'note' => 'Seller stock update']);
            } else {
                Inventory::remove(['product_id' => $pid, 'quantity' => -$diff, 'type' => 'stock_out', 'note' => 'Seller stock update']);
            }
        } catch (InventoryException $e) {
            return '⚠ ' . __('vp_stock_failed') . ' ' . $e->getMessage();
        }
        return __('vp_stock_now', ['n' => num($target)]);
    }

    private function storeFiles(array $files): array
    {
        $paths = [];
        try {
            foreach ($files as $f) {
                $path = Upload::storeImage($f, 'products');
                $paths[] = $path;
                Watermark::applyToStored($path);
            }
        } catch (Throwable $e) {
            $this->discard($paths);
            throw $e;
        }
        return $paths;
    }

    private function discard(array $paths): void
    {
        foreach ($paths as $path) {
            Upload::delete($path);
            Watermark::forget($path);
        }
    }

    private function addImages(int $pid, string $name, array $paths, bool $first): void
    {
        $sort = (int) $this->db->fetchColumn('SELECT COALESCE(MAX(sort_order), 0) FROM product_images WHERE product_id = :p', ['p' => $pid]);
        foreach ($paths as $i => $path) {
            $this->db->insert('product_images', ['product_id' => $pid, 'path' => $path, 'alt' => mb_substr($name, 0, 255), 'sort_order' => $sort + $i + 1, 'is_primary' => 0]);
        }
        Product::normalizePrimaryImage($pid, null);
    }

    private function form(array $v, ?array $p, array $input, array $errors): void
    {
        $vt = VendorType::forVendor($v);
        $cats = array_values(array_filter(Category::tree(), static fn($c) => (int) $c['is_active'] && (!$vt || VendorType::allowsCategory($vt, (int) $c['id']))));
        $this->view('vendor/product_form', [
            'title'      => $p ? __('vp_edit') : __('vp_add'),
            'vendor'     => $v,
            'product'    => $p,
            'input'      => $input,
            'errors'     => $errors,
            'images'     => $p ? Product::images((int) $p['id']) : [],
            'hasSizes'   => $p ? (bool) Product::variants((int) $p['id']) : false,
            'categories' => $cats,
            'brands'     => array_values(array_filter(Brand::options(), static fn($b) => (int) $b['is_active'])),
            'canRx'      => !$vt || (int) $vt['can_sell_rx'],
        ], 'vendor');
    }

    private function notifyStaff(array $v, string $name, int $pid): void
    {
        $staff = $this->db->fetchAll(
            "SELECT DISTINCT u.id FROM users u
              WHERE u.status = 'active' AND u.deleted_at IS NULL AND (u.user_type = 'super_admin' OR (u.user_type = 'employee' AND EXISTS (
                    SELECT 1 FROM role_permissions rp JOIN permissions p ON p.id = rp.permission_id
                     WHERE rp.role_id = u.role_id AND p.`key` = 'products.approve')))
              LIMIT 50"
        );
        foreach ($staff as $s) {
            Notification::send((int) $s['id'], 'vendor', __('notif_vp_review', ['shop' => $v['shop_name'], 'name' => $name]), null, url('admin/products/' . $pid . '/edit'));
        }
    }
}
