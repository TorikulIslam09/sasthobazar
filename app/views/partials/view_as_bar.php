<?php
/** "View as" bar: shown on every page (shop, vendor panel, admin) while the super admin is viewing another account. */
if (!($va = Auth::viewingAs()) || !($who = Auth::user())) {
    return;
}
$types = ['employee' => __('va_type_employee'), 'vendor' => __('va_type_vendor'), 'customer' => __('va_type_customer')];
$left = max(1, (int) ceil((7200 - (time() - (int) $va['at'])) / 60));
?>
<div class="va-bar" role="status">
    <i class="bi bi-eye-fill"></i>
    <span class="va-txt"><?= __('va_bar', ['name' => '<b>' . e($who['name']) . '</b>', 'type' => e($types[$who['user_type']] ?? $who['user_type'])]) ?>
        <span class="va-sub"><?= e(__('va_bar_sub', ['min' => num($left)])) ?></span></span>
    <form method="post" action="<?= e(url('view-as/stop')) ?>" class="m-0">
        <?= csrf_field() ?>
        <button class="va-btn"><i class="bi bi-box-arrow-left"></i> <?= e(__('va_return')) ?></button>
    </form>
</div>
<style>
    .va-bar { position: sticky; top: 0; z-index: 2000; display: flex; align-items: center; justify-content: center; gap: 10px; flex-wrap: wrap;
              padding: 7px 14px; font-size: 14px; color: #fff; background: linear-gradient(90deg, #6d28d9, #9333ea 55%, #c026d3); box-shadow: 0 2px 8px rgba(76, 29, 149, .35); }
    .va-bar .bi-eye-fill { font-size: 17px; animation: vaPulse 1.8s ease-in-out infinite; }
    .va-sub { opacity: .8; font-size: 12px; margin-left: 6px; }
    .va-btn { border: 0; border-radius: 999px; padding: 4px 14px; font-weight: 600; font-size: 13px; color: #6d28d9; background: #fff; }
    .va-btn:hover { background: #f3e8ff; }
    @keyframes vaPulse { 50% { opacity: .45; } }
    @media print { .va-bar { display: none; } }
</style>
