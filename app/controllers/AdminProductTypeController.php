<?php
declare(strict_types=1);

/**
 * Admin → Catalog → Product types & fields.
 * A type (Medicine, Beauty …) decides which fields the product form shows. Fields are bound to a products column
 * (generic name, strength … — kept for search and old data) or stored as attributes (product_attributes).
 * A type that products use cannot be deleted (switch it off instead). Deleting a field never deletes saved values.
 */
class AdminProductTypeController extends Controller
{
    private const KEY_RE = '/^[a-z][a-z0-9_]{1,49}$/';

    public function index(): void
    {
        $counts = array_column($this->db->fetchAll('SELECT product_type, COUNT(*) AS n FROM products WHERE deleted_at IS NULL GROUP BY product_type'), 'n', 'product_type');
        $fields = array_column($this->db->fetchAll('SELECT type_id, COUNT(*) AS n FROM product_type_fields GROUP BY type_id'), 'n', 'type_id');
        $this->view('admin/product_types/index', [
            'title'  => __('pt_title'),
            'types'  => $this->db->fetchAll('SELECT * FROM product_types ORDER BY sort_order, id'),
            'counts' => $counts,
            'fields' => $fields,
            'input'  => $_SESSION['_old'] ?? [],
            'errors' => $_SESSION['_errors'] ?? [],
        ], 'admin');
        unset($_SESSION['_errors']);
        Helpers::clearOld();
    }

    public function storeType(): void
    {
        $in = $this->postData();
        $errors = $this->typeErrors($in, 0);
        $in['slug'] = strtolower(trim($in['slug'] ?? ''));
        if (!isset($errors['slug']) && !preg_match('/^[a-z][a-z0-9_]{1,39}$/', $in['slug'])) {
            $errors['slug'] = __('pt_v_slug');
        } elseif (!isset($errors['slug']) && $this->db->fetchColumn('SELECT 1 FROM product_types WHERE slug = :s', ['s' => $in['slug']])) {
            $errors['slug'] = __('slug_taken');
        }
        if ($errors) {
            $this->back($errors, $in, 'admin/product-types');
        }
        $id = $this->db->insert('product_types', [
            'slug' => $in['slug'], 'name_en' => $in['name_en'], 'name_bn' => $in['name_bn'] ?: null,
            'icon' => $this->icon($in['icon'] ?? ''), 'sort_order' => (int) ($in['sort_order'] ?? 0), 'is_active' => 1, 'is_system' => 0,
        ]);
        Audit::log('product_types.create', 'product_types', (int) $id, null, ['slug' => $in['slug']]);
        ProductType::flush();
        flash('success', __('pt_type_saved'));
        redirect('admin/product-types/' . $id);
    }

    public function show(string $id): void
    {
        $t = $this->findType((int) $id);
        $this->view('admin/product_types/show', [
            'title'    => __('pt_title') . ' · ' . tr($t['name_bn'], $t['name_en']),
            't'        => $t,
            'fields'   => $this->db->fetchAll('SELECT * FROM product_type_fields WHERE type_id = :t ORDER BY sort_order, id', ['t' => (int) $t['id']]),
            'products' => (int) $this->db->fetchColumn('SELECT COUNT(*) FROM products WHERE product_type = :s AND deleted_at IS NULL', ['s' => $t['slug']]),
            'input'    => $_SESSION['_old'] ?? [],
            'errors'   => $_SESSION['_errors'] ?? [],
            'editId'   => (int) Helpers::str('edit'),
        ], 'admin');
        unset($_SESSION['_errors']);
        Helpers::clearOld();
    }

    public function updateType(string $id): void
    {
        $t = $this->findType((int) $id);
        $in = $this->postData();
        $errors = $this->typeErrors($in, (int) $t['id']);
        if ($errors) {
            $this->back($errors, $in, 'admin/product-types/' . $t['id']);
        }
        $row = [
            'name_en' => $in['name_en'], 'name_bn' => $in['name_bn'] ?: null, 'icon' => $this->icon($in['icon'] ?? ''),
            'sort_order' => (int) ($in['sort_order'] ?? 0), 'is_active' => ($in['is_active'] ?? '') === '1' ? 1 : 0,
        ];
        $this->db->update('product_types', $row, 'id = :id', ['id' => (int) $t['id']]);
        Audit::log('product_types.update', 'product_types', (int) $t['id'], $t, $row);
        ProductType::flush();
        flash('success', __('pt_type_saved'));
        redirect('admin/product-types/' . $t['id']);
    }

    public function destroyType(string $id): void
    {
        $t = $this->findType((int) $id);
        $used = (int) $this->db->fetchColumn('SELECT COUNT(*) FROM products WHERE product_type = :s', ['s' => $t['slug']]);
        if ($used > 0) {
            flash('error', __('pt_type_in_use', ['n' => num($used)]));
            redirect('admin/product-types/' . $t['id']);
        }
        $this->db->delete('product_types', 'id = :id', ['id' => (int) $t['id']]); // fields go with it (FK cascade)
        Audit::log('product_types.delete', 'product_types', (int) $t['id'], $t, null);
        ProductType::flush();
        flash('success', __('pt_type_deleted'));
        redirect('admin/product-types');
    }

    /* ---------------- fields ---------------- */

    public function storeField(string $id): void
    {
        $t = $this->findType((int) $id);
        $in = $this->fieldInput();
        $errors = $this->fieldErrors($in, (int) $t['id'], 0);
        if ($errors) {
            $this->back($errors, $in, 'admin/product-types/' . $t['id'] . '#new-field');
        }
        $max = (int) $this->db->fetchColumn('SELECT COALESCE(MAX(sort_order), 0) FROM product_type_fields WHERE type_id = :t', ['t' => (int) $t['id']]);
        $fid = $this->db->insert('product_type_fields', $this->fieldRow($in) + ['type_id' => (int) $t['id'], 'field_key' => $in['field_key'], 'sort_order' => $max + 10]);
        Audit::log('product_types.field_create', 'product_type_fields', (int) $fid, null, ['type' => $t['slug'], 'key' => $in['field_key']]);
        ProductType::flush();
        flash('success', __('pt_field_saved'));
        redirect('admin/product-types/' . $t['id']);
    }

    public function updateField(string $id, string $fid): void
    {
        $t = $this->findType((int) $id);
        $f = $this->findField((int) $t['id'], (int) $fid);
        $in = $this->fieldInput();
        $in['field_key'] = $f['field_key']; // the key never changes (saved values are stored under it)
        $errors = $this->fieldErrors($in, (int) $t['id'], (int) $f['id']);
        if ($errors) {
            $this->back($errors, $in, 'admin/product-types/' . $t['id'] . '?edit=' . $f['id'] . '#field-' . $f['id']);
        }
        $row = $this->fieldRow($in);
        $this->db->update('product_type_fields', $row, 'id = :id', ['id' => (int) $f['id']]);
        Audit::log('product_types.field_update', 'product_type_fields', (int) $f['id'], $f, $row);
        ProductType::flush();
        flash('success', __('pt_field_saved'));
        redirect('admin/product-types/' . $t['id'] . '#field-' . $f['id']);
    }

    public function destroyField(string $id, string $fid): void
    {
        $t = $this->findType((int) $id);
        $f = $this->findField((int) $t['id'], (int) $fid);
        $this->db->delete('product_type_fields', 'id = :id', ['id' => (int) $f['id']]);
        Audit::log('product_types.field_delete', 'product_type_fields', (int) $f['id'], $f, null);
        ProductType::flush();
        flash('success', __('pt_field_deleted'));
        redirect('admin/product-types/' . $t['id']);
    }

    /** POST …/fields/{fid}/move  dir=up|down: swap with the neighbour. */
    public function moveField(string $id, string $fid): void
    {
        $t = $this->findType((int) $id);
        $f = $this->findField((int) $t['id'], (int) $fid);
        $up = Helpers::str('dir') === 'up';
        $this->db->transaction(function () use ($t, $f, $up) {
            $list = $this->db->fetchAll('SELECT id FROM product_type_fields WHERE type_id = :t ORDER BY sort_order, id FOR UPDATE', ['t' => (int) $t['id']]);
            $ids = array_map('intval', array_column($list, 'id'));
            $i = array_search((int) $f['id'], $ids, true);
            $j = $up ? $i - 1 : $i + 1;
            if ($i === false || $j < 0 || $j >= count($ids)) {
                return;
            }
            [$ids[$i], $ids[$j]] = [$ids[$j], $ids[$i]];
            foreach ($ids as $n => $fieldId) {
                $this->db->update('product_type_fields', ['sort_order' => ($n + 1) * 10], 'id = :id', ['id' => $fieldId]);
            }
        });
        ProductType::flush();
        redirect('admin/product-types/' . $t['id'] . '#field-' . $f['id']);
    }

    /* ---------------- helpers ---------------- */

    private function findType(int $id): array
    {
        $t = $this->db->fetch('SELECT * FROM product_types WHERE id = :id', ['id' => $id]);
        if (!$t) {
            $this->notFound();
        }
        return $t;
    }

    private function findField(int $typeId, int $id): array
    {
        $f = $this->db->fetch('SELECT * FROM product_type_fields WHERE id = :id AND type_id = :t', ['id' => $id, 't' => $typeId]);
        if (!$f) {
            $this->notFound();
        }
        return $f;
    }

    private function back(array $errors, array $in, string $to): never
    {
        $_SESSION['_errors'] = $errors;
        $_SESSION['_old'] = $in;
        flash('error', __('form_has_errors'));
        redirect($to);
    }

    private function icon(string $v): string
    {
        return preg_match('/^bi-[a-z0-9-]{1,36}$/', $v) ? $v : 'bi-box';
    }

    private function typeErrors(array $in, int $selfId): array
    {
        return $this->validate($in, [
            'name_en'    => 'required|max:100',
            'name_bn'    => 'max:100',
            'icon'       => 'max:40',
            'sort_order' => 'integer|gte:0|lte:100000',
        ]);
    }

    private function fieldInput(): array
    {
        $in = $this->postData();
        $in['field_key'] = strtolower(trim($in['field_key'] ?? ''));
        $in['column_name'] = trim($in['column_name'] ?? '');
        foreach (['is_required', 'show_on_page', 'is_active'] as $cb) {
            $in[$cb] = ($in[$cb] ?? '') === '1' ? '1' : '0';
        }
        return $in;
    }

    private function fieldErrors(array $in, int $typeId, int $selfId): array
    {
        $errors = $this->validate($in, [
            'label_en'    => 'required|max:100',
            'label_bn'    => 'max:100',
            'kind'        => 'required|in:' . implode(',', ProductType::KINDS),
            'placeholder' => 'max:150',
            'options'     => 'max:5000',
        ]);
        if (!preg_match(self::KEY_RE, $in['field_key'])) {
            $errors['field_key'] = __('pt_v_key');
        } elseif ($this->db->fetchColumn('SELECT 1 FROM product_type_fields WHERE type_id = :t AND field_key = :k AND id <> :id', ['t' => $typeId, 'k' => $in['field_key'], 'id' => $selfId])) {
            $errors['field_key'] = __('pt_v_key_taken');
        }
        $col = $in['column_name'];
        if ($col !== '' && !array_key_exists($col, ProductType::COLUMNS)) {
            $errors['column_name'] = __('v_in');
        } elseif ($col !== '' && $this->db->fetchColumn('SELECT 1 FROM product_type_fields WHERE type_id = :t AND column_name = :c AND id <> :id', ['t' => $typeId, 'c' => $col, 'id' => $selfId])) {
            $errors['column_name'] = __('pt_v_column_taken');
        }
        // the prescription switch is exactly the "rx" kind bound to requires_prescription
        if (!isset($errors['kind']) && (($in['kind'] === 'rx') !== ($col === 'requires_prescription'))) {
            $errors['kind'] = __('pt_v_rx');
        }
        if (!isset($errors['kind']) && $in['kind'] === 'select' && trim($in['options'] ?? '') === '') {
            $errors['options'] = __('pt_v_options');
        }
        return $errors;
    }

    private function fieldRow(array $in): array
    {
        return [
            'label_en'     => $in['label_en'],
            'label_bn'     => ($in['label_bn'] ?? '') !== '' ? $in['label_bn'] : null,
            'kind'         => $in['kind'],
            'column_name'  => $in['column_name'] !== '' ? $in['column_name'] : null,
            'options'      => $in['kind'] === 'select' ? implode("\n", array_slice(array_values(array_filter(array_map('trim', preg_split('/\R/', (string) ($in['options'] ?? ''))))), 0, 100)) : null,
            'placeholder'  => ($in['placeholder'] ?? '') !== '' ? $in['placeholder'] : null,
            'is_required'  => $in['kind'] === 'rx' ? 0 : (int) $in['is_required'],
            'show_on_page' => (int) $in['show_on_page'],
            'is_active'    => (int) $in['is_active'],
        ];
    }
}
