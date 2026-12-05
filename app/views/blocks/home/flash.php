<?php /** Home: running flash sale. Vars: page data + $blk (block row), $blkTitle (custom title or '') */ ?>
<?php if ($flash && $sections['flash']): ?>
    <section class="sb-block sb-flash">
        <div class="sb-sec-head">
            <h2><i class="bi bi-lightning-charge-fill"></i> <?= e($blkTitle ?: tr($flash['title_bn'], $flash['title_en'])) ?></h2>
            <a href="<?= e(url('offers')) ?>" class="ms-auto me-2 small"><?= e(__('view_all')) ?> <i class="bi bi-arrow-right"></i></a>
            <div class="sb-countdown" data-countdown="<?= e(date('c', strtotime($flash['ends_at']))) ?>" aria-label="<?= e(__('flash_ends_in')) ?>">
                <span class="lbl"><?= e(__('flash_ends_in')) ?></span>
                <span data-cd-days hidden><b data-cd="d">0</b><?= e(__('days_short')) ?> </span><b data-cd="h">00</b>:<b data-cd="m">00</b>:<b data-cd="s">00</b>
            </div>
        </div>
        <div class="sb-row"><?= $row($sections['flash'], $wished, $flashProgress) ?></div>
    </section>
<?php endif; ?>
