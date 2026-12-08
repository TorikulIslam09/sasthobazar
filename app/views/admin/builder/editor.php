<?php
/**
 * Visual page builder - full-screen editor (no admin layout).
 * Vars: $key, $name, $tree, $live, $changed, $pageOn, $pages [[key, name]], $schema, $canvasUrl, $previewUrl
 * Everything interactive is in public/assets/js/builder.js; the page itself is shown in the iframe (?pb_canvas=1).
 */
$links = [[__('home'), '/'], [__('products'), 'products'], [__('offers'), 'offers'], [__('brands'), 'brands'], [__('store'), 'store'],
          [__('blog_title'), 'blog'], [__('faq_title'), 'faq'], [__('track_order'), 'track']];
foreach (Category::allById() as $c) {
    if ((int) $c['is_active'] === 1) {
        $links[] = [__('category') . ': ' . Category::label($c), 'category/' . $c['slug']];
    }
}
foreach (Database::getInstance()->fetchAll('SELECT slug, title_en, title_bn FROM pages WHERE is_active = 1 ORDER BY sort_order, id') as $p) {
    $links[] = [__('pbe_page') . ': ' . tr($p['title_bn'], $p['title_en']), 'page/' . $p['slug']];
}
$icons = ['bi-truck', 'bi-patch-check', 'bi-shield-check', 'bi-cash-coin', 'bi-credit-card', 'bi-headset', 'bi-telephone', 'bi-whatsapp',
          'bi-capsule', 'bi-capsule-pill', 'bi-prescription2', 'bi-heart-pulse', 'bi-droplet-half', 'bi-bandaid', 'bi-thermometer-half',
          'bi-balloon-heart', 'bi-flower1', 'bi-house-heart', 'bi-gift', 'bi-percent', 'bi-tag', 'bi-lightning-charge', 'bi-star',
          'bi-award', 'bi-hand-thumbs-up', 'bi-clock', 'bi-geo-alt', 'bi-box-seam', 'bi-arrow-repeat', 'bi-lock', 'bi-person-check',
          'bi-chat-dots', 'bi-envelope', 'bi-bag-check', 'bi-cart3', 'bi-check-circle', 'bi-emoji-smile', 'bi-hospital', 'bi-activity',
          'bi-eye', 'bi-ear', 'bi-lungs', 'bi-virus', 'bi-basket', 'bi-shop', 'bi-megaphone', 'bi-info-circle', 'bi-question-circle'];
$t = [];
foreach (['saving', 'saved', 'save_failed', 'failed', 'live', 'unpublished', 'not_live', 'publish', 'published', 'container', 'inner', 'column',
          'tab_content', 'tab_style', 'tab_advanced', 'duplicate', 'delete', 'hide', 'show', 'move_up', 'move_down', 'drag', 'select_parent',
          'add_widget', 'pick_hint', 'pick_title', 'pick_tips', 'deleted', 'undo', 'redo', 'upload', 'remove', 'image_url', 'search', 'none',
          'bn', 'en', 'nav_empty', 'inner_where', 'last_column', 'structure', 'add_column', 'link_bad', 'link_prompt', 'products_search',
          'products_none', 'add_item', 'item', 'copied', 'pasted', 'nothing_to_paste', 'confirm_template', 'confirm_legacy', 'confirm_revision',
          'confirm_unpublish', 'unpublished_done', 'show_page_too', 'loaded', 'no_revisions', 'load', 'by', 'chosen', 'select_all', 'clear',
          'copy', 'paste', 'leave', 'widgets_where', 'col_w', 'col_wt', 'col_wm', 'icons', 'html_code', 'rich_text', 'canvas_old',
          'd_reset', 'd_link', 'd_margin', 'd_padding', 'd_hint_dev', 'css_bad', 'd_note_d', 'd_note_t', 'd_note_m', 'd_bad_len', 'fixed_part'] as $k) {
    $t[$k] = __('pbe_' . $k);
}
$data = [
    'page' => $key, 'name' => $name, 'tree' => $tree, 'schema' => $schema, 'live' => $live, 'changed' => $changed, 'pageOn' => (bool) $pageOn,
    'canvasUrl' => $canvasUrl, 'previewUrl' => $previewUrl, 'base' => rtrim(url('/'), '/') . '/', 'csrf' => csrf_token(),
    'urls' => ['draft' => url('admin/builder/draft'), 'publish' => url('admin/builder/publish'), 'unpublish' => url('admin/builder/unpublish'),
               'revisions' => url('admin/builder/revisions'), 'template' => url('admin/builder/template'), 'upload' => url('admin/builder/upload'),
               'products' => url('admin/builder/products'), 'editor' => url('admin/builder/edit')],
    'links' => $links, 'icons' => $icons, 't' => $t, 'home' => $key === 'home', 'blocks' => isset(PageBlocks::BLOCKS[$key]),
];
?>
<!doctype html>
<html lang="<?= e(lang()) ?>">
<head>
<?= View::partial('partials/head', ['title' => $title]) ?>
<meta name="robots" content="noindex">
<link href="<?= e(asset('assets/css/builder.css')) ?>" rel="stylesheet">
</head>
<body class="pbe-body">
<div class="pbe" id="pbe">
    <header class="pbe-top">
        <a class="pbe-icon-btn" href="<?= e(url('admin/builder')) ?>" title="<?= e(__('back')) ?>" aria-label="<?= e(__('back')) ?>"><i class="bi bi-arrow-left"></i></a>
        <div class="pbe-brand d-none d-md-flex"><i class="bi bi-grid-1x2-fill"></i> <span><?= e(__('pbe_title')) ?></span></div>
        <label class="visually-hidden" for="pbePageSel"><?= e(__('pbe_page')) ?></label>
        <select class="form-select form-select-sm pbe-page-sel" id="pbePageSel" data-pbe-page>
            <?php foreach ($pages as [$k, $n]): ?><option value="<?= e($k) ?>" <?= $k === $key ? 'selected' : '' ?>><?= e($n) ?></option><?php endforeach; ?>
        </select>
        <div class="pbe-devices" role="group" aria-label="<?= e(__('pbe_device')) ?>">
            <button type="button" class="on" data-pbe-device="desktop" title="<?= e(__('pbe_desktop')) ?>"><i class="bi bi-laptop"></i></button>
            <button type="button" data-pbe-device="tablet" title="<?= e(__('pbe_tablet')) ?>"><i class="bi bi-tablet"></i></button>
            <button type="button" data-pbe-device="mobile" title="<?= e(__('pbe_mobile')) ?>"><i class="bi bi-phone"></i></button>
        </div>
        <div class="pbe-history">
            <button type="button" class="pbe-icon-btn" data-pbe-undo disabled title="<?= e(__('pbe_undo')) ?> (Ctrl+Z)"><i class="bi bi-arrow-counterclockwise"></i></button>
            <button type="button" class="pbe-icon-btn" data-pbe-redo disabled title="<?= e(__('pbe_redo')) ?> (Ctrl+Y)"><i class="bi bi-arrow-clockwise"></i></button>
        </div>
        <span class="pbe-status" data-pbe-status aria-live="polite"></span>
        <span class="pbe-state" data-pbe-state></span>
        <div class="ms-auto d-flex align-items-center gap-2">
            <a class="btn btn-sm btn-outline-light d-none d-sm-inline-block" href="<?= e($previewUrl) ?>" target="_blank" rel="noopener" data-pbe-preview><i class="bi bi-eye"></i> <span class="d-none d-lg-inline"><?= e(__('pbe_preview')) ?></span></a>
            <div class="btn-group">
                <button type="button" class="btn btn-sm btn-warning fw-semibold" data-pbe-publish><i class="bi bi-rocket-takeoff"></i> <?= e(__('pbe_publish')) ?></button>
                <button type="button" class="btn btn-sm btn-warning dropdown-toggle dropdown-toggle-split" data-bs-toggle="dropdown" aria-expanded="false"><span class="visually-hidden"><?= e(__('pbe_more')) ?></span></button>
                <ul class="dropdown-menu dropdown-menu-end shadow">
                    <li><button class="dropdown-item" type="button" data-pbe-revisions><i class="bi bi-clock-history"></i> <?= e(__('pbe_revisions')) ?></button></li>
                    <?php if ($key === 'home'): ?><li><button class="dropdown-item" type="button" data-pbe-template="home"><i class="bi bi-magic"></i> <?= e(__('pbe_load_home')) ?></button></li><?php endif; ?>
                    <li><button class="dropdown-item" type="button" data-pbe-template="legacy"><i class="bi bi-arrow-repeat"></i> <?= e(__('pbe_load_legacy')) ?></button></li>
                    <li><hr class="dropdown-divider"></li>
                    <li><button class="dropdown-item" type="button" data-pbe-shortcuts><i class="bi bi-keyboard"></i> <?= e(__('pbe_shortcuts')) ?></button></li>
                    <li><button class="dropdown-item text-danger" type="button" data-pbe-unpublish <?= $live ? '' : 'hidden' ?>><i class="bi bi-arrow-return-left"></i> <?= e(__('pbe_unpublish')) ?></button></li>
                </ul>
            </div>
        </div>
    </header>

    <div class="pbe-main">
        <aside class="pbe-left" aria-label="<?= e(__('pbe_widgets')) ?>">
            <div class="pbe-ltabs" role="tablist">
                <button type="button" class="on" data-pbe-ltab="widgets" role="tab"><i class="bi bi-grid"></i> <?= e(__('pbe_widgets')) ?></button>
                <button type="button" data-pbe-ltab="nav" role="tab"><i class="bi bi-list-nested"></i> <?= e(__('pbe_navigator')) ?></button>
            </div>
            <div class="pbe-lpane" data-pbe-lpane="widgets">
                <div class="pbe-search"><i class="bi bi-search"></i><input type="search" class="form-control form-control-sm" placeholder="<?= e(__('pbe_search_widgets')) ?>" data-pbe-wsearch aria-label="<?= e(__('pbe_search_widgets')) ?>"></div>
                <div data-pbe-widgets></div>
            </div>
            <div class="pbe-lpane" data-pbe-lpane="nav" hidden><div id="pbeNav"></div></div>
        </aside>

        <main class="pbe-stage is-loading" id="pbeStage">
            <div class="pbe-old-note" data-pbe-oldnote <?= $live ? 'hidden' : '' ?>><i class="bi bi-info-circle"></i> <?= e(__('pbe_not_live_note')) ?></div>
            <div class="pbe-frame" id="pbeFrameWrap" data-device="desktop">
                <iframe id="pbeFrame" src="<?= e($canvasUrl) ?>" title="<?= e(__('pbe_canvas')) ?>"></iframe>
            </div>
            <div class="pbe-loader"><div class="spinner-border text-primary" role="status"></div></div>
        </main>

        <aside class="pbe-right" aria-label="<?= e(__('pbe_settings')) ?>">
            <div class="pbe-panel" id="pbePanel"></div>
        </aside>
    </div>
</div>

<div class="modal fade" id="pbeRevModal" tabindex="-1" aria-labelledby="pbeRevTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header"><h2 class="modal-title h5" id="pbeRevTitle"><i class="bi bi-clock-history"></i> <?= e(__('pbe_revisions')) ?></h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?= e(__('close')) ?>"></button></div>
            <div class="modal-body" data-pbe-revlist></div>
        </div>
    </div>
</div>
<div class="modal fade" id="pbeKeysModal" tabindex="-1" aria-labelledby="pbeKeysTitle" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header"><h2 class="modal-title h5" id="pbeKeysTitle"><i class="bi bi-keyboard"></i> <?= e(__('pbe_shortcuts')) ?></h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?= e(__('close')) ?>"></button></div>
            <div class="modal-body small">
                <table class="table table-sm mb-0">
                    <?php foreach ([['Ctrl + Z', 'pbe_undo'], ['Ctrl + Y', 'pbe_redo'], ['Ctrl + S', 'pbe_k_save'], ['Ctrl + D', 'pbe_duplicate'], ['Ctrl + C / Ctrl + V', 'pbe_k_copy'], ['Delete', 'pbe_delete'], ['Esc', 'pbe_k_esc']] as [$k, $l]): ?>
                        <tr><td><kbd><?= e($k) ?></kbd></td><td><?= e(__($l)) ?></td></tr>
                    <?php endforeach; ?>
                </table>
                <p class="mt-3 mb-0 text-muted"><?= e(__('pbe_k_tips')) ?></p>
            </div>
        </div>
    </div>
</div>
<div class="pbe-toast" id="pbeToast" role="status" aria-live="polite" hidden></div>
<datalist id="pbeFonts"><?php foreach (PageStyle::FONTS as $v): ?><option value="<?= e($v) ?>"><?php endforeach; ?></datalist>
<datalist id="pbeShadows"><?php foreach (PageStyle::SHADOWS as $k => $v): ?><option value="<?= e($k) ?>"><?= e($v) ?></option><?php endforeach; ?></datalist>
<datalist id="pbeLinks"><?php foreach ($links as [$l, $v]): ?><option value="<?= e($v) ?>"><?= e($l) ?></option><?php endforeach; ?></datalist>

<script id="pbeData" type="application/json"><?= json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="<?= e(asset('assets/js/dialog.js')) ?>"></script>
<script src="<?= e(asset('assets/js/builder.js')) ?>"></script>
</body>
</html>
