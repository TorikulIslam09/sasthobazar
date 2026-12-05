<?php /** Brands widget. Vars: $set, $t, $d (brand rows) */
$carousel = ($set['layout'] ?? 'carousel') === 'carousel';
$more = !empty($set['view_all']) ? Menu::href((string) $set['view_all']) : null;
?>
<?= PageLayout::head($t('title'), $more) ?>
<div class="<?= $carousel ? 'pbw-track' : 'pbw-grid' ?> pbw-brands" style="<?= e(PageLayout::colsVars($set, '6', '4', '3')) ?>">
    <?php foreach ($d as $b): ?>
        <a href="<?= e(url('brand/' . rawurlencode($b['slug']))) ?>" class="pbw-brand">
            <?php if (!empty($b['logo'])): ?><img src="<?= e(url($b['logo'])) ?>" alt="<?= e($b['name']) ?>" loading="lazy"><?php else: ?><b><?= e(tr($b['name_bn'] ?? null, $b['name'])) ?></b><?php endif; ?>
        </a>
    <?php endforeach; ?>
</div>
