<?php
declare(strict_types=1);

/**
 * Categories: multi-level tree CRUD + CSV export.
 *
 * Rules:
 *  - a category cannot be moved under itself or one of its own sub-categories
 *  - a category that still has sub-categories or products cannot be deleted (move them first)
 *  - slug is generated from the English name when left empty; a typed slug must be unique
 */
class AdminCategoryController extends Controller
{
    public function index(): void
    {
        $q = mb_substr(Helpers::str('q'), 0, 100);
        $status = Helpers::str('status');
        $rows = Category::tree();

        if ($q !== '' || in_array($status, ['active', 'inactive'], true)) {
            $needle = mb_strtolower($q);
            $rows = array_values(array_filter($rows, static function ($c) use ($needle, $status) {
                if ($status === 'active' && !(int) $c['is_active']) return false;
                if ($status === 'inactive' && (int) $c['is_active']) return false;
                if ($needle === '') return true;
                return str_contains(mb_strtolower($c['name_en'] . ' ' . $c['name_bn'] . ' ' . $c['slug']), $needle);
            }));
        }

        $this->view('admin/categories/index', [
            'title'      => __('categories'),
            'categories' => $rows,
            'filtered'   => $q !== '' || $status !== '',
            'filters'    => ['q' => $q, 'status' => $status],
        ], 'admin');
    }

    public function export(): void
    {
        $rows = Category::tree();
        $slugs = array_column($rows, 'slug', 'id'); // parent_slug: how the import finds the parent on any copy of the shop
        Audit::log('categories.export', 'categories', null, null, ['rows' => count($rows)]);
        Helpers::csvDownload('categories-' . date('Ymd-His') . '.csv',
            ['id', 'parent_id', 'path', 'name_en', 'name_bn', 'slug', 'parent_slug', 'icon', 'description', 'requires_prescription', 'commission_rate',
             'sort_order', 'is_featured', 'is_active', 'products', 'meta_title', 'meta_title_bn', 'meta_description', 'meta_description_bn'],
            array_map(static fn($c) => [
                $c['id'], $c['parent_id'], $c['path'], $c['name_en'], $c['name_bn'], $c['slug'], $c['parent_id'] !== null ? ($slugs[$c['parent_id']] ?? '') : '', $c['icon'], $c['description'],
                $c['requires_prescription'], $c['commission_rate'], $c['sort_order'], $c['is_featured'], $c['is_active'],
                $c['products_count'], $c['meta_title'], $c['meta_title_bn'], $c['meta_description'], $c['meta_description_bn'],
            ], $rows)
        );
    }

    public function create(): void
    {
        $parent = ctype_digit(Helpers::str('parent')) ? Helpers::str('parent') : '';
        $this->renderForm(null, ['parent_id' => $parent, 'is_active' => '1', 'sort_order' => '0'], []);
    }

    public function store(): void
    {
        $in = $this->input();
        [$errors, $image] = $this->validateCategory($in, null);
        if ($errors) {
            $this->renderForm(null, $in, $errors);
            return;
        }
        $data = $this->toRow($in, 0);
        if ($image) {
            $data['image'] = Upload::storeImage($image, 'categories');
        }
        $id = Category::create($data);
        flash('success', __('category_saved'));
        redirect(($in['_after'] ?? '') === 'new' ? 'admin/categories/create?parent=' . ($data['parent_id'] ?? '') : 'admin/categories');
    }

    public function edit(string $id): void
    {
        $cat = $this->findCategory((int) $id);
        $this->renderForm($cat, $cat, []);
    }

    public function update(string $id): void
    {
        $cat = $this->findCategory((int) $id);
        $in = $this->input();
        [$errors, $image] = $this->validateCategory($in, $cat);
        if ($errors) {
            $this->renderForm($cat, array_merge($cat, $in), $errors);
            return;
        }
        $data = $this->toRow($in, (int) $cat['id']);
        $oldImage = $cat['image'];
        if ($image) {
            $data['image'] = Upload::storeImage($image, 'categories');
        } elseif (!empty($in['remove_image'])) {
            $data['image'] = null;
        }
        Category::updateById((int) $cat['id'], $data);
        if (array_key_exists('image', $data) && $oldImage && $oldImage !== $data['image']) {
            Upload::delete($oldImage);
        }
        flash('success', __('category_saved'));
        redirect('admin/categories');
    }

    /** Delete screen: shows what is inside the category and asks what to do with it. */
    public function confirmDelete(string $id): void
    {
        $cat = $this->findCategory((int) $id);
        $subtree = array_values(array_diff(Category::descendantIds((int) $cat['id']), [(int) $cat['id']])); // everything below it
        $ids = array_merge([(int) $cat['id']], $subtree);
        $in = implode(',', array_map('intval', $ids));
        $this->view('admin/categories/delete', [
            'title'    => __('cat_delete_title', ['name' => Category::label($cat)]),
            'cat'      => $cat,
            'subCount' => count($subtree),
            'children' => (int) $this->db->fetchColumn('SELECT COUNT(*) FROM categories WHERE parent_id = :p', ['p' => (int) $cat['id']]),
            'products' => (int) $this->db->fetchColumn("SELECT COUNT(*) FROM products WHERE deleted_at IS NULL AND category_id IN ({$in})"),
            'ordered'  => (int) $this->db->fetchColumn("SELECT COUNT(DISTINCT p.id) FROM products p JOIN order_items oi ON oi.product_id = p.id WHERE p.deleted_at IS NULL AND p.category_id IN ({$in})"),
            'targets'  => array_filter(Category::allById(true), static fn($c) => !in_array((int) $c['id'], $ids, true)),
            'parent'   => $cat['parent_id'] !== null ? (Category::allById()[(int) $cat['parent_id']] ?? null) : null,
        ], 'admin');
    }

    /**
     * Delete a category. Its subcategories are moved (to the parent or another category) or deleted with it;
     * its products (also those in deleted subcategories) are moved to another category or deleted
     * (products that were ever ordered are archived so order history stays complete).
     */
    public function destroy(string $id): void
    {
        $cat = $this->findCategory((int) $id);
        $back = 'admin/categories/' . (int) $cat['id'] . '/delete';
        $childAction = Helpers::str('children_action') === 'delete' ? 'delete' : 'move';
        $productAction = Helpers::str('products_action') === 'delete' ? 'delete' : 'move';
        $subtree = array_values(array_diff(Category::descendantIds((int) $cat['id']), [(int) $cat['id']])); // everything below it
        $directChildren = array_map('intval', array_column($this->db->fetchAll('SELECT id FROM categories WHERE parent_id = :p', ['p' => (int) $cat['id']]), 'id'));
        // categories that disappear: this one, plus all below it when subcategories are deleted too
        $removing = $childAction === 'delete' ? array_merge([(int) $cat['id']], $subtree) : [(int) $cat['id']];
        $all = Category::allById(true);

        $childTarget = null;
        if ($directChildren && $childAction === 'move') {
            $t = Helpers::str('children_target'); // '' = top level
            if ($t !== '') {
                $childTarget = (int) $t;
                if (!isset($all[$childTarget]) || in_array($childTarget, array_merge([(int) $cat['id']], $subtree), true)) {
                    flash('error', __('cat_bad_target'));
                    redirect($back);
                }
            }
        }
        $productIds = array_map('intval', array_column($this->db->fetchAll(
            'SELECT id FROM products WHERE deleted_at IS NULL AND category_id IN (' . implode(',', array_map('intval', $removing)) . ')'
        ), 'id'));
        $productTarget = null;
        if ($productIds) {
            if ($productAction === 'delete') {
                if (!can('products.delete')) {
                    flash('error', __('cat_need_product_delete'));
                    redirect($back);
                }
            } else {
                $productTarget = (int) Helpers::str('products_target');
                if (!isset($all[$productTarget]) || in_array($productTarget, $removing, true)) {
                    flash('error', __('cat_pick_product_target'));
                    redirect($back);
                }
            }
        }
        @set_time_limit(600);

        $images = [];
        $archived = $deleted = 0;
        $this->db->transaction(function (Database $db) use ($cat, $childAction, $directChildren, $childTarget, $removing, $productIds, $productAction, $productTarget, $all, &$images, &$archived, &$deleted): void {
            if ($productIds) {
                if ($productAction === 'move') {
                    foreach (array_chunk($productIds, 500) as $chunk) {
                        $db->query('UPDATE products SET category_id = ' . (int) $productTarget . ' WHERE id IN (' . implode(',', $chunk) . ')');
                    }
                } else {
                    foreach ($productIds as $pid) {
                        Product::remove($pid) === 'archived' ? $archived++ : $deleted++;
                    }
                }
            }
            if ($directChildren && $childAction === 'move') {
                $db->query('UPDATE categories SET parent_id = ' . ($childTarget === null ? 'NULL' : (int) $childTarget) . ' WHERE parent_id = ' . (int) $cat['id']);
            }
            // deepest first so parents are removed after their children
            foreach (array_reverse($removing) as $cid) {
                if (!empty($all[$cid]['image'])) {
                    $images[] = $all[$cid]['image'];
                }
                Category::deleteById($cid);
            }
        });
        Category::clearCache();
        foreach ($images as $img) {
            Upload::delete($img);
        }
        Audit::log('categories.delete_tree', 'categories', (int) $cat['id'], ['name' => $cat['name_en']], [
            'categories_removed' => count($removing), 'subcategories' => $childAction, 'products' => count($productIds),
            'products_action' => $productAction, 'moved_to' => $productTarget, 'archived' => $archived, 'deleted' => $deleted,
        ]);
        flash('success', __('cat_deleted_full', ['name' => $cat['name_en'], 'c' => num(count($removing)), 'p' => num(count($productIds))]));
        redirect('admin/categories');
    }

    /* ---------------- helpers ---------------- */

    private function findCategory(int $id): array
    {
        $cat = Category::find($id);
        if (!$cat) {
            $this->notFound();
        }
        return $cat;
    }

    private function input(): array
    {
        $in = $this->postData();
        foreach (['requires_prescription', 'is_featured', 'is_active', 'remove_image'] as $cb) {
            $in[$cb] = isset($in[$cb]) && $in[$cb] === '1' ? '1' : '0';
        }
        $in['slug'] = isset($in['slug']) ? mb_strtolower($in['slug']) : '';
        return $in;
    }

    /** @return array{0: array, 1: ?array} [errors, validated upload or null] */
    private function validateCategory(array $in, ?array $cat): array
    {
        $errors = $this->validate($in, [
            'name_en'          => 'required|max:150',
            'name_bn'          => 'max:150',
            'slug'             => 'max:180|slug',
            'parent_id'        => 'integer',
            'icon'             => 'max:100',
            'description'      => 'max:5000',
            'commission_rate'  => 'decimal|gte:0|lte:100',
            'sort_order'       => 'integer|gte:-100000|lte:100000',
            'meta_title'       => 'max:255',
            'meta_description' => 'max:500',
            'meta_title_bn' => 'max:255',
            'meta_description_bn' => 'max:500',
        ]);
        $selfId = (int) ($cat['id'] ?? 0);

        if (!isset($errors['icon']) && ($in['icon'] ?? '') !== '' && !preg_match('/^bi-[a-z0-9-]+$/', $in['icon'])) {
            $errors['icon'] = __('v_icon');
        }
        if (!isset($errors['slug']) && ($in['slug'] ?? '') !== '' && Category::slugExists($in['slug'], $selfId)) {
            $errors['slug'] = __('slug_taken');
        }
        if (!isset($errors['name_en'])) {
            $dupe = $this->db->fetchColumn(
                'SELECT 1 FROM categories WHERE name_en = :n AND parent_id <=> :p AND id <> :id',
                ['n' => $in['name_en'], 'p' => ($in['parent_id'] ?? '') !== '' ? (int) $in['parent_id'] : null, 'id' => $selfId]
            );
            if ($dupe) {
                $errors['name_en'] = __('category_name_taken');
            }
        }
        if (!isset($errors['parent_id']) && ($in['parent_id'] ?? '') !== '') {
            $parentId = (int) $in['parent_id'];
            if (!isset(Category::allById()[$parentId])) {
                $errors['parent_id'] = __('v_in');
            } elseif ($selfId && in_array($parentId, Category::descendantIds($selfId), true)) {
                $errors['parent_id'] = __('category_parent_loop');
            }
        }

        $image = null;
        $files = Upload::files('image');
        if ($files) {
            if ($err = Upload::validateImage($files[0], 2 * 1024 * 1024)) {
                $errors['image'] = $err;
            } else {
                $image = $files[0];
            }
        }
        if ($errors && $image) {
            $errors['image'] ??= __('reselect_files');
        }
        return [$errors, $errors ? null : $image];
    }

    private function toRow(array $in, int $selfId): array
    {
        return [
            'parent_id'             => ($in['parent_id'] ?? '') !== '' ? (int) $in['parent_id'] : null,
            'name_en'               => $in['name_en'],
            'name_bn'               => ($in['name_bn'] ?? '') ?: null,
            'slug'                  => ($in['slug'] ?? '') !== '' ? $in['slug'] : Category::uniqueSlug($in['name_en'], $selfId),
            'icon'                  => ($in['icon'] ?? '') ?: null,
            'description'           => ($in['description'] ?? '') ?: null,
            'commission_rate'       => ($in['commission_rate'] ?? '') !== '' ? $in['commission_rate'] : null,
            'requires_prescription' => (int) $in['requires_prescription'],
            'sort_order'            => (int) ($in['sort_order'] ?? 0),
            'is_featured'           => (int) $in['is_featured'],
            'is_active'             => (int) $in['is_active'],
            'meta_title'            => ($in['meta_title'] ?? '') ?: null,
            'meta_description'      => ($in['meta_description'] ?? '') ?: null,
            'meta_title_bn'         => trim((string) ($in['meta_title_bn'] ?? '')) ?: null,
            'meta_description_bn'   => trim((string) ($in['meta_description_bn'] ?? '')) ?: null,
        ];
    }

    private function renderForm(?array $cat, array $input, array $errors): void
    {
        $tree = Category::tree();
        $blocked = $cat ? Category::descendantIds((int) $cat['id']) : [];
        $this->view('admin/categories/form', [
            'title'    => $cat ? __('edit_category') : __('add_category'),
            'category' => $cat,
            'input'    => $input,
            'errors'   => $errors,
            'parents'  => array_values(array_filter($tree, static fn($c) => !in_array((int) $c['id'], $blocked, true))),
            'stats'    => $cat ? (Category::allById()[$cat['id']] ?? null) : null,
        ], 'admin');
    }
}
