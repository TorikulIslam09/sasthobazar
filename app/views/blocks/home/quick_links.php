<?php /** Home: quick links. Vars: page data + $blk (block row), $blkTitle (custom title or '') */ ?>
<div class="sb-chips">
    <a href="<?= e(url('offers')) ?>"><i class="bi bi-gift"></i> <?= e(__('todays_offers')) ?></a>
    <a href="<?= e(url('products?sort=discount')) ?>"><i class="bi bi-fire"></i> <?= e(__('best_offers')) ?></a>
    <a href="<?= e(url('products?sort=popular')) ?>"><i class="bi bi-star"></i> <?= e(__('popular')) ?></a>
    <a href="<?= e(url('products?sort=newest')) ?>"><i class="bi bi-stars"></i> <?= e(__('new_arrivals')) ?></a>
    <a href="<?= e(url('products?in_stock=1')) ?>"><i class="bi bi-check2-circle"></i> <?= e(__('in_stock_only')) ?></a>
</div>
