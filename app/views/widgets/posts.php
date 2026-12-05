<?php /** Blog / health tips widget. Vars: $set, $t, $d (post rows) */
$carousel = ($set['layout'] ?? 'grid') === 'carousel';
$more = !empty($set['view_all']) ? Menu::href((string) $set['view_all']) : null;
?>
<?= PageLayout::head($t('title'), $more) ?>
<div class="<?= $carousel ? 'pbw-track' : 'pbw-grid' ?> pbw-posts" style="<?= e(PageLayout::colsVars($set, '4', '2', '1')) ?>">
    <?php foreach ($d as $p): $title = tr($p['title_bn'], $p['title_en']); $ex = tr($p['excerpt_bn'], (string) $p['excerpt_en']) ?: Html::excerpt(tr($p['content_bn'], (string) $p['content_en']), 110); ?>
        <a href="<?= e(url('blog/' . rawurlencode($p['slug']))) ?>" class="pbw-post">
            <span class="pbw-post-img"><?php if ($p['image']): ?><img src="<?= e(url($p['image'])) ?>" alt="" loading="lazy"><?php else: ?><i class="bi bi-journal-medical"></i><?php endif; ?></span>
            <small class="text-brand"><?= e(__('blogcat_' . $p['category'])) ?> · <?= e(dt($p['published_at'], 'd M Y')) ?></small>
            <b><?= e($title) ?></b>
            <?php if ($ex !== ''): ?><span class="text-muted small"><?= e($ex) ?></span><?php endif; ?>
        </a>
    <?php endforeach; ?>
</div>
