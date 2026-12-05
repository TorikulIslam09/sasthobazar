<?php
declare(strict_types=1);

/**
 * The shop tools the AI assistant can call. Every tool reads the live database through the same models the website
 * uses (prices with flash sales / offers, stock, delivery zones, Order::place), so the bot never invents a price.
 *
 * Context ($ctx) of one bot turn:
 *   channel   'web' | 'whatsapp'
 *   conv      the ai_conversations row
 *   user      logged-in customer row (web only) or null
 *   wa_phone  WhatsApp number as a local mobile (01XXXXXXXXX) or '' - counts as a verified phone
 * The cart is the normal cart: on the website the visitor's own cart (so "checkout" on the site shows the same items),
 * on WhatsApp a cart kept for that conversation (session token "wa<conversation id>...").
 *
 * Each tool returns an array (sent to Claude as JSON). Problems the customer must hear about are returned as
 * ['error' => '...'] and flagged is_error.
 */
final class AiTools
{
    /** Tool definitions in the Messages API wire format. Kept stable (same order, same text) so caching works. */
    public static function definitions(): array
    {
        $obj = static fn(array $props, array $required = []) => ['type' => 'object', 'properties' => (object) $props, 'required' => $required, 'additionalProperties' => false];
        return [
            ['name' => 'search_products',
             'description' => 'Search the shop catalogue by product name, generic name, brand or need (e.g. "napa", "paracetamol", "baby diaper"). Returns up to 8 products with id, live price, MRP, stock and whether a prescription is needed. Search again with other words (English or Bangla, brand or generic) if nothing fits.',
             'input_schema' => $obj(['query' => ['type' => 'string', 'description' => 'Search words'], 'limit' => ['type' => 'integer', 'description' => '1-8, default 6']], ['query'])],
            ['name' => 'get_product',
             'description' => 'Full details of one product: description, usage, variants (sizes / packs / colours) with their own price and stock, delivery and prescription rules, and its page link.',
             'input_schema' => $obj(['product_id' => ['type' => 'integer']], ['product_id'])],
            ['name' => 'track_order',
             'description' => 'Status of an order: items, totals, payment, delivery / courier tracking and status history. Needs the order number and the mobile number used for the order (on WhatsApp the chat number is used when no phone is given).',
             'input_schema' => $obj(['order_no' => ['type' => 'string', 'description' => 'e.g. SB26120312345'], 'phone' => ['type' => 'string', 'description' => 'Mobile number on the order']], ['order_no'])],
            ['name' => 'list_my_orders',
             'description' => 'The customer\'s recent orders (logged-in website customer, this browser\'s guest orders, or orders of this WhatsApp number).',
             'input_schema' => $obj([])],
            ['name' => 'view_cart',
             'description' => 'Current cart: lines (line_id, product, variant, quantity, price, problems), subtotal, whether a prescription is needed and items that cannot be paid cash on delivery.',
             'input_schema' => $obj([])],
            ['name' => 'add_to_cart',
             'description' => 'Add a product to the cart. Products with variants need variant_id (from get_product).',
             'input_schema' => $obj(['product_id' => ['type' => 'integer'], 'variant_id' => ['type' => 'integer'], 'quantity' => ['type' => 'integer', 'description' => 'default 1']], ['product_id'])],
            ['name' => 'update_cart_line',
             'description' => 'Change the quantity of a cart line; quantity 0 removes the line.',
             'input_schema' => $obj(['line_id' => ['type' => 'integer'], 'quantity' => ['type' => 'integer']], ['line_id', 'quantity'])],
            ['name' => 'find_delivery_area',
             'description' => 'Find the customer\'s district / upazila (thana) by name, English or Bangla. Returns ids needed for delivery_quote and place_order.',
             'input_schema' => $obj(['query' => ['type' => 'string', 'description' => 'District or upazila / thana name, e.g. "Mirpur", "Cumilla"']], ['query'])],
            ['name' => 'delivery_quote',
             'description' => 'Delivery charge, cash-on-delivery charge, discounts, grand total and delivery time for the current cart to a district.',
             'input_schema' => $obj(['district_id' => ['type' => 'integer'], 'delivery_option' => ['type' => 'string', 'enum' => ['standard', 'express', 'pickup']]], ['district_id'])],
            ['name' => 'place_order',
             'description' => 'Place the order for the current cart, cash on delivery. Only call after you showed the customer the items, delivery charge and grand total from delivery_quote and they clearly said yes. Needs full name, mobile, full address and district_id (upazila_id if known).',
             'input_schema' => $obj([
                 'name'            => ['type' => 'string'],
                 'phone'           => ['type' => 'string', 'description' => 'Bangladeshi mobile 01XXXXXXXXX'],
                 'address'         => ['type' => 'string', 'description' => 'House, road, area'],
                 'district_id'     => ['type' => 'integer'],
                 'upazila_id'      => ['type' => 'integer'],
                 'delivery_option' => ['type' => 'string', 'enum' => ['standard', 'express', 'pickup']],
                 'note'            => ['type' => 'string', 'description' => 'Optional note for the shop'],
                 'customer_confirmed' => ['type' => 'boolean', 'description' => 'true only if the customer confirmed the order summary'],
             ], ['name', 'phone', 'address', 'district_id', 'customer_confirmed'])],
            ['name' => 'handover_to_staff',
             'description' => 'Pass the chat to a human staff member: when the customer asks for a person, has a complaint, refund / return, payment problem, medical question, or anything you cannot solve with the tools. The bot stops replying in this chat after this.',
             'input_schema' => $obj(['reason' => ['type' => 'string', 'description' => 'Short reason for the staff']], ['reason'])],
        ];
    }

    /** Run one tool. @return array{0: array, 1: bool} [result, is_error] */
    public static function run(string $name, object|array $input, array &$ctx): array
    {
        $in = json_decode(json_encode($input), true) ?: [];
        try {
            $r = match ($name) {
                'search_products'    => self::searchProducts($in),
                'get_product'        => self::getProduct($in),
                'track_order'        => self::trackOrder($in, $ctx),
                'list_my_orders'     => self::myOrders($ctx),
                'view_cart'          => self::viewCart(),
                'add_to_cart'        => self::addToCart($in),
                'update_cart_line'   => self::updateLine($in),
                'find_delivery_area' => self::findArea($in),
                'delivery_quote'     => self::quote($in, $ctx),
                'place_order'        => self::placeOrder($in, $ctx),
                'handover_to_staff'  => self::handover($in, $ctx),
                default              => ['error' => 'Unknown tool.'],
            };
        } catch (InventoryException | OrderException $e) {
            $r = ['error' => $e->getMessage()];
        } catch (Throwable $e) {
            error_log('[ai tool ' . $name . '] ' . $e->getMessage());
            $r = ['error' => 'This tool failed. Try again later or hand over to staff.'];
        }
        return [$r, isset($r['error'])];
    }

    /* ---------------- products ---------------- */

    private static function money(float $v): float
    {
        return round($v, 2);
    }

    private static function searchProducts(array $in): array
    {
        $q = trim(mb_substr((string) ($in['query'] ?? ''), 0, 100));
        if ($q === '') {
            return ['error' => 'Empty search.'];
        }
        $limit = max(1, min(8, (int) ($in['limit'] ?? 6)));
        $rows = Storefront::cards(['q' => $q], 'relevance', $limit);
        $out = [];
        foreach ($rows as $r) {
            $out[] = [
                'product_id'            => (int) $r['id'],
                'name'                  => $r['name_en'],
                'name_bn'               => $r['name_bn'],
                'details'               => Storefront::subline($r) . ($r['pack_size'] ? ' · ' . $r['pack_size'] : ''),
                'brand'                 => $r['brand_name'],
                'price'                 => self::money((float) $r['eff_price']),
                'mrp'                   => self::money((float) $r['eff_mrp']),
                'offer'                 => $r['offer_label'] ?? ($r['bogo_label'] ?? null),
                'in_stock'              => Storefront::inStock($r),
                'has_variants'          => (bool) $r['has_variants'],
                'requires_prescription' => (bool) $r['requires_prescription'],
                'url'                   => Helpers::absoluteUrl('product/' . rawurlencode((string) $r['slug'])),
            ];
        }
        return ['currency' => 'BDT', 'count' => count($out), 'products' => $out];
    }

    private static function productRow(int $id): ?array
    {
        $slug = Database::getInstance()->fetchColumn('SELECT slug FROM products WHERE id = :id', ['id' => $id]);
        return $slug ? Storefront::productBySlug((string) $slug) : null;
    }

    private static function plain(?string $html, int $max): string
    {
        $t = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags((string) $html), ENT_QUOTES | ENT_HTML5, 'UTF-8')) ?? '');
        return mb_strlen($t) > $max ? mb_substr($t, 0, $max) . '…' : $t;
    }

    private static function getProduct(array $in): array
    {
        $p = self::productRow((int) ($in['product_id'] ?? 0));
        if (!$p) {
            return ['error' => 'Product not found or not available.'];
        }
        $flash = Storefront::productFlash((int) $p['id']);
        $variants = [];
        if ((int) $p['has_variants']) {
            foreach (Storefront::activeVariants((int) $p['id']) as $v) {
                $pr = Storefront::priceFor($v, $flash, (int) $v['id'], $p);
                $variants[] = [
                    'variant_id' => (int) $v['id'],
                    'name'       => $v['name_en'],
                    'name_bn'    => $v['name_bn'],
                    'price'      => self::money($pr['price']),
                    'mrp'        => self::money($pr['mrp']),
                    'in_stock'   => !(int) $p['track_stock'] || (int) $v['stock_qty'] > 0,
                ];
            }
        }
        $pr = Storefront::priceFor($p, $flash, null, $p);
        return [
            'product_id'            => (int) $p['id'],
            'name'                  => $p['name_en'],
            'name_bn'               => $p['name_bn'],
            'generic'               => trim(($p['generic_name'] ?? '') . ' ' . ($p['strength'] ?? '')),
            'form'                  => $p['dosage_form'],
            'pack_size'             => $p['pack_size'],
            'brand'                 => $p['brand_name'],
            'category'              => $p['category_en'],
            'sold_by'               => $p['shop_name'] ?: (string) setting('site_name', 'SasthoBazar'),
            'price'                 => self::money($pr['price']),
            'mrp'                   => self::money($pr['mrp']),
            'offer'                 => $pr['promo']['label'] ?? ($pr['bogo'] ? Promo::label($pr['bogo']) : null),
            'in_stock'              => Storefront::inStock($p),
            'min_order_qty'         => (int) $p['min_order_qty'] ?: 1,
            'max_order_qty'         => $p['max_order_qty'] ? (int) $p['max_order_qty'] : null,
            'requires_prescription' => (bool) $p['requires_prescription'],
            'cash_on_delivery'      => (bool) $p['cod_available'],
            'variants'              => $variants,
            'summary'               => self::plain($p['short_description'] ?: $p['description'], 600),
            'indications'           => self::plain($p['indications'], 400),
            'usage'                 => self::plain($p['usage_instructions'], 400),
            'side_effects'          => self::plain($p['side_effects'], 300),
            'url'                   => Helpers::absoluteUrl('product/' . rawurlencode((string) $p['slug'])),
        ];
    }

    /* ---------------- orders ---------------- */

    private static function status(string $s): string
    {
        return Helpers::withLang('en', static fn() => __('os_' . $s));
    }

    private static function orderOut(array $o, bool $detail): array
    {
        $out = [
            'order_no'       => $o['order_no'],
            'placed_at'      => $o['created_at'],
            'status'         => self::status((string) $o['status']),
            'payment_method' => strtoupper((string) $o['payment_method']),
            'payment_status' => $o['payment_status'],
            'grand_total'    => self::money((float) $o['grand_total']),
        ];
        if (!$detail) {
            return $out;
        }
        $items = [];
        foreach (OrderView::items((int) $o['id']) as $it) {
            $items[] = ['name' => $it['product_name'] . ($it['variant_name'] ? ' - ' . $it['variant_name'] : ''), 'qty' => (int) $it['quantity'],
                        'line_total' => self::money((float) $it['line_total']), 'status' => $it['status']];
        }
        $deliveries = [];
        foreach (OrderView::splits((int) $o['id']) as $s) {
            $track = null;
            if ($s['tracking_no'] && $s['tracking_url_template'] && !$s['is_mock']) {
                $track = str_replace(['{tracking_no}', '{tracking}'], rawurlencode((string) $s['tracking_no']), (string) $s['tracking_url_template']);
            }
            $deliveries[] = ['seller' => $s['shop_name'] ?: (string) setting('site_name', 'SasthoBazar'), 'status' => self::status((string) $s['status']),
                             'courier' => $s['courier_name'], 'tracking_no' => $s['tracking_no'], 'tracking_link' => $track];
        }
        $hist = [];
        foreach (array_slice(OrderView::history((int) $o['id'], true), -6) as $h) {
            $hist[] = ['at' => $h['created_at'], 'status' => self::status((string) $h['to_status']), 'note' => $h['note'] ? mb_substr((string) $h['note'], 0, 160) : null];
        }
        return $out + [
            'subtotal'       => self::money((float) $o['subtotal']),
            'discount'       => self::money((float) $o['discount_total']),
            'delivery_fee'   => self::money((float) $o['shipping_total']),
            'cod_charge'     => self::money((float) $o['cod_charge']),
            'needs_prescription_check' => (bool) $o['requires_prescription'],
            'ship_to'        => $o['shipping_name'] . ', ' . OrderView::area($o),
            'items'          => $items,
            'deliveries'     => $deliveries,
            'history'        => $hist,
            'page'           => Helpers::absoluteUrl('track?order_no=' . rawurlencode((string) $o['order_no'])),
        ];
    }

    private static function trackOrder(array $in, array $ctx): array
    {
        $key = 'aitrack:' . ($ctx['conv']['id'] ?? 0);
        if (RateLimiter::tooMany($key, 15)) {
            return ['error' => 'Too many tracking attempts. Ask the customer to try again later.'];
        }
        RateLimiter::hit($key, 900);
        $no = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', bn_to_en_digits((string) ($in['order_no'] ?? ''))) ?? '');
        $o = $no !== '' ? Order::findByNo($no) : null;
        $phone = Auth::normalizePhone(bn_to_en_digits((string) ($in['phone'] ?? '')));
        $ok = false;
        if ($o) {
            $known = array_filter([$phone, $ctx['wa_phone'] ?? '']);
            $ok = (bool) array_intersect($known, array_filter([$o['customer_phone'], $o['shipping_phone']]))
               || ($ctx['user'] && (int) $o['user_id'] === (int) $ctx['user']['id'])
               || ($ctx['channel'] === 'web' && Guest::ownsOrder((string) $o['order_no']));
        }
        if (!$ok) {
            return ['error' => 'No order matches this order number and mobile number. Ask the customer to check both.'];
        }
        return self::orderOut($o, true);
    }

    private static function myOrders(array $ctx): array
    {
        $db = Database::getInstance();
        if ($ctx['user']) {
            $rows = $db->fetchAll('SELECT * FROM orders WHERE user_id = :u ORDER BY id DESC LIMIT 5', ['u' => (int) $ctx['user']['id']]);
        } elseif (($ctx['wa_phone'] ?? '') !== '') {
            $rows = $db->fetchAll('SELECT * FROM orders WHERE customer_phone = :p OR shipping_phone = :p2 ORDER BY id DESC LIMIT 5', ['p' => $ctx['wa_phone'], 'p2' => $ctx['wa_phone']]);
        } else {
            $nos = array_slice(array_values(array_filter((array) ($_SESSION['guest_orders'] ?? []), 'is_string')), -5);
            $rows = [];
            foreach (array_reverse($nos) as $n) {
                if ($o = Order::findByNo($n)) {
                    $rows[] = $o;
                }
            }
        }
        if (!$rows) {
            return ['orders' => [], 'note' => 'No orders found for this customer here. They can give an order number + mobile to track_order.'];
        }
        return ['orders' => array_map(static fn($o) => self::orderOut($o, false), $rows)];
    }

    /* ---------------- cart ---------------- */

    private static function viewCart(): array
    {
        $c = Cart::summary(null, true);
        $lines = [];
        foreach ($c['lines'] as $l) {
            $lines[] = [
                'line_id'    => (int) $l['id'],
                'product_id' => (int) $l['product_id'],
                'name'       => $l['name_en'],
                'variant'    => $l['v_en'],
                'quantity'   => (int) $l['quantity'],
                'unit_price' => self::money((float) $l['unit_price']),
                'line_total' => self::money((float) $l['line_total']),
                'free_units' => (int) ($l['bogo_free'] ?? 0),
                'problem'    => $l['problem'],
            ];
        }
        return [
            'currency'              => 'BDT',
            'lines'                 => $lines,
            'items'                 => $c['items'],
            'subtotal'              => $c['subtotal'],
            'needs_prescription'    => $c['has_rx'],
            'not_cash_on_delivery'  => $c['no_cod'],
            'has_problems'          => $c['has_problems'],
        ];
    }

    private static function addToCart(array $in): array
    {
        $qty = max(1, min(Cart::MAX_QTY, (int) ($in['quantity'] ?? 1)));
        $vid = isset($in['variant_id']) && (int) $in['variant_id'] > 0 ? (int) $in['variant_id'] : null;
        $n = Cart::add((int) ($in['product_id'] ?? 0), $vid, $qty);
        return ['added' => true, 'line_quantity_now' => $n, 'cart' => self::viewCart()];
    }

    private static function updateLine(array $in): array
    {
        Cart::setQty((int) ($in['line_id'] ?? 0), max(0, min(Cart::MAX_QTY, (int) ($in['quantity'] ?? 0))));
        return ['updated' => true, 'cart' => self::viewCart()];
    }

    /* ---------------- delivery ---------------- */

    private static function findArea(array $in): array
    {
        $q = trim(mb_substr((string) ($in['query'] ?? ''), 0, 60));
        if (mb_strlen($q) < 2) {
            return ['error' => 'Give at least 2 letters of the area name.'];
        }
        $like = '%' . addcslashes($q, '%_\\') . '%';
        $rows = Database::getInstance()->fetchAll(
            "SELECT l.id, l.type, l.name_en, l.name_bn, l.parent_id, p.name_en AS parent_en, p.type AS parent_type, p.parent_id AS grand_id
               FROM locations l LEFT JOIN locations p ON p.id = l.parent_id
              WHERE l.is_active = 1 AND l.type IN ('district','upazila') AND (l.name_en LIKE :a OR l.name_bn LIKE :b)
           ORDER BY l.type = 'district' DESC, l.name_en LIMIT 10",
            ['a' => $like, 'b' => $like]
        );
        $out = [];
        foreach ($rows as $r) {
            $out[] = $r['type'] === 'district'
                ? ['type' => 'district', 'district_id' => (int) $r['id'], 'name' => $r['name_en'], 'name_bn' => $r['name_bn'], 'division' => $r['parent_en']]
                : ['type' => 'upazila', 'upazila_id' => (int) $r['id'], 'name' => $r['name_en'], 'name_bn' => $r['name_bn'], 'district_id' => (int) $r['parent_id'], 'district' => $r['parent_en']];
        }
        return $out ? ['areas' => $out] : ['areas' => [], 'note' => 'No match. Ask for the district name.'];
    }

    private static function district(int $id): ?array
    {
        return Database::getInstance()->fetch("SELECT id, parent_id, name_en FROM locations WHERE id = :id AND type = 'district' AND is_active = 1", ['id' => $id]);
    }

    private static function guestOf(array $ctx, string $phone = ''): ?array
    {
        return $ctx['user'] ? null : ['phone' => $phone !== '' ? $phone : (string) ($ctx['wa_phone'] ?? ''), 'email' => ''];
    }

    private static function quote(array $in, array $ctx): array
    {
        $d = self::district((int) ($in['district_id'] ?? 0));
        if (!$d) {
            return ['error' => 'Unknown district_id. Use find_delivery_area first.'];
        }
        $cart = Cart::summary(null, true);
        if (!$cart['lines']) {
            return ['error' => 'The cart is empty.'];
        }
        $option = in_array($in['delivery_option'] ?? '', ['standard', 'express', 'pickup'], true) ? $in['delivery_option'] : 'standard';
        $t = Order::totals($cart, $option === 'pickup' ? null : (int) $d['id'], 'cod', null, $ctx['user'] ? (int) $ctx['user']['id'] : null, $option, self::guestOf($ctx));
        if (!$t['quote']['ok']) {
            return ['error' => (string) $t['quote']['error'], 'available_options' => array_keys(array_filter($t['quote']['available']))];
        }
        $out = [
            'currency'          => 'BDT',
            'district'          => $d['name_en'],
            'delivery_option'   => $option,
            'available_options' => array_keys(array_filter($t['quote']['available'])),
            'subtotal'          => $t['subtotal'],
            'discount'          => $t['discount_total'],
            'delivery_fee'      => $t['shipping'],
            'cod_charge'        => $t['cod_charge'],
            'vat_added'         => $t['vat_added'],
            'grand_total'       => $t['grand_total'],
            'delivery_time'     => Helpers::withLang('en', static fn() => Shipping::etaSummary($t['quote'])),
            'cash_on_delivery'  => in_array('cod', Order::enabledMethods($cart), true),
        ];
        $min = (float) setting('min_order_amount', 0);
        if ($t['subtotal'] < $min) {
            $out['problem'] = 'Minimum order is ' . $min . ' BDT.';
        }
        $maxCod = (float) setting('max_cod_amount', 0);
        if ($maxCod > 0 && $t['grand_total'] > $maxCod) {
            $out['problem'] = 'Cash on delivery is allowed up to ' . $maxCod . ' BDT; this order must be paid online on the website.';
        }
        if ($cart['has_rx']) {
            $out['problem'] = 'The cart has prescription medicine: the order must be placed on the website checkout with a prescription photo.';
        }
        return $out;
    }

    private static function placeOrder(array $in, array &$ctx): array
    {
        if (empty($in['customer_confirmed'])) {
            return ['error' => 'Show the order summary (items, delivery fee, grand total) and get a clear yes first.'];
        }
        $checkout = Helpers::absoluteUrl('checkout');
        $cart = Cart::summary(null, true);
        if (!$cart['lines']) {
            return ['error' => 'The cart is empty.'];
        }
        if ($cart['has_rx']) {
            return ['error' => 'Prescription medicine needs a prescription photo: the customer must finish on the website checkout.', 'checkout_link' => $checkout];
        }
        if (!in_array('cod', Order::enabledMethods($cart), true)) {
            return ['error' => 'Cash on delivery is not available for this cart: the customer must pay on the website checkout.', 'checkout_link' => $checkout];
        }
        $name = trim(mb_substr((string) ($in['name'] ?? ''), 0, 150));
        $phone = Auth::normalizePhone(bn_to_en_digits((string) ($in['phone'] ?? '')));
        $address = trim(mb_substr((string) ($in['address'] ?? ''), 0, 500));
        if (mb_strlen($name) < 2 || !Auth::isValidBdPhone($phone) || mb_strlen($address) < 5) {
            return ['error' => 'Need the full name, a valid Bangladeshi mobile number (01XXXXXXXXX) and the full address.'];
        }
        $d = self::district((int) ($in['district_id'] ?? 0));
        if (!$d) {
            return ['error' => 'Unknown district_id. Use find_delivery_area first.'];
        }
        $upazila = null;
        if (!empty($in['upazila_id'])) {
            $upazila = (int) Database::getInstance()->fetchColumn("SELECT id FROM locations WHERE id = :id AND parent_id = :d AND type = 'upazila'", ['id' => (int) $in['upazila_id'], 'd' => (int) $d['id']]) ?: null;
        }

        $user = $ctx['user'];
        if ($user) {
            $buyer = ['id' => (int) $user['id'], 'name' => $user['name'], 'phone' => $user['phone'] ?: $phone, 'email' => $user['email']];
        } else {
            if (!Guest::enabled()) {
                return ['error' => 'Guest orders are switched off: the customer must log in on the website to order.', 'checkout_link' => $checkout];
            }
            $verified = null;
            if ($ctx['channel'] === 'whatsapp' && $phone === ($ctx['wa_phone'] ?? '')) {
                $verified = 'phone'; // the WhatsApp number itself is the proof
            } elseif ($ctx['channel'] === 'web' && Guest::isVerified('phone', $phone)) {
                $verified = 'phone';
            } elseif ($ctx['channel'] === 'web' && Guest::otpRequired('phone')) {
                return ['error' => 'This mobile number must be confirmed with a one-time code: the customer should finish on the website checkout (the cart is already filled).', 'checkout_link' => $checkout];
            }
            $buyer = ['id' => null, 'name' => $name, 'phone' => $phone, 'email' => '', 'verified' => $verified];
        }

        $key = 'aiorder:' . ($ctx['conv']['id'] ?? 0);
        if (RateLimiter::tooMany($key, 3)) {
            return ['error' => 'Too many orders from this chat today. Hand over to staff.'];
        }
        $option = in_array($in['delivery_option'] ?? '', ['standard', 'express', 'pickup'], true) ? $in['delivery_option'] : 'standard';
        $note = trim(mb_substr((string) ($in['note'] ?? ''), 0, 500));
        $ship = [
            'shipping_name'    => $name,
            'shipping_phone'   => $phone,
            'shipping_address' => $address,
            'division_id'      => (int) $d['parent_id'],
            'district_id'      => (int) $d['id'],
            'upazila_id'       => $upazila,
            'postcode'         => null,
        ];
        $source = $ctx['channel'] === 'whatsapp' ? 'WhatsApp' : 'website chat';
        $order = Order::place($buyer, $ship, ['method' => 'cod'], null, null, trim('[' . $source . '] ' . $note), $option);
        RateLimiter::hit($key, 86400);
        Database::getInstance()->query('UPDATE orders SET source = :s WHERE id = :id', ['s' => $ctx['channel'] === 'whatsapp' ? 'whatsapp' : 'chat', 'id' => (int) $order['id']]);
        if (!$user && $ctx['channel'] === 'web') {
            $ctx['remember_orders'][] = (string) $order['order_no'];
            Guest::rememberOrder((string) $order['order_no']);
        }
        return ['placed' => true] + self::orderOut($order, false) + ['delivery_fee' => self::money((float) $order['shipping_total']),
                'track_link' => Helpers::absoluteUrl('track?order_no=' . rawurlencode((string) $order['order_no']))];
    }

    /* ---------------- staff ---------------- */

    private static function handover(array $in, array &$ctx): array
    {
        $reason = trim(mb_substr((string) ($in['reason'] ?? ''), 0, 250)) ?: 'Customer needs help';
        AiBot::requestStaff((int) $ctx['conv']['id'], $reason);
        $ctx['handover'] = true;
        $hours = trim((string) setting('ai_staff_hours', ''));
        return ['handed_over' => true, 'staff_hours' => $hours !== '' ? $hours : null,
                'tell_customer' => 'A staff member will reply in this same chat' . ($hours !== '' ? ' (' . $hours . ')' : '') . '.'];
    }
}
