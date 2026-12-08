<?php
/**
 * Settings menu, grouped. Vars: $active
 * Shown as a vertical menu on the left (layouts/admin.php moves everything between the setnav markers into a side
 * column and puts the rest of the page next to it); on phones it becomes a horizontal, scrollable row.
 */
$groups = [
    'set_grp_store' => [
        'go_live'   => ['admin/settings/go-live', 'bi-rocket-takeoff', __('gl_title'), 'settings.view'],
        'general'   => ['admin/settings/general', 'bi-shop-window', __('set_general'), 'settings.view'],
        'orders'    => ['admin/settings/orders', 'bi-credit-card', __('set_orders_payments'), 'settings.view'],
        'checkout'  => ['admin/settings/checkout', 'bi-bag-check', __('set_checkout'), 'settings.view'],
        'product_page' => ['admin/settings/product-page', 'bi-info-circle', __('ppi_nav'), 'settings.view'],
        'watermark' => ['admin/settings/watermark', 'bi-droplet-half', __('set_watermark'), 'settings.view'],
        'seo'       => ['admin/settings/seo', 'bi-search-heart', __('seo_tool_title'), 'settings.view'],
    ],
    'set_grp_messages' => [
        'sms'             => ['admin/settings/sms', 'bi-chat-dots', __('set_sms'), 'settings.view'],
        'email'           => ['admin/settings/email', 'bi-envelope', __('set_email'), 'settings.view'],
        'email_templates' => ['admin/settings/email-templates', 'bi-envelope-paper', __('etpl_title'), 'settings.view'],
        'notifications'   => ['admin/settings/notifications', 'bi-bell', __('set_notifications'), 'settings.view'],
        'ai_chat'         => ['admin/settings/ai-chat', 'bi-robot', __('aic_settings'), 'ai_chat.configure'],
        'messages'        => ['admin/messages', 'bi-list-ul', __('message_log'), 'notifications.view'],
    ],
    'set_grp_advanced' => [
        'code'      => ['admin/settings/code', 'bi-code-slash', __('code_title'), 'settings.view'],
        'backup'    => ['admin/settings/backup', 'bi-database-down', __('set_backup'), 'settings.backup'],
        'demo_data' => ['admin/settings/demo-data', 'bi-trash3', __('dd_title'), Auth::isSuperAdmin() ? 'settings.backup' : 'super_admin_only'],
        'password'  => ['admin/profile#password', 'bi-key', __('change_password'), null],
    ],
];
?>
<!--setnav:start-->
<nav class="set-nav" aria-label="<?= e(__('settings')) ?>">
    <div class="set-nav-title"><i class="bi bi-gear"></i> <?= e(__('settings')) ?></div>
    <?php foreach ($groups as $gKey => $tabs):
        $tabs = array_filter($tabs, static fn($t) => $t[3] === null || can($t[3]));
        if (!$tabs) { continue; } ?>
        <div class="set-nav-group">
            <div class="set-nav-head"><?= e(__($gKey)) ?></div>
            <?php foreach ($tabs as $k => [$path, $icon, $label]): ?>
                <a class="set-nav-link<?= $k === $active ? ' active' : '' ?>" href="<?= e(url($path)) ?>"<?= $k === $active ? ' aria-current="page"' : '' ?>><i class="bi <?= e($icon) ?>"></i> <span><?= e($label) ?></span></a>
            <?php endforeach; ?>
        </div>
    <?php endforeach; ?>
</nav>
<!--setnav:end-->
