<?php /** Reviews moderation. Vars: $reviews, $pager, $status, $rating, $q, $counts, $auto */
$stars = static fn(int $n) => str_repeat('★', $n) . '<span class="text-muted">' . str_repeat('☆', 5 - $n) . '</span>';
$canMod = can('reviews.moderate');
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <h1 class="h4 mb-0"><i class="bi bi-star"></i> <?= e(__('reviews')) ?></h1>
    <?php if ($canMod): ?>
        <form method="post" action="<?= e(url('admin/reviews/settings')) ?>" class="d-flex align-items-center gap-2">
            <?= csrf_field() ?>
            <div class="form-check form-switch mb-0"><input class="form-check-input" type="checkbox" role="switch" name="review_auto_approve" value="1" id="raa" <?= $auto ? 'checked' : '' ?> onchange="this.form.submit()"><label class="form-check-label small" for="raa"><?= e(__('review_auto_approve')) ?></label></div>
            <noscript><button class="btn btn-sm btn-outline-secondary"><?= e(__('save')) ?></button></noscript>
        </form>
    <?php endif; ?>
</div>
<ul class="nav nav-pills small mb-3">
    <?php foreach (['' => __('all'), 'pending' => __('rv_pending'), 'approved' => __('rv_approved'), 'rejected' => __('rv_rejected')] as $k => $label): ?>
        <li class="nav-item"><a class="nav-link<?= $status === $k ? ' active' : '' ?>" href="<?= e(url('admin/reviews' . ($k !== '' ? '?status=' . $k : ''))) ?>"><?= e($label) ?><?php if ($k !== ''): ?> <span class="badge <?= $status === $k ? 'text-bg-light' : ($k === 'pending' && !empty($counts['pending']) ? 'text-bg-warning' : 'text-bg-secondary') ?>"><?= e(num((int) ($counts[$k] ?? 0))) ?></span><?php endif; ?></a></li>
    <?php endforeach; ?>
</ul>
<form method="get" class="d-flex flex-wrap gap-2 mb-3">
    <?php if ($status !== ''): ?><input type="hidden" name="status" value="<?= e($status) ?>"><?php endif; ?>
    <input class="form-control form-control-sm" style="max-width: 260px" name="q" value="<?= e($q) ?>" placeholder="<?= e(__('review_search_ph')) ?>" aria-label="<?= e(__('search')) ?>">
    <select class="form-select form-select-sm" style="max-width: 140px" name="rating" aria-label="<?= e(__('rating')) ?>">
        <option value=""><?= e(__('all_ratings')) ?></option>
        <?php for ($i = 5; $i >= 1; $i--): ?><option value="<?= $i ?>" <?= $rating === $i ? 'selected' : '' ?>><?= str_repeat('★', $i) ?></option><?php endfor; ?>
    </select>
    <button class="btn btn-sm btn-brand"><i class="bi bi-search"></i></button>
</form>
<form method="post" action="<?= e(url('admin/reviews/moderate')) ?>" id="rvForm">
    <?= csrf_field() ?>
    <?php if ($canMod && $reviews): ?>
        <div class="d-flex flex-wrap gap-2 mb-2">
            <button class="btn btn-success btn-sm" name="action" value="approve"><i class="bi bi-check2"></i> <?= e(__('approve_selected')) ?></button>
            <button class="btn btn-outline-warning btn-sm" name="action" value="reject"><i class="bi bi-x"></i> <?= e(__('reject_selected')) ?></button>
            <?php if (can('reviews.delete')): ?><button class="btn btn-outline-danger btn-sm" name="action" value="delete" data-confirm-click="<?= e(__('reviews_delete_confirm')) ?>"><i class="bi bi-trash"></i> <?= e(__('delete_selected')) ?></button><?php endif; ?>
        </div>
    <?php endif; ?>
    <div class="card border-0 shadow-sm">
        <div class="table-responsive">
            <table class="table align-middle mb-0 small">
                <thead class="table-light"><tr>
                    <th style="width: 32px"><?php if ($canMod): ?><input class="form-check-input" type="checkbox" aria-label="<?= e(__('select_all')) ?>" onclick="document.querySelectorAll('#rvForm [name=&quot;ids[]&quot;]').forEach(c => c.checked = this.checked)"><?php endif; ?></th>
                    <th><?= e(__('review')) ?></th><th><?= e(__('product')) ?></th><th><?= e(__('customer')) ?></th><th><?= e(__('status')) ?></th><th class="text-end"><?= e(__('actions')) ?></th>
                </tr></thead>
                <tbody>
                <?php if (!$reviews): ?><tr><td colspan="6" class="text-center text-muted py-4"><?= e(__('no_records')) ?></td></tr><?php endif; ?>
                <?php foreach ($reviews as $r): $id = (int) $r['id']; ?>
                    <tr class="<?= $r['status'] === 'pending' ? 'table-warning' : '' ?>">
                        <td><?php if ($canMod): ?><input class="form-check-input" type="checkbox" name="ids[]" value="<?= $id ?>" aria-label="#<?= $id ?>"><?php endif; ?></td>
                        <td style="max-width: 380px">
                            <div class="text-warning"><?= $stars((int) $r['rating']) ?></div>
                            <?php if ($r['title']): ?><div class="fw-semibold"><?= e($r['title']) ?></div><?php endif; ?>
                            <div><?= e($r['comment'] ?? '') ?></div>
                            <div class="text-muted"><?= e(dt($r['created_at'], 'd M Y, h:i A')) ?><?= (int) $r['is_verified_purchase'] ? ' · <span class="text-success"><i class="bi bi-patch-check"></i> ' . e(__('verified_purchase')) . '</span>' : '' ?></div>
                        </td>
                        <td><a href="<?= e(url('product/' . $r['product_slug'])) ?>" target="_blank" rel="noopener"><?= e($r['product_name']) ?></a><?= $r['shop_name'] ? '<div class="text-muted">' . e($r['shop_name']) . '</div>' : '' ?></td>
                        <td><?= e($r['customer_name'] ?? '—') ?><?= $r['user_id'] === null ? ' <span class="badge text-bg-light border">' . e(__('rv_guest')) . '</span>' : '' ?><div class="text-muted"><?= e($r['customer_phone'] ?? '') ?></div></td>
                        <td><span class="badge text-bg-<?= ['pending' => 'warning', 'approved' => 'success', 'rejected' => 'secondary'][$r['status']] ?>"><?= e(__('rv_' . $r['status'])) ?></span></td>
                        <td class="text-end text-nowrap">
                            <?php if ($canMod): ?>
                                <button type="button" class="btn btn-sm btn-outline-primary" data-rv-edit="<?= e(json_encode(['id' => $id, 'rating' => (int) $r['rating'], 'title' => (string) $r['title'], 'comment' => (string) $r['comment'], 'reply' => (string) $r['vendor_reply'], 'guest' => $r['user_id'] === null ? (string) $r['guest_name'] : null], JSON_UNESCAPED_UNICODE)) ?>" title="<?= e(__('edit')) ?>" aria-label="<?= e(__('edit')) ?>"><i class="bi bi-pencil"></i></button>
                                <?php if ($r['status'] !== 'approved'): ?><button class="btn btn-sm btn-outline-success" name="action" value="approve" onclick="this.form.querySelectorAll('[name=&quot;ids[]&quot;]').forEach(c => c.checked = c.value === '<?= $id ?>')" title="<?= e(__('approve')) ?>"><i class="bi bi-check2"></i></button><?php endif; ?>
                                <?php if ($r['status'] !== 'rejected'): ?><button class="btn btn-sm btn-outline-warning" name="action" value="reject" onclick="this.form.querySelectorAll('[name=&quot;ids[]&quot;]').forEach(c => c.checked = c.value === '<?= $id ?>')" title="<?= e(__('reject')) ?>"><i class="bi bi-x"></i></button><?php endif; ?>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</form>
<div class="mt-3"><?= $pager->links() ?></div>
<?php if ($canMod): ?>
<div class="modal fade" id="rvEdit" tabindex="-1" aria-labelledby="rvEditT" aria-hidden="true">
    <div class="modal-dialog modal-dialog-scrollable"><form class="modal-content" method="post" id="rvEditForm" data-base="<?= e(url('admin/reviews')) ?>">
        <?= csrf_field() ?>
        <div class="modal-header"><h2 class="modal-title fs-6" id="rvEditT"><i class="bi bi-pencil"></i> <?= e(__('rv_edit_title')) ?></h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?= e(__('close')) ?>"></button></div>
        <div class="modal-body">
            <div class="mb-3" id="rvEGuest"><label class="form-label" for="rvEName"><?= e(__('rv_your_name')) ?></label><input class="form-control" name="guest_name" id="rvEName" maxlength="120"></div>
            <div class="mb-3"><label class="form-label" for="rvERating"><?= e(__('rating')) ?></label>
                <select class="form-select" name="rating" id="rvERating"><?php for ($i = 5; $i >= 1; $i--): ?><option value="<?= $i ?>"><?= str_repeat('★', $i) ?> (<?= num($i) ?>)</option><?php endfor; ?></select></div>
            <div class="mb-3"><label class="form-label" for="rvETitle"><?= e(__('title')) ?></label><input class="form-control" name="title" id="rvETitle" maxlength="200"></div>
            <div class="mb-3"><label class="form-label" for="rvEComment"><?= e(__('review')) ?></label><textarea class="form-control" name="comment" id="rvEComment" rows="4" maxlength="3000"></textarea></div>
            <div><label class="form-label" for="rvEReply"><?= e(__('rv_reply_label')) ?></label><textarea class="form-control" name="vendor_reply" id="rvEReply" rows="3" maxlength="2000"></textarea></div>
        </div>
        <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal"><?= e(__('cancel')) ?></button><button class="btn btn-brand"><i class="bi bi-check2"></i> <?= e(__('save')) ?></button></div>
    </form></div>
</div>
<script>
document.addEventListener('click', function (e) {
    var b = e.target.closest('[data-rv-edit]');
    if (!b) { return; }
    var d = JSON.parse(b.getAttribute('data-rv-edit')), f = document.getElementById('rvEditForm');
    f.action = f.getAttribute('data-base') + '/' + d.id + '/update';
    f.rating.value = String(d.rating); f.title.value = d.title; f.comment.value = d.comment; f.vendor_reply.value = d.reply;
    document.getElementById('rvEGuest').hidden = d.guest === null;
    f.guest_name.disabled = d.guest === null; f.guest_name.value = d.guest || '';
    bootstrap.Modal.getOrCreateInstance(document.getElementById('rvEdit')).show();
});
</script>
<?php endif; ?>
