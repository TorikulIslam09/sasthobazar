<?php /** Promotional cards slider. Vars: $set, $t, $d (items) */
$per = max(1, min(3, (int) ($set['per_view'] ?? 2)));
$perM = max(1, min(2, (int) ($set['per_view_m'] ?? 1)));
$every = !empty($set['autoplay']) ? max(2, min(15, (int) ($set['interval'] ?? 5))) * 1000 : 0;
?>
<?= PageLayout::head($t('title'), null) ?>
<div class="pbc pbc-promo" data-pbc="slide" data-interval="<?= $every ?>" data-per="<?= $per ?>" data-per-m="<?= $perM ?>"
     data-arrows="<?= !empty($set['arrows']) ? 1 : 0 ?>" data-dots="<?= !empty($set['dots']) ? 1 : 0 ?>" style="--per:<?= $per ?>;--per-m:<?= $perM ?>"
     aria-roledescription="carousel" aria-label="<?= e($t('title') ?: __('pb_type_promo_slider')) ?>">
    <div class="pbc-viewport"><div class="pbc-track">
        <?php foreach ($d as $i => $p): ?>
            <div class="pbc-item<?= $i === 0 ? ' is-active' : '' ?>" aria-roledescription="slide"><?= View::partial('widgets/_promo_card', ['p' => $p, 't' => $t, 'big' => $per === 1]) ?></div>
        <?php endforeach; ?>
    </div></div>
</div>
