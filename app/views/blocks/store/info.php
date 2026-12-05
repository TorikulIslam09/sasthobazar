<?php /** Store: about the store, how to order, FAQ. Vars: page data + $blk (block row), $blkTitle (custom title or '') */ ?>
<section class="sb-block sb-store-info">
    <div class="row g-4">
        <div class="col-lg-6">
            <h2 class="h5 fw-bold"><?= e($blkTitle ?: __('store_about_title', ['name' => __('app_name')])) ?></h2>
            <p class="text-muted"><?= e(__('store_about_text', ['name' => __('app_name')])) ?></p>
            <h3 class="h6 fw-bold mt-3"><?= e(__('store_how_title')) ?></h3>
            <ol class="sb-howto">
                <li><?= e(__('store_how1')) ?></li>
                <li><?= e(__('store_how2')) ?></li>
                <li><?= e(__('store_how3')) ?></li>
                <li><?= e(__('store_how4')) ?></li>
            </ol>
        </div>
        <?php if ($faqs): ?>
            <div class="col-lg-6">
                <h2 class="h5 fw-bold"><?= e(__('faq_title_short')) ?></h2>
                <div class="sb-faq">
                    <?php foreach ($faqs as $i => $f): ?>
                        <details<?= $i === 0 ? ' open' : '' ?>>
                            <summary><?= e(tr($f['question_bn'], $f['question_en'])) ?></summary>
                            <div><?= nl2br(e(tr($f['answer_bn'], $f['answer_en']))) ?></div>
                        </details>
                    <?php endforeach; ?>
                </div>
                <a href="<?= e(url('faq')) ?>" class="sb-see-all d-inline-block mt-2"><?= e(__('see_all')) ?> <i class="bi bi-arrow-right"></i></a>
            </div>
        <?php endif; ?>
    </div>
</section>
