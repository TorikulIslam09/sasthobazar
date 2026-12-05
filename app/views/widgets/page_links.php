<?php /** Information pages list (beside a CMS page). Vars: $set, $t, $d (pages) */
$current = Helpers::currentPath();
?>
<div class="sb-side-links">
    <?php if ($t('title') !== ''): ?><h2 class="h6 fw-bold mb-2"><?= e($t('title')) ?></h2><?php endif; ?>
    <?php foreach ($d as $s): ?>
        <a href="<?= e(url('page/' . $s['slug'])) ?>" class="<?= $current === 'page/' . $s['slug'] ? 'on' : '' ?>"><?= e(tr($s['title_bn'], $s['title_en'])) ?></a>
    <?php endforeach; ?>
    <a href="<?= e(url('faq')) ?>"><?= e(__('faq_title')) ?></a>
    <a href="<?= e(url('blog')) ?>"><?= e(__('blog_title')) ?></a>
</div>
