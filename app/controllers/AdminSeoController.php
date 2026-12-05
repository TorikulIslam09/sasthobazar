<?php
declare(strict_types=1);

/** Admin → Settings → SEO titles & descriptions: how many items have them, write the missing ones (or rewrite all). */
class AdminSeoController extends Controller
{
    public function index(): void
    {
        // a few examples, so the admin sees what the writer makes (current saved text, or what would be written)
        $samples = [];
        $saved = static function (array $row, string $l, array $gen): array { // saved text wins, like on the shop
            $sfx = $l === 'bn' ? '_bn' : '';
            return [trim((string) ($row['meta_title' . $sfx] ?? '')) ?: $gen[0], trim((string) ($row['meta_description' . $sfx] ?? '')) ?: $gen[1]];
        };
        $p = $this->db->fetch(
            "SELECT p.*, b.name AS brand_name, b.name_bn AS brand_name_bn, c.name_en AS cat_en, c.name_bn AS cat_bn
               FROM products p LEFT JOIN brands b ON b.id = p.brand_id LEFT JOIN categories c ON c.id = p.category_id
              WHERE p.deleted_at IS NULL AND p.status = 'active' ORDER BY p.id DESC LIMIT 1"
        );
        if ($p) {
            $samples[] = ['products', Storefront::name($p), $saved($p, 'en', Seo::product($p, 'en')), $saved($p, 'bn', Seo::product($p, 'bn'))];
        }
        if ($c = $this->db->fetch('SELECT * FROM categories WHERE parent_id IS NOT NULL ORDER BY id LIMIT 1') ?: $this->db->fetch('SELECT * FROM categories ORDER BY id LIMIT 1')) {
            $samples[] = ['categories', Category::label($c), $saved($c, 'en', Seo::category($c, 'en')), $saved($c, 'bn', Seo::category($c, 'bn'))];
        }
        if ($b = $this->db->fetch('SELECT * FROM brands ORDER BY id LIMIT 1')) {
            $samples[] = ['brands', Brand::label($b), $saved($b, 'en', Seo::brand($b, 'en')), $saved($b, 'bn', Seo::brand($b, 'bn'))];
        }
        $this->view('admin/settings/seo', [
            'title'   => __('seo_tool_title'),
            'stats'   => Seo::stats(),
            'samples' => $samples,
        ], 'admin');
    }

    public function write(): void
    {
        $type = Helpers::str('type');
        $overwrite = Helpers::str('mode') === 'all';
        $types = $type === 'all' ? Seo::TYPES : (in_array($type, Seo::TYPES, true) ? [$type] : []);
        if (!$types) {
            flash('error', __('form_has_errors'));
            redirect('admin/settings/seo');
        }
        @set_time_limit(300);
        $n = 0;
        foreach ($types as $t) {
            $n += Seo::write($t, $overwrite);
        }
        flash('success', __('seo_written', ['n' => num($n)]));
        redirect('admin/settings/seo');
    }
}
