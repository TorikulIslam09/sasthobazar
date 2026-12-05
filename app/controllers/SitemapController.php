<?php
declare(strict_types=1);

/**
 * GET /sitemap.xml - every public page for Google / Bing: home, store, product listing, categories, brands,
 * sellers, products (only ones customers can buy), information pages and blog posts.
 * Submit https://YOUR-DOMAIN/sitemap.xml in Google Search Console.
 */
class SitemapController extends Controller
{
    public function index(): void
    {
        $urls = [];
        $add = static function (string $path, ?string $changed = null, string $freq = 'weekly', string $prio = '0.5') use (&$urls): void {
            $urls[] = [Helpers::absoluteUrl(url($path)), $changed ? date('Y-m-d', strtotime($changed)) : null, $freq, $prio];
        };
        $add('', null, 'daily', '1.0');
        $add('store', null, 'daily', '0.9');
        $add('products', null, 'daily', '0.8');
        $add('offers', null, 'daily', '0.7');
        $add('brands', null, 'weekly', '0.5');
        foreach ($this->db->fetchAll('SELECT slug, updated_at FROM categories WHERE is_active = 1 ORDER BY sort_order, id') as $r) {
            $add('category/' . rawurlencode($r['slug']), $r['updated_at'], 'daily', '0.8');
        }
        foreach ($this->db->fetchAll('SELECT slug FROM brands WHERE is_active = 1') as $r) {
            $add('brand/' . rawurlencode($r['slug']), null, 'weekly', '0.5');
        }
        foreach ($this->db->fetchAll("SELECT slug FROM vendors WHERE status = 'approved' AND deleted_at IS NULL") as $r) {
            $add('seller/' . rawurlencode($r['slug']), null, 'weekly', '0.4');
        }
        foreach ($this->db->fetchAll(
            "SELECT p.slug, COALESCE(p.updated_at, p.created_at) AS changed
               FROM products p LEFT JOIN vendors v ON v.id = p.vendor_id LEFT JOIN categories c ON c.id = p.category_id
              WHERE p.status = 'active' AND p.deleted_at IS NULL
                AND (p.vendor_id IS NULL OR (v.status = 'approved' AND v.deleted_at IS NULL))
                AND (p.category_id IS NULL OR c.is_active = 1)
           ORDER BY p.id DESC LIMIT 45000"
        ) as $r) {
            $add('product/' . rawurlencode($r['slug']), $r['changed'], 'weekly', '0.7');
        }
        foreach ($this->db->fetchAll('SELECT slug, updated_at FROM pages WHERE is_active = 1') as $r) {
            $add('page/' . rawurlencode($r['slug']), $r['updated_at'], 'monthly', '0.3');
        }
        try {
            foreach ($this->db->fetchAll("SELECT slug, updated_at FROM blog_posts WHERE status = 'published'") as $r) {
                $add('blog/' . rawurlencode($r['slug']), $r['updated_at'], 'monthly', '0.4');
            }
        } catch (Throwable) {
            // no blog table
        }
        header('Content-Type: application/xml; charset=UTF-8');
        header('X-Robots-Tag: noindex'); // the sitemap itself is not a page to show in results
        $x = static fn(string $v) => htmlspecialchars($v, ENT_XML1 | ENT_QUOTES, 'UTF-8');
        echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
        foreach ($urls as [$loc, $mod, $freq, $prio]) {
            echo '<url><loc>' . $x($loc) . '</loc>' . ($mod ? '<lastmod>' . $mod . '</lastmod>' : '') . '<changefreq>' . $freq . '</changefreq><priority>' . $prio . '</priority></url>' . "\n";
        }
        echo '</urlset>';
    }
}
