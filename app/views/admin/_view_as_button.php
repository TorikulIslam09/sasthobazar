<?php
/** "View as" button (super admin only). Vars: $uid (users.id), optional $status, optional $label (true = text, false = icon only) */
$status ??= Auth::isSuperAdmin() ? (string) Database::getInstance()->fetchColumn('SELECT status FROM users WHERE id = :id AND deleted_at IS NULL', ['id' => (int) $uid]) : '';
if (!Auth::isSuperAdmin() || (int) $uid === Auth::id() || ($status ?? 'active') !== 'active') {
    return;
}
$here = ltrim(substr((string) parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH), strlen(rtrim((string) parse_url(url(''), PHP_URL_PATH), '/'))), '/');
$q = (string) parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_QUERY);
?>
<form method="post" action="<?= e(url('admin/view-as/' . (int) $uid)) ?>" class="d-inline" data-confirm="<?= e(__('va_confirm')) ?>">
    <?= csrf_field() ?>
    <input type="hidden" name="back" value="<?= e($here . ($q !== '' ? '?' . $q : '')) ?>">
    <button class="btn btn-sm btn-outline-purple" style="--bs-btn-color:#7c3aed;--bs-btn-border-color:#c4b5fd;--bs-btn-hover-bg:#7c3aed;--bs-btn-hover-color:#fff;--bs-btn-hover-border-color:#7c3aed"
            title="<?= e(__('va_button_tip')) ?>"><i class="bi bi-eye"></i><?= !empty($label) ? ' ' . e(__('va_button')) : '' ?></button>
</form>
