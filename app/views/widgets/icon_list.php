<?php /** Icon list widget. Vars: $set, $t, $d (items) */
$cols = in_array((string) ($set['columns'] ?? '1'), ['1', '2', '3', '4'], true) ? (int) $set['columns'] : 1;
?>
<?= PageLayout::head($t('title'), null) ?>
<ul class="pbw-il list-unstyled mb-0" style="--il-cols:<?= $cols ?>">
    <?php foreach ($d as $it): $text = $t('text', $it); if ($text === '') { continue; } $href = !empty($it['link']) ? Menu::href((string) $it['link']) : null; ?>
        <li><i class="bi <?= e($it['icon'] ?: 'bi-check-circle') ?>"></i> <?php if ($href): ?><a href="<?= e($href) ?>"><?= e($text) ?></a><?php else: ?><span><?= e($text) ?></span><?php endif; ?></li>
    <?php endforeach; ?>
</ul>
