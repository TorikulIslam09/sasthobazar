<?php
declare(strict_types=1);

/**
 * Admin → Categories → Requests from sellers. Approve = the category is created (names / parent can be corrected first),
 * reject = the seller sees the reason. The seller is told either way.
 */
class AdminCategoryRequestController extends Controller
{
    public function index(): void
    {
        $rows = $this->db->fetchAll(
            "SELECT r.*, v.shop_name, v.shop_name_bn, v.phone, p.name_en AS parent_en, p.name_bn AS parent_bn, c.name_en AS cat_en, c.name_bn AS cat_bn
               FROM vendor_category_requests r JOIN vendors v ON v.id = r.vendor_id
               LEFT JOIN categories p ON p.id = r.parent_id LEFT JOIN categories c ON c.id = r.category_id
           ORDER BY r.status = 'pending' DESC, r.id DESC LIMIT 200"
        );
        $this->view('admin/categories/requests', [
            'title' => __('vc_admin_title'),
            'rows'  => $rows,
            'tree'  => array_values(array_filter(Category::tree(), static fn($c) => (int) $c['is_active'] === 1)),
        ], 'admin');
    }

    public function decide(string $id): void
    {
        $r = $this->db->fetch("SELECT r.*, v.user_id, v.shop_name FROM vendor_category_requests r JOIN vendors v ON v.id = r.vendor_id WHERE r.id = :id AND r.status = 'pending'", ['id' => (int) $id]);
        if (!$r) {
            flash('error', __('vc_gone'));
            back();
        }
        $note = mb_substr(trim(Helpers::str('admin_note')), 0, 500);
        if (Helpers::str('action') === 'reject') {
            if ($note === '') {
                flash('error', __('pa_reason_required'));
                back();
            }
            $this->db->update('vendor_category_requests', ['status' => 'rejected', 'admin_note' => $note, 'decided_by' => Auth::id(), 'decided_at' => date('Y-m-d H:i:s')], 'id = :id', ['id' => (int) $r['id']]);
            Audit::log('categories.request_reject', 'vendor_category_requests', (int) $r['id'], null, ['note' => $note]);
            if ($r['user_id']) {
                Notification::send((int) $r['user_id'], 'vendor', __('vc_notif_rejected', ['name' => $r['name_en']]), $note, url('vendor-panel/categories'));
            }
            flash('success', __('vc_rejected_done'));
            back();
        }
        // approve: the admin may correct the names / parent first
        $nameEn = trim(Helpers::str('name_en')) ?: $r['name_en'];
        $nameBn = trim(Helpers::str('name_bn')) ?: (string) $r['name_bn'];
        $parent = (int) Helpers::str('parent_id');
        $parent = $parent && isset(Category::allById()[$parent]) ? $parent : null;
        if ($this->db->fetchColumn('SELECT 1 FROM categories WHERE LOWER(name_en) = LOWER(:n) AND ' . ($parent ? 'parent_id = ' . $parent : 'parent_id IS NULL'), ['n' => $nameEn])) {
            flash('error', __('vc_exists', ['name' => $nameEn]));
            back();
        }
        $catId = $this->db->transaction(function (Database $db) use ($r, $nameEn, $nameBn, $parent, $note): int {
            $catId = $db->insert('categories', [
                'parent_id' => $parent, 'name_en' => mb_substr($nameEn, 0, 150), 'name_bn' => mb_substr($nameBn !== '' ? $nameBn : $nameEn, 0, 150),
                'slug' => Category::uniqueSlug($nameEn), 'is_active' => 1, 'sort_order' => 0,
                'requires_prescription' => $parent ? (int) (Category::allById()[$parent]['requires_prescription'] ?? 0) : 0,
            ]);
            $db->update('vendor_category_requests', ['status' => 'approved', 'category_id' => $catId, 'admin_note' => $note !== '' ? $note : null,
                'decided_by' => Auth::id(), 'decided_at' => date('Y-m-d H:i:s')], 'id = :id', ['id' => (int) $r['id']]);
            return $catId;
        });
        Category::clearCache();
        Audit::log('categories.request_approve', 'categories', $catId, null, ['request' => (int) $r['id'], 'name_en' => $nameEn, 'parent_id' => $parent]);
        if ($r['user_id']) {
            Notification::send((int) $r['user_id'], 'vendor', __('vc_notif_approved', ['name' => $nameEn]), $note !== '' ? $note : null, url('vendor-panel/products/create'));
        }
        flash('success', __('vc_approved_done', ['name' => $nameEn]));
        back();
    }
}
