<?php
declare(strict_types=1);

/**
 * Visual page builder (Admin → Page Builder): Home, Store, and every CMS page (/page/{slug}) can be built from
 * containers → columns → widgets, Elementor style.
 *
 * Storage (table page_layouts, one row per page key "home" | "store" | "page:{slug}"):
 *   draft      the editor's working copy, saved automatically while editing
 *   published  what visitors see; NULL = the page still uses its old design (blocks / sections / text)
 * Tree: {"v":1,"sections":[container…]}
 *   container {id, type:"container", hidden?, settings, children:[column…]}
 *   column    {id, type:"column", settings, children:[widget | inner container…]}
 *   widget    {id, type:"widget", widget:"products", hidden?, settings}
 * Every value is cleaned on save (sanitize) by the field list of its widget; templates still escape everything.
 * Widget templates: views/widgets/{widget}.php, or the old section templates (views/sections/{type}.php).
 */
final class PageLayout
{
    public const MAX_NODES = 900;
    private const ID_RE = '/^[a-z0-9]{4,20}$/';
    /** widget groups in the editor's panel, in this order */
    public const GROUPS = ['layout', 'basic', 'media', 'shop', 'content', 'site'];
    /** old section types that keep their own template (views/sections/{type}.php) */
    private const SECTION_TYPES = ['banner', 'image_text', 'reviews', 'testimonials', 'features', 'faq', 'cta', 'video',
                                   'track_order', 'prescription_cta', 'html', 'spacer'];
    /** column widths (of 12) offered in the editor */
    public const WIDTHS = [12, 9, 8, 6, 4, 3, 2];
    /**
     * Shop pages with their own content (cart, product list ...): key => icon. The builder draws sections around that
     * content, which sits in the tree as the fixed "Page content" widget (it cannot be removed, hidden or copied).
     */
    public const SYSTEM = ['products' => 'bi-grid', 'product' => 'bi-box-seam', 'offers' => 'bi-percent', 'cart' => 'bi-cart3', 'prescription' => 'bi-file-earmark-medical'];
    public const CONTENT_WIDGET = 'page_content';
    /** set while a system page is drawn: its own HTML, and whether the "Page content" widget has printed it */
    private static ?string $content = null;
    private static bool $contentDone = false;

    public static function isSystem(?string $key): bool
    {
        return $key !== null && isset(self::SYSTEM[$key]);
    }

    private static function known(?string $key): bool
    {
        return $key !== null && ($key === 'home' || $key === 'store' || isset(self::SYSTEM[$key]) || str_starts_with($key, 'page:'));
    }
    /** ready-made column structures for a new container */
    public const PRESETS = [[12], [6, 6], [4, 4, 4], [3, 3, 3, 3], [4, 8], [8, 4], [3, 9], [9, 3], [3, 6, 3], [2, 2, 2, 2, 2, 2]];

    private static array $rows = [];
    private static ?string $mode = null;

    /* ======================================================================
     * Field lists
     * ====================================================================== */

    /** One field: kind, extra (options / [min, max, default] / sub-fields), options: tab, when, def. */
    private static function f(string $kind, mixed $extra = null, array $o = []): array
    {
        return ['kind' => $kind, 'extra' => $extra] + $o;
    }

    /** Style + advanced fields every widget has. $card = white box on by default. */
    private static function common(bool $card): array
    {
        return [
            's_card'   => self::f('checkbox', null, ['tab' => 'style', 'def' => $card ? 1 : 0]),
            's_pad'    => self::f('select', ['none', 'sm', 'md', 'lg'], ['tab' => 'style']),
            's_align'  => self::f('select', ['inherit', 'left', 'center', 'right'], ['tab' => 'style']),
            's_bg'     => self::f('color', null, ['tab' => 'style']),
            's_color'  => self::f('color', null, ['tab' => 'style']),
            's_radius' => self::f('select', ['md', 'none', 'lg'], ['tab' => 'style']),
            'design'       => self::f('design', null, ['tab' => 'style']),
            'hide_desktop' => self::f('checkbox', null, ['tab' => 'advanced']),
            'hide_tablet'  => self::f('checkbox', null, ['tab' => 'advanced']),
            'hide_mobile'  => self::f('checkbox', null, ['tab' => 'advanced']),
            'anchor'       => self::f('anchor', null, ['tab' => 'advanced']),
            'custom_css'   => self::f('css', null, ['tab' => 'advanced']),
            'css_class'    => self::f('classes', null, ['tab' => 'advanced']),
        ];
    }

    public static function containerFields(): array
    {
        return [
            'label'   => self::f('text'),
            'width'   => self::f('select', ['boxed', 'full', 'stretch']),
            'gap'     => self::f('select', ['md', 'none', 'sm', 'lg']),
            'valign'  => self::f('select', ['stretch', 'start', 'center', 'end']),
            'reverse_mobile' => self::f('checkbox'),
            'bg'       => self::f('color', null, ['tab' => 'style']),
            'bg_image' => self::f('image', null, ['tab' => 'style']),
            'bg_overlay' => self::f('select', ['none', 'light', 'dark'], ['tab' => 'style']),
            'color'    => self::f('color', null, ['tab' => 'style']),
            'padding'  => self::f('select', ['none', 'sm', 'md', 'lg'], ['tab' => 'style']),
            'margin'   => self::f('select', ['md', 'none', 'sm', 'lg'], ['tab' => 'style']),
            'card'     => self::f('checkbox', null, ['tab' => 'style']),
            'design'       => self::f('design', null, ['tab' => 'style']),
            'hide_desktop' => self::f('checkbox', null, ['tab' => 'advanced']),
            'hide_tablet'  => self::f('checkbox', null, ['tab' => 'advanced']),
            'hide_mobile'  => self::f('checkbox', null, ['tab' => 'advanced']),
            'anchor'       => self::f('anchor', null, ['tab' => 'advanced']),
            'starts_at'    => self::f('datetime', null, ['tab' => 'advanced']),
            'ends_at'      => self::f('datetime', null, ['tab' => 'advanced']),
            'custom_css'   => self::f('css', null, ['tab' => 'advanced']),
            'css_class'    => self::f('classes', null, ['tab' => 'advanced']),
        ];
    }

    public static function columnFields(): array
    {
        $w = array_map('strval', self::WIDTHS);
        return [
            'w'  => self::f('select', $w, ['def' => '12']),
            'wt' => self::f('select', array_merge(['0'], $w), ['def' => '0']),
            'wm' => self::f('select', $w, ['def' => '12']),
            'valign'  => self::f('select', ['start', 'center', 'end']),
            'bg'      => self::f('color', null, ['tab' => 'style']),
            'color'   => self::f('color', null, ['tab' => 'style']),
            'padding' => self::f('select', ['none', 'sm', 'md', 'lg'], ['tab' => 'style']),
            'card'    => self::f('checkbox', null, ['tab' => 'style']),
            'design'       => self::f('design', null, ['tab' => 'style']),
            'hide_desktop' => self::f('checkbox', null, ['tab' => 'advanced']),
            'hide_tablet'  => self::f('checkbox', null, ['tab' => 'advanced']),
            'hide_mobile'  => self::f('checkbox', null, ['tab' => 'advanced']),
            'custom_css'   => self::f('css', null, ['tab' => 'advanced']),
            'css_class'    => self::f('classes', null, ['tab' => 'advanced']),
        ];
    }

    /** Product query + display fields (the "Products" widget; Phase 2 query builder). */
    private static function productFields(): array
    {
        $types = ProductType::keys();
        $when = static fn(string $v) => ['when' => ['source' => [$v]]];
        $cols = static fn(array $o, string $tab = 'content') => self::f('select', $o, ['tab' => $tab]);
        return [
            'title'        => self::f('text_i18n', null, ['def' => ['en' => 'Best selling', 'bn' => 'সবচেয়ে বেশি বিক্রি']]),
            'g_query'      => self::f('group'),
            'source'       => self::f('select', ProductQuery::SOURCES, ['def' => 'best_selling']),
            'category'     => self::f('category', null, $when('category')),
            'product_type' => self::f('select', $types, $when('product_type')),
            'brand'        => self::f('brand', null, $when('brand')),
            'store'        => self::f('store', null, $when('store')),
            'source_type'  => self::f('select', ['own', 'external'], $when('source')),
            'ids'          => self::f('products', null, $when('ids')),
            'g_filters'    => self::f('group', null, ['closed' => true]),
            'match'        => self::f('select', ['all', 'any']),
            'in_categories' => self::f('multi_category'),
            'in_brands'    => self::f('multi_brand'),
            'in_stores'    => self::f('multi_store'),
            'f_type'       => self::f('select', array_merge(['any'], $types)),
            'f_source'     => self::f('select', ['any', 'own', 'external']),
            'rx'           => self::f('select', ['any', 'otc_only', 'rx_only']),
            'min_price'    => self::f('number', [0, 1000000, 0]),
            'max_price'    => self::f('number', [0, 1000000, 0]),
            'min_mrp'      => self::f('number', [0, 1000000, 0]),
            'max_mrp'      => self::f('number', [0, 1000000, 0]),
            'min_discount' => self::f('select', ['0', '10', '20', '30', '40', '50']),
            'stock'        => self::f('select', ['any', 'in_stock']),
            'featured_only' => self::f('checkbox'),
            'offer_only'   => self::f('checkbox'),
            'best_only'    => self::f('checkbox'),
            'new_days'     => self::f('number', [0, 365, 0]),
            'created_from' => self::f('date'),
            'created_to'   => self::f('date'),
            'g_display'    => self::f('group'),
            'sort'         => self::f('select', ProductQuery::SORTS),
            'limit'        => self::f('number', [1, 48, 10]),
            'layout'       => self::f('select', ['carousel', 'grid']),
            'cols'         => $cols(['5', '4', '6', '3', '2']),
            'cols_t'       => $cols(['3', '4', '2']),
            'cols_m'       => $cols(['2', '1', '3']),
            'view_all'     => self::f('link'),
            'auto_view_all' => self::f('checkbox', null, ['def' => 1]),
            'show_image'   => self::f('checkbox', null, ['tab' => 'style', 'def' => 1]),
            'show_price'   => self::f('checkbox', null, ['tab' => 'style', 'def' => 1]),
            'show_regular' => self::f('checkbox', null, ['tab' => 'style', 'def' => 1]),
            'show_badge'   => self::f('checkbox', null, ['tab' => 'style', 'def' => 1]),
            'show_wish'    => self::f('checkbox', null, ['tab' => 'style', 'def' => 1]),
            'show_cart'    => self::f('checkbox', null, ['tab' => 'style', 'def' => 1]),
            'show_rating'  => self::f('checkbox', null, ['tab' => 'style', 'def' => 1]),
        ];
    }

    /**
     * Widget types: key => [icon, group, fields]. $pageKey limits the "Built-in part" widget to Home / Store.
     * Old section types reuse Section::types() fields (their own templates draw them).
     */
    public static function widgets(string $pageKey = ''): array
    {
        $grid = static fn(string $d, string $t, string $m) => [
            'cols'   => self::f('select', array_values(array_unique([$d, '6', '5', '4', '3', '2', '1']))),
            'cols_t' => self::f('select', array_values(array_unique([$t, '4', '3', '2', '1']))),
            'cols_m' => self::f('select', array_values(array_unique([$m, '1', '2', '3']))),
        ];
        $title = static fn(string $en = '', string $bn = '') => ['title' => self::f('text_i18n', null, $en !== '' ? ['def' => ['en' => $en, 'bn' => $bn]] : [])];
        // shared by the new sliders: autoplay + speed (+ arrows / dots)
        $carousel = static fn(bool $controls) => [
            'autoplay' => self::f('checkbox', null, ['def' => 1]),
            'interval' => self::f('number', [2, 15, 5]),
        ] + ($controls ? ['arrows' => self::f('checkbox', null, ['def' => 1]), 'dots' => self::f('checkbox', null, ['def' => 1])] : []);
        $textSlide = ['title_bn' => 'text', 'title_en' => 'text', 'eyebrow_bn' => 'text', 'eyebrow_en' => 'text', 'text_bn' => 'textarea', 'text_en' => 'textarea',
                      'button_bn' => 'text', 'button_en' => 'text', 'link' => 'link', 'image' => 'image', 'bg' => 'color'];
        $promoCard = ['title_bn' => 'text', 'title_en' => 'text', 'tag_bn' => 'text', 'tag_en' => 'text', 'text_bn' => 'textarea', 'text_en' => 'textarea',
                      'code' => 'text', 'button_bn' => 'text', 'button_en' => 'text', 'link' => 'link', 'image' => 'image', 'bg' => 'color'];
        $promoDefs = [
            ['title_bn' => 'ভিটামিন ও সাপ্লিমেন্ট', 'title_en' => 'Vitamins & supplements', 'tag_bn' => '২০% ছাড়', 'tag_en' => '20% OFF', 'text_bn' => 'রোগ প্রতিরোধ ক্ষমতা বাড়ান', 'text_en' => 'Boost your immunity',
             'code' => 'VITA20', 'button_bn' => 'এখনই কিনুন', 'button_en' => 'Shop now', 'link' => 'offers', 'image' => '', 'bg' => '#0e7673'],
            ['title_bn' => 'মা ও শিশুর যত্ন', 'title_en' => 'Mother & baby care', 'tag_bn' => 'নতুন', 'tag_en' => 'NEW', 'text_bn' => 'বিশ্বস্ত ব্র্যান্ডের পণ্য', 'text_en' => 'Trusted brands',
             'code' => '', 'button_bn' => 'দেখুন', 'button_en' => 'Explore', 'link' => 'products', 'image' => '', 'bg' => '#db2777'],
            ['title_bn' => 'ডায়াবেটিস কেয়ার', 'title_en' => 'Diabetes care', 'tag_bn' => '১৫% ছাড়', 'tag_en' => '15% OFF', 'text_bn' => 'মিটার, স্ট্রিপ ও আরও অনেক কিছু', 'text_en' => 'Meters, strips and more',
             'code' => 'CARE15', 'button_bn' => 'এখনই কিনুন', 'button_en' => 'Shop now', 'link' => 'offers', 'image' => '', 'bg' => '#f0663a'],
        ];
        $w = [
            // ---------- basic ----------
            'heading' => ['bi-type-h1', 'basic', [
                'text'     => self::f('text_i18n', null, ['def' => ['en' => 'Your heading', 'bn' => 'আপনার শিরোনাম']]),
                'subtitle' => self::f('textarea_i18n'),
                'tag'      => self::f('select', ['h2', 'h1', 'h3', 'h4', 'p']),
                'size'     => self::f('select', ['md', 'sm', 'lg', 'xl']),
                'link'     => self::f('link'),
            ] + self::common(false)],
            'text' => ['bi-text-paragraph', 'basic', [
                'body' => self::f('html_i18n', null, ['def' => ['en' => '<p>Write your text here.</p>', 'bn' => '<p>এখানে আপনার লেখা লিখুন।</p>']]),
            ] + self::common(false)],
            'image' => ['bi-image', 'basic', [
                'image'        => self::f('image'),
                'image_mobile' => self::f('image'),
                'alt'          => self::f('text_i18n'),
                'link'         => self::f('link'),
                'ratio'        => self::f('select', ['auto', '1x1', '4x3', '3x2', '16x9', '21x9', '3x1']),
                'fit'          => self::f('select', ['cover', 'contain'], ['when' => ['ratio' => ['1x1', '4x3', '3x2', '16x9', '21x9', '3x1']]]),
                'size'         => self::f('select', ['100', '75', '50', '25']),
                'caption'      => self::f('text_i18n'),
                'rounded'      => self::f('checkbox', null, ['tab' => 'style', 'def' => 1]),
            ] + self::common(false)],
            'button' => ['bi-hand-index-thumb', 'basic', [
                'label'   => self::f('text_i18n', null, ['def' => ['en' => 'Shop now', 'bn' => 'এখনই কিনুন']]),
                'link'    => self::f('link', null, ['def' => 'products']),
                'variant' => self::f('select', ['primary', 'outline', 'accent', 'light', 'dark']),
                'size'    => self::f('select', ['md', 'sm', 'lg']),
                'icon'    => self::f('icon'),
                'full'    => self::f('checkbox'),
                'new_tab' => self::f('checkbox'),
            ] + self::common(false)],
            'icon_box' => ['bi-patch-check', 'basic', [
                'icon'   => self::f('icon', null, ['def' => 'bi-truck']),
                'title'  => self::f('text_i18n', null, ['def' => ['en' => 'Fast delivery', 'bn' => 'দ্রুত ডেলিভারি']]),
                'text'   => self::f('textarea_i18n', null, ['def' => ['en' => 'Across Bangladesh', 'bn' => 'সারা বাংলাদেশে']]),
                'link'   => self::f('link'),
                'layout' => self::f('select', ['left', 'top']),
                'icon_color' => self::f('color', null, ['tab' => 'style']),
                'icon_bg'    => self::f('color', null, ['tab' => 'style']),
            ] + self::common(true)],
            'icon_list' => ['bi-list-check', 'basic', [
                'items'   => self::f('repeater', ['icon' => 'icon', 'text_bn' => 'text', 'text_en' => 'text', 'link' => 'link'],
                    ['def' => [['icon' => 'bi-check-circle', 'text_bn' => 'আসল পণ্য', 'text_en' => 'Genuine products', 'link' => ''],
                               ['icon' => 'bi-check-circle', 'text_bn' => 'দ্রুত ডেলিভারি', 'text_en' => 'Fast delivery', 'link' => '']]]),
                'columns' => self::f('select', ['1', '2', '3', '4']),
            ] + $title() + self::common(false)],
            'spacer'  => ['bi-arrows-vertical', 'basic', ['height' => self::f('number', [4, 200, 32]), 'divider' => self::f('checkbox')]],
            'html'    => ['bi-code-slash', 'basic', ['body' => self::f('html_i18n')] + self::common(false)],
            // ---------- media ----------
            'slider' => ['bi-images', 'media', [
                'source'   => self::f('select', ['banners', 'slider', 'custom']),
                'position' => self::f('select', Banner::POSITIONS, ['when' => ['source' => ['banners']]]),
                'slider_id' => self::f('slider', null, ['when' => ['source' => ['slider']]]),
                'slides'   => self::f('repeater', ['image' => 'image', 'image_mobile' => 'image', 'title_bn' => 'text', 'title_en' => 'text',
                                                   'text_bn' => 'textarea', 'text_en' => 'textarea', 'button_bn' => 'text', 'button_en' => 'text', 'link' => 'link'],
                                ['when' => ['source' => ['custom']]]),
                'height'   => self::f('select', ['auto', 'sm', 'md', 'lg']),
                'autoplay' => self::f('checkbox', null, ['def' => 1]),
                'interval' => self::f('number', [2, 15, 5]),
            ] + self::common(false)],
            'image_slider' => ['bi-images', 'media', [
                'slides'     => self::f('repeater', ['alt_bn' => 'text', 'alt_en' => 'text', 'image' => 'image', 'image_mobile' => 'image', 'link' => 'link']),
                'effect'     => self::f('select', ['slide', 'fade']),
                'per_view'   => self::f('select', ['1', '2', '3', '4']),
                'per_view_m' => self::f('select', ['1', '2']),
                'ratio'      => self::f('select', ['auto', '21x9', '16x9', '3x1', '4x1', '4x3', '1x1']),
            ] + $carousel(true) + ['rounded' => self::f('checkbox', null, ['tab' => 'style', 'def' => 1])] + self::common(false)],
            'text_slider' => ['bi-card-heading', 'media', [
                'slides'     => self::f('repeater', $textSlide, ['def' => [
                    ['title_bn' => 'আসল ওষুধ, ঘরে বসে', 'title_en' => 'Genuine medicine, at your door', 'eyebrow_bn' => 'সারা বাংলাদেশে ডেলিভারি', 'eyebrow_en' => 'Delivery all over Bangladesh',
                     'text_bn' => 'অর্ডার করুন আজই - দ্রুত ও নিরাপদ ডেলিভারি।', 'text_en' => 'Order today - fast and safe delivery.', 'button_bn' => 'এখনই কিনুন', 'button_en' => 'Shop now', 'link' => 'products', 'image' => '', 'bg' => '#0e7673'],
                    ['title_bn' => 'প্রেসক্রিপশন আপলোড করুন', 'title_en' => 'Upload your prescription', 'eyebrow_bn' => 'সহজ অর্ডার', 'eyebrow_en' => 'Easy ordering',
                     'text_bn' => 'ছবি তুলে পাঠান, বাকিটা আমরা করব।', 'text_en' => 'Send a photo, we do the rest.', 'button_bn' => 'আপলোড করুন', 'button_en' => 'Upload', 'link' => 'products', 'image' => '', 'bg' => '#7c3aed'],
                    ['title_bn' => 'প্রতি সপ্তাহে নতুন অফার', 'title_en' => 'New offers every week', 'eyebrow_bn' => 'সাশ্রয় করুন', 'eyebrow_en' => 'Save more',
                     'text_bn' => 'বাছাই করা পণ্যে বিশেষ ছাড়।', 'text_en' => 'Special discounts on selected products.', 'button_bn' => 'অফার দেখুন', 'button_en' => 'See offers', 'link' => 'offers', 'image' => '', 'bg' => '#f0663a'],
                ]]),
                'effect'     => self::f('select', ['fade', 'slide']),
                'align'      => self::f('select', ['left', 'center', 'right']),
                'height'     => self::f('select', ['md', 'sm', 'lg']),
                'shade'      => self::f('select', ['dark', 'light', 'none'], ['tab' => 'style']),
                'text_color' => self::f('select', ['light', 'dark'], ['tab' => 'style']),
            ] + $carousel(true) + self::common(false)],
            'card_slider_3d' => ['bi-collection', 'media', [
                'cards_from' => self::f('select', ['custom', 'featured', 'discounted', 'newest', 'popular']),
                'cards'  => self::f('repeater', ['title_bn' => 'text', 'title_en' => 'text', 'text_bn' => 'textarea', 'text_en' => 'textarea',
                                                 'badge_bn' => 'text', 'badge_en' => 'text', 'image' => 'image', 'link' => 'link'],
                                    ['when' => ['cards_from' => ['custom']]]),
                'limit'  => self::f('number', [3, 20, 9], ['when' => ['cards_from' => ['featured', 'discounted', 'newest', 'popular']]]),
                'ratio'  => self::f('select', ['3x4', '1x1', '4x3', '2x3']),
            ] + $carousel(false) + $title() + self::common(false)],
            'banner_3d' => ['bi-badge-3d', 'media', [
                'slides'     => self::f('repeater', ['image' => 'image', 'image_mobile' => 'image', 'video' => 'text',
                                                     'title_bn' => 'text', 'title_en' => 'text', 'text_bn' => 'textarea', 'text_en' => 'textarea',
                                                     'button_bn' => 'text', 'button_en' => 'text', 'link' => 'link']),
                'effect'     => self::f('select', ['cube', 'coverflow', 'flip', 'fade', 'slide']),
                'height'     => self::f('select', ['md', 'sm', 'lg', 'xl']),
                'align'      => self::f('select', ['left', 'center', 'right']),
                'shade'      => self::f('select', ['dark', 'light', 'none'], ['tab' => 'style']),
                'text_color' => self::f('select', ['light', 'dark'], ['tab' => 'style']),
            ] + $carousel(true) + self::common(false)],
            'promo_slider' => ['bi-megaphone', 'media', [
                'items'      => self::f('repeater', $promoCard, ['def' => $promoDefs]),
                'per_view'   => self::f('select', ['2', '1', '3']),
                'per_view_m' => self::f('select', ['1', '2']),
            ] + $carousel(true) + $title() + self::common(false)],
            'promo_section' => ['bi-percent', 'media', [
                'items'  => self::f('repeater', $promoCard, ['def' => $promoDefs]),
                'layout' => self::f('select', ['feature', 'grid']),
                'cols'   => self::f('select', ['3', '2', '4'], ['when' => ['layout' => ['grid']]]),
            ] + $title() + self::common(false)],
            'gallery' => ['bi-grid-3x3', 'media', [
                'items'   => self::f('repeater', ['image' => 'image', 'link' => 'link', 'caption_bn' => 'text', 'caption_en' => 'text']),
                'layout'  => self::f('select', ['grid', 'carousel']),
                'ratio'   => self::f('select', ['1x1', '4x3', '3x2', '16x9', 'auto']),
                'rounded' => self::f('checkbox', null, ['tab' => 'style', 'def' => 1]),
            ] + $grid('4', '3', '2') + $title() + self::common(false)],
            'banner'     => ['bi-image-alt', 'media', self::sectionFields('banner') + self::common(false)],
            'image_text' => ['bi-layout-split', 'media', self::sectionFields('image_text') + $title() + self::common(true)],
            'video'      => ['bi-play-btn', 'media', self::sectionFields('video') + $title() + self::common(false)],
            // ---------- shop ----------
            'products' => ['bi-grid-3x3-gap', 'shop', self::productFields() + self::common(true)],
            'categories' => ['bi-diagram-3', 'shop', [
                'source' => self::f('select', ['top', 'featured', 'children', 'pick']),
                'parent' => self::f('category', null, ['when' => ['source' => ['children']]]),
                'pick'   => self::f('multi_category', null, ['when' => ['source' => ['pick']]]),
                'limit'  => self::f('number', [1, 48, 12]),
                'style'  => self::f('select', ['circle', 'tile', 'chip']),
                'layout' => self::f('select', ['grid', 'carousel']),
                'view_all' => self::f('link'),
            ] + $grid('6', '4', '3') + $title('Shop by category', 'ক্যাটাগরি অনুযায়ী কিনুন') + self::common(true)],
            'brands' => ['bi-award', 'shop', [
                'source' => self::f('select', ['popular', 'pick']),
                'pick'   => self::f('multi_brand', null, ['when' => ['source' => ['pick']]]),
                'limit'  => self::f('number', [1, 48, 12]),
                'layout' => self::f('select', ['carousel', 'grid']),
                'view_all' => self::f('link', null, ['def' => 'brands']),
            ] + $grid('6', '4', '3') + $title('Popular brands', 'জনপ্রিয় ব্র্যান্ড') + self::common(true)],
            'stores' => ['bi-shop', 'shop', [
                'pick'   => self::f('multi_store'),
                'limit'  => self::f('number', [1, 48, 8]),
                'layout' => self::f('select', ['grid', 'carousel']),
            ] + $grid('4', '3', '2') + $title('Our stores', 'আমাদের স্টোর') + self::common(true)],
            'reviews'      => ['bi-star-half', 'shop', self::sectionFields('reviews') + $title() + self::common(true)],
            // ---------- content ----------
            'posts' => ['bi-journal-text', 'content', [
                'category'   => self::f('select', array_merge(['all'], AdminBlogController::CATEGORIES)),
                'post_tag'   => self::f('text'),
                'post_sort'  => self::f('select', ['latest', 'popular', 'oldest']),
                'limit'      => self::f('number', [1, 12, 4]),
                'post_style' => self::f('select', ['card', 'list', 'overlay', 'featured']),
                'layout'     => self::f('select', ['grid', 'carousel'], ['when' => ['post_style' => ['card', 'overlay']]]),
                'view_all'   => self::f('link', null, ['def' => 'blog']),
                'show_image'    => self::f('checkbox', null, ['def' => 1]),
                'show_category' => self::f('checkbox', null, ['def' => 1]),
                'show_date'     => self::f('checkbox', null, ['def' => 1]),
                'show_excerpt'  => self::f('checkbox', null, ['def' => 1]),
                'show_button'   => self::f('checkbox'),
            ] + $grid('4', '2', '1') + $title('Health tips & articles', 'স্বাস্থ্য টিপস ও লেখা') + self::common(true)],
            // one article shown big: the newest, the most read, or one you choose by its address
            'post_single' => ['bi-newspaper', 'content', [
                'post_pick'  => self::f('select', ['latest', 'popular', 'slug']),
                'category'   => self::f('select', array_merge(['all'], AdminBlogController::CATEGORIES), ['when' => ['post_pick' => ['latest', 'popular']]]),
                'post_slug'  => self::f('text', null, ['when' => ['post_pick' => ['slug']]]),
                'image_side' => self::f('select', ['left', 'right']),
                'show_category' => self::f('checkbox', null, ['def' => 1]),
                'show_date'     => self::f('checkbox', null, ['def' => 1]),
                'show_excerpt'  => self::f('checkbox', null, ['def' => 1]),
                'button_text'   => self::f('text_i18n', null, ['def' => ['en' => 'Read article', 'bn' => 'লেখাটি পড়ুন']]),
            ] + $title() + self::common(true)],
            // blog categories as chips or cards (each opens the blog filtered by that category)
            'post_cats' => ['bi-bookmarks', 'content', [
                'cat_style'  => self::f('select', ['chip', 'card']),
                'show_count' => self::f('checkbox', null, ['def' => 1]),
                'show_all'   => self::f('checkbox', null, ['def' => 1]),
            ] + $grid('5', '3', '2') + $title('Browse articles by topic', 'বিষয় অনুযায়ী লেখা') + self::common(true)],
            'features'     => ['bi-ui-checks-grid', 'content', self::sectionFields('features') + $title() + self::common(true)],
            'testimonials' => ['bi-chat-quote', 'content', self::sectionFields('testimonials') + $title() + self::common(true)],
            'faq'          => ['bi-question-circle', 'content', self::sectionFields('faq') + $title() + self::common(true)],
            'cta'          => ['bi-megaphone', 'content', self::sectionFields('cta') + $title() + self::common(false)],
            // ---------- site ----------
            'track_order'      => ['bi-truck', 'site', self::sectionFields('track_order') + $title() + self::common(true)],
            'prescription_cta' => ['bi-file-earmark-medical', 'site', self::sectionFields('prescription_cta') + $title() + self::common(true)],
            'contact_form'     => ['bi-envelope-paper', 'site', self::common(true)],
            'page_links'       => ['bi-list-ul', 'site', $title('Information', 'তথ্য') + self::common(true)],
        ];
        if (isset(self::SYSTEM[$pageKey])) { // the page's own content (cart, product list ...)
            $w[self::CONTENT_WIDGET] = ['bi-window', 'site', array_diff_key(self::common(false), ['hide_desktop' => 1, 'hide_tablet' => 1, 'hide_mobile' => 1])];
        }
        if (isset(PageBlocks::BLOCKS[$pageKey])) {
            $w['block'] = ['bi-puzzle', 'site', [
                'block' => self::f('select', array_keys(PageBlocks::BLOCKS[$pageKey])),
            ] + $title() + self::common(false)];
        }
        return $w;
    }

    /** Fields of an old section type in the new format. */
    private static function sectionFields(string $type): array
    {
        $out = [];
        foreach (Section::types()[$type][1] ?? [] as $name => $def) {
            $kind = $def[0];
            if ($kind === 'divider') {
                continue;
            }
            $out[$name] = self::f($kind === 'video' ? 'link' : $kind, $def[1] ?? null);
        }
        return $out;
    }

    /* ======================================================================
     * Pages
     * ====================================================================== */

    /** Can this page key be built with the editor? */
    public static function editable(?string $key): bool
    {
        if ($key === null) {
            return false;
        }
        if ($key === 'home' || $key === 'store' || isset(self::SYSTEM[$key])) {
            return true;
        }
        return (bool) preg_match('/^page:[a-z0-9-]{1,180}$/', $key)
            && (bool) Database::getInstance()->fetchColumn('SELECT 1 FROM pages WHERE slug = :s', ['s' => substr($key, 5)]);
    }

    public static function pageUrl(string $key): string
    {
        if ($key === 'product') { // any product shows the layout: the editor opens the best seller
            $slug = Database::getInstance()->fetchColumn("SELECT slug FROM products WHERE status = 'active' AND deleted_at IS NULL ORDER BY sold_count DESC, id LIMIT 1");
            return $slug ? url('product/' . rawurlencode((string) $slug)) : url('products');
        }
        return match (true) {
            isset(self::SYSTEM[$key]) => url($key),
            $key === 'store' => url('store'),
            str_starts_with($key, 'page:') => url('page/' . substr($key, 5)),
            default => url('/'),
        };
    }

    public static function pageName(string $key): string
    {
        if (str_starts_with($key, 'page:')) {
            $p = Database::getInstance()->fetch('SELECT title_en, title_bn FROM pages WHERE slug = :s', ['s' => substr($key, 5)]);
            return $p ? tr($p['title_bn'], $p['title_en']) : substr($key, 5);
        }
        return __('pb_page_' . $key);
    }

    /** Stored row (cached per request), null when there is none or the table is missing. */
    public static function row(string $key): ?array
    {
        if (!array_key_exists($key, self::$rows)) {
            try {
                self::$rows[$key] = Database::getInstance()->fetch('SELECT * FROM page_layouts WHERE page_key = :k', ['k' => $key]) ?: null;
            } catch (Throwable) {
                self::$rows[$key] = null; // not migrated yet
            }
        }
        return self::$rows[$key];
    }

    public static function forget(): void
    {
        self::$rows = [];
    }

    /** '' (visitor view), 'canvas' (inside the editor) or 'preview' (draft preview) - admins only. */
    public static function mode(): string
    {
        if (self::$mode === null) {
            self::$mode = '';
            if ((isset($_GET['pb_canvas']) || isset($_GET['pb_preview'])) && Auth::check() && Auth::type() !== 'customer' && Auth::can('page_builder.view')) {
                self::$mode = isset($_GET['pb_canvas']) ? 'canvas' : 'preview';
            }
        }
        return self::$mode;
    }

    /** The tree to draw on this request: the draft for the editor / preview, else the published one (null = old design). */
    public static function tree(?string $key): ?array
    {
        if (!self::known($key)) {
            return null;
        }
        $row = self::row($key);
        if (!$row) {
            return null;
        }
        $json = self::mode() !== '' ? ($row['draft'] ?? $row['published']) : $row['published'];
        if ($json === null || $json === '') {
            return null;
        }
        $t = json_decode((string) $json, true);
        return is_array($t) && isset($t['sections']) && is_array($t['sections']) ? $t : null;
    }

    /** Is this page drawn by the visual builder on this request? */
    public static function active(?string $key): bool
    {
        return self::tree($key) !== null;
    }

    /** Does the page have its own visible h1 heading widget? (otherwise the page view adds a hidden one) */
    public static function hasH1(string $key): bool
    {
        $found = false;
        self::walk(self::tree($key)['sections'] ?? [], static function (array $n) use (&$found): void {
            if (($n['widget'] ?? '') === 'heading' && ($n['settings']['tag'] ?? '') === 'h1' && empty($n['hidden'])) {
                $found = true;
            }
        });
        return $found;
    }

    private static function walk(array $nodes, callable $fn): void
    {
        foreach ($nodes as $n) {
            if (is_array($n)) {
                $fn($n);
                self::walk($n['children'] ?? [], $fn);
            }
        }
    }

    /* ======================================================================
     * Saving
     * ====================================================================== */

    /** Save the editor's working copy (creates the row on first save). */
    public static function saveDraft(string $key, array $tree, int $userId): void
    {
        $json = json_encode($tree, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        Database::getInstance()->query(
            'INSERT INTO page_layouts (page_key, draft, updated_by, updated_at) VALUES (:k, :d, :u, NOW())
             ON DUPLICATE KEY UPDATE draft = VALUES(draft), updated_by = VALUES(updated_by), updated_at = NOW()',
            ['k' => $key, 'd' => $json, 'u' => $userId]
        );
        unset(self::$rows[$key]);
    }

    /** Publish the draft: visitors see it now; a revision keeps a copy. */
    public static function publish(string $key, int $userId): void
    {
        $db = Database::getInstance();
        $db->transaction(static function (Database $db) use ($key, $userId): void {
            $row = $db->fetch('SELECT * FROM page_layouts WHERE page_key = :k FOR UPDATE', ['k' => $key]);
            if (!$row || $row['draft'] === null) {
                throw new RuntimeException('Nothing to publish');
            }
            $db->query('UPDATE page_layouts SET published = draft, published_at = NOW(), published_by = :u, updated_at = NOW() WHERE id = :id',
                ['u' => $userId, 'id' => (int) $row['id']]);
            $db->insert('page_layout_revisions', ['page_key' => $key, 'data' => $row['draft'], 'label' => 'publish', 'created_by' => $userId]);
            // keep the 30 newest revisions per page
            $keep = $db->fetchColumn('SELECT id FROM page_layout_revisions WHERE page_key = :k ORDER BY id DESC LIMIT 1 OFFSET 29', ['k' => $key]);
            if ($keep) {
                $db->query('DELETE FROM page_layout_revisions WHERE page_key = :k AND id < :id', ['k' => $key, 'id' => (int) $keep]);
            }
        });
        unset(self::$rows[$key]);
    }

    /** Stop using the builder for this page: visitors see the old design again (the draft is kept). */
    public static function unpublish(string $key): void
    {
        Database::getInstance()->query('UPDATE page_layouts SET published = NULL, published_at = NULL, updated_at = NOW() WHERE page_key = :k', ['k' => $key]);
        unset(self::$rows[$key]);
    }

    /** The tree the editor opens with: the draft, else a conversion of the page's current design. */
    public static function editorTree(string $key): array
    {
        $row = self::row($key);
        $json = $row['draft'] ?? $row['published'] ?? null;
        $t = $json ? json_decode((string) $json, true) : null;
        if (is_array($t) && isset($t['sections'])) {
            return self::sanitize($t, $key);
        }
        return self::sanitize(self::fromLegacy($key), $key);
    }

    /* ======================================================================
     * Cleaning (every save goes through this)
     * ====================================================================== */

    public static function newId(): string
    {
        return 'n' . bin2hex(random_bytes(5));
    }

    /** Clean a whole tree from the editor. Unknown types / fields are dropped, values checked by their field kind. */
    public static function sanitize(mixed $tree, string $key): array
    {
        $count = 0;
        $seen = [];
        $widgets = self::widgets($key);
        $sections = [];
        foreach (array_slice(is_array($tree['sections'] ?? null) ? $tree['sections'] : [], 0, 200) as $c) {
            if ($n = self::cleanContainer($c, $widgets, false, $count, $seen)) {
                $sections[] = $n;
            }
        }
        if (isset(self::SYSTEM[$key])) {
            $sections = self::keepContent($sections, $key);
        }
        return ['v' => 1, 'sections' => $sections];
    }

    /**
     * System pages: the "Page content" widget is in the tree exactly once and always visible
     * (extra copies are dropped, a missing one is added at the end, nothing around it may hide it).
     */
    private static function keepContent(array $sections, string $key): array
    {
        $found = false;
        $show = static function (array &$n): void {
            unset($n['hidden']);
            foreach (['hide_desktop', 'hide_tablet', 'hide_mobile'] as $k) {
                if (isset($n['settings'][$k])) {
                    $n['settings'][$k] = 0;
                }
            }
            foreach (['starts_at', 'ends_at'] as $k) {
                if (isset($n['settings'][$k])) {
                    $n['settings'][$k] = '';
                }
            }
        };
        $visit = static function (array &$list) use (&$visit, &$found, $show): bool {
            $has = false;
            foreach ($list as $i => &$n) {
                if (($n['type'] ?? '') === 'widget') {
                    if (($n['widget'] ?? '') !== self::CONTENT_WIDGET) {
                        continue;
                    }
                    if ($found) {
                        unset($list[$i]);
                        continue;
                    }
                    $found = $has = true;
                    $show($n);
                } elseif (!empty($n['children']) && $visit($n['children'])) {
                    $has = true;
                    $show($n);
                }
            }
            unset($n);
            $list = array_values($list);
            return $has;
        };
        $visit($sections);
        if (!$found) {
            $sections[] = self::contentContainer($key);
        }
        return $sections;
    }

    private static function contentContainer(string $key): array
    {
        return self::container([12], [[self::widget(self::CONTENT_WIDGET, [], $key)]], ['margin' => 'none', 'gap' => 'none', 'label' => __('pb_type_page_content')]);
    }

    /**
     * A system page (cart, product list ...): its layout with the page's own HTML where the "Page content" widget is.
     * The content is never lost: when the widget did not print it, it follows the layout.
     */
    public static function wrap(string $key, string $content): string
    {
        self::$content = $content;
        self::$contentDone = false;
        try {
            $html = self::render($key);
        } catch (Throwable $e) {
            error_log('[page layout ' . $key . '] ' . $e->getMessage());
            $html = '';
        }
        $done = self::$contentDone;
        self::$content = null;
        return $done ? $html : $html . $content;
    }

    private static function cleanId(mixed $id, array &$seen): string
    {
        $id = is_string($id) && preg_match(self::ID_RE, $id) && !isset($seen[$id]) ? $id : self::newId();
        $seen[$id] = true;
        return $id;
    }

    private static function cleanContainer(mixed $c, array $widgets, bool $inner, int &$count, array &$seen): ?array
    {
        if (!is_array($c) || ($c['type'] ?? '') !== 'container' || ++$count > self::MAX_NODES) {
            return null;
        }
        $cols = [];
        foreach (array_slice(is_array($c['children'] ?? null) ? $c['children'] : [], 0, 6) as $col) {
            if (!is_array($col) || ($col['type'] ?? '') !== 'column' || ++$count > self::MAX_NODES) {
                continue;
            }
            $kids = [];
            foreach (array_slice(is_array($col['children'] ?? null) ? $col['children'] : [], 0, 60) as $w) {
                if (!is_array($w)) {
                    continue;
                }
                if (($w['type'] ?? '') === 'container') {
                    if (!$inner && ($n = self::cleanContainer($w, $widgets, true, $count, $seen))) { // one level of inner containers
                        $kids[] = $n;
                    }
                    continue;
                }
                $type = (string) ($w['widget'] ?? '');
                if (($w['type'] ?? '') !== 'widget' || !isset($widgets[$type]) || ++$count > self::MAX_NODES) {
                    continue;
                }
                $node = ['id' => self::cleanId($w['id'] ?? null, $seen), 'type' => 'widget', 'widget' => $type,
                         'settings' => self::cleanSettings($widgets[$type][2], is_array($w['settings'] ?? null) ? $w['settings'] : [])];
                if (!empty($w['hidden'])) {
                    $node['hidden'] = true;
                }
                $kids[] = $node;
            }
            $cols[] = ['id' => self::cleanId($col['id'] ?? null, $seen), 'type' => 'column',
                       'settings' => self::cleanSettings(self::columnFields(), is_array($col['settings'] ?? null) ? $col['settings'] : []), 'children' => $kids];
        }
        if (!$cols) {
            $cols[] = ['id' => self::newId(), 'type' => 'column', 'settings' => self::cleanSettings(self::columnFields(), []), 'children' => []];
        }
        $node = ['id' => self::cleanId($c['id'] ?? null, $seen), 'type' => 'container',
                 'settings' => self::cleanSettings(self::containerFields(), is_array($c['settings'] ?? null) ? $c['settings'] : []), 'children' => $cols];
        if (!empty($c['hidden'])) {
            $node['hidden'] = true;
        }
        return $node;
    }

    /** Default value of a field (as stored). */
    public static function defaultOf(array $f): mixed
    {
        $d = $f['def'] ?? null;
        return match ($f['kind']) {
            'text_i18n', 'textarea_i18n', 'html_i18n' => null, // handled by the caller (two keys)
            'checkbox' => (int) ($d ?? 0),
            'number' => $d ?? ($f['extra'][2] ?? 0),
            'select' => $d ?? ($f['extra'][0] ?? ''),
            'multi_category', 'multi_brand', 'multi_store', 'products' => $d ?? [],
            'repeater' => $d ?? [],
            'design' => [],
            default => $d ?? '',
        };
    }

    /** Clean posted settings by a field list (missing fields get their default). */
    public static function cleanSettings(array $fields, array $in): array
    {
        $out = [];
        foreach ($fields as $name => $f) {
            $kind = $f['kind'];
            if ($kind === 'group') {
                continue;
            }
            if (in_array($kind, ['text_i18n', 'textarea_i18n', 'html_i18n'], true)) {
                foreach (['bn', 'en'] as $l) {
                    $k = $name . '_' . $l;
                    $v = array_key_exists($k, $in) ? $in[$k] : ($f['def'][$l] ?? '');
                    $out[$k] = self::cleanValue($kind, $f['extra'] ?? null, $v);
                }
                continue;
            }
            $v = array_key_exists($name, $in) ? $in[$name] : self::defaultOf($f);
            $out[$name] = self::cleanValue($kind, $f['extra'] ?? null, $v, $f);
        }
        return $out;
    }

    private static function cleanValue(string $kind, mixed $extra, mixed $v, array $f = []): mixed
    {
        $str = static fn(int $max) => is_scalar($v) ? mb_substr(trim(str_replace("\0", '', (string) $v)), 0, $max) : '';
        switch ($kind) {
            case 'text':
            case 'text_i18n':
                return preg_replace('/[\r\n]+/', ' ', $str(300));
            case 'textarea':
            case 'textarea_i18n':
                return $str(3000);
            case 'html_i18n':
                return Html::clean(is_string($v) ? mb_substr($v, 0, 100000) : '');
            case 'link':
                $l = $str(500);
                return $l !== '' && Menu::validLink($l) ? $l : '';
            case 'image':
                $p = $str(500);
                if (preg_match('#^uploads/[A-Za-z0-9_\-/]+\.(jpe?g|png|webp|gif)$#i', $p) && !str_contains($p, '..')) {
                    return $p;
                }
                return preg_match('#^https://[^\s<>"\'()]+$#i', $p) ? $p : '';
            case 'select':
                $opts = array_map('strval', (array) $extra);
                $s = is_scalar($v) ? (string) $v : '';
                return in_array($s, $opts, true) ? $s : (string) ($f['def'] ?? ($opts[0] ?? ''));
            case 'number':
                [$min, $max, $def] = (array) $extra + [0, 100, 0];
                return is_numeric($v) ? max($min, min($max, (int) $v)) : $def;
            case 'checkbox':
                return !empty($v) && $v !== '0' ? 1 : 0;
            case 'color':
                return is_string($v) && preg_match('/^#[0-9a-fA-F]{6}$/', $v) ? strtolower($v) : '';
            case 'icon':
                return is_string($v) && preg_match('/^bi-[a-z0-9-]{1,40}$/', $v) ? $v : '';
            case 'anchor':
                return is_string($v) && preg_match('/^[a-z][a-z0-9-]{0,40}$/', $v) ? $v : '';
            case 'category':
            case 'brand':
            case 'slider':
                return is_numeric($v) && (int) $v > 0 ? (int) $v : '';
            case 'store':
                return is_numeric($v) && (int) $v >= 0 && (string) $v !== '' ? (int) $v : '';
            case 'multi_category':
            case 'multi_brand':
                return array_slice(ProductQuery::ints($v), 0, 100);
            case 'multi_store':
                return array_slice(ProductQuery::ints($v, true), 0, 100);
            case 'products':
                return array_slice(ProductQuery::ints($v), 0, 60);
            case 'ids':
                return implode(',', array_slice(ProductQuery::ints($v), 0, 60));
            case 'date':
                return is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? $v : '';
            case 'datetime':
                return is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/', $v) ? $v : '';
            case 'video':
                $u = $str(300);
                return Section::videoEmbed($u) ? $u : '';
            case 'design':
                return PageStyle::cleanDesign($v);
            case 'css':
                return PageStyle::cleanCustom($v);
            case 'classes':
                return PageStyle::cleanClasses($v);
            case 'repeater':
                $items = [];
                foreach (array_slice(is_array($v) ? $v : [], 0, 40) as $it) {
                    if (!is_array($it)) {
                        continue;
                    }
                    $row = [];
                    foreach ((array) $extra as $sub => $sk) {
                        $row[$sub] = self::cleanValue($sk === 'rating' ? 'number' : $sk, $sk === 'rating' ? [1, 5, 5] : null, $it[$sub] ?? '');
                    }
                    $items[] = $row;
                }
                return $items;
        }
        return '';
    }

    /* ======================================================================
     * Rendering
     * ====================================================================== */

    /** HTML of the page's layout. $ctx = the page view's variables (built-in blocks need them). */
    public static function render(string $key, array $ctx = []): string
    {
        $tree = self::tree($key);
        if ($tree === null) {
            return '';
        }
        $canvas = self::mode() === 'canvas';
        unset($ctx['blk'], $ctx['blkTitle'], $ctx['data']);
        $html = '';
        foreach ($tree['sections'] as $c) {
            $html .= self::renderContainer($c, $key, $ctx, false);
        }
        if ($canvas) {
            if ($html === '') {
                $html = '<div class="pb-empty-page"><i class="bi bi-layout-text-window-reverse"></i><b>' . e(__('pbe_empty_page')) . '</b><span>' . e(__('pbe_empty_page_help')) . '</span></div>';
            }
            $html .= '<div class="pb-add-sec" data-pb-add-section><span>' . e(__('pbe_add_section')) . '</span><div class="pb-presets">';
            foreach (self::PRESETS as $i => $p) {
                $html .= '<button type="button" data-pb-preset="' . $i . '" title="' . e(implode(' + ', array_map(static fn($w) => round($w / 12 * 100) . '%', $p))) . '">';
                foreach ($p as $w) {
                    $html .= '<i style="flex:' . $w . '"></i>';
                }
                $html .= '</button>';
            }
            $html .= '</div></div>';
        }
        return '<div class="pb-root' . ($canvas ? ' pb-canvas-root' : '') . '" data-pb-root>' . PageStyle::flush() . $html . '</div>';
    }

    /** d-* classes that hide an element on the chosen screen sizes (phone < 768 ≤ tablet < 992 ≤ computer). */
    private static function hideClasses(array $s): string
    {
        $m = empty($s['hide_mobile']);
        $t = empty($s['hide_tablet']);
        $d = empty($s['hide_desktop']);
        if ($m && $t && $d) {
            return '';
        }
        $c = [$m ? '' : 'd-none'];
        if ($t !== $m) {
            $c[] = $t ? 'd-md-block' : 'd-md-none';
        }
        if ($d !== $t) {
            $c[] = $d ? 'd-lg-block' : 'd-lg-none';
        }
        return ' ' . trim(implode(' ', $c));
    }

    private static function attrs(array $n, bool $canvas, string $kind, string $name = ''): string
    {
        if (!$canvas) {
            return '';
        }
        return ' data-pb-id="' . e($n['id']) . '" data-pb-type="' . $kind . '"' . ($name !== '' ? ' data-pb-name="' . e($name) . '"' : '');
    }

    private static function css(array $pairs): string
    {
        $out = [];
        foreach ($pairs as $prop => $v) {
            if ($v !== '' && $v !== null) {
                $out[] = $prop . ':' . $v;
            }
        }
        return $out ? ' style="' . e(implode(';', $out)) . '"' : '';
    }

    private static function renderContainer(array $c, string $key, array $ctx, bool $inner): string
    {
        $canvas = self::mode() === 'canvas';
        $s = $c['settings'] ?? [];
        $off = !empty($c['hidden']);
        $now = date('Y-m-d\TH:i');
        $scheduledOff = (!empty($s['starts_at']) && $s['starts_at'] > $now) || (!empty($s['ends_at']) && $s['ends_at'] < $now);
        if (!$canvas && ($off || $scheduledOff)) {
            return '';
        }
        $cols = '';
        foreach ($c['children'] ?? [] as $col) {
            $cols .= self::renderColumn($col, $key, $ctx, $inner);
        }
        $width = $inner ? 'boxed' : ($s['width'] ?? 'boxed');
        $gap = ['none' => 0, 'sm' => 2, 'md' => 3, 'lg' => 4][$s['gap'] ?? 'md'] ?? 3;
        $valign = ['start' => ' align-items-start', 'center' => ' align-items-center', 'end' => ' align-items-end'][$s['valign'] ?? ''] ?? '';
        $cls = 'pb-sec pb-w-' . $width . ' pb-pad-' . ($s['padding'] ?? 'none') . ' pb-mb-' . ($s['margin'] ?? 'md')
            . (!empty($s['card']) ? ' pb-card' : '') . (!empty($s['bg_image']) ? ' pb-has-bg pb-ov-' . ($s['bg_overlay'] ?? 'none') : '')
            . ($inner ? ' pb-inner-sec' : '') . self::hideClasses($s) . ($off || $scheduledOff ? ' pb-is-off' : '') . PageStyle::classes((string) $c['id'], $s, ['background-color' => $s['bg'] ?? '', 'color' => $s['color'] ?? '', 'background-image' => $s['bg_image'] ?? '']);
        $style = self::css([
            'background-color' => PageStyle::sets($s, 'background-color') ? '' : ($s['bg'] ?? ''),
            'color' => PageStyle::sets($s, 'color') ? '' : ($s['color'] ?? ''),
            'background-image' => !empty($s['bg_image']) && !PageStyle::sets($s, 'background-image') ? 'url("' . (str_starts_with($s['bg_image'], 'https://') ? $s['bg_image'] : url($s['bg_image'])) . '")' : '',
        ]);
        $row = '<div class="row g-' . $gap . $valign . (!empty($s['reverse_mobile']) ? ' pb-rev-m' : '') . '">' . $cols . '</div>';
        $innerWrap = $width === 'full' ? '<div class="container pb-sec-in">' . $row . '</div>' : ($width === 'stretch' ? '<div class="pb-sec-in px-2 px-lg-3">' . $row . '</div>' : $row);
        $name = trim((string) ($s['label'] ?? '')) !== '' ? (string) $s['label'] : __('pbe_container');
        return '<section class="' . $cls . '"' . (!empty($s['anchor']) ? ' id="' . e($s['anchor']) . '"' : '') . $style . self::attrs($c, $canvas, 'container', $name) . '>' . $innerWrap . '</section>';
    }

    private static function renderColumn(array $col, string $key, array $ctx, bool $inner): string
    {
        $canvas = self::mode() === 'canvas';
        $s = $col['settings'] ?? [];
        $w = (int) ($s['w'] ?? 12) ?: 12;
        $wt = (int) ($s['wt'] ?? 0);
        $wm = (int) ($s['wm'] ?? 12) ?: 12;
        $cls = 'pb-col col-' . $wm . ' col-md-' . ($wt ?: $w) . ' col-lg-' . $w . self::hideClasses($s);
        $body = '';
        foreach ($col['children'] ?? [] as $n) {
            if (($n['type'] ?? '') === 'container') {
                $body .= $inner ? '' : self::renderContainer($n, $key, $ctx, true);
            } else {
                $body .= self::renderWidget($n, $key, $ctx);
            }
        }
        if ($canvas && $body === '') {
            $body = '<div class="pb-col-empty" data-pb-col-add><i class="bi bi-plus-lg"></i><span>' . e(__('pbe_drop_here')) . '</span></div>';
        }
        $innerCls = 'pb-col-in pb-pad-' . ($s['padding'] ?? 'none') . (!empty($s['card']) ? ' pb-card' : '')
            . (['center' => ' justify-content-center', 'end' => ' justify-content-end'][$s['valign'] ?? ''] ?? '') . PageStyle::classes((string) $col['id'], $s, ['background-color' => $s['bg'] ?? '', 'color' => $s['color'] ?? '']);
        return '<div class="' . $cls . '"' . self::attrs($col, $canvas, 'column', __('pbe_column')) . '><div class="' . $innerCls . '"'
            . self::css(['background-color' => PageStyle::sets($s, 'background-color') ? '' : ($s['bg'] ?? ''), 'color' => PageStyle::sets($s, 'color') ? '' : ($s['color'] ?? '')]) . '>' . $body . '</div></div>';
    }

    /** One widget, wrapped (style, visibility). A broken widget never breaks the page. */
    public static function renderWidget(array $n, string $key, array $ctx): string
    {
        $canvas = self::mode() === 'canvas';
        $type = (string) ($n['widget'] ?? '');
        $defs = self::widgets($key);
        if (!isset($defs[$type]) || (!$canvas && !empty($n['hidden']))) {
            return '';
        }
        $set = $n['settings'] ?? [];
        try {
            $inner = self::widgetHtml($type, $set, $key, $ctx);
        } catch (Throwable $e) {
            error_log('[widget ' . $type . '] ' . $e->getMessage());
            $inner = '';
        }
        $name = __('pb_type_' . $type);
        if (trim($inner) === '') {
            if (!$canvas) {
                return '';
            }
            $inner = '<div class="pb-w-empty"><i class="bi ' . e($defs[$type][0]) . '"></i> ' . e(__('pbe_widget_empty', ['name' => $name])) . '</div>';
        }
        $cls = 'pbw pbw-' . $type . (!empty($set['s_card']) ? ' pb-card' : '') . ' pb-pad-' . ($set['s_pad'] ?? 'none')
            . (($set['s_align'] ?? 'inherit') !== 'inherit' ? ' text-' . ['left' => 'start', 'center' => 'center', 'right' => 'end'][$set['s_align']] : '')
            . (($set['s_radius'] ?? 'md') !== 'md' ? ' pb-r-' . $set['s_radius'] : '') . self::hideClasses($set) . (!empty($n['hidden']) ? ' pb-is-off' : '')
            . PageStyle::classes((string) ($n['id'] ?? ''), $set, ['background-color' => $set['s_bg'] ?? '', 'color' => $set['s_color'] ?? '']);
        if ($type === 'products') {
            foreach (['image', 'price', 'regular', 'badge', 'wish', 'cart', 'rating'] as $part) {
                if (isset($set['show_' . $part]) && !(int) $set['show_' . $part]) {
                    $cls .= ' pbw-no-' . $part;
                }
            }
        }
        return '<div class="' . $cls . '"' . (!empty($set['anchor']) ? ' id="' . e($set['anchor']) . '"' : '')
            . self::css(['background-color' => PageStyle::sets($set, 'background-color') ? '' : ($set['s_bg'] ?? ''), 'color' => PageStyle::sets($set, 'color') ? '' : ($set['s_color'] ?? '')])
            . self::attrs($n, $canvas, 'widget', $name) . ($canvas ? ' data-pb-widget="' . e($type) . '"' : '') . '>' . $inner . '</div>';
    }

    /** Heading row of list widgets: title + optional "view all". */
    public static function head(string $title, ?string $more): string
    {
        if ($title === '' && !$more) {
            return '';
        }
        return '<div class="sb-sec-head">' . ($title !== '' ? '<h2>' . e($title) . '</h2>' : '<span></span>')
            . ($more ? '<a href="' . e($more) . '">' . e(__('view_all')) . ' <i class="bi bi-arrow-right"></i></a>' : '') . '</div>';
    }

    /** CSS variables for grid / carousel columns. */
    public static function colsVars(array $set, string $d = '4', string $t = '3', string $m = '2'): string
    {
        return '--cols:' . (int) ($set['cols'] ?? $d) . ';--cols-t:' . (int) ($set['cols_t'] ?? $t) . ';--cols-m:' . (int) ($set['cols_m'] ?? $m);
    }

    private static function widgetHtml(string $type, array $set, string $key, array $ctx): string
    {
        $t = Section::textFn($set);
        if ($type === self::CONTENT_WIDGET) {
            if (self::$content === null || self::$contentDone) {
                return '';
            }
            self::$contentDone = true;
            return self::$content;
        }
        if ($type === 'block') {
            $blk = (string) ($set['block'] ?? '');
            if (!PageBlocks::has($key, $blk) || !$ctx) {
                return '';
            }
            $row = ['id' => 0, 'type' => 'block', 'settings' => json_encode(['block' => $blk]), 'style' => '{}',
                    'title_en' => $set['title_en'] ?? '', 'title_bn' => $set['title_bn'] ?? '', 'is_active' => 1,
                    'settings_block' => $blk]; // the shared templates (e.g. home/_products) read which block they are
            return View::partial('blocks/' . $key . '/' . $blk, $ctx + ['blk' => $row, 'blkTitle' => $t('title')]);
        }
        if (in_array($type, self::SECTION_TYPES, true) || in_array($type, ['reviews', 'features', 'testimonials', 'faq'], true)) {
            $data = Section::data($type, $set);
            if ($data === false) {
                return '';
            }
            $s = ['id' => 0, 'type' => $type, 'title_bn' => $set['title_bn'] ?? '', 'title_en' => $set['title_en'] ?? '',
                  'settings' => json_encode($set), 'style' => '{}'];
            $inner = View::partial('sections/' . $type, ['s' => $s, 'set' => $set, 'd' => $data, 't' => $t]);
            return trim($inner) === '' ? '' : ($type !== 'reviews' ? self::head($t('title'), null) : '') . $inner;
        }
        $data = self::data($type, $set, $key);
        if ($data === false) {
            return '';
        }
        return View::partial('widgets/' . $type, ['set' => $set, 't' => $t, 'd' => $data, 'pageKey' => $key]);
    }

    /** Data a new widget needs (false = nothing to show). */
    private static function data(string $type, array $set, string $key): mixed
    {
        $db = Database::getInstance();
        $limit = static fn(int $d, int $max = 48) => max(1, min($max, (int) ($set['limit'] ?? $d)));
        switch ($type) {
            case 'products':
                $items = ProductQuery::cards($set, $limit(10));
                return $items ? ['items' => $items, 'wished' => ShopController::wishedAmong(array_column($items, 'id')), 'more' => ProductQuery::moreUrl($set)] : false;
            case 'categories':
                $all = array_filter(Category::allById(), static fn($c) => (int) $c['is_active'] === 1);
                $src = $set['source'] ?? 'top';
                if ($src === 'pick') {
                    $rows = [];
                    foreach ((array) ($set['pick'] ?? []) as $id) {
                        if (isset($all[(int) $id])) {
                            $rows[] = $all[(int) $id];
                        }
                    }
                } elseif ($src === 'children') {
                    $p = (int) ($set['parent'] ?? 0);
                    $rows = array_values(array_filter($all, static fn($c) => $p && (int) $c['parent_id'] === $p));
                } else {
                    $rows = array_values(array_filter($all, static fn($c) => $c['parent_id'] === null && ($src !== 'featured' || (int) $c['is_featured'] === 1)));
                }
                if ($src !== 'pick') {
                    usort($rows, static fn($a, $b) => [(int) $b['is_featured'], (int) $a['sort_order'], (int) $a['id']] <=> [(int) $a['is_featured'], (int) $b['sort_order'], (int) $b['id']]);
                }
                $rows = array_slice($rows, 0, $limit(12));
                return $rows ? ['items' => $rows, 'counts' => Storefront::categoryCounts()] : false;
            case 'brands':
                if (($set['source'] ?? 'popular') === 'pick') {
                    $ids = ProductQuery::ints($set['pick'] ?? []);
                    if (!$ids) {
                        return false;
                    }
                    $rows = $db->fetchAll('SELECT * FROM brands WHERE id IN (' . implode(',', $ids) . ') AND is_active = 1');
                    $pos = array_flip($ids);
                    usort($rows, static fn($a, $b) => ($pos[(int) $a['id']] ?? 0) <=> ($pos[(int) $b['id']] ?? 0));
                    $rows = array_slice($rows, 0, $limit(12));
                } else {
                    $rows = Storefront::popularBrands($limit(12));
                }
                return $rows ?: false;
            case 'stores':
                $ids = ProductQuery::ints($set['pick'] ?? []);
                $rows = $db->fetchAll(
                    "SELECT v.id, v.shop_name, v.shop_name_bn, v.slug, v.logo,
                            (SELECT COUNT(*) FROM products p WHERE p.vendor_id = v.id AND p.status = 'active' AND p.deleted_at IS NULL) AS n
                       FROM vendors v WHERE v.status = 'approved' AND v.deleted_at IS NULL"
                    . ($ids ? ' AND v.id IN (' . implode(',', $ids) . ')' : '') . ' ORDER BY n DESC, v.id LIMIT ' . $limit(8)
                );
                return $rows ?: false;
            case 'posts':
            case 'post_single':
                $cat = (string) ($set['category'] ?? 'all');
                $where = "status = 'published' AND published_at <= NOW()";
                $params = [];
                $cols = 'slug, title_en, title_bn, excerpt_en, excerpt_bn, content_en, content_bn, image, category, published_at, views';
                if ($type === 'post_single') {
                    $pick = (string) ($set['post_pick'] ?? 'latest');
                    if ($pick === 'slug') {
                        // a full address may be pasted: the last part is the article's own address
                        $slug = strtolower(trim((string) preg_replace('#^.*/#', '', rtrim(trim((string) ($set['post_slug'] ?? '')), '/'))));
                        if (!preg_match('/^[a-z0-9-]{1,200}$/', $slug)) {
                            return false;
                        }
                        return $db->fetch("SELECT {$cols} FROM blog_posts WHERE {$where} AND slug = :s", ['s' => $slug]) ?: false;
                    }
                    if (in_array($cat, AdminBlogController::CATEGORIES, true)) {
                        $where .= ' AND category = :c';
                        $params['c'] = $cat;
                    }
                    $order = $pick === 'popular' ? 'views DESC, published_at DESC' : 'published_at DESC, id DESC';
                    return $db->fetch("SELECT {$cols} FROM blog_posts WHERE {$where} ORDER BY {$order} LIMIT 1", $params) ?: false;
                }
                if (in_array($cat, AdminBlogController::CATEGORIES, true)) {
                    $where .= ' AND category = :c';
                    $params['c'] = $cat;
                }
                $tag = mb_substr(trim((string) ($set['post_tag'] ?? '')), 0, 60);
                if ($tag !== '') {
                    $where .= ' AND tags LIKE :t';
                    $params['t'] = '%' . addcslashes($tag, '%_\\') . '%';
                }
                $order = ['popular' => 'views DESC, published_at DESC', 'oldest' => 'published_at ASC, id ASC'][$set['post_sort'] ?? ''] ?? 'published_at DESC, id DESC';
                $rows = $db->fetchAll("SELECT {$cols} FROM blog_posts WHERE {$where} ORDER BY {$order} LIMIT " . $limit(4, 12), $params);
                return $rows ?: false;
            case 'post_cats':
                $counts = array_column($db->fetchAll("SELECT category, COUNT(*) AS n FROM blog_posts WHERE status = 'published' AND published_at <= NOW() GROUP BY category"), 'n', 'category');
                $out = [];
                foreach (AdminBlogController::CATEGORIES as $c) {
                    if (!empty($counts[$c])) {
                        $out[$c] = (int) $counts[$c];
                    }
                }
                return $out ?: false;
            case 'slider':
                if (($set['source'] ?? 'banners') !== 'custom') {
                    $pos = in_array($set['position'] ?? '', Banner::POSITIONS, true) ? $set['position'] : 'home_slider';
                    $rows = ($set['source'] ?? '') === 'slider' ? (!empty($set['slider_id']) ? Slider::liveSlides((int) $set['slider_id']) : []) : Storefront::banners($pos, 10);
                    $slides = [];
                    foreach ($rows as $b) {
                        $slides[] = ['image' => $b['image'], 'image_mobile' => $b['image_mobile'] ?? '', 'title' => Banner::title($b), 'text' => Banner::subtitle($b),
                                     'button' => (string) ($b['button_text'] ?? ''), 'href' => $b['link_url'] ? Banner::href($b['link_url']) : null];
                    }
                } else {
                    $slides = [];
                    $t = Section::textFn([]);
                    foreach ((array) ($set['slides'] ?? []) as $s) {
                        if (empty($s['image'])) {
                            continue;
                        }
                        $slides[] = ['image' => $s['image'], 'image_mobile' => $s['image_mobile'] ?? '', 'title' => $t('title', $s), 'text' => $t('text', $s),
                                     'button' => $t('button', $s), 'href' => !empty($s['link']) ? Menu::href($s['link']) : null];
                    }
                }
                return $slides ?: false;
            case 'image_slider':
                $items = array_values(array_filter((array) ($set['slides'] ?? []), static fn($i) => is_array($i) && !empty($i['image'])));
                return $items ?: false;
            case 'text_slider':
                $items = array_values(array_filter((array) ($set['slides'] ?? []), static fn($i) => is_array($i)
                    && (!empty($i['image']) || trim(($i['title_bn'] ?? '') . ($i['title_en'] ?? '') . ($i['text_bn'] ?? '') . ($i['text_en'] ?? '')) !== '')));
                return $items ?: false;
            case 'banner_3d':
                // [image, image_mobile, video (embed URL or file), kind (yt|vimeo|file|''), title, text, button, href]
                $t = Section::textFn([]);
                $slides = [];
                foreach ((array) ($set['slides'] ?? []) as $s) {
                    if (!is_array($s)) {
                        continue;
                    }
                    [$video, $kind] = self::bannerVideo((string) ($s['video'] ?? ''));
                    if (empty($s['image']) && $video === '') {
                        continue;
                    }
                    $slides[] = ['image' => !empty($s['image']) ? PageLayout::img((string) $s['image']) : '',
                                 'image_mobile' => !empty($s['image_mobile']) ? PageLayout::img((string) $s['image_mobile']) : '',
                                 'video' => $video, 'kind' => $kind, 'title' => $t('title', $s), 'text' => $t('text', $s), 'button' => $t('button', $s),
                                 'href' => !empty($s['link']) ? Menu::href((string) $s['link']) : null];
                }
                return $slides ?: false;
            case 'promo_slider':
            case 'promo_section':
                $items = array_values(array_filter((array) ($set['items'] ?? []), static fn($i) => is_array($i)
                    && (!empty($i['image']) || trim(($i['title_bn'] ?? '') . ($i['title_en'] ?? '')) !== '')));
                return $items ?: false;
            case 'card_slider_3d':
                // [image, title, text, badge, href, price, mrp] - own cards, or products picked automatically
                $src = (string) ($set['cards_from'] ?? 'custom');
                if ($src === 'custom') {
                    $t = Section::textFn([]);
                    $cards = [];
                    foreach ((array) ($set['cards'] ?? []) as $c) {
                        if (is_array($c) && !empty($c['image'])) {
                            $cards[] = ['image' => PageLayout::img((string) $c['image']), 'title' => $t('title', $c), 'text' => $t('text', $c), 'badge' => $t('badge', $c),
                                        'href' => !empty($c['link']) ? Menu::href((string) $c['link']) : null, 'price' => null, 'mrp' => null];
                        }
                    }
                    return $cards ?: false;
                }
                $filters = ['in_stock' => 1] + ($src === 'featured' ? ['featured' => 1] : []) + ($src === 'discounted' ? ['discounted' => 1] : []);
                $sort = ['discounted' => 'discount', 'newest' => 'newest'][$src] ?? 'popular';
                $cards = [];
                foreach (Storefront::cards($filters, $sort, max(3, min(20, (int) ($set['limit'] ?? 9)))) as $p) {
                    if (empty($p['image'])) {
                        continue;
                    }
                    $off = Storefront::offPercent($p);
                    $cards[] = ['image' => url($p['image']), 'title' => Storefront::name($p), 'text' => (string) ($p['generic_name'] ?? ''),
                                'badge' => $off >= 1 ? __('pb_off_pct', ['n' => num($off)]) : '', 'href' => Storefront::url($p),
                                'price' => money($p['eff_price']), 'mrp' => $off >= 1 ? money($p['eff_mrp']) : null];
                }
                return count($cards) >= 1 ? $cards : false;
            case 'gallery':
                $items = array_values(array_filter((array) ($set['items'] ?? []), static fn($i) => is_array($i) && !empty($i['image'])));
                return $items ?: false;
            case 'image':
                return !empty($set['image']) ? [] : false;
            case 'icon_list':
                $items = array_values(array_filter((array) ($set['items'] ?? []), 'is_array'));
                return $items ?: false;
            case 'page_links':
                $rows = $db->fetchAll('SELECT slug, title_en, title_bn FROM pages WHERE is_active = 1 ORDER BY sort_order, id');
                return $rows ?: false;
            case 'contact_form':
                return [];
        }
        return [];
    }

    /** Image URL for a stored path or https link. */
    public static function img(string $p): string
    {
        return str_starts_with($p, 'https://') ? $p : url($p);
    }

    /**
     * Video for a banner slide: [src, kind]. YouTube / Vimeo links become a muted, looping embed;
     * an .mp4 / .webm / .ogg file (https link or a path on this site) plays in a <video>. Anything else: ['', ''].
     */
    public static function bannerVideo(string $v): array
    {
        $v = trim($v);
        if ($v === '') {
            return ['', ''];
        }
        if ($emb = Section::videoEmbed($v)) {
            if (str_contains($emb, 'youtube')) {
                $id = substr($emb, strrpos($emb, '/') + 1);
                return [$emb . '?autoplay=1&mute=1&loop=1&playlist=' . $id . '&controls=0&playsinline=1&rel=0&modestbranding=1', 'yt'];
            }
            return [$emb . '?autoplay=1&muted=1&loop=1&background=1', 'vimeo'];
        }
        if (preg_match('#^(https://[^\s"\'<>]+|/?[A-Za-z0-9_\-/.]+)\.(mp4|webm|ogg)(\?[^\s"\'<>]*)?$#i', $v) && !str_contains($v, '..')) {
            return [str_starts_with($v, 'https://') ? $v : url(ltrim($v, '/')), 'file'];
        }
        return ['', ''];
    }

    /* ======================================================================
     * Building trees (conversion, templates)
     * ====================================================================== */

    /** A widget node with the defaults of its fields, $set on top. */
    public static function widget(string $type, array $set = [], string $key = 'home'): array
    {
        $defs = self::widgets($key);
        return ['id' => self::newId(), 'type' => 'widget', 'widget' => $type, 'settings' => self::cleanSettings($defs[$type][2] ?? [], $set)];
    }

    /** A container with columns (widths of 12; tablet / phone widths derived) holding the given widgets per column. */
    public static function container(array $widths, array $columns, array $set = []): array
    {
        $cols = [];
        $n = count($widths);
        foreach ($widths as $i => $w) {
            $wt = $n >= 3 ? ($n === 6 ? 4 : 6) : $w;
            $wm = $n >= 4 ? 6 : 12;
            $cols[] = ['id' => self::newId(), 'type' => 'column',
                       'settings' => self::cleanSettings(self::columnFields(), ['w' => (string) $w, 'wt' => (string) ($wt === $w ? 0 : $wt), 'wm' => (string) $wm]),
                       'children' => array_values($columns[$i] ?? [])];
        }
        return ['id' => self::newId(), 'type' => 'container', 'settings' => self::cleanSettings(self::containerFields(), $set), 'children' => $cols];
    }

    /**
     * The page's current design as a tree, so nothing is lost when the builder is switched on:
     * Home / Store → their built-in blocks and sections in the saved order; CMS page → heading + text (+ contact form)
     * with the information links beside it.
     */
    public static function fromLegacy(string $key): array
    {
        $db = Database::getInstance();
        $sections = [];
        if (str_starts_with($key, 'page:')) {
            $p = $db->fetch('SELECT * FROM pages WHERE slug = :s', ['s' => substr($key, 5)]);
            if (!$p) {
                return ['v' => 1, 'sections' => []];
            }
            $main = [
                self::widget('heading', ['text_bn' => (string) $p['title_bn'], 'text_en' => (string) $p['title_en'], 'tag' => 'h1', 'size' => 'md'], $key),
            ];
            if (trim(strip_tags((string) $p['content_en'] . (string) $p['content_bn'])) !== '') {
                $main[] = self::widget('text', ['body_bn' => (string) $p['content_bn'], 'body_en' => (string) $p['content_en']], $key);
            }
            if ($p['slug'] === 'contact-us') {
                $main[] = self::widget('contact_form', ['s_card' => 0], $key);
            }
            $sections[] = self::container([8, 4], [$main, [self::widget('page_links', [], $key)]], ['margin' => 'md']);
            foreach (self::legacyRows($key) as $r) {
                if ($c = self::legacyContainer($r, $key)) {
                    $sections[] = $c;
                }
            }
            return ['v' => 1, 'sections' => $sections];
        }
        if (isset(self::SYSTEM[$key])) { // sections above the page content, the content, sections below it
            $placed = false;
            foreach (self::legacyRows($key) as $r) {
                if (!$placed && ($r['position'] ?? '') === 'bottom') {
                    $sections[] = self::contentContainer($key);
                    $placed = true;
                }
                if ($c = self::legacyContainer($r, $key)) {
                    $sections[] = $c;
                }
            }
            if (!$placed) {
                $sections[] = self::contentContainer($key);
            }
            return ['v' => 1, 'sections' => $sections];
        }
        $rows = self::legacyRows($key);
        $seen = [];
        foreach ($rows as $r) {
            if ($k = PageBlocks::keyOf($r)) {
                $seen[$k] = true;
            }
        }
        foreach (array_keys(PageBlocks::BLOCKS[$key] ?? []) as $k) { // blocks without a row yet: default order
            if (!isset($seen[$k])) {
                $rows[] = ['position' => 'main', 'type' => 'block', 'settings' => json_encode(['block' => $k]), 'style' => '{}',
                           'title_en' => null, 'title_bn' => null, 'is_active' => 1, 'starts_at' => null, 'ends_at' => null];
            }
        }
        foreach ($rows as $r) {
            if ($c = self::legacyContainer($r, $key)) {
                $sections[] = $c;
            }
        }
        return ['v' => 1, 'sections' => $sections];
    }

    /** The page's own section rows: top, main, bottom (each in its saved order). "All pages" sections stay where they are. */
    private static function legacyRows(string $key): array
    {
        try {
            return Database::getInstance()->fetchAll(
                "SELECT * FROM page_sections WHERE page_key = :k ORDER BY FIELD(position, 'top', 'main', 'bottom'), sort_order, id",
                ['k' => $key]
            );
        } catch (Throwable) {
            return [];
        }
    }

    /** One old section / block row → a one-column container holding the matching widget. */
    private static function legacyContainer(array $r, string $key): ?array
    {
        $set = json_decode((string) ($r['settings'] ?? ''), true) ?: [];
        $style = json_decode((string) ($r['style'] ?? ''), true) ?: [];
        $defs = self::widgets($key);
        $type = (string) $r['type'];
        $titles = ['title_bn' => (string) ($r['title_bn'] ?? ''), 'title_en' => (string) ($r['title_en'] ?? '')];
        if ($type === 'block') {
            $blk = (string) ($set['block'] ?? '');
            if (!isset($defs['block']) || !PageBlocks::has($key, $blk)) {
                return null;
            }
            $w = self::widget('block', ['block' => $blk] + $titles, $key);
        } elseif ($type === 'heading_text') { // heading + text → two widgets
            $w = null;
        } elseif (isset($defs[$type])) {
            $s = $set + $titles + ['s_card' => !isset($style['card']) || !empty($style['card']) ? 1 : 0,
                                   's_bg' => $style['bg'] ?? '', 's_color' => $style['color'] ?? '',
                                   's_pad' => in_array($style['padding'] ?? '', ['none', 'sm', 'md', 'lg'], true) && !empty($style['bg']) ? $style['padding'] : 'none'];
            if ($type === 'products') {
                $s['layout'] = ($set['layout'] ?? 'scroll') === 'grid' ? 'grid' : 'carousel';
                $s['cols'] = (string) ($set['columns'] ?? '5');
                $s['in_categories'] = ProductQuery::ints($set['in_categories'] ?? '');
                $s['in_brands'] = ProductQuery::ints($set['in_brands'] ?? '');
                $s['ids'] = ProductQuery::ints($set['ids'] ?? '');
                $s['source'] = ProductQuery::source($set);
                $s['f_type'] = $set['product_type'] ?? 'any';
                $s['limit'] = (int) ($set['limit'] ?? 8);
            }
            if ($type === 'brands' || $type === 'categories') {
                $s['limit'] = (int) ($set['limit'] ?? 12);
            }
            $w = self::widget($type, $s, $key);
        } else {
            return null;
        }
        $show = $style['show_on'] ?? 'all';
        $cset = ['margin' => 'none', 'label' => (string) ($r['admin_label'] ?? ''),
                 'width' => ($style['width'] ?? '') === 'full' ? 'full' : 'boxed',
                 'hide_desktop' => $show === 'mobile' ? 1 : 0, 'hide_tablet' => $show === 'mobile' ? 1 : 0, 'hide_mobile' => $show === 'desktop' ? 1 : 0,
                 'starts_at' => !empty($r['starts_at']) ? substr(str_replace(' ', 'T', (string) $r['starts_at']), 0, 16) : '',
                 'ends_at' => !empty($r['ends_at']) ? substr(str_replace(' ', 'T', (string) $r['ends_at']), 0, 16) : ''];
        if ($w === null) { // heading_text
            $t = $titles;
            $card = !isset($style['card']) || !empty($style['card']);
            $kids = [];
            if ($t['title_bn'] !== '' || $t['title_en'] !== '') {
                $kids[] = self::widget('heading', ['text_bn' => $t['title_bn'], 'text_en' => $t['title_en'], 'subtitle_bn' => (string) ($set['subtitle_bn'] ?? ''), 'subtitle_en' => (string) ($set['subtitle_en'] ?? ''),
                                                   's_align' => ($set['align'] ?? 'left') === 'center' ? 'center' : 'inherit'], $key);
            }
            if (trim(strip_tags((string) ($set['body_bn'] ?? '') . (string) ($set['body_en'] ?? ''))) !== '') {
                $kids[] = self::widget('text', ['body_bn' => (string) ($set['body_bn'] ?? ''), 'body_en' => (string) ($set['body_en'] ?? '')], $key);
            }
            if (!empty($set['button_link'])) {
                $kids[] = self::widget('button', ['label_bn' => (string) ($set['button_text_bn'] ?? ''), 'label_en' => (string) ($set['button_text_en'] ?? ''), 'link' => (string) $set['button_link']], $key);
            }
            $cset += ['card' => $card ? 1 : 0, 'bg' => $style['bg'] ?? '', 'color' => $style['color'] ?? '', 'padding' => $card ? 'sm' : 'none'];
            $c = self::container([12], [$kids], $cset);
        } else {
            $c = self::container([12], [[$w]], $cset);
        }
        $c['settings']['margin'] = 'none';
        if (!(int) ($r['is_active'] ?? 1)) {
            $c['hidden'] = true;
        }
        return $c;
    }

    /**
     * Ready-made homepage in the agreed order (Phase 4): slider, trust benefits, categories, featured categories,
     * best selling, today's deals, offer products, featured products, health needs, devices, baby care, personal care,
     * medicine, promotional banner, why choose us, how to order, reviews, health tips. (Announcement bar, header,
     * menu and footer are part of every page.) No prescription section, as agreed.
     */
    public static function homeTemplate(): array
    {
        $k = 'home';
        $cat = static function (string $slug): int {
            foreach (Category::allById() as $c) {
                if ($c['slug'] === $slug) {
                    return (int) $c['id'];
                }
            }
            return 0;
        };
        $productRow = static function (string $en, string $bn, array $q) use ($k): array {
            return self::container([12], [[self::widget('products', ['title_en' => $en, 'title_bn' => $bn, 'limit' => 10, 'layout' => 'carousel', 'auto_view_all' => 1] + $q, $k)]], ['margin' => 'md']);
        };
        $byCat = static function (string $en, string $bn, string $slug, string $type) use ($cat, $productRow): array {
            $id = $cat($slug);
            return $productRow($en, $bn, $id ? ['source' => 'category', 'category' => $id] : ['source' => 'product_type', 'product_type' => $type]);
        };
        $trust = [];
        foreach ([['bi-truck', 'Fast delivery', 'দ্রুত ডেলিভারি', 'All over Bangladesh', 'সারা বাংলাদেশে'],
                  ['bi-patch-check', '100% genuine', '১০০% আসল পণ্য', 'From trusted sources', 'বিশ্বস্ত উৎস থেকে'],
                  ['bi-cash-coin', 'Cash on delivery', 'ক্যাশ অন ডেলিভারি', 'Pay when you receive', 'পণ্য হাতে পেয়ে টাকা দিন'],
                  ['bi-headset', 'Pharmacist support', 'ফার্মাসিস্ট সাপোর্ট', 'We are here to help', 'যেকোনো প্রশ্নে পাশে আছি']] as $b) {
            $trust[] = [self::widget('icon_box', ['icon' => $b[0], 'title_en' => $b[1], 'title_bn' => $b[2], 'text_en' => $b[3], 'text_bn' => $b[4], 'layout' => 'left'], $k)];
        }
        $needs = [];
        foreach ([['bi-droplet-half', 'Diabetes care', 'ডায়াবেটিস কেয়ার', 'diabetic-care'],
                  ['bi-bandaid', 'First aid', 'প্রাথমিক চিকিৎসা', 'first-aid'],
                  ['bi-capsule-pill', 'Vitamins & nutrition', 'ভিটামিন ও পুষ্টি', 'nutrition-supplements'],
                  ['bi-heart-pulse', 'Medical devices', 'মেডিক্যাল ডিভাইস', 'medical-devices'],
                  ['bi-balloon-heart', 'Mother & baby', 'মা ও শিশু', 'baby-mom-care'],
                  ['bi-flower1', 'Skin & personal care', 'ত্বক ও পার্সোনাল কেয়ার', 'personal-care']] as $n) {
            $needs[] = [self::widget('icon_box', ['icon' => $n[0], 'title_en' => $n[1], 'title_bn' => $n[2], 'text_en' => '', 'text_bn' => '',
                                                  'link' => $cat($n[3]) ? 'category/' . $n[3] : 'products', 'layout' => 'top', 's_align' => 'center'], $k)];
        }
        return ['v' => 1, 'sections' => [
            self::container([12], [[self::widget('slider', ['source' => 'banners', 'position' => 'home_slider'], $k)]], ['margin' => 'md', 'label' => 'Hero slider']),
            self::container([3, 3, 3, 3], $trust, ['margin' => 'md', 'gap' => 'sm', 'label' => 'Trust benefits']),
            self::container([12], [[self::widget('categories', ['source' => 'top', 'style' => 'circle', 'layout' => 'grid', 'limit' => 12], $k)]], ['margin' => 'md']),
            self::container([12], [[self::widget('categories', ['title_en' => 'Featured categories', 'title_bn' => 'বিশেষ ক্যাটাগরি', 'source' => 'featured', 'style' => 'tile', 'layout' => 'grid', 'cols' => '4', 'cols_t' => '3', 'cols_m' => '2', 'limit' => 8], $k)]], ['margin' => 'md']),
            $productRow('Best selling', 'সবচেয়ে বেশি বিক্রি', ['source' => 'best_selling']),
            $productRow("Today's deals", 'আজকের ডিল', ['source' => 'todays_deals', 'sort' => 'discount']),
            $productRow('Offer products', 'অফারের পণ্য', ['source' => 'offers', 'layout' => 'grid', 'limit' => 10]),
            $productRow('Featured products', 'বিশেষ পণ্য', ['source' => 'featured']),
            self::container([12], [[self::widget('heading', ['text_en' => 'Shop by health needs', 'text_bn' => 'স্বাস্থ্য প্রয়োজন অনুযায়ী কিনুন', 'tag' => 'h2', 'size' => 'sm'], $k)]], ['margin' => 'none']),
            self::container([2, 2, 2, 2, 2, 2], $needs, ['margin' => 'md', 'gap' => 'sm', 'label' => 'Health needs']),
            $byCat('Healthcare devices', 'হেলথকেয়ার ডিভাইস', 'medical-devices', 'equipment'),
            $byCat('Baby care', 'শিশুর যত্ন', 'baby-mom-care', 'baby'),
            $byCat('Personal care', 'পার্সোনাল কেয়ার', 'personal-care', 'beauty'),
            $byCat('Medicine', 'ওষুধ', 'medicine', 'medicine'),
            self::container([12], [[self::widget('block', ['block' => 'banners_middle'], $k)]], ['margin' => 'md', 'label' => 'Promotional banner']),
            self::container([12], [[self::widget('block', ['block' => 'why'], $k)]], ['margin' => 'md']),
            self::container([12], [[self::widget('block', ['block' => 'steps'], $k)]], ['margin' => 'md']),
            self::container([12], [[self::widget('reviews', ['title_en' => 'What our customers say', 'title_bn' => 'গ্রাহকেরা যা বলছেন', 'limit' => 6, 'min_rating' => '4', 'layout' => 'scroll', 'show_summary' => 1, 'show_product' => 1], $k)]], ['margin' => 'md']),
            self::container([12], [[self::widget('posts', ['limit' => 4], $k)]], ['margin' => 'md']),
        ]];
    }

    /* ======================================================================
     * Editor schema
     * ====================================================================== */

    /** Everything the editor needs to draw its panels (labels already translated). */
    public static function schema(string $key): array
    {
        $field = static function (string $name, array $f) use ($key): array {
            $out = ['name' => $name, 'kind' => $f['kind'], 'label' => __('pb_f_' . $name), 'tab' => $f['tab'] ?? 'content'];
            $help = __('pb_f_' . $name . '_help');
            if ($help !== 'pb_f_' . $name . '_help') {
                $out['help'] = $help;
            }
            if ($f['kind'] === 'select') {
                $out['options'] = [];
                foreach ((array) $f['extra'] as $o) {
                    $label = match (true) {
                        in_array($name, ['product_type', 'f_type'], true) && $o !== 'any' => ProductType::label((string) $o),
                        in_array($name, ['w', 'wt', 'wm'], true) => $o === '0' ? __('pb_o_wt_0') : round((int) $o / 12 * 100) . '%',
                        $name === 'position' => __('bpos_' . $o),
                        $name === 'block' => PageBlocks::label($key, (string) $o),
                        $name === 'category' && $f['kind'] === 'select' => __('blogcat_' . $o),
                        default => __('pb_o_' . $name . '_' . $o),
                    };
                    if (in_array($name, ['cols', 'cols_t', 'cols_m', 'columns', 'min_discount', 'min_rating', 'per_view', 'per_view_m'], true)) {
                        $label = $name === 'min_discount' ? ($o === '0' ? __('pb_o_any') : num($o) . '%+') : num($o);
                    }
                    $out['options'][] = [(string) $o, $label];
                }
            }
            if ($f['kind'] === 'number') {
                $out['min'] = $f['extra'][0];
                $out['max'] = $f['extra'][1];
            }
            if ($f['kind'] === 'repeater') {
                $out['sub'] = [];
                foreach ((array) $f['extra'] as $sub => $sk) {
                    $out['sub'][] = ['name' => $sub, 'kind' => $sk, 'label' => __('pb_f_' . preg_replace('/_(bn|en)$/', '', $sub)) . (preg_match('/_(bn|en)$/', $sub, $m) ? ' (' . ($m[1] === 'bn' ? 'বাংলা' : 'English') . ')' : '')];
                }
            }
            foreach (['when', 'closed'] as $k) {
                if (isset($f[$k])) {
                    $out[$k] = $f[$k];
                }
            }
            if ($f['kind'] === 'group') {
                $out['label'] = __('pbe_g_' . $name);
            }
            return $out;
        };
        $fields = static function (array $list) use ($field): array {
            $out = [];
            foreach ($list as $n => $f) {
                $out[] = $field($n, $f);
            }
            return $out;
        };
        $widgets = [];
        foreach (self::widgets($key) as $type => [$icon, $group, $f]) {
            $defaults = self::cleanSettings($f, []);
            $widgets[$type] = ['icon' => $icon, 'group' => $group, 'label' => __('pb_type_' . $type), 'desc' => __('pb_desc_' . $type), 'fields' => $fields($f), 'defaults' => $defaults]
                + ($type === self::CONTENT_WIDGET ? ['fixed' => true] : []);
        }
        $db = Database::getInstance();
        $cats = [];
        $byParent = [];
        foreach (Category::allById() as $c) {
            $byParent[(int) ($c['parent_id'] ?? 0)][] = $c;
        }
        $addCats = static function (int $parent, int $depth) use (&$addCats, &$cats, $byParent): void {
            foreach ($byParent[$parent] ?? [] as $c) {
                $cats[] = [(int) $c['id'], str_repeat('— ', $depth) . Category::label($c)];
                $addCats((int) $c['id'], $depth + 1);
            }
        };
        $addCats(0, 0);
        $brands = array_map(static fn($b) => [(int) $b['id'], (string) $b['name']], $db->fetchAll('SELECT id, name FROM brands ORDER BY name LIMIT 2000'));
        $stores = array_merge([[0, __('pbe_own_store')]], array_map(static fn($v) => [(int) $v['id'], (string) $v['shop_name']],
            $db->fetchAll("SELECT id, shop_name FROM vendors WHERE status = 'approved' AND deleted_at IS NULL ORDER BY shop_name LIMIT 2000")));
        return [
            'widgets'   => $widgets,
            'groups'    => array_map(static fn($g) => [$g, __('pbe_grp_' . $g)], self::GROUPS),
            'container' => $fields(self::containerFields()),
            'column'    => $fields(self::columnFields()),
            'containerDefaults' => self::cleanSettings(self::containerFields(), []),
            'columnDefaults' => self::cleanSettings(self::columnFields(), []),
            'presets'   => self::PRESETS,
            'design'    => PageStyle::schema(),
            'lists'     => ['category' => $cats, 'brand' => $brands, 'store' => $stores, 'slider' => Slider::options()],
        ];
    }
}
