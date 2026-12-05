<?php /** Text slider: big heading, text and button on a colour or picture. Vars: $set, $t, $d (slides) */
$fade = ($set['effect'] ?? 'fade') === 'fade';
$every = !empty($set['autoplay']) ? max(2, min(15, (int) ($set['interval'] ?? 5))) * 1000 : 0;
$align = in_array($set['align'] ?? '', ['left', 'center', 'right'], true) ? $set['align'] : 'left';
$cls = 'pbc pbc-text' . ($fade ? ' pbc-fade' : '') . ' pbts-h-' . ($set['height'] ?? 'md') . ' pbts-a-' . $align
     . ' pbts-o-' . ($set['shade'] ?? 'dark') . ' pbts-c-' . ($set['text_color'] ?? 'light');
?>
<div class="<?= e($cls) ?>" data-pbc="<?= $fade ? 'fade' : 'slide' ?>" data-interval="<?= $every ?>" data-per="1" data-per-m="1"
     data-arrows="<?= !empty($set['arrows']) ? 1 : 0 ?>" data-dots="<?= !empty($set['dots']) ? 1 : 0 ?>" aria-roledescription="carousel" aria-label="<?= e(__('pb_type_text_slider')) ?>">
    <div class="pbc-viewport"><div class="pbc-track">
        <?php foreach ($d as $i => $s):
            $href = !empty($s['link']) ? Menu::href((string) $s['link']) : null;
            $title = $t('title', $s); $eyebrow = $t('eyebrow', $s); $text = $t('text', $s); $btn = $t('button', $s);
            $bg = !empty($s['bg']) ? $s['bg'] : '#0e7673'; ?>
            <div class="pbc-item pbts-slide<?= $i === 0 ? ' is-active' : '' ?><?= !empty($s['image']) ? ' has-img' : '' ?>" style="--ts-bg:<?= e($bg) ?>" aria-roledescription="slide" aria-label="<?= e(($i + 1) . ' / ' . count($d)) ?>">
                <?php if (!empty($s['image'])): ?><img class="pbts-bg" src="<?= e(PageLayout::img((string) $s['image'])) ?>" alt="" <?= $i === 0 ? 'fetchpriority="high"' : 'loading="lazy"' ?> decoding="async"><span class="pbts-shade" aria-hidden="true"></span><?php endif; ?>
                <div class="pbts-content">
                    <?php if ($eyebrow !== ''): ?><span class="pbts-eyebrow"><?= e($eyebrow) ?></span><?php endif; ?>
                    <?php if ($title !== ''): ?><h2 class="pbts-title"><?= e($title) ?></h2><?php endif; ?>
                    <?php if ($text !== ''): ?><p class="pbts-text"><?= nl2br(e($text)) ?></p><?php endif; ?>
                    <?php if ($btn !== '' && $href): ?><a class="pbts-btn" href="<?= e($href) ?>"><?= e($btn) ?> <i class="bi bi-arrow-right"></i></a><?php endif; ?>
                </div>
                <?php if ($href && $btn === ''): ?><a href="<?= e($href) ?>" class="stretched-link" aria-label="<?= e($title ?: __('view_details')) ?>"></a><?php endif; ?>
            </div>
        <?php endforeach; ?>
    </div></div>
</div>
