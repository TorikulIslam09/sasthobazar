<?php
// featured / offers / newest product rows share this template
[$heading, $more] = match ($blk['settings_block']) {
    'featured' => [__('featured_products'), url('products?sort=popular')],
    'offers'   => [__('best_offers'), url('products?sort=discount')],
    default    => [__('new_arrivals'), url('products?sort=newest')],
};
$items = $sections[$blk['settings_block']] ?? [];
if (!$items) {
    return;
} ?>
<section class="sb-block">
    <div class="sb-sec-head">
        <h2><?= e($blkTitle ?: $heading) ?></h2>
        <a href="<?= e($more) ?>"><?= e(__('view_all')) ?> <i class="bi bi-arrow-right"></i></a>
    </div>
    <div class="sb-row"><?= $row($items, $wished) ?></div>
</section>
