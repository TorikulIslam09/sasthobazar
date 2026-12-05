<?php
declare(strict_types=1);

/**
 * Vendor panel → Categories: every category sellers can use, and a form to ask for a missing one.
 * The admin approves (the category is created and can be picked in the product form) or rejects it.
 */
class VendorCategoryController extends VendorBaseController
{
    private const MAX_PENDING = 10;

    public function index(): void
    {
        $v = $this->activeVendor();
        $this->view('vendor/categories', [
            'title'    => __('vc_title'),
            'tree'     => Category::tree(),
            'requests' => $this->db->fetchAll(
                'SELECT r.*, p.name_en AS parent_en, p.name_bn AS parent_bn, c.slug AS cat_slug
                   FROM vendor_category_requests r LEFT JOIN categories p ON p.id = r.parent_id LEFT JOIN categories c ON c.id = r.category_id
                  WHERE r.vendor_id = :v ORDER BY r.id DESC LIMIT 50', ['v' => (int) $v['id']]),
            'input'    => $_SESSION['_vc_old'] ?? [],
            'errors'   => $_SESSION['_vc_errors'] ?? [],
        ], 'vendor');
        unset($_SESSION['_vc_old'], $_SESSION['_vc_errors']);
    }

    public function store(): void
    {
        $v = $this->activeVendor();
        $this->requireApproved($v);
        $in = [
            'name_en'   => trim(preg_replace('/\s+/u', ' ', Helpers::str('name_en')) ?? ''),
            'name_bn'   => trim(preg_replace('/\s+/u', ' ', Helpers::str('name_bn')) ?? ''),
            'parent_id' => (int) Helpers::str('parent_id'),
            'note'      => mb_substr(trim(Helpers::str('note')), 0, 500),
        ];
        $errors = [];
        if (mb_strlen($in['name_en']) < 2 || mb_strlen($in['name_en']) > 150) {
            $errors['name_en'] = __('vc_name_required');
        }
        if (mb_strlen($in['name_bn']) > 150) {
            $errors['name_bn'] = __('vc_name_long');
        }
        if ($in['parent_id'] && !isset(Category::allById()[$in['parent_id']])) {
            $in['parent_id'] = 0;
        }
        if (!$errors) {
            // already there? point the seller to it
            $same = $this->db->fetch('SELECT id, name_en, name_bn FROM categories WHERE LOWER(name_en) = LOWER(:a) OR (name_bn <> \'\' AND name_bn = :b) LIMIT 1',
                ['a' => $in['name_en'], 'b' => $in['name_bn'] !== '' ? $in['name_bn'] : '-']);
            if ($same) {
                $errors['name_en'] = __('vc_exists', ['name' => tr($same['name_bn'], $same['name_en'])]);
            } elseif ($this->db->fetchColumn("SELECT 1 FROM vendor_category_requests WHERE vendor_id = :v AND status = 'pending' AND LOWER(name_en) = LOWER(:n)", ['v' => (int) $v['id'], 'n' => $in['name_en']])) {
                $errors['name_en'] = __('vc_already_asked');
            } elseif ((int) $this->db->fetchColumn("SELECT COUNT(*) FROM vendor_category_requests WHERE vendor_id = :v AND status = 'pending'", ['v' => (int) $v['id']]) >= self::MAX_PENDING) {
                $errors['name_en'] = __('vc_too_many', ['n' => num(self::MAX_PENDING)]);
            }
        }
        if ($errors) {
            $_SESSION['_vc_old'] = $in;
            $_SESSION['_vc_errors'] = $errors;
            redirect('vendor-panel/categories#request');
        }
        $id = $this->db->insert('vendor_category_requests', [
            'vendor_id' => (int) $v['id'], 'parent_id' => $in['parent_id'] ?: null, 'name_en' => $in['name_en'],
            'name_bn' => $in['name_bn'] !== '' ? $in['name_bn'] : null, 'note' => $in['note'] !== '' ? $in['note'] : null,
        ]);
        Audit::log('vendor.category_request', 'vendor_category_requests', $id, null, $in);
        Notification::toStaff(['categories.create'], 'vendor', __('vc_notif_staff', ['shop' => $v['shop_name'], 'name' => $in['name_en']]), null, url('admin/categories/requests'));
        flash('success', __('vc_sent'));
        redirect('vendor-panel/categories');
    }
}
