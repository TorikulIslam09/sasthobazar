<?php
/** Admin panel layout: top bar (menu toggle, language, store link, notification bell, user menu) + permission-based sidebar. */
$user = Auth::user();
$unread = Notification::unreadCount((int) $user['id']);
$latest = Notification::latest((int) $user['id'], 8);
// Inside the edit popup (an iframe): page content only, no top bar / sidebar.
$inModal = ($_SERVER['HTTP_SEC_FETCH_DEST'] ?? '') === 'iframe' || isset($_GET['modal']);
?>
<!doctype html>
<html lang="<?= e(lang()) ?>">
<head>
<?= View::partial('partials/head', ['title' => $title ?? '']) ?>
</head>
<body class="admin-body lang-<?= e(lang()) ?><?= $inModal ? ' admin-in-modal' : '' ?>">
<?php if (!$inModal): ?><?= View::partial('partials/view_as_bar') ?><?php endif; ?>
<?php if ($inModal): ?>
<main class="p-3 p-lg-4 admin-main">
    <?= View::partial('partials/flash') ?>
    <?= preg_replace('/<!--setnav:start-->.*?<!--setnav:end-->/s', '', $content) /* popup: no settings menu */ ?>
</main>
<?php else: ?>
<script>try{if(localStorage.getItem("sb_side_mini")==="1"&&innerWidth>=992)document.body.classList.add("side-mini")}catch(e){}</script>

<?php
$pulse = AdminNav::pulse();
$today = $pulse['today'];
$badges = $pulse['badges'];
$initial = mb_strtoupper(mb_substr(trim((string) $user['name']), 0, 1)) ?: 'A';
$newItems = array_values(array_filter([
    ['products.create', 'admin/products/create', 'bi-capsule', __('tb_new_product')],
    ['inventory.adjust', 'admin/inventory/stock-in', 'bi-box-arrow-in-down', __('inv_stock_in')],
    ['purchase_orders.create', 'admin/purchase-orders/create', 'bi-clipboard-check', __('tb_new_po')],
    ['customers.create', 'admin/customers/create', 'bi-person-plus', __('tb_new_customer')],
    ['coupons.create', 'admin/coupons/create', 'bi-ticket-perforated', __('tb_new_coupon')],
    ['banners.create', 'admin/banners/create', 'bi-images', __('tb_new_banner')],
    ['expenses.create', 'admin/finance/expenses/create', 'bi-wallet2', __('tb_new_expense')],
], static fn($i) => can($i[0])));
$pill = static function (string $module, string $href, string $icon, string $title) use ($badges): string {
    if (!can($module . '.view')) {
        return '';
    }
    $n = (int) ($badges[$module][0] ?? 0);
    return '<a class="tb-pill tb-pill-' . e($module) . '" href="' . e(url($href)) . '" data-tb-badge="' . e($module) . '" title="' . e($title) . '" aria-label="' . e($title) . '"' . ($n ? '' : ' hidden') . '>'
        . '<i class="bi ' . e($icon) . '"></i><span data-tb-n>' . e($n > 99 ? '99+' : num($n)) . '</span></a>';
};
?>
<header class="navbar navbar-dark bg-brand sticky-top shadow-sm px-2 admin-topbar flex-nowrap" data-tb-pulse="<?= e(url('admin/pulse')) ?>">
    <div class="d-flex align-items-center gap-1 gap-sm-2 tb-left">
        <button class="tb-icon d-lg-none" type="button" data-bs-toggle="offcanvas" data-bs-target="#adminSidebar" aria-controls="adminSidebar" aria-label="<?= e(__('menu')) ?>"><i class="bi bi-list"></i></button>
        <button class="tb-icon d-none d-lg-inline-flex" type="button" data-side-mini title="<?= e(__('tb_toggle_menu')) ?>" aria-label="<?= e(__('tb_toggle_menu')) ?>"><i class="bi bi-layout-sidebar-inset"></i></button>
        <a class="navbar-brand fw-bold me-0 d-flex align-items-center gap-2" href="<?= e(url('admin')) ?>">
            <i class="bi bi-heart-pulse-fill"></i><span class="d-none d-sm-inline"><?= e(__('app_name')) ?></span>
        </a>
    </div>

    <button type="button" class="tb-search" data-qs-open aria-label="<?= e(__('tb_search')) ?>">
        <i class="bi bi-search"></i><span class="tb-search-ph"><?= e(__('tb_search_ph')) ?></span><kbd class="d-none d-xl-inline">Ctrl K</kbd>
    </button>

    <div class="d-flex align-items-center gap-1 gap-sm-2 tb-right">
        <?php if ($today !== null): ?>
            <a class="tb-today d-none d-xl-flex" href="<?= e(url('admin/orders')) ?>" title="<?= e(__('tb_today_title')) ?>">
                <i class="bi bi-graph-up-arrow"></i>
                <span class="tb-today-txt"><small><?= e(__('tb_today')) ?></small><strong data-tb-total><?= e(money($today['total'])) ?></strong></span>
                <span class="tb-today-n"><b data-tb-orders><?= e(num($today['orders'])) ?></b> <?= e(__('tb_orders_short')) ?></span>
            </a>
        <?php endif; ?>
        <span class="d-none d-md-flex gap-1">
            <?= $pill('orders', 'admin/orders?status=pending', 'bi-hourglass-split', __('tb_pending_orders')) ?>
            <?= $pill('prescriptions', 'admin/orders?status=prescription_review', 'bi-file-medical', __('tb_rx_review')) ?>
            <?= $pill('ai_chat', 'admin/ai-chat?view=staff', 'bi-chat-dots', __('tb_chats_waiting')) ?>
        </span>
        <?php if ($newItems): ?>
            <div class="dropdown">
                <button class="tb-new" data-bs-toggle="dropdown" aria-expanded="false"><i class="bi bi-plus-lg"></i><span class="d-none d-lg-inline"> <?= e(__('tb_new')) ?></span></button>
                <ul class="dropdown-menu dropdown-menu-end shadow tb-menu">
                    <li><h6 class="dropdown-header"><?= e(__('tb_create')) ?></h6></li>
                    <?php foreach ($newItems as [, $href, $icon, $label]): ?>
                        <li><a class="dropdown-item" href="<?= e(url($href)) ?>"><i class="bi <?= e($icon) ?>"></i> <?= e($label) ?></a></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>
        <a class="tb-icon d-none d-md-inline-flex" href="<?= e(url('/')) ?>" target="_blank" rel="noopener" title="<?= e(__('visit_store')) ?>" aria-label="<?= e(__('visit_store')) ?>"><i class="bi bi-shop"></i></a>
        <button class="tb-icon d-none d-lg-inline-flex" type="button" data-fullscreen title="<?= e(__('tb_fullscreen')) ?>" aria-label="<?= e(__('tb_fullscreen')) ?>"><i class="bi bi-arrows-fullscreen"></i></button>
        <?= View::partial('partials/lang_switch', ['class' => 'tb-icon tb-lang']) ?>

        <!-- Notification bell (refreshed by AJAX polling, see app.js) -->
        <div class="dropdown" data-notif-poll="<?= e(url('admin/notifications/poll')) ?>" data-notif-read="<?= e(url('admin/notifications/read-all')) ?>"
             data-notif-last="<?= $latest ? (int) $latest[0]['id'] : 0 ?>" data-notif-empty="<?= e(__('no_notifications')) ?>">
            <button class="tb-icon position-relative" data-bs-toggle="dropdown" aria-expanded="false" title="<?= e(__('notifications')) ?>" aria-label="<?= e(__('notifications')) ?>">
                <i class="bi bi-bell"></i>
                <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger" data-notif-count <?= $unread > 0 ? '' : 'hidden' ?>><?= e($unread > 99 ? '99+' : num($unread)) ?></span>
            </button>
            <div class="dropdown-menu dropdown-menu-end p-0 notif-menu shadow">
                <div class="d-flex justify-content-between align-items-center px-3 py-2 border-bottom">
                    <strong class="small"><?= e(__('notifications')) ?></strong>
                    <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none" data-notif-readall <?= $unread > 0 ? '' : 'hidden' ?>><?= e(__('mark_all_read')) ?></button>
                </div>
                <div data-notif-list>
                    <?php if (!$latest): ?>
                        <div class="text-center text-muted small py-4"><i class="bi bi-bell-slash fs-4 d-block mb-1"></i><?= e(__('no_notifications')) ?></div>
                    <?php else: foreach ($latest as $n): ?>
                        <a class="dropdown-item small py-2 d-flex gap-2 <?= $n['read_at'] ? '' : 'fw-semibold bg-light' ?>" href="<?= e(url('admin/notifications/' . (int) $n['id'] . '/open')) ?>">
                            <i class="bi <?= e(Notification::icon((string) $n['type'])) ?> text-brand"></i>
                            <span class="min-w-0"><span class="d-block text-truncate"><?= e($n['title']) ?></span><span class="d-block text-muted fw-normal" style="font-size:.75rem"><?= e(dt($n['created_at'], 'd M, h:i A')) ?></span></span>
                        </a>
                    <?php endforeach; endif; ?>
                </div>
                <a class="d-block text-center small py-2 border-top text-decoration-none" href="<?= e(url('admin/notifications')) ?>"><?= e(__('view_all')) ?></a>
            </div>
        </div>

        <!-- User menu -->
        <div class="dropdown">
            <button class="tb-user" data-bs-toggle="dropdown" aria-expanded="false">
                <?php if (!empty($user['avatar'])): ?><img src="<?= e(url($user['avatar'])) ?>" alt="" class="tb-ava"><?php else: ?><span class="tb-ava"><?= e($initial) ?></span><?php endif; ?>
                <span class="tb-user-txt d-none d-md-flex"><strong><?= e($user['name']) ?></strong><small><?= e(Auth::roleName()) ?></small></span>
                <i class="bi bi-chevron-down small d-none d-md-inline"></i>
            </button>
            <ul class="dropdown-menu dropdown-menu-end shadow tb-menu">
                <li class="px-3 py-2 border-bottom mb-1">
                    <div class="fw-semibold"><?= e($user['name']) ?></div>
                    <div class="small text-muted"><?= e($user['email'] ?: $user['phone']) ?></div>
                    <span class="badge text-bg-light border mt-1"><?= e(Auth::roleName()) ?></span>
                </li>
                <li><a class="dropdown-item" href="<?= e(url('admin/profile')) ?>"><i class="bi bi-person-gear"></i> <?= e(__('my_profile')) ?></a></li>
                <li><a class="dropdown-item" href="<?= e(url('admin/notifications')) ?>"><i class="bi bi-bell"></i> <?= e(__('notifications')) ?></a></li>
                <?php if (can('settings.view')): ?><li><a class="dropdown-item" href="<?= e(url('admin/settings/general')) ?>"><i class="bi bi-gear"></i> <?= e(__('settings')) ?></a></li><?php endif; ?>
                <li><a class="dropdown-item" href="<?= e(url('/')) ?>" target="_blank" rel="noopener"><i class="bi bi-shop"></i> <?= e(__('visit_store')) ?></a></li>
                <li><hr class="dropdown-divider"></li>
                <li>
                    <form method="post" action="<?= e(url('admin/logout')) ?>"><?= csrf_field() ?>
                        <button class="dropdown-item text-danger"><i class="bi bi-box-arrow-right"></i> <?= e(__('logout')) ?></button>
                    </form>
                </li>
            </ul>
        </div>
    </div>
</header>

<!-- Quick search (Ctrl+K / the search box in the top bar) -->
<div class="modal fade" id="qsModal" tabindex="-1" aria-label="<?= e(__('tb_search')) ?>" aria-hidden="true" data-qs-url="<?= e(url('admin/search')) ?>"
     data-qs-pages="<?= e(__('tb_pages')) ?>" data-qs-none="<?= e(__('tb_no_results')) ?>">
    <div class="modal-dialog qs-dialog">
        <div class="modal-content">
            <div class="qs-head">
                <i class="bi bi-search"></i>
                <input type="search" class="qs-input" placeholder="<?= e(__('tb_search_ph')) ?>" autocomplete="off" spellcheck="false" data-qs-input aria-label="<?= e(__('tb_search')) ?>">
                <kbd>Esc</kbd>
            </div>
            <div class="qs-body" data-qs-results>
                <div class="qs-hint">
                    <div class="fw-semibold mb-2"><?= e(__('tb_search_hint_title')) ?></div>
                    <div><i class="bi bi-receipt"></i> <?= e(__('tb_search_hint_orders')) ?></div>
                    <div><i class="bi bi-capsule"></i> <?= e(__('tb_search_hint_products')) ?></div>
                    <div><i class="bi bi-person"></i> <?= e(__('tb_search_hint_customers')) ?></div>
                    <div><i class="bi bi-grid"></i> <?= e(__('tb_search_hint_pages')) ?></div>
                </div>
            </div>
            <div class="qs-foot"><span><kbd>↑</kbd><kbd>↓</kbd> <?= e(__('tb_kb_move')) ?></span><span><kbd>Enter</kbd> <?= e(__('tb_kb_open')) ?></span><span><kbd>Esc</kbd> <?= e(__('close')) ?></span></div>
        </div>
    </div>
</div>

<div class="d-flex">
    <?= View::partial('partials/admin_sidebar') ?>
    <main class="flex-grow-1 p-3 p-lg-4 admin-main">
        <?php
        // Settings pages: the settings menu (between the setnav markers) becomes a vertical side column
        $navA = strpos($content, '<!--setnav:start-->');
        $navB = $navA !== false ? strpos($content, '<!--setnav:end-->', $navA) : false;
        if ($navA !== false && $navB !== false) {
            $navHtml = substr($content, $navA, $navB - $navA + strlen('<!--setnav:end-->'));
            $content = '<div class="set-wrap"><aside class="set-side">' . $navHtml . '</aside><div class="set-body">'
                . View::partial('partials/flash') . substr($content, 0, $navA) . substr($content, $navB + strlen('<!--setnav:end-->')) . '</div></div>';
        } else {
            $content = View::partial('partials/flash') . $content;
        }
        // Export (and import) of this page's data, for the modules that have no export button of their own (DataExchange)
        $dxSet = DataExchange::forPath(Helpers::currentPath());
        if ($dxSet && DataExchange::canExport($dxSet)) {
            $content = '<div class="d-flex justify-content-end gap-2 mb-2 dx-bar">'
                . '<a class="btn btn-outline-secondary btn-sm" href="' . e(url('admin/data/' . $dxSet['key'] . '/export')) . '" data-no-modal><i class="bi bi-download"></i> ' . e(__('export_csv')) . '</a>'
                . (DataExchange::canImport($dxSet) ? '<a class="btn btn-outline-secondary btn-sm" href="' . e(url(DataExchange::links($dxSet['key'])['import'])) . '"><i class="bi bi-upload"></i> ' . e(__('import_csv')) . '</a>' : '')
                . (!DataExchange::canImport($dxSet) && !empty($dxSet['own']['import']) && can($dxSet['module'] . '.create') ? '<a class="btn btn-outline-secondary btn-sm" href="' . e(url($dxSet['own']['import'])) . '"><i class="bi bi-upload"></i> ' . e(__('import_csv')) . '</a>' : '')
                . '</div>' . $content;
        }
        ?>
        <?= $content ?>
    </main>
</div>

<div class="toast-container position-fixed bottom-0 end-0 p-3" id="notifToasts" aria-live="polite"></div>
<?php endif; ?>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="<?= e(asset('assets/js/dialog.js')) ?>"></script>
<script src="<?= e(asset('assets/js/app.js')) ?>"></script>
</body>
</html>
