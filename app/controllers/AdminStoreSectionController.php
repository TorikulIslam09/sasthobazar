<?php
declare(strict_types=1);

/**
 * Admin → Store sections: the product rows on /store (title, products source, number of products, order, on/off).
 * Order is changed by drag-and-drop / arrows on the list (saved with one POST) or by the sort number.
 */
class AdminStoreSectionController extends Controller
{
    public function index(): void
    {
        $rows = $this->db->fetchAll('SELECT * FROM store_sections ORDER BY sort_order, id');
        $totals = [];
        foreach ($rows as $s) {
            $def = StoreSection::filter($s);
            $totals[(int) $s['id']] = $def ? Storefront::count($def[0]) : null;
        }
        $this->view('admin/store_sections/index', [
            'title'    => __('store_sections'),
            'sections' => $rows,
            'totals'   => $totals,
            'brands'   => array_column($this->db->fetchAll('SELECT id, name, name_bn FROM brands'), null, 'id'),
        ], 'admin');
    }

    public function create(): void
    {
        $this->form(null);
    }

    public function edit(string $id): void
    {
        $this->form($this->find((int) $id));
    }

    public function store(): void
    {
        $row = $this->input(null);
        $row['sort_order'] = $row['sort_order'] ?: (int) $this->db->fetchColumn('SELECT COALESCE(MAX(sort_order), 0) + 10 FROM store_sections');
        $id = $this->db->insert('store_sections', $row);
        Audit::log('store_sections.create', 'store_sections', $id, null, $row);
        flash('success', __('ss_saved'));
        redirect('admin/store-sections');
    }

    public function update(string $id): void
    {
        $s = $this->find((int) $id);
        $row = $this->input($s);
        $this->db->update('store_sections', $row, 'id = :id', ['id' => (int) $s['id']]);
        Audit::log('store_sections.edit', 'store_sections', (int) $s['id'], $s, $row);
        flash('success', __('ss_saved'));
        redirect('admin/store-sections');
    }

    public function toggle(string $id): void
    {
        $s = $this->find((int) $id);
        $this->db->update('store_sections', ['is_active' => (int) $s['is_active'] ? 0 : 1], 'id = :id', ['id' => (int) $s['id']]);
        flash('success', __('ss_saved'));
        redirect('admin/store-sections');
    }

    public function destroy(string $id): void
    {
        $s = $this->find((int) $id);
        $this->db->delete('store_sections', 'id = :id', ['id' => (int) $s['id']]);
        Audit::log('store_sections.delete', 'store_sections', (int) $s['id'], $s, null);
        flash('success', __('ss_deleted'));
        redirect('admin/store-sections');
    }

    /** POST order[]=id,id,id (top to bottom) */
    public function reorder(): void
    {
        $ids = array_values(array_unique(array_map('intval', (array) ($_POST['order'] ?? []))));
        $this->db->transaction(function () use ($ids) {
            foreach ($ids as $i => $id) {
                $this->db->update('store_sections', ['sort_order' => ($i + 1) * 10], 'id = :id', ['id' => $id]);
            }
        });
        flash('success', __('ss_order_saved'));
        redirect('admin/store-sections');
    }

    /* ---------------- helpers ---------------- */

    private function find(int $id): array
    {
        $s = $this->db->fetch('SELECT * FROM store_sections WHERE id = :id', ['id' => $id]);
        if (!$s) {
            $this->notFound();
        }
        return $s;
    }

    private function form(?array $s): void
    {
        $old = $_SESSION['_old'] ?? null;
        $input = $s ?? ['slug' => '', 'title_en' => '', 'title_bn' => '', 'source' => 'category', 'ref_id' => null,
                        'icon' => '', 'max_items' => 10, 'sort_order' => '', 'is_active' => 1];
        if (is_array($old)) {
            $input = array_merge($input, $old);
        }
        $this->view('admin/store_sections/form', [
            'title'      => $s ? __('edit_section') : __('add_section'),
            's'          => $s,
            'input'      => $input,
            'categories' => Category::tree(),
            'brands'     => $this->db->fetchAll('SELECT id, name, name_bn FROM brands WHERE is_active = 1 ORDER BY name'),
            'errors'     => $_SESSION['_errors'] ?? [],
        ], 'admin');
        unset($_SESSION['_errors']);
        Helpers::clearOld();
    }

    /** Validated row from POST (or back to the form with errors). */
    private function input(?array $s): array
    {
        $in = $_POST;
        $str = static fn(string $k, int $max) => mb_substr(trim(is_scalar($in[$k] ?? null) ? (string) $in[$k] : ''), 0, $max);
        $source = in_array($str('source', 20), StoreSection::SOURCES, true) ? $str('source', 20) : 'popular';
        $row = [
            'title_en'   => $str('title_en', 150),
            'title_bn'   => $str('title_bn', 150) ?: null,
            'source'     => $source,
            'ref_id'     => in_array($source, ['category', 'brand'], true) ? ((int) $str($source === 'category' ? 'category_id' : 'brand_id', 10) ?: null) : null,
            'icon'       => $str('icon', 50) ?: null,
            'max_items'  => max(StoreSection::MIN_ITEMS, min(StoreSection::MAX_ITEMS, (int) $str('max_items', 3) ?: 10)),
            'sort_order' => (int) $str('sort_order', 6),
            'is_active'  => empty($in['is_active']) ? 0 : 1,
        ];
        $slug = Helpers::slugify($str('slug', 120) ?: $row['title_en']);
        $row['slug'] = mb_substr($slug, 0, 120);

        $errors = [];
        if ($row['title_en'] === '') {
            $errors['title_en'] = __('v_required');
        }
        if ($row['slug'] === '' || !preg_match('/^[a-z0-9-]+$/', $row['slug'])) {
            $errors['slug'] = __('v_required');
        } elseif ($this->db->fetchColumn('SELECT 1 FROM store_sections WHERE slug = :s AND id <> :id', ['s' => $row['slug'], 'id' => (int) ($s['id'] ?? 0)])) {
            $errors['slug'] = __('v_unique');
        }
        if (in_array($source, ['category', 'brand'], true) && !$row['ref_id']) {
            $errors['ref'] = __('ss_ref_required');
        } elseif ($source === 'category' && !isset(Category::allById()[$row['ref_id']])) {
            $errors['ref'] = __('ss_ref_required');
        } elseif ($source === 'brand' && !$this->db->fetchColumn('SELECT 1 FROM brands WHERE id = :id', ['id' => $row['ref_id']])) {
            $errors['ref'] = __('ss_ref_required');
        }
        if ($row['icon'] !== null && !preg_match('/^bi-[a-z0-9-]{1,40}$/', $row['icon'])) {
            $errors['icon'] = __('vt_icon_help');
        }
        if ($errors) {
            $_SESSION['_errors'] = $errors;
            Helpers::setOld($in + ['ref_id' => $row['ref_id']]);
            flash('error', __('form_has_errors'));
            redirect($s ? 'admin/store-sections/' . (int) $s['id'] . '/edit' : 'admin/store-sections/create');
        }
        return $row;
    }
}
