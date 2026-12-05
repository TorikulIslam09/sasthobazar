<?php
/**
 * Info pages the home "3 steps" and "Why choose us" cards link to. Only added when the slug does not exist yet,
 * so pages the shop owner has already written are never overwritten. Edit them in Admin → Pages.
 * Safe to re-run.
 */
declare(strict_types=1);

return function (PDO $pdo): void {
    $pages = [
        ['genuine-products', 'Genuine Products', 'আসল পণ্যের নিশ্চয়তা',
         '<p>We source medicines and health products from licensed manufacturers, importers and authorised distributors in Bangladesh.</p>'
         . '<ul><li>Every seller on the marketplace is reviewed before approval.</li><li>Products are stored and handled according to the instructions on the pack.</li>'
         . '<li>If something you receive does not look right, contact us before using it and we will check it.</li></ul>',
         '<p>আমরা বাংলাদেশের লাইসেন্সপ্রাপ্ত প্রস্তুতকারক, আমদানিকারক ও অনুমোদিত ডিস্ট্রিবিউটর থেকে ওষুধ ও স্বাস্থ্যপণ্য সংগ্রহ করি।</p>'
         . '<ul><li>মার্কেটপ্লেসের প্রতিটি বিক্রেতাকে অনুমোদনের আগে যাচাই করা হয়।</li><li>প্যাকের নির্দেশনা অনুযায়ী পণ্য সংরক্ষণ ও পরিবহন করা হয়।</li>'
         . '<li>প্রাপ্ত পণ্য নিয়ে কোনো সন্দেহ হলে ব্যবহারের আগে আমাদের জানান, আমরা যাচাই করব।</li></ul>', 0],
        ['prescription-verification', 'Prescription Verification', 'প্রেসক্রিপশন যাচাই',
         '<p>Prescription-only medicines (marked <b>Rx</b>) are dispensed only against a valid prescription from a registered physician.</p>'
         . '<ol><li>Upload a clear photo of your prescription at checkout or on the Upload Prescription page.</li>'
         . '<li>Our pharmacist checks the prescription before the order is confirmed.</li>'
         . '<li>If something is unclear, we call you. Orders without a valid prescription are not dispensed.</li></ol>',
         '<p>প্রেসক্রিপশন-প্রয়োজনীয় ওষুধ (<b>Rx</b> চিহ্নিত) শুধু রেজিস্টার্ড চিকিৎসকের বৈধ প্রেসক্রিপশনের ভিত্তিতে দেওয়া হয়।</p>'
         . '<ol><li>চেকআউটে বা প্রেসক্রিপশন আপলোড পেজে প্রেসক্রিপশনের পরিষ্কার ছবি দিন।</li>'
         . '<li>অর্ডার নিশ্চিত করার আগে আমাদের ফার্মাসিস্ট প্রেসক্রিপশন যাচাই করেন।</li>'
         . '<li>কিছু অস্পষ্ট হলে আমরা আপনাকে ফোন করি। বৈধ প্রেসক্রিপশন ছাড়া ওষুধ দেওয়া হয় না।</li></ol>', 0],
        ['delivery-information', 'Delivery Information', 'ডেলিভারি তথ্য',
         '<p>We deliver to your doorstep across Bangladesh.</p>'
         . '<ul><li>The delivery charge for your area is shown at checkout before you place the order.</li>'
         . '<li>Pay cash on delivery or online, whichever is offered at checkout.</li>'
         . '<li>Track your order any time from the Track Order page with your order number and phone number.</li></ul>',
         '<p>আমরা সারা বাংলাদেশে আপনার দোরগোড়ায় ডেলিভারি দিই।</p>'
         . '<ul><li>আপনার এলাকার ডেলিভারি চার্জ অর্ডার করার আগে চেকআউটে দেখানো হয়।</li>'
         . '<li>চেকআউটে যা দেওয়া আছে সে অনুযায়ী ক্যাশ অন ডেলিভারি বা অনলাইনে পেমেন্ট করুন।</li>'
         . '<li>অর্ডার নম্বর ও ফোন নম্বর দিয়ে অর্ডার ট্র্যাক পেজ থেকে যেকোনো সময় অর্ডার দেখুন।</li></ul>', 1],
    ];
    $exists = $pdo->prepare('SELECT 1 FROM pages WHERE slug = ?');
    $ins = $pdo->prepare('INSERT INTO pages (slug, title_en, title_bn, content_en, content_bn, show_in_footer, sort_order, is_active) VALUES (?, ?, ?, ?, ?, ?, 20, 1)');
    foreach ($pages as [$slug, $en, $bn, $cEn, $cBn, $footer]) {
        $exists->execute([$slug]);
        if (!$exists->fetchColumn()) {
            $ins->execute([$slug, $en, $bn, $cEn, $cBn, $footer]);
        }
    }
};
