<?php
/**
 * Phone / tablet drawer menu (opened by the ☰ button in the header and by "Categories" in the bottom bar).
 * Two tabs: "Menu" (account, quick actions, menu links, my account, help pages) and "Categories"
 * (top categories with their sub-categories). The trigger's data-sb-tab="menu|cats" picks the tab.
 * Vars from the layout: $user, $isCustomer, $siteName, $siteLogo, $footerPages, $menuLink, $current.
 */
$isOn = static fn(string $path): bool => $path === '' ? $current === '' : ($current === $path || str_starts_with($current, $path . '/'));
// categories: one light query (active only), children grouped under their parent
$dwCats = [];
$dwKids = [];
try {
    foreach (Database::getInstance()->fetchAll('SELECT id, parent_id, name_en, name_bn, slug, icon FROM categories WHERE is_active = 1 ORDER BY sort_order, id') as $c) {
        $dwCats[(int) $c['id']] = $c;
    }
    foreach ($dwCats as $c) {
        if ($c['parent_id'] !== null && isset($dwCats[(int) $c['parent_id']])) {
            $dwKids[(int) $c['parent_id']][] = $c;
        }
    }
} catch (Throwable) {
    $dwCats = [];
}
$dwTop = array_filter($dwCats, static fn($c) => $c['parent_id'] === null || !isset($dwCats[(int) $c['parent_id']]));
$catUrl = static fn(array $c): string => url('category/' . rawurlencode($c['slug']));
$phone = trim((string) setting('contact_phone', ''));
$rxOn = Prescription::requestsEnabled();
// header + mobile menu links, without duplicates and without what the quick tiles already offer
$seen = [url('offers') => 1, url('track') => 1, url('brands') => 1];
if ($rxOn) {
    $seen[url('prescription')] = 1;
}
$menuItems = [];
foreach (array_merge(Menu::items('header'), Menu::items('mobile')) as $m) {
    $h = Menu::href((string) $m['url']);
    if ($h === null || isset($seen[rtrim($h, '/') ?: '/']) || isset($seen[$h])) {
        continue;
    }
    $seen[$h] = 1;
    $seen[rtrim($h, '/') ?: '/'] = 1;
    $menuItems[] = $m;
}
// icon for links that have none
$iconOf = static function (array $m): string {
    if (!empty($m['icon'])) {
        return (string) $m['icon'];
    }
    $p = trim((string) parse_url((string) $m['url'], PHP_URL_PATH), '/');
    return match (true) {
        $p === '' || $p === 'home'           => 'bi-house',
        $p === 'store'                       => 'bi-shop',
        $p === 'products'                    => 'bi-grid-3x3-gap',
        str_starts_with($p, 'category/')     => 'bi-tag',
        str_starts_with($p, 'page/')         => 'bi-info-circle',
        default                              => 'bi-chevron-right',
    };
};
$hasContact = (bool) array_filter($footerPages, static fn($p) => $p['slug'] === 'contact-us');
?>
<div class="offcanvas offcanvas-start sb-drawer" tabindex="-1" id="sbCatMenu" aria-labelledby="sbDrawerTitle">
    <div class="sb-dw-head">
        <a href="<?= e(url('/')) ?>" class="sb-logo" id="sbDrawerTitle">
            <?php if ($siteLogo !== ''): ?><img src="<?= e(url($siteLogo)) ?>" alt="<?= e($siteName) ?>" class="sb-logo-img"><?php else: ?><span class="sb-logo-mark"><i class="bi bi-heart-pulse-fill"></i></span><span><?= e($siteName) ?></span><?php endif; ?>
        </a>
        <button type="button" class="sb-dw-x" data-bs-dismiss="offcanvas" aria-label="<?= e(__('close')) ?>"><i class="bi bi-x-lg"></i></button>
    </div>

    <div class="sb-dw-user">
        <?php if (!$user): ?>
            <span class="sb-dw-avatar"><i class="bi bi-person"></i></span>
            <div class="sb-dw-who">
                <b><?= e(__('dw_welcome')) ?></b>
                <small><?= e(__('dw_login_hint')) ?></small>
            </div>
            <div class="sb-dw-auth">
                <a href="<?= e(url('login')) ?>" class="btn btn-primary btn-sm"><?= e(__('login')) ?></a>
                <a href="<?= e(url('register')) ?>" class="btn btn-outline-primary btn-sm"><?= e(__('register')) ?></a>
            </div>
        <?php else: $first = explode(' ', trim((string) $user['name']))[0]; ?>
            <span class="sb-dw-avatar is-in"><?= e(mb_strtoupper(mb_substr($first, 0, 1))) ?></span>
            <div class="sb-dw-who">
                <b><?= e(__('dw_hello', ['name' => $first])) ?></b>
                <small><?= e(num((string) ($user['phone'] ?? '')) ?: (string) ($user['email'] ?? '')) ?></small>
            </div>
            <a class="sb-dw-go" href="<?= e(url($isCustomer ? 'account' : Auth::homeUrl())) ?>" aria-label="<?= e(__('my_account')) ?>"><i class="bi bi-chevron-right"></i></a>
        <?php endif; ?>
    </div>

    <div class="sb-dw-tabs" role="tablist">
        <button type="button" role="tab" class="on" id="sbDwTabMenu" data-dw-tab="menu" aria-controls="sbDwMenu" aria-selected="true"><i class="bi bi-list"></i> <?= e(__('menu')) ?></button>
        <button type="button" role="tab" id="sbDwTabCats" data-dw-tab="cats" aria-controls="sbDwCats" aria-selected="false" tabindex="-1"><i class="bi bi-grid"></i> <?= e(__('categories')) ?></button>
    </div>

    <div class="offcanvas-body sb-dw-body">
        <!-- Menu -->
        <div class="sb-dw-pane" id="sbDwMenu" role="tabpanel" aria-labelledby="sbDwTabMenu">
            <div class="sb-dw-quick">
                <?php if ($rxOn): ?><a href="<?= e(url('prescription')) ?>"><i class="bi bi-file-earmark-medical"></i><span><?= e(__('dw_rx')) ?></span></a><?php endif; ?>
                <a href="<?= e(url('offers')) ?>"><i class="bi bi-lightning-charge"></i><span><?= e(__('offers')) ?></span></a>
                <a href="<?= e(url('track')) ?>"><i class="bi bi-truck"></i><span><?= e(__('track_order')) ?></span></a>
                <a href="<?= e(url('brands')) ?>"><i class="bi bi-award"></i><span><?= e(__('brands')) ?></span></a>
            </div>

            <nav class="sb-dw-list" aria-label="<?= e(__('menu')) ?>">
                <?php if (!$menuItems): ?>
                    <a class="sb-menu-link<?= $isOn('') ? ' on' : '' ?>" href="<?= e(url('/')) ?>"><i class="bi bi-house"></i> <?= e(__('home')) ?></a>
                    <a class="sb-menu-link<?= $isOn('store') ? ' on' : '' ?>" href="<?= e(url('store')) ?>"><i class="bi bi-shop"></i> <?= e(__('store')) ?></a>
                <?php endif; ?>
                <?php foreach ($menuItems as $m): ?>
                    <?= $menuLink($m, 'sb-menu-link' . (Menu::isCurrent((string) $m['url']) ? ' on' : ''), '<i class="bi ' . e($iconOf($m)) . '"></i> ' . e(Menu::label($m))) ?>
                <?php endforeach; ?>
            </nav>

            <?php if ($isCustomer): ?>
                <h3 class="sb-dw-h"><?= e(__('my_account')) ?></h3>
                <nav class="sb-dw-list">
                    <a class="sb-menu-link<?= $isOn('account/orders') ? ' on' : '' ?>" href="<?= e(url('account/orders')) ?>"><i class="bi bi-bag"></i> <?= e(__('my_orders')) ?></a>
                    <a class="sb-menu-link<?= $isOn('account/addresses') ? ' on' : '' ?>" href="<?= e(url('account/addresses')) ?>"><i class="bi bi-geo-alt"></i> <?= e(__('my_addresses')) ?></a>
                    <a class="sb-menu-link<?= $isOn('account/wishlist') ? ' on' : '' ?>" href="<?= e(url('account/wishlist')) ?>"><i class="bi bi-heart"></i> <?= e(__('wishlist')) ?></a>
                    <a class="sb-menu-link<?= $isOn('account/support') ? ' on' : '' ?>" href="<?= e(url('account/support')) ?>"><i class="bi bi-headset"></i> <?= e(__('my_tickets')) ?></a>
                </nav>
            <?php elseif ($user && Auth::isStaff()): ?>
                <nav class="sb-dw-list mt-2"><a class="sb-menu-link" href="<?= e(url('admin')) ?>"><i class="bi bi-speedometer2"></i> <?= e(__('admin_panel')) ?></a></nav>
            <?php elseif ($user && Auth::type() === 'vendor'): ?>
                <nav class="sb-dw-list mt-2"><a class="sb-menu-link" href="<?= e(url('vendor-panel')) ?>"><i class="bi bi-shop"></i> <?= e(__('vendor_panel')) ?></a></nav>
            <?php elseif (!$user && setting('vendor_registration_enabled', true)): ?>
                <h3 class="sb-dw-h"><?= e(__('want_to_sell')) ?></h3>
                <nav class="sb-dw-list">
                    <a class="sb-menu-link" href="<?= e(url('vendor-panel/register')) ?>"><i class="bi bi-shop"></i> <?= e(__('vendor_register')) ?></a>
                    <a class="sb-menu-link" href="<?= e(url('vendor-panel/login')) ?>"><i class="bi bi-box-arrow-in-right"></i> <?= e(__('vendor_login')) ?></a>
                </nav>
            <?php endif; ?>

            <?php if ($footerPages || !$hasContact): ?>
                <h3 class="sb-dw-h"><?= e(__('dw_help')) ?></h3>
                <nav class="sb-dw-list">
                    <?php foreach ($footerPages as $fp): ?>
                        <a class="sb-menu-link<?= $isOn('page/' . $fp['slug']) ? ' on' : '' ?>" href="<?= e(url('page/' . $fp['slug'])) ?>"><i class="bi <?= $fp['slug'] === 'contact-us' ? 'bi-envelope' : 'bi-info-circle' ?>"></i> <?= e(tr($fp['title_bn'], $fp['title_en'])) ?></a>
                    <?php endforeach; ?>
                    <?php if (!$hasContact): ?><a class="sb-menu-link" href="<?= e(url('page/contact-us')) ?>"><i class="bi bi-envelope"></i> <?= e(__('contact_us')) ?></a><?php endif; ?>
                </nav>
            <?php endif; ?>
        </div>

        <!-- Categories -->
        <div class="sb-dw-pane" id="sbDwCats" role="tabpanel" aria-labelledby="sbDwTabCats" hidden>
            <nav class="sb-dw-cats" aria-label="<?= e(__('categories')) ?>">
                <?php foreach ($dwTop as $c): $id = (int) $c['id']; $kids = $dwKids[$id] ?? []; $open = $kids && array_filter($kids, static fn($k) => $isOn('category/' . $k['slug'])); // a sub-category is open now ?>
                    <div class="sb-dw-cat<?= $open ? ' open' : '' ?>">
                        <div class="sb-dw-cat-row">
                            <a href="<?= e($catUrl($c)) ?>" class="<?= $isOn('category/' . $c['slug']) ? 'on' : '' ?>"><i class="bi <?= e($c['icon'] ?: 'bi-grid') ?>"></i> <?= e(Category::label($c)) ?></a>
                            <?php if ($kids): ?>
                                <button type="button" class="sb-dw-cat-tog" data-dw-cat aria-expanded="<?= $open ? 'true' : 'false' ?>" aria-controls="sbDwSub<?= $id ?>" aria-label="<?= e(__('dw_show_sub', ['name' => Category::label($c)])) ?>"><i class="bi bi-chevron-down"></i></button>
                            <?php endif; ?>
                        </div>
                        <?php if ($kids): ?>
                            <div class="sb-dw-sub" id="sbDwSub<?= $id ?>"<?= $open ? '' : ' hidden' ?>>
                                <a href="<?= e($catUrl($c)) ?>" class="sb-dw-all"><?= e(__('dw_all_in', ['name' => Category::label($c)])) ?></a>
                                <?php foreach ($kids as $k): ?>
                                    <a href="<?= e($catUrl($k)) ?>" class="<?= $isOn('category/' . $k['slug']) ? 'on' : '' ?>"><?= e(Category::label($k)) ?></a>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
                <a href="<?= e(url('products')) ?>" class="sb-dw-allprod"><i class="bi bi-grid-3x3-gap"></i> <?= e(__('dw_all_products')) ?> <i class="bi bi-arrow-right ms-auto"></i></a>
            </nav>
        </div>
    </div>

    <div class="sb-dw-foot">
        <?php if ($phone !== ''): ?>
            <a href="tel:<?= e($phone) ?>" class="sb-dw-call"><i class="bi bi-telephone"></i><span><small><?= e(__('hotline')) ?></small><b><?= e(num($phone)) ?></b></span></a>
        <?php endif; ?>
        <?= View::partial('partials/lang_switch', ['class' => 'sb-dw-lang']) ?>
        <?php if ($user): ?>
            <form method="post" action="<?= e(url('logout')) ?>" class="m-0"><?= csrf_field() ?>
                <button class="sb-dw-out" title="<?= e(__('logout')) ?>" aria-label="<?= e(__('logout')) ?>"><i class="bi bi-box-arrow-right"></i></button>
            </form>
        <?php endif; ?>
    </div>
</div>
