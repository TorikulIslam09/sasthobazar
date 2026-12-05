<?php /** One chat. Vars: $c, $messages, $orders, $waClosed */
$who = $c['name'] ?: ($c['phone'] ?: ($c['wa_phone'] ? '+' . $c['wa_phone'] : __('aic_visitor')));
$canReply = can('ai_chat.reply');
$lastId = $messages ? (int) end($messages)['id'] : 0;
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
        <a class="small text-decoration-none" href="<?= e(url('admin/ai-chat')) ?>"><i class="bi bi-arrow-left"></i> <?= e(__('aic_title')) ?></a>
        <h1 class="h5 mb-0 mt-1"><i class="bi <?= $c['channel'] === 'whatsapp' ? 'bi-whatsapp text-success' : 'bi-globe2 text-primary' ?>"></i> <?= e($who) ?>
            <span class="badge <?= $c['mode'] === 'bot' ? 'text-bg-info' : 'text-bg-warning' ?> align-middle" data-aic-mode><?= e(__('aic_mode_' . $c['mode'])) ?></span>
            <?php if ($c['status'] === 'closed'): ?><span class="badge text-bg-secondary align-middle"><?= e(__('aic_closed')) ?></span><?php endif; ?>
        </h1>
    </div>
    <?php if ($canReply): ?>
        <form method="post" action="<?= e(url('admin/ai-chat/' . (int) $c['id'] . '/action')) ?>" class="d-flex flex-wrap gap-2">
            <?= csrf_field() ?>
            <?php if ($c['mode'] === 'human'): ?>
                <button class="btn btn-sm btn-outline-info" name="do" value="bot"><i class="bi bi-robot"></i> <?= e(__('aic_resume_bot')) ?></button>
            <?php else: ?>
                <button class="btn btn-sm btn-outline-warning" name="do" value="human"><i class="bi bi-person-raised-hand"></i> <?= e(__('aic_take_over')) ?></button>
            <?php endif; ?>
            <?php if ($c['status'] === 'open'): ?>
                <button class="btn btn-sm btn-outline-secondary" name="do" value="close"><i class="bi bi-check2-circle"></i> <?= e(__('aic_close')) ?></button>
            <?php else: ?>
                <button class="btn btn-sm btn-outline-secondary" name="do" value="reopen"><i class="bi bi-arrow-counterclockwise"></i> <?= e(__('aic_reopen')) ?></button>
            <?php endif; ?>
        </form>
    <?php endif; ?>
</div>

<div class="row g-3">
    <div class="col-lg-8">
        <div class="card border-0 shadow-sm">
            <div class="card-body aic-thread" data-aic-thread data-aic-poll="<?= e(url('admin/ai-chat/' . (int) $c['id'] . '/poll')) ?>" data-aic-last="<?= $lastId ?>">
                <?php foreach ($messages as $m): ?>
                    <div class="aic-msg aic-<?= e($m['sender']) ?>">
                        <div class="aic-bubble"><?= nl2br(e($m['body'])) ?></div>
                        <div class="aic-meta"><?= e($m['sender'] === 'staff' ? ($m['staff_name'] ?: __('staff')) : __('aic_from_' . $m['sender'])) ?> · <?= e(dt($m['created_at'], 'd M, h:i A')) ?></div>
                    </div>
                <?php endforeach; ?>
                <?php if (!$messages): ?><div class="text-center text-muted py-4"><?= e(__('aic_no_messages')) ?></div><?php endif; ?>
            </div>
            <?php if ($canReply): ?>
                <form method="post" action="<?= e(url('admin/ai-chat/' . (int) $c['id'] . '/reply')) ?>" class="card-footer bg-white">
                    <?= csrf_field() ?>
                    <?php if ($waClosed): ?><div class="alert alert-warning small py-2 mb-2"><i class="bi bi-clock-history"></i> <?= e(__('aic_wa_window')) ?></div><?php endif; ?>
                    <div class="d-flex gap-2">
                        <textarea class="form-control" name="body" rows="2" maxlength="3000" required placeholder="<?= e(__('aic_reply_ph')) ?>" aria-label="<?= e(__('reply')) ?>" <?= $waClosed ? 'disabled' : '' ?>></textarea>
                        <button class="btn btn-brand align-self-end" <?= $waClosed ? 'disabled' : '' ?>><i class="bi bi-send"></i></button>
                    </div>
                    <div class="form-text"><?= e(__('aic_reply_help')) ?></div>
                </form>
            <?php endif; ?>
        </div>
    </div>
    <div class="col-lg-4">
        <div class="card border-0 shadow-sm mb-3">
            <div class="card-header bg-white fw-semibold"><?= e(__('customer')) ?></div>
            <div class="card-body small">
                <dl class="row mb-0">
                    <dt class="col-5"><?= e(__('name')) ?></dt><dd class="col-7"><?= e($c['name'] ?: '—') ?></dd>
                    <dt class="col-5"><?= e(__('phone')) ?></dt><dd class="col-7"><?= e($c['phone'] ?: ($c['wa_phone'] ? '+' . $c['wa_phone'] : '—')) ?></dd>
                    <dt class="col-5"><?= e(__('aic_channel')) ?></dt><dd class="col-7"><?= e($c['channel'] === 'whatsapp' ? 'WhatsApp' : __('aic_ch_web')) ?></dd>
                    <?php if ($c['user_id'] && can('customers.view')): ?><dt class="col-5"><?= e(__('account')) ?></dt><dd class="col-7"><a href="<?= e(url('admin/customers/' . (int) $c['user_id'])) ?>">#<?= (int) $c['user_id'] ?></a></dd><?php endif; ?>
                    <dt class="col-5"><?= e(__('aic_started')) ?></dt><dd class="col-7"><?= e(dt($c['created_at'], 'd M Y, h:i A')) ?></dd>
                    <dt class="col-5"><?= e(__('aic_usage')) ?></dt><dd class="col-7"><?= e(num((int) $c['turns'])) ?> · <?= e(num(number_format(((int) $c['tokens_in'] + (int) $c['tokens_out']) / 1000, 1))) ?>k tokens</dd>
                </dl>
                <?php if ($c['handover_reason']): ?><div class="alert alert-<?= (int) $c['needs_staff'] ? 'danger' : 'light' ?> py-2 mt-2 mb-0"><strong><?= e(__('aic_handover_reason')) ?>:</strong> <?= e($c['handover_reason']) ?></div><?php endif; ?>
                <?php if ($c['last_error']): ?><div class="alert alert-warning py-2 mt-2 mb-0"><i class="bi bi-exclamation-triangle"></i> <?= e($c['last_error']) ?></div><?php endif; ?>
            </div>
        </div>
        <?php if ($orders && can('orders.view')): ?>
            <div class="card border-0 shadow-sm">
                <div class="card-header bg-white fw-semibold"><?= e(__('recent_orders')) ?></div>
                <div class="list-group list-group-flush small">
                    <?php foreach ($orders as $o): ?>
                        <a class="list-group-item list-group-item-action d-flex justify-content-between" href="<?= e(url('admin/orders/' . (int) $o['id'])) ?>">
                            <span>#<?= e($o['order_no']) ?> <?php if (in_array($o['source'], ['chat', 'whatsapp'], true)): ?><i class="bi bi-robot text-info" title="<?= e(__('aic_bot_order')) ?>"></i><?php endif; ?><div class="text-muted"><?= e(dt($o['created_at'], 'd M Y')) ?></div></span>
                            <span class="text-end"><?= e(money($o['grand_total'])) ?><div><?= OrderView::badge($o['status']) ?></div></span>
                        </a>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>
