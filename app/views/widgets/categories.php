<?php /** Categories widget. Vars: $set, $t, $d[items, counts] */
$style = in_array($set['style'] ?? 'circle', ['circle', 'tile', 'chip'], true) ? $set['style'] : 'circle';
$carousel = ($set['layout'] ?? 'grid') === 'carousel';
$more = !empty($set['view_all']) ? Menu::href((string) $set['view_all']) : null;
?>
<?= PageLayout::head($t('title'), $more) ?>
<?php if ($style === 'chip'): ?>
    <div class="sb-chips pbw-chips">
        <?php foreach ($d['items'] as $c): ?><a href="<?= e(url('category/' . rawurlencode($c['slug']))) ?>"><i class="bi <?= e($c['icon'] ?: 'bi-grid') ?>"></i> <?= e(Category::label($c)) ?></a><?php endforeach; ?>
    </div>
<?php else: ?>
    <div class="<?= $carousel ? 'pbw-track' : 'pbw-grid' ?> pbw-cats is-<?= $style ?>" style="<?= e(PageLayout::colsVars($set, '6', '4', '3')) ?>">
        <?php foreach ($d['items'] as $c): ?>
            <a href="<?= e(url('category/' . rawurlencode($c['slug']))) ?>" class="pbw-cat">
                <span class="pbw-cat-img">
                    <?php if ($c['image']): ?><img src="<?= e(url($c['image'])) ?>" alt="" loading="lazy"><?php else: ?><i class="bi <?= e($c['icon'] ?: 'bi-grid') ?>"></i><?php endif; ?>
                </span>
                <span class="pbw-cat-name"><?= e(Category::label($c)) ?></span>
            </a>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
