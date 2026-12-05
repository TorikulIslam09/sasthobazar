<?php
/** Vars: $set, $d[items, wished, more] */
$more = $d['more'] ?? null;
$grid = ($set['layout'] ?? 'scroll') === 'grid';
$cols = in_array((string) ($set['columns'] ?? '5'), ['2', '3', '4', '5', '6'], true) ? (string) $set['columns'] : '5';
?>
<div class="<?= $grid ? 'sb-grid sb-cols-' . $cols : 'sb-row' ?>">
    <?php foreach ($d['items'] as $p): ?><?= View::partial('shop/_card', ['p' => $p, 'wished' => isset($d['wished'][(int) $p['id']]), 'progress' => null]) ?><?php endforeach; ?>
</div>
<?php if ($more): ?><div class="text-center mt-3"><a class="btn btn-outline-primary btn-sm" href="<?= e($more) ?>"><?= e(__('view_all')) ?> <i class="bi bi-arrow-right"></i></a></div><?php endif; ?>
