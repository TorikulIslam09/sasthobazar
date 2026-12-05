<?php /** Home: shop by category. Vars: page data + $blk (block row), $blkTitle (custom title or '') */ ?>
<?php if ($categories): ?>
    <section class="sb-block">
        <div class="sb-sec-head">
            <h2><?= e($blkTitle ?: __('shop_by_category')) ?></h2>
            <a href="<?= e(url('products')) ?>"><?= e(__('view_all')) ?> <i class="bi bi-arrow-right"></i></a>
        </div>
        <div class="sb-cat-grid">
            <?php foreach ($categories as $c): ?>
                <a href="<?= e(url('category/' . rawurlencode($c['slug']))) ?>" class="sb-cat">
                    <span class="sb-cat-icon">
                        <?php if ($c['image']): ?><img src="<?= e(url($c['image'])) ?>" alt="" loading="lazy"><?php else: ?><i class="bi <?= e($c['icon'] ?: 'bi-grid') ?>"></i><?php endif; ?>
                    </span>
                    <span><?= e(Category::label($c)) ?></span>
                </a>
            <?php endforeach; ?>
        </div>
    </section>
<?php endif; ?>
