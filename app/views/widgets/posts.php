<?php
/**
 * Blog posts widget. Vars: $set, $t, $d (post rows)
 * Styles: card (picture on top), list (small picture beside the text), overlay (title on the picture),
 * featured (the first article big, the rest in a list beside it).
 */
$style = in_array($set['post_style'] ?? '', ['card', 'list', 'overlay', 'featured'], true) ? $set['post_style'] : 'card';
$carousel = in_array($style, ['card', 'overlay'], true) && ($set['layout'] ?? 'grid') === 'carousel';
$more = !empty($set['view_all']) ? Menu::href((string) $set['view_all']) : null;
$on = static fn(string $k, int $def = 1): bool => (bool) (int) ($set[$k] ?? $def);
$post = static function (array $p, string $cls, int $exLen) use ($on): string {
    $title = tr($p['title_bn'], $p['title_en']);
    $ex = $on('show_excerpt') ? (tr($p['excerpt_bn'], (string) $p['excerpt_en']) ?: Html::excerpt(tr($p['content_bn'], (string) $p['content_en']), $exLen)) : '';
    $meta = trim(($on('show_category') ? __('blogcat_' . $p['category']) : '') . ($on('show_category') && $on('show_date') ? ' · ' : '') . ($on('show_date') ? dt($p['published_at'], 'd M Y') : ''));
    $h = '<a href="' . e(url('blog/' . rawurlencode($p['slug']))) . '" class="pbw-post ' . $cls . '">';
    if ($on('show_image') || str_contains($cls, 'is-overlay')) {
        $h .= '<span class="pbw-post-img">' . ($p['image'] ? '<img src="' . e(url($p['image'])) . '" alt="" loading="lazy" decoding="async">' : '<i class="bi bi-journal-medical"></i>') . '</span>';
    }
    $h .= '<span class="pbw-post-body">';
    if ($meta !== '') {
        $h .= '<small class="pbw-post-meta">' . e($meta) . '</small>';
    }
    $h .= '<b>' . e($title) . '</b>';
    if ($ex !== '') {
        $h .= '<span class="pbw-post-ex">' . e($ex) . '</span>';
    }
    if ($on('show_button', 0)) {
        $h .= '<span class="pbw-post-more">' . e(__('blog_read_more')) . ' <i class="bi bi-arrow-right"></i></span>';
    }
    return $h . '</span></a>';
};
?>
<?= PageLayout::head($t('title'), $more) ?>
<?php if ($style === 'featured'): $first = array_shift($d); ?>
    <div class="pbw-posts-feat<?= $d ? '' : ' is-single' ?>">
        <?= $post($first, 'is-card is-big', 220) ?>
        <?php if ($d): ?><div class="pbw-posts-side"><?php foreach ($d as $p): ?><?= $post($p, 'is-list', 0) ?><?php endforeach; ?></div><?php endif; ?>
    </div>
<?php elseif ($style === 'list'): ?>
    <div class="pbw-grid pbw-posts pbw-posts-list" style="<?= e(PageLayout::colsVars(['cols' => (string) min(3, (int) ($set['cols'] ?? 2) ?: 2), 'cols_t' => (string) min(2, (int) ($set['cols_t'] ?? 2) ?: 2), 'cols_m' => '1'], '2', '2', '1')) ?>">
        <?php foreach ($d as $p): ?><?= $post($p, 'is-list', 90) ?><?php endforeach; ?>
    </div>
<?php else: ?>
    <div class="<?= $carousel ? 'pbw-track' : 'pbw-grid' ?> pbw-posts" style="<?= e(PageLayout::colsVars($set, '4', '2', '1')) ?>">
        <?php foreach ($d as $p): ?><?= $post($p, $style === 'overlay' ? 'is-overlay' : 'is-card', 110) ?><?php endforeach; ?>
    </div>
<?php endif; ?>
