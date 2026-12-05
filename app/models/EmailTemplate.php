<?php
declare(strict_types=1);

/**
 * Automatic emails whose subject + text the super admin writes (Admin → Settings → Email templates).
 * Text is plain (line breaks kept) with placeholders such as {name}, {order_no}; {items} becomes the product
 * table and {button} the main link button. Each template has a Bangla and an English version; the recipient's
 * language picks one. Whether an email is sent at all is switched in Settings → Notifications.
 * No row for an event (e.g. before the migration ran) = the built-in email is used.
 */
final class EmailTemplate
{
    /**
     * event => [vars (placeholders shown to the editor), default subject en/bn, default body en/bn, button en/bn]
     */
    public const DEFAULTS = [
        'welcome_customer' => [
            'vars'    => ['name', 'phone', 'email', 'shop', 'button'],
            'subject' => ['Welcome to {shop}, {name}!', '{shop}-এ স্বাগতম, {name}!'],
            'body'    => ["Hello {name},\n\nThank you for creating your {shop} account. You can now order genuine medicines and health products, upload prescriptions and track every order from your account.\n\nYour login: {phone}\n\n{button}\n\nStay healthy,\nTeam {shop}",
                          "প্রিয় {name},\n\n{shop}-এ অ্যাকাউন্ট খোলার জন্য ধন্যবাদ। এখন থেকে আপনি আসল ওষুধ ও স্বাস্থ্যপণ্য অর্ডার করতে, প্রেসক্রিপশন আপলোড করতে এবং প্রতিটি অর্ডার ট্র্যাক করতে পারবেন।\n\nআপনার লগইন: {phone}\n\n{button}\n\nসুস্থ থাকুন,\nটিম {shop}"],
            'button'  => ['Go to my account', 'আমার অ্যাকাউন্টে যান'],
        ],
        'welcome_vendor' => [
            'vars'    => ['name', 'shop_name', 'phone', 'status', 'shop', 'button'],
            'subject' => ['Welcome to {shop}, {shop_name}!', '{shop}-এ স্বাগতম, {shop_name}!'],
            'body'    => ["Hello {name},\n\nCongratulations - your seller account \"{shop_name}\" has been created on {shop}.\nStatus: {status}\n\nLog in to the vendor panel with {phone} to add products, see orders and request payouts. Please add your bank / mobile banking details in the shop profile before your first payout.\n\n{button}\n\nTeam {shop}",
                          "প্রিয় {name},\n\nঅভিনন্দন - {shop}-এ আপনার বিক্রেতা অ্যাকাউন্ট \"{shop_name}\" তৈরি হয়েছে।\nঅবস্থা: {status}\n\n{phone} দিয়ে ভেন্ডর প্যানেলে লগইন করে পণ্য যোগ করুন, অর্ডার দেখুন ও পেআউটের অনুরোধ করুন। প্রথম পেআউটের আগে শপ প্রোফাইলে ব্যাংক / মোবাইল ব্যাংকিং তথ্য দিন।\n\n{button}\n\nটিম {shop}"],
            'button'  => ['Open vendor panel', 'ভেন্ডর প্যানেলে যান'],
        ],
        'welcome_employee' => [
            'vars'    => ['name', 'email', 'phone', 'role', 'added_by', 'shop', 'button'],
            'subject' => ['Your {shop} staff account is ready', '{shop}-এ আপনার স্টাফ অ্যাকাউন্ট তৈরি হয়েছে'],
            'body'    => ["Hello {name},\n\n{added_by} has added you to the {shop} team.\nYour role: <b>{role}</b>\n\nLog in to the admin panel with your email address <b>{email}</b> and the password you were given. For your safety, please change the password after your first login (Profile → Change password).\n\n{button}\n\nIf you did not expect this email, please tell us.\n\nTeam {shop}",
                          "প্রিয় {name},\n\n{added_by} আপনাকে {shop}-এর টিমে যুক্ত করেছেন।\nআপনার ভূমিকা: <b>{role}</b>\n\nআপনার ইমেইল <b>{email}</b> ও আপনাকে দেওয়া পাসওয়ার্ড দিয়ে অ্যাডমিন প্যানেলে লগইন করুন। নিরাপত্তার জন্য প্রথম লগইনের পর পাসওয়ার্ড বদলে নিন (প্রোফাইল → পাসওয়ার্ড পরিবর্তন)।\n\n{button}\n\nএই ইমেইল আশা না করে থাকলে আমাদের জানান।\n\nটিম {shop}"],
            'button'  => ['Log in to admin panel', 'অ্যাডমিন প্যানেলে লগইন'],
        ],
        'order_placed' => [
            'vars'    => ['name', 'order_no', 'total', 'payment_method', 'progress', 'items', 'summary', 'delivery', 'address', 'shop', 'button'],
            'subject' => ['Thank you for your order {order_no} 🎉', 'আপনার অর্ডার {order_no} এর জন্য ধন্যবাদ 🎉'],
            'body'    => ["Hello {name},\n\nThank you for shopping with {shop}! We have received your order {order_no} and will confirm it shortly.\n{progress}\n{items}\n{summary}\n{delivery}\n{button}\n\nWe will email you again when your order is on the way.\n\nStay healthy,\nTeam {shop}",
                          "প্রিয় {name},\n\n{shop}-এ কেনাকাটার জন্য ধন্যবাদ! আপনার অর্ডার {order_no} আমরা পেয়েছি, শিগগিরই কনফার্ম করা হবে।\n{progress}\n{items}\n{summary}\n{delivery}\n{button}\n\nঅর্ডার রওনা হলে আমরা আবার ইমেইল করব।\n\nসুস্থ থাকুন,\nটিম {shop}"],
            'button'  => ['View my order', 'অর্ডার দেখুন'],
        ],
        'order_confirmed'  => ['vars' => ['name', 'order_no', 'total', 'status', 'note', 'progress', 'items', 'summary', 'delivery', 'shop', 'button'], 'subject' => ['Order {order_no} confirmed ✅', 'অর্ডার {order_no} কনফার্ম হয়েছে ✅'],
            'body' => ["Hello {name},\n\nGood news - your order {order_no} is confirmed and is being prepared.\n{note}\n{progress}\n{summary}\n{button}\n\nTeam {shop}", "প্রিয় {name},\n\nসুখবর - আপনার অর্ডার {order_no} কনফার্ম হয়েছে এবং প্রস্তুত করা হচ্ছে।\n{note}\n{progress}\n{summary}\n{button}\n\nটিম {shop}"],
            'button' => ['View my order', 'অর্ডার দেখুন']],
        'order_shipped'    => ['vars' => ['name', 'order_no', 'total', 'status', 'note', 'progress', 'items', 'summary', 'delivery', 'shop', 'button'], 'subject' => ['Order {order_no} is on the way 🚚', 'অর্ডার {order_no} রওনা হয়েছে 🚚'],
            'body' => ["Hello {name},\n\nGood news - your order {order_no} is on the way ({status}). The delivery person will call you before delivery.\n{note}\n{progress}\n{items}\n{summary}\n{delivery}\n{button}\n\nTeam {shop}", "প্রিয় {name},\n\nসুখবর - আপনার অর্ডার {order_no} রওনা হয়েছে ({status})। ডেলিভারির আগে ডেলিভারিম্যান আপনাকে কল করবেন।\n{note}\n{progress}\n{items}\n{summary}\n{delivery}\n{button}\n\nটিম {shop}"],
            'button' => ['Track my order', 'অর্ডার ট্র্যাক করুন']],
        'order_delivered'  => ['vars' => ['name', 'order_no', 'total', 'status', 'note', 'progress', 'items', 'summary', 'delivery', 'shop', 'button'], 'subject' => ['Order {order_no} delivered 🏠', 'অর্ডার {order_no} ডেলিভারি হয়েছে 🏠'],
            'body' => ["Hello {name},\n\nYour order {order_no} has been delivered. Thank you for shopping with {shop}!\n{progress}\n⭐ Please tell other customers what you think - a short review of the products helps a lot.\n{button}\n\nStay healthy,\nTeam {shop}", "প্রিয় {name},\n\nআপনার অর্ডার {order_no} ডেলিভারি হয়েছে। {shop}-এ কেনাকাটার জন্য ধন্যবাদ!\n{progress}\n⭐ পণ্যগুলো কেমন লাগল? একটি ছোট রিভিউ অন্য গ্রাহকদের অনেক সাহায্য করে।\n{button}\n\nসুস্থ থাকুন,\nটিম {shop}"],
            'button' => ['Write a review', 'রিভিউ দিন']],
        'order_cancelled'  => ['vars' => ['name', 'order_no', 'total', 'status', 'note', 'progress', 'items', 'summary', 'delivery', 'shop', 'button'], 'subject' => ['Order {order_no} cancelled', 'অর্ডার {order_no} বাতিল হয়েছে'],
            'body' => ["Hello {name},\n\nYour order {order_no} has been cancelled.\n{note}\n{progress}\n{items}\nIf you paid online, the money will be sent back to you. Questions? Call or WhatsApp us - the buttons are below.\n{button}\n\nTeam {shop}", "প্রিয় {name},\n\nআপনার অর্ডার {order_no} বাতিল হয়েছে।\n{note}\n{progress}\n{items}\nঅনলাইনে পেমেন্ট করে থাকলে টাকা ফেরত পাঠানো হবে। কোনো প্রশ্ন থাকলে নিচের বাটন থেকে কল বা WhatsApp করুন।\n{button}\n\nটিম {shop}"],
            'button' => ['View my order', 'অর্ডার দেখুন']],
        'vendor_new_order' => [
            'vars'    => ['name', 'shop_name', 'order_no', 'main_order_no', 'total', 'earning', 'payment_method', 'items', 'summary', 'delivery', 'address', 'shop', 'button'],
            'subject' => ['🛒 Sold - pack now: order {order_no} ({total})', '🛒 বিক্রি হয়েছে - প্যাক করুন: অর্ডার {order_no} ({total})'],
            'body'    => ["Hello {name},\n\nGood news - a customer bought these products from <b>{shop_name}</b>.\nYour order number: <b>{order_no}</b> (main order {main_order_no})\n{items}\n{summary}\n{delivery}\n<b>What to do now:</b>\n1. Wait for the confirmation email from {shop} (prescription and payment are checked first).\n2. Pack the products well and print the packing slip from the vendor panel.\n3. Keep the parcel ready for pickup.\n{button}\nOnly your own products are listed here - other sellers in the same order get their own email.\n\nTeam {shop}",
                          "প্রিয় {name},\n\nসুখবর - একজন গ্রাহক <b>{shop_name}</b> থেকে এই পণ্যগুলো কিনেছেন।\nআপনার অর্ডার নম্বর: <b>{order_no}</b> (মূল অর্ডার {main_order_no})\n{items}\n{summary}\n{delivery}\n<b>এখন যা করবেন:</b>\n১. {shop} থেকে কনফার্মেশন ইমেইলের অপেক্ষা করুন (প্রেসক্রিপশন ও পেমেন্ট আগে যাচাই হয়)।\n২. পণ্যগুলো ভালোভাবে প্যাক করুন এবং ভেন্ডর প্যানেল থেকে প্যাকিং স্লিপ প্রিন্ট করুন।\n৩. পার্সেল পিকআপের জন্য প্রস্তুত রাখুন।\n{button}\nএখানে শুধু আপনার পণ্য দেখানো হয়েছে - একই অর্ডারের অন্য বিক্রেতারা আলাদা ইমেইল পান।\n\nটিম {shop}"],
            'button'  => ['Open in vendor panel', 'ভেন্ডর প্যানেলে দেখুন'],
        ],
        'vendor_order_update' => [
            'vars'    => ['name', 'shop_name', 'order_no', 'main_order_no', 'status', 'action', 'note', 'total', 'earning', 'items', 'summary', 'delivery', 'shop', 'button'],
            'subject' => ['Order {order_no}: {status}', 'অর্ডার {order_no}: {status}'],
            'body'    => ["Hello {name},\n\nYour order <b>{order_no}</b> ({shop_name}) is now: <b>{status}</b>\n{action}\n{note}\n{items}\n{summary}\n{delivery}\n{button}\n\nTeam {shop}",
                          "প্রিয় {name},\n\nআপনার অর্ডার <b>{order_no}</b> ({shop_name}) এখন: <b>{status}</b>\n{action}\n{note}\n{items}\n{summary}\n{delivery}\n{button}\n\nটিম {shop}"],
            'button'  => ['Open in vendor panel', 'ভেন্ডর প্যানেলে দেখুন'],
        ],
        'admin_new_order' => [
            'vars'    => ['name', 'order_no', 'total', 'payment_method', 'customer', 'items', 'summary', 'delivery', 'actions', 'address', 'shop', 'button'],
            'subject' => ['🛒 New order {order_no} - {total}', '🛒 নতুন অর্ডার {order_no} - {total}'],
            'body'    => ["{name} placed order {order_no}.\n{customer}\n{items}\n{summary}\n{delivery}\n{actions}", "{name} অর্ডার {order_no} দিয়েছেন।\n{customer}\n{items}\n{summary}\n{delivery}\n{actions}"],
            'button'  => ['Open in admin', 'অ্যাডমিনে দেখুন'],
        ],
        'vendor_status' => [
            'vars'    => ['name', 'shop_name', 'status', 'note', 'shop', 'button'],
            'subject' => ['{shop_name}: {status}', '{shop_name}: {status}'],
            'body'    => ["Hello {name},\n\nThe status of your shop {shop_name} is now: {status}.\n{note}\n\n{button}\n\nTeam {shop}", "প্রিয় {name},\n\nআপনার শপ {shop_name}-এর অবস্থা এখন: {status}।\n{note}\n\n{button}\n\nটিম {shop}"],
            'button'  => ['Open vendor panel', 'ভেন্ডর প্যানেলে যান'],
        ],
        'contact_confirmation' => [
            'vars'    => ['name', 'ref', 'message', 'phone', 'shop'],
            'subject' => ['We received your message ({ref}) - {shop}', 'আপনার বার্তা পেয়েছি ({ref}) - {shop}'],
            'body'    => ["Hello {name},\n\nThank you for contacting {shop}. We have received your message and will reply as soon as possible.\nReference: {ref}\n\nYour message:\n{message}\n\nUrgent? Call us: {phone}\n\nTeam {shop}", "প্রিয় {name},\n\n{shop}-এর সাথে যোগাযোগের জন্য ধন্যবাদ। আপনার বার্তা আমরা পেয়েছি, যত দ্রুত সম্ভব উত্তর দেব।\nরেফারেন্স: {ref}\n\nআপনার বার্তা:\n{message}\n\nজরুরি হলে কল করুন: {phone}\n\nটিম {shop}"],
            'button'  => ['', ''],
        ],
    ];
    /** Placeholders filled with HTML (everything else is escaped text). */
    private const HTML_VARS = ['items', 'button', 'summary', 'progress', 'delivery', 'customer', 'actions', 'action'];

    /**
     * md5 of the earlier default texts (en, bn). A saved template still equal to one of them was never edited,
     * so it is upgraded to the new default (with the new blocks) automatically. Edited texts are never touched.
     */
    private const LEGACY = [
        'order_placed' => ['86a6929aa67e127751011f559ca9e64b', '126650bd04ca0ab007eebe644bfcd43b'],
        'order_confirmed' => ['7cfe5dd193cad8c9074243b50507c373', '72dabb5024b456e8377c2ea49e47c89f'],
        'order_shipped' => [['c7c71b04265fd72a0afd1aaf803abc6f', 'ec2ae01edb875276fd31ce65b5dd4a37'], ['4afc7b80e74f7bb59e07f465cb61fc38', 'd24dac21b3fcb6a506dbd4c953411502']],
        'order_delivered' => ['b6984899b24dc380375eaa0dda8224da', '08ad19d9be89cc35b53009c5f9ecd52c'],
        'order_cancelled' => [['262ab1e9d8140ad0637335dcfea6063b', 'fdc40dbf66d576671be3d74602e2ed81'], ['2556f03d4209bd9b0e032a2790963438', 'a9b6777fe3829abe4c63de1586f0b364']],
        'vendor_new_order' => [['15e7f0945cf63f95f374387aa9e13b85', 'b5eaf34b7a64ff5c8d9ce63ae582687a'], ['74ced6456b973e2d3c046002e4f53079', '7710e5e6686f85b70e7dda20078e1444']],
        'admin_new_order' => ['d06e5ab3088b6053fded1541f0fca886', '6d01d1761a436e7cb2059c4913791fa3'],
    ];

    private static ?array $rows = null;

    private static function db(): Database
    {
        return Database::getInstance();
    }

    /** All saved templates keyed by event (empty when the table does not exist yet). */
    public static function all(): array
    {
        if (self::$rows === null) {
            try {
                self::$rows = array_column(self::db()->fetchAll('SELECT * FROM email_templates'), null, 'event_key');
                foreach (self::LEGACY as $key => $old) {
                    $r = self::$rows[$key] ?? null;
                    $pairs = is_array($old[0]) ? $old : [$old];
                    if ($r && in_array([md5((string) $r['body_en']), md5((string) $r['body_bn'])], $pairs, true)) {
                        $row = self::defaultRow($key);
                        self::db()->update('email_templates', $row, 'event_key = :k', ['k' => $key]);
                        self::$rows[$key] = $row + $r;
                    }
                }
            } catch (Throwable) {
                self::$rows = [];
            }
        }
        return self::$rows;
    }

    public static function get(string $event): ?array
    {
        return self::all()[$event] ?? null;
    }

    public static function flush(): void
    {
        self::$rows = null;
    }

    /** Insert the default text for every event that has no row yet (migration). */
    public static function seed(): int
    {
        $n = 0;
        foreach (self::DEFAULTS as $key => $d) {
            if (!self::db()->fetchColumn('SELECT 1 FROM email_templates WHERE event_key = :k', ['k' => $key])) {
                self::db()->insert('email_templates', self::defaultRow($key) + ['event_key' => $key]);
                $n++;
            }
        }
        self::flush();
        return $n;
    }

    public static function defaultRow(string $key): array
    {
        $d = self::DEFAULTS[$key];
        return ['subject_en' => $d['subject'][0], 'subject_bn' => $d['subject'][1], 'body_en' => $d['body'][0], 'body_bn' => $d['body'][1],
                'button_en' => $d['button'][0], 'button_bn' => $d['button'][1]];
    }

    /**
     * Subject + HTML body for an event, or null when there is no template (the caller then uses its built-in email).
     * $vars: placeholder => value (plain text; 'items' = HTML table, 'link' = URL of {button}). $lang 'bn' | 'en'.
     * @return array{0: string, 1: string}|null
     */
    public static function compose(string $event, array $vars, ?string $lang = null): ?array
    {
        $t = self::get($event);
        if (!$t || !isset(self::DEFAULTS[$event])) {
            return null;
        }
        $l = ($lang ?: lang()) === 'en' ? 'en' : 'bn';
        $pick = static fn(string $f) => trim((string) ($t[$f . '_' . $l] ?? '')) !== '' ? (string) $t[$f . '_' . $l] : (string) ($t[$f . '_' . ($l === 'en' ? 'bn' : 'en')] ?? '');
        if (isset($vars['_build']) && is_callable($vars['_build'])) { // order blocks, built in the email's language
            $vars += (array) Helpers::withLang($l, $vars['_build']);
        }
        unset($vars['_build']);
        $vars += ['shop' => Helpers::transIn('app_name', $l)]; // in the email's language, not the sender's screen language
        $esc = static fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
        $text = [];
        foreach ($vars as $k => $v) {
            if (!in_array($k, self::HTML_VARS, true) && is_scalar($v)) {
                $text['{' . $k . '}'] = (string) $v;
            }
        }
        $subject = trim(preg_replace('/\{[a-z_]+\}/', '', strtr($pick('subject'), $text)) ?? '');
        // body: escape the admin's text, keep line breaks, then put the values in
        $html = nl2br($esc($pick('body')));
        $html = str_replace(['&lt;b&gt;', '&lt;/b&gt;'], ['<b>', '</b>'], $html); // simple bold is allowed in the text
        $repl = [];
        foreach ($text as $ph => $v) {
            $repl[$esc($ph)] = nl2br($esc($v));
        }
        foreach (self::HTML_VARS as $hv) {
            if ($hv !== 'button') {
                $repl['{' . $hv . '}'] = (string) ($vars[$hv] ?? '');
            }
        }
        $label = $pick('button');
        $repl['{button}'] = !empty($vars['link']) && $label !== ''
            ? EmailBlocks::buttons([[$label . ' →', Helpers::absoluteUrl((string) $vars['link']), true]])
            : '';
        $html = strtr($html, $repl);
        $html = preg_replace('#<br />\s*(<table|<div style="margin)#', '$1', $html) ?? $html;
        $html = preg_replace('#(</table>)\s*<br />#', '$1', $html) ?? $html;
        $html = preg_replace('/\{[a-z_]+\}/', '', $html) ?? $html;              // unknown placeholders disappear
        $html = preg_replace('/(<br \/>\s*){3,}/', '<br /><br />', $html) ?? $html; // empty {note} etc. leave no big gaps
        return [$subject !== '' ? $subject : __('app_name'), '<div style="font-size:15px;line-height:1.6">' . $html . '</div>'];
    }

    /** Product table used for {items} (photo, quantity × price, line total). $rows: product_id?, product_name, variant_name, quantity, line_total */
    public static function itemsTable(array $rows): string
    {
        return EmailBlocks::items($rows);
    }

    /** Example values for the preview / test email. */
    public static function sample(string $event): array
    {
        $bn = lang() !== 'en';
        $items = [
            ['product_id' => 0, 'product_name' => 'Napa Extra 500 mg', 'variant_name' => $bn ? '১ পাতা (১০টি)' : 'Strip of 10', 'quantity' => 2, 'unit_price' => 25, 'mrp' => 28, 'line_total' => 50],
            ['product_id' => 0, 'product_name' => 'Omron Digital Thermometer MC-246', 'variant_name' => null, 'quantity' => 1, 'unit_price' => 399, 'mrp' => 450, 'line_total' => 399],
        ];
        $order = [
            'id' => 0, 'order_no' => 'SB2612010001', 'customer_name' => $bn ? 'রহিম উদ্দিন' : 'Rahim Uddin', 'customer_phone' => '01700000000',
            'customer_email' => 'customer@example.com', 'is_guest' => 0, 'shipping_name' => $bn ? 'রহিম উদ্দিন' : 'Rahim Uddin',
            'shipping_phone' => '01700000000', 'shipping_address' => $bn ? 'বাড়ি ১, রোড ২, ধানমন্ডি, ঢাকা' : 'House 1, Road 2, Dhanmondi, Dhaka', 'postcode' => '1209',
            'delivery_option' => 'standard', 'customer_note' => '', 'subtotal' => 449, 'discount_total' => 20, 'coupon_code' => 'SAVE20',
            'shipping_total' => 60, 'cod_charge' => 4.89, 'vat_total' => 0, 'grand_total' => 493.89, 'payment_method' => 'cod', 'payment_status' => 'unpaid',
            'status' => in_array($event, ['order_shipped', 'order_delivered', 'order_cancelled', 'order_confirmed'], true)
                ? ['order_shipped' => 'shipped', 'order_delivered' => 'delivered', 'order_cancelled' => 'cancelled', 'order_confirmed' => 'confirmed'][$event] : 'pending',
        ];
        return [
            'name' => lang() === 'en' ? 'Rahim Uddin' : 'রহিম উদ্দিন', 'phone' => '01700000000', 'email' => 'customer@example.com',
            'shop_name' => lang() === 'en' ? 'Example Pharmacy' : 'উদাহরণ ফার্মেসি', 'status' => $event === 'vendor_order_update' ? __('os_confirmed') : __('vs_approved'),
            'order_no' => str_starts_with($event, 'vendor_') ? 'SB2612010001-1' : 'SB2612010001', 'total' => money(493.89), 'payment_method' => __('pm_cod'),
            'address' => lang() === 'en' ? 'House 1, Road 2, Dhanmondi, Dhaka' : 'বাড়ি ১, রোড ২, ধানমন্ডি, ঢাকা',
            'note' => '', 'ref' => 'CM00001', 'message' => lang() === 'en' ? 'Do you have this medicine in stock?' : 'এই ওষুধটি কি স্টকে আছে?',
            'main_order_no' => 'SB2612010001', 'earning' => money(404.10),
            'action' => str_starts_with($event, 'vendor_') ? EmailBlocks::sellerAction('confirmed', money(404.10)) : '',
            '_build' => str_starts_with($event, 'vendor_')
                ? static fn() => ['items' => EmailBlocks::items($items), 'delivery' => EmailBlocks::delivery($order), 'summary' => EmailBlocks::sellerSummary($order,
                    ['subtotal' => 449, 'discount_total' => 0, 'commission_amount' => 44.90, 'vendor_earning' => 404.10, 'grand_total' => 449])]
                : static fn() => EmailBlocks::forOrder($order, $items, $event !== 'admin_new_order'),
            'link' => url('/'),
        ];
    }
}
