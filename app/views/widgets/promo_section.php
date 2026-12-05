<?php /** Promotional section (no sliding): one big card + smaller ones, or an even grid. Vars: $set, $t, $d (items) */
$feature = ($set['layout'] ?? 'feature') === 'feature' && count($d) > 1;
$cols = max(2, min(4, (int) ($set['cols'] ?? 3)));
?>
<?= PageLayout::head($t('title'), null) ?>
<?php if ($feature): ?>
    <div class="pbp-feature pbp-n-<?= min(3, count($d) - 1) ?>">
        <div class="pbp-main"><?= View::partial('widgets/_promo_card', ['p' => $d[0], 't' => $t, 'big' => true]) ?></div>
        <div class="pbp-side">
            <?php foreach (array_slice($d, 1, 3) as $p): ?><?= View::partial('widgets/_promo_card', ['p' => $p, 't' => $t, 'big' => false]) ?><?php endforeach; ?>
        </div>
    </div>
<?php else: ?>
    <div class="pbp-grid" style="--pp-cols:<?= count($d) === 1 ? 1 : $cols ?>">
        <?php foreach ($d as $p): ?><?= View::partial('widgets/_promo_card', ['p' => $p, 't' => $t, 'big' => count($d) === 1]) ?><?php endforeach; ?>
    </div>
<?php endif; ?>
