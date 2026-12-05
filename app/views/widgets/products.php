<?php /** Products widget (product query builder). Vars: $set, $t, $d[items, wished, more] */
$carousel = ($set['layout'] ?? 'carousel') === 'carousel';
?>
<?= PageLayout::head($t('title'), $d['more'] ?? null) ?>
<div class="<?= $carousel ? 'pbw-track' : 'pbw-grid' ?> pbw-prods" style="<?= e(PageLayout::colsVars($set, '5', '3', '2')) ?>">
    <?php foreach ($d['items'] as $p): ?><?= View::partial('shop/_card', ['p' => $p, 'wished' => isset($d['wished'][(int) $p['id']]), 'progress' => null]) ?><?php endforeach; ?>
</div>
