<?php
declare(strict_types=1);

/**
 * Products: list (search, filters, sort, pagination), create/edit with variants + multiple images,
 * delete, CSV export, CSV import.
 *
 * Form field names use the business terms; they map to DB columns like this:
 *   price          -> products.mrp         (regular price / MRP, required)
 *   sale_price     -> products.price       (blank = no sale, price = MRP)
 *   purchase_price -> products.cost_price
 *
 * Status: only users with "products.approve" can set Active or Rejected. Others can save as
 * Draft / Pending review / Inactive (or keep the status the product already has).
 */
class AdminProductController extends Controller
{
    public const PER_PAGE = [10, 20, 50, 100, 500, 1000];

    /* ================= List / export ================= */

    public function index(): void
    {
        $filters = $this->filters();
        $p = new Paginator(Product::countFiltered($filters), $filters['per_page']);
        $this->view('admin/products/index', [
            'title'        => __('products'),
            'products'     => Product::filtered($filters, $p->perPage, $p->offset()),
            'paginator'    => $p,
            'filters'      => $filters,
            'categories'   => Category::tree(),
            'brands'       => Brand::options(),
            'vendors'      => Vendor::options(),
            'statusCounts' => Product::statusCounts(),
            'trashCount'   => Product::trashCount(),
            'types'        => ProductType::all(),
        ], 'admin');
    }

    public function export(): void
    {
        $filters = $this->filters();
        $rows = Product::filtered($filters, 50000, 0);
        Audit::log('products.export', 'products', null, null, ['filters' => array_filter($filters), 'rows' => count($rows)]);
        Helpers::csvDownload('products-' . date('Ymd-His') . '.csv', ProductCsv::COLUMNS, array_map([ProductCsv::class, 'exportRow'], $rows));
    }

    /**
     * Products → "Export for live site": one ZIP with products.csv + the photos, made to be imported on another copy of this
     * shop (local → live). No local ids inside; the other site finds an existing product by SKU or web address (slug).
     */
    public function exportPackage(): void
    {
        if (!class_exists('ZipArchive')) {
            flash('error', __('imgimp_no_zip_ext'));
            back();
        }
        @set_time_limit(600);
        $filters = $this->filters();
        $rows = Product::filtered($filters, ProductCsv::MAX_ROWS, 0);
        if (!$rows) {
            flash('error', __('xfer_nothing'));
            back();
        }
        $cats = Category::allById();
        $pathOf = static function (?int $id) use ($cats): array {
            $names = [];
            for ($i = 0; $id && isset($cats[$id]) && $i < 10; $i++) {
                array_unshift($names, (string) $cats[$id]['name_en']);
                $id = $cats[$id]['parent_id'] !== null ? (int) $cats[$id]['parent_id'] : null;
            }
            return $names;
        };
        $ids = array_map(static fn($p) => (int) $p['id'], $rows);
        $imgs = [];
        foreach (array_chunk($ids, 1000) as $chunk) {
            foreach ($this->db->fetchAll('SELECT product_id, path FROM product_images WHERE product_id IN (' . implode(',', $chunk) . ') ORDER BY product_id, is_primary DESC, sort_order, id') as $im) {
                $imgs[(int) $im['product_id']][] = (string) $im['path'];
            }
        }
        $tmp = tempnam(sys_get_temp_dir(), 'sbx');
        $zip = new ZipArchive();
        $zip->open($tmp, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $csv = fopen('php://temp', 'r+');
        fwrite($csv, "\xEF\xBB\xBF");
        fputcsv($csv, ProductCsv::TRANSFER_COLUMNS);
        $photos = 0;
        $skipped = 0;
        $publicDir = realpath(ROOT_PATH . '/public');
        foreach ($rows as $p) {
            $cell = [];
            foreach ($imgs[(int) $p['id']] ?? [] as $n => $path) {
                if (str_starts_with($path, 'https://')) {
                    $cell[] = $path;
                    continue;
                }
                $file = realpath(ROOT_PATH . '/public/' . ltrim($path, '/'));
                $ext = strtolower(pathinfo((string) $file, PATHINFO_EXTENSION));
                if (!$file || !str_starts_with($file, (string) $publicDir) || !in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'gif'], true)) {
                    $skipped++; // missing file or a demo drawing (svg) the importer does not take
                    continue;
                }
                $name = 'p' . (int) $p['id'] . '-' . ($n + 1) . '.' . $ext;
                $zip->addFile($file, 'images/' . $name);
                $cell[] = $name;
                $photos++;
            }
            fputcsv($csv, ProductCsv::transferRow($p, $pathOf($p['category_id'] !== null ? (int) $p['category_id'] : null), implode('|', $cell)));
        }
        rewind($csv);
        $zip->addFromString('products.csv', (string) stream_get_contents($csv));
        fclose($csv);
        $zip->addFromString('sasthobazar-package.json', json_encode(['type' => 'products', 'version' => 1, 'rows' => count($rows),
            'photos' => $photos, 'created_at' => date('c')], JSON_PRETTY_PRINT));
        $zip->close();
        Audit::log('products.export_package', 'products', null, null, ['filters' => array_filter($filters), 'rows' => count($rows), 'photos' => $photos, 'photos_skipped' => $skipped]);
        while (ob_get_level()) {
            ob_end_clean();
        }
        header('Content-Type: application/zip');
        header('Content-Disposition: attachment; filename="products-for-live-' . date('Ymd-His') . '.zip"');
        header('Content-Length: ' . filesize($tmp));
        header('Cache-Control: private, no-store');
        readfile($tmp);
        @unlink($tmp);
        exit;
    }

    /* ================= Create / edit ================= */

    public function create(): void
    {
        $this->renderForm(null, [
            'product_type' => '', 'source_type' => 'own', 'unit' => 'pcs', 'status' => 'draft', 'min_order_qty' => '1',
            'low_stock_threshold' => '10', 'vat_percent' => '0', 'track_stock' => '1', 'cod_available' => '1', 'weight_grams' => '0',
            'category_id' => ctype_digit(Helpers::str('category_id')) ? Helpers::str('category_id') : '',
        ], [], []);
    }

    public function store(): void
    {
        $in = $this->input();
        $variants = $this->variantInput();
        [$errors, $newFiles] = $this->validateProduct($in, $variants, null);
        if ($errors) {
            $this->renderForm(null, $in, $variants, $errors);
            return;
        }

        $stored = $this->storeFiles($newFiles);
        try {
            $id = $this->db->transaction(function () use ($in, $variants, $stored) {
                $id = Product::create($this->toRow($in, 0) + ['created_by' => Auth::id()]);
                ProductType::saveValues($id, $in['product_type'], $in);
                if ($variants) {
                    Product::syncVariants($id, $this->variantsToModel($variants));
                }
                $this->saveImages($id, $in, $stored, []);
                return $id;
            });
        } catch (PDOException $e) {
            $this->discardFiles($stored);
            if ($e->getCode() === '23000') {
                $this->renderForm(null, $in, $variants, ['sku' => __('duplicate_value')]);
                return;
            }
            throw $e;
        }

        flash('success', __('product_saved', ['name' => $in['name_en']]));
        redirect(($in['_after'] ?? '') === 'new' ? 'admin/products/create' : 'admin/products/' . $id . '/edit');
    }

    public function edit(string $id): void
    {
        $product = $this->findProduct((int) $id);
        $this->renderForm($product, $this->productToInput($product), $this->variantsToInput(Product::variants((int) $product['id'])), []);
    }

    public function update(string $id): void
    {
        $product = $this->findProduct((int) $id);
        $in = $this->input();
        $variants = $this->variantInput();
        [$errors, $newFiles] = $this->validateProduct($in, $variants, $product);
        if ($errors) {
            $this->renderForm($product, $in, $variants, $errors);
            return;
        }

        $pid = (int) $product['id'];
        $stored = $this->storeFiles($newFiles);
        $existingImages = Product::images($pid);
        try {
            $removedPaths = $this->db->transaction(function () use ($pid, $in, $variants, $stored, $existingImages) {
                Product::updateById($pid, $this->toRow($in, $pid));
                ProductType::saveValues($pid, $in['product_type'], $in);
                Product::syncVariants($pid, $this->variantsToModel($variants));
                return $this->saveImages($pid, $in, $stored, $existingImages);
            });
        } catch (PDOException $e) {
            $this->discardFiles($stored);
            if ($e->getCode() === '23000') {
                $this->renderForm($product, $in, $variants, ['sku' => __('duplicate_value')]);
                return;
            }
            throw $e;
        }
        $this->discardFiles($removedPaths); // only after the DB commit succeeded
        // tell the seller when their product is approved / not approved
        if ($product['vendor_id'] !== null && $product['status'] !== $in['status'] && in_array($in['status'], ['active', 'rejected'], true)) {
            $owner = (int) $this->db->fetchColumn('SELECT user_id FROM vendors WHERE id = :v', ['v' => (int) $product['vendor_id']]);
            if ($owner) {
                Notification::send($owner, 'vendor', __($in['status'] === 'active' ? 'notif_vp_approved' : 'notif_vp_rejected', ['name' => $in['name_en']]),
                    $in['status'] === 'rejected' ? (string) ($in['rejection_reason'] ?? '') : null, url('vendor-panel/products/' . $pid . '/edit'));
            }
        }

        flash('success', __('product_saved', ['name' => $in['name_en']]));
        redirect('admin/products/' . $pid . '/edit');
    }

    public function destroy(string $id): void
    {
        $product = $this->findProduct((int) $id);
        $result = Product::remove((int) $product['id']);
        flash('success', __($result === 'archived' ? 'product_archived' : 'product_deleted', ['name' => $product['name_en']]));
        $back = $_SERVER['HTTP_REFERER'] ?? '';
        // Don't go "back" to the edit page of the product that no longer exists
        str_contains($back, '/products/' . $product['id'] . '/') ? redirect('admin/products') : back();
    }

    /** Bulk actions from the list: action => permission needed */
    public const BULK = [
        'active'       => 'products.approve',
        'pending'      => 'products.edit',
        'draft'        => 'products.edit',
        'inactive'     => 'products.edit',
        'feature'      => 'products.edit',
        'unfeature'    => 'products.edit',
        'cod_on'       => 'products.edit',
        'cod_off'      => 'products.edit',
        'rx_on'        => 'products.edit',
        'rx_off'       => 'products.edit',
        'set_category' => 'products.edit',
        'set_brand'    => 'products.edit',
        'set_type'     => 'products.edit',
        'trash'        => 'products.delete',
        'restore'      => 'products.delete',
        'delete'       => 'products.delete',
    ];
    /** Actions offered in the Trash view (the others work on live products only) */
    public const TRASH_ACTIONS = ['restore', 'delete'];
    private const BULK_MAX = 1000;

    /** POST admin/products/bulk: ids[] + action (ticked rows of the list). */
    public function bulk(): void
    {
        $action = Helpers::str('action');
        $ids = array_values(array_unique(array_filter(array_map('intval', (array) ($_POST['ids'] ?? [])), static fn($i) => $i > 0)));
        if (!isset(self::BULK[$action])) {
            flash('error', __('bulk_choose_action'));
            back();
        }
        if (!can(self::BULK[$action])) {
            flash('error', __('bulk_no_permission'));
            back();
        }
        if (!$ids) {
            flash('error', __('bulk_none_selected'));
            back();
        }
        if (count($ids) > self::BULK_MAX) {
            flash('error', __('bulk_too_many', ['n' => num(self::BULK_MAX)]));
            back();
        }
        $in = implode(',', $ids); // ints only
        // restore works on trashed products, permanent delete on any, the rest on live products only
        $where = match ($action) {
            'restore' => 'deleted_at IS NOT NULL',
            'delete'  => '1 = 1',
            default   => 'deleted_at IS NULL',
        };
        $rows = $this->db->fetchAll("SELECT id, product_type FROM products WHERE id IN ($in) AND {$where}");
        $live = array_map('intval', array_column($rows, 'id'));
        if (!$live) {
            flash('error', __('bulk_none_selected'));
            back();
        }

        if ($action === 'delete') {
            $deleted = $archived = 0;
            $failed = [];
            foreach ($live as $id) {
                try {
                    Product::remove($id) === 'archived' ? $archived++ : $deleted++;
                } catch (Throwable $e) {
                    error_log('Product delete ' . $id . ': ' . $e->getMessage());
                    $failed[] = '#' . $id;
                }
            }
            flash($deleted || $archived ? 'success' : 'error', __('bulk_deleted', ['n' => num($deleted)]) . ($archived ? ' ' . __('bulk_archived', ['n' => num($archived)]) : '')
                . ($failed ? ' ' . __('bulk_delete_failed', ['n' => num(count($failed)), 'ids' => implode(', ', array_slice($failed, 0, 20))]) : ''));
            back();
        }
        if ($action === 'trash' || $action === 'restore') {
            $n = 0;
            foreach ($live as $id) {
                $n += (int) ($action === 'trash' ? Product::trash($id) : Product::restore($id));
            }
            flash('success', __($action === 'trash' ? 'bulk_trashed' : 'bulk_restored', ['n' => num($n)]));
            back();
        }

        // set category / brand / type: the chosen value comes with the action
        $set = null;
        if ($action === 'set_category') {
            $cid = (int) Helpers::str('bulk_category_id');
            if (!$cid || !$this->db->fetchColumn('SELECT 1 FROM categories WHERE id = :id', ['id' => $cid])) {
                flash('error', __('bulk_pick_value'));
                back();
            }
            $set = ['category_id' => $cid];
        } elseif ($action === 'set_brand') {
            $bv = Helpers::str('bulk_brand_id');
            if ($bv === '' || ($bv !== '0' && !$this->db->fetchColumn('SELECT 1 FROM brands WHERE id = :id', ['id' => (int) $bv]))) {
                flash('error', __('bulk_pick_value'));
                back();
            }
            $set = ['brand_id' => $bv === '0' ? null : (int) $bv];
        } elseif ($action === 'set_type') {
            $type = Helpers::str('bulk_type');
            if (!ProductType::exists($type)) {
                flash('error', __('bulk_pick_value'));
                back();
            }
            $set = ['product_type' => $type];
            // a type without the prescription switch cannot keep "prescription needed"
            if (!array_filter(ProductType::fields($type), static fn($f) => $f['kind'] === 'rx')) {
                $set['requires_prescription'] = 0;
            }
        }

        $skipped = 0;
        $types = array_column($rows, 'product_type', 'id');
        foreach ($live as $id) {
            $row = $set ?? match ($action) {
                'active', 'pending', 'inactive', 'draft' => ['status' => $action],
                'feature'   => ['is_featured' => 1],
                'unfeature' => ['is_featured' => 0],
                'cod_on'    => ['cod_available' => 1],
                'cod_off'   => ['cod_available' => 0],
                'rx_on'     => ['requires_prescription' => 1],
                'rx_off'    => ['requires_prescription' => 0],
            };
            // prescription can only be switched on for types that have the prescription switch (medicine)
            if ($action === 'rx_on' && !array_filter(ProductType::fields((string) ($types[$id] ?? '')), static fn($f) => $f['kind'] === 'rx')) {
                $skipped++;
                continue;
            }
            Product::updateById($id, $row); // audited by Model
        }
        $done = count($live) - $skipped;
        flash('success', __('bulk_updated', ['n' => num($done)]) . ($skipped ? ' ' . __('bulk_rx_skipped', ['n' => num($skipped)]) : ''));
        back();
    }

    /* ================= CSV import ================= */

    public function importForm(): void
    {
        $this->view('admin/products/import', ['title' => __('import_products'), 'result' => null, 'options' => []], 'admin');
    }

    public function import(): void
    {
        @set_time_limit(600); // big catalogues (thousands of rows, photos) take a while
        $options = [
            'dry_run'       => Helpers::str('dry_run') === '1',
            'create_brands' => Helpers::str('create_brands') === '1',
            'create_categories' => Helpers::str('create_categories') === '1' && can('categories.create'),
            'can_approve'   => can('products.approve'),
            'can_create'    => can('products.create'),
            'can_edit'      => can('products.edit'),
        ];
        $options['replace_images'] = Helpers::str('replace_images') === '1';
        if ($package = Upload::files('package')[0] ?? null) {
            $this->importPackage($package, $options);
            return;
        }
        $files = Upload::files('file');
        $error = null;
        if (!$files) {
            $error = __('import_choose_file');
        } else {
            $error = ProductCsv::validateUpload($files[0]);
        }
        // optional ZIP with the photos named in the "images" column
        $zip = Upload::files('images_zip')[0] ?? null;
        if (!$error && $zip) {
            $zipName = mb_substr(basename((string) $zip['name']), 0, 80);
            if (($zip['error'] ?? 1) !== UPLOAD_ERR_OK || !is_uploaded_file((string) $zip['tmp_name'])) {
                $error = __('imgimp_zip_upload_failed', ['name' => $zipName, 'mb' => num((int) ini_get('upload_max_filesize'))]);
            } elseif (strtolower(pathinfo($zipName, PATHINFO_EXTENSION)) !== 'zip') {
                $error = __('imgimp_bad_zip');
            } else {
                [$index, $zipError] = ProductImageImport::zipIndex((string) $zip['tmp_name']);
                $error = $zipError;
                $options['zip_index'] = $index;
                $options['zip_path'] = (string) $zip['tmp_name'];
                $options['zip_count'] = count($index);
            }
        }
        if ($error) {
            $this->view('admin/products/import', ['title' => __('import_products'), 'result' => ['fatal' => $error], 'options' => $options], 'admin');
            return;
        }
        $result = (new ProductCsv())->import($files[0]['tmp_name'], $options);
        if (empty($result['fatal']) && !$result['errors'] && !$options['dry_run']) {
            Audit::log('products.import', 'products', null, null, [
                'file' => mb_substr($files[0]['name'], 0, 100), 'created' => $result['created'], 'updated' => $result['updated'],
            ]);
        }
        $this->view('admin/products/import', ['title' => __('import_products'), 'result' => $result, 'options' => $options], 'admin');
    }

    /** A ZIP made by "Export for live site" on another copy of the shop: products.csv + photos in one file. */
    private function importPackage(array $zipFile, array $options): void
    {
        $show = fn(array $result) => $this->view('admin/products/import', ['title' => __('import_products'), 'result' => $result, 'options' => $options + ['package' => true]], 'admin');
        $name = mb_substr(basename((string) $zipFile['name']), 0, 80);
        if (($zipFile['error'] ?? 1) !== UPLOAD_ERR_OK || !is_uploaded_file((string) $zipFile['tmp_name'])) {
            $show(['fatal' => __('imgimp_zip_upload_failed', ['name' => $name, 'mb' => num((int) ini_get('upload_max_filesize'))])]);
            return;
        }
        if (strtolower(pathinfo($name, PATHINFO_EXTENSION)) !== 'zip' || !class_exists('ZipArchive')) {
            $show(['fatal' => class_exists('ZipArchive') ? __('imgimp_bad_zip') : __('imgimp_no_zip_ext')]);
            return;
        }
        $zip = new ZipArchive();
        if ($zip->open((string) $zipFile['tmp_name'], ZipArchive::RDONLY) !== true) {
            $show(['fatal' => __('imgimp_bad_zip')]);
            return;
        }
        $stat = $zip->statName('products.csv');
        $csv = $stat && $stat['size'] <= ProductCsv::MAX_BYTES ? $zip->getFromName('products.csv') : false;
        $zip->close();
        if ($csv === false) {
            $show(['fatal' => $stat ? __('import_file_too_large', ['mb' => ProductCsv::MAX_BYTES / 1048576]) : __('xfer_not_package')]);
            return;
        }
        [$index, $zipError] = ProductImageImport::zipIndex((string) $zipFile['tmp_name']);
        if ($zipError) {
            $show(['fatal' => $zipError]);
            return;
        }
        // the package mirrors the other site: same product = same SKU or web address, its photos replace the old ones
        $options = array_merge($options, [
            'match_slug' => true, 'replace_images' => true, 'create_brands' => true,
            'create_categories' => can('categories.create'),
            'zip_index' => $index, 'zip_path' => (string) $zipFile['tmp_name'], 'zip_count' => count($index),
        ]);
        $tmp = tempnam(sys_get_temp_dir(), 'sbc');
        file_put_contents($tmp, $csv);
        try {
            $result = (new ProductCsv())->import($tmp, $options);
        } finally {
            @unlink($tmp);
        }
        if (empty($result['fatal']) && !$result['errors'] && !$options['dry_run']) {
            Audit::log('products.import_package', 'products', null, null, ['file' => $name, 'created' => $result['created'], 'updated' => $result['updated'], 'photos' => $result['images_added']]);
        }
        $show($result);
    }

    public function template(): void
    {
        Helpers::csvDownload('products-import-template.csv', ProductCsv::COLUMNS, ProductCsv::sampleRows());
    }

    /* ================= helpers: input ================= */

    private function filters(): array
    {
        $s = static fn(string $k) => Helpers::str($k);
        $perPage = (int) $s('per_page');
        return [
            'q'           => mb_substr($s('q'), 0, 100),
            'category_id' => ctype_digit($s('category_id')) ? (int) $s('category_id') : 0,
            'brand_id'    => ctype_digit($s('brand_id')) ? (int) $s('brand_id') : 0,
            'vendor'      => ($s('vendor') === 'inhouse' || ctype_digit($s('vendor'))) ? $s('vendor') : '',
            'status'      => in_array($s('status'), Product::STATUSES, true) ? $s('status') : '',
            'type'        => ProductType::exists($s('type')) ? $s('type') : '',
            'rx'          => in_array($s('rx'), ['0', '1'], true) ? $s('rx') : '',
            'source'      => in_array($s('source'), Product::SOURCE_TYPES, true) ? $s('source') : '',
            'cod'         => in_array($s('cod'), ['0', '1'], true) ? $s('cod') : '',
            'stock'       => in_array($s('stock'), ['low', 'out'], true) ? $s('stock') : '',
            'photo'       => in_array($s('photo'), ['none', 'has'], true) ? $s('photo') : '',
            'sort'        => isset(Product::SORTS[$s('sort')]) ? $s('sort') : 'newest',
            'per_page'    => in_array($perPage, self::PER_PAGE, true) ? $perPage : 20,
            'trash'       => $s('view') === 'trash' ? 1 : 0,
        ];
    }

    private function findProduct(int $id): array
    {
        $p = Product::findLive($id);
        if (!$p) {
            $this->notFound();
        }
        return $p;
    }

    private function input(): array
    {
        $in = $this->postData();
        foreach (['requires_prescription', 'cod_available', 'is_featured', 'track_stock', 'source_public'] as $cb) {
            $in[$cb] = isset($in[$cb]) && $in[$cb] === '1' ? '1' : '0';
        }
        $in = ProductType::readPost($in);
        $in['source_type'] = in_array($in['source_type'] ?? '', Product::SOURCE_TYPES, true) ? $in['source_type'] : 'own';
        $in['slug'] = mb_strtolower($in['slug'] ?? '');
        $in['sku'] = $in['sku'] ?? '';
        $groups = $this->postedOptionGroups();
        $in['variant_options'] = $groups ? json_encode($groups, JSON_UNESCAPED_UNICODE) : '';
        // existing images: images[ID][alt|sort|delete]
        $in['_images'] = [];
        foreach ((array) ($_POST['images'] ?? []) as $imgId => $img) {
            if (ctype_digit((string) $imgId) && is_array($img)) {
                $in['_images'][(int) $imgId] = [
                    'alt'    => is_scalar($img['alt'] ?? null) ? trim((string) $img['alt']) : '',
                    'sort'   => is_scalar($img['sort'] ?? null) ? trim((string) $img['sort']) : '0',
                    'delete' => ($img['delete'] ?? '') === '1',
                ];
            }
        }
        // gallery order from the drag-and-drop editor: "e12,n0,e15,n1" (e = saved image id, n = new upload index)
        $in['_order'] = [];
        foreach (explode(',', is_string($_POST['image_order'] ?? null) ? $_POST['image_order'] : '') as $tok) {
            if (preg_match('/^[en]\d{1,9}$/', $tok = trim($tok)) && !in_array($tok, $in['_order'], true)) {
                $in['_order'][] = $tok;
            }
        }
        return $in;
    }

    /** Option groups (Size, Color, ...) from the form's hidden JSON field. */
    private function postedOptionGroups(): array
    {
        $raw = $_POST['variant_options'] ?? '';
        return is_string($raw) && strlen($raw) <= 20000 ? Product::optionGroups($raw) : [];
    }

    /** variants[i][field] rows; completely blank rows are ignored. */
    private function variantInput(): array
    {
        $fields = ['id', 'name_en', 'name_bn', 'options', 'sku', 'barcode', 'unit_multiplier', 'price', 'sale_price', 'purchase_price', 'is_default', 'is_active'];
        $groups = $this->postedOptionGroups();
        $rows = [];
        // default variant radio: variants_default = the POST key of the chosen row
        $default = Helpers::str('variants_default');
        foreach ((array) ($_POST['variants'] ?? []) as $key => $r) {
            if (!is_array($r) || count($rows) > Product::MAX_VARIANTS) {
                continue;
            }
            $row = [];
            foreach ($fields as $f) {
                $row[$f] = is_scalar($r[$f] ?? null) ? trim((string) $r[$f]) : '';
            }
            $row['is_default'] = ($default !== '' && (string) $key === $default) ? '1' : '';
            $row['is_active'] = $row['is_active'] === '1' ? '1' : '';
            // with option groups every variant is one combination of values; its name follows the values when left blank
            $row['_opt_bad'] = '';
            if ($groups) {
                $opts = Product::variantOptions($row['options'], $groups);
                $row['options'] = $opts ? json_encode($opts, JSON_UNESCAPED_UNICODE) : '';
                if ($opts) {
                    $row['name_en'] = $row['name_en'] !== '' ? $row['name_en'] : Product::optionName($opts, $groups, false);
                    $bn = Product::optionName($opts, $groups, true);
                    $row['name_bn'] = $row['name_bn'] !== '' ? $row['name_bn'] : ($bn !== $row['name_en'] ? $bn : '');
                } elseif ($row['options'] === '' && implode('', array_intersect_key($row, array_flip(['name_en', 'sku', 'price']))) !== '') {
                    $row['_opt_bad'] = '1';
                }
            } else {
                $row['options'] = '';
            }
            if (implode('', array_intersect_key($row, array_flip(['name_en', 'name_bn', 'sku', 'barcode', 'price', 'sale_price', 'purchase_price']))) === '') {
                continue;
            }
            // no price of its own: the variant sells at the main product price (and its sale price)
            if ($row['price'] === '' && $row['sale_price'] === '') {
                $row['price'] = trim((string) ($_POST['price'] ?? ''));
                $row['sale_price'] = trim((string) ($_POST['sale_price'] ?? ''));
            }
            $rows[] = $row; // re-indexed 0..n-1; the form re-renders with these indexes
        }
        return $rows;
    }

    /* ================= helpers: validation ================= */

    /** @return array{0: array, 1: array} [errors, validated new image uploads] */
    private function validateProduct(array $in, array $variants, ?array $product): array
    {
        $statuses = $this->allowedStatuses($product);
        $errors = $this->validate($in, [
            'name_en'             => 'required|max:255',
            'name_bn'             => 'max:255',
            'product_type'        => 'required|in:' . implode(',', array_keys(ProductType::options($product['product_type'] ?? null))),
            'category_id'         => 'required|integer',
            'brand_id'            => 'integer',
            'vendor_id'           => 'integer',
            'sku'                 => 'max:100',
            'barcode'             => 'max:100',
            'unit'                => 'required|max:30',
            'short_description'   => 'max:500',
            'description'         => 'max:60000',
            'sourcing_info'       => 'max:5000',
            'source_name'         => 'max:150',
            'source_ref'          => 'max:100',
            'source_notes'        => 'max:500',
            'price'               => 'required|decimal|gte:0.01',
            'sale_price'          => 'decimal',
            'purchase_price'      => 'decimal',
            'vat_percent'         => 'decimal|lte:100',
            'min_order_qty'       => 'required|integer|gte:1|lte:100000',
            'max_order_qty'       => 'integer|gte:1|lte:100000',
            'low_stock_threshold' => 'integer|gte:0|lte:1000000',
            'weight_grams'        => 'integer|gte:0|lte:1000000',
            'status'              => 'required|in:' . implode(',', Product::STATUSES),
            'rejection_reason'    => 'max:255',
            'slug'                => 'max:250|slug',
            'meta_title'          => 'max:255',
            'meta_description'    => 'max:500',
            'meta_title_bn'       => 'max:255',
            'meta_description_bn' => 'max:500',
            'meta_keywords'       => 'max:255',
        ]);
        $selfId = (int) ($product['id'] ?? 0);

        // Relations
        if (!isset($errors['category_id']) && !isset(Category::allById()[(int) $in['category_id']])) {
            $errors['category_id'] = __('v_in');
        }
        if (!isset($errors['brand_id']) && ($in['brand_id'] ?? '') !== '' && !Brand::find((int) $in['brand_id'])) {
            $errors['brand_id'] = __('v_in');
        }
        $vendorId = ($in['vendor_id'] ?? '') !== '' ? (int) $in['vendor_id'] : null;
        if (!isset($errors['vendor_id']) && $vendorId !== null && !Vendor::existsActive($vendorId)) {
            $errors['vendor_id'] = __('v_in');
        }

        // Seller type rules: allowed categories, prescription medicine only for types that may sell it
        if ($vendorId !== null && !isset($errors['vendor_id'])) {
            $vt = VendorType::get((int) $this->db->fetchColumn('SELECT vendor_type_id FROM vendors WHERE id = :id', ['id' => $vendorId]));
            if ($vt) {
                if (!isset($errors['category_id']) && !VendorType::allowsCategory($vt, (int) $in['category_id'])) {
                    $errors['category_id'] = __('vt_category_not_allowed', ['type' => VendorType::label($vt)]);
                }
                if (!empty($in['requires_prescription']) && !(int) $vt['can_sell_rx']) {
                    $errors['vendor_id'] = __('vt_rx_not_allowed', ['type' => VendorType::label($vt)]);
                }
            }
        }

        // Business rules
        // fields of the chosen product type (required ones, lengths, dates, numbers)
        if (!isset($errors['product_type'])) {
            $errors += ProductType::validate($in['product_type'], $in);
        }
        if (($in['source_type'] ?? 'own') === 'external' && trim($in['source_name'] ?? '') === '') {
            $errors['source_name'] = __('v_required');
        }
        if (!isset($errors['sale_price']) && !isset($errors['price']) && ($in['sale_price'] ?? '') !== '' && (float) $in['sale_price'] > (float) ($in['price'] ?? 0)) {
            $errors['sale_price'] = __('sale_gt_price');
        }
        if (!isset($errors['max_order_qty']) && ($in['max_order_qty'] ?? '') !== '' && (int) $in['max_order_qty'] < (int) ($in['min_order_qty'] ?? 1)) {
            $errors['max_order_qty'] = __('max_lt_min');
        }
        if (($in['status'] ?? '') === 'rejected' && trim($in['rejection_reason'] ?? '') === '') {
            $errors['rejection_reason'] = __('v_required');
        }
        if (!isset($errors['status']) && !in_array($in['status'], $statuses, true)) {
            $errors['status'] = __('status_needs_approve');
        }
        if (!isset($errors['sku']) && $in['sku'] !== '') {
            if (!preg_match('/^[A-Za-z0-9._\/-]+$/', $in['sku'])) {
                $errors['sku'] = __('v_sku');
            } elseif (Product::skuExists($in['sku'], $vendorId, $selfId)) {
                $errors['sku'] = __('sku_taken');
            }
        }
        if (!isset($errors['barcode']) && ($in['barcode'] ?? '') !== '' && !preg_match('/^[A-Za-z0-9-]+$/', $in['barcode'])) {
            $errors['barcode'] = __('v_barcode');
        }
        if (!isset($errors['slug']) && $in['slug'] !== '' && Product::slugExists($in['slug'], $selfId)) {
            $errors['slug'] = __('slug_taken');
        }

        $errors += $this->validateVariants($variants, $selfId);

        // Images
        $kept = 0;
        if ($product) {
            foreach (Product::images($selfId) as $img) {
                $state = $in['_images'][(int) $img['id']] ?? null;
                if ($state && mb_strlen($state['alt']) > 255) {
                    $errors['images'] = __('v_max', ['n' => 255]);
                }
                if (!($state['delete'] ?? false)) {
                    $kept++;
                }
            }
        }
        $newFiles = [];
        $fileErrors = [];
        foreach (Upload::files('new_images') as $f) {
            if ($err = Upload::validateImage($f) ?? $this->productImageRule($f)) {
                $fileErrors[] = $err;
            } else {
                $newFiles[] = $f;
            }
        }
        if ($kept + count($newFiles) + count($fileErrors) > Product::MAX_IMAGES) {
            $fileErrors[] = __('too_many_images', ['n' => Product::MAX_IMAGES]);
        }
        if ($fileErrors) {
            $errors['new_images'] = implode(' ', $fileErrors);
        }
        if ($errors && $newFiles) {
            $errors['new_images'] = trim(($errors['new_images'] ?? '') . ' ' . __('reselect_files'));
        }
        return [$errors, $errors ? [] : $newFiles];
    }

    private function validateVariants(array $rows, int $productId): array
    {
        $errors = [];
        if (count($rows) > Product::MAX_VARIANTS) {
            $errors['variants'] = __('too_many_variants', ['n' => Product::MAX_VARIANTS]);
            return $errors;
        }
        $existing = $productId ? array_column(Product::variants($productId), null, 'id') : [];
        $keptIds = array_filter(array_map(static fn($r) => (int) $r['id'], $rows));
        $skus = [];
        $combos = [];
        foreach ($rows as $i => $r) {
            if (($r['_opt_bad'] ?? '') === '1') {
                $errors['variants.' . $i . '.options'] = __('vopt_pick_all');
            } elseif (($r['options'] ?? '') !== '') {
                $c = mb_strtolower($r['options']);
                if (isset($combos[$c])) {
                    $errors['variants.' . $i . '.options'] = __('vopt_duplicate');
                }
                $combos[$c] = true;
            }
            $e = $this->validate($r, [
                'name_en'         => 'required|max:150',
                'name_bn'         => 'max:150',
                'sku'             => 'max:100',
                'barcode'         => 'max:100',
                'unit_multiplier' => 'integer|gte:1|lte:100000',
                'price'           => 'required|decimal|gte:0.01',
                'sale_price'      => 'decimal',
                'purchase_price'  => 'decimal',
            ]);
            if (!isset($e['sale_price']) && !isset($e['price']) && $r['sale_price'] !== '' && (float) $r['sale_price'] > (float) $r['price']) {
                $e['sale_price'] = __('sale_gt_price');
            }
            if ($r['sku'] !== '' && !isset($e['sku'])) {
                if (!preg_match('/^[A-Za-z0-9._\/-]+$/', $r['sku'])) {
                    $e['sku'] = __('v_sku');
                } elseif (isset($skus[strtolower($r['sku'])])) {
                    $e['sku'] = __('sku_duplicate_row');
                } else {
                    // a variant that is being removed but kept inactive (has stock/orders) still owns its SKU
                    foreach ($existing as $vid => $v) {
                        if (!in_array((int) $vid, $keptIds, true) && strcasecmp((string) $v['sku'], $r['sku']) === 0) {
                            $e['sku'] = __('sku_taken');
                        }
                    }
                }
                $skus[strtolower($r['sku'])] = true;
            }
            if ($r['barcode'] !== '' && !isset($e['barcode']) && !preg_match('/^[A-Za-z0-9-]+$/', $r['barcode'])) {
                $e['barcode'] = __('v_barcode');
            }
            foreach ($e as $field => $msg) {
                $errors['variants.' . $i . '.' . $field] = $msg;
            }
        }
        if (count(array_filter($errors, static fn($k) => str_starts_with($k, 'variants.'), ARRAY_FILTER_USE_KEY)) > 0) {
            $errors['variants'] = __('variants_have_errors');
        }
        return $errors;
    }

    /** Statuses the current user may choose for this product. */
    private function allowedStatuses(?array $product): array
    {
        if (can('products.approve')) {
            return Product::STATUSES;
        }
        $list = array_values(array_diff(Product::STATUSES, Product::APPROVAL_STATUSES));
        if ($product && !in_array($product['status'], $list, true)) {
            $list[] = $product['status']; // may keep the current (approved/rejected) status
        }
        return $list;
    }

    /* ================= Live preview (unsaved changes) ================= */

    /**
     * POST admin/products/preview: the form's current values → a draft in the session (nothing is saved).
     * Pictures come in the order of the gallery: _pv_images[] = saved path or a small data: image made by the browser.
     * Answers JSON with the addresses of the product page and the product card previews.
     */
    public function preview(): void
    {
        $in = $this->input();
        $id = (int) ($_POST['_pv_id'] ?? 0);
        $base = $id ? (Product::findLive($id) ?: []) : [];
        $num = static fn($v, float $d = 0.0) => is_numeric($v) ? (float) $v : $d;
        $str = static fn(string $k) => trim((string) ($in[$k] ?? ''));
        $mrp = max(0, $num($in['price'] ?? null));
        $sale = ($in['sale_price'] ?? '') !== '' ? max(0, $num($in['sale_price'])) : $mrp;
        $p = array_merge($base, [
            'id' => $id, 'slug' => $base['slug'] ?? 'preview',
            'name_en' => $str('name_en') !== '' ? $str('name_en') : __('lp_product_name'), 'name_bn' => $str('name_bn') ?: null,
            'generic_name' => $str('generic_name') ?: null, 'strength' => $str('strength') ?: null, 'dosage_form' => $str('dosage_form') ?: null,
            'pack_size' => $str('pack_size') ?: null, 'unit' => $str('unit') ?: 'pcs', 'product_type' => $str('product_type') ?: 'general',
            'short_description' => $str('short_description') ?: null, 'description' => ($in['description'] ?? '') !== '' ? Html::clean((string) $in['description']) : null,
            'sourcing_info' => $str('sourcing_info') ?: null,
            'source_type' => $str('source_type') === 'external' ? 'external' : 'own', 'source_name' => $str('source_name') ?: null, 'source_notes' => $str('source_notes') ?: null, 'source_public' => !empty($in['source_public']) ? 1 : 0,
            'indications' => $str('indications') ?: null, 'usage_instructions' => $str('usage_instructions') ?: null, 'side_effects' => $str('side_effects') ?: null,
            'mrp' => $mrp, 'price' => min($sale, $mrp ?: $sale),
            'requires_prescription' => (int) $in['requires_prescription'], 'cod_available' => (int) $in['cod_available'], 'track_stock' => (int) $in['track_stock'], 'is_featured' => (int) $in['is_featured'],
            'stock_qty' => (int) ($base['stock_qty'] ?? ((int) $in['track_stock'] ? 0 : 999)),
            'min_order_qty' => max(1, (int) ($in['min_order_qty'] ?? 1)), 'max_order_qty' => ($in['max_order_qty'] ?? '') !== '' ? (int) $in['max_order_qty'] : null,
            'low_stock_threshold' => (int) ($in['low_stock_threshold'] ?? 10),
            'category_id' => (int) ($in['category_id'] ?? 0) ?: null, 'brand_id' => (int) ($in['brand_id'] ?? 0) ?: null,
            'vendor_id' => ($in['vendor_id'] ?? '') !== '' ? (int) $in['vendor_id'] : null,
            'has_variants' => (int) ($base['has_variants'] ?? 0), 'rating_avg' => (float) ($base['rating_avg'] ?? 0), 'rating_count' => (int) ($base['rating_count'] ?? 0),
            'meta_title' => $str('meta_title') ?: null, 'meta_description' => $str('meta_description') ?: null,
        ]);
        // names of the chosen category / brand / seller
        $c = $p['category_id'] ? $this->db->fetch('SELECT name_en, name_bn, slug FROM categories WHERE id = :id', ['id' => $p['category_id']]) : null;
        $b = $p['brand_id'] ? $this->db->fetch('SELECT name, name_bn, slug FROM brands WHERE id = :id', ['id' => $p['brand_id']]) : null;
        $v = $p['vendor_id'] ? $this->db->fetch('SELECT shop_name, shop_name_bn, slug, logo FROM vendors WHERE id = :id', ['id' => $p['vendor_id']]) : null;
        $p['category_en'] = $c['name_en'] ?? null; $p['category_bn'] = $c['name_bn'] ?? null; $p['category_slug'] = $c['slug'] ?? null;
        $p['brand_name'] = $b['name'] ?? null; $p['brand_name_bn'] = $b['name_bn'] ?? null; $p['brand_slug'] = $b['slug'] ?? null;
        $p['shop_name'] = $v['shop_name'] ?? null; $p['shop_name_bn'] = $v['shop_name_bn'] ?? null; $p['vendor_slug'] = $v['slug'] ?? null; $p['vendor_logo'] = $v['logo'] ?? null;
        // pictures in gallery order (main first)
        $images = [];
        foreach (array_slice((array) ($_POST['_pv_images'] ?? []), 0, Product::MAX_IMAGES) as $i => $src) {
            $src = is_string($src) ? $src : '';
            $ok = LivePreview::dataImage($src) ?? (preg_match('#^uploads/[A-Za-z0-9/_.-]+\.(jpe?g|png|webp|gif|svg)$#', $src) && !str_contains($src, '..') && is_file(ROOT_PATH . '/public/' . $src) ? $src : null);
            if ($ok) {
                $images[] = ['id' => $i + 1, 'path' => $ok, 'alt' => '', 'is_primary' => $i === 0 ? 1 : 0];
            }
        }
        // variants as they are in the form (new rows too); saved ones keep their stock
        $saved = $id ? array_column(Product::variants($id), null, 'id') : [];
        $pvVariants = [];
        foreach ($this->variantInput() as $i => $r) {
            if ($r['is_active'] !== '1' || ($r['name_en'] === '' && $r['name_bn'] === '')) {
                continue;
            }
            $old = $saved[(int) $r['id']] ?? null;
            $vMrp = max(0, $num($r['price']));
            $vSale = $r['sale_price'] !== '' ? max(0, $num($r['sale_price'])) : $vMrp;
            $pvVariants[] = [
                'id'         => $old ? (int) $old['id'] : 900000000 + $i, // stand-in id for a row not saved yet
                'product_id' => $id,
                'name_en'    => $r['name_en'] !== '' ? $r['name_en'] : $r['name_bn'],
                'name_bn'    => $r['name_bn'] !== '' ? $r['name_bn'] : null,
                'options'    => $r['options'] !== '' ? $r['options'] : null,
                'sku'        => $r['sku'],
                'unit_multiplier' => max(1, (int) $r['unit_multiplier']),
                'mrp'        => $vMrp,
                'price'      => min($vSale, $vMrp ?: $vSale),
                'stock_qty'  => $old ? (int) $old['stock_qty'] : ((int) $in['track_stock'] ? 0 : 999),
                'is_default' => $r['is_default'] === '1' ? 1 : 0,
                'is_active'  => 1,
            ];
        }
        usort($pvVariants, static fn($a, $b) => [$b['is_default'], $a['price']] <=> [$a['is_default'], $b['price']]);
        $p['has_variants'] = $pvVariants ? 1 : 0;
        $p['variant_options'] = $in['variant_options'] !== '' ? $in['variant_options'] : null;
        $token = LivePreview::put('product', ['p' => $p, 'images' => $images, 'variants' => $pvVariants]);
        $this->json([
            'ok'   => true,
            'page' => url('admin/products/preview/' . $token),
            'card' => url('admin/products/preview/' . $token) . '?mode=card',
        ]);
    }

    /** GET admin/products/preview/{token}: the product page (or ?mode=card the product card) with the unsaved values. */
    public function previewShow(string $token): void
    {
        $d = LivePreview::get('product', $token);
        if (!$d) {
            $this->view('admin/page_builder/preview', ['title' => __('lp_title'), 'html' => '', 'page' => 'product'], 'preview');
            return;
        }
        $p = $d['p'];
        $images = $d['images'];
        $pricing = Storefront::priceFor($p, [], null, $p);
        if (Helpers::str('mode') === 'card') {
            $card = $p + ['image' => $images[0]['path'] ?? null, 'eff_price' => $pricing['price'] ?? $p['price'], 'eff_mrp' => $pricing['mrp'] ?? $p['mrp'],
                          'is_flash' => 0, 'offer_label' => null, 'bogo_label' => null, 'variant_en' => null, 'variant_bn' => null];
            $html = '<div class="lp-cards">' . View::partial('shop/_card', ['p' => $card, 'wished' => false]) . '</div>';
            $this->view('admin/page_builder/preview', ['title' => __('lp_title'), 'html' => $html, 'page' => 'products'], 'preview');
            return;
        }
        $id = (int) $p['id'];
        $variants = $d['variants'] ?? ($id && (int) $p['has_variants'] ? Storefront::activeVariants($id) : []);
        foreach ($variants as &$va) {
            $va['pricing'] = Storefront::priceFor($va, [], (int) $va['id'], $p);
        }
        unset($va);
        $selected = $variants[0] ?? null;
        $this->view('shop/product', [
            'title'        => __('lp_title') . ' · ' . Storefront::name($p),
            'p'            => $p,
            'images'       => $images,
            'variants'     => $variants,
            'selected'     => $selected,
            'pricing'      => $selected ? $selected['pricing'] : $pricing,
            'crumbs'       => [],
            'reviews'      => $id ? Review::approved($id, Review::PER_PAGE, 0) : [],
            'reviewTotal'  => $id ? Review::countApproved($id) : 0,
            'reviewPage'   => 1,
            'reviewPages'  => 1,
            'breakdown'    => Review::breakdown($id),
            'myReview'     => null,
            'errors'       => [],
            'alternatives' => [],
            'related'      => $p['category_id'] ? Storefront::cards(['category_ids' => [(int) $p['category_id']], 'exclude_ids' => [$id]], 'popular', 6) : [],
            'wished'       => [],
            'livePreview'  => true,
        ], 'main');
    }

    /* ================= helpers: mapping ================= */

    private function toRow(array $in, int $selfId): array
    {
        $nul = static fn(string $k) => (($in[$k] ?? '') !== '') ? $in[$k] : null;
        $mrp = $in['price'];
        return [
            'vendor_id'             => ($in['vendor_id'] ?? '') !== '' ? (int) $in['vendor_id'] : null,
            'category_id'           => (int) $in['category_id'],
            'brand_id'              => ($in['brand_id'] ?? '') !== '' ? (int) $in['brand_id'] : null,
            'product_type'          => $in['product_type'],
            'name_en'               => $in['name_en'],
            'name_bn'               => $nul('name_bn'),
            'slug'                  => $in['slug'] !== '' ? $in['slug'] : Product::uniqueSlug(Product::slugBase($in['name_en'], $in['strength'] ?? null), $selfId),
            'sku'                   => $nul('sku'),
            'barcode'               => $nul('barcode'),
            'unit'                  => $in['unit'],
            'short_description'     => $nul('short_description'),
            'description'           => $nul('description'),
            'sourcing_info'         => trim((string) ($in['sourcing_info'] ?? '')) !== '' ? trim((string) $in['sourcing_info']) : null,
            'mrp'                   => $mrp,
            'price'                 => ($in['sale_price'] ?? '') !== '' ? $in['sale_price'] : $mrp,
            'cost_price'            => $nul('purchase_price'),
            'vat_percent'           => ($in['vat_percent'] ?? '') !== '' ? $in['vat_percent'] : '0',
            'cod_available'         => (int) $in['cod_available'],
            'track_stock'           => (int) $in['track_stock'],
            'is_featured'           => (int) $in['is_featured'],
            'min_order_qty'         => (int) $in['min_order_qty'],
            'max_order_qty'         => ($in['max_order_qty'] ?? '') !== '' ? (int) $in['max_order_qty'] : null,
            'low_stock_threshold'   => (int) ($in['low_stock_threshold'] ?? 10),
            'weight_grams'          => (int) ($in['weight_grams'] ?? 0),
            'status'                => $in['status'],
            'rejection_reason'      => $in['status'] === 'rejected' ? $nul('rejection_reason') : null,
            'meta_title'            => $nul('meta_title'),
            'meta_description'      => $nul('meta_description'),
            'meta_title_bn'         => $nul('meta_title_bn'),
            'meta_description_bn'   => $nul('meta_description_bn'),
            'meta_keywords'         => $nul('meta_keywords'),
            'source_type'           => $in['source_type'],
            'variant_options'       => ($in['variant_options'] ?? '') !== '' ? $in['variant_options'] : null,
            'source_name'           => $in['source_type'] === 'external' ? $nul('source_name') : null,
            'source_ref'            => $in['source_type'] === 'external' ? $nul('source_ref') : null,
            'source_notes'          => $in['source_type'] === 'external' ? $nul('source_notes') : null,
            'source_public'         => (int) ($in['source_public'] ?? 0),
        ] + ProductType::columnValues($in['product_type'], $in); // generic name, strength, Rx ... of the chosen type
    }

    private function productToInput(array $p): array
    {
        $in = $p;
        $in['price'] = $p['mrp'];
        $in['sale_price'] = ((float) $p['price'] < (float) $p['mrp']) ? $p['price'] : '';
        $in['purchase_price'] = $p['cost_price'];
        foreach ($in as $k => $v) {
            $in[$k] = $v === null ? '' : (string) $v;
        }
        return $in + ProductType::toInput((int) $p['id']);
    }

    private function variantsToInput(array $variants): array
    {
        return array_map(static fn($v) => [
            'id'              => (string) $v['id'],
            'name_en'         => $v['name_en'],
            'name_bn'         => (string) $v['name_bn'],
            'options'         => (string) ($v['options'] ?? ''),
            'sku'             => (string) $v['sku'],
            'barcode'         => (string) $v['barcode'],
            'unit_multiplier' => (string) $v['unit_multiplier'],
            'price'           => (string) $v['mrp'],
            'sale_price'      => (float) $v['price'] < (float) $v['mrp'] ? (string) $v['price'] : '',
            'purchase_price'  => (string) $v['cost_price'],
            'is_default'      => (int) $v['is_default'] ? '1' : '',
            'is_active'       => (int) $v['is_active'] ? '1' : '',
            'stock_qty'       => (int) $v['stock_qty'],
        ], $variants);
    }

    private function variantsToModel(array $rows): array
    {
        return array_map(static fn($r) => [
            'id'              => $r['id'],
            'name_en'         => $r['name_en'],
            'name_bn'         => $r['name_bn'],
            'options'         => $r['options'] ?? '',
            'sku'             => $r['sku'],
            'barcode'         => $r['barcode'],
            'unit_multiplier' => $r['unit_multiplier'],
            'mrp'             => $r['price'],
            'price'           => $r['sale_price'],
            'cost_price'      => $r['purchase_price'],
            'is_default'      => $r['is_default'],
            'is_active'       => $r['is_active'],
        ], $rows);
    }

    /* ================= helpers: images ================= */

    /** Product-specific photo rules on top of Upload::validateImage(): JPG/PNG/WEBP, max 3000 px per side. */
    private function productImageRule(array $f): ?string
    {
        $name = mb_substr(basename((string) ($f['name'] ?? '')), 0, 80);
        $info = @getimagesize((string) $f['tmp_name']);
        if ($info === false || !in_array($info['mime'] ?? '', Product::IMAGE_TYPES, true)) {
            return __('product_img_bad_type', ['name' => $name]);
        }
        if ($info[0] > Product::IMAGE_MAX_PX || $info[1] > Product::IMAGE_MAX_PX) {
            return __('upload_too_big_dim', ['name' => $name, 'px' => Product::IMAGE_MAX_PX]);
        }
        return null;
    }

    /** Move validated uploads into place. On failure, already-moved files are removed. */
    private function storeFiles(array $files): array
    {
        $paths = [];
        try {
            foreach ($files as $f) {
                $path = Upload::storeImage($f, 'products');
                $paths[] = $path;
                Watermark::applyToStored($path); // SasthoBazar watermark (Settings → Watermark); original kept privately
            }
        } catch (Throwable $e) {
            $this->discardFiles($paths);
            throw $e;
        }
        return $paths;
    }

    private function discardFiles(array $paths): void
    {
        foreach ($paths as $p) {
            Upload::delete($p);
            Watermark::forget($p);
        }
    }

    /**
     * Apply image edits (alt, order, delete), insert new images, set the primary one.
     * primary_image = "e<ID>" (existing) or "n<index>" (new upload).
     * @return string[] paths of deleted images (unlink after commit)
     */
    private function saveImages(int $pid, array $in, array $newPaths, array $existing): array
    {
        $removed = [];
        $maxSort = 0;
        foreach ($existing as $img) {
            $state = $in['_images'][(int) $img['id']] ?? null;
            if ($state && $state['delete']) {
                $this->db->delete('product_images', 'id = :id AND product_id = :p', ['id' => (int) $img['id'], 'p' => $pid]);
                $removed[] = $img['path'];
                continue;
            }
            if ($state) {
                $sort = ctype_digit($state['sort']) ? (int) $state['sort'] : (int) $img['sort_order'];
                $this->db->update('product_images', ['alt' => $state['alt'] !== '' ? $state['alt'] : null, 'sort_order' => $sort], 'id = :id', ['id' => (int) $img['id']]);
                $maxSort = max($maxSort, $sort);
            } else {
                $maxSort = max($maxSort, (int) $img['sort_order']);
            }
        }

        $primary = Helpers::str('primary_image');
        $primaryId = null;
        if (preg_match('/^e(\d+)$/', $primary, $m)) {
            $primaryId = (int) $m[1];
        }
        $idOf = []; // order token => image id
        foreach ($existing as $img) {
            $idOf['e' . (int) $img['id']] = (int) $img['id'];
        }
        foreach ($newPaths as $i => $path) {
            $id = $this->db->insert('product_images', [
                'product_id' => $pid,
                'path'       => $path,
                'alt'        => mb_substr($in['name_en'], 0, 255),
                'sort_order' => $maxSort + $i + 1,
                'is_primary' => 0,
            ]);
            $idOf['n' . $i] = $id;
            if ($primary === 'n' . $i) {
                $primaryId = $id;
            }
        }
        // drag-and-drop order: listed images get 1, 2, 3…; anything not listed keeps its place after them
        if (!empty($in['_order'])) {
            $removedIds = array_map('intval', array_keys(array_filter($in['_images'] ?? [], static fn($s) => $s['delete'])));
            $pos = 0;
            foreach ($in['_order'] as $tok) {
                if (isset($idOf[$tok]) && !in_array($idOf[$tok], $removedIds, true)) {
                    $this->db->update('product_images', ['sort_order' => ++$pos], 'id = :id AND product_id = :p', ['id' => $idOf[$tok], 'p' => $pid]);
                    unset($idOf[$tok]);
                }
            }
            foreach ($idOf as $tok => $id) {
                if (!in_array($id, $removedIds, true)) {
                    $this->db->update('product_images', ['sort_order' => ++$pos], 'id = :id AND product_id = :p', ['id' => $id, 'p' => $pid]);
                }
            }
        }
        Product::normalizePrimaryImage($pid, $primaryId);
        if ($removed || $newPaths) {
            Audit::log('products.images', 'products', $pid, $removed ? ['removed' => $removed] : null, $newPaths ? ['added' => $newPaths] : null);
        }
        return $removed;
    }

    /* ================= render ================= */

    private function renderForm(?array $product, array $input, array $variants, array $errors): void
    {
        $this->view('admin/products/form', [
            'title'      => $product ? __('edit_product') : __('add_product'),
            'product'    => $product,
            'input'      => $input,
            'variants'   => $variants,
            'errors'     => $errors,
            'images'     => $product ? Product::images((int) $product['id']) : [],
            'categories' => Category::tree(),
            'brands'     => Brand::options(),
            'vendors'    => Vendor::options(),
            'statuses'   => $this->allowedStatuses($product),
        ], 'admin');
    }
}
