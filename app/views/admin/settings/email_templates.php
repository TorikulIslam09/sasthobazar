<?php /** Email templates list. Vars: $templates, $matrix, $mailOn */ ?>
<?= View::partial('admin/settings/_nav', ['active' => 'email_templates']) ?>
<?php if (!$mailOn): ?>
    <div class="alert alert-warning small"><i class="bi bi-exclamation-triangle"></i> <?= e(__('etpl_mail_off')) ?>
        <?php if (can('settings.view')): ?><a href="<?= e(url('admin/settings/email')) ?>"><?= e(__('set_email')) ?> →</a><?php endif; ?></div>
<?php endif; ?>
<div class="card border-0 shadow-sm">
    <div class="card-header bg-white">
        <div class="fw-semibold"><i class="bi bi-envelope-paper"></i> <?= e(__('etpl_title')) ?></div>
        <div class="small text-muted"><?= e(__('etpl_intro')) ?></div>
    </div>
    <div class="list-group list-group-flush">
        <?php foreach (EmailTemplate::DEFAULTS as $key => $d): $t = $templates[$key] ?? null; $on = $matrix[$key]['email'] ?? true; ?>
            <a class="list-group-item list-group-item-action d-flex flex-wrap align-items-center gap-2" href="<?= e(url('admin/settings/email-templates/' . $key)) ?>">
                <i class="bi bi-envelope text-muted"></i>
                <div class="flex-grow-1 min-w-0">
                    <div class="fw-semibold"><?= e(__('etpl_' . $key)) ?></div>
                    <div class="small text-muted text-truncate"><?= e(__('etpl_' . $key . '_when')) ?><?= $t ? ' · ' . e(tr($t['subject_bn'], $t['subject_en'])) : '' ?></div>
                </div>
                <?php if (isset($matrix[$key])): ?>
                    <span class="badge text-bg-<?= $on ? 'success' : 'secondary' ?>"><?= e(__($on ? 'etpl_on' : 'etpl_off')) ?></span>
                <?php else: ?>
                    <span class="badge text-bg-success"><?= e(__('etpl_always')) ?></span>
                <?php endif; ?>
                <?php if ($t && $t['updated_by']): ?><span class="badge text-bg-light border"><?= e(__('etpl_edited')) ?></span><?php endif; ?>
                <i class="bi bi-chevron-right text-muted"></i>
            </a>
        <?php endforeach; ?>
    </div>
    <div class="card-footer bg-white small text-muted"><i class="bi bi-info-circle"></i> <?= e(__('etpl_onoff_help')) ?>
        <?php if (can('settings.view')): ?><a href="<?= e(url('admin/settings/notifications')) ?>"><?= e(__('set_notifications')) ?> →</a><?php endif; ?></div>
</div>
