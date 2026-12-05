<?php
/** Vendor: categories + request a new one. Vars: $tree, $requests, $input, $errors */
$active = array_values(array_filter($tree, static fn($c) => (int) $c['is_active'] === 1));
$val = static fn(string $k) => (string) ($input[$k] ?? '');
$badge = ['pending' => 'warning', 'approved' => 'success', 'rejected' => 'danger'];
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
        <h1 class="h4 mb-0"><i class="bi bi-diagram-3"></i> <?= e(__('vc_title')) ?></h1>
        <span class="small text-muted"><?= e(__('vc_intro')) ?></span>
    </div>
    <a class="btn btn-sm btn-brand" href="#request"><i class="bi bi-plus-lg"></i> <?= e(__('vc_request_new')) ?></a>
</div>

<div class="row g-3">
    <div class="col-lg-7">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-header bg-white d-flex align-items-center gap-2">
                <span class="fw-semibold me-auto"><?= e(__('vc_available', ['n' => num(count($active))])) ?></span>
                <input type="search" class="form-control form-control-sm" style="max-width:220px" placeholder="<?= e(__('search')) ?>" data-vc-filter aria-label="<?= e(__('search')) ?>">
            </div>
            <div class="list-group list-group-flush" style="max-height:560px;overflow:auto">
                <?php foreach ($active as $c): ?>
                    <div class="list-group-item py-1 small d-flex justify-content-between" data-vc-row="<?= e(mb_strtolower($c['name_en'] . ' ' . $c['name_bn'])) ?>" style="padding-left:<?= 12 + 18 * (int) $c['depth'] ?>px">
                        <span><?= (int) $c['depth'] ? '<span class="text-muted">└</span> ' : '<i class="bi bi-folder2 text-brand"></i> ' ?><?= e(Category::label($c)) ?></span>
                        <?php if ((int) $c['requires_prescription']): ?><span class="badge bg-danger-subtle text-danger">Rx</span><?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
    <div class="col-lg-5">
        <form class="card border-0 shadow-sm mb-3" method="post" action="<?= e(url('vendor-panel/categories')) ?>" id="request">
            <?= csrf_field() ?>
            <div class="card-header bg-white fw-semibold"><i class="bi bi-lightbulb"></i> <?= e(__('vc_request_new')) ?></div>
            <div class="card-body">
                <p class="small text-muted"><?= e(__('vc_request_help')) ?></p>
                <div class="mb-2">
                    <label class="form-label small" for="vc_en"><?= e(__('vc_name_en')) ?> *</label>
                    <input class="form-control form-control-sm <?= isset($errors['name_en']) ? 'is-invalid' : '' ?>" id="vc_en" name="name_en" maxlength="150" required value="<?= e($val('name_en')) ?>" placeholder="Diabetic care">
                    <?php if (isset($errors['name_en'])): ?><div class="invalid-feedback"><?= e($errors['name_en']) ?></div><?php endif; ?>
                </div>
                <div class="mb-2">
                    <label class="form-label small" for="vc_bn"><?= e(__('vc_name_bn')) ?></label>
                    <input class="form-control form-control-sm <?= isset($errors['name_bn']) ? 'is-invalid' : '' ?>" id="vc_bn" name="name_bn" maxlength="150" value="<?= e($val('name_bn')) ?>" placeholder="ডায়াবেটিক কেয়ার">
                </div>
                <div class="mb-2">
                    <label class="form-label small" for="vc_parent"><?= e(__('vc_parent')) ?></label>
                    <select class="form-select form-select-sm" id="vc_parent" name="parent_id">
                        <option value=""><?= e(__('vc_top_level')) ?></option>
                        <?php foreach ($active as $c): ?><option value="<?= (int) $c['id'] ?>" <?= $val('parent_id') === (string) $c['id'] ? 'selected' : '' ?>><?= e($c['path']) ?></option><?php endforeach; ?>
                    </select>
                </div>
                <div class="mb-3">
                    <label class="form-label small" for="vc_note"><?= e(__('vc_note')) ?></label>
                    <textarea class="form-control form-control-sm" id="vc_note" name="note" rows="2" maxlength="500" placeholder="<?= e(__('vc_note_ph')) ?>"><?= e($val('note')) ?></textarea>
                </div>
                <button class="btn btn-brand btn-sm w-100"><i class="bi bi-send"></i> <?= e(__('vc_send')) ?></button>
            </div>
        </form>

        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white fw-semibold"><?= e(__('vc_my_requests')) ?></div>
            <ul class="list-group list-group-flush small">
                <?php if (!$requests): ?><li class="list-group-item text-muted text-center py-3"><?= e(__('vc_no_requests')) ?></li><?php endif; ?>
                <?php foreach ($requests as $r): ?>
                    <li class="list-group-item">
                        <div class="d-flex justify-content-between gap-2">
                            <b><?= e(tr($r['name_bn'], $r['name_en'])) ?></b>
                            <span class="badge bg-<?= $badge[$r['status']] ?>-subtle text-<?= $badge[$r['status']] ?>-emphasis"><?= e(__('vc_st_' . $r['status'])) ?></span>
                        </div>
                        <div class="text-muted"><?= $r['parent_en'] ? e(tr($r['parent_bn'], $r['parent_en'])) . ' › ' : '' ?><?= e(dt($r['created_at'], 'd M Y')) ?></div>
                        <?php if ($r['admin_note']): ?><div class="<?= $r['status'] === 'rejected' ? 'text-danger' : 'text-success' ?>"><i class="bi bi-chat-left-text"></i> <?= e($r['admin_note']) ?></div><?php endif; ?>
                        <?php if ($r['status'] === 'approved'): ?><a href="<?= e(url('vendor-panel/products/create')) ?>"><?= e(__('vc_use_now')) ?> →</a><?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>
    </div>
</div>
<script>
(() => {
    const f = document.querySelector('[data-vc-filter]');
    if (f) f.addEventListener('input', () => {
        const q = f.value.trim().toLowerCase();
        document.querySelectorAll('[data-vc-row]').forEach((r) => { r.classList.toggle('d-none', q !== '' && !r.dataset.vcRow.includes(q)); });
    });
})();
</script>
