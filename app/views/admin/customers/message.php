<?php
/** Send SMS / email to customers. Vars: $audience, $ids, $guests, $list, $reach, $tooMany, $smsOn, $mailOn, $old, $errors */
$err = static fn(string $f) => isset($errors[$f]) ? '<div class="invalid-feedback d-block">' . e($errors[$f]) . '</div>' : '';
$hasSelection = (bool) ($ids || $guests);
$sel = static fn(string $a) => url('admin/customers/message') . '?' . http_build_query(['audience' => $a] + ($a === 'selected' ? ['ids' => $ids, 'g' => $guests] : []));
$audIcons = ['selected' => 'bi-check2-square', 'all' => 'bi-people', 'buyers' => 'bi-bag-check', 'no_orders' => 'bi-person-dash', 'guests' => 'bi-person'];
$viaSms = ($old['via_sms'] ?? ($old ? '' : '1')) === '1';
$viaEmail = ($old['via_email'] ?? '') === '1';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <h1 class="h4 mb-0"><i class="bi bi-send"></i> <?= e(__('cmsg_title')) ?></h1>
    <div class="d-flex gap-2">
        <?php if (can('notifications.view')): ?><a class="btn btn-outline-secondary btn-sm" href="<?= e(url('admin/messages?event=admin_message')) ?>"><i class="bi bi-clock-history"></i> <?= e(__('cmsg_history')) ?></a><?php endif; ?>
        <a class="btn btn-outline-secondary btn-sm" href="<?= e(url('admin/customers')) ?>"><i class="bi bi-arrow-left"></i> <?= e(__('customers')) ?></a>
    </div>
</div>

<!-- Who gets it -->
<div class="d-flex flex-wrap gap-2 mb-3" role="group" aria-label="<?= e(__('cmsg_to')) ?>">
    <?php foreach (CustomerMessage::AUDIENCES as $a): if ($a === 'selected' && !$hasSelection) continue; ?>
        <a class="btn btn-sm <?= $audience === $a ? 'btn-brand' : 'btn-outline-secondary' ?>" href="<?= e($sel($a)) ?>"><i class="bi <?= $audIcons[$a] ?>"></i> <?= e(__('cmsg_aud_' . $a)) ?></a>
    <?php endforeach; ?>
</div>

<div class="row g-3">
    <div class="col-lg-7">
        <form method="post" action="<?= e(url('admin/customers/message')) ?>" class="card border-0 shadow-sm" data-cmsg novalidate
              data-confirm="<?= e(__('cmsg_confirm', ['n' => num($reach['total'])])) ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="audience" value="<?= e($audience) ?>">
            <?php foreach ($ids as $i): ?><input type="hidden" name="ids[]" value="<?= (int) $i ?>"><?php endforeach; ?>
            <?php foreach ($guests as $g): ?><input type="hidden" name="g[]" value="<?= e($g) ?>"><?php endforeach; ?>
            <div class="card-body">
                <label class="form-label small fw-semibold d-block"><?= e(__('cmsg_send_by')) ?></label>
                <div class="d-flex flex-wrap gap-3 mb-1">
                    <div class="form-check"><input class="form-check-input" type="checkbox" id="viaSms" name="via_sms" value="1" <?= $viaSms ? 'checked' : '' ?> data-cmsg-sms>
                        <label class="form-check-label" for="viaSms"><i class="bi bi-chat-dots"></i> SMS <small class="text-muted">(<?= e(num($reach['sms'])) ?>)</small></label></div>
                    <div class="form-check"><input class="form-check-input" type="checkbox" id="viaEmail" name="via_email" value="1" <?= $viaEmail ? 'checked' : '' ?> data-cmsg-email>
                        <label class="form-check-label" for="viaEmail"><i class="bi bi-envelope"></i> <?= e(__('email')) ?> <small class="text-muted">(<?= e(num($reach['email'])) ?>)</small></label></div>
                </div>
                <?= $err('via') ?>

                <div class="mt-3" data-cmsg-subject <?= $viaEmail ? '' : 'hidden' ?>>
                    <label class="form-label small fw-semibold" for="cmSub"><?= e(__('cmsg_subject')) ?> <span class="text-danger">*</span></label>
                    <input class="form-control<?= isset($errors['subject']) ? ' is-invalid' : '' ?>" id="cmSub" name="subject" maxlength="150" value="<?= e($old['subject'] ?? '') ?>" placeholder="<?= e(__('cmsg_subject_ph')) ?>"><?= $err('subject') ?>
                </div>

                <div class="mt-3">
                    <div class="d-flex flex-wrap justify-content-between align-items-end gap-2 mb-1">
                        <label class="form-label small fw-semibold mb-0" for="cmText"><?= e(__('message')) ?> <span class="text-danger">*</span></label>
                        <div class="d-flex flex-wrap gap-1">
                            <?php foreach (CustomerMessage::PLACEHOLDERS as $ph): ?>
                                <button type="button" class="btn btn-sm btn-light border py-0" data-cmsg-insert="<?= e($ph) ?>" title="<?= e(__('cmsg_ph_' . trim($ph, '{}'))) ?>"><?= e($ph) ?></button>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <textarea class="form-control<?= isset($errors['message']) ? ' is-invalid' : '' ?>" id="cmText" name="message" rows="7" maxlength="2000" data-cmsg-text
                              placeholder="<?= e(__('cmsg_text_ph')) ?>"><?= e($old['message'] ?? '') ?></textarea><?= $err('message') ?>
                    <div class="d-flex justify-content-between small text-muted mt-1">
                        <span><?= e(__('cmsg_ph_help')) ?></span>
                        <span data-cmsg-count data-tpl="<?= e(__('cmsg_sms_count', ['chars' => '{c}', 'sms' => '{s}'])) ?>"></span>
                    </div>
                </div>
                <?= $err('audience') ?>
            </div>
            <div class="card-footer bg-white d-flex flex-wrap align-items-center gap-2">
                <button class="btn btn-brand" <?= $reach['total'] && !$tooMany ? '' : 'disabled' ?>><i class="bi bi-send"></i> <?= e(__('cmsg_send_n', ['n' => num($reach['total'])])) ?></button>
                <span class="small text-muted"><?= e(__('cmsg_after_send')) ?></span>
            </div>
        </form>
    </div>

    <div class="col-lg-5">
        <?php if (!$smsOn || !$mailOn): ?>
            <div class="alert alert-warning small">
                <i class="bi bi-exclamation-triangle"></i>
                <?= e(__('cmsg_gateway_off', ['what' => implode(' / ', array_filter([!$smsOn ? 'SMS' : '', !$mailOn ? __('email') : '']))])) ?>
                <?php if (can('settings.view')): ?><a href="<?= e(url(!$smsOn ? 'admin/settings/sms' : 'admin/settings/email')) ?>"><?= e(__('settings')) ?> →</a><?php endif; ?>
            </div>
        <?php endif; ?>
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white fw-semibold d-flex justify-content-between">
                <span><i class="bi bi-people"></i> <?= e(__('cmsg_to')) ?>: <?= e(__('cmsg_aud_' . $audience)) ?></span>
                <span class="badge text-bg-light border"><?= e(num($reach['total'])) ?></span>
            </div>
            <?php if ($tooMany): ?>
                <div class="card-body small text-danger"><?= e(__('cmsg_too_many', ['n' => num(CustomerMessage::MAX)])) ?></div>
            <?php elseif (!$list): ?>
                <div class="card-body small text-muted"><?= e(__('cmsg_nobody')) ?></div>
            <?php else: ?>
                <ul class="list-group list-group-flush small" style="max-height: 420px; overflow:auto">
                    <?php foreach (array_slice($list, 0, 100) as $r): ?>
                        <li class="list-group-item d-flex justify-content-between gap-2">
                            <span class="text-truncate"><?= e($r['name'] ?: '—') ?><?= $r['user_id'] === null ? ' <span class="badge text-bg-secondary">' . e(__('guest')) . '</span>' : '' ?></span>
                            <span class="text-muted text-nowrap">
                                <?= $r['phone'] ? '<i class="bi bi-phone"></i> ' . e($r['phone']) : '' ?>
                                <?= filter_var((string) $r['email'], FILTER_VALIDATE_EMAIL) ? ' <i class="bi bi-envelope" title="' . e($r['email']) . '"></i>' : '' ?>
                            </span>
                        </li>
                    <?php endforeach; ?>
                    <?php if (count($list) > 100): ?><li class="list-group-item text-muted"><?= e(__('cmsg_and_more', ['n' => num(count($list) - 100)])) ?></li><?php endif; ?>
                </ul>
            <?php endif; ?>
        </div>
    </div>
</div>
