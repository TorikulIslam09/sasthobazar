<?php /** Store: category tiles. Vars: page data + $blk (block row), $blkTitle (custom title or '') */ ?>
<?php if ($tiles): ?>
    <section class="sb-block" aria-labelledby="srNeedsH">
        <div class="sb-sec-head"><h2 id="srNeedsH"><?= e($blkTitle ?: __('store_all_needs')) ?></h2></div>
        <div class="sb-needs">
            <?php foreach ($tiles as $i => $c): ?>
                <a href="<?= e(url('category/' . rawurlencode($c['slug']))) ?>" class="sb-need t<?= $i % 6 ?>">
                    <?php if (!empty($c['image'])): ?>
                        <img src="<?= e(url($c['image'])) ?>" alt="" loading="lazy">
                    <?php else: ?>
                        <i class="bi <?= e($c['icon'] ?: 'bi-grid') ?> sb-need-ico" aria-hidden="true"></i>
                    <?php endif; ?>
                    <span class="sb-need-name"><?= e(Category::label($c)) ?></span>
                    <?php if ($c['n'] > 0): ?><span class="sb-need-n"><?= e(__('n_products', ['n' => num($c['n'])])) ?></span><?php endif; ?>
                </a>
            <?php endforeach; ?>
        </div>
    </section>
<?php endif; ?>
