<?php
declare(strict_types=1);

/**
 * Built-in blocks of the Home and Store pages (slider, categories, product rows, brands …) as page-builder rows
 * (page_sections.type = 'block', position 'main', settings {"block": key}). They sit in ONE ordered list with the
 * admin's own sections, so everything on the page can be dragged into a new order, hidden or re-titled.
 * Block templates: views/blocks/{page}/{key}.php (they receive the page's data + $blk + $blkTitle).
 */
final class PageBlocks
{
    /** page => [block key => icon], in the default order */
    public const BLOCKS = [
        'home' => [
            'hero'           => 'bi-images',
            'quick_links'    => 'bi-link-45deg',
            'rx_cta'         => 'bi-file-earmark-medical',
            'flash'          => 'bi-lightning-charge',
            'banners_middle' => 'bi-image',
            'categories'     => 'bi-grid',
            'featured'       => 'bi-star',
            'offers'         => 'bi-percent',
            'newest'         => 'bi-stars',
            'banners_bottom' => 'bi-image',
            'brands'         => 'bi-award',
            'steps'          => 'bi-123',
            'why'            => 'bi-patch-check',
        ],
        'store' => [
            'order_by'         => 'bi-bag-check',
            'hero'             => 'bi-images',
            'category_chips'   => 'bi-tags',
            'first_section'    => 'bi-view-list',
            'tiles'            => 'bi-grid-3x2-gap',
            'product_sections' => 'bi-shop-window',
            'deals'            => 'bi-percent',
            'trust'            => 'bi-shield-check',
            'info'             => 'bi-question-circle',
        ],
    ];

    /** Pages whose content is one ordered list of blocks + sections. */
    public static function pages(): array
    {
        return array_keys(self::BLOCKS);
    }

    public static function has(string $page, string $key): bool
    {
        return isset(self::BLOCKS[$page][$key]);
    }

    public static function icon(string $page, string $key): string
    {
        return self::BLOCKS[$page][$key] ?? 'bi-puzzle';
    }

    /** Block key of a page_sections row ('' when it is not a block). */
    public static function keyOf(array $row): string
    {
        if (($row['type'] ?? '') !== 'block') {
            return '';
        }
        $set = json_decode((string) ($row['settings'] ?? ''), true);
        return is_array($set) ? (string) ($set['block'] ?? '') : '';
    }

    /** Admin name of a block, e.g. "Banner slider". */
    public static function label(string $page, string $key): string
    {
        return __('blk_' . $page . '_' . $key);
    }

    /** Where the block's CONTENT is edited: [admin path, link text] (the page builder only orders / hides / re-titles it). */
    public static function whereToEdit(string $page, string $key): ?array
    {
        $map = [
            'hero'             => ['admin/banners?position=' . ($page === 'store' ? 'store_slider' : 'home_slider'), __('banners')],
            'banners_middle'   => ['admin/banners?position=home_middle', __('banners')],
            'banners_bottom'   => ['admin/banners?position=home_bottom', __('banners')],
            'deals'            => ['admin/banners?position=store_deals', __('banners')],
            'flash'            => ['admin/flash-sales', __('flash_sales')],
            'categories'       => ['admin/categories', __('categories')],
            'category_chips'   => ['admin/categories', __('categories')],
            'tiles'            => ['admin/categories', __('categories')],
            'brands'           => ['admin/brands', __('brands')],
            'featured'         => ['admin/products', __('products')],
            'offers'           => ['admin/offers', __('offers')],
            'newest'           => ['admin/products', __('products')],
            'first_section'    => ['admin/store-sections', __('store_sections')],
            'product_sections' => ['admin/store-sections', __('store_sections')],
            'why'              => ['admin/pages', __('pages')],
            'steps'            => ['admin/pages', __('pages')],
            'info'             => ['admin/faqs', __('faq_title_short')],
            'order_by'         => ['admin/settings', __('settings')],
            'rx_cta'           => ['admin/settings', __('settings')],
        ];
        return $map[$key] ?? null;
    }

    /**
     * Make sure every built-in block of a page has a row (new blocks are appended at the end).
     * Called by the admin page builder and the migration, never by the storefront.
     */
    public static function ensure(string $page): void
    {
        if (!isset(self::BLOCKS[$page])) {
            return;
        }
        $db = Database::getInstance();
        $have = [];
        foreach ($db->fetchAll("SELECT settings FROM page_sections WHERE page_key = :p AND type = 'block'", ['p' => $page]) as $r) {
            $set = json_decode((string) $r['settings'], true);
            $have[(string) ($set['block'] ?? '')] = true;
        }
        $sort = (int) $db->fetchColumn("SELECT COALESCE(MAX(sort_order), 0) FROM page_sections WHERE page_key = :p AND position = 'main'", ['p' => $page]);
        foreach (array_keys(self::BLOCKS[$page]) as $key) {
            if (!isset($have[$key])) {
                $sort += 10;
                $db->insert('page_sections', [
                    'page_key' => $page, 'position' => 'main', 'type' => 'block', 'settings' => json_encode(['block' => $key]),
                    'style' => json_encode(['show_on' => 'all']), 'sort_order' => $sort, 'is_active' => 1,
                ]);
            }
        }
    }

    /**
     * The page's main content: built-in blocks and the admin's sections in their saved order.
     * Built-in blocks that have no row yet (e.g. before the migration ran) are shown in their default order.
     * $ctx = the page's view variables (passed on to every block template).
     */
    public static function render(string $page, array $ctx): string
    {
        $edit = PageEditor::active();
        if ($edit) {
            self::ensure($page); // every block needs a row (an id) to be dragged
        }
        $rows = [];
        try {
            $rows = Database::getInstance()->fetchAll(
                "SELECT * FROM page_sections WHERE page_key = :p AND position = 'main' ORDER BY sort_order, id",
                ['p' => $page]
            );
        } catch (Throwable) {
            $rows = [];
        }
        $snap = PageRevision::previewRows($page); // admin previewing a revision
        if ($snap !== null) {
            $rows = array_values(array_filter($snap, static fn($r) => ($r['position'] ?? '') === 'main'));
            usort($rows, static fn($a, $b) => [(int) $a['sort_order'], (int) $a['id']] <=> [(int) $b['sort_order'], (int) $b['id']]);
        }
        $rows = LivePreview::applySection($rows, $page, 'main'); // live preview of an unsaved section / block
        $seen = [];
        foreach ($rows as $r) {
            if ($k = self::keyOf($r)) {
                $seen[$k] = true;
            }
        }
        foreach (array_keys(self::BLOCKS[$page] ?? []) as $key) {
            if (!isset($seen[$key])) {
                $rows[] = ['id' => 0, 'type' => 'block', 'settings' => json_encode(['block' => $key]), 'style' => '{}',
                           'title_en' => null, 'title_bn' => null, 'is_active' => 1, 'starts_at' => null, 'ends_at' => null];
            }
        }
        unset($ctx['blk'], $ctx['blkTitle'], $ctx['data']);
        $now = date('Y-m-d H:i:s');
        $html = '';
        foreach ($rows as $r) {
            if (!$edit && (!(int) $r['is_active'] || ($r['starts_at'] && $r['starts_at'] > $now) || ($r['ends_at'] && $r['ends_at'] < $now))) {
                continue;
            }
            try {
                $key = self::keyOf($r);
                if ($r['type'] !== 'block') {
                    $one = LivePreview::mark($r, Section::renderOne($r)); // the admin's own section
                    $html .= $edit ? PageEditor::wrap($r + ['page_key' => $page, 'position' => 'main'], $one, (string) ($r['admin_label'] ?: (Section::title($r) ?: __('pb_type_' . $r['type']))), false) : $one;
                    continue;
                }
                if (!self::has($page, $key)) {
                    continue;
                }
                $r['settings_block'] = $key;
                $out = View::partial('blocks/' . $page . '/' . $key, $ctx + ['blk' => $r, 'blkTitle' => Section::title($r)]);
                $style = json_decode((string) $r['style'], true) ?: [];
                $show = $style['show_on'] ?? 'all';
                if (trim($out) !== '' && $show !== 'all' && !$edit) {
                    $out = '<div class="' . ($show === 'desktop' ? 'd-none d-lg-block' : 'd-lg-none') . '">' . $out . '</div>';
                }
                $out = LivePreview::mark($r, $out);
                $html .= $edit ? PageEditor::wrap($r + ['page_key' => $page, 'position' => 'main'], $out, self::label($page, $key) . (Section::title($r) !== '' ? ' · ' . Section::title($r) : ''), true) : $out;
            } catch (Throwable $e) {
                error_log('[block ' . $page . '/' . ($key ?? '?') . '] ' . $e->getMessage()); // one broken block never breaks the page
            }
        }
        return $edit ? PageEditor::zone($page, 'main', $html) : $html;
    }
}
