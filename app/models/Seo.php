<?php
declare(strict_types=1);

/**
 * SEO titles + meta descriptions, in English and Bangla, for products, categories, brands, pages and blog posts.
 *
 * - Written from the item's own data (name, strength, form, generic, brand, category, product counts, ...).
 * - Titles: the best wording that fits TITLE_MAX characters (the layout adds " | Site name" after it).
 * - Descriptions: whole sentences up to DESC_MAX characters; the least important sentence is dropped first.
 * - Saved text (meta_title / meta_title_bn ...) always wins; an empty field is written on the fly (for*()),
 *   and Settings → SEO titles & descriptions saves them for every item at once (write()).
 */
final class Seo
{
    public const TITLE_MAX = 50;      // + " | SasthoBazar" ≈ 65 characters, what Google shows
    public const TITLE_MAX_BN = 55;   // Bangla vowel signs take little space
    public const DESC_MAX = 158;
    public const TYPES = ['products', 'categories', 'brands', 'pages', 'blog_posts'];

    private const FORMS_BN = [
        'tablet' => 'ট্যাবলেট', 'chewable tablet' => 'চুষে খাওয়ার ট্যাবলেট', 'effervescent tablet' => 'ইফারভেসেন্ট ট্যাবলেট',
        'capsule' => 'ক্যাপসুল', 'syrup' => 'সিরাপ', 'suspension' => 'সাসপেনশন', 'drops' => 'ড্রপস', 'nasal drops' => 'নাকের ড্রপ',
        'cream' => 'ক্রিম', 'ointment' => 'মলম', 'gel' => 'জেল', 'lotion' => 'লোশন', 'solution' => 'সলিউশন', 'liquid' => 'লিকুইড',
        'powder' => 'পাউডার', 'inhaler' => 'ইনহেলার', 'injection' => 'ইনজেকশন', 'shampoo' => 'শ্যাম্পু', 'soap' => 'সাবান',
        'oil' => 'তেল', 'serum' => 'সিরাম', 'paste' => 'পেস্ট', 'spray' => 'স্প্রে',
    ];

    /* ======================================================================
     * Storefront: [title, description] for the current language
     * ====================================================================== */

    public static function forProduct(array $p): array
    {
        return self::pick($p, static fn(string $l) => self::product(self::productData($p), $l));
    }

    public static function forCategory(array $c): array
    {
        return self::pick($c, static fn(string $l) => self::category($c, $l));
    }

    public static function forBrand(array $b): array
    {
        return self::pick($b, static fn(string $l) => self::brand($b, $l));
    }

    public static function forPage(array $p): array
    {
        return self::pick($p, static fn(string $l) => self::page($p, $l));
    }

    public static function forPost(array $p): array
    {
        return self::pick($p, static fn(string $l) => self::post($p, $l));
    }

    /** Pages without their own row: home, products, store, offers, brands, blog, faq ... */
    public static function forStatic(string $key): array
    {
        $bn = lang() === 'bn';
        if ($key === 'home' && !$bn) { // Settings → General / SEO (English)
            $t = trim((string) setting('meta_title', ''));
            $d = trim((string) setting('meta_description', ''));
            return [$t !== '' ? $t : __('seo_home_title', ['site' => self::site('en')]), $d !== '' ? $d : __('seo_home_desc', ['site' => self::site('en')])];
        }
        return [__('seo_' . $key . '_title', ['site' => self::site(lang())]), __('seo_' . $key . '_desc', ['site' => self::site(lang())])];
    }

    /** Saved text for the current language, or written now. */
    private static function pick(array $row, callable $gen): array
    {
        $bn = lang() === 'bn';
        $t = trim((string) ($row[$bn ? 'meta_title_bn' : 'meta_title'] ?? ''));
        $d = trim((string) ($row[$bn ? 'meta_description_bn' : 'meta_description'] ?? ''));
        if ($t === '' || $d === '') {
            try {
                [$gt, $gd] = $gen(lang());
            } catch (Throwable $e) {
                error_log('[seo] ' . $e->getMessage());
                [$gt, $gd] = ['', ''];
            }
            $t = $t !== '' ? $t : $gt;
            $d = $d !== '' ? $d : $gd;
        }
        return [$t, $d];
    }

    /* ======================================================================
     * Writers (one item, one language) → [title, description]
     * ====================================================================== */

    /** Product row with brand + category names (brand_name, brand_name_bn, cat_en, cat_bn). */
    public static function product(array $p, string $lang): array
    {
        $bn = $lang === 'bn';
        $name = self::productName($p, $lang);
        $generic = self::clean($p['generic_name'] ?? '');
        $brand = self::clean($bn ? (($p['brand_name_bn'] ?? '') ?: ($p['brand_name'] ?? '')) : ($p['brand_name'] ?? ''));
        if ($brand !== '' && (mb_stripos($name, $brand) !== false || mb_stripos($brand, 'generic') !== false)) {
            $brand = ''; // "Himalaya Liv.52" by Himalaya / "Generic" → say nothing
        }
        $isMed = ($p['product_type'] ?? '') === 'medicine';
        $rx = !empty($p['requires_prescription']);
        $pack = self::clean($p['pack_size'] ?? '');
        $cat = self::clean($bn ? (($p['cat_bn'] ?? '') ?: ($p['cat_en'] ?? '')) : ($p['cat_en'] ?? ''));
        $site = self::site($lang);
        $g = $generic !== '' && mb_stripos($name, $generic) === false ? $generic : '';

        if (!$bn) {
            $title = self::fit([
                $g !== '' ? "{$name} ({$g}) Price in Bangladesh" : '',
                "{$name} Price in Bangladesh",
                $g !== '' ? "{$name} ({$g})" : '',
                $name,
            ], self::TITLE_MAX);
            $desc = self::sentences([
                [['Buy ' . $name . ($g !== '' ? " ({$g})" : '') . ($brand !== '' ? " by {$brand}" : '') . ' online in Bangladesh at the best price.',
                  'Buy ' . $name . ($g !== '' ? " ({$g})" : '') . ' online in Bangladesh at the best price.',
                  'Buy ' . $name . ($g !== '' ? " ({$g})" : '') . ' online in Bangladesh.',
                  "Buy {$name} online in Bangladesh at the best price.", "Buy {$name} online in Bangladesh."], 0],
                [$rx ? 'Prescription required.' : '', 1],
                [$pack !== '' ? "Pack: {$pack}." : '', 4],
                [[$isMed ? '100% genuine medicine, fast home delivery & cash on delivery.' : '100% genuine product, fast home delivery & cash on delivery.',
                  'Genuine, fast delivery & cash on delivery.'], 2],
                [!$isMed && $cat !== '' ? "Shop more {$cat} at {$site}." : "Order now from {$site}.", 5],
            ]);
        } else {
            $title = self::fit([
                $g !== '' ? "{$name} ({$g}) – দাম ও বিস্তারিত" : '',
                "{$name} – দাম ও বিস্তারিত",
                $g !== '' ? "{$name} ({$g})" : '',
                "{$name}-এর দাম",
                $name,
            ], self::TITLE_MAX_BN);
            $desc = self::sentences([
                [[$name . ($g !== '' ? " ({$g})" : '') . ' অনলাইনে কিনুন সেরা দামে।', $name . ($g !== '' ? " ({$g})" : '') . ' অনলাইনে কিনুন।', "{$name} অনলাইনে কিনুন সেরা দামে।", "{$name} অনলাইনে কিনুন।"], 0],
                [$brand !== '' ? ($isMed ? "প্রস্তুতকারক: {$brand}।" : "ব্র্যান্ড: {$brand}।") : '', 3],
                [$rx ? 'প্রেসক্রিপশন প্রয়োজন।' : '', 1],
                [[($isMed ? '১০০% আসল ওষুধ' : '১০০% আসল পণ্য') . ', সারা বাংলাদেশে দ্রুত হোম ডেলিভারি ও ক্যাশ অন ডেলিভারি।',
                  ($isMed ? 'আসল ওষুধ' : 'আসল পণ্য') . ', দ্রুত ডেলিভারি ও ক্যাশ অন ডেলিভারি।'], 2],
                [$pack !== '' ? 'প্যাক: ' . self::bnDigits($pack) . '।' : '', 4],
                ["অর্ডার করুন {$site} থেকে।", 5],
            ]);
        }
        return [$title, $desc];
    }

    public static function category(array $c, string $lang): array
    {
        $bn = $lang === 'bn';
        $id = (int) $c['id'];
        $db = Database::getInstance();
        $ids = Category::descendantIds($id) ?: [$id];
        $in = implode(',', array_map('intval', $ids));
        $n = (int) $db->fetchColumn("SELECT COUNT(*) FROM products WHERE deleted_at IS NULL AND status = 'active' AND category_id IN ({$in})");
        $brands = array_map(static fn($r) => self::clean($bn ? ($r['name_bn'] ?: $r['name']) : $r['name']), $db->fetchAll(
            "SELECT b.name, b.name_bn, COUNT(*) AS n FROM products p JOIN brands b ON b.id = p.brand_id
              WHERE p.deleted_at IS NULL AND p.status = 'active' AND p.category_id IN ({$in}) AND b.name NOT LIKE 'Generic%'
           GROUP BY b.id ORDER BY n DESC, b.name LIMIT 3"
        ));
        $kids = array_map(static fn($r) => self::clean($bn ? ($r['name_bn'] ?: $r['name_en']) : $r['name_en']),
            $db->fetchAll('SELECT name_en, name_bn FROM categories WHERE parent_id = :p AND is_active = 1 ORDER BY sort_order, id LIMIT 3', ['p' => $id]));
        $name = self::clean($bn ? (($c['name_bn'] ?? '') ?: $c['name_en']) : $c['name_en']);
        $site = self::site($lang);
        $count = $n >= 10 ? (int) (floor($n / 10) * 10) . '+' : ($n >= 3 ? (string) $n : '');

        if (!$bn) {
            $title = self::fit(["Buy {$name} Online in Bangladesh", "{$name} Online in Bangladesh", "Buy {$name} Online", $name], self::TITLE_MAX);
            $desc = self::sentences([
                [['Shop ' . ($count !== '' ? $count . ' ' : '') . "{$name} products online at {$site}.", "Shop {$name} online at {$site}.", "Shop {$name} online."], 0],
                [$kids ? 'Including ' . self::listEn($kids) . '.' : '', 3],
                [$brands ? 'Top brands: ' . implode(', ', $brands) . '.' : '', 4],
                [['Genuine products at the best price, fast delivery across Bangladesh & cash on delivery.', 'Best price, fast delivery & cash on delivery.'], 1],
            ]);
        } else {
            $title = self::fit(["{$name} অনলাইনে কিনুন সেরা দামে", "{$name} অনলাইনে কিনুন", $name], self::TITLE_MAX_BN);
            $desc = self::sentences([
                [["{$site}-এ {$name}-এর " . ($count !== '' ? self::bnDigits($count) . ' ' : '') . 'পণ্য অনলাইনে কিনুন।', "{$name} অনলাইনে কিনুন।"], 0],
                [$kids ? 'রয়েছে ' . implode(', ', $kids) . ' ও আরও অনেক কিছু।' : '', 3],
                [$brands ? 'জনপ্রিয় ব্র্যান্ড: ' . implode(', ', $brands) . '।' : '', 4],
                [['আসল পণ্য সেরা দামে, সারা বাংলাদেশে দ্রুত হোম ডেলিভারি ও ক্যাশ অন ডেলিভারি।', 'আসল পণ্য, দ্রুত ডেলিভারি ও ক্যাশ অন ডেলিভারি।'], 1],
            ]);
        }
        return [$title, $desc];
    }

    public static function brand(array $b, string $lang): array
    {
        $bn = $lang === 'bn';
        $db = Database::getInstance();
        $stat = $db->fetch(
            "SELECT COUNT(*) AS n, SUM(product_type = 'medicine') AS med FROM products WHERE deleted_at IS NULL AND status = 'active' AND brand_id = :b",
            ['b' => (int) $b['id']]
        ) ?: ['n' => 0, 'med' => 0];
        $n = (int) $stat['n'];
        $med = $n > 0 && (int) $stat['med'] * 2 >= $n;
        $tops = array_map(static fn($r) => trim((string) preg_replace('/\s*\([^)]*\)/u', '', self::clean($bn ? ($r['name_bn'] ?: $r['name_en']) : $r['name_en']))), $db->fetchAll(
            "SELECT name_en, name_bn FROM products WHERE deleted_at IS NULL AND status = 'active' AND brand_id = :b ORDER BY sold_count DESC, views DESC, id LIMIT 3",
            ['b' => (int) $b['id']]
        ));
        $name = self::clean($bn ? (($b['name_bn'] ?? '') ?: $b['name']) : $b['name']);
        $site = self::site($lang);
        $more = $n > 3 ? $n - 3 : 0;

        if (!$bn) {
            $title = self::fit($med
                ? ["{$name} Medicine Price List in Bangladesh", "{$name} Medicines in Bangladesh", "{$name} Medicines", $name]
                : ["{$name} Products Price in Bangladesh", "{$name} Products in Bangladesh", "{$name} Products", $name], self::TITLE_MAX);
            $desc = self::sentences([
                [["Buy genuine {$name} " . ($med ? 'medicines' : 'products') . ' online in Bangladesh.', "Buy genuine {$name} " . ($med ? 'medicines' : 'products') . ' online.'], 0],
                [$tops ? [
                    'Popular: ' . implode(', ', $tops) . ($more >= 3 ? ' and ' . (int) (floor($more / 5) * 5 ?: $more) . '+ more.' : '.'),
                    'Popular: ' . implode(', ', array_slice($tops, 0, 2)) . ($n > 2 ? ' & more.' : '.'),
                    'Popular: ' . $tops[0] . ($n > 1 ? ' & more.' : '.'),
                ] : '', 3],
                [["Best price, fast delivery & cash on delivery from {$site}.", 'Best price, fast delivery & cash on delivery.'], 1],
            ]);
        } else {
            $title = self::fit([$name . ($med ? '-এর ওষুধের দাম' : '-এর পণ্যের দাম'), $name . ($med ? '-এর ওষুধ' : '-এর পণ্য'), $name], self::TITLE_MAX_BN);
            $desc = self::sentences([
                [[$name . '-এর আসল ' . ($med ? 'ওষুধ' : 'পণ্য') . ' অনলাইনে কিনুন।', $name . '-এর ' . ($med ? 'ওষুধ' : 'পণ্য') . ' অনলাইনে কিনুন।'], 0],
                [$tops ? [
                    'জনপ্রিয়: ' . implode(', ', $tops) . ($more >= 3 ? ' সহ আরও ' . self::bnDigits((string) ((int) (floor($more / 5) * 5) ?: $more)) . '+ পণ্য।' : '।'),
                    'জনপ্রিয়: ' . implode(', ', array_slice($tops, 0, 2)) . ($n > 2 ? ' ও আরও অনেক।' : '।'),
                    'জনপ্রিয়: ' . $tops[0] . ($n > 1 ? ' ও আরও অনেক।' : '।'),
                ] : '', 3],
                [["সেরা দাম, দ্রুত ডেলিভারি ও ক্যাশ অন ডেলিভারি — {$site}।", 'সেরা দাম, দ্রুত ডেলিভারি ও ক্যাশ অন ডেলিভারি।'], 1],
            ]);
        }
        return [$title, $desc];
    }

    public static function page(array $p, string $lang): array
    {
        $bn = $lang === 'bn';
        $title = self::clean($bn ? (($p['title_bn'] ?? '') ?: ($p['title_en'] ?? '')) : (($p['title_en'] ?? '') ?: ($p['title_bn'] ?? '')));
        $body = (string) ($bn ? (($p['content_bn'] ?? '') ?: ($p['content_en'] ?? '')) : (($p['content_en'] ?? '') ?: ($p['content_bn'] ?? '')));
        $site = self::site($lang);
        $desc = self::cut(self::clean($body), self::DESC_MAX);
        if (mb_strlen($desc) < 60) {
            $desc = $bn ? "{$title} — {$site}: বাংলাদেশের বিশ্বস্ত অনলাইন ফার্মেসি। আসল ওষুধ ও স্বাস্থ্যপণ্য, দ্রুত হোম ডেলিভারি ও ক্যাশ অন ডেলিভারি।"
                        : "{$title} — {$site}: a trusted online pharmacy in Bangladesh. Genuine medicines & healthcare products with fast home delivery & cash on delivery.";
        } elseif (mb_strlen($desc) < 110) {
            $desc .= $bn ? ' আসল ওষুধ ও স্বাস্থ্যপণ্য, সারা বাংলাদেশে দ্রুত হোম ডেলিভারি।' : ' Genuine medicines & healthcare products, fast home delivery across Bangladesh.';
        }
        return [self::fit([$title], $bn ? self::TITLE_MAX_BN : self::TITLE_MAX), self::cut($desc, self::DESC_MAX)];
    }

    public static function post(array $p, string $lang): array
    {
        $bn = $lang === 'bn';
        $title = self::clean($bn ? (($p['title_bn'] ?? '') ?: ($p['title_en'] ?? '')) : (($p['title_en'] ?? '') ?: ($p['title_bn'] ?? '')));
        $ex = self::clean($bn ? (($p['excerpt_bn'] ?? '') ?: ($p['excerpt_en'] ?? '')) : (($p['excerpt_en'] ?? '') ?: ($p['excerpt_bn'] ?? '')));
        if (mb_strlen($ex) < 60) {
            $ex = self::clean($bn ? (($p['content_bn'] ?? '') ?: ($p['content_en'] ?? '')) : (($p['content_en'] ?? '') ?: ($p['content_bn'] ?? '')));
        }
        return [self::fit([$title], $bn ? self::TITLE_MAX_BN : self::TITLE_MAX), self::cut($ex, self::DESC_MAX)];
    }

    /* ======================================================================
     * Save for every item (Settings → SEO titles & descriptions)
     * ====================================================================== */

    /** @return array<string, array{total: int, en: int, bn: int}> how many items have saved text, per type */
    public static function stats(): array
    {
        $db = Database::getInstance();
        $out = [];
        foreach (self::TYPES as $t) {
            $where = self::scope($t);
            $r = $db->fetch(
                "SELECT COUNT(*) AS total,
                        SUM(COALESCE(meta_title, '') <> '' AND COALESCE(meta_description, '') <> '') AS en,
                        SUM(COALESCE(meta_title_bn, '') <> '' AND COALESCE(meta_description_bn, '') <> '') AS bn
                   FROM {$t} WHERE {$where}"
            );
            $out[$t] = ['total' => (int) $r['total'], 'en' => (int) $r['en'], 'bn' => (int) $r['bn']];
        }
        return $out;
    }

    /**
     * Writes the text for every item of a type. $overwrite = false: only empty fields; true: replaces saved text too.
     * @return int fields-sets changed (rows updated)
     */
    public static function write(string $type, bool $overwrite): int
    {
        if (!in_array($type, self::TYPES, true)) {
            return 0;
        }
        $db = Database::getInstance();
        $where = self::scope($type);
        $changed = 0;
        $last = 0;
        do { // in batches, so a big catalogue does not fill the memory
            $rows = $db->fetchAll(match ($type) {
                'products' => "SELECT p.*, b.name AS brand_name, b.name_bn AS brand_name_bn, c.name_en AS cat_en, c.name_bn AS cat_bn
                                 FROM products p LEFT JOIN brands b ON b.id = p.brand_id LEFT JOIN categories c ON c.id = p.category_id
                                WHERE p.deleted_at IS NULL AND p.id > :last ORDER BY p.id LIMIT 300",
                default => "SELECT * FROM {$type} WHERE {$where} AND id > :last ORDER BY id LIMIT 300",
            }, ['last' => $last]);
            foreach ($rows as $r) {
                $last = (int) $r['id'];
                $set = [];
                foreach (['en' => '', 'bn' => '_bn'] as $lang => $sfx) {
                    $needT = $overwrite || trim((string) ($r['meta_title' . $sfx] ?? '')) === '';
                    $needD = $overwrite || trim((string) ($r['meta_description' . $sfx] ?? '')) === '';
                    if (!$needT && !$needD) {
                        continue;
                    }
                    [$t, $d] = match ($type) {
                        'products'   => self::product($r, $lang),
                        'categories' => self::category($r, $lang),
                        'brands'     => self::brand($r, $lang),
                        'pages'      => self::page($r, $lang),
                        'blog_posts' => self::post($r, $lang),
                    };
                    if ($needT && $t !== '') {
                        $set['meta_title' . $sfx] = mb_substr($t, 0, 255);
                    }
                    if ($needD && $d !== '') {
                        $set['meta_description' . $sfx] = mb_substr($d, 0, 500);
                    }
                }
                if ($set) {
                    $cols = implode(', ', array_map(static fn($k) => "{$k} = :{$k}", array_keys($set)));
                    $db->query("UPDATE {$type} SET {$cols} WHERE id = :id", $set + ['id' => $last]);
                    $changed++;
                }
            }
        } while (count($rows) === 300);
        return $changed;
    }

    private static function scope(string $type): string
    {
        return $type === 'products' ? 'deleted_at IS NULL' : '1 = 1';
    }

    /* ======================================================================
     * Text helpers
     * ====================================================================== */

    /** "Monas 10" + 10 mg + Tablet → "Monas 10 mg Tablet"; Bangla: name_bn + form in Bangla. */
    public static function productName(array $p, string $lang): string
    {
        $form = self::clean($p['dosage_form'] ?? '');
        $skipForm = in_array(strtolower($form), ['', 'device', 'diaper', 'other'], true);
        if ($lang === 'bn' && self::clean($p['name_bn'] ?? '') !== '') {
            $n = self::clean($p['name_bn']);
            $f = self::FORMS_BN[strtolower($form)] ?? '';
            return !$skipForm && $f !== '' && mb_strpos($n, $f) === false ? $n . ' ' . $f : $n;
        }
        $n = self::clean($p['name_en'] ?? '');
        $s = self::clean($p['strength'] ?? '');
        if ($s !== '' && mb_stripos(str_replace(' ', '', $n), str_replace(' ', '', $s)) === false) {
            if (preg_match('/^([\d.]+)\s*([^\d+].*)$/u', $s, $m) && preg_match('/(^|\s)' . preg_quote($m[1], '/') . '$/u', $n)) {
                $n .= ' ' . trim($m[2]); // "Monas 10" + "10 mg" → "Monas 10 mg"
            } else {
                $n .= ' ' . $s;
            }
        }
        if (!$skipForm && mb_stripos($n, $form) === false) {
            $n .= ' ' . $form;
        }
        return $n;
    }

    /** Product row with brand + category names, from a product page row. */
    private static function productData(array $p): array
    {
        if (array_key_exists('cat_en', $p)) {
            return $p;
        }
        $x = Database::getInstance()->fetch(
            'SELECT b.name AS brand_name, b.name_bn AS brand_name_bn, c.name_en AS cat_en, c.name_bn AS cat_bn
               FROM products p LEFT JOIN brands b ON b.id = p.brand_id LEFT JOIN categories c ON c.id = p.category_id WHERE p.id = :id',
            ['id' => (int) $p['id']]
        ) ?: [];
        return $x + $p;
    }

    private static function site(string $lang): string
    {
        $n = trim((string) setting($lang === 'bn' ? 'site_name_bn' : 'site_name', ''));
        return $n !== '' ? $n : Helpers::transIn('app_name', $lang);
    }

    private static function clean(?string $s): string
    {
        $s = html_entity_decode(strip_tags((string) preg_replace('/<(br|\/?(p|div|li|h[1-6]|tr|td|ul|ol))\b[^>]*>/i', ' ', (string) $s)), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        return trim((string) preg_replace('/\s+/u', ' ', $s));
    }

    /** The first candidate that fits; else the shortest one cut at a word. */
    public static function fit(array $candidates, int $max): string
    {
        $candidates = array_values(array_filter(array_map([self::class, 'clean'], $candidates), static fn($c) => $c !== ''));
        // a long name can drop its bracket part: "Lactogen 1 Infant Formula 400 g (0-6 Months)" → "Lactogen 1 Infant Formula 400 g"
        $last = (string) end($candidates);
        $short = trim((string) preg_replace('/\s*\([^)]*\)/u', '', $last));
        if ($candidates && $short !== '' && $short !== $last) {
            $candidates[] = $short;
        }
        foreach ($candidates as $c) {
            if (mb_strlen($c) <= $max) {
                return $c;
            }
        }
        return $candidates ? self::cut((string) end($candidates), $max) : '';
    }

    /**
     * Sentences in order, within DESC_MAX. Each part: [text or [longest, ..., shortest], priority].
     * Priority 0 = must stay, 1 = very useful ... 5 = nice to have. Until it fits:
     *   drop 4-5 → shorten 3 → drop 3 → shorten the rest (in order) → drop 2, then 1 → cut at a word.
     */
    private static function sentences(array $parts): string
    {
        $parts = array_values(array_filter(array_map(static function ($p) {
            $alts = array_values(array_filter(array_map([self::class, 'clean'], (array) $p[0]), static fn($x) => $x !== ''));
            return $alts ? ['alts' => $alts, 'i' => 0, 'prio' => (int) $p[1], 'on' => true] : null;
        }, $parts)));
        $text = static fn(array $ps): string => implode(' ', array_map(static fn($p) => $p['alts'][$p['i']], array_filter($ps, static fn($p) => $p['on'])));
        $fits = static function () use (&$parts, $text): bool {
            return mb_strlen($text($parts)) <= self::DESC_MAX;
        };
        $drop = static function (int $minPrio) use (&$parts): bool { // the least important part with prio >= $minPrio
            $k = null;
            foreach ($parts as $i => $p) {
                if ($p['on'] && $p['prio'] >= $minPrio && $p['prio'] > 0 && ($k === null || $p['prio'] > $parts[$k]['prio'])) {
                    $k = $i;
                }
            }
            if ($k === null) {
                return false;
            }
            $parts[$k]['on'] = false;
            return true;
        };
        $shorten = static function (?int $onlyPrio) use (&$parts): bool { // next shorter wording of the first part that has one
            foreach ($parts as $i => $p) {
                if ($p['on'] && ($onlyPrio === null || $p['prio'] === $onlyPrio) && $p['i'] < count($p['alts']) - 1) {
                    $parts[$i]['i']++;
                    return true;
                }
            }
            return false;
        };
        $steps = [
            static fn() => $drop(4),
            static fn() => $shorten(3),
            static fn() => $drop(3),
            static fn() => $shorten(null),
            static fn() => $drop(2),
            static fn() => $drop(1),
        ];
        foreach ($steps as $step) {
            while (!$fits() && $step()) {
                // keep going with this step while it helps
            }
            if ($fits()) {
                return $text($parts);
            }
        }
        return self::cut($text($parts), self::DESC_MAX);
    }

    /** Cut at a word boundary, with "…". */
    private static function cut(string $s, int $max): string
    {
        if (mb_strlen($s) <= $max) {
            return $s;
        }
        $s = mb_substr($s, 0, $max - 1);
        $sp = mb_strrpos($s, ' ');
        if ($sp !== false && $sp > $max * .6) {
            $s = mb_substr($s, 0, $sp);
        }
        // not rtrim(): it works on bytes, and "–" shares bytes with Bangla letters (it cut letters in half)
        return preg_replace('/[\s,.;:–\-|(।]+$/u', '', $s) . '…';
    }

    private static function listEn(array $items): string
    {
        return count($items) > 1 ? implode(', ', array_slice($items, 0, -1)) . ' & ' . end($items) : (string) ($items[0] ?? '');
    }

    public static function bnDigits(string $s): string
    {
        return strtr($s, ['0' => '০', '1' => '১', '2' => '২', '3' => '৩', '4' => '৪', '5' => '৫', '6' => '৬', '7' => '৭', '8' => '৮', '9' => '৯']);
    }
}
