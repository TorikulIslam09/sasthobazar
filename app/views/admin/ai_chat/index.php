<?php /** AI chat inbox. Vars: $chats, $pager, $f, $counts, $ready */
$tab = static function (string $v, string $label, int $n, string $cls = '') use ($f): string {
    $on = $f['view'] === $v;
    return '<li class="nav-item"><a class="nav-link' . ($on ? ' active' : '') . '" href="' . e(url('admin/ai-chat?view=' . $v . ($f['channel'] ? '&channel=' . $f['channel'] : ''))) . '">' . e($label)
        . ' <span class="badge ' . ($on ? 'text-bg-light' : ($cls ?: 'text-bg-secondary')) . '">' . e(num($n)) . '</span></a></li>';
};
$who = static fn(array $c) => $c['name'] ?: ($c['phone'] ?: ($c['wa_phone'] ? '+' . $c['wa_phone'] : __('aic_visitor')));
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <h1 class="h4 mb-0"><i class="bi bi-robot"></i> <?= e(__('aic_title')) ?></h1>
    <div class="d-flex gap-2 align-items-center">
        <span class="small text-muted"><?= e(__('aic_bot_today', ['n' => num((int) ($counts['bot_today'] ?? 0))])) ?></span>
        <?php if (can('ai_chat.configure')): ?><a class="btn btn-outline-secondary btn-sm" href="<?= e(url('admin/settings/ai-chat')) ?>"><i class="bi bi-gear"></i> <?= e(__('aic_settings')) ?></a><?php endif; ?>
    </div>
</div>
<?php if (!$ready): ?>
    <div class="alert alert-warning small"><i class="bi bi-exclamation-triangle"></i> <?= e(__('aic_not_ready')) ?>
        <?php if (can('ai_chat.configure')): ?><a href="<?= e(url('admin/settings/ai-chat')) ?>"><?= e(__('aic_settings')) ?></a><?php endif; ?></div>
<?php endif; ?>
<ul class="nav nav-pills small mb-3 flex-nowrap overflow-auto">
    <?= $tab('staff', __('aic_needs_staff'), (int) ($counts['staff'] ?? 0), 'text-bg-danger') ?>
    <?= $tab('open', __('aic_open'), (int) ($counts['open'] ?? 0)) ?>
    <?= $tab('closed', __('aic_closed'), (int) ($counts['closed'] ?? 0)) ?>
    <?= $tab('all', __('all'), (int) ($counts['total'] ?? 0)) ?>
</ul>
<form method="get" class="d-flex flex-wrap gap-2 mb-3">
    <input type="hidden" name="view" value="<?= e($f['view']) ?>">
    <input class="form-control form-control-sm" style="max-width: 240px" name="q" value="<?= e($f['q']) ?>" placeholder="<?= e(__('aic_search_ph')) ?>" aria-label="<?= e(__('search')) ?>">
    <select class="form-select form-select-sm" style="max-width: 160px" name="channel" aria-label="<?= e(__('aic_channel')) ?>">
        <option value=""><?= e(__('aic_all_channels')) ?></option>
        <option value="web" <?= $f['channel'] === 'web' ? 'selected' : '' ?>><?= e(__('aic_ch_web')) ?></option>
        <option value="whatsapp" <?= $f['channel'] === 'whatsapp' ? 'selected' : '' ?>>WhatsApp</option>
    </select>
    <button class="btn btn-sm btn-brand"><i class="bi bi-search"></i></button>
</form>
<div class="card border-0 shadow-sm">
    <div class="list-group list-group-flush small">
        <?php if (!$chats): ?><div class="list-group-item text-center text-muted py-4"><?= e(__('aic_empty')) ?></div><?php endif; ?>
        <?php foreach ($chats as $c): ?>
            <a class="list-group-item list-group-item-action d-flex gap-3 align-items-start<?= (int) $c['needs_staff'] ? ' aic-needs' : '' ?>" href="<?= e(url('admin/ai-chat/' . (int) $c['id'])) ?>">
                <span class="aic-ch aic-ch-<?= e($c['channel']) ?>" title="<?= e($c['channel'] === 'whatsapp' ? 'WhatsApp' : __('aic_ch_web')) ?>"><i class="bi <?= $c['channel'] === 'whatsapp' ? 'bi-whatsapp' : 'bi-globe2' ?>"></i></span>
                <span class="flex-grow-1 min-w-0">
                    <span class="d-flex justify-content-between gap-2">
                        <span class="fw-semibold text-truncate"><?= e($who($c)) ?>
                            <?php if ($c['user_id']): ?><i class="bi bi-person-check text-success" title="<?= e(__('customer')) ?>"></i><?php endif; ?></span>
                        <span class="text-muted text-nowrap"><?= e(dt($c['last_message_at'], 'd M, h:i A')) ?></span>
                    </span>
                    <span class="d-block text-muted text-truncate"><?= $c['last_sender'] === 'customer' ? '' : '<i class="bi bi-reply"></i> ' ?><?= e(mb_substr((string) $c['last_body'], 0, 140)) ?></span>
                    <span class="d-flex flex-wrap gap-1 mt-1">
                        <?php if ((int) $c['needs_staff']): ?><span class="badge text-bg-danger"><?= e(__('aic_needs_staff')) ?></span><?php endif; ?>
                        <span class="badge <?= $c['mode'] === 'bot' ? 'text-bg-info' : 'text-bg-warning' ?>"><?= e(__('aic_mode_' . $c['mode'])) ?></span>
                        <?php if ($c['status'] === 'closed'): ?><span class="badge text-bg-secondary"><?= e(__('aic_closed')) ?></span><?php endif; ?>
                        <?php if ($c['handover_reason'] && (int) $c['needs_staff']): ?><span class="text-danger text-truncate" style="max-width: 340px"><?= e($c['handover_reason']) ?></span><?php endif; ?>
                        <?php if ($c['last_error'] && !(int) $c['needs_staff']): ?><span class="text-danger"><i class="bi bi-exclamation-circle"></i> <?= e(mb_substr((string) $c['last_error'], 0, 80)) ?></span><?php endif; ?>
                    </span>
                </span>
            </a>
        <?php endforeach; ?>
    </div>
</div>
<div class="mt-3"><?= $pager->links() ?></div>
