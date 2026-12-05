<?php
/** Edit one email template. Vars: $key, $t (row), $errors, $on */
$err = static fn(string $f) => isset($errors[$f]) ? '<div class="invalid-feedback d-block">' . e($errors[$f]) . '</div>' : '';
$cls = static fn(string $f) => 'form-control' . (isset($errors[$f]) ? ' is-invalid' : '');
$vars = EmailTemplate::DEFAULTS[$key]['vars'];
$ro = !can('settings.edit');
$base = url('admin/settings/email-templates/' . $key);
?>
<?= View::partial('admin/settings/_nav', ['active' => 'email_templates']) ?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
        <a class="small text-decoration-none" href="<?= e(url('admin/settings/email-templates')) ?>"><i class="bi bi-arrow-left"></i> <?= e(__('etpl_title')) ?></a>
        <h2 class="h5 mb-0"><?= e(__('etpl_' . $key)) ?>
            <?php if (isset(Notifier::matrix()[$key])): ?><span class="badge text-bg-<?= $on ? 'success' : 'secondary' ?> align-middle"><?= e(__($on ? 'etpl_on' : 'etpl_off')) ?></span><?php endif; ?></h2>
        <div class="small text-muted"><?= e(__('etpl_' . $key . '_when')) ?></div>
    </div>
</div>

<div class="row g-3">
    <div class="col-xl-7">
        <form method="post" action="<?= e($base) ?>" class="card border-0 shadow-sm" data-etpl novalidate>
            <?= csrf_field() ?>
            <fieldset <?= $ro ? 'disabled' : '' ?>>
            <div class="card-header bg-white">
                <ul class="nav nav-pills nav-fill small" role="tablist">
                    <li class="nav-item"><button type="button" class="nav-link active" data-bs-toggle="pill" data-bs-target="#etBn" role="tab">বাংলা</button></li>
                    <li class="nav-item"><button type="button" class="nav-link" data-bs-toggle="pill" data-bs-target="#etEn" role="tab">English</button></li>
                </ul>
            </div>
            <div class="card-body">
                <div class="mb-3">
                    <div class="small fw-semibold mb-1"><?= e(__('etpl_placeholders')) ?></div>
                    <div class="d-flex flex-wrap gap-1">
                        <?php foreach ($vars as $v): ?>
                            <button type="button" class="btn btn-sm btn-light border py-0" data-etpl-insert="{<?= e($v) ?>}" title="<?= e(__('etpl_var_' . $v)) ?>">{<?= e($v) ?>}</button>
                        <?php endforeach; ?>
                    </div>
                    <div class="form-text"><?= e(__('etpl_placeholders_help')) ?></div>
                </div>
                <div class="tab-content">
                    <?php foreach (['bn' => 'etBn', 'en' => 'etEn'] as $l => $pane): ?>
                        <div class="tab-pane fade<?= $l === 'bn' ? ' show active' : '' ?>" id="<?= $pane ?>" role="tabpanel">
                            <label class="form-label small fw-semibold" for="s_<?= $l ?>"><?= e(__('cmsg_subject')) ?><?= $l === 'bn' ? ' <span class="text-danger">*</span>' : '' ?></label>
                            <input class="<?= $cls('subject_' . $l) ?> mb-1" id="s_<?= $l ?>" name="subject_<?= $l ?>" maxlength="200" value="<?= e($t['subject_' . $l] ?? '') ?>"><?= $err('subject_' . $l) ?>
                            <label class="form-label small fw-semibold mt-2" for="b_<?= $l ?>"><?= e(__('message')) ?><?= $l === 'bn' ? ' <span class="text-danger">*</span>' : '' ?></label>
                            <textarea class="<?= $cls('body_' . $l) ?> font-monospace" style="font-size:13.5px" id="b_<?= $l ?>" name="body_<?= $l ?>" rows="13" maxlength="5000"><?= e($t['body_' . $l] ?? '') ?></textarea><?= $err('body_' . $l) ?>
                            <?php if (in_array('button', $vars, true)): ?>
                                <label class="form-label small fw-semibold mt-2" for="bt_<?= $l ?>"><?= e(__('etpl_button_text')) ?></label>
                                <input class="form-control" id="bt_<?= $l ?>" name="button_<?= $l ?>" maxlength="60" value="<?= e($t['button_' . $l] ?? '') ?>">
                            <?php endif; ?>
                            <?php if ($l === 'en'): ?><div class="form-text"><?= e(__('etpl_en_help')) ?></div><?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php if (!$ro): ?>
                <div class="card-footer bg-white d-flex flex-wrap gap-2">
                    <button class="btn btn-brand"><i class="bi bi-check2"></i> <?= e(__('save')) ?></button>
                    <button type="submit" class="btn btn-outline-danger ms-auto" formaction="<?= e($base . '/reset') ?>" data-confirm-click="<?= e(__('etpl_reset_confirm')) ?>"><i class="bi bi-arrow-counterclockwise"></i> <?= e(__('etpl_reset')) ?></button>
                </div>
            <?php endif; ?>
            </fieldset>
        </form>
    </div>

    <div class="col-xl-5">
        <div class="card border-0 shadow-sm position-sticky" style="top: 80px">
            <div class="card-header bg-white d-flex flex-wrap align-items-center gap-2">
                <span class="fw-semibold"><i class="bi bi-eye"></i> <?= e(__('etpl_preview')) ?></span>
                <div class="btn-group btn-group-sm ms-auto" role="group">
                    <button type="button" class="btn btn-outline-secondary active" data-etpl-lang="bn">বাংলা</button>
                    <button type="button" class="btn btn-outline-secondary" data-etpl-lang="en">English</button>
                </div>
            </div>
            <iframe title="<?= e(__('etpl_preview')) ?>" src="<?= e($base . '/preview?lang=bn') ?>" data-etpl-frame data-src="<?= e($base . '/preview') ?>" style="width:100%;height:520px;border:0;background:#f2f5f5" sandbox="allow-same-origin"></iframe>
            <div class="card-footer bg-white small d-flex flex-wrap align-items-center gap-2">
                <span class="text-muted"><?= e(__('etpl_preview_help')) ?></span>
                <?php if (!$ro): ?>
                    <form method="post" action="<?= e($base . '/test') ?>" class="ms-auto d-flex gap-1">
                        <?= csrf_field() ?><input type="hidden" name="lang" value="bn" data-etpl-test-lang>
                        <button class="btn btn-sm btn-outline-primary"><i class="bi bi-send"></i> <?= e(__('etpl_send_test')) ?></button>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
