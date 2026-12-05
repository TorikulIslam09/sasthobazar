<?php /** Store: product sections 2… (Admin → Store sections). Vars: page data + $blk (block row), $blkTitle (custom title or '') */ ?>
<?php foreach (array_slice($rows, 1) as $r): ?><?= $sectionHtml($r) ?><?php endforeach; ?>

<!-- remaining sections load when they scroll into view (empty ones remove themselves) -->
<?php foreach ($lazy as $sec): ?>
    <section class="sb-block sb-srow sb-lazy" data-lazy-section="<?= e(url('api/shop/sections?format=html&slug=' . rawurlencode($sec['slug']))) ?>" aria-busy="true" aria-label="<?= e(StoreSection::title($sec)) ?>">
        <div class="sb-sec-head"><h2><?= e(StoreSection::title($sec)) ?></h2>
            <a href="<?= e(StoreSection::url($sec)) ?>" class="ms-auto sb-see-all"><?= e(__('see_all')) ?> <i class="bi bi-arrow-right"></i></a></div>
        <div class="sb-skel-row" aria-hidden="true"><?php for ($i = 0; $i < 5; $i++): ?><span class="sb-skel"><i></i><b></b><b></b><b></b></span><?php endfor; ?></div>
        <noscript><a href="<?= e(StoreSection::url($sec)) ?>"><?= e(__('see_all')) ?></a></noscript>
    </section>
<?php endforeach; ?>
