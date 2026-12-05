<?php
/** Category requests from sellers. Vars: $rows, $tree */
$badge = ['pending' => 'warning', 'approved' => 'success', 'rejected' => 'danger'];
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
        <h1 class="h4 mb-0"><i class="bi bi-lightbulb"></i> <?= e(__('vc_admin_title')) ?></h1>
        <span class="small text-muted"><?= e(__('vc_admin_intro')) ?></span>
    </div>
    <a class="btn btn-outline-secondary btn-sm" href="<?= e(url('admin/categories')) ?>"><i class="bi bi-arrow-left"></i> <?= e(__('categories')) ?></a>
</div>

<?php if (!$rows): ?>
    <div class="card border-0 shadow-sm"><div class="card-body text-center text-muted py-5"><i class="bi bi-inbox display-6 d-block mb-2"></i><?= e(__('vc_admin_empty')) ?></div></div>
<?php endif; ?>

<?php foreach ($rows as $r): $pending = $r['status'] === 'pending'; ?>
<div class="card border-0 shadow-sm mb-3 <?= $pending ? 'border-start border-4 border-warning' : '' ?>">
    <div class="card-body">
        <div class="d-flex flex-wrap justify-content-between gap-2 mb-2">
            <div>
                <span class="fw-bold fs-6"><?= e($r['name_en']) ?></span><?= $r['name_bn'] ? ' <span class="text-muted">/ ' . e($r['name_bn']) . '</span>' : '' ?>
                <span class="badge bg-<?= $badge[$r['status']] ?>-subtle text-<?= $badge[$r['status']] ?>-emphasis"><?= e(__('vc_st_' . $r['status'])) ?></span>
                <div class="small text-muted"><i class="bi bi-shop"></i> <a href="<?= e(url('admin/vendors/' . $r['vendor_id'])) ?>"><?= e(tr($r['shop_name_bn'], $r['shop_name'])) ?></a>
                    <?= $r['phone'] ? ' · ' . e($r['phone']) : '' ?> · <?= e(dt($r['created_at'])) ?>
                    <?php if ($r['parent_en']): ?> · <?= e(__('vc_parent')) ?>: <?= e(tr($r['parent_bn'], $r['parent_en'])) ?><?php endif; ?></div>
                <?php if ($r['note']): ?><div class="small mt-1"><i class="bi bi-chat-left-quote"></i> <?= e($r['note']) ?></div><?php endif; ?>
                <?php if (!$pending && $r['admin_note']): ?><div class="small mt-1 text-muted"><?= e(__('vc_your_note')) ?>: <?= e($r['admin_note']) ?></div><?php endif; ?>
                <?php if ($r['category_id']): ?><div class="small mt-1"><a href="<?= e(url('admin/categories/' . $r['category_id'] . '/edit')) ?>"><i class="bi bi-box-arrow-up-right"></i> <?= e(tr($r['cat_bn'], (string) $r['cat_en'])) ?></a></div><?php endif; ?>
            </div>
        </div>
        <?php if ($pending && can('categories.create')): ?>
        <form method="post" action="<?= e(url('admin/categories/requests/' . $r['id'])) ?>" class="row g-2 align-items-end">
            <?= csrf_field() ?>
            <div class="col-md-3"><label class="form-label small mb-0"><?= e(__('vc_name_en')) ?></label><input class="form-control form-control-sm" name="name_en" value="<?= e($r['name_en']) ?>" maxlength="150"></div>
            <div class="col-md-3"><label class="form-label small mb-0"><?= e(__('vc_name_bn')) ?></label><input class="form-control form-control-sm" name="name_bn" value="<?= e((string) $r['name_bn']) ?>" maxlength="150"></div>
            <div class="col-md-3"><label class="form-label small mb-0"><?= e(__('vc_parent')) ?></label>
                <select class="form-select form-select-sm" name="parent_id"><option value=""><?= e(__('vc_top_level')) ?></option>
                    <?php foreach ($tree as $c): ?><option value="<?= (int) $c['id'] ?>" <?= (int) $r['parent_id'] === (int) $c['id'] ? 'selected' : '' ?>><?= e($c['path']) ?></option><?php endforeach; ?></select></div>
            <div class="col-md-3"><label class="form-label small mb-0"><?= e(__('vc_reply')) ?></label><input class="form-control form-control-sm" name="admin_note" maxlength="500" placeholder="<?= e(__('vc_reply_ph')) ?>"></div>
            <div class="col-12 d-flex gap-2 justify-content-end">
                <button class="btn btn-sm btn-outline-danger" name="action" value="reject"><i class="bi bi-x-lg"></i> <?= e(__('reject')) ?></button>
                <button class="btn btn-sm btn-success" name="action" value="approve"><i class="bi bi-check-lg"></i> <?= e(__('vc_approve_create')) ?></button>
            </div>
        </form>
        <?php endif; ?>
    </div>
</div>
<?php endforeach; ?>
