<?php
/**
 * Banner slider (home + store). Height follows the first picture (computer / phone image).
 * Vars: $banners (rows), $defaultSlides (shown when there are no banners)
 */
$defaultSlides = $defaultSlides ?? [];
// Slider height follows the picture: the first slide's computer image (tablet / computer) and phone image (phones)
$heroStyle = '';
if ($banners) {
    $ratio = static function (?string $rel): ?string {
        if (!$rel || !str_starts_with($rel, 'uploads/') || str_contains($rel, '..')) {
            return null;
        }
        $info = @getimagesize(ROOT_PATH . '/public/' . $rel);
        return $info && $info[0] > 0 && $info[1] > 0 ? (int) $info[0] . ' / ' . (int) $info[1] : null;
    };
    $desk = $ratio($banners[0]['image'] ?? null);
    $mob = $ratio($banners[0]['image_mobile'] ?? null) ?? $desk;
    if ($desk) {
        $heroStyle = '--hero-ar-d: ' . $desk . '; --hero-ar-m: ' . $mob;
    }
}
?>
<section class="sb-hero<?= $heroStyle !== '' ? ' sb-hero-auto' : '' ?>" data-slider aria-roledescription="carousel" aria-label="<?= e(__('offers')) ?>"<?= $heroStyle !== '' ? ' style="' . e($heroStyle) . '"' : '' ?>>
    <?php if ($banners): foreach ($banners as $i => $b): ?>
        <div class="sb-slide sb-slide-img<?= $i === 0 ? ' show' : '' ?>" aria-roledescription="slide">
            <?php if ($b['link_url']): ?><a href="<?= e(Banner::href($b['link_url'])) ?>" class="stretched-link" aria-label="<?= e(Banner::title($b) ?: __('view_details')) ?>"></a><?php endif; ?>
            <picture>
                <?php if ($b['image_mobile']): ?><source media="(max-width: 767.98px)" srcset="<?= e(url($b['image_mobile'])) ?>"><?php endif; ?>
                <img src="<?= e(url($b['image'])) ?>" alt="<?= e(Banner::title($b)) ?>" <?= $i === 0 ? 'fetchpriority="high"' : 'loading="lazy"' ?>>
            </picture>
            <?php if (Banner::title($b) !== '' || Banner::subtitle($b) !== ''): ?>
                <div class="sb-slide-text">
                    <?php if (Banner::title($b) !== ''): ?><h2><?= e(Banner::title($b)) ?></h2><?php endif; ?>
                    <?php if (Banner::subtitle($b) !== ''): ?><p><?= e(Banner::subtitle($b)) ?></p><?php endif; ?>
                    <?php if ($b['button_text'] && $b['link_url']): ?><span class="sb-slide-btn"><?= e($b['button_text']) ?> <i class="bi bi-arrow-right"></i></span><?php endif; ?>
                </div>
            <?php endif; ?>
        </div>
    <?php endforeach; else: foreach ($defaultSlides as $i => $s): ?>
        <div class="sb-slide<?= $i === 0 ? ' show' : '' ?>" style="background: <?= e($s['bg']) ?>" aria-roledescription="slide">
            <div class="sb-slide-text">
                <h2><?= e($s['title']) ?></h2>
                <p><?= e($s['sub']) ?></p>
                <a href="<?= e($s['link']) ?>" class="sb-slide-btn"><?= e($s['btn']) ?> <i class="bi bi-arrow-right"></i></a>
            </div>
        </div>
    <?php endforeach; endif; ?>
</section>
