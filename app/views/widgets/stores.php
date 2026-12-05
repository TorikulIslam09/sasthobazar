<?php /** Stores (sellers) widget. Vars: $set, $t, $d (vendor rows with n = product count) */
$carousel = ($set['layout'] ?? 'grid') === 'carousel';
?>
<?= PageLayout::head($t('title'), null) ?>
<div class="<?= $carousel ? 'pbw-track' : 'pbw-grid' ?> pbw-stores" style="<?= e(PageLayout::colsVars($set, '4', '3', '2')) ?>">
    <?php foreach ($d as $v): ?>
        <a href="<?= e(url('seller/' . rawurlencode($v['slug']))) ?>" class="pbw-store">
            <span class="pbw-store-logo"><?php if (!empty($v['logo'])): ?><img src="<?= e(url($v['logo'])) ?>" alt="" loading="lazy"><?php else: ?><i class="bi bi-shop"></i><?php endif; ?></span>
            <b><?= e(tr($v['shop_name_bn'] ?? null, $v['shop_name'])) ?></b>
            <small class="text-muted"><?= e(__('pbe_n_products', ['n' => num((int) $v['n'])])) ?></small>
        </a>
    <?php endforeach; ?>
</div>
