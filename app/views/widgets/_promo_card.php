<?php /** One promotional card (promo slider + promo section). Vars: $p (item), $t, $big (bool) */
$href = !empty($p['link']) ? Menu::href((string) $p['link']) : null;
$title = $t('title', $p); $tag = $t('tag', $p); $text = $t('text', $p); $btn = $t('button', $p);
$code = trim((string) ($p['code'] ?? ''));
?>
<div class="pbp-card<?= !empty($big) ? ' is-big' : '' ?><?= !empty($p['image']) ? ' has-img' : '' ?>" style="--pc-bg:<?= e(!empty($p['bg']) ? $p['bg'] : '#0e7673') ?>">
    <div class="pbp-body">
        <?php if ($tag !== ''): ?><span class="pbp-tag"><?= e($tag) ?></span><?php endif; ?>
        <?php if ($title !== ''): ?><h3 class="pbp-title"><?= e($title) ?></h3><?php endif; ?>
        <?php if ($text !== ''): ?><p class="pbp-text"><?= e($text) ?></p><?php endif; ?>
        <div class="pbp-actions">
            <?php if ($btn !== '' && $href): ?><a class="pbp-btn" href="<?= e($href) ?>"><?= e($btn) ?> <i class="bi bi-arrow-right"></i></a><?php endif; ?>
            <?php if ($code !== ''): ?>
                <button type="button" class="pbp-code" data-pb-copy="<?= e($code) ?>" data-copied="<?= e(__('pb_code_copied')) ?>" title="<?= e(__('pb_code_copy')) ?>">
                    <i class="bi bi-ticket-perforated"></i> <span><?= e($code) ?></span> <i class="bi bi-copy"></i>
                </button>
            <?php endif; ?>
        </div>
    </div>
    <?php if (!empty($p['image'])): ?><img class="pbp-img" src="<?= e(PageLayout::img((string) $p['image'])) ?>" alt="<?= e($title) ?>" loading="lazy" decoding="async"><?php endif; ?>
    <?php if ($href && $btn === ''): ?><a href="<?= e($href) ?>" class="stretched-link" aria-label="<?= e($title ?: __('view_details')) ?>"></a><?php endif; ?>
</div>
