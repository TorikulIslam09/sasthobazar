<?php /** Image slider (pictures only). Vars: $set, $t, $d (slides: image, image_mobile, link, alt_bn/en) */
$fade = ($set['effect'] ?? 'slide') === 'fade';
$per = $fade ? 1 : max(1, min(4, (int) ($set['per_view'] ?? 1)));
$perM = $fade ? 1 : max(1, min(2, (int) ($set['per_view_m'] ?? 1)));
$ratio = ($set['ratio'] ?? 'auto') !== 'auto' ? str_replace('x', ' / ', (string) $set['ratio']) : '';
$every = !empty($set['autoplay']) ? max(2, min(15, (int) ($set['interval'] ?? 5))) * 1000 : 0;
?>
<div class="pbc pbc-img<?= $fade ? ' pbc-fade' : '' ?><?= !empty($set['rounded']) ? ' is-rounded' : '' ?>" data-pbc="<?= $fade ? 'fade' : 'slide' ?>" data-interval="<?= $every ?>"
     data-per="<?= $per ?>" data-per-m="<?= $perM ?>" data-arrows="<?= !empty($set['arrows']) ? 1 : 0 ?>" data-dots="<?= !empty($set['dots']) ? 1 : 0 ?>"
     style="--per:<?= $per ?>;--per-m:<?= $perM ?>" aria-roledescription="carousel" aria-label="<?= e(__('pb_type_image_slider')) ?>">
    <div class="pbc-viewport"><div class="pbc-track">
        <?php foreach ($d as $i => $s): $href = !empty($s['link']) ? Menu::href((string) $s['link']) : null; $alt = $t('alt', $s); ?>
            <div class="pbc-item<?= $i === 0 ? ' is-active' : '' ?>" aria-roledescription="slide" aria-label="<?= e(($i + 1) . ' / ' . count($d)) ?>">
                <?php if ($href): ?><a href="<?= e($href) ?>" class="pbc-img-link"><?php endif; ?>
                <picture>
                    <?php if (!empty($s['image_mobile'])): ?><source media="(max-width: 767.98px)" srcset="<?= e(PageLayout::img((string) $s['image_mobile'])) ?>"><?php endif; ?>
                    <img src="<?= e(PageLayout::img((string) $s['image'])) ?>" alt="<?= e($alt) ?>" <?= $i < $per ? 'fetchpriority="high"' : 'loading="lazy"' ?> decoding="async"<?= $ratio !== '' ? ' style="aspect-ratio:' . e($ratio) . '"' : '' ?>>
                </picture>
                <?php if ($href): ?></a><?php endif; ?>
            </div>
        <?php endforeach; ?>
    </div></div>
</div>
