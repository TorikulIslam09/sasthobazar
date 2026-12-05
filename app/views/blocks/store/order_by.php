<?php /** Store: order by (prescription, call, WhatsApp, Messenger). Vars: page data + $blk (block row), $blkTitle (custom title or '') */ ?>
<?php if ($channels): ?>
    <!-- 1. Order by -->
    <div class="sb-orderby">
        <span class="sb-orderby-lbl"><i class="bi bi-bag-check"></i> <?= e(__('store_order_by')) ?></span>
        <div class="sb-orderby-list">
            <?php foreach ($channels as [$href, $icon, $label, $cls, $ext]): ?>
                <a href="<?= e($href) ?>" class="sb-ob sb-ob-<?= $cls ?>"<?= $ext ? ' target="_blank" rel="noopener"' : '' ?>><i class="bi <?= $icon ?>"></i> <?= e($label) ?></a>
            <?php endforeach; ?>
        </div>
    </div>
<?php endif; ?>
