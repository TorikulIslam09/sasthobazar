<?php /** 3D banner slider: picture or video slides with cube / coverflow / flip / fade / slide effects.
 * Vars: $set, $t, $d (slides: image, image_mobile, video, kind, title, text, button, href) */
$effect = in_array($set['effect'] ?? '', ['cube', 'coverflow', 'flip', 'fade', 'slide'], true) ? $set['effect'] : 'cube';
$mode = $effect === 'coverflow' ? 'cover' : $effect;
$every = !empty($set['autoplay']) ? max(2, min(15, (int) ($set['interval'] ?? 5))) * 1000 : 0;
$align = in_array($set['align'] ?? '', ['left', 'center', 'right'], true) ? $set['align'] : 'left';
$height = in_array($set['height'] ?? '', ['sm', 'md', 'lg', 'xl'], true) ? $set['height'] : 'md';
$shade = in_array($set['shade'] ?? '', ['dark', 'light', 'none'], true) ? $set['shade'] : 'dark';
$color = ($set['text_color'] ?? 'light') === 'dark' ? 'dark' : 'light';
$start = $mode === 'cover' ? intdiv(count($d) - 1, 2) : 0;
$cls = 'pbc pbb3 pbb3-' . $effect . ' pbb3-h-' . $height . ' pbts-a-' . $align . ' pbts-o-' . $shade . ' pbts-c-' . $color . ($mode === 'fade' ? ' pbc-fade' : '') . ($mode === 'cover' ? ' pbc-cover' : '');
?>
<div class="<?= e($cls) ?>" data-pbc="<?= e($mode) ?>" data-interval="<?= $every ?>" data-start="<?= $start ?>" data-per="1" data-per-m="1"
     data-arrows="<?= !empty($set['arrows']) ? 1 : 0 ?>" data-dots="<?= !empty($set['dots']) ? 1 : 0 ?>" aria-roledescription="carousel" aria-label="<?= e(__('pb_type_banner_3d')) ?>">
    <div class="pbc-viewport"><div class="pbc-track">
        <?php foreach ($d as $i => $s): $first = $i === $start; ?>
            <div class="pbc-item pbb3-slide pbts-slide has-img<?= $first ? ' is-active' : '' ?>" aria-roledescription="slide" aria-label="<?= e(($i + 1) . ' / ' . count($d)) ?>">
                <?php if ($s['image'] !== ''): ?>
                    <picture>
                        <?php if ($s['image_mobile'] !== ''): ?><source media="(max-width: 767.98px)" srcset="<?= e($s['image_mobile']) ?>"><?php endif; ?>
                        <img class="pbts-bg" src="<?= e($s['image']) ?>" alt="" <?= $first ? 'fetchpriority="high"' : 'loading="lazy"' ?> decoding="async">
                    </picture>
                <?php endif; ?>
                <?php if ($s['kind'] === 'file'): ?>
                    <video class="pbb3-video" data-pbv muted loop playsinline preload="<?= $first ? 'auto' : 'none' ?>"<?= $s['image'] !== '' ? ' poster="' . e($s['image']) . '"' : '' ?>><source src="<?= e($s['video']) ?>"></video>
                <?php elseif ($s['kind'] !== ''): ?>
                    <iframe class="pbb3-video" data-pbv data-src="<?= e($s['video']) ?>" title="<?= e($s['title'] ?: __('pb_type_banner_3d')) ?>" allow="autoplay; encrypted-media; picture-in-picture" tabindex="-1" loading="lazy"></iframe>
                <?php endif; ?>
                <?php if ($shade !== 'none' && ($s['title'] !== '' || $s['text'] !== '' || $s['button'] !== '')): ?><span class="pbts-shade" aria-hidden="true"></span><?php endif; ?>
                <?php if ($s['title'] !== '' || $s['text'] !== '' || ($s['button'] !== '' && $s['href'])): ?>
                    <div class="pbts-content">
                        <?php if ($s['title'] !== ''): ?><h2 class="pbts-title"><?= e($s['title']) ?></h2><?php endif; ?>
                        <?php if ($s['text'] !== ''): ?><p class="pbts-text"><?= nl2br(e($s['text'])) ?></p><?php endif; ?>
                        <?php if ($s['button'] !== '' && $s['href']): ?><a class="pbts-btn" href="<?= e($s['href']) ?>"><?= e($s['button']) ?> <i class="bi bi-arrow-right"></i></a><?php endif; ?>
                    </div>
                <?php endif; ?>
                <?php if ($s['href'] && $s['button'] === ''): ?><a href="<?= e($s['href']) ?>" class="stretched-link pbb3-link" aria-label="<?= e($s['title'] ?: __('view_details')) ?>"></a><?php endif; ?>
            </div>
        <?php endforeach; ?>
    </div></div>
</div>
