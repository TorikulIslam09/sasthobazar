<?php /** Store: category chips. Vars: page data + $blk (block row), $blkTitle (custom title or '') */ ?>
<?php if ($tops): ?>
    <nav class="sb-store-chips" aria-label="<?= e(__('categories')) ?>">
        <span class="sb-store-chips-lbl"><?= e(__('store_pick_category')) ?></span>
        <div class="sb-store-chips-list">
            <?php foreach ($tops as $c): ?>
                <a href="<?= e(url('category/' . rawurlencode($c['slug']))) ?>"><i class="bi <?= e($c['icon'] ?: 'bi-grid') ?>"></i> <?= e(Category::label($c)) ?></a>
            <?php endforeach; ?>
        </div>
    </nav>
<?php endif; ?>
