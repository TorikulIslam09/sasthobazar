<?php /** 3D card slider (coverflow). Vars: $set, $t, $d (cards: image, title, text, badge, href, price, mrp) */
$every = !empty($set['autoplay']) ? max(2, min(15, (int) ($set['interval'] ?? 5))) * 1000 : 0;
$ratio = str_replace('x', ' / ', in_array($set['ratio'] ?? '', ['3x4', '1x1', '4x3', '2x3'], true) ? $set['ratio'] : '3x4');
$start = intdiv(count($d) - 1, 2); // start in the middle so cards show on both sides
?>
<?= PageLayout::head($t('title'), null) ?>
<div class="pbc pbc-cover" data-pbc="cover" data-interval="<?= $every ?>" data-start="<?= $start ?>" data-arrows="1" data-dots="1" style="--card-ratio:<?= e($ratio) ?>"
     aria-roledescription="carousel" aria-label="<?= e($t('title') ?: __('pb_type_card_slider_3d')) ?>">
    <div class="pbc-viewport"><div class="pbc-track">
        <?php foreach ($d as $i => $c): ?>
            <div class="pbc-item pb3d-card<?= $i === $start ? ' is-active' : '' ?>" aria-roledescription="slide" aria-label="<?= e(($i + 1) . ' / ' . count($d)) ?>">
                <div class="pb3d-img">
                    <img src="<?= e($c['image']) ?>" alt="<?= e($c['title']) ?>" loading="lazy" decoding="async">
                    <?php if ($c['badge'] !== ''): ?><span class="pb3d-badge"><?= e($c['badge']) ?></span><?php endif; ?>
                </div>
                <?php if ($c['title'] !== '' || $c['text'] !== '' || $c['price']): ?>
                    <div class="pb3d-body">
                        <?php if ($c['title'] !== ''): ?><div class="pb3d-title"><?= e($c['title']) ?></div><?php endif; ?>
                        <?php if ($c['text'] !== ''): ?><div class="pb3d-text"><?= e($c['text']) ?></div><?php endif; ?>
                        <?php if ($c['price']): ?><div class="pb3d-price"><b><?= e($c['price']) ?></b><?php if ($c['mrp']): ?> <s><?= e($c['mrp']) ?></s><?php endif; ?></div><?php endif; ?>
                    </div>
                <?php endif; ?>
                <?php if ($c['href']): ?><a href="<?= e($c['href']) ?>" class="pb3d-link" aria-label="<?= e($c['title'] ?: __('view_details')) ?>"></a><?php endif; ?>
            </div>
        <?php endforeach; ?>
    </div></div>
</div>
