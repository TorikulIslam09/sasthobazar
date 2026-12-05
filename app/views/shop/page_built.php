<?php /** CMS page built with the visual page builder. Vars: $page, $heading, $layoutKey */ ?>
<nav class="sb-crumbs"><a href="<?= e(url('/')) ?>"><?= e(__('home')) ?></a> › <span><?= e($heading) ?></span></nav>
<?php if (!PageLayout::hasH1($layoutKey)): ?><h1 class="visually-hidden"><?= e($heading) ?></h1><?php endif; ?>
<?= PageLayout::render($layoutKey) ?>
