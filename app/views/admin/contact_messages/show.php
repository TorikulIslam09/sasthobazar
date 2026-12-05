<?php
/** One contact message. Vars: $m, $history (earlier messages from the same email / phone) */
$ref = 'CM' . str_pad((string) $m['id'], 5, '0', STR_PAD_LEFT);
$subject = rawurlencode(__('cm_reply_subject', ['ref' => $ref, 'site' => __('app_name')]));
$wa = Messenger::msisdn((string) $m['phone']);
?>
<div class="mb-3">
    <a href="<?= e(url('admin/contact-messages')) ?>" class="small text-decoration-none"><i class="bi bi-arrow-left"></i> <?= e(__('contact_messages')) ?></a>
    <h1 class="h4 mb-0"><?= e($ref) ?> · <?= e($m['name']) ?></h1>
    <div class="small text-muted"><?= e(dt($m['created_at'])) ?> · <?= e(Helpers::ago($m['created_at'])) ?></div>
</div>
<div class="row g-3">
    <div class="col-lg-8">
        <div class="card border-0 shadow-sm mb-3">
            <div class="card-body">
                <dl class="row small mb-3">
                    <dt class="col-sm-3"><?= e(__('name')) ?></dt><dd class="col-sm-9"><?= e($m['name']) ?></dd>
                    <dt class="col-sm-3"><?= e(__('email')) ?></dt><dd class="col-sm-9"><a href="mailto:<?= e($m['email']) ?>"><?= e($m['email']) ?></a></dd>
                    <dt class="col-sm-3"><?= e(__('phone')) ?></dt><dd class="col-sm-9"><a href="tel:<?= e($m['phone']) ?>"><?= e($m['phone']) ?></a></dd>
                    <?php if ($m['user_id']): ?><dt class="col-sm-3"><?= e(__('customer')) ?></dt><dd class="col-sm-9"><a href="<?= e(url('admin/customers/' . (int) $m['user_id'])) ?>">#<?= (int) $m['user_id'] ?></a></dd><?php endif; ?>
                </dl>
                <div class="p-3 rounded bg-light" style="white-space:pre-wrap"><?= e($m['message']) ?></div>
            </div>
            <div class="card-footer bg-white d-flex flex-wrap gap-2">
                <a class="btn btn-brand btn-sm" href="mailto:<?= e($m['email']) ?>?subject=<?= e($subject) ?>"><i class="bi bi-reply"></i> <?= e(__('cm_reply_email')) ?></a>
                <a class="btn btn-outline-secondary btn-sm" href="tel:<?= e($m['phone']) ?>"><i class="bi bi-telephone"></i> <?= e(__('cm_call')) ?></a>
                <a class="btn btn-outline-success btn-sm" href="https://wa.me/<?= e($wa) ?>" target="_blank" rel="noopener"><i class="bi bi-whatsapp"></i> WhatsApp</a>
            </div>
        </div>
        <?php if ($history): ?>
            <div class="card border-0 shadow-sm">
                <div class="card-header bg-white fw-semibold small"><?= e(__('cm_earlier')) ?></div>
                <ul class="list-group list-group-flush small">
                    <?php foreach ($history as $h): ?>
                        <li class="list-group-item"><a href="<?= e(url('admin/contact-messages/' . (int) $h['id'])) ?>">CM<?= str_pad((string) $h['id'], 5, '0', STR_PAD_LEFT) ?></a> · <?= e(dt($h['created_at'])) ?> · <?= e(__('cm_status_' . $h['status'])) ?><div class="text-muted"><?= e($h['excerpt']) ?>…</div></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>
    </div>
    <div class="col-lg-4">
        <?php if (can('contact_messages.edit')): ?>
            <form method="post" action="<?= e(url('admin/contact-messages/' . (int) $m['id'])) ?>" class="card border-0 shadow-sm mb-3">
                <?= csrf_field() ?>
                <div class="card-body">
                    <label class="form-label small" for="st"><?= e(__('status')) ?></label>
                    <select class="form-select form-select-sm mb-2" id="st" name="status">
                        <?php foreach (AdminContactMessageController::STATUSES as $st): ?><option value="<?= $st ?>" <?= $m['status'] === $st ? 'selected' : '' ?>><?= e(__('cm_status_' . $st)) ?></option><?php endforeach; ?>
                    </select>
                    <label class="form-label small" for="nt"><?= e(__('cm_note')) ?></label>
                    <textarea class="form-control form-control-sm" id="nt" name="admin_note" rows="3" maxlength="1000"><?= e((string) $m['admin_note']) ?></textarea>
                </div>
                <div class="card-footer bg-white"><button class="btn btn-brand btn-sm w-100"><i class="bi bi-check2"></i> <?= e(__('save')) ?></button></div>
            </form>
        <?php endif; ?>
        <?php if (can('contact_messages.delete')): ?>
            <form method="post" action="<?= e(url('admin/contact-messages/' . (int) $m['id'] . '/delete')) ?>" data-confirm="<?= e(__('confirm_delete_named', ['name' => $ref])) ?>" data-confirm-danger="1">
                <?= csrf_field() ?><button class="btn btn-outline-danger btn-sm w-100"><i class="bi bi-trash"></i> <?= e(__('delete')) ?></button>
            </form>
        <?php endif; ?>
    </div>
</div>
