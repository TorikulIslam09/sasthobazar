<?php /** Home: order in 3 steps. Vars: page data + $blk (block row), $blkTitle (custom title or '') */ ?>
<?php
$freeOver = (float) setting('free_shipping_threshold', 0);
$returnDays = (int) setting('return_window_days', 7);
$steps = [
    ['bi-search', 'step1_title', 'step1_text', url('products'), 'step1_cta'],
    ['bi-cart-check', 'step2_title', 'step2_text', url('cart'), 'step2_cta'],
    ['bi-truck', 'step3_title', 'step3_text', url('page/delivery-information'), 'step3_cta'],
];
$why = [
    ['bi-shield-check', 'why1_title', __('why1_text'), url('page/genuine-products')],
    ['bi-person-badge', 'why2_title', __('why2_text'), url('page/prescription-verification')],
    ['bi-truck', 'why3_title', $freeOver > 0 ? __('free_delivery_over', ['amount' => money($freeOver)]) : __('why3_text_plain'), url('page/delivery-information')],
    ['bi-arrow-counterclockwise', 'why4_title', __('why4_text', ['n' => num($returnDays)]), url('page/return-refund-policy')],
];
?>
<section class="sb-block">
    <div class="sb-sec-head"><h2><?= e($blkTitle ?: __('order_in_3_steps')) ?></h2></div>
    <ol class="sb-steps2">
        <?php foreach ($steps as $i => [$icon, $tk, $xk, $href, $ck]): ?>
            <li>
                <a href="<?= e($href) ?>" class="sb-step">
                    <span class="sb-step-no"><?= e(num($i + 1)) ?></span>
                    <span class="sb-step-ico"><i class="bi <?= $icon ?>"></i></span>
                    <b><?= e(__($tk)) ?></b>
                    <span class="sb-step-text"><?= e(__($xk)) ?></span>
                    <span class="sb-step-cta"><?= e(__($ck)) ?> <i class="bi bi-arrow-right"></i></span>
                </a>
            </li>
        <?php endforeach; ?>
    </ol>
</section>
