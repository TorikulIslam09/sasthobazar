<?php
declare(strict_types=1);

/**
 * Free shop assistant (no AI, no API key, no cost): understands keywords, numbers and order numbers, in Bangla
 * and English, and answers from live shop data through the same tools the AI uses (AiTools).
 *
 *   product name             -> top 5 products with live price / stock / link; reply "2" -> details of the 2nd
 *   order number (SB...)     -> status (needs the mobile on the order; WhatsApp number / logged-in account count)
 *   "delivery" + area        -> delivery charge and time to that district
 *   "order" / "buy"          -> website: how to order + checkout link; WhatsApp: a staff member takes the order
 *   "staff", complaint, refund, cancel, return -> hand over to staff
 *   Settings → AI Chat → "Quick answers": the shop's own keyword = answer lines, checked first
 * State per chat (ai_conversations.bot_state): waiting step, order number, last product list, language.
 */
final class RuleBot
{
    private const STAFF = ['staff', 'human', 'agent', 'person', 'manager', 'call me', 'complain', 'complaint', 'refund', 'cancel', 'problem',
        'মানুষ', 'প্রতিনিধি', 'স্টাফ', 'কথা বল', 'অভিযোগ', 'রিফান্ড', 'বাতিল', 'সমস্যা', 'কল দিন', 'কল করুন'];
    private const TRACK = ['track', 'where is my order', 'my order', 'order status', 'delivery status', 'ট্র্যাক', 'ট্রাক', 'অর্ডার কোথায়', 'অর্ডারের অবস্থা', 'আমার অর্ডার', 'order kothay', 'order koi'];
    private const ORDER = ['i want to order', 'want to order', 'place order', 'how to order', 'buy', 'purchase', 'অর্ডার করতে', 'অর্ডার দিতে', 'অর্ডার করব', 'কিনতে', 'কিনব', 'order korte', 'order dite', 'kinte'];
    private const DELIVERY = ['delivery', 'shipping', 'courier', 'ডেলিভারি', 'ডেলিভারী', 'চার্জ', 'কুরিয়ার', 'পৌঁছাতে', 'koto din', 'charge'];
    private const CONTACT = ['contact', 'hotline', 'phone number', 'address', 'location', 'যোগাযোগ', 'হটলাইন', 'ঠিকানা', 'নম্বর'];
    private const PAYMENT = ['payment', 'bkash', 'nagad', 'rocket', 'cash on delivery', 'cod', 'card', 'পেমেন্ট', 'বিকাশ', 'নগদ', 'ক্যাশ অন'];
    private const RETURN = ['return', 'exchange', 'রিটার্ন', 'ফেরত', 'বদল'];
    private const HELLO = ['hi', 'hello', 'hey', 'menu', 'help', 'start', 'salam', 'assalamu', 'হাই', 'হ্যালো', 'হেলো', 'সালাম', 'আসসালামু', 'মেনু', 'সাহায্য'];
    private const THANKS = ['thanks', 'thank you', 'thx', 'ok thanks', 'ধন্যবাদ', 'শুকরিয়া', 'dhonnobad'];
    private const FIND = ['find a medicine', 'find medicine', 'search', 'ওষুধ খুঁজুন', 'খুঁজুন', 'খুঁজব'];
    /** Words dropped from a product search ("napa er dam koto?" -> "napa"). */
    private const STOP = ['price', 'prices', 'cost', 'how much', 'is', 'the', 'a', 'an', 'of', 'for', 'do', 'you', 'have', 'available', 'need', 'want', 'i', 'me',
        'please', 'pls', 'plz', 'medicine', 'tablet', 'tablets', 'dam', 'koto', 'ache', 'ase', 'achhe', 'er', 'chai', 'lagbe', 'den', 'din', 'kot',
        'দাম', 'কত', 'আছে', 'এর', 'চাই', 'লাগবে', 'দিন', 'দেন', 'ওষুধ', 'ঔষধ', 'টাকা', 'কি', 'কী', 'আপনাদের', 'কাছে', 'প্লিজ', 'দয়া', 'করে'];

    private static bool $bn = true;

    private static function t(string $en, string $bn, array $r = []): string
    {
        $s = self::$bn ? $bn : $en;
        foreach ($r as $k => $v) {
            $s = str_replace(':' . $k, (string) $v, $s);
        }
        return $s;
    }

    private static function n(int|float|string $v): string
    {
        return self::$bn ? Helpers::bnDigits((string) $v) : (string) $v;
    }

    private static function tk(float $v): string
    {
        $s = rtrim(rtrim(number_format($v, 2, '.', ','), '0'), '.');
        return '৳' . self::n($s);
    }

    private static function has(string $t, array $words): bool
    {
        foreach ($words as $w) {
            if (preg_match('/[a-z]/', $w) && mb_strlen($w) <= 4) {
                if (preg_match('/(^|[^a-z])' . preg_quote($w, '/') . '($|[^a-z])/u', $t)) {
                    return true; // short English words: whole word only ("hi" must not match "this")
                }
            } elseif (str_contains($t, $w)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Answer one customer message.
     * $ctx: channel, conv (row), user (customer or null), wa_phone; $ctx['handover'] is set when staff take over.
     */
    public static function reply(string $text, array &$ctx): string
    {
        $conv = $ctx['conv'];
        $state = json_decode((string) ($conv['bot_state'] ?? ''), true) ?: [];
        $hasBn = (bool) preg_match('/\p{Bengali}/u', $text);
        $hasEn = (bool) preg_match('/[A-Za-z]{2,}/', $text);
        self::$bn = $hasBn ? true : ($hasEn ? false : (bool) ($state['bn'] ?? (Helpers::lang() === 'bn')));
        $state['bn'] = self::$bn;

        $t = mb_strtolower(trim(bn_to_en_digits($text)));
        $t = preg_replace('/\s+/u', ' ', $t) ?? $t;
        $await = $state['await'] ?? null;
        $state['await'] = null;
        $out = self::answer($t, $text, $await, $state, $ctx);

        Database::getInstance()->update('ai_conversations', ['bot_state' => mb_substr(json_encode($state, JSON_UNESCAPED_UNICODE), 0, 2000)], 'id = :id', ['id' => (int) $conv['id']]);
        return $out;
    }

    private static function answer(string $t, string $raw, ?string $await, array &$state, array &$ctx): string
    {
        // 1. an order number anywhere in the message
        $prefix = preg_replace('/[^A-Z0-9]/', '', strtoupper((string) setting('order_prefix', 'SB'))) ?: 'SB';
        if (preg_match('/\b(' . preg_quote(strtolower($prefix), '/') . '\d{6,})\b/', $t, $m)) {
            $phone = self::phoneIn($t);
            return self::track(strtoupper($m[1]), $phone, $state, $ctx);
        }
        // 2. waiting for the mobile number of an order
        if ($await === 'phone' && ($phone = self::phoneIn($t)) !== '') {
            return self::track((string) ($state['order_no'] ?? ''), $phone, $state, $ctx);
        }
        // 3. staff
        if (self::has($t, self::STAFF)) {
            return self::handover('Customer asked for staff: ' . mb_substr($raw, 0, 150), $ctx);
        }
        // 4. the shop's own quick answers
        if (($faq = self::faq($t)) !== null) {
            return $faq;
        }
        // 5. "2" after a product list / the menu
        if (preg_match('/^\d{1,2}$/', $t)) {
            $i = (int) $t;
            if (($state['last'] ?? '') === 'results' && isset($state['results'][$i - 1])) {
                return self::product((int) $state['results'][$i - 1], $ctx);
            }
            $menu = [1 => 'find', 2 => 'track', 3 => 'delivery', 4 => 'order', 5 => 'staff'];
            if (isset($menu[$i])) {
                return self::intent($menu[$i], $t, $raw, $state, $ctx);
            }
        }
        // 6. waiting for an order number / an area
        if ($await === 'order_no' && preg_match('/\d{4,}/', $t)) {
            // digits but not a valid order number: ask again; anything else (a product name, a question) is answered normally
            $state['await'] = 'order_no';
            return self::t('That doesn\'t look like an order number. It looks like :p2612051234 - please check the SMS / email and send it again.',
                'এটি অর্ডার নম্বর মনে হচ্ছে না। অর্ডার নম্বর দেখতে :p2612051234 এর মতো — SMS / ইমেইল দেখে আবার পাঠান।', ['p' => $prefix]);
        }
        if ($await === 'area' && !self::has($t, array_merge(self::HELLO, self::TRACK, self::ORDER, self::STAFF))) {
            return self::delivery($t, $state);
        }
        // 7. keywords
        foreach ([['hello', self::HELLO], ['thanks', self::THANKS], ['track', self::TRACK], ['order', self::ORDER], ['delivery', self::DELIVERY],
                  ['return', self::RETURN], ['payment', self::PAYMENT], ['contact', self::CONTACT], ['find', self::FIND]] as [$name, $words]) {
            if (self::has($t, $words)) {
                return self::intent($name, $t, $raw, $state, $ctx);
            }
        }
        // 8. anything else: a product search
        return self::search($t, $state);
    }

    private static function intent(string $name, string $t, string $raw, array &$state, array &$ctx): string
    {
        $web = $ctx['channel'] === 'web';
        switch ($name) {
            case 'hello':
                $state['last'] = 'menu';
                return self::menu();
            case 'thanks':
                return self::t('You\'re welcome! 😊 Send a product name or "menu" any time.', 'আপনাকেও ধন্যবাদ! 😊 যেকোনো সময় পণ্যের নাম বা "মেনু" লিখুন।');
            case 'find':
                return self::t('Type the medicine or product name (brand or generic), e.g. "Napa" or "Paracetamol".', 'ওষুধ বা পণ্যের নাম লিখুন (ব্র্যান্ড বা জেনেরিক), যেমন "নাপা" বা "Paracetamol"।');
            case 'track':
                $state['await'] = 'order_no';
                $orders = AiTools::run('list_my_orders', [], $ctx)[0]['orders'] ?? [];
                if ($orders) {
                    $lines = array_map(static fn($o) => '• ' . $o['order_no'] . ' — ' . $o['status'] . ' (' . self::tk((float) $o['grand_total']) . ')', array_slice($orders, 0, 3));
                    return self::t("Your recent orders:\n:list\n\nSend an order number for details.", "আপনার সাম্প্রতিক অর্ডার:\n:list\n\nবিস্তারিত জানতে অর্ডার নম্বরটি পাঠান।", ['list' => implode("\n", $lines)]);
                }
                return self::t('Please send your order number (it is in the SMS / email after ordering).', 'অনুগ্রহ করে আপনার অর্ডার নম্বরটি পাঠান (অর্ডারের পর SMS / ইমেইলে পাবেন)।');
            case 'delivery':
                $area = self::strip($t, array_merge(self::DELIVERY, ['কত', 'koto', 'how much', 'to', 'in', 'what', 'is', 'the', 'fee', 'cost', 'e', 'te', 'কি', 'কী', 'কেমন']));
                return mb_strlen($area) >= 3 ? self::delivery($area, $state, true) : self::askArea($state);
            case 'order':
                if ($web) {
                    return self::t("To order: search a product here (type its name), open its link and tap **Add to cart**, then go to checkout: :url\nCash on delivery is available. Need help? Type \"staff\".",
                        "অর্ডার করতে: এখানে পণ্যের নাম লিখে খুঁজুন, লিংকে গিয়ে **কার্টে যোগ করুন** চাপুন, তারপর চেকআউট করুন: :url\nক্যাশ অন ডেলিভারি আছে। সাহায্য লাগলে \"স্টাফ\" লিখুন।", ['url' => Helpers::absoluteUrl('checkout')]);
                }
                $ctx['handover'] = true;
                AiBot::requestStaff((int) $ctx['conv']['id'], 'Wants to order on WhatsApp');
                return self::t("Great! Please send:\n1. product names and quantities\n2. your name\n3. full address with district\nOur team will confirm the order and total here.:hours",
                    "চমৎকার! অনুগ্রহ করে পাঠান:\n১. পণ্যের নাম ও পরিমাণ\n২. আপনার নাম\n৩. জেলাসহ পূর্ণ ঠিকানা\nআমাদের টিম এখানেই অর্ডার ও মোট টাকা নিশ্চিত করবে।:hours", ['hours' => self::hours()]);
            case 'return':
                $days = (int) setting('return_window_days', 0);
                $policy = $days > 0 ? self::t('Returns are accepted within :d days of delivery.', 'ডেলিভারির :d দিনের মধ্যে ফেরত দেওয়া যায়।', ['d' => self::n($days)]) : '';
                return trim($policy . ' ' . self::handover('Return / exchange request', $ctx));
            case 'payment':
                $m = ['cod' => self::t('Cash on delivery', 'ক্যাশ অন ডেলিভারি'), 'bkash' => 'bKash', 'nagad' => 'Nagad', 'rocket' => 'Rocket'];
                $list = array_map(static fn($k) => $m[$k] ?? $k, Order::enabledMethods());
                return self::t('We accept: :list. Online payments are made at the website checkout.', 'আমরা গ্রহণ করি: :list। অনলাইন পেমেন্ট ওয়েবসাইটের চেকআউটে করতে হয়।', ['list' => implode(', ', $list) ?: '—']);
            case 'contact':
                $p = array_filter([
                    setting('contact_phone', '') ? self::t('Hotline', 'হটলাইন') . ': ' . setting('contact_phone') : '',
                    setting('whatsapp_number', '') ? 'WhatsApp: ' . setting('whatsapp_number') : '',
                    setting('contact_email', '') ? self::t('Email', 'ইমেইল') . ': ' . setting('contact_email') : '',
                    setting('contact_address', '') ? self::t('Address', 'ঠিকানা') . ': ' . setting('contact_address') : '',
                ]);
                return $p ? implode("\n", $p) : self::handover('Asked for contact details', $ctx);
            case 'staff':
                return self::handover('Customer asked for staff', $ctx);
        }
        return self::menu();
    }

    private static function menu(): string
    {
        $shop = self::$bn ? (setting('site_name_bn', '') ?: setting('site_name', 'SasthoBazar')) : setting('site_name', 'SasthoBazar');
        return self::t("Hi! 👋 Welcome to :shop. Reply with a number or just type:\n1. Find a medicine / product\n2. Track my order\n3. Delivery charge\n4. How to order\n5. Talk to a person",
            "হ্যালো! 👋 :shop-এ স্বাগতম। একটি নম্বর লিখুন বা সরাসরি লিখুন:\n১. ওষুধ / পণ্য খুঁজুন\n২. অর্ডার ট্র্যাক করুন\n৩. ডেলিভারি চার্জ\n৪. কীভাবে অর্ডার করবেন\n৫. মানুষের সাথে কথা বলুন", ['shop' => $shop]);
    }

    private static function hours(): string
    {
        $h = trim((string) setting('ai_staff_hours', ''));
        return $h !== '' ? ' (' . $h . ')' : '';
    }

    private static function handover(string $reason, array &$ctx): string
    {
        AiBot::requestStaff((int) $ctx['conv']['id'], $reason);
        $ctx['handover'] = true;
        return self::t('Thanks! A member of our team will reply here soon:hours.', 'ধন্যবাদ! আমাদের একজন প্রতিনিধি শীঘ্রই এখানে উত্তর দেবেন:hours।', ['hours' => self::hours()]);
    }

    /** Settings → AI Chat → Quick answers: one rule per line "keyword, keyword = answer". */
    private static function faq(string $t): ?string
    {
        foreach (preg_split('/\R/u', (string) setting('bot_faq', '')) ?: [] as $line) {
            if (!str_contains($line, '=')) {
                continue;
            }
            [$keys, $answer] = array_map('trim', explode('=', $line, 2));
            $words = array_values(array_filter(array_map(static fn($k) => mb_strtolower(trim($k)), explode(',', $keys)), static fn($k) => $k !== ''));
            if ($answer !== '' && $words && self::has($t, $words)) {
                return str_replace('\n', "\n", $answer);
            }
        }
        return null;
    }

    private static function phoneIn(string $t): string
    {
        if (preg_match('/(?:\+?88)?(01[3-9]\d{8})/', str_replace([' ', '-'], '', $t), $m)) {
            return $m[1];
        }
        return '';
    }

    /* ---------------- products ---------------- */

    /** Tools that need no customer context (search, areas). */
    private static function noCtx(): array
    {
        return ['channel' => 'web', 'conv' => ['id' => 0], 'user' => null, 'wa_phone' => ''];
    }

    /** Remove whole words / phrases and punctuation. */
    private static function strip(string $t, array $words): string
    {
        $q = ' ' . preg_replace('/[?!.,।;:"\'()]+/u', ' ', $t) . ' ';
        foreach ($words as $w) {
            $q = preg_replace('/(?<=\s)' . preg_quote($w, '/') . '(?=\s)/u', ' ', $q) ?? $q;
        }
        return trim(preg_replace('/\s+/u', ' ', $q) ?? '');
    }

    private static function search(string $t, array &$state): string
    {
        $q = self::strip($t, self::STOP);
        if (mb_strlen($q) < 2) {
            $state['last'] = 'menu';
            return self::menu();
        }
        $ctx = self::noCtx();
        $res = AiTools::run('search_products', ['query' => mb_substr($q, 0, 60), 'limit' => 5], $ctx)[0];
        $items = $res['products'] ?? [];
        if (!$items && str_contains($q, ' ')) { // try the first word alone ("napa extra syrup 100ml" -> "napa")
            $res = AiTools::run('search_products', ['query' => explode(' ', $q)[0], 'limit' => 5], $ctx)[0];
            $items = $res['products'] ?? [];
        }
        if (!$items) {
            return self::t("Sorry, I couldn't find \":q\". Try another spelling, the brand or the generic name - or type \"staff\" and our team will help.",
                "দুঃখিত, \":q\" খুঁজে পাইনি। অন্য বানান, ব্র্যান্ড বা জেনেরিক নাম লিখে দেখুন — অথবা \"স্টাফ\" লিখুন, আমাদের টিম সাহায্য করবে।", ['q' => mb_substr($q, 0, 40)]);
        }
        $state['last'] = 'results';
        $state['results'] = array_column($items, 'product_id');
        $lines = [];
        foreach ($items as $i => $p) {
            $name = self::$bn && $p['name_bn'] ? $p['name_bn'] : $p['name'];
            $price = self::tk((float) $p['price']) . ((float) $p['mrp'] > (float) $p['price'] ? ' (' . self::t('MRP', 'এমআরপি') . ' ' . self::tk((float) $p['mrp']) . ')' : '');
            $flags = array_filter([
                !$p['in_stock'] ? self::t('out of stock', 'স্টকে নেই') : '',
                $p['requires_prescription'] ? self::t('prescription needed', 'প্রেসক্রিপশন লাগবে') : '',
                $p['has_variants'] ? self::t('more sizes', 'আরও সাইজ') : '',
            ]);
            $lines[] = self::n($i + 1) . '. **' . $name . '** — ' . $price . ($flags ? ' · ' . implode(', ', $flags) : '') . "\n   " . $p['url'];
        }
        return implode("\n", $lines) . "\n\n" . self::t('Reply with a number for details.', 'বিস্তারিত জানতে নম্বরটি লিখুন।');
    }

    private static function product(int $id, array &$ctx): string
    {
        [$p, $err] = AiTools::run('get_product', ['product_id' => $id], $ctx);
        if ($err) {
            return self::t('Sorry, this product is not available now.', 'দুঃখিত, এই পণ্যটি এখন পাওয়া যাচ্ছে না।');
        }
        $name = self::$bn && $p['name_bn'] ? $p['name_bn'] : $p['name'];
        $out = ['**' . $name . '**'];
        $sub = trim(implode(' · ', array_filter([$p['generic'], $p['form'], $p['pack_size'], $p['brand']])));
        if ($sub !== '') {
            $out[] = $sub;
        }
        if ($p['variants']) {
            foreach ($p['variants'] as $v) {
                $vn = self::$bn && $v['name_bn'] ? $v['name_bn'] : $v['name'];
                $out[] = '• ' . $vn . ': ' . self::tk((float) $v['price']) . (!$v['in_stock'] ? ' (' . self::t('out of stock', 'স্টকে নেই') . ')' : '');
            }
        } else {
            $out[] = self::t('Price', 'দাম') . ': ' . self::tk((float) $p['price']) . ((float) $p['mrp'] > (float) $p['price'] ? ' (' . self::t('MRP', 'এমআরপি') . ' ' . self::tk((float) $p['mrp']) . ')' : '')
                . ' · ' . ($p['in_stock'] ? self::t('In stock', 'স্টকে আছে') : self::t('Out of stock', 'স্টকে নেই'));
        }
        if ($p['offer']) {
            $out[] = '🎁 ' . $p['offer'];
        }
        if ($p['requires_prescription']) {
            $out[] = self::t('⚠️ Prescription needed: upload it at checkout.', '⚠️ প্রেসক্রিপশন লাগবে: চেকআউটে ছবি আপলোড করুন।');
        }
        if ($p['summary'] !== '') {
            $out[] = mb_substr($p['summary'], 0, 300);
        }
        $out[] = $p['url'];
        $out[] = self::t('Ask a doctor or pharmacist before taking any medicine.', 'যেকোনো ওষুধ খাওয়ার আগে ডাক্তার বা ফার্মাসিস্টের পরামর্শ নিন।');
        return implode("\n", $out);
    }

    /* ---------------- orders ---------------- */

    private static function track(string $no, string $phone, array &$state, array &$ctx): string
    {
        $known = $phone !== '' || ($ctx['wa_phone'] ?? '') !== '' || $ctx['user'] || ($ctx['channel'] === 'web' && Guest::ownsOrder($no));
        if (!$known) {
            $state['await'] = 'phone';
            $state['order_no'] = $no;
            return self::t('Please send the mobile number used for order :no.', ':no অর্ডারে ব্যবহৃত মোবাইল নম্বরটি পাঠান।', ['no' => $no]);
        }
        [$o, $err] = AiTools::run('track_order', ['order_no' => $no, 'phone' => $phone], $ctx);
        if ($err) {
            if (str_contains((string) $o['error'], 'Too many')) {
                return self::handover('Too many tracking attempts', $ctx);
            }
            $state['await'] = 'phone';
            $state['order_no'] = $no;
            return self::t('No order matches :no with this mobile number. Please check both and send the mobile number again.',
                ':no নম্বর ও এই মোবাইল মিলছে না। দুটোই দেখে মোবাইল নম্বরটি আবার পাঠান।', ['no' => $no]);
        }
        $out = [self::t('Order', 'অর্ডার') . ' **' . $o['order_no'] . '**: ' . (self::$bn ? __('os_' . self::statusKey($o['status'])) : $o['status'])];
        foreach (array_slice($o['items'], 0, 6) as $it) {
            $out[] = '• ' . $it['name'] . ' × ' . self::n($it['qty']);
        }
        $out[] = self::t('Total', 'মোট') . ': ' . self::tk((float) $o['grand_total']) . ' (' . $o['payment_method'] . ')';
        foreach ($o['deliveries'] as $d) {
            if ($d['tracking_no']) {
                $out[] = '🚚 ' . ($d['courier'] ?: self::t('Courier', 'কুরিয়ার')) . ': ' . $d['tracking_no'] . ($d['tracking_link'] ? ' ' . $d['tracking_link'] : '');
            }
        }
        $out[] = $o['page'];
        return implode("\n", $out);
    }

    /** English status label back to its key (os_*), for the Bangla text. */
    private static function statusKey(string $label): string
    {
        foreach (Order::STATUSES as $s) {
            if (Helpers::withLang('en', static fn() => __('os_' . $s)) === $label) {
                return $s;
            }
        }
        return 'pending';
    }

    /* ---------------- delivery ---------------- */

    private static function askArea(array &$state): string
    {
        $state['await'] = 'area';
        return self::t('Which district or area should we deliver to? (e.g. Dhaka, Cumilla, Mirpur)', 'কোন জেলা বা এলাকায় ডেলিভারি চান? (যেমন: ঢাকা, কুমিল্লা, মিরপুর)');
    }

    private static function delivery(string $area, array &$state, bool $fromKeyword = false): string
    {
        $ctx = self::noCtx();
        $res = AiTools::run('find_delivery_area', ['query' => mb_substr($area, 0, 40)], $ctx)[0];
        $hit = $res['areas'][0] ?? null;
        if (!$hit) {
            if ($fromKeyword) {
                return self::askArea($state);
            }
            $state['await'] = 'area';
            return self::t('I couldn\'t find that area. Please type the district name (e.g. Dhaka, Chattogram).', 'এলাকাটি খুঁজে পাইনি। জেলার নাম লিখুন (যেমন: ঢাকা, চট্টগ্রাম)।');
        }
        $districtId = (int) $hit['district_id'];
        $q = Shipping::quoteCart([['id' => 0, 'vendor_id' => null, 'line_total' => 0, 'line_weight' => 500, 'shop_name' => '', 'shop_name_bn' => '']], $districtId, 'standard');
        $dist = Database::getInstance()->fetch('SELECT name_en, name_bn FROM locations WHERE id = :id', ['id' => $districtId]);
        $dname = self::$bn ? ($dist['name_bn'] ?? '') : ($dist['name_en'] ?? '');
        if (!$q['ok']) {
            return self::t('Sorry, we do not deliver to :d yet.', 'দুঃখিত, :d জেলায় এখনো ডেলিভারি দেওয়া হয় না।', ['d' => $dname]);
        }
        $eta = Helpers::withLang(self::$bn ? 'bn' : 'en', static fn() => Shipping::etaSummary($q));
        $free = (float) setting('free_shipping_threshold', 0);
        $msg = self::t('Delivery to :d: from :fee:eta.', ':d জেলায় ডেলিভারি চার্জ: :fee থেকে:eta।', ['d' => $dname, 'fee' => self::tk((float) $q['shipping']), 'eta' => $eta !== '' ? ', ' . $eta : '']);
        if ($free > 0) {
            $msg .= ' ' . self::t('Free delivery on orders from :f (where available).', ':f বা তার বেশি অর্ডারে ফ্রি ডেলিভারি (যেখানে প্রযোজ্য)।', ['f' => self::tk($free)]);
        }
        return $msg . ' ' . self::t('The exact charge is shown at checkout.', 'সঠিক চার্জ চেকআউটে দেখাবে।');
    }
}
