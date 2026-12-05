<?php
declare(strict_types=1);

/**
 * Admin → Products → Approvals: products sellers sent for review, grouped seller by seller
 * (shop, owner, phone, how many waiting). Approve / reject one product, or approve everything one seller sent.
 * Only approved (active) products are shown in the shop; the seller is told the result.
 */
class AdminProductApprovalController extends Controller
{
    public function index(): void
    {
        $vendorId = (int) Helpers::str('vendor');
        $q = mb_substr(Helpers::str('q'), 0, 100);
        $w = "p.deleted_at IS NULL AND p.status = 'pending' AND p.vendor_id IS NOT NULL";
        $prm = [];
        if ($vendorId) {
            $w .= ' AND p.vendor_id = :v';
            $prm['v'] = $vendorId;
        }
        if ($q !== '') {
            $like = '%' . addcslashes($q, '%_\\') . '%';
            $w .= ' AND (p.name_en LIKE :q1 OR p.name_bn LIKE :q2 OR p.sku LIKE :q3 OR p.generic_name LIKE :q4)';
            $prm += ['q1' => $like, 'q2' => $like, 'q3' => $like, 'q4' => $like];
        }
        $rows = $this->db->fetchAll(
            "SELECT p.id, p.vendor_id, p.name_en, p.name_bn, p.sku, p.generic_name, p.strength, p.mrp, p.price, p.stock_qty, p.requires_prescription,
                    p.product_type, p.created_at, p.updated_at, c.name_en AS cat_en, c.name_bn AS cat_bn, b.name AS brand_en, b.name_bn AS brand_bn,
                    (SELECT pi.path FROM product_images pi WHERE pi.product_id = p.id ORDER BY pi.is_primary DESC, pi.sort_order, pi.id LIMIT 1) AS image,
                    (SELECT COUNT(*) FROM audit_logs a WHERE a.entity_type = 'products' AND a.entity_id = p.id AND a.action = 'vendor.product_update') AS edits
               FROM products p LEFT JOIN categories c ON c.id = p.category_id LEFT JOIN brands b ON b.id = p.brand_id
              WHERE {$w} ORDER BY p.vendor_id, p.updated_at LIMIT 500",
            $prm
        );
        $groups = [];
        foreach ($rows as $r) {
            $groups[(int) $r['vendor_id']][] = $r;
        }
        $vendors = $groups ? array_column($this->db->fetchAll(
            'SELECT v.id, v.shop_name, v.shop_name_bn, v.logo, v.phone, v.email, v.status, v.contact_person, u.name AS owner, u.email AS owner_email,
                    (SELECT COUNT(*) FROM products x WHERE x.vendor_id = v.id AND x.deleted_at IS NULL AND x.status = \'active\') AS live_count,
                    (SELECT COUNT(*) FROM products x WHERE x.vendor_id = v.id AND x.deleted_at IS NULL AND x.status = \'rejected\') AS rejected_count
               FROM vendors v LEFT JOIN users u ON u.id = v.user_id WHERE v.id IN (' . implode(',', array_keys($groups)) . ')'
        ), null, 'id') : [];
        // sellers that have something waiting (for the filter), most waiting first
        $waiting = $this->db->fetchAll(
            "SELECT v.id, v.shop_name, v.shop_name_bn, COUNT(*) AS n FROM products p JOIN vendors v ON v.id = p.vendor_id
              WHERE p.deleted_at IS NULL AND p.status = 'pending' GROUP BY v.id, v.shop_name, v.shop_name_bn ORDER BY n DESC, v.shop_name"
        );
        $this->view('admin/products/approvals', [
            'title'   => __('pa_title'),
            'groups'  => $groups,
            'vendors' => $vendors,
            'waiting' => $waiting,
            'filters' => ['vendor' => $vendorId, 'q' => $q],
            'total'   => array_sum(array_column($waiting, 'n')),
        ], 'admin');
    }

    /** POST: action = approve | reject; ids[] (one or many) or vendor_id + all=1 (everything this seller sent). */
    public function decide(): void
    {
        $action = Helpers::str('action');
        if (!in_array($action, ['approve', 'reject'], true)) {
            back();
        }
        $reason = mb_substr(trim(Helpers::str('reason')), 0, 500);
        if ($action === 'reject' && $reason === '') {
            flash('error', __('pa_reason_required'));
            back();
        }
        if (Helpers::str('all') === '1' && ($vid = (int) Helpers::str('vendor_id'))) {
            $ids = array_map('intval', array_column($this->db->fetchAll(
                "SELECT id FROM products WHERE vendor_id = :v AND status = 'pending' AND deleted_at IS NULL", ['v' => $vid]
            ), 'id'));
        } else {
            $ids = array_values(array_unique(array_filter(array_map('intval', (array) ($_POST['ids'] ?? [])))));
        }
        if (!$ids) {
            flash('error', __('pa_nothing_selected'));
            back();
        }
        $rows = $this->db->fetchAll(
            "SELECT id, vendor_id, name_en, name_bn FROM products WHERE status = 'pending' AND deleted_at IS NULL AND vendor_id IS NOT NULL AND id IN (" . implode(',', $ids) . ')'
        );
        $byVendor = [];
        foreach ($rows as $p) {
            Product::updateById((int) $p['id'], $action === 'approve'
                ? ['status' => 'active', 'rejection_reason' => null]
                : ['status' => 'rejected', 'rejection_reason' => $reason]); // audited by Model
            $byVendor[(int) $p['vendor_id']][] = $p;
        }
        // one message per seller (not one per product)
        foreach ($byVendor as $vid => $list) {
            $owner = (int) $this->db->fetchColumn('SELECT user_id FROM vendors WHERE id = :v', ['v' => $vid]);
            if (!$owner) {
                continue;
            }
            $names = implode(', ', array_slice(array_map(static fn($p) => $p['name_en'], $list), 0, 5)) . (count($list) > 5 ? ' …' : '');
            $title = count($list) === 1
                ? __($action === 'approve' ? 'notif_vp_approved' : 'notif_vp_rejected', ['name' => $list[0]['name_en']])
                : __($action === 'approve' ? 'pa_notif_approved_n' : 'pa_notif_rejected_n', ['n' => num(count($list))]);
            Notification::send($owner, 'vendor', $title, $action === 'reject' ? $reason : (count($list) > 1 ? $names : null),
                count($list) === 1 ? url('vendor-panel/products/' . (int) $list[0]['id'] . '/edit') : url('vendor-panel/products'));
        }
        flash('success', __($action === 'approve' ? 'pa_done_approved' : 'pa_done_rejected', ['n' => num(count($rows))]));
        back();
    }
}
