<?php /** Store: trust strip. Vars: page data + $blk (block row), $blkTitle (custom title or '') */ ?>
<section class="sb-block sb-trust">
    <div class="sb-trust-stats">
        <?php foreach ([
            ['products', 'bi-capsule', 'store_stat_products', url('products')],
            ['brands', 'bi-award', 'store_stat_brands', url('brands')],
            ['categories', 'bi-grid', 'store_stat_categories', url('products')],
            ['customers', 'bi-people', 'store_stat_customers', null],
        ] as [$k, $icon, $label, $href]):
            if ($k === 'customers' && $stats['customers'] < 100) {
                continue; // a small number does not build trust; show it once it is meaningful
            } ?>
            <<?= $href ? 'a href="' . e($href) . '"' : 'div' ?> class="sb-stat">
                <i class="bi <?= $icon ?>"></i>
                <b><?= e(num($stats[$k])) ?><?= $k === 'customers' ? '+' : '' ?></b>
                <span><?= e(__($label)) ?></span>
            </<?= $href ? 'a' : 'div' ?>>
        <?php endforeach; ?>
    </div>
    <div class="sb-trust-vals">
        <a href="<?= e(url('page/genuine-products')) ?>"><i class="bi bi-shield-check"></i> <?= e(__('why1_text')) ?></a>
        <a href="<?= e(url('page/prescription-verification')) ?>"><i class="bi bi-person-badge"></i> <?= e(__('why2_text')) ?></a>
        <a href="<?= e(url('page/delivery-information')) ?>"><i class="bi bi-truck"></i> <?= e($freeOver > 0 ? __('free_delivery_over', ['amount' => money($freeOver)]) : __('why3_text_plain')) ?></a>
    </div>
</section>
