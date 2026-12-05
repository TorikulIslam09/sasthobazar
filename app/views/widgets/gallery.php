<?php /** Image grid / carousel. Vars: $set, $t, $d (items) */
$carousel = ($set['layout'] ?? 'grid') === 'carousel';
$ratio = ($set['ratio'] ?? '1x1') !== 'auto' ? str_replace('x', ' / ', (string) ($set['ratio'] ?? '1x1')) : '';
?>
<?= PageLayout::head($t('title'), null) ?>
<div class="<?= $carousel ? 'pbw-track' : 'pbw-grid' ?> pbw-gal<?= !empty($set['rounded']) ? ' is-rounded' : '' ?>" style="<?= e(PageLayout::colsVars($set, '4', '3', '2')) ?>">
    <?php foreach ($d as $it): $href = !empty($it['link']) ? Menu::href((string) $it['link']) : null; $cap = $t('caption', $it); ?>
        <figure class="pbw-gal-item mb-0">
            <?php if ($href): ?><a href="<?= e($href) ?>" class="d-block"><?php endif; ?>
            <img src="<?= e(PageLayout::img((string) $it['image'])) ?>" alt="<?= e($cap) ?>" loading="lazy" decoding="async"<?= $ratio !== '' ? ' style="aspect-ratio:' . e($ratio) . '"' : '' ?>>
            <?php if ($cap !== ''): ?><figcaption><?= e($cap) ?></figcaption><?php endif; ?>
            <?php if ($href): ?></a><?php endif; ?>
        </figure>
    <?php endforeach; ?>
</div>
