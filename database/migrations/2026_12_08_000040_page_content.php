<?php
/**
 * Real text for the information pages that still hold their one-line placeholder:
 * About Us, Privacy Policy, Terms & Conditions, Return & Refund Policy, Contact Us (English + Bangla, with SEO title / description).
 * A page is filled only while its text is still a placeholder (under 150 characters) - text the admin wrote is never touched.
 * {phone}, {days} and {free} come from Settings (hotline, return window, free-delivery amount) at the time this runs. Safe to re-run.
 */
declare(strict_types=1);

return function (PDO $pdo): void {
    $setting = static function (string $key, string $default) use ($pdo): string {
        $st = $pdo->prepare('SELECT `value` FROM settings WHERE `key` = :k LIMIT 1');
        $st->execute(['k' => $key]);
        $v = $st->fetchColumn();
        return $v === false || trim((string) $v) === '' ? $default : trim((string) $v);
    };
    $bnDigits = static fn(string $s): string => strtr($s, ['0' => '০', '1' => '১', '2' => '২', '3' => '৩', '4' => '৪', '5' => '৫', '6' => '৬', '7' => '৭', '8' => '৮', '9' => '৯']);
    $phone = $setting('contact_phone', '');
    $days = (string) max(1, (int) $setting('return_window_days', '7'));
    $free = (float) $setting('free_shipping_threshold', '0');
    $freeEn = $free > 0 ? '<li><strong>Free delivery</strong> on orders above ৳' . number_format($free) . '.</li>' : '';
    $freeBn = $free > 0 ? '<li>৳' . $bnDigits(number_format($free)) . '-এর বেশি অর্ডারে <strong>ফ্রি ডেলিভারি</strong>।</li>' : '';
    $callEn = $phone !== '' ? 'call our hotline <strong>' . $phone . '</strong>' : 'call our hotline';
    $callBn = $phone !== '' ? 'আমাদের হটলাইন <strong>' . $bnDigits($phone) . '</strong> নম্বরে কল করুন' : 'আমাদের হটলাইনে কল করুন';

    $pages = [
        /* ------------------------------------------------------------------ About */
        'about-us' => [
            'meta_title'          => 'About Us - Trusted Online Pharmacy in Bangladesh',
            'meta_title_bn'       => 'আমাদের সম্পর্কে - বাংলাদেশের বিশ্বস্ত অনলাইন ফার্মেসি',
            'meta_description'    => 'SasthoBazar is an online pharmacy and healthcare marketplace in Bangladesh. Genuine medicines, pharmacist-checked prescriptions, home delivery and cash on delivery.',
            'meta_description_bn' => 'স্বাস্থ্যবাজার বাংলাদেশের অনলাইন ফার্মেসি ও হেলথকেয়ার মার্কেটপ্লেস। আসল ওষুধ, ফার্মাসিস্টের যাচাই করা প্রেসক্রিপশন, হোম ডেলিভারি ও ক্যাশ অন ডেলিভারি।',
            'content_en' => '
<p><strong>SasthoBazar</strong> is an online pharmacy and healthcare marketplace in Bangladesh. We bring medicines, medical devices, baby care, personal care, supplements and everyday health products together in one place, so you can order from home and get them delivered to your door.</p>
<h2>What we do</h2>
<p>Finding the right medicine should not mean going from shop to shop. On SasthoBazar you can search by brand name or generic name, compare prices, upload a prescription and order in a few minutes. Our own store and approved partner pharmacies supply the products, and our team checks every order before it leaves.</p>
<h2>Why customers choose SasthoBazar</h2>
<ul>
<li><strong>Genuine products.</strong> We source from licensed manufacturers, importers and authorised distributors. Every seller is reviewed before they can sell here.</li>
<li><strong>Prescription checked by a pharmacist.</strong> Prescription-only medicines are dispensed only against a valid prescription.</li>
<li><strong>Home delivery across Bangladesh.</strong> The delivery charge for your area is shown before you place the order.</li>
' . $freeEn . '
<li><strong>Cash on delivery.</strong> Pay when you receive your order, or pay online where it is offered at checkout.</li>
<li><strong>Clear prices and offers.</strong> You see the regular price, the discount and the final price before you buy.</li>
<li><strong>Easy returns.</strong> A wrong, damaged or expired product can be reported within ' . $days . ' days of delivery.</li>
</ul>
<h2>What you can buy</h2>
<ul>
<li>OTC and prescription medicines</li>
<li>Diabetes care, blood pressure monitors, thermometers and other medical devices</li>
<li>Mother and baby care products</li>
<li>Vitamins, nutrition and supplements</li>
<li>Personal care, beauty and home care products</li>
</ul>
<h2>Sell on SasthoBazar</h2>
<p>Licensed pharmacies and health product sellers can open a shop on SasthoBazar, list their products and reach customers across the country. Each seller is verified before approval, and products are reviewed before they go live.</p>
<h2>Our promise</h2>
<p>Health is personal. We handle your orders, prescriptions and information with care, and we are here to help if anything is not right. For any question, ' . $callEn . ' or write to us from the Contact page.</p>',
            'content_bn' => '
<p><strong>স্বাস্থ্যবাজার</strong> বাংলাদেশের একটি অনলাইন ফার্মেসি ও হেলথকেয়ার মার্কেটপ্লেস। ওষুধ, মেডিকেল ডিভাইস, মা ও শিশুর যত্ন, পার্সোনাল কেয়ার, সাপ্লিমেন্ট এবং প্রতিদিনের স্বাস্থ্যপণ্য আমরা এক জায়গায় এনেছি, যাতে আপনি ঘরে বসে অর্ডার করে দোরগোড়ায় পণ্য পেতে পারেন।</p>
<h2>আমরা কী করি</h2>
<p>সঠিক ওষুধ খুঁজতে দোকানে দোকানে ঘোরার দরকার নেই। স্বাস্থ্যবাজারে আপনি ব্র্যান্ড বা জেনেরিক নাম দিয়ে ওষুধ খুঁজতে পারেন, দাম তুলনা করতে পারেন, প্রেসক্রিপশন আপলোড করতে পারেন এবং কয়েক মিনিটে অর্ডার করতে পারেন। আমাদের নিজস্ব স্টোর ও অনুমোদিত পার্টনার ফার্মেসি পণ্য সরবরাহ করে, আর প্রতিটি অর্ডার পাঠানোর আগে আমাদের টিম যাচাই করে।</p>
<h2>কেন গ্রাহকেরা স্বাস্থ্যবাজার বেছে নেন</h2>
<ul>
<li><strong>আসল পণ্য।</strong> আমরা লাইসেন্সপ্রাপ্ত প্রস্তুতকারক, আমদানিকারক ও অনুমোদিত ডিস্ট্রিবিউটর থেকে পণ্য সংগ্রহ করি। প্রতিটি বিক্রেতাকে অনুমোদনের আগে যাচাই করা হয়।</li>
<li><strong>ফার্মাসিস্টের যাচাই করা প্রেসক্রিপশন।</strong> প্রেসক্রিপশন-প্রয়োজনীয় ওষুধ শুধু বৈধ প্রেসক্রিপশনের ভিত্তিতে দেওয়া হয়।</li>
<li><strong>সারা বাংলাদেশে হোম ডেলিভারি।</strong> অর্ডার করার আগেই আপনার এলাকার ডেলিভারি চার্জ দেখানো হয়।</li>
' . $freeBn . '
<li><strong>ক্যাশ অন ডেলিভারি।</strong> পণ্য হাতে পেয়ে টাকা দিন, অথবা চেকআউটে থাকলে অনলাইনে পেমেন্ট করুন।</li>
<li><strong>পরিষ্কার দাম ও অফার।</strong> কেনার আগেই নিয়মিত দাম, ছাড় ও চূড়ান্ত দাম দেখতে পাবেন।</li>
<li><strong>সহজ রিটার্ন।</strong> ভুল, ক্ষতিগ্রস্ত বা মেয়াদোত্তীর্ণ পণ্য পেলে ডেলিভারির ' . $bnDigits($days) . ' দিনের মধ্যে জানাতে পারবেন।</li>
</ul>
<h2>যা যা কিনতে পারবেন</h2>
<ul>
<li>ওটিসি ও প্রেসক্রিপশন ওষুধ</li>
<li>ডায়াবেটিস কেয়ার, ব্লাড প্রেশার মেশিন, থার্মোমিটার ও অন্যান্য মেডিকেল ডিভাইস</li>
<li>মা ও শিশুর যত্নের পণ্য</li>
<li>ভিটামিন, পুষ্টি ও সাপ্লিমেন্ট</li>
<li>পার্সোনাল কেয়ার, বিউটি ও হোম কেয়ার পণ্য</li>
</ul>
<h2>স্বাস্থ্যবাজারে বিক্রি করুন</h2>
<p>লাইসেন্সপ্রাপ্ত ফার্মেসি ও স্বাস্থ্যপণ্যের বিক্রেতারা স্বাস্থ্যবাজারে শপ খুলে পণ্য যোগ করতে এবং সারা দেশের গ্রাহকের কাছে পৌঁছাতে পারেন। অনুমোদনের আগে প্রতিটি বিক্রেতাকে যাচাই করা হয় এবং পণ্য লাইভ হওয়ার আগে পর্যালোচনা করা হয়।</p>
<h2>আমাদের প্রতিশ্রুতি</h2>
<p>স্বাস্থ্য একটি ব্যক্তিগত বিষয়। আপনার অর্ডার, প্রেসক্রিপশন ও তথ্য আমরা যত্নের সাথে রাখি, আর কোনো সমস্যা হলে পাশে থাকি। যেকোনো প্রশ্নে ' . $callBn . ' অথবা যোগাযোগ পেজ থেকে আমাদের লিখুন।</p>',
        ],

        /* ------------------------------------------------------------------ Privacy */
        'privacy-policy' => [
            'meta_title'          => 'Privacy Policy - How We Protect Your Information',
            'meta_title_bn'       => 'গোপনীয়তা নীতি - আপনার তথ্যের সুরক্ষা',
            'meta_description'    => 'How SasthoBazar collects, uses and protects your personal information, prescriptions and order details when you shop for medicines and health products online.',
            'meta_description_bn' => 'অনলাইনে ওষুধ ও স্বাস্থ্যপণ্য কেনার সময় স্বাস্থ্যবাজার আপনার ব্যক্তিগত তথ্য, প্রেসক্রিপশন ও অর্ডারের তথ্য কীভাবে সংগ্রহ, ব্যবহার ও সুরক্ষিত রাখে।',
            'content_en' => '
<p>Your privacy matters to us. This Privacy Policy explains what information SasthoBazar collects when you use our website, how we use it and the choices you have. By using SasthoBazar you agree to this policy.</p>
<h2>Information we collect</h2>
<ul>
<li><strong>Account and contact details:</strong> your name, mobile number, email address and delivery addresses.</li>
<li><strong>Order details:</strong> the products you order, the amounts, your payment method and delivery status.</li>
<li><strong>Prescriptions:</strong> the prescription photos or files you upload so that a pharmacist can check your order.</li>
<li><strong>Messages:</strong> what you send us through the contact form, support tickets, live chat or WhatsApp.</li>
<li><strong>Technical information:</strong> your IP address, browser type and the pages you visit, which help us keep the site secure and working well.</li>
</ul>
<h2>How we use your information</h2>
<ul>
<li>To process, pack and deliver your orders and to contact you about them.</li>
<li>To verify prescriptions before prescription-only medicines are dispensed.</li>
<li>To answer your questions and handle returns and refunds.</li>
<li>To send order updates by SMS, email or WhatsApp, and offers if you have agreed to receive them.</li>
<li>To prevent fraud, protect accounts and improve our service.</li>
</ul>
<h2>Who we share it with</h2>
<p>We do not sell your personal information. We share only what is needed with:</p>
<ul>
<li><strong>Partner pharmacies and sellers</strong> who supply the products in your order.</li>
<li><strong>Delivery partners</strong> who need your name, phone number and address to deliver.</li>
<li><strong>Payment and message service providers</strong> who process payments and send notifications.</li>
<li><strong>Authorities</strong> when the law requires it.</li>
</ul>
<h2>Prescriptions and health information</h2>
<p>Prescriptions are seen only by our pharmacy team and the pharmacy that fulfils your order. They are stored securely and are not open to the public.</p>
<h2>Cookies</h2>
<p>We use cookies to keep you signed in, remember your cart and language, and understand how the site is used. You can turn cookies off in your browser, but some parts of the site may then not work.</p>
<h2>How we protect your information</h2>
<p>Passwords are stored in encrypted form, access to customer data is limited to staff who need it, and we use technical safeguards against unauthorised access. No online service can promise complete security, so please keep your password private.</p>
<h2>Your choices</h2>
<ul>
<li>You can view and update your details and addresses from your account.</li>
<li>You can ask us to correct or delete your account information, except records we must keep by law, such as invoices.</li>
<li>You can stop promotional messages at any time.</li>
</ul>
<h2>Changes to this policy</h2>
<p>We may update this policy from time to time. The latest version is always on this page.</p>
<h2>Contact us</h2>
<p>If you have a question about your privacy, ' . $callEn . ' or write to us from the Contact page.</p>',
            'content_bn' => '
<p>আপনার গোপনীয়তা আমাদের কাছে গুরুত্বপূর্ণ। আপনি আমাদের ওয়েবসাইট ব্যবহার করলে স্বাস্থ্যবাজার কোন তথ্য সংগ্রহ করে, কীভাবে ব্যবহার করে এবং আপনার কী কী অধিকার আছে, তা এই গোপনীয়তা নীতিতে বলা হয়েছে। স্বাস্থ্যবাজার ব্যবহার করলে আপনি এই নীতিতে সম্মত হচ্ছেন।</p>
<h2>আমরা যে তথ্য সংগ্রহ করি</h2>
<ul>
<li><strong>অ্যাকাউন্ট ও যোগাযোগের তথ্য:</strong> আপনার নাম, মোবাইল নম্বর, ইমেইল ও ডেলিভারি ঠিকানা।</li>
<li><strong>অর্ডারের তথ্য:</strong> আপনি কোন পণ্য অর্ডার করেছেন, মূল্য, পেমেন্ট পদ্ধতি ও ডেলিভারির অবস্থা।</li>
<li><strong>প্রেসক্রিপশন:</strong> ফার্মাসিস্টের যাচাইয়ের জন্য আপনি যে প্রেসক্রিপশনের ছবি বা ফাইল আপলোড করেন।</li>
<li><strong>বার্তা:</strong> যোগাযোগ ফর্ম, সাপোর্ট টিকেট, লাইভ চ্যাট বা WhatsApp-এ আপনি আমাদের যা লেখেন।</li>
<li><strong>কারিগরি তথ্য:</strong> আপনার IP ঠিকানা, ব্রাউজারের ধরন ও যে পেজগুলো দেখেন, যা সাইট নিরাপদ ও সচল রাখতে সাহায্য করে।</li>
</ul>
<h2>আমরা তথ্য কীভাবে ব্যবহার করি</h2>
<ul>
<li>আপনার অর্ডার প্রসেস, প্যাক ও ডেলিভারি করতে এবং অর্ডার নিয়ে আপনার সাথে যোগাযোগ করতে।</li>
<li>প্রেসক্রিপশন-প্রয়োজনীয় ওষুধ দেওয়ার আগে প্রেসক্রিপশন যাচাই করতে।</li>
<li>আপনার প্রশ্নের উত্তর দিতে এবং রিটার্ন ও রিফান্ড সম্পন্ন করতে।</li>
<li>SMS, ইমেইল বা WhatsApp-এ অর্ডারের আপডেট পাঠাতে, এবং আপনি সম্মত হলে অফার জানাতে।</li>
<li>প্রতারণা ঠেকাতে, অ্যাকাউন্ট সুরক্ষিত রাখতে এবং সেবার মান বাড়াতে।</li>
</ul>
<h2>কাদের সাথে তথ্য শেয়ার করি</h2>
<p>আমরা আপনার ব্যক্তিগত তথ্য বিক্রি করি না। শুধু প্রয়োজনীয় তথ্য শেয়ার করা হয়:</p>
<ul>
<li><strong>পার্টনার ফার্মেসি ও বিক্রেতা</strong>, যারা আপনার অর্ডারের পণ্য সরবরাহ করে।</li>
<li><strong>ডেলিভারি পার্টনার</strong>, যাদের ডেলিভারির জন্য আপনার নাম, ফোন নম্বর ও ঠিকানা দরকার।</li>
<li><strong>পেমেন্ট ও মেসেজ সেবা প্রদানকারী</strong>, যারা পেমেন্ট প্রসেস করে ও নোটিফিকেশন পাঠায়।</li>
<li><strong>কর্তৃপক্ষ</strong>, যখন আইন অনুযায়ী প্রয়োজন হয়।</li>
</ul>
<h2>প্রেসক্রিপশন ও স্বাস্থ্য-সংক্রান্ত তথ্য</h2>
<p>প্রেসক্রিপশন শুধু আমাদের ফার্মেসি টিম এবং যে ফার্মেসি আপনার অর্ডার সরবরাহ করে তারাই দেখতে পায়। এগুলো নিরাপদে সংরক্ষণ করা হয় এবং সবার জন্য উন্মুক্ত নয়।</p>
<h2>কুকি</h2>
<p>আপনাকে লগইন অবস্থায় রাখতে, কার্ট ও ভাষা মনে রাখতে এবং সাইট কীভাবে ব্যবহার হচ্ছে তা বুঝতে আমরা কুকি ব্যবহার করি। ব্রাউজার থেকে কুকি বন্ধ করা যায়, তবে তখন সাইটের কিছু অংশ কাজ নাও করতে পারে।</p>
<h2>আমরা তথ্য কীভাবে সুরক্ষিত রাখি</h2>
<p>পাসওয়ার্ড এনক্রিপ্ট করে রাখা হয়, গ্রাহকের তথ্য শুধু প্রয়োজনীয় কর্মীরাই দেখতে পারেন, এবং অননুমোদিত প্রবেশ ঠেকাতে কারিগরি সুরক্ষা ব্যবহার করা হয়। কোনো অনলাইন সেবাই শতভাগ নিরাপত্তার নিশ্চয়তা দিতে পারে না, তাই আপনার পাসওয়ার্ড গোপন রাখুন।</p>
<h2>আপনার অধিকার</h2>
<ul>
<li>অ্যাকাউন্ট থেকে নিজের তথ্য ও ঠিকানা দেখতে ও পরিবর্তন করতে পারবেন।</li>
<li>অ্যাকাউন্টের তথ্য সংশোধন বা মুছে ফেলার অনুরোধ করতে পারবেন; তবে ইনভয়েসের মতো যে রেকর্ড আইন অনুযায়ী রাখতে হয় তা রাখা হবে।</li>
<li>যেকোনো সময় প্রচারণামূলক বার্তা বন্ধ করতে পারবেন।</li>
</ul>
<h2>নীতির পরিবর্তন</h2>
<p>আমরা সময়ে সময়ে এই নীতি হালনাগাদ করতে পারি। সর্বশেষ সংস্করণ সবসময় এই পেজে থাকবে।</p>
<h2>যোগাযোগ</h2>
<p>গোপনীয়তা নিয়ে কোনো প্রশ্ন থাকলে ' . $callBn . ' অথবা যোগাযোগ পেজ থেকে আমাদের লিখুন।</p>',
        ],

        /* ------------------------------------------------------------------ Terms */
        'terms-conditions' => [
            'meta_title'          => 'Terms & Conditions - Ordering Medicines Online',
            'meta_title_bn'       => 'শর্তাবলী - অনলাইনে ওষুধ অর্ডারের নিয়ম',
            'meta_description'    => 'Terms for using SasthoBazar: accounts, ordering medicines, prescriptions, prices, payment, delivery, returns and the responsibilities of customers and sellers.',
            'meta_description_bn' => 'স্বাস্থ্যবাজার ব্যবহারের শর্তাবলী: অ্যাকাউন্ট, ওষুধ অর্ডার, প্রেসক্রিপশন, দাম, পেমেন্ট, ডেলিভারি, রিটার্ন এবং গ্রাহক ও বিক্রেতার দায়িত্ব।',
            'content_en' => '
<p>These Terms &amp; Conditions apply when you visit SasthoBazar or place an order. Please read them carefully. By using the website you accept these terms.</p>
<h2>Your account</h2>
<ul>
<li>Give correct information when you register or order, and keep your password private.</li>
<li>You are responsible for orders placed from your account.</li>
<li>We may suspend an account that is used for fraud, fake orders or misuse of the service.</li>
</ul>
<h2>Products and health information</h2>
<p>Product descriptions, indications and usage notes on SasthoBazar are for general information only. They do not replace the advice of a doctor or pharmacist. Always read the label and follow your doctor\'s instructions.</p>
<h2>Prescription medicines</h2>
<ul>
<li>Prescription-only medicines are dispensed only against a valid prescription from a registered physician.</li>
<li>Our pharmacist may contact you, change the quantity to match the prescription or decline an order that cannot be verified.</li>
<li>You confirm that any prescription you upload is genuine and belongs to you or the patient you order for.</li>
</ul>
<h2>Orders and prices</h2>
<ul>
<li>An order is confirmed only after we check stock and, where needed, the prescription.</li>
<li>Prices are in Bangladeshi Taka (৳). The price and delivery charge shown at checkout are what you pay.</li>
<li>If a price or stock mistake is found, we will contact you before sending the order and you may cancel it.</li>
<li>We may cancel an order that cannot be fulfilled; any amount already paid is refunded.</li>
</ul>
<h2>Payment</h2>
<p>You can pay by cash on delivery or by the online methods shown at checkout. Cash on delivery may have a maximum order amount and a small service charge, both shown before you confirm the order.</p>
<h2>Delivery</h2>
<p>We deliver across Bangladesh through our own team and delivery partners. Delivery times are estimates and can change because of weather, holidays or the courier. Please keep your phone on so that the delivery person can reach you.</p>
<h2>Returns and refunds</h2>
<p>Returns and refunds follow our Return &amp; Refund Policy. Please check your parcel when you receive it and report any problem within ' . $days . ' days of delivery.</p>
<h2>Sellers on the marketplace</h2>
<p>Some products are sold by partner pharmacies and sellers. They are responsible for the quality and legality of their products. SasthoBazar reviews sellers and products and helps resolve any problem with an order.</p>
<h2>Fair use</h2>
<p>You may not copy the website\'s content, disturb its operation, attempt unauthorised access or use it for any unlawful purpose.</p>
<h2>Liability</h2>
<p>We work to keep the information and service accurate and available, but we do not guarantee that the site will always be free of errors or interruptions. To the extent the law allows, our liability for an order is limited to the amount you paid for it.</p>
<h2>Changes and governing law</h2>
<p>We may update these terms; the latest version is always on this page. These terms are governed by the laws of Bangladesh.</p>
<h2>Contact us</h2>
<p>For any question about these terms, ' . $callEn . ' or write to us from the Contact page.</p>',
            'content_bn' => '
<p>আপনি স্বাস্থ্যবাজার ভিজিট করলে বা অর্ডার করলে এই শর্তাবলী প্রযোজ্য হবে। অনুগ্রহ করে মনোযোগ দিয়ে পড়ুন। ওয়েবসাইট ব্যবহার করলে আপনি এই শর্তগুলো মেনে নিচ্ছেন।</p>
<h2>আপনার অ্যাকাউন্ট</h2>
<ul>
<li>রেজিস্ট্রেশন বা অর্ডারের সময় সঠিক তথ্য দিন এবং পাসওয়ার্ড গোপন রাখুন।</li>
<li>আপনার অ্যাকাউন্ট থেকে করা অর্ডারের দায়িত্ব আপনার।</li>
<li>প্রতারণা, ভুয়া অর্ডার বা সেবার অপব্যবহার হলে আমরা অ্যাকাউন্ট স্থগিত করতে পারি।</li>
</ul>
<h2>পণ্য ও স্বাস্থ্য-সংক্রান্ত তথ্য</h2>
<p>স্বাস্থ্যবাজারে পণ্যের বিবরণ, নির্দেশনা ও ব্যবহারবিধি শুধু সাধারণ তথ্যের জন্য। এগুলো চিকিৎসক বা ফার্মাসিস্টের পরামর্শের বিকল্প নয়। সবসময় লেবেল পড়ুন এবং চিকিৎসকের নির্দেশনা মেনে চলুন।</p>
<h2>প্রেসক্রিপশনের ওষুধ</h2>
<ul>
<li>প্রেসক্রিপশন-প্রয়োজনীয় ওষুধ শুধু রেজিস্টার্ড চিকিৎসকের বৈধ প্রেসক্রিপশনের ভিত্তিতে দেওয়া হয়।</li>
<li>আমাদের ফার্মাসিস্ট আপনার সাথে যোগাযোগ করতে পারেন, প্রেসক্রিপশন অনুযায়ী পরিমাণ ঠিক করতে পারেন বা যাচাই করা না গেলে অর্ডার বাতিল করতে পারেন।</li>
<li>আপনি নিশ্চিত করছেন যে আপলোড করা প্রেসক্রিপশন আসল এবং তা আপনার বা যাঁর জন্য অর্ডার করছেন তাঁর।</li>
</ul>
<h2>অর্ডার ও দাম</h2>
<ul>
<li>স্টক এবং প্রয়োজনে প্রেসক্রিপশন যাচাইয়ের পরই অর্ডার নিশ্চিত হয়।</li>
<li>সব দাম বাংলাদেশি টাকায় (৳)। চেকআউটে দেখানো দাম ও ডেলিভারি চার্জই আপনাকে দিতে হবে।</li>
<li>দাম বা স্টকে ভুল ধরা পড়লে অর্ডার পাঠানোর আগে আপনাকে জানানো হবে এবং আপনি অর্ডার বাতিল করতে পারবেন।</li>
<li>কোনো অর্ডার সরবরাহ করা সম্ভব না হলে আমরা তা বাতিল করতে পারি; আগে পরিশোধ করা টাকা ফেরত দেওয়া হবে।</li>
</ul>
<h2>পেমেন্ট</h2>
<p>ক্যাশ অন ডেলিভারি অথবা চেকআউটে দেখানো অনলাইন পদ্ধতিতে পেমেন্ট করা যায়। ক্যাশ অন ডেলিভারিতে সর্বোচ্চ অর্ডারের সীমা ও সামান্য সার্ভিস চার্জ থাকতে পারে, যা অর্ডার নিশ্চিত করার আগেই দেখানো হয়।</p>
<h2>ডেলিভারি</h2>
<p>আমরা নিজস্ব টিম ও ডেলিভারি পার্টনারের মাধ্যমে সারা বাংলাদেশে ডেলিভারি দিই। ডেলিভারির সময় আনুমানিক; আবহাওয়া, ছুটি বা কুরিয়ারের কারণে পরিবর্তন হতে পারে। ডেলিভারি কর্মী যাতে যোগাযোগ করতে পারেন সেজন্য ফোন চালু রাখুন।</p>
<h2>রিটার্ন ও রিফান্ড</h2>
<p>রিটার্ন ও রিফান্ড আমাদের রিটার্ন ও রিফান্ড নীতি অনুযায়ী হবে। পার্সেল হাতে পেয়ে দেখে নিন এবং কোনো সমস্যা থাকলে ডেলিভারির ' . $bnDigits($days) . ' দিনের মধ্যে জানান।</p>
<h2>মার্কেটপ্লেসের বিক্রেতা</h2>
<p>কিছু পণ্য পার্টনার ফার্মেসি ও বিক্রেতারা বিক্রি করেন। তাঁদের পণ্যের মান ও বৈধতার দায়িত্ব তাঁদের। স্বাস্থ্যবাজার বিক্রেতা ও পণ্য যাচাই করে এবং অর্ডারে কোনো সমস্যা হলে সমাধানে সাহায্য করে।</p>
<h2>সঠিক ব্যবহার</h2>
<p>ওয়েবসাইটের কনটেন্ট কপি করা, কার্যক্রমে বিঘ্ন ঘটানো, অননুমোদিত প্রবেশের চেষ্টা বা কোনো বেআইনি কাজে ব্যবহার করা যাবে না।</p>
<h2>দায়বদ্ধতা</h2>
<p>আমরা তথ্য ও সেবা সঠিক ও সচল রাখতে চেষ্টা করি, তবে সাইট সবসময় ত্রুটিমুক্ত বা নিরবচ্ছিন্ন থাকবে এমন নিশ্চয়তা দিই না। আইন যতটুকু অনুমতি দেয়, কোনো অর্ডারে আমাদের দায় সেই অর্ডারে আপনার পরিশোধ করা টাকার মধ্যে সীমিত।</p>
<h2>পরিবর্তন ও প্রযোজ্য আইন</h2>
<p>আমরা এই শর্তাবলী হালনাগাদ করতে পারি; সর্বশেষ সংস্করণ সবসময় এই পেজে থাকবে। এই শর্তাবলী বাংলাদেশের আইন অনুযায়ী পরিচালিত হবে।</p>
<h2>যোগাযোগ</h2>
<p>শর্তাবলী নিয়ে কোনো প্রশ্ন থাকলে ' . $callBn . ' অথবা যোগাযোগ পেজ থেকে আমাদের লিখুন।</p>',
        ],

        /* ------------------------------------------------------------------ Returns */
        'return-refund-policy' => [
            'meta_title'          => 'Return & Refund Policy - Medicines & Health Products',
            'meta_title_bn'       => 'রিটার্ন ও রিফান্ড নীতি - ওষুধ ও স্বাস্থ্যপণ্য',
            'meta_description'    => 'Return a wrong, damaged or expired product within ' . $days . ' days of delivery. See which medicines and health products can be returned and how refunds are paid.',
            'meta_description_bn' => 'ভুল, ক্ষতিগ্রস্ত বা মেয়াদোত্তীর্ণ পণ্য ডেলিভারির ' . $bnDigits($days) . ' দিনের মধ্যে ফেরত দিন। কোন ওষুধ ও স্বাস্থ্যপণ্য ফেরত দেওয়া যায় এবং রিফান্ড কীভাবে দেওয়া হয় জানুন।',
            'content_en' => '
<p>We want you to be satisfied with every order. If something is not right, you can ask for a return within <strong>' . $days . ' days of delivery</strong>. Because medicines and health products affect safety, some items cannot be returned. Please read the rules below.</p>
<h2>When you can return a product</h2>
<ul>
<li>You received a <strong>wrong product</strong>, strength or quantity.</li>
<li>The product arrived <strong>damaged, broken or leaking</strong>.</li>
<li>The product is <strong>expired</strong> or close to expiry on arrival.</li>
<li>The seal is <strong>broken or tampered</strong> when you receive it.</li>
<li>A medical device is <strong>faulty</strong> or does not work.</li>
</ul>
<h2>Products that cannot be returned</h2>
<ul>
<li>Medicines that were delivered correctly and in good condition, including cut strips and opened packs.</li>
<li>Products that need cold storage, such as insulin and vaccines, once delivered.</li>
<li>Opened or used personal care, baby care and hygiene products.</li>
<li>Products without their original pack, label or invoice.</li>
</ul>
<h2>How to request a return</h2>
<ul>
<li>Open <strong>My Orders</strong> in your account, choose the order and select <strong>Return</strong>, or ' . $callEn . '.</li>
<li>Tell us the reason and add clear photos of the product, its pack and the batch and expiry details.</li>
<li>Keep the product unused, in its original pack, with the invoice.</li>
<li>Our team reviews the request and arranges a pickup or tells you how to send the product back.</li>
</ul>
<h2>Refunds</h2>
<ul>
<li>After the returned product is received and checked, the refund is approved.</li>
<li>Online payments are refunded to the method you paid with. Cash on delivery orders are refunded to your mobile wallet or bank account.</li>
<li>Refunds usually reach you within 7 to 10 working days after approval.</li>
<li>If the mistake was ours (wrong, damaged or expired product), the delivery charge is refunded too.</li>
</ul>
<h2>Cancelling an order</h2>
<p>You can cancel an order from your account before it is shipped. If you already paid online, the full amount is refunded.</p>
<h2>Check your parcel on delivery</h2>
<p>Please check the parcel in front of the delivery person where possible. If the box is damaged or the product is wrong, you may refuse it and inform us right away.</p>
<h2>Need help?</h2>
<p>For any question about a return or refund, ' . $callEn . ' or write to us from the Contact page with your order number.</p>',
            'content_bn' => '
<p>আমরা চাই আপনি প্রতিটি অর্ডারে সন্তুষ্ট থাকুন। কোনো সমস্যা হলে <strong>ডেলিভারির ' . $bnDigits($days) . ' দিনের মধ্যে</strong> রিটার্নের অনুরোধ করতে পারবেন। ওষুধ ও স্বাস্থ্যপণ্য নিরাপত্তার সাথে জড়িত বলে কিছু পণ্য ফেরত নেওয়া যায় না। অনুগ্রহ করে নিচের নিয়মগুলো পড়ুন।</p>
<h2>কখন পণ্য ফেরত দিতে পারবেন</h2>
<ul>
<li><strong>ভুল পণ্য</strong>, ভুল মাত্রা বা ভুল পরিমাণ পেলে।</li>
<li>পণ্য <strong>ক্ষতিগ্রস্ত, ভাঙা বা লিক</strong> অবস্থায় পৌঁছালে।</li>
<li>পণ্য <strong>মেয়াদোত্তীর্ণ</strong> বা পৌঁছানোর সময় মেয়াদ প্রায় শেষ হলে।</li>
<li>হাতে পাওয়ার সময় সিল <strong>ভাঙা বা খোলা</strong> থাকলে।</li>
<li>মেডিকেল ডিভাইস <strong>ত্রুটিপূর্ণ</strong> হলে বা কাজ না করলে।</li>
</ul>
<h2>যে পণ্য ফেরত নেওয়া হয় না</h2>
<ul>
<li>সঠিকভাবে ও ভালো অবস্থায় ডেলিভারি হওয়া ওষুধ, কাটা স্ট্রিপ ও খোলা প্যাকসহ।</li>
<li>ঠান্ডায় সংরক্ষণ করতে হয় এমন পণ্য, যেমন ইনসুলিন ও ভ্যাকসিন, ডেলিভারির পর।</li>
<li>খোলা বা ব্যবহৃত পার্সোনাল কেয়ার, বেবি কেয়ার ও হাইজিন পণ্য।</li>
<li>মূল প্যাক, লেবেল বা ইনভয়েস ছাড়া পণ্য।</li>
</ul>
<h2>রিটার্নের অনুরোধ কীভাবে করবেন</h2>
<ul>
<li>অ্যাকাউন্টের <strong>আমার অর্ডার</strong> থেকে অর্ডারটি খুলে <strong>রিটার্ন</strong> বেছে নিন, অথবা ' . $callBn . '।</li>
<li>কারণ লিখুন এবং পণ্য, প্যাক এবং ব্যাচ ও মেয়াদের পরিষ্কার ছবি দিন।</li>
<li>পণ্যটি অব্যবহৃত অবস্থায়, মূল প্যাকে, ইনভয়েসসহ রাখুন।</li>
<li>আমাদের টিম অনুরোধ যাচাই করে পণ্য সংগ্রহের ব্যবস্থা করবে অথবা কীভাবে ফেরত পাঠাবেন তা জানাবে।</li>
</ul>
<h2>রিফান্ড</h2>
<ul>
<li>ফেরত আসা পণ্য হাতে পেয়ে যাচাইয়ের পর রিফান্ড অনুমোদন করা হয়।</li>
<li>অনলাইন পেমেন্টের টাকা যে মাধ্যমে পরিশোধ করেছেন সেখানেই ফেরত যায়। ক্যাশ অন ডেলিভারির অর্ডারের টাকা আপনার মোবাইল ওয়ালেট বা ব্যাংক অ্যাকাউন্টে ফেরত দেওয়া হয়।</li>
<li>অনুমোদনের পর সাধারণত ৭ থেকে ১০ কর্মদিবসের মধ্যে রিফান্ড পৌঁছায়।</li>
<li>ভুল আমাদের হলে (ভুল, ক্ষতিগ্রস্ত বা মেয়াদোত্তীর্ণ পণ্য) ডেলিভারি চার্জও ফেরত দেওয়া হয়।</li>
</ul>
<h2>অর্ডার বাতিল</h2>
<p>পণ্য পাঠানোর আগে অ্যাকাউন্ট থেকে অর্ডার বাতিল করতে পারবেন। অনলাইনে পেমেন্ট করে থাকলে পুরো টাকা ফেরত দেওয়া হবে।</p>
<h2>ডেলিভারির সময় পার্সেল দেখে নিন</h2>
<p>সম্ভব হলে ডেলিভারি কর্মীর সামনেই পার্সেল দেখে নিন। বক্স ক্ষতিগ্রস্ত হলে বা পণ্য ভুল হলে তা গ্রহণ না করে সাথে সাথে আমাদের জানাতে পারেন।</p>
<h2>সাহায্য দরকার?</h2>
<p>রিটার্ন বা রিফান্ড নিয়ে যেকোনো প্রশ্নে ' . $callBn . ' অথবা অর্ডার নম্বরসহ যোগাযোগ পেজ থেকে আমাদের লিখুন।</p>',
        ],

        /* ------------------------------------------------------------------ Contact */
        'contact-us' => [
            'meta_title'          => 'Contact Us - Hotline & Customer Support',
            'meta_title_bn'       => 'যোগাযোগ - হটলাইন ও কাস্টমার সাপোর্ট',
            'meta_description'    => 'Contact SasthoBazar for help with an order, prescription, delivery, return or refund. Call our hotline or send us a message and our team will get back to you.',
            'meta_description_bn' => 'অর্ডার, প্রেসক্রিপশন, ডেলিভারি, রিটার্ন বা রিফান্ড নিয়ে সাহায্যের জন্য স্বাস্থ্যবাজারে যোগাযোগ করুন। হটলাইনে কল করুন বা বার্তা পাঠান, আমাদের টিম উত্তর দেবে।',
            'content_en' => '
<p>We are here to help with your orders, prescriptions, deliveries, returns and refunds. ' . ($phone !== '' ? 'Call our hotline <strong>' . $phone . '</strong> or send' : 'Send') . ' us a message with the form on this page and our team will get back to you.</p>
<h2>To get help faster</h2>
<ul>
<li>Keep your <strong>order number</strong> ready when you call or write.</li>
<li>For a damaged or wrong product, add a clear photo of the product and its pack.</li>
<li>To check where your order is, use the <strong>Track Order</strong> page with your order number and phone number.</li>
</ul>
<h2>What we can help with</h2>
<ul>
<li>Placing an order or ordering by prescription</li>
<li>Delivery time and delivery charge for your area</li>
<li>Payment, returns and refunds</li>
<li>Selling your products on SasthoBazar</li>
</ul>',
            'content_bn' => '
<p>অর্ডার, প্রেসক্রিপশন, ডেলিভারি, রিটার্ন ও রিফান্ড নিয়ে আমরা আপনাকে সাহায্য করতে প্রস্তুত। ' . ($phone !== '' ? 'আমাদের হটলাইন <strong>' . $bnDigits($phone) . '</strong> নম্বরে কল করুন অথবা' : '') . ' এই পেজের ফর্ম থেকে বার্তা পাঠান, আমাদের টিম আপনার সাথে যোগাযোগ করবে।</p>
<h2>দ্রুত সাহায্য পেতে</h2>
<ul>
<li>কল করার বা লেখার সময় <strong>অর্ডার নম্বর</strong> হাতের কাছে রাখুন।</li>
<li>ক্ষতিগ্রস্ত বা ভুল পণ্যের ক্ষেত্রে পণ্য ও প্যাকের পরিষ্কার ছবি দিন।</li>
<li>অর্ডার কোথায় আছে জানতে অর্ডার নম্বর ও ফোন নম্বর দিয়ে <strong>অর্ডার ট্র্যাক</strong> পেজ ব্যবহার করুন।</li>
</ul>
<h2>যে বিষয়ে সাহায্য করতে পারি</h2>
<ul>
<li>অর্ডার করা বা প্রেসক্রিপশন দিয়ে অর্ডার</li>
<li>আপনার এলাকার ডেলিভারির সময় ও চার্জ</li>
<li>পেমেন্ট, রিটার্ন ও রিফান্ড</li>
<li>স্বাস্থ্যবাজারে আপনার পণ্য বিক্রি</li>
</ul>',
        ],
    ];

    $find = $pdo->prepare('SELECT id, content_en, content_bn FROM pages WHERE slug = :s LIMIT 1');
    $save = $pdo->prepare('UPDATE pages SET content_en = :ce, content_bn = :cb, meta_title = :mt, meta_title_bn = :mtb,
                                  meta_description = :md, meta_description_bn = :mdb, updated_at = NOW() WHERE id = :id');
    foreach ($pages as $slug => $p) {
        $find->execute(['s' => $slug]);
        $row = $find->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            continue;
        }
        $len = max(mb_strlen(trim(strip_tags((string) $row['content_en']))), mb_strlen(trim(strip_tags((string) $row['content_bn']))));
        if ($len >= 150) {
            continue; // the admin already wrote this page
        }
        $save->execute([
            'ce' => Html::clean(trim($p['content_en'])), 'cb' => Html::clean(trim($p['content_bn'])),
            'mt' => $p['meta_title'], 'mtb' => $p['meta_title_bn'],
            'md' => $p['meta_description'], 'mdb' => $p['meta_description_bn'], 'id' => (int) $row['id'],
        ]);
    }
};
