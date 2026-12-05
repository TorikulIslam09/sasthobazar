<?php /** Home: popular brands. Vars: page data + $blk (block row), $blkTitle (custom title or '') */ ?>
<?php if ($brands): ?>
    <section class="sb-block">
        <div class="sb-sec-head">
            <h2><?= e($blkTitle ?: __('popular_brands')) ?></h2>
            <a href="<?= e(url('brands')) ?>" class="ms-auto small sb-view-all"><?= e(__('all_brands')) ?> <i class="bi bi-arrow-right"></i></a>
        </div>
        <?= View::partial('shop/_brand_grid', ['brands' => $brands]) ?>
    </section>
<?php endif; ?>
