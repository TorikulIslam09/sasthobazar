<?php
declare(strict_types=1);

/**
 * Data export & import centre (Admin → Data export & import).
 * One registry of every module's data. Every set can be exported as CSV. The setup lists (coupons, FAQs, pages, articles,
 * delivery zones, investors, popups) can also be imported with the same file: export → change in Excel → import.
 * Records of things that happened (orders, payments, stock, payouts, logs) are export only - importing them would
 * put money or stock in the books that never moved; the database backup moves those between copies of the shop.
 * Never exported: passwords, API keys / tokens, message bodies (they hold OTP codes), uploaded prescription files.
 */
class DataExchange
{
    public const MAX_ROWS = 200000;
    public const IMPORT_MAX_BYTES = 4194304;
    public const IMPORT_MAX_ROWS = 5000;
    private const MAX_ERRORS = 200;

    /** setting keys whose value is never exported */
    private const SECRET_SETTING = '/pass|secret|token|api|key|credential|sid$/i';

    /**
     * key => [
     *   module: permission module (<module>.view to export, .create / .edit to import), group: heading on the page,
     *   label: [en, bn], url: the module's list page (shows the export button there), page: where to manage the data,
     *   sql: SELECT for the export (column names = CSV header),
     *   own: ['export' => url, 'import' => url] when the module has its own, richer export / import,
     *   import: ['table', 'match' => [columns], 'cols' => [...], 'html' => [columns cleaned as HTML], 'defaults' => [...]]
     * ]
     */
    public static function sets(): array
    {
        static $sets = null;
        if ($sets !== null) {
            return $sets;
        }
        $u = "(SELECT name FROM users WHERE id = %s)";
        $sets = [
            /* ---------- catalogue ---------- */
            'products'   => ['module' => 'products', 'group' => 'catalog', 'label' => ['Products', 'পণ্য'], 'own' => ['export' => 'admin/products/export', 'import' => 'admin/products/import']],
            'categories' => ['module' => 'categories', 'group' => 'catalog', 'label' => ['Categories', 'ক্যাটাগরি'], 'own' => ['export' => 'admin/categories/export', 'import' => 'admin/categories/import']],
            'brands'     => ['module' => 'brands', 'group' => 'catalog', 'label' => ['Brands', 'ব্র্যান্ড'], 'own' => ['export' => 'admin/brands/export', 'import' => 'admin/brands/import']],
            'product_types' => ['module' => 'product_types', 'group' => 'catalog', 'label' => ['Product types', 'পণ্যের ধরন'], 'url' => 'admin/product-types',
                'sql' => 'SELECT id, slug, name_en, name_bn, icon, is_active, is_system, sort_order FROM product_types ORDER BY sort_order, id'],
            'product_type_fields' => ['module' => 'product_types', 'group' => 'catalog', 'label' => ['Product type fields', 'পণ্যের ধরনের ফিল্ড'],
                'sql' => 'SELECT f.id, t.slug AS product_type, f.field_key, f.label_en, f.label_bn, f.kind, f.options, f.placeholder, f.is_required, f.show_on_page, f.is_active, f.sort_order
                            FROM product_type_fields f JOIN product_types t ON t.id = f.type_id ORDER BY t.sort_order, f.sort_order, f.id'],
            'reviews'    => ['module' => 'reviews', 'group' => 'catalog', 'label' => ['Reviews', 'রিভিউ'], 'url' => 'admin/reviews',
                'sql' => 'SELECT r.id, p.name_en AS product, ' . sprintf($u, 'r.user_id') . ' AS customer, r.rating, r.title, r.comment, r.is_verified_purchase, r.status, r.vendor_reply, r.created_at
                            FROM reviews r LEFT JOIN products p ON p.id = r.product_id ORDER BY r.id DESC'],
            'inventory'  => ['module' => 'inventory', 'group' => 'catalog', 'label' => ['Inventory (batches, movements, valuation)', 'ইনভেন্টরি (ব্যাচ, মুভমেন্ট, মূল্যায়ন)'], 'own' => ['page' => 'admin/inventory']],
            'suppliers'  => ['module' => 'suppliers', 'group' => 'catalog', 'label' => ['Suppliers', 'সরবরাহকারী'], 'own' => ['export' => 'admin/suppliers/export', 'import' => 'admin/suppliers/import']],
            'purchase_orders' => ['module' => 'purchase_orders', 'group' => 'catalog', 'label' => ['Purchase orders', 'ক্রয় আদেশ'], 'own' => ['export' => 'admin/purchase-orders/export']],

            /* ---------- sales ---------- */
            'orders'     => ['module' => 'orders', 'group' => 'sales', 'label' => ['Orders', 'অর্ডার'], 'own' => ['export' => 'admin/orders/export']],
            'customers'  => ['module' => 'customers', 'group' => 'sales', 'label' => ['Customers', 'কাস্টমার'], 'own' => ['export' => 'admin/customers/export', 'import' => 'admin/customers/import']],
            'prescriptions' => ['module' => 'prescriptions', 'group' => 'sales', 'label' => ['Prescriptions', 'প্রেসক্রিপশন'], 'url' => 'admin/prescriptions',
                'sql' => 'SELECT x.id, ' . sprintf($u, 'x.user_id') . ' AS customer, x.guest_name, x.guest_phone, x.request_type, x.patient_name, x.patient_age, x.doctor_name, x.issued_date,
                                 x.request_status, x.status, x.order_no, x.review_note, x.created_at FROM prescriptions x ORDER BY x.id DESC'],
            'payments'   => ['module' => 'payments', 'group' => 'sales', 'label' => ['Payments', 'পেমেন্ট'], 'own' => ['export' => 'admin/payments/export']],
            'refunds'    => ['module' => 'refunds', 'group' => 'sales', 'label' => ['Refunds', 'রিফান্ড'], 'url' => 'admin/refunds',
                'sql' => 'SELECT r.id, r.refund_no, o.order_no, r.quantity, r.amount, r.reason, r.method, r.restock, r.status, r.reference_no, r.admin_note, r.processed_at, r.created_at
                            FROM refunds r LEFT JOIN orders o ON o.id = r.order_id ORDER BY r.id DESC'],
            'shipments'  => ['module' => 'shipments', 'group' => 'sales', 'label' => ['Shipments', 'শিপমেন্ট'], 'own' => ['export' => 'admin/shipments/export']],
            'contact_messages' => ['module' => 'contact_messages', 'group' => 'sales', 'label' => ['Contact messages', 'যোগাযোগ বার্তা'], 'url' => 'admin/contact-messages',
                'sql' => 'SELECT id, name, email, phone, message, status, admin_note, created_at FROM contact_messages ORDER BY id DESC'],
            'support'    => ['module' => 'support', 'group' => 'sales', 'label' => ['Support tickets', 'সাপোর্ট টিকেট'], 'own' => ['export' => 'admin/support/export']],
            'message_log' => ['module' => 'notifications', 'group' => 'sales', 'label' => ['SMS & email log', 'SMS ও ইমেইল লগ'], 'url' => 'admin/messages',
                'sql' => 'SELECT id, channel, recipient, subject, event, status, provider, attempts, sent_at, created_at FROM message_logs ORDER BY id DESC'],

            /* ---------- sellers ---------- */
            'vendors'    => ['module' => 'vendors', 'group' => 'sellers', 'label' => ['Sellers', 'ভেন্ডর'], 'url' => 'admin/vendors',
                'sql' => 'SELECT v.id, v.shop_name, v.shop_name_bn, v.slug, t.name_en AS seller_type, v.contact_person, v.phone, v.email, v.address, v.trade_license_no, v.drug_license_no, v.drug_license_expiry, v.tin_no, v.bin_no,
                                 v.commission_rate, v.status, v.rating_avg, v.rating_count, v.is_featured, v.approved_at, v.created_at,
                                 (SELECT COUNT(*) FROM products p WHERE p.vendor_id = v.id AND p.deleted_at IS NULL) AS products
                            FROM vendors v LEFT JOIN vendor_types t ON t.id = v.vendor_type_id WHERE v.deleted_at IS NULL ORDER BY v.id'],
            'vendor_types' => ['module' => 'vendor_types', 'group' => 'sellers', 'label' => ['Seller types', 'ভেন্ডরের ধরন'], 'url' => 'admin/vendor-types',
                'sql' => 'SELECT id, slug, name_en, name_bn, description_en, description_bn, icon, required_docs, optional_docs, needs_drug_license, can_sell_rx, commission_rate, sort_order, is_active FROM vendor_types ORDER BY sort_order, id'],
            'vendor_payouts' => ['module' => 'vendor_payouts', 'group' => 'sellers', 'label' => ['Seller payouts', 'ভেন্ডর পেআউট'], 'url' => 'admin/payouts',
                'sql' => 'SELECT p.id, v.shop_name AS seller, p.amount, p.fee, p.method, p.status, p.reference_no, p.vendor_note, p.admin_note, p.requested_at, p.processed_at
                            FROM vendor_payouts p LEFT JOIN vendors v ON v.id = p.vendor_id ORDER BY p.id DESC'],
            'vendor_wallets' => ['module' => 'vendor_payouts', 'group' => 'sellers', 'label' => ['Seller wallet balances', 'ভেন্ডর ওয়ালেট ব্যালেন্স'],
                'sql' => 'SELECT v.shop_name AS seller, w.balance, w.pending_balance, w.total_earned, w.total_withdrawn, w.updated_at FROM vendor_wallets w LEFT JOIN vendors v ON v.id = w.vendor_id ORDER BY v.shop_name'],
            'commissions' => ['module' => 'commissions', 'group' => 'sellers', 'label' => ['Commission earned', 'অর্জিত কমিশন'], 'url' => 'admin/commissions',
                'sql' => 'SELECT c.id, o.order_no, v.shop_name AS seller, c.rule_scope, c.base_amount, c.rate_type, c.rate, c.amount, c.status, c.settled_at, c.created_at
                            FROM commissions c LEFT JOIN orders o ON o.id = c.order_id LEFT JOIN vendors v ON v.id = c.vendor_id ORDER BY c.id DESC'],
            'commission_rules' => ['module' => 'commissions', 'group' => 'sellers', 'label' => ['Commission rules', 'কমিশনের নিয়ম'],
                'sql' => 'SELECT r.id, r.scope, v.shop_name AS seller, c.name_en AS category, p.name_en AS product, r.rate_type, r.rate, r.priority, r.starts_at, r.ends_at, r.is_active, r.note
                            FROM commission_rules r LEFT JOIN vendors v ON v.id = r.vendor_id LEFT JOIN categories c ON c.id = r.category_id LEFT JOIN products p ON p.id = r.product_id ORDER BY r.priority, r.id'],

            /* ---------- marketing ---------- */
            'coupons'    => ['module' => 'coupons', 'group' => 'marketing', 'label' => ['Coupons', 'কুপন'], 'url' => 'admin/coupons',
                'sql' => 'SELECT id, code, description, type, value, max_discount, min_order_amount, usage_limit, usage_limit_per_user, used_count, funded_by, vendor_share_percent, applies_to, applies_ids, first_order_only, starts_at, ends_at, is_active FROM coupons ORDER BY id',
                'import' => ['table' => 'coupons', 'match' => ['code'], 'upper' => ['code'],
                    'cols' => ['code', 'description', 'type', 'value', 'max_discount', 'min_order_amount', 'usage_limit', 'usage_limit_per_user', 'funded_by', 'vendor_share_percent', 'first_order_only', 'starts_at', 'ends_at', 'is_active'],
                    'required' => ['code', 'type', 'value'], 'stamp' => 'created_by']],
            'offers'     => ['module' => 'offers', 'group' => 'marketing', 'label' => ['Offers', 'অফার'], 'url' => 'admin/offers',
                'sql' => 'SELECT o.id, o.title_en, o.title_bn, o.slug, o.kind, o.type, o.value, o.max_discount, o.buy_qty, o.get_qty, o.min_order_amount, o.applies_to, o.applies_ids, v.shop_name AS seller, o.funded_by, o.vendor_share_percent, o.priority, o.starts_at, o.ends_at, o.is_active, o.status
                            FROM offers o LEFT JOIN vendors v ON v.id = o.vendor_id ORDER BY o.id'],
            'flash_sales' => ['module' => 'flash_sales', 'group' => 'marketing', 'label' => ['Flash sales', 'ফ্ল্যাশ সেল'], 'url' => 'admin/flash-sales',
                'sql' => 'SELECT f.title_en AS flash_sale, f.starts_at, f.ends_at, f.is_active, f.funded_by, p.name_en AS product, p.sku, i.sale_price, i.quantity_limit, i.sold_qty, i.per_user_limit
                            FROM flash_sales f LEFT JOIN flash_sale_items i ON i.flash_sale_id = f.id LEFT JOIN products p ON p.id = i.product_id ORDER BY f.id, i.id'],

            /* ---------- delivery ---------- */
            'shipping_zones' => ['module' => 'shipping', 'group' => 'delivery', 'label' => ['Delivery zones', 'ডেলিভারি জোন'], 'url' => 'admin/shipping',
                'sql' => 'SELECT id, name, name_bn, zone_type, sort_order, description, is_active FROM shipping_zones ORDER BY sort_order, id',
                'import' => ['table' => 'shipping_zones', 'match' => ['name'], 'cols' => ['name', 'name_bn', 'zone_type', 'sort_order', 'description', 'is_active'], 'required' => ['name', 'zone_type']]],
            'shipping_rates' => ['module' => 'shipping', 'group' => 'delivery', 'label' => ['Delivery charges', 'ডেলিভারি চার্জ'],
                'sql' => 'SELECT z.name AS zone, r.service, r.name, r.name_bn, r.min_weight_grams, r.max_weight_grams, r.min_order_amount, r.rate, r.extra_per_kg, r.free_shipping_threshold, r.cod_charge_percent, r.est_days_min, r.est_days_max, r.is_active
                            FROM shipping_rates r JOIN shipping_zones z ON z.id = r.zone_id ORDER BY z.sort_order, r.id'],
            'couriers'   => ['module' => 'couriers', 'group' => 'delivery', 'label' => ['Couriers (without API keys)', 'কুরিয়ার (API কী ছাড়া)'], 'url' => 'admin/couriers',
                'sql' => 'SELECT id, name, code, phone, tracking_url_template, is_active FROM couriers ORDER BY id'],
            'locations'  => ['module' => 'locations', 'group' => 'delivery', 'label' => ['Locations (districts, upazilas)', 'লোকেশন (জেলা, উপজেলা)'], 'url' => 'admin/locations',
                'sql' => 'SELECT l.id, l.type, l.name_en, l.name_bn, p.name_en AS parent, l.postcode, z.name AS delivery_zone, l.is_active
                            FROM locations l LEFT JOIN locations p ON p.id = l.parent_id LEFT JOIN shipping_zones z ON z.id = l.shipping_zone_id ORDER BY COALESCE(p.name_en, l.name_en), l.parent_id IS NOT NULL, l.name_en'],

            /* ---------- money ---------- */
            'reports'    => ['module' => 'reports', 'group' => 'money', 'label' => ['Reports (sales, products, sellers, stock ...)', 'রিপোর্ট (বিক্রয়, পণ্য, ভেন্ডর, স্টক ...)'], 'own' => ['page' => 'admin/reports']],
            'accounting' => ['module' => 'accounting', 'group' => 'money', 'label' => ['Accounting entries & ledgers', 'হিসাবের এন্ট্রি ও লেজার'], 'own' => ['page' => 'admin/accounting']],
            'fin_reports' => ['module' => 'fin_reports', 'group' => 'money', 'label' => ['Financial reports', 'আর্থিক রিপোর্ট'], 'own' => ['page' => 'admin/finance/reports']],
            'expenses'   => ['module' => 'expenses', 'group' => 'money', 'label' => ['Business expenses', 'ব্যবসার খরচ'], 'url' => 'admin/finance/expenses', 'own' => ['import' => 'admin/finance/expenses/import'],
                'sql' => "SELECT e.entry_no, e.entry_date, c.name_en AS category, e.title, e.amount, e.status, e.payment_method, a.name AS account, e.paid_to, e.reference, e.description, e.notes, " . sprintf($u, 'e.created_by') . " AS created_by, e.created_at
                            FROM account_entries e LEFT JOIN account_categories c ON c.id = e.category_id LEFT JOIN fin_accounts a ON a.id = e.account_id
                           WHERE e.type = 'expense' AND e.deleted_at IS NULL ORDER BY e.entry_date DESC, e.id DESC"],
            'investors'  => ['module' => 'investors', 'group' => 'money', 'label' => ['Investors', 'বিনিয়োগকারী'], 'url' => 'admin/finance/investors',
                'sql' => 'SELECT id, name, phone, email, address, notes, is_active FROM fin_investors ORDER BY name',
                'import' => ['table' => 'fin_investors', 'match' => ['name'], 'cols' => ['name', 'phone', 'email', 'address', 'notes', 'is_active'], 'required' => ['name'], 'stamp' => 'created_by']],
            'investments' => ['module' => 'investments', 'group' => 'money', 'label' => ['Investments', 'বিনিয়োগ'], 'url' => 'admin/finance/investments',
                'sql' => 'SELECT i.investment_no, n.name AS investor, i.kind, i.amount, i.invest_date, i.payment_method, a.name AS account, i.reference, i.purpose, i.notes, i.status, i.created_at
                            FROM fin_investments i LEFT JOIN fin_investors n ON n.id = i.investor_id LEFT JOIN fin_accounts a ON a.id = i.account_id ORDER BY i.invest_date DESC, i.id DESC'],
            'cod_collections' => ['module' => 'cod_collections', 'group' => 'money', 'label' => ['COD collections', 'COD টাকা সংগ্রহ'], 'url' => 'admin/finance/cod',
                'sql' => 'SELECT c.id, o.order_no, k.name AS courier, c.delivery_person, c.cod_amount, c.collected_amount, c.courier_fee, c.handover_amount, c.status, c.holder_type, c.holder_name, c.collected_at, c.submitted_at, c.payment_method, c.reference, c.deposited_at, c.reconciled_at, c.notes
                            FROM fin_cod_collections c LEFT JOIN orders o ON o.id = c.order_id LEFT JOIN couriers k ON k.id = c.courier_id ORDER BY c.id DESC'],
            'fin_accounts' => ['module' => 'fin_accounts', 'group' => 'money', 'label' => ['Cash & bank accounts', 'ক্যাশ ও ব্যাংক হিসাব'], 'url' => 'admin/finance/accounts',
                'sql' => 'SELECT id, name, type, account_no, bank_name, branch, opening_balance, opening_date, note, is_active FROM fin_accounts ORDER BY id'],
            'fin_transactions' => ['module' => 'fin_accounts', 'group' => 'money', 'label' => ['Cash & bank transactions', 'ক্যাশ ও ব্যাংক লেনদেন'],
                'sql' => 'SELECT t.txn_no, t.txn_date, t.type, t.purpose, t.amount, t.method, f.name AS from_account, x.name AS to_account, t.reference, t.source_type, t.status, t.notes, t.created_at
                            FROM fin_transactions t LEFT JOIN fin_accounts f ON f.id = t.from_account_id LEFT JOIN fin_accounts x ON x.id = t.to_account_id ORDER BY t.txn_date DESC, t.id DESC'],

            /* ---------- content ---------- */
            'pages'      => ['module' => 'pages', 'group' => 'content', 'label' => ['Pages', 'পেজ'], 'url' => 'admin/pages',
                'sql' => 'SELECT id, slug, title_en, title_bn, content_en, content_bn, meta_title, meta_title_bn, meta_description, meta_description_bn, show_in_footer, sort_order, is_active FROM pages ORDER BY sort_order, id',
                'import' => ['table' => 'pages', 'match' => ['slug'], 'slug' => ['slug'], 'html' => ['content_en', 'content_bn'],
                    'cols' => ['slug', 'title_en', 'title_bn', 'content_en', 'content_bn', 'meta_title', 'meta_title_bn', 'meta_description', 'meta_description_bn', 'show_in_footer', 'sort_order', 'is_active'],
                    'required' => ['slug', 'title_en']]],
            'blog_posts' => ['module' => 'pages', 'group' => 'content', 'label' => ['Blog articles', 'ব্লগ আর্টিকেল'], 'url' => 'admin/blog',
                'sql' => 'SELECT id, slug, title_en, title_bn, excerpt_en, excerpt_bn, content_en, content_bn, category, tags, status, published_at, views, meta_title, meta_title_bn, meta_description, meta_description_bn FROM blog_posts ORDER BY id',
                'import' => ['table' => 'blog_posts', 'match' => ['slug'], 'slug' => ['slug'], 'html' => ['content_en', 'content_bn'],
                    'cols' => ['slug', 'title_en', 'title_bn', 'excerpt_en', 'excerpt_bn', 'content_en', 'content_bn', 'category', 'tags', 'status', 'published_at', 'meta_title', 'meta_title_bn', 'meta_description', 'meta_description_bn'],
                    'required' => ['slug', 'title_en'], 'stamp' => 'author_id']],
            'faqs'       => ['module' => 'pages', 'group' => 'content', 'label' => ['FAQs', 'সাধারণ প্রশ্ন (FAQ)'], 'url' => 'admin/faqs',
                'sql' => 'SELECT id, category, question_en, question_bn, answer_en, answer_bn, sort_order, is_active FROM faqs ORDER BY category, sort_order, id',
                'import' => ['table' => 'faqs', 'match' => ['question_en'], 'cols' => ['category', 'question_en', 'question_bn', 'answer_en', 'answer_bn', 'sort_order', 'is_active'], 'required' => ['question_en', 'answer_en']]],
            'banners'    => ['module' => 'banners', 'group' => 'content', 'label' => ['Banners', 'ব্যানার'], 'url' => 'admin/banners',
                'sql' => "SELECT b.id, b.position, s.name AS slider, b.title, b.title_bn, b.subtitle, b.subtitle_bn, b.image, b.image_mobile, b.link_url, b.button_text, b.lang, b.sort_order, b.starts_at, b.ends_at, b.is_active
                            FROM banners b LEFT JOIN sliders s ON s.id = b.slider_id ORDER BY b.position, b.sort_order, b.id"],
            'popups'     => ['module' => 'banners', 'group' => 'content', 'label' => ['Popups & age check', 'পপআপ ও বয়স যাচাই'], 'url' => 'admin/popups',
                'sql' => 'SELECT id, name, type, title, title_bn, body, body_bn, image, link_url, button_text, button_text_bn, min_age, remember_days, layout, size, animation, show_on, category_ids, paths, trigger_type, trigger_value, frequency, device, lang, sort_order, starts_at, ends_at, is_active FROM popups ORDER BY id',
                'import' => ['table' => 'popups', 'match' => ['name'],
                    'cols' => ['name', 'type', 'title', 'title_bn', 'body', 'body_bn', 'link_url', 'button_text', 'button_text_bn', 'min_age', 'remember_days', 'layout', 'size', 'animation', 'show_on', 'paths', 'trigger_type', 'trigger_value', 'frequency', 'device', 'lang', 'sort_order', 'starts_at', 'ends_at', 'is_active'],
                    'required' => ['name', 'type'], 'link' => ['link_url']]],
            'store_sections' => ['module' => 'store_sections', 'group' => 'content', 'label' => ['Store sections', 'স্টোর সেকশন'], 'url' => 'admin/store-sections',
                'sql' => 'SELECT id, slug, title_en, title_bn, source, ref_id, icon, max_items, sort_order, is_active FROM store_sections ORDER BY sort_order, id'],
            'menus'      => ['module' => 'appearance', 'group' => 'content', 'label' => ['Menus (header, footer)', 'মেনু (হেডার, ফুটার)'], 'url' => 'admin/appearance',
                'sql' => 'SELECT id, location, label_en, label_bn, url, icon, new_tab, sort_order, is_active FROM menu_items ORDER BY location, sort_order, id'],
            'page_builder' => ['module' => 'page_builder', 'group' => 'content', 'label' => ['Page builder templates', 'পেজ বিল্ডার টেমপ্লেট'], 'own' => ['page' => 'admin/page-builder/templates']],

            /* ---------- system ---------- */
            'employees'  => ['module' => 'employees', 'group' => 'system', 'label' => ['Employees', 'কর্মী'], 'own' => ['export' => 'admin/employees/export']],
            'roles'      => ['module' => 'roles', 'group' => 'system', 'label' => ['Roles & permissions', 'রোল ও পারমিশন'], 'url' => 'admin/roles',
                'sql' => "SELECT r.id, r.name, r.name_bn, r.slug, r.description, r.is_system,
                                 (SELECT COUNT(*) FROM users u WHERE u.role_id = r.id AND u.deleted_at IS NULL) AS users,
                                 (SELECT GROUP_CONCAT(p.`key` ORDER BY p.`key` SEPARATOR ' ') FROM role_permissions rp JOIN permissions p ON p.id = rp.permission_id WHERE rp.role_id = r.id) AS permissions
                            FROM roles r ORDER BY r.id"],
            'audit_logs' => ['module' => 'audit_logs', 'group' => 'system', 'label' => ['Audit log', 'অডিট লগ'], 'own' => ['export' => 'admin/audit-logs/export']],
            'email_templates' => ['module' => 'settings', 'group' => 'system', 'label' => ['Email templates', 'ইমেইল টেমপ্লেট'], 'url' => 'admin/settings/email-templates',
                'sql' => 'SELECT event_key, subject_en, subject_bn, body_en, body_bn, button_en, button_bn, updated_at FROM email_templates ORDER BY event_key'],
            'settings'   => ['module' => 'settings', 'group' => 'system', 'label' => ['Settings (without passwords and API keys)', 'সেটিংস (পাসওয়ার্ড ও API কী ছাড়া)'], 'url' => 'admin/settings',
                'sql' => 'SELECT `group`, `key`, `value`, `type`, updated_at FROM settings ORDER BY `group`, `key`'],
            'backup'     => ['module' => 'settings', 'group' => 'system', 'label' => ['Whole database (backup & restore)', 'পুরো ডেটাবেস (ব্যাকআপ ও রিস্টোর)'], 'own' => ['page' => 'admin/settings/backup'], 'perm' => 'settings.backup'],
        ];
        return $sets;
    }

    public const GROUPS = ['catalog', 'sales', 'sellers', 'marketing', 'delivery', 'money', 'content', 'system'];

    public static function get(string $key): ?array
    {
        return self::sets()[$key] ?? null;
    }

    public static function label(array $set): string
    {
        return lang() === 'bn' ? $set['label'][1] : $set['label'][0];
    }

    public static function canExport(array $set): bool
    {
        return can($set['perm'] ?? ($set['module'] . '.export|' . $set['module'] . '.view'));
    }

    public static function canImport(array $set): bool
    {
        return isset($set['import']) && can($set['module'] . '.create|' . $set['module'] . '.edit');
    }

    /** The set whose list page is this admin path (for the export button on that page), with its key. */
    /**
     * Where a data set's import page lives: inside its own module (admin/coupons/import), else the data centre.
     * @return array{import:string, template:string, export:string}
     */
    public static function links(string $key): array
    {
        $set = self::get($key) ?? [];
        $own = $set['own'] ?? [];
        $base = isset($set['url'], $set['import']) ? $set['url'] : 'admin/data/' . $key;
        return [
            'import'   => isset($set['import']) ? $base . '/import' : ($own['import'] ?? ''),
            'template' => isset($set['import']) ? $base . ($base === 'admin/data/' . $key ? '/template' : '/import-template') : '',
            'export'   => isset($set['sql']) ? 'admin/data/' . $key . '/export' : ($own['export'] ?? ''),
        ];
    }

    /** Data sets whose import page sits inside their module: key => path under /admin (e.g. 'coupons'). */
    public static function moduleImports(): array
    {
        $out = [];
        foreach (self::sets() as $key => $set) {
            if (isset($set['import'], $set['url']) && str_starts_with($set['url'], 'admin/')) {
                $out[$key] = substr($set['url'], 6);
            }
        }
        return $out;
    }

    public static function forPath(string $path): ?array
    {
        foreach (self::sets() as $key => $set) {
            if (($set['url'] ?? null) === $path && isset($set['sql'])) {
                return ['key' => $key] + $set;
            }
        }
        return null;
    }

    /* ---------------- export ---------------- */

    /** @return array{0: string[], 1: array<int, array>} header, rows */
    public static function rows(string $key): array
    {
        $set = self::get($key);
        if (!$set || !isset($set['sql'])) {
            return [[], []];
        }
        $rows = Database::getInstance()->fetchAll($set['sql'] . ' LIMIT ' . self::MAX_ROWS);
        if ($key === 'settings') {
            foreach ($rows as &$r) {
                if (preg_match(self::SECRET_SETTING, (string) $r['key']) && (string) $r['value'] !== '') {
                    $r['value'] = '(hidden)';
                }
            }
            unset($r);
        }
        if ($rows) {
            return [array_keys($rows[0]), array_map('array_values', $rows)];
        }
        // empty table: still give the header row
        $st = Database::getInstance()->query($set['sql'] . ' LIMIT 0');
        $header = [];
        for ($i = 0; $i < $st->columnCount(); $i++) {
            $header[] = (string) ($st->getColumnMeta($i)['name'] ?? 'col' . $i);
        }
        return [$header, []];
    }

    /* ---------------- import ---------------- */

    /** column => rule for an importable set, worked out from the table itself. */
    public static function rules(array $set): array
    {
        $imp = $set['import'];
        $types = [];
        foreach (Database::getInstance()->fetchAll('SHOW COLUMNS FROM `' . $imp['table'] . '`') as $c) {
            $types[$c['Field']] = strtolower((string) $c['Type']);
        }
        $rules = [];
        foreach ($imp['cols'] as $col) {
            $t = $types[$col] ?? 'varchar(255)';
            if (in_array($col, $imp['html'] ?? [], true)) {
                $rules[$col] = 'html';
            } elseif (in_array($col, $imp['slug'] ?? [], true)) {
                $rules[$col] = 'slug';
            } elseif (in_array($col, $imp['link'] ?? [], true)) {
                $rules[$col] = 'link';
            } elseif ($col === 'email') {
                $rules[$col] = 'email';
            } elseif (preg_match('/^enum\((.+)\)$/', $t, $m)) {
                $rules[$col] = 'enum:' . str_replace("'", '', $m[1]);
            } elseif (str_starts_with($t, 'tinyint(1)')) {
                $rules[$col] = 'bool';
            } elseif (preg_match('/^(tiny|small|medium|big)?int/', $t)) {
                $rules[$col] = 'int';
            } elseif (preg_match('/^decimal\((\d+),(\d+)\)/', $t, $m)) {
                $rules[$col] = 'decimal';
            } elseif (str_starts_with($t, 'datetime') || str_starts_with($t, 'timestamp')) {
                $rules[$col] = 'datetime';
            } elseif (str_starts_with($t, 'date')) {
                $rules[$col] = 'date';
            } elseif (preg_match('/^(var)?char\((\d+)\)/', $t, $m)) {
                $rules[$col] = 'text:' . $m[2];
            } else {
                $rules[$col] = 'text:60000';
            }
        }
        return $rules;
    }

    /** Example row for the template: the first existing record, else empty cells. */
    public static function template(array $set): array
    {
        $cols = $set['import']['cols'];
        $row = Database::getInstance()->fetch('SELECT `' . implode('`, `', $cols) . '` FROM `' . $set['import']['table'] . '` ORDER BY id LIMIT 1');
        return [$cols, $row ? [array_values($row)] : []];
    }

    public static function validateUpload(array $f): ?string
    {
        if (in_array($f['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) || $f['size'] > self::IMPORT_MAX_BYTES) {
            return __('import_file_too_large', ['mb' => self::IMPORT_MAX_BYTES / 1048576]);
        }
        if ($f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) {
            return __('upload_failed', ['name' => basename($f['name'])]);
        }
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']) ?: '';
        $okMime = str_starts_with($mime, 'text/') || in_array($mime, ['application/csv', 'application/vnd.ms-excel', 'application/octet-stream'], true);
        if (!in_array(strtolower(pathinfo($f['name'], PATHINFO_EXTENSION)), ['csv', 'txt'], true) || !$okMime) {
            return __('import_not_csv');
        }
        return (int) $f['size'] === 0 ? __('import_empty') : null;
    }

    /**
     * @param array $o dry_run, update_existing, can_create, can_edit
     * @return array{fatal:?string, errors:array, errors_total:int, warnings:array, total:int, created:int, updated:int, skipped:int, dry_run:bool}
     */
    public static function import(string $key, string $path, array $o): array
    {
        $res = ['fatal' => null, 'errors' => [], 'errors_total' => 0, 'warnings' => [], 'total' => 0, 'created' => 0, 'updated' => 0, 'skipped' => 0, 'dry_run' => !empty($o['dry_run'])];
        $set = self::get($key);
        if (!$set || !isset($set['import'])) {
            return ['fatal' => __('import_db_error')] + $res;
        }
        $imp = $set['import'];
        $rules = self::rules($set);
        [$rows, $fatal, $warnings] = self::read($path, array_keys($rules));
        $res['warnings'] = $warnings;
        if ($fatal) {
            return ['fatal' => $fatal] + $res;
        }
        $res['total'] = count($rows);
        $db = Database::getInstance();
        $match = $imp['match'];
        $keyOf = static fn(array $r): string => mb_strtolower(implode('|', array_map(static fn($c) => trim((string) ($r[$c] ?? '')), $match)));
        $existing = [];
        foreach ($db->fetchAll('SELECT id, `' . implode('`, `', $match) . '` FROM `' . $imp['table'] . '`') as $e) {
            $existing[$keyOf($e)] = (int) $e['id'];
        }
        $errors = [];
        $total = 0;
        $err = static function (int $line, string $field, string $msg) use (&$errors, &$total): void {
            $total++;
            if (count($errors) < self::MAX_ERRORS) {
                $errors[] = ['line' => $line, 'field' => $field, 'message' => $msg];
            }
        };
        $plan = [];
        $seen = [];
        foreach ($rows as [$line, $r]) {
            $data = [];
            $ok = true;
            foreach ($rules as $col => $rule) {
                if (!array_key_exists($col, $r)) {
                    continue;
                }
                $v = $r[$col];
                if (in_array($col, $imp['upper'] ?? [], true)) {
                    $v = mb_strtoupper($v);
                }
                $v = self::check($rule, $v, $problem);
                if ($problem !== null) {
                    $err($line, $col, $problem);
                    $ok = false;
                } elseif ($v !== null) {
                    $data[$col] = $v;
                }
            }
            foreach ($match as $m) {
                if (!isset($data[$m])) {
                    $err($line, $m, __('v_required'));
                    $ok = false;
                }
            }
            if (!$ok) {
                continue;
            }
            $k = $keyOf($data);
            if (isset($seen[$k])) {
                $err($line, $match[0], __('limp_dup_in_file', ['line' => num($seen[$k])]));
                continue;
            }
            $seen[$k] = $line;
            if (isset($existing[$k])) {
                if (empty($o['update_existing'])) {
                    $res['skipped']++;
                } elseif (empty($o['can_edit'])) {
                    $err($line, $match[0], __('limp_no_edit'));
                } else {
                    $res['updated']++;
                    $plan[] = [$existing[$k], array_diff_key($data, array_flip($match))];
                }
                continue;
            }
            if (empty($o['can_create'])) {
                $err($line, $match[0], __('limp_no_create'));
                continue;
            }
            $missing = array_diff($imp['required'] ?? [], array_keys($data));
            if ($missing) {
                $err($line, (string) reset($missing), __('v_required'));
                continue;
            }
            if (isset($data['starts_at'], $data['ends_at']) && $data['ends_at'] <= $data['starts_at']) {
                $err($line, 'ends_at', __('v_end_after_start'));
                continue;
            }
            if (!empty($imp['stamp'])) {
                $data[$imp['stamp']] = Auth::id();
            }
            $res['created']++;
            $plan[] = [0, $data];
        }
        if ($errors) {
            return ['errors' => $errors, 'errors_total' => $total] + $res;
        }
        if ($res['dry_run']) {
            return $res;
        }
        try {
            $db->transaction(static function (Database $db) use ($plan, $imp): void {
                foreach ($plan as [$id, $data]) {
                    if ($id) {
                        if ($data) {
                            $db->update($imp['table'], $data, 'id = :_id', ['_id' => $id]);
                        }
                    } else {
                        $db->insert($imp['table'], $data);
                    }
                }
            });
        } catch (Throwable $e) {
            error_log('[data-import ' . $key . '] ' . $e->getMessage());
            return ['fatal' => __('import_db_error')] + $res;
        }
        return $res;
    }

    /** One cell → database value (null = empty cell, keep / default). $problem is set when the value is not acceptable. */
    private static function check(string $rule, string $v, ?string &$problem): mixed
    {
        $problem = null;
        if ($v === '') {
            return null;
        }
        [$type, $arg] = array_pad(explode(':', $rule, 2), 2, '');
        switch ($type) {
            case 'text':
                if (mb_strlen($v) > (int) $arg) {
                    $problem = __('v_max', ['n' => num((int) $arg)]);
                }
                return $v;
            case 'html':
                return Html::clean(mb_substr($v, 0, 200000));
            case 'slug':
                $s = Helpers::slugify($v);
                if (mb_strlen($s) > 180) {
                    $problem = __('limp_bad_slug');
                }
                return $s;
            case 'link':
                if (str_starts_with(strtolower($v), 'javascript:') || mb_strlen($v) > 255
                    || (!preg_match('/^https?:\/\/[^\s<>"]+$/i', $v) && !preg_match('/^\/?[A-Za-z0-9\-._~\/?&=%+#]*$/', $v))) {
                    $problem = __('v_banner_link');
                }
                return $v;
            case 'enum':
                $allowed = explode(',', $arg);
                if (!in_array(strtolower($v), $allowed, true)) {
                    $problem = __('import_allowed', ['list' => implode(', ', $allowed)]);
                }
                return strtolower($v);
            case 'bool':
                $l = strtolower($v);
                if (in_array($l, ['1', 'yes', 'y', 'true', 'active'], true)) {
                    return 1;
                }
                if (in_array($l, ['0', 'no', 'n', 'false', 'inactive'], true)) {
                    return 0;
                }
                $problem = __('import_bool');
                return null;
            case 'int':
                if (!preg_match('/^\d{1,9}$/', $v)) {
                    $problem = __('limp_bad_number');
                }
                return (int) $v;
            case 'decimal':
                $n = str_replace(',', '', $v);
                if (!is_numeric($n) || (float) $n < 0 || (float) $n > 99999999) {
                    $problem = __('dx_bad_amount');
                }
                return number_format((float) $n, 2, '.', '');
            case 'email':
                if (!filter_var($v, FILTER_VALIDATE_EMAIL) || mb_strlen($v) > 191) {
                    $problem = __('limp_bad_email');
                }
                return $v;
            case 'date':
            case 'datetime':
                $ts = strtotime($v);
                if ($ts === false || !preg_match('/^\d{4}-\d{2}-\d{2}|^\d{1,2}[\/.-]\d{1,2}[\/.-]\d{4}/', $v)) {
                    $problem = __('dx_bad_date');
                    return null;
                }
                return date($type === 'date' ? 'Y-m-d' : 'Y-m-d H:i:s', $ts);
        }
        return $v;
    }

    /** @return array{0: array<int, array{0:int, 1:array}>, 1: ?string, 2: string[]} rows, fatal, warnings */
    private static function read(string $path, array $known): array
    {
        $warnings = [];
        $content = (string) preg_replace('/^\xEF\xBB\xBF/', '', (string) file_get_contents($path));
        if (!mb_check_encoding($content, 'UTF-8')) {
            $content = mb_convert_encoding($content, 'UTF-8', 'Windows-1252');
            $warnings[] = __('import_encoding_converted');
        }
        if (trim($content) === '') {
            return [[], __('import_empty'), $warnings];
        }
        $first = (string) strtok($content, "\r\n");
        $delims = [',' => substr_count($first, ','), ';' => substr_count($first, ';'), "\t" => substr_count($first, "\t")];
        arsort($delims);
        $delim = (string) array_key_first($delims);
        $h = fopen('php://temp', 'r+');
        fwrite($h, $content);
        rewind($h);
        $header = [];
        $skipped = [];
        foreach (fgetcsv($h, 0, $delim) ?: [] as $i => $col) {
            $k = strtolower(trim((string) preg_replace('/\s+/', '_', trim((string) $col))));
            if (in_array($k, $known, true)) {
                if (in_array($k, $header, true)) {
                    return [[], __('import_duplicate_column', ['col' => $k]), $warnings];
                }
                $header[$i] = $k;
            } elseif ($k !== '' && $k !== 'id') {
                $skipped[] = mb_substr((string) $col, 0, 40);
            }
        }
        if ($skipped) {
            $warnings[] = __('dx_cols_skipped', ['list' => implode(', ', array_slice($skipped, 0, 12))]);
        }
        if (!$header) {
            return [[], __('dx_no_known_columns'), $warnings];
        }
        $rows = [];
        $line = 1;
        while (($cells = fgetcsv($h, 0, $delim)) !== false) {
            $line++;
            if ($cells === [null] || implode('', array_map('trim', array_map('strval', $cells))) === '') {
                continue;
            }
            if (count($rows) >= self::IMPORT_MAX_ROWS) {
                return [[], __('import_too_many_rows', ['n' => num(self::IMPORT_MAX_ROWS)]), $warnings];
            }
            $row = [];
            foreach ($header as $i => $k) {
                $v = trim((string) ($cells[$i] ?? ''));
                if (strlen($v) > 1 && $v[0] === "'" && in_array($v[1], ['=', '+', '-', '@'], true)) {
                    $v = substr($v, 1);
                }
                $row[$k] = $v;
            }
            $rows[] = [$line, $row];
        }
        fclose($h);
        return $rows ? [$rows, null, $warnings] : [[], __('import_no_rows'), $warnings];
    }
}
