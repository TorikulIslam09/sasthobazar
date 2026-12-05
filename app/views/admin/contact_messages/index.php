<?php
/** Contact messages list. Vars: $rows, $pager, $status, $q, $counts */
$badge = ['new' => 'danger', 'read' => 'secondary', 'replied' => 'success', 'closed' => 'light border'];
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <h1 class="h4 mb-0"><i class="bi bi-envelope-paper"></i> <?= e(__('contact_messages')) ?></h1>
    <a class="btn btn-outline-secondary btn-sm" href="<?= e(url('page/contact-us')) ?>" target="_blank" rel="noopener"><i class="bi bi-box-arrow-up-right"></i> <?= e(__('contact_open_form')) ?></a>
</div>
<ul class="nav nav-pills small mb-3 gap-1">
    <li class="nav-item"><a class="nav-link<?= $status === '' ? ' active' : '' ?>" href="<?= e(url('admin/contact-messages')) ?>"><?= e(__('all')) ?> <span class="badge text-bg-light border"><?= e(num(array_sum(array_map('intval', $counts)))) ?></span></a></li>
    <?php foreach (AdminContactMessageController::STATUSES as $st): ?>
        <li class="nav-item"><a class="nav-link<?= $status === $st ? ' active' : '' ?>" href="<?= e(url('admin/contact-messages?status=' . $st)) ?>"><?= e(__('cm_status_' . $st)) ?> <span class="badge text-bg-<?= $badge[$st] ?>"><?= e(num((int) ($counts[$st] ?? 0))) ?></span></a></li>
    <?php endforeach; ?>
</ul>
<form method="get" class="mb-3 d-flex gap-2" style="max-width:420px">
    <?php if ($status): ?><input type="hidden" name="status" value="<?= e($status) ?>"><?php endif; ?>
    <input class="form-control form-control-sm" type="search" name="q" value="<?= e($q) ?>" placeholder="<?= e(__('cm_search')) ?>" aria-label="<?= e(__('cm_search')) ?>">
    <button class="btn btn-sm btn-outline-primary"><i class="bi bi-search"></i></button>
</form>
<div class="card border-0 shadow-sm">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0 small">
            <thead class="table-light"><tr><th>#</th><th><?= e(__('name')) ?></th><th><?= e(__('contact_message_label')) ?></th><th><?= e(__('status')) ?></th><th><?= e(__('date')) ?></th></tr></thead>
            <tbody>
            <?php if (!$rows): ?><tr><td colspan="5" class="text-center text-muted py-4"><?= e(__('cm_empty')) ?></td></tr><?php endif; ?>
            <?php foreach ($rows as $r): $link = url('admin/contact-messages/' . (int) $r['id']); ?>
                <tr class="<?= $r['status'] === 'new' ? 'fw-semibold' : '' ?>" style="cursor:pointer" onclick="location.href='<?= e($link) ?>'">
                    <td><a href="<?= e($link) ?>">CM<?= str_pad((string) $r['id'], 5, '0', STR_PAD_LEFT) ?></a></td>
                    <td><?= e($r['name']) ?><div class="text-muted fw-normal"><?= e($r['email']) ?> · <?= e($r['phone']) ?></div></td>
                    <td class="text-truncate" style="max-width:360px"><?= e(Html::excerpt($r['message'], 110)) ?></td>
                    <td><span class="badge text-bg-<?= $badge[$r['status']] ?>"><?= e(__('cm_status_' . $r['status'])) ?></span></td>
                    <td class="text-nowrap"><?= e(dt($r['created_at'])) ?><div class="text-muted fw-normal"><?= e(Helpers::ago($r['created_at'])) ?></div></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<div class="d-flex justify-content-between align-items-center mt-3">
    <span class="small text-muted"><?= e(__('showing', ['from' => num($pager->from()), 'to' => num($pager->to()), 'total' => num($pager->total)])) ?></span>
    <?= $pager->links() ?>
</div>
