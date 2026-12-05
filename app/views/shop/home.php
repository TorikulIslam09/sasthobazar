<?php
/**
 * Storefront home.
 * Vars: $banners, $categories, $flash, $flashProgress, $sections[flash|featured|offers|newest], $brands, $wished
 */
$row = static function (array $items, array $wished, array $progress = []): string {
    $html = '';
    foreach ($items as $p) {
        $html .= View::partial('shop/_card', ['p' => $p, 'wished' => isset($wished[(int) $p['id']]), 'progress' => $progress[(int) $p['id']] ?? null]);
    }
    return $html;
};
// Default slides when no banner has been uploaded yet
$defaultSlides = [
    ['title' => __('slide1_title'), 'sub' => __('slide1_sub'), 'btn' => __('shop_now'), 'link' => url('products'), 'bg' => 'linear-gradient(120deg,#0e7673,#13a39e)'],
    ['title' => __('slide2_title'), 'sub' => __('slide2_sub'), 'btn' => __('best_offers'), 'link' => url('products?sort=discount'), 'bg' => 'linear-gradient(120deg,#f0663a,#f59e0b)'],
    ['title' => __('slide3_title'), 'sub' => __('free_delivery_over', ['amount' => money(setting('free_shipping_threshold', 0))]), 'btn' => __('shop_now'), 'link' => url('products?sort=popular'), 'bg' => 'linear-gradient(120deg,#0a5a58,#1d4e89)'],
];
$hasProducts = $sections['featured'] || $sections['newest'] || $sections['flash'] || $sections['offers'];
// shown when the shop has no products yet (not a block: it disappears by itself)
?>
<h1 class="visually-hidden"><?= e(__('app_name') . ' – ' . __('home_h1')) ?></h1>
<?= PageLayout::active('home') ? PageLayout::render('home', get_defined_vars()) : PageBlocks::render('home', get_defined_vars()) ?>
<?php if (!$hasProducts && !PageLayout::active('home')): ?>
    <section class="sb-block sb-empty">
        <i class="bi bi-box-seam"></i>
        <p class="mb-0"><?= e(__('shop_no_products_yet')) ?></p>
    </section>
<?php endif; ?>
