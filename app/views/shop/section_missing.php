<?php /** Unknown or empty store section. */ ?>
<nav class="sb-crumbs" aria-label="breadcrumb">
    <a href="<?= e(url('/')) ?>"><?= e(__('home')) ?></a> › <a href="<?= e(url('store')) ?>"><?= e(__('store')) ?></a>
</nav>
<section class="sb-block sb-empty">
    <i class="bi bi-signpost-split"></i>
    <h1 class="h6 mb-1 fw-semibold"><?= e(__('section_not_found')) ?></h1>
    <p class="small"><?= e(__('section_not_found_hint')) ?></p>
    <a class="btn btn-primary btn-sm" href="<?= e(url('store')) ?>"><i class="bi bi-arrow-left"></i> <?= e(__('back_to_store')) ?></a>
</section>
