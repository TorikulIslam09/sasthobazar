<?php
/**
 * One store section: title on the left, "see all" on the right, a horizontal product row with arrows.
 * Vars: $sec (store_sections row), $items (card rows), $total (int), $wished (id => true)
 */
$sid = 'ss-' . preg_replace('/[^a-z0-9-]/', '', (string) $sec['slug']);
$title = StoreSection::title($sec);
$icon = !empty($sec['icon']) && preg_match('/^bi-[a-z0-9-]+$/', (string) $sec['icon']) ? $sec['icon'] : null;
?>
<section class="sb-block sb-srow" aria-labelledby="<?= $sid ?>h" data-section="<?= e($sec['slug']) ?>">
    <div class="sb-sec-head">
        <h2 id="<?= $sid ?>h"><?php if ($icon): ?><i class="bi <?= e($icon) ?>"></i> <?php endif; ?><?= e($title) ?></h2>
        <a href="<?= e(StoreSection::url($sec)) ?>" class="ms-auto sb-see-all" aria-label="<?= e(__('see_all_of', ['name' => $title])) ?>"><?= e(__('see_all')) ?> <span class="sb-see-n">(<?= e(num($total)) ?>)</span> <i class="bi bi-arrow-right"></i></a>
    </div>
    <div class="sb-srow-wrap">
        <div class="sb-row" id="<?= $sid ?>">
            <?php foreach ($items as $p): ?>
                <?= View::partial('shop/_card', ['p' => $p, 'wished' => isset($wished[(int) $p['id']])]) ?>
            <?php endforeach; ?>
        </div>
    </div>
</section>
