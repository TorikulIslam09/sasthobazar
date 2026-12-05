<?php /** Heading widget. Vars: $set, $t */
$tag = in_array($set['tag'] ?? 'h2', ['h1', 'h2', 'h3', 'h4', 'p'], true) ? $set['tag'] : 'h2';
$size = in_array($set['size'] ?? 'md', ['sm', 'md', 'lg', 'xl'], true) ? $set['size'] : 'md';
$href = !empty($set['link']) ? Menu::href((string) $set['link']) : null;
$text = $t('text');
if ($text === '' && $t('subtitle') === '') { return; }
?>
<?php if ($text !== ''): ?><<?= $tag ?> class="pbw-h pbw-h-<?= $size ?>"><?php if ($href): ?><a href="<?= e($href) ?>"><?= e($text) ?></a><?php else: ?><?= e($text) ?><?php endif; ?></<?= $tag ?>><?php endif; ?>
<?php if ($t('subtitle') !== ''): ?><p class="pbw-sub"><?= nl2br(e($t('subtitle'))) ?></p><?php endif; ?>
