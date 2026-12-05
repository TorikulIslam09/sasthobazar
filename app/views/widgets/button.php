<?php /** Button widget. Vars: $set, $t */
$href = !empty($set['link']) ? Menu::href((string) $set['link']) : null;
$label = $t('label');
if (!$href || $label === '') { return; }
$variant = ['primary' => 'btn-primary', 'outline' => 'btn-outline-primary', 'accent' => 'btn-warning', 'light' => 'btn-light', 'dark' => 'btn-dark'][$set['variant'] ?? 'primary'] ?? 'btn-primary';
$size = ['sm' => ' btn-sm', 'lg' => ' btn-lg'][$set['size'] ?? 'md'] ?? '';
?>
<a href="<?= e($href) ?>" class="btn <?= $variant . $size ?><?= !empty($set['full']) ? ' w-100' : '' ?> pbw-btn"<?= !empty($set['new_tab']) ? ' target="_blank" rel="noopener"' : '' ?>>
    <?php if (!empty($set['icon'])): ?><i class="bi <?= e($set['icon']) ?>"></i> <?php endif; ?><?= e($label) ?>
</a>
