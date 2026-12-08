<?php
/** Live page editing: "Edit this page" button, and the editing bar while edit mode is on. Admins only. Vars: $secKey */
if (empty($secKey) || !PageEditor::allowed() || PageRevision::preview() !== null || LivePreview::section() !== null || PageLayout::mode() !== '') {
    return;
}
if (in_array($secKey, ['home', 'store'], true) || PageLayout::isSystem($secKey) || str_starts_with($secKey, 'page:')): // built with the visual page builder ?>
    <a class="pbx-open" href="<?= e(url('admin/builder/edit?page=' . rawurlencode($secKey))) ?>"><i class="bi bi-pencil-square"></i> <?= e(__('pbx_edit_page')) ?></a>
<?php return; endif;
if (!PageEditor::active()): ?>
    <a class="pbx-open" href="<?= e(PageEditor::switchUrl(true)) ?>"><i class="bi bi-pencil-square"></i> <?= e(__('pbx_edit_page')) ?></a>
<?php return; endif;
$label = str_starts_with($secKey, 'page:')
    ? __('pb_page_cms', ['title' => (string) (Database::getInstance()->fetchColumn('SELECT COALESCE(NULLIF(title_bn, \'\'), title_en) FROM pages WHERE slug = :s', ['s' => substr($secKey, 5)]) ?: substr($secKey, 5))])
    : __('pb_page_' . $secKey);
?>
<div class="pbx-topbar" id="pbxBar" data-pbx-base="<?= e(url('admin/page-builder')) ?>" data-pbx-csrf="<?= e(csrf_token()) ?>"
     data-pbx-confirm="<?= e(__('pb_delete_confirm')) ?>" data-pbx-saved="<?= e(__('pb_order_saved')) ?>" data-pbx-failed="<?= e(__('pbx_failed')) ?>">
    <span class="pbx-title"><i class="bi bi-pencil-square"></i> <?= e(__('pbx_editing', ['page' => $label])) ?></span>
    <span class="pbx-hint d-none d-xl-inline"><?= e(__('pbx_hint')) ?></span>
    <span class="pbx-links">
        <a href="<?= e(url('admin/page-builder/revisions?page=' . rawurlencode($secKey))) ?>"><i class="bi bi-clock-history"></i> <span class="d-none d-md-inline"><?= e(__('rev_title')) ?></span></a>
        <a href="<?= e(url('admin/page-builder/templates?page=' . rawurlencode($secKey))) ?>"><i class="bi bi-collection"></i> <span class="d-none d-md-inline"><?= e(__('tpl_title')) ?></span></a>
        <a href="<?= e(url('admin/page-builder?page=' . rawurlencode($secKey))) ?>"><i class="bi bi-list-ul"></i> <span class="d-none d-md-inline"><?= e(__('page_builder')) ?></span></a>
        <a class="pbx-done" href="<?= e(PageEditor::switchUrl(false)) ?>"><i class="bi bi-check2"></i> <?= e(__('pbx_done')) ?></a>
    </span>
</div>
