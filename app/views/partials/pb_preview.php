<?php
/** Bar shown while an admin previews an older page revision (?pb_rev=ID). Nothing for visitors. */
$pv = PageRevision::preview();
if (!$pv) {
    return;
}
$exit = strtok((string) ($_SERVER['REQUEST_URI'] ?? '/'), '?');
$q = $_GET;
unset($q['pb_rev']);
$exit .= $q ? '?' . http_build_query($q) : '';
?>
<div class="pb-preview-bar" role="status">
    <span><i class="bi bi-clock-history"></i> <?= e(__('rev_previewing', ['n' => num($pv['id']), 'when' => dt($pv['at'])])) ?> · <b><?= e($pv['label']) ?></b></span>
    <span class="d-flex gap-2">
        <?php if (can('page_builder.edit')): ?>
            <form method="post" action="<?= e(url('admin/page-builder/revisions/' . (int) $pv['id'] . '/restore')) ?>" data-confirm="<?= e(__('rev_restore_confirm', ['when' => dt($pv['at'])])) ?>">
                <?= csrf_field() ?><button class="btn btn-light btn-sm"><i class="bi bi-arrow-counterclockwise"></i> <?= e(__('rev_restore')) ?></button>
            </form>
        <?php endif; ?>
        <a class="btn btn-outline-light btn-sm" href="<?= e($exit) ?>"><i class="bi bi-x-lg"></i> <?= e(__('rev_exit_preview')) ?></a>
    </span>
</div>
