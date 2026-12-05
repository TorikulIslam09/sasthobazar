<?php
/**
 * Store page, top to bottom: order-by channels, banner slider, category chips, best picks, category tiles,
 * big savings, one row per category, top-deal banners, trust strip, how to order + FAQ.
 * Vars: $banners, $deals, $tops, $tiles, $rows (first sections with products), $lazy (sections loaded on scroll), $stats, $faqs, $wished
 */
$sectionHtml = static function (array $r) use ($wished): string {
    return View::partial('shop/_section_row', ['sec' => $r['section'], 'items' => $r['items'], 'total' => $r['total'], 'wished' => $wished]);
};
// "Order by" channels: only the ones that are set up
$phone = trim((string) setting('contact_phone', ''));
$wa = preg_replace('/\D/', '', (string) setting('whatsapp_number', ''));
$messenger = trim((string) setting('messenger_url', ''));
$messenger = preg_match('#^https://(m\.me|(www\.)?messenger\.com|(www\.)?facebook\.com)/[^\s<>"]+$#i', $messenger) ? $messenger : '';
$channels = [];
if (Prescription::requestsEnabled()) {
    $channels[] = [url('prescription'), 'bi-file-earmark-medical', __('upload_prescription'), 'rx', false];
}
if ($phone !== '') {
    $channels[] = ['tel:' . preg_replace('/[^\d+]/', '', $phone), 'bi-telephone', __('store_call'), 'call', false];
}
if ($wa !== '') {
    $channels[] = ['https://wa.me/' . $wa, 'bi-whatsapp', 'WhatsApp', 'wa', true];
}
if ($messenger !== '') {
    $channels[] = [$messenger, 'bi-messenger', 'Messenger', 'ms', true];
}
$freeOver = (float) setting('free_shipping_threshold', 0);
?>
<h1 class="visually-hidden"><?= e(__('store')) ?> · <?= e(__('app_name')) ?></h1>
<?= PageLayout::active('store') ? PageLayout::render('store', get_defined_vars()) : PageBlocks::render('store', get_defined_vars()) ?>
