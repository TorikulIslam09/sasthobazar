<?php
declare(strict_types=1);

/**
 * Live page editing on the storefront (admins with page_builder.edit).
 * "Edit this page" (?pb_edit=1) switches edit mode on for the session (?pb_edit=0 off). In edit mode every section
 * and built-in block gets a toolbar on the real page: drag to reorder, edit, hide / show, copy, delete, add below.
 * Hidden sections stay visible (dimmed) so they can be switched on again. Visitors never see any of this.
 */
final class PageEditor
{
    private static ?bool $active = null;

    public static function allowed(): bool
    {
        return Auth::check() && Auth::type() !== 'customer' && Auth::can('page_builder.edit');
    }

    /** Is edit mode on for this request? (reads / stores the ?pb_edit switch) */
    public static function active(): bool
    {
        if (self::$active !== null) {
            return self::$active;
        }
        if (!self::allowed()) {
            return self::$active = false;
        }
        if (isset($_GET['pb_edit'])) {
            $_SESSION['pb_edit'] = $_GET['pb_edit'] === '1';
        }
        // a revision preview is read-only
        return self::$active = !empty($_SESSION['pb_edit']) && PageRevision::preview() === null && LivePreview::section() === null;
    }

    /** Current URL with pb_edit set (for the on / off buttons). */
    public static function switchUrl(bool $on): string
    {
        $path = strtok((string) ($_SERVER['REQUEST_URI'] ?? '/'), '?');
        $q = $_GET;
        $q['pb_edit'] = $on ? '1' : '0';
        unset($q['pb_rev']);
        return $path . '?' . http_build_query($q);
    }

    /** Where the admin returns after editing a section (the page they came from, without the switch). */
    public static function backUrl(): string
    {
        $path = strtok((string) ($_SERVER['REQUEST_URI'] ?? '/'), '?');
        $q = $_GET;
        unset($q['pb_edit'], $q['pb_rev']);
        return $path . ($q ? '?' . http_build_query($q) : '');
    }

    /** Wrap one rendered section / block with its edit toolbar. */
    public static function wrap(array $row, string $html, string $name, bool $builtin): string
    {
        $id = (int) ($row['id'] ?? 0);
        if ($id < 1) {
            return $html;
        }
        $hidden = !(int) $row['is_active'];
        $now = date('Y-m-d H:i:s');
        $off = (!empty($row['starts_at']) && $row['starts_at'] > $now) || (!empty($row['ends_at']) && $row['ends_at'] < $now);
        $back = rawurlencode(self::backUrl());
        $btn = static fn(string $act, string $icon, string $title, string $cls = '') =>
            '<button type="button" class="pbx-btn' . $cls . '" data-pbx-act="' . $act . '" title="' . e($title) . '" aria-label="' . e($title) . '"><i class="bi ' . $icon . '"></i></button>';
        $bar = '<div class="pbx-bar" contenteditable="false">'
            . '<span class="pbx-grip" title="' . e(__('pbx_drag')) . '"><i class="bi bi-grip-vertical"></i></span>'
            . '<span class="pbx-name">' . e($name) . ($builtin ? ' <small>' . e(__('pb_builtin')) . '</small>' : '') . ($hidden ? ' <small class="pbx-tag">' . e(__('pb_hidden')) . '</small>' : '') . ($off && !$hidden ? ' <small class="pbx-tag">' . e(__('pb_scheduled')) . '</small>' : '') . '</span>'
            . '<a class="pbx-btn" href="' . e(url('admin/page-builder/' . $id . '/edit') . '?back=' . $back) . '" title="' . e(__('edit')) . '"><i class="bi bi-pencil"></i></a>'
            . $btn('toggle', $hidden ? 'bi-eye-slash' : 'bi-eye', __($hidden ? 'pb_show' : 'pb_hide'))
            . (!$builtin ? $btn('duplicate', 'bi-copy', __('pb_duplicate')) . $btn('delete', 'bi-trash', __('delete'), ' pbx-danger') : '')
            . '<a class="pbx-btn pbx-add" href="' . e(url('admin/page-builder/create') . '?' . http_build_query(['page' => $row['page_key'], 'position' => $row['position'], 'after' => $id, 'back' => self::backUrl()])) . '" title="' . e(__('pbx_add_below')) . '"><i class="bi bi-plus-lg"></i></a>'
            . '</div>';
        $body = trim($html) !== '' ? $html : '<div class="pbx-empty">' . e(__('pbx_nothing_now')) . '</div>';
        return '<div class="pbx' . ($hidden || $off ? ' pbx-off' : '') . '" data-pbx-id="' . $id . '" draggable="false">' . $bar . $body . '</div>';
    }

    /** A drop zone (one page + position) holding the wrapped items. */
    public static function zone(string $page, string $position, string $inner): string
    {
        $all = $page === 'all'; // sections shown on every page
        $add = '<a class="pbx-zone-add' . ($all ? ' all' : '') . '" href="' . e(url('admin/page-builder/create') . '?' . http_build_query(['page' => $page, 'position' => $position, 'back' => self::backUrl()])) . '"><i class="bi bi-plus-circle"></i> '
            . e(__($all ? 'pbx_add_here_all' : 'pbx_add_here', ['where' => __('pb_pos_' . $position)])) . '</a>';
        return '<div class="pbx-zone" data-pbx-zone="' . e($page . '|' . $position) . '">' . $inner . $add . '</div>';
    }
}
