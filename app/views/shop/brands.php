<?php /** All brands page. Vars: $brands */ ?>
<nav class="sb-crumbs" aria-label="breadcrumb">
    <a href="<?= e(url('/')) ?>"><?= e(__('home')) ?></a> › <span><?= e(__('all_brands')) ?></span>
</nav>
<section class="sb-block">
    <div class="sb-sec-head flex-wrap gap-2">
        <h1 class="h4 mb-0"><?= e(__('all_brands')) ?> <small class="text-muted fs-6">(<?= e(num(count($brands))) ?>)</small></h1>
        <?php if (count($brands) > 12): ?>
            <input type="search" class="form-control form-control-sm sb-brand-search" placeholder="<?= e(__('brand_search')) ?>" aria-label="<?= e(__('brand_search')) ?>" data-brand-filter>
        <?php endif; ?>
    </div>
    <?php if ($brands): ?>
        <?= View::partial('shop/_brand_grid', ['brands' => $brands]) ?>
        <p class="text-muted mt-3" data-brand-empty hidden><?= e(__('no_results')) ?></p>
    <?php else: ?>
        <p class="text-muted"><?= e(__('no_results')) ?></p>
    <?php endif; ?>
</section>
