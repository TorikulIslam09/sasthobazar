<?php /** Icon box widget. Vars: $set, $t */
$href = !empty($set['link']) ? Menu::href((string) $set['link']) : null;
$top = ($set['layout'] ?? 'left') === 'top';
$ic = [];
if (!empty($set['icon_color'])) { $ic[] = 'color:' . $set['icon_color']; }
if (!empty($set['icon_bg'])) { $ic[] = 'background:' . $set['icon_bg']; }
$tag = $href ? 'a' : 'div';
?>
<<?= $tag ?> class="pbw-ib<?= $top ? ' is-top' : '' ?>"<?= $href ? ' href="' . e($href) . '"' : '' ?>>
    <?php if (!empty($set['icon'])): ?><span class="pbw-ib-icon"<?= $ic ? ' style="' . e(implode(';', $ic)) . '"' : '' ?>><i class="bi <?= e($set['icon']) ?>"></i></span><?php endif; ?>
    <span class="pbw-ib-body">
        <?php if ($t('title') !== ''): ?><b class="pbw-ib-title"><?= e($t('title')) ?></b><?php endif; ?>
        <?php if ($t('text') !== ''): ?><span class="pbw-ib-text"><?= nl2br(e($t('text'))) ?></span><?php endif; ?>
    </span>
</<?= $tag ?>>
