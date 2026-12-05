<?php /** Store: top deals (Admin → Banners → Store: top deals). Vars: page data + $blk (block row), $blkTitle (custom title or '') */ ?>
<section class="sb-block" aria-labelledby="srDealsH">
    <div class="sb-sec-head"><h2 id="srDealsH"><?= e($blkTitle ?: __('store_top_deals')) ?></h2></div>
    <div class="sb-deals">
        <?php if ($deals): foreach ($deals as $b): ?>
            <a href="<?= e(Banner::href((string) $b['link_url']) ?: url('offers')) ?>" class="sb-deal">
                <picture>
                    <?php if ($b['image_mobile']): ?><source media="(max-width: 767.98px)" srcset="<?= e(url($b['image_mobile'])) ?>"><?php endif; ?>
                    <img src="<?= e(url($b['image'])) ?>" alt="<?= e(Banner::title($b)) ?>" loading="lazy">
                </picture>
            </a>
        <?php endforeach; else: ?>
            <a href="<?= e(url('products?sort=discount')) ?>" class="sb-deal sb-deal-txt d1"><span class="min-w-0"><b><?= e(__('best_offers')) ?></b><span><?= e(__('store_deal1_text')) ?></span></span><i class="bi bi-arrow-right-circle"></i></a>
            <a href="<?= e(url('offers')) ?>" class="sb-deal sb-deal-txt d2"><span class="min-w-0"><b><?= e(__('todays_offers')) ?></b><span><?= e(__('store_deal2_text')) ?></span></span><i class="bi bi-arrow-right-circle"></i></a>
        <?php endif; ?>
    </div>
</section>
