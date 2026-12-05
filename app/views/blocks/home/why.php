<?php /** Home: why choose us. Vars: page data + $blk (block row), $blkTitle (custom title or '') */ ?>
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
    <div class="sb-sec-head"><h2><?= e($blkTitle ?: __('why_us', ['name' => __('app_name')])) ?></h2></div>
    <div class="sb-why2">
        <?php foreach ($why as [$icon, $tk, $text, $href]): ?>
            <a href="<?= e($href) ?>" class="sb-whyc">
                <span class="sb-whyc-ico"><i class="bi <?= $icon ?>"></i></span>
                <span class="min-w-0">
                    <b><?= e(__($tk)) ?></b>
                    <span class="sb-whyc-text"><?= e($text) ?></span>
                    <span class="sb-whyc-more"><?= e(__('learn_more')) ?> <i class="bi bi-arrow-right"></i></span>
                </span>
            </a>
        <?php endforeach; ?>
    </div>
</section>
