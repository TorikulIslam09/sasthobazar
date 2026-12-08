<?php
/** One article shown big (picture beside the text). Vars: $set, $t, $d (post row) */
$p = $d;
$on = static fn(string $k): bool => (bool) (int) ($set[$k] ?? 1);
$title = tr($p['title_bn'], $p['title_en']);
$ex = $on('show_excerpt') ? (tr($p['excerpt_bn'], (string) $p['excerpt_en']) ?: Html::excerpt(tr($p['content_bn'], (string) $p['content_en']), 260)) : '';
$meta = trim(($on('show_category') ? __('blogcat_' . $p['category']) : '') . ($on('show_category') && $on('show_date') ? ' · ' : '') . ($on('show_date') ? dt($p['published_at'], 'd M Y') : ''));
$link = url('blog/' . rawurlencode($p['slug']));
$btn = $t('button_text');
?>
<?= PageLayout::head($t('title'), null) ?>
<article class="pbw-post-one<?= ($set['image_side'] ?? 'left') === 'right' ? ' is-right' : '' ?>">
    <a class="pbw-post-one-img" href="<?= e($link) ?>" tabindex="-1" aria-hidden="true"><?php if ($p['image']): ?><img src="<?= e(url($p['image'])) ?>" alt="" loading="lazy" decoding="async"><?php else: ?><i class="bi bi-journal-medical"></i><?php endif; ?></a>
    <div class="pbw-post-one-body">
        <?php if ($meta !== ''): ?><small class="pbw-post-meta"><?= e($meta) ?></small><?php endif; ?>
        <h3><a href="<?= e($link) ?>"><?= e($title) ?></a></h3>
        <?php if ($ex !== ''): ?><p><?= e($ex) ?></p><?php endif; ?>
        <?php if ($btn !== ''): ?><a class="btn btn-brand" href="<?= e($link) ?>"><?= e($btn) ?> <i class="bi bi-arrow-right"></i></a><?php endif; ?>
    </div>
</article>
