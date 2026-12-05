<?php
/** "Save as permanent default" box for the email + courier setup (Settings → Email, Couriers). */
$savedAt = Integrations::savedAt();
?>
<div class="alert <?= $savedAt ? 'alert-success' : 'alert-info' ?> d-flex flex-wrap align-items-center gap-2 small">
    <i class="bi <?= $savedAt ? 'bi-shield-check' : 'bi-shield' ?> fs-5"></i>
    <div class="flex-grow-1">
        <b><?= e(__($savedAt ? 'integ_locked' : 'integ_not_locked')) ?></b><?= $savedAt ? ' · ' . e(dt($savedAt)) : '' ?>
        <div><?= e(__('integ_help')) ?></div>
    </div>
    <?php if (Auth::type() === 'super_admin'): ?>
        <form method="post" action="<?= e(url('admin/settings/integrations/save')) ?>"><?= csrf_field() ?>
            <button class="btn btn-sm <?= $savedAt ? 'btn-outline-success' : 'btn-brand' ?>"><i class="bi bi-lock"></i> <?= e(__($savedAt ? 'integ_save_again' : 'integ_save')) ?></button>
        </form>
    <?php endif; ?>
</div>
