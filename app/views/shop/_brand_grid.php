<?php
/**
 * Brand cards: logo (or initial), name, product count. The whole card links to the brand's product list.
 * Vars: $brands (rows with id, name, name_bn, slug, logo, n), optional $activeId (highlighted brand)
 */
$activeId = (int) ($activeId ?? 0);
?>
<div class="sb-brands">
    <?php foreach ($brands as $b):
        $label = Brand::label($b);
        $n = (int) ($b['n'] ?? 0);
        $on = (int) $b['id'] === $activeId; ?>
        <a href="<?= e(url('brand/' . rawurlencode($b['slug']))) ?>" class="sb-bcard<?= $on ? ' on' : '' ?>"<?= $on ? ' aria-current="page"' : '' ?> data-brand-name="<?= e(mb_strtolower($b['name'] . ' ' . ($b['name_bn'] ?? ''))) ?>">
            <span class="sb-bcard-logo">
                <?php if (!empty($b['logo'])): ?><img src="<?= e(url($b['logo'])) ?>" alt="" loading="lazy"><?php else: ?><span class="sb-bcard-initial" aria-hidden="true"><?= e(mb_strtoupper(mb_substr($label, 0, 1))) ?></span><?php endif; ?>
            </span>
            <span class="sb-bcard-name"><?= e($label) ?></span>
            <?php if ($n > 0): ?><span class="sb-bcard-n"><?= e(__('n_products', ['n' => num($n)])) ?></span><?php endif; ?>
            <i class="bi bi-arrow-right sb-bcard-go" aria-hidden="true"></i>
        </a>
    <?php endforeach; ?>
</div>
