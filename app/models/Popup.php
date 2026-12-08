<?php
declare(strict_types=1);

/**
 * Storefront popups (Admin → Popups).
 *  - promo: picture and / or text with a button; opens after a delay, after scrolling, or when the visitor is about to leave.
 *  - age:   age verification; covers the page until the visitor confirms. The answer is remembered in a cookie.
 * Each popup has its own place (show_on), device, language, schedule and frequency. One age check and one promo at most per page.
 * Age verification is a courtesy gate in the browser, not proof of age.
 */
class Popup extends Model
{
    protected static string $table = 'popups';

    public const TYPES = ['promo', 'age'];
    public const LAYOUTS = ['center', 'corner_right', 'corner_left', 'bar_bottom'];
    public const SIZES = ['sm', 'md', 'lg'];
    public const ANIMATIONS = ['zoom', 'fade', 'slide'];
    public const SHOW_ON = ['all', 'home', 'products', 'categories', 'pages'];
    public const TRIGGERS = ['delay', 'scroll', 'exit'];
    public const FREQUENCIES = ['always', 'session', 'day', 'week', 'once'];
    public const DEVICES = ['all', 'desktop', 'mobile'];
    public const LANGS = ['all', 'en', 'bn'];

    public static function title(array $p): string
    {
        return tr($p['title_bn'] ?? null, (string) ($p['title'] ?? ''));
    }

    public static function body(array $p): string
    {
        return tr($p['body_bn'] ?? null, (string) ($p['body'] ?? ''));
    }

    public static function button(array $p): string
    {
        return tr($p['button_text_bn'] ?? null, (string) ($p['button_text'] ?? ''));
    }

    /** Key for "already seen / confirmed"; a promo's key changes when it is edited, an age check's does not. */
    public static function key(array $p): string
    {
        if ($p['type'] === 'age') {
            return 'sb_age_' . (int) $p['id'];
        }
        return 'sbPop' . (int) $p['id'] . '-' . substr(md5((string) ($p['updated_at'] ?? $p['created_at'] ?? '')), 0, 6);
    }

    /** @return int[] */
    public static function categoryIds(array $p): array
    {
        return array_values(array_unique(array_filter(array_map('intval', explode(',', (string) ($p['category_ids'] ?? ''))))));
    }

    /** @return string[] path parts, one per line in the form ("offers", "page/about-us", "product/napa*") */
    public static function paths(array $p): array
    {
        $out = [];
        foreach (preg_split('/[\r\n,]+/', (string) ($p['paths'] ?? '')) ?: [] as $line) {
            $line = trim((string) parse_url(trim($line), PHP_URL_PATH), " /\t");
            if ($line !== '') {
                $out[] = mb_strtolower($line);
            }
        }
        return $out;
    }

    /**
     * Does the popup belong on this page?
     * $page = ['path' => 'product/napa', 'home' => bool, 'category_id' => ?int (category page or the product's category), 'shop' => bool (listing / product page)]
     */
    public static function matches(array $p, array $page): bool
    {
        switch ($p['show_on']) {
            case 'home':
                return !empty($page['home']);
            case 'products':
                return !empty($page['shop']);
            case 'categories':
                $cid = (int) ($page['category_id'] ?? 0);
                if (!$cid) {
                    return false;
                }
                foreach (self::categoryIds($p) as $id) {
                    if (in_array($cid, Category::descendantIds($id), true)) {
                        return true;
                    }
                }
                return false;
            case 'pages':
                $path = mb_strtolower(trim((string) ($page['path'] ?? ''), '/'));
                foreach (self::paths($p) as $want) {
                    if (str_ends_with($want, '*') ? str_starts_with($path, rtrim($want, '*')) : $path === $want) {
                        return true;
                    }
                }
                return false;
            default:
                return true;
        }
    }

    /**
     * Popups for the page being rendered: ['age' => ?array, 'promo' => ?array, 'preview' => bool].
     * Staff can open any popup with ?popup_preview=ID (ignores place, schedule, frequency and the switches).
     */
    public static function forPage(array $page): array
    {
        $none = ['age' => null, 'promo' => null, 'preview' => false];
        $staff = Auth::check() && Auth::type() !== 'customer';
        try {
            if (isset($_GET['popup_preview']) && $staff && Auth::can('banners.view')) {
                $p = self::find((int) $_GET['popup_preview']);
                return $p ? [$p['type'] => $p, 'preview' => true] + $none : $none;
            }
            if (!(bool) setting('popups_enabled', true) || ($staff && (bool) setting('popups_skip_staff', false))) {
                return $none;
            }
            $rows = Database::getInstance()->fetchAll(
                "SELECT * FROM popups
                  WHERE is_active = 1 AND lang IN ('all', :lang)
                    AND (starts_at IS NULL OR starts_at <= NOW()) AND (ends_at IS NULL OR ends_at > NOW())
               ORDER BY sort_order, id",
                ['lang' => lang()]
            );
        } catch (Throwable $e) {
            return $none; // table not there yet (migration not run): the shop still works
        }
        $path = mb_strtolower(trim((string) ($page['path'] ?? ''), '/'));
        $quiet = (bool) setting('popups_skip_checkout', true) && preg_match('#^(cart|checkout|login|register|account|forgot-password|reset-password)(/|$)#', $path);
        $out = $none;
        foreach ($rows as $p) {
            $t = $p['type'];
            if ($out[$t] !== null || !self::matches($p, $page)) {
                continue;
            }
            if ($t === 'age' && !empty($_COOKIE[self::key($p)])) {
                continue; // already confirmed
            }
            if ($t === 'promo' && $quiet) {
                continue;
            }
            $out[$t] = $p;
        }
        return $out;
    }

    /** Short text of where a popup shows (admin list). */
    public static function placeLabel(array $p): string
    {
        if ($p['show_on'] === 'categories') {
            $all = Category::allById();
            $names = [];
            foreach (self::categoryIds($p) as $id) {
                if (isset($all[$id])) {
                    $names[] = Category::label($all[$id]);
                }
            }
            return __('pop_on_categories') . ($names ? ': ' . implode(', ', $names) : '');
        }
        if ($p['show_on'] === 'pages') {
            return __('pop_on_pages') . ': ' . implode(', ', array_slice(self::paths($p), 0, 3));
        }
        return __('pop_on_' . $p['show_on']);
    }
}
