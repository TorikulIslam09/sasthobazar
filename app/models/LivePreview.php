<?php
declare(strict_types=1);

/**
 * Live preview of unsaved changes (Page Builder sections and products). The admin form sends its current
 * values; they are kept in the admin's session as a "draft" under a random token and shown in the preview frame.
 * Nothing is written to the database. Only staff with the right permission ever see a draft.
 */
final class LivePreview
{
    private const KEEP = 8;              // drafts kept per kind in the session
    private const MAX_IMAGE = 1_500_000; // one preview picture (data: URL, already made small in the browser)

    public static function put(string $kind, array $data): string
    {
        $token = bin2hex(random_bytes(8));
        $all = $_SESSION['live_preview'][$kind] ?? [];
        $all[$token] = $data;
        $_SESSION['live_preview'][$kind] = array_slice($all, -self::KEEP, null, true);
        return $token;
    }

    public static function get(string $kind, string $token): ?array
    {
        return preg_match('/^[a-f0-9]{16}$/', $token) ? ($_SESSION['live_preview'][$kind][$token] ?? null) : null;
    }

    /** A small picture made by the browser (data:image/…;base64), or null. */
    public static function dataImage(mixed $v): ?string
    {
        return is_string($v) && strlen($v) <= self::MAX_IMAGE && preg_match('#^data:image/(jpeg|png|webp);base64,[A-Za-z0-9+/=]+$#', $v) ? $v : null;
    }

    /* ---------------- Page Builder: the draft section on the real page (?pb_draft=TOKEN) ---------------- */

    private static ?array $section = null;
    private static bool $checked = false;

    /** The section being previewed on this storefront request (admins with page_builder.view only). */
    public static function section(): ?array
    {
        if (!self::$checked) {
            self::$checked = true;
            $t = (string) ($_GET['pb_draft'] ?? '');
            if ($t !== '' && Auth::check() && Auth::type() !== 'customer' && Auth::can('page_builder.view')) {
                self::$section = self::get('section', $t);
            }
        }
        return self::$section;
    }

    /** Rows of a page with the draft section put in (replacing the saved one, or added where it will go). */
    public static function applySection(array $rows, string $pageKey, ?string $position = null): array
    {
        $d = self::section();
        if (!$d || $d['page_key'] !== $pageKey || ($position !== null && $d['position'] !== $position)) {
            return $rows;
        }
        $rows = array_values(array_filter($rows, static fn($r) => (int) $r['id'] !== (int) $d['id']));
        $rows[] = $d + ['_draft' => 1];
        usort($rows, static fn($a, $b) => [(int) $a['sort_order'], (int) $a['id']] <=> [(int) $b['sort_order'], (int) $b['id']]);
        return $rows;
    }

    /** Mark the draft section so the preview frame can scroll to it. */
    public static function mark(array $row, string $html): string
    {
        return empty($row['_draft']) ? $html : '<div id="pb-draft" class="pb-draft-mark">' . $html . '</div>';
    }

    /** Storefront address of a page builder page key. */
    public static function pageUrl(string $pageKey): string
    {
        if (str_starts_with($pageKey, 'page:')) {
            return url('page/' . substr($pageKey, 5));
        }
        if ($pageKey === 'product') {
            $slug = Database::getInstance()->fetchColumn("SELECT slug FROM products WHERE status = 'active' AND deleted_at IS NULL ORDER BY id DESC LIMIT 1");
            return $slug ? url('product/' . $slug) : url('products');
        }
        return url(['home' => '', 'all' => '', 'store' => 'store', 'products' => 'products', 'offers' => 'offers', 'cart' => 'cart',
                    'prescription' => 'prescription', 'other' => 'faq'][$pageKey] ?? '');
    }
}
