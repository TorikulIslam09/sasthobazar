<?php /** Image widget. Vars: $set, $t */
$href = !empty($set['link']) ? Menu::href((string) $set['link']) : null;
$ratio = ($set['ratio'] ?? 'auto') !== 'auto' ? str_replace('x', ' / ', (string) $set['ratio']) : '';
$fit = ($set['fit'] ?? 'cover') === 'contain' ? 'contain' : 'cover';
$size = in_array($set['size'] ?? '100', ['100', '75', '50', '25'], true) ? $set['size'] : '100';
$alt = $t('alt') !== '' ? $t('alt') : $t('caption');
?>
<figure class="pbw-figure mb-0<?= !empty($set['rounded']) ? ' is-rounded' : '' ?>" style="max-width:<?= $size ?>%<?= ($set['s_align'] ?? '') === 'center' ? ';margin-inline:auto' : (($set['s_align'] ?? '') === 'right' ? ';margin-left:auto' : '') ?>">
    <?php if ($href): ?><a href="<?= e($href) ?>" class="d-block"><?php endif; ?>
    <picture>
        <?php if (!empty($set['image_mobile'])): ?><source media="(max-width: 767.98px)" srcset="<?= e(PageLayout::img((string) $set['image_mobile'])) ?>"><?php endif; ?>
        <img src="<?= e(PageLayout::img((string) $set['image'])) ?>" alt="<?= e($alt) ?>" loading="lazy" decoding="async"
             class="pbw-img"<?= $ratio !== '' ? ' style="aspect-ratio:' . e($ratio) . ';object-fit:' . $fit . '"' : '' ?>>
    </picture>
    <?php if ($href): ?></a><?php endif; ?>
    <?php if ($t('caption') !== ''): ?><figcaption class="small text-muted mt-1"><?= e($t('caption')) ?></figcaption><?php endif; ?>
</figure>
