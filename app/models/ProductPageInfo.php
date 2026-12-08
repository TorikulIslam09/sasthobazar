<?php
declare(strict_types=1);

/**
 * Common information block of the product page (Admin → Settings → Product page):
 * one text (Bangla + English) written once and shown on every product, e.g. delivery, returns, genuine products, how to order.
 * Settings: pp_info_enabled, pp_info_position (top | bottom), pp_info_title_bn/_en, pp_info_body_bn/_en (cleaned HTML).
 */
final class ProductPageInfo
{
    public const POSITIONS = ['bottom', 'top'];

    public static function values(): array
    {
        return [
            'enabled'  => (bool) (int) setting('pp_info_enabled', 0),
            'position' => in_array(setting('pp_info_position', 'bottom'), self::POSITIONS, true) ? (string) setting('pp_info_position', 'bottom') : 'bottom',
            'title_bn' => (string) setting('pp_info_title_bn', ''),
            'title_en' => (string) setting('pp_info_title_en', ''),
            'body_bn'  => (string) setting('pp_info_body_bn', ''),
            'body_en'  => (string) setting('pp_info_body_en', ''),
        ];
    }

    /** Default text offered the first time (the admin edits it freely). */
    public static function defaults(): array
    {
        $days = max(1, (int) setting('return_window_days', 7));
        $bn = static fn(string $s): string => strtr($s, ['0' => '০', '1' => '১', '2' => '২', '3' => '৩', '4' => '৪', '5' => '৫', '6' => '৬', '7' => '৭', '8' => '৮', '9' => '৯']);
        return [
            'title_en' => 'Good to know before you order',
            'title_bn' => 'অর্ডার করার আগে জেনে নিন',
            'body_en'  => '<ul>'
                . '<li><strong>Genuine products:</strong> sourced from licensed manufacturers and authorised distributors.</li>'
                . '<li><strong>Home delivery:</strong> across Bangladesh. The delivery charge for your area is shown at checkout.</li>'
                . '<li><strong>Payment:</strong> cash on delivery, or online where it is offered at checkout.</li>'
                . '<li><strong>Returns:</strong> report a wrong, damaged or expired product within ' . $days . ' days of delivery.</li>'
                . '<li><strong>Prescription medicines:</strong> dispensed only against a valid prescription checked by our pharmacist.</li>'
                . '</ul><p>The product picture is for illustration; the pack you receive may look different. Always read the label and follow your doctor\'s advice.</p>',
            'body_bn'  => '<ul>'
                . '<li><strong>আসল পণ্য:</strong> লাইসেন্সপ্রাপ্ত প্রস্তুতকারক ও অনুমোদিত ডিস্ট্রিবিউটর থেকে সংগ্রহ করা।</li>'
                . '<li><strong>হোম ডেলিভারি:</strong> সারা বাংলাদেশে। আপনার এলাকার ডেলিভারি চার্জ চেকআউটে দেখানো হয়।</li>'
                . '<li><strong>পেমেন্ট:</strong> ক্যাশ অন ডেলিভারি, অথবা চেকআউটে থাকলে অনলাইনে।</li>'
                . '<li><strong>রিটার্ন:</strong> ভুল, ক্ষতিগ্রস্ত বা মেয়াদোত্তীর্ণ পণ্য পেলে ডেলিভারির ' . $bn((string) $days) . ' দিনের মধ্যে জানান।</li>'
                . '<li><strong>প্রেসক্রিপশনের ওষুধ:</strong> শুধু ফার্মাসিস্টের যাচাই করা বৈধ প্রেসক্রিপশনের ভিত্তিতে দেওয়া হয়।</li>'
                . '</ul><p>পণ্যের ছবি শুধু ধারণার জন্য; হাতে পাওয়া প্যাক দেখতে ভিন্ন হতে পারে। সবসময় লেবেল পড়ুন এবং চিকিৎসকের পরামর্শ মেনে চলুন।</p>',
        ];
    }

    /** HTML of the block for the given place on the product page ('' when off, empty or meant for the other place). */
    public static function render(string $position): string
    {
        $v = self::values();
        if (!$v['enabled'] || $v['position'] !== $position) {
            return '';
        }
        $body = trim((string) tr($v['body_bn'], $v['body_en']));
        if (trim(strip_tags($body)) === '') {
            return '';
        }
        $title = trim((string) tr($v['title_bn'], $v['title_en']));
        return '<div class="sb-block sb-pd-common">' . ($title !== '' ? '<h2><i class="bi bi-info-circle"></i> ' . e($title) . '</h2>' : '')
            . '<div class="sb-text">' . Html::clean($body) . '</div></div>';
    }
}
