<?php /** Slider widget (banners or own slides). Vars: $set, $d (slides: image, image_mobile, title, text, button, href) */
$h = ['sm' => '220px', 'md' => '340px', 'lg' => '460px'][$set['height'] ?? 'auto'] ?? '';
$interval = max(2, min(15, (int) ($set['interval'] ?? 5))) * 1000;
?>
<div class="pbw-slider<?= $h ? ' is-fixed' : '' ?>" data-pb-slider data-interval="<?= !empty($set['autoplay']) ? $interval : 0 ?>"<?= $h ? ' style="--sl-h:' . $h . '"' : '' ?> aria-roledescription="carousel" aria-label="<?= e(__('offers')) ?>">
    <div class="pbw-sl-track">
        <?php foreach ($d as $i => $s): ?>
            <div class="pbw-slide<?= $i === 0 ? ' show' : '' ?>" aria-roledescription="slide" aria-label="<?= e(($i + 1) . ' / ' . count($d)) ?>">
                <?php if ($s['href']): ?><a href="<?= e($s['href']) ?>" class="stretched-link" aria-label="<?= e($s['title'] ?: __('view_details')) ?>"></a><?php endif; ?>
                <picture>
                    <?php if (!empty($s['image_mobile'])): ?><source media="(max-width: 767.98px)" srcset="<?= e(PageLayout::img((string) $s['image_mobile'])) ?>"><?php endif; ?>
                    <img src="<?= e(PageLayout::img((string) $s['image'])) ?>" alt="<?= e($s['title']) ?>" <?= $i === 0 ? 'fetchpriority="high"' : 'loading="lazy"' ?>>
                </picture>
                <?php if ($s['title'] !== '' || $s['text'] !== '' || $s['button'] !== ''): ?>
                    <div class="sb-slide-text">
                        <?php if ($s['title'] !== ''): ?><h2><?= e($s['title']) ?></h2><?php endif; ?>
                        <?php if ($s['text'] !== ''): ?><p><?= e($s['text']) ?></p><?php endif; ?>
                        <?php if ($s['button'] !== '' && $s['href']): ?><span class="sb-slide-btn"><?= e($s['button']) ?> <i class="bi bi-arrow-right"></i></span><?php endif; ?>
                    </div>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
    </div>
</div>
