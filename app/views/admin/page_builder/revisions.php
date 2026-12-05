<?php
/** Revision history of a page. Vars: $page, $pages, $revisions, $viewUrl */
$canEdit = can('page_builder.edit');
$preview = static function (int $id) use ($viewUrl): ?string {
    return $viewUrl ? $viewUrl . (str_contains($viewUrl, '?') ? '&' : '?') . 'pb_rev=' . $id : null;
};
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
        <a href="<?= e(url('admin/page-builder?page=' . rawurlencode($page))) ?>" class="small text-decoration-none"><i class="bi bi-arrow-left"></i> <?= e(__('page_builder')) ?></a>
        <h1 class="h4 mb-0"><i class="bi bi-clock-history"></i> <?= e(__('rev_title')) ?> · <?= e($pages[$page] ?? $page) ?></h1>
    </div>
    <form method="get" action="<?= e(url('admin/page-builder/revisions')) ?>" class="d-flex gap-2">
        <select class="form-select form-select-sm" name="page" data-autosubmit aria-label="<?= e(__('pb_choose_page')) ?>">
            <?php foreach ($pages as $k => $label): ?><option value="<?= e($k) ?>" <?= $k === $page ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
        </select>
        <noscript><button class="btn btn-sm btn-primary"><?= e(__('apply')) ?></button></noscript>
    </form>
</div>
<div class="alert alert-light border small"><i class="bi bi-info-circle"></i> <?= e(__('rev_help', ['n' => num(PageRevision::KEEP)])) ?></div>
<div class="card border-0 shadow-sm">
    <ul class="list-group list-group-flush">
        <?php foreach ($revisions as $i => $r): $pv = $preview((int) $r['id']); ?>
            <li class="list-group-item d-flex flex-wrap align-items-center gap-2">
                <span class="badge <?= $i === 0 ? 'text-bg-success' : 'text-bg-light border' ?>">#<?= e(num((int) $r['id'])) ?></span>
                <div class="flex-grow-1 min-w-0">
                    <div class="fw-semibold text-truncate"><?= e($r['label']) ?><?php if ($i === 0): ?> <span class="badge text-bg-success-subtle text-success-emphasis border"><?= e(__('rev_current')) ?></span><?php endif; ?></div>
                    <div class="small text-muted"><i class="bi bi-clock"></i> <?= e(dt($r['created_at'])) ?> · <?= e(Helpers::ago($r['created_at'])) ?>
                        <?php if ($r['user_name']): ?> · <i class="bi bi-person"></i> <?= e($r['user_name']) ?><?php endif; ?>
                        · <?= e(__('rev_sections_n', ['n' => num((int) $r['section_count'])])) ?></div>
                </div>
                <?php if ($pv): ?><a class="btn btn-sm btn-outline-secondary" href="<?= e($pv) ?>" target="_blank" rel="noopener"><i class="bi bi-eye"></i> <?= e(__('rev_preview')) ?></a><?php endif; ?>
                <?php if ($canEdit && $i > 0): ?>
                    <form method="post" action="<?= e(url('admin/page-builder/revisions/' . (int) $r['id'] . '/restore')) ?>" data-confirm="<?= e(__('rev_restore_confirm', ['when' => dt($r['created_at'])])) ?>">
                        <?= csrf_field() ?><button class="btn btn-sm btn-brand"><i class="bi bi-arrow-counterclockwise"></i> <?= e(__('rev_restore')) ?></button>
                    </form>
                <?php endif; ?>
            </li>
        <?php endforeach; ?>
    </ul>
</div>
