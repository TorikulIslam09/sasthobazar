<?php
/** Blog categories (chips or cards); each opens the blog filtered by that category. Vars: $set, $t, $d (category => number of articles) */
$card = ($set['cat_style'] ?? 'chip') === 'card';
$count = (bool) (int) ($set['show_count'] ?? 1);
$icons = ['health_tips' => 'bi-heart-pulse', 'medicine_info' => 'bi-capsule', 'nutrition' => 'bi-egg-fried', 'mother_baby' => 'bi-balloon-heart', 'news' => 'bi-megaphone'];
$items = [];
if ((int) ($set['show_all'] ?? 1)) {
    $items[] = [url('blog'), 'bi-journals', __('blog_all_articles'), array_sum($d)];
}
foreach ($d as $c => $n) {
    $items[] = [url('blog?category=' . $c), $icons[$c] ?? 'bi-journal-text', __('blogcat_' . $c), $n];
}
?>
<?= PageLayout::head($t('title'), null) ?>
<div class="<?= $card ? 'pbw-grid pbw-pcats is-card' : 'pbw-pcats is-chip' ?>"<?= $card ? ' style="' . e(PageLayout::colsVars($set, '5', '3', '2')) . '"' : '' ?>>
    <?php foreach ($items as [$href, $icon, $label, $n]): ?>
        <a href="<?= e($href) ?>" class="pbw-pcat"><i class="bi <?= e($icon) ?>"></i><b><?= e($label) ?></b><?php if ($count): ?><span><?= e($card ? __('blog_n_articles', ['n' => num($n)]) : num($n)) ?></span><?php endif; ?></a>
    <?php endforeach; ?>
</div>
