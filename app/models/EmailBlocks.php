<?php
declare(strict_types=1);

/**
 * Ready-made HTML blocks for emails (placeholders in Settings → Email templates):
 *   {items}     products with photo, quantity × price and line total
 *   {summary}   price breakdown with icons: products, discount, delivery charge, COD charge, VAT, total, payment
 *   {progress}  order tracker: placed → confirmed → on the way → delivered
 *   {delivery}  delivery box: name, phone, address, delivery type
 *   {customer}  (admin) who ordered: name, phone, email, guest / account - with call / WhatsApp / email links
 *   {actions}   (admin) quick buttons: open order, call, WhatsApp
 * Email clients only understand simple HTML: tables, inline styles, PNG/JPG images and emoji icons.
 */
final class EmailBlocks
{
    private static function esc(mixed $v): string
    {
        return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
    }

    public static function brand(): string
    {
        $c = (string) setting('theme_brand', '#0e7673');
        return preg_match('/^#[0-9a-f]{6}$/i', $c) ? $c : '#0e7673';
    }

    /** Public URL of a picture for emails (only PNG / JPG / GIF / WEBP - email apps do not show SVG). */
    private static function imageUrl(?string $path): string
    {
        $path = (string) $path;
        if ($path === '' || !preg_match('/\.(png|jpe?g|gif|webp)$/i', $path)) {
            return '';
        }
        return Helpers::absoluteUrl($path);
    }

    /** Main photo of each product: product_id => path. */
    private static function photos(array $productIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $productIds))));
        if (!$ids) {
            return [];
        }
        $rows = Database::getInstance()->fetchAll(
            'SELECT product_id, path FROM product_images WHERE product_id IN (' . implode(',', $ids) . ') ORDER BY is_primary DESC, sort_order, id'
        );
        $out = [];
        foreach ($rows as $r) {
            $out[(int) $r['product_id']] ??= (string) $r['path'];
        }
        return $out;
    }

    /** Products table. $rows: product_id?, product_name, variant_name, quantity, unit_price?, line_total */
    public static function items(array $rows): string
    {
        if (!$rows) {
            return '';
        }
        $photos = self::photos(array_column($rows, 'product_id'));
        $h = '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse;font-size:14px;margin:8px 0 4px;border:1px solid #e3ecec;border-radius:10px">'
            . '<tr style="background:#f3f8f8"><td style="padding:9px 10px;font-weight:bold;color:#3d5050" colspan="2">🛍️ ' . self::esc(__('product')) . '</td>'
            . '<td style="padding:9px 10px;font-weight:bold;color:#3d5050;text-align:right;white-space:nowrap">' . self::esc(__('total')) . '</td></tr>';
        foreach ($rows as &$row) { // "Sold by" name in the email's language
            if (isset($row['seller_en'])) {
                $row['seller'] = lang() === 'en' ? $row['seller_en'] : ($row['seller_bn'] ?: $row['seller_en']);
            }
        }
        unset($row);
        $sellers = array_unique(array_map(static fn($r) => (string) ($r['seller'] ?? ''), $rows));
        $group = count($sellers) > 1 ? null : false; // false = one seller, no headers
        foreach ($rows as $r) {
            if ($group !== false && (string) ($r['seller'] ?? '') !== $group) {
                $group = (string) ($r['seller'] ?? '');
                $h .= '<tr><td colspan="3" style="padding:9px 10px 3px;border-top:1px solid #e3ecec;font-size:13px;color:#3d5050">🏪 ' . self::esc(__('sold_by')) . ': <b>' . self::esc($group) . '</b>'
                    . (!empty($r['sub_order_no']) ? ' <span style="color:#8a9a9a">· ' . self::esc($r['sub_order_no']) . '</span>' : '') . '</td></tr>';
            }
            $img = self::imageUrl($photos[(int) ($r['product_id'] ?? 0)] ?? null);
            $thumb = $img !== ''
                ? '<img src="' . self::esc($img) . '" width="52" height="52" alt="" style="display:block;width:52px;height:52px;object-fit:contain;border:1px solid #e3ecec;border-radius:8px;background:#fff">'
                : '<div style="width:52px;height:52px;line-height:52px;text-align:center;font-size:24px;border:1px solid #e3ecec;border-radius:8px;background:#f7fafa">💊</div>';
            $qty = (int) $r['quantity'];
            $unit = isset($r['unit_price']) ? (float) $r['unit_price'] : ($qty > 0 ? (float) $r['line_total'] / $qty : 0);
            $h .= '<tr>'
                . '<td style="padding:10px;border-top:1px solid #e3ecec;width:54px;vertical-align:top">' . $thumb . '</td>'
                . '<td style="padding:10px 4px;border-top:1px solid #e3ecec;vertical-align:top"><div style="font-weight:bold;color:#1f2a2a">' . self::esc($r['product_name']) . '</div>'
                . (!empty($r['variant_name']) ? '<div style="color:#6b7a7a;font-size:13px">' . self::esc($r['variant_name']) . '</div>' : '')
                . '<div style="color:#6b7a7a;font-size:13px">' . self::esc(num($qty)) . ' × ' . self::esc(money($unit)) . '</div></td>'
                . '<td style="padding:10px;border-top:1px solid #e3ecec;text-align:right;vertical-align:top;font-weight:bold;white-space:nowrap">' . self::esc(money($r['line_total'])) . '</td>'
                . '</tr>';
        }
        return $h . '</table>';
    }

    /** One line of the price breakdown. */
    private static function line(string $icon, string $label, string $value, string $style = '', string $hint = ''): string
    {
        return '<tr><td style="padding:6px 0;color:#3d5050;' . $style . '"><span style="display:inline-block;width:26px">' . $icon . '</span>' . self::esc($label)
            . ($hint !== '' ? '<div style="color:#8a9a9a;font-size:12px;padding-left:26px">' . self::esc($hint) . '</div>' : '') . '</td>'
            . '<td style="padding:6px 0;text-align:right;white-space:nowrap;vertical-align:top;' . $style . '">' . $value . '</td></tr>';
    }

    /** Price breakdown - adds up exactly to the order total (subtotal − discount + delivery + VAT on top + COD charge). */
    /** $forCustomer = false (admin / vendor copy): no "keep cash ready" / "you saved" lines. */
    public static function summary(array $o, array $items = [], bool $forCustomer = true): string
    {
        $sub = (float) $o['subtotal'];
        $disc = (float) $o['discount_total'];
        $ship = (float) $o['shipping_total'];
        $cod = (float) $o['cod_charge'];
        $vat = (float) $o['vat_total'];
        $vatOnTop = $vat > 0 && !(bool) setting('vat_inclusive', true);
        $mrp = 0.0;
        foreach ($items as $i) {
            $mrp += (float) ($i['mrp'] ?? 0) * (int) $i['quantity'];
        }
        $saved = max(0, round($mrp - $sub, 2)) + $disc;

        $h = '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse;font-size:14px;margin:10px 0;background:#f7fafa;border:1px solid #e3ecec;border-radius:10px">'
            . '<tr><td style="padding:12px 14px"><table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse">';
        $h .= self::line('🛒', __('em_products_price'), self::esc(money($sub)));
        if ($disc > 0) {
            $h .= self::line('🏷️', __('em_discount') . (!empty($o['coupon_code']) ? ' (' . $o['coupon_code'] . ')' : ''), '<span style="color:#1a8a4a">− ' . self::esc(money($disc)) . '</span>');
        }
        $h .= self::line('🚚', __('delivery_charge'), $ship > 0 ? self::esc(money($ship)) : '<span style="color:#1a8a4a;font-weight:bold">' . self::esc(__('free')) . '</span>', '',
            __('dopt_' . ($o['delivery_option'] ?? 'standard')));
        if ($cod > 0) {
            $h .= self::line('💵', __('cod_charge'), self::esc(money($cod)), '', __('em_cod_hint'));
        }
        if ($vat > 0) {
            $h .= $vatOnTop
                ? self::line('🧾', (string) setting('vat_label', 'VAT'), self::esc(money($vat)))
                : self::line('🧾', __('vat_included', ['label' => (string) setting('vat_label', 'VAT')]), '<span style="color:#8a9a9a">' . self::esc(money($vat)) . '</span>');
        }
        $h .= '<tr><td colspan="2" style="border-top:2px dashed #cfdddd;padding:0;height:6px;line-height:6px;font-size:0">&nbsp;</td></tr>';
        $h .= self::line('✅', __('em_grand_total'), '<span style="font-size:18px;color:' . self::brand() . '">' . self::esc(money($o['grand_total'])) . '</span>', 'font-weight:bold;font-size:16px;color:#1f2a2a');
        $paid = in_array((string) $o['payment_status'], ['paid', 'partially_refunded'], true);
        $payBadge = '<span style="display:inline-block;padding:2px 8px;border-radius:20px;font-size:12px;font-weight:bold;'
            . ($paid ? 'background:#e3f6ea;color:#1a8a4a">' : 'background:#fff4e0;color:#a86400">') . self::esc(__('ps_' . $o['payment_status'])) . '</span>';
        $h .= self::line('💳', __('pm_' . $o['payment_method']), $payBadge, 'padding-top:2px');
        if ($forCustomer && $o['payment_method'] === 'cod' && !$paid) {
            $h .= '<tr><td colspan="2" style="padding:8px 0 0;color:#a86400;font-size:13px">👉 ' . self::esc(__('em_keep_cash', ['amount' => money($o['grand_total'])])) . '</td></tr>';
        }
        if ($forCustomer && $saved > 0.009) {
            $h .= '<tr><td colspan="2" style="padding:6px 0 0;color:#1a8a4a;font-size:13px;font-weight:bold">🎉 ' . self::esc(__('em_you_saved', ['amount' => money($saved)])) . '</td></tr>';
        }
        return $h . '</table></td></tr></table>';
    }

    /** (seller) What this sub-order is worth to the seller: products, discount, commission, earning. $sp = order_vendor_splits row. */
    public static function sellerSummary(array $o, array $sp): string
    {
        $h = '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse;font-size:14px;margin:10px 0;background:#f7fafa;border:1px solid #e3ecec;border-radius:10px">'
            . '<tr><td style="padding:12px 14px"><table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse">';
        $h .= self::line('🛒', __('em_products_price'), self::esc(money($sp['subtotal'])));
        if ((float) $sp['discount_total'] > 0) {
            $h .= self::line('🏷️', __('em_discount'), '<span style="color:#1a8a4a">− ' . self::esc(money($sp['discount_total'])) . '</span>');
        }
        if ((float) $sp['commission_amount'] > 0) {
            $h .= self::line('🏛️', __('em_commission', ['shop' => __('app_name')]), '<span style="color:#b42318">− ' . self::esc(money($sp['commission_amount'])) . '</span>');
        }
        $h .= '<tr><td colspan="2" style="border-top:2px dashed #cfdddd;padding:0;height:6px;line-height:6px;font-size:0">&nbsp;</td></tr>';
        $h .= self::line('💰', __('em_your_earning'), '<span style="font-size:18px;color:' . self::brand() . '">' . self::esc(money($sp['vendor_earning'])) . '</span>',
            'font-weight:bold;font-size:16px;color:#1f2a2a', __('em_earning_hint'));
        $h .= self::line('💳', __('pm_' . $o['payment_method']), '<span style="color:#6b7a7a;font-size:13px">' . self::esc(__('em_customer_pays', ['amount' => money($sp['grand_total'])])) . '</span>', 'padding-top:2px');
        return $h . '</table></td></tr></table>';
    }

    /** (seller) Coloured "what to do now" box for a sub-order status. */
    public static function sellerAction(string $status, string $earning): string
    {
        $map = [
            'confirmed'  => ['#e3f6ea', '#1a7a43', '📦'], 'processing' => ['#e3f6ea', '#1a7a43', '📦'], 'packed' => ['#eef3f3', '#3d5050', '📦'],
            'shipped'    => ['#eaf2ff', '#1d4ed8', '🚚'], 'out_for_delivery' => ['#eaf2ff', '#1d4ed8', '🚚'],
            'delivered'  => ['#e3f6ea', '#1a7a43', '💰'], 'cancelled' => ['#fdecec', '#b42318', '⛔'], 'returned' => ['#fff4e0', '#a86400', '↩️'],
        ];
        if (!isset($map[$status])) {
            return '';
        }
        [$bg, $fg, $icon] = $map[$status];
        return '<div style="margin:10px 0;padding:12px 14px;border-radius:10px;background:' . $bg . ';color:' . $fg . ';font-weight:bold">' . $icon . ' '
            . self::esc(__('em_seller_do_' . $status, ['amount' => $earning])) . '</div>';
    }

    /** Order tracker. Cancelled / returned orders show one red line instead. */
    public static function progress(string $status): string
    {
        if (in_array($status, ['cancelled', 'returned', 'failed'], true)) {
            return '<div style="margin:10px 0;padding:10px 14px;border-radius:10px;background:#fdecec;color:#b42318;font-weight:bold">❌ ' . self::esc(__('os_' . $status)) . '</div>';
        }
        $steps = [
            ['📝', 'em_step_placed', ['pending', 'prescription_review', 'confirmed', 'processing', 'packed', 'shipped', 'out_for_delivery', 'delivered']],
            ['✔️', 'em_step_confirmed', ['confirmed', 'processing', 'packed', 'shipped', 'out_for_delivery', 'delivered']],
            ['🚚', 'em_step_shipped', ['shipped', 'out_for_delivery', 'delivered']],
            ['🏠', 'em_step_delivered', ['delivered']],
        ];
        $brand = self::brand();
        $h = '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse;margin:12px 0;table-layout:fixed"><tr>';
        foreach ($steps as [$icon, $label, $doneIn]) {
            $done = in_array($status, $doneIn, true);
            $h .= '<td style="text-align:center;vertical-align:top;padding:0 2px">'
                . '<div style="margin:0 auto 4px;width:38px;height:38px;line-height:38px;border-radius:50%;font-size:18px;'
                . ($done ? 'background:' . $brand . ';color:#fff' : 'background:#eef3f3;color:#9aabab;opacity:.55') . '">' . $icon . '</div>'
                . '<div style="height:4px;border-radius:2px;margin:0 6px 6px;background:' . ($done ? $brand : '#e3ecec') . '"></div>'
                . '<div style="font-size:12px;' . ($done ? 'color:#1f2a2a;font-weight:bold' : 'color:#8a9a9a') . '">' . self::esc(__($label)) . '</div></td>';
        }
        return $h . '</tr></table>';
    }

    /** Delivery box. */
    public static function delivery(array $o): string
    {
        $phone = (string) $o['shipping_phone'];
        return '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse;margin:10px 0;border:1px solid #e3ecec;border-radius:10px">'
            . '<tr><td style="padding:12px 14px;font-size:14px;line-height:1.7">'
            . '<div style="font-weight:bold;color:#3d5050;margin-bottom:4px">📦 ' . self::esc(__('delivery_address')) . '</div>'
            . '<div>👤 ' . self::esc($o['shipping_name']) . '</div>'
            . '<div>📞 <a href="tel:' . self::esc($phone) . '" style="color:#1f2a2a;text-decoration:none">' . self::esc($phone) . '</a></div>'
            . '<div>📍 ' . self::esc($o['shipping_address']) . (!empty($o['postcode']) ? ' - ' . self::esc($o['postcode']) : '') . '</div>'
            . '<div>🚚 ' . self::esc(__('dopt_' . ($o['delivery_option'] ?? 'standard'))) . '</div>'
            . (!empty($o['customer_note']) ? '<div>📝 ' . self::esc($o['customer_note']) . '</div>' : '')
            . '</td></tr></table>';
    }

    /** International number for wa.me links (8801XXXXXXXXX). */
    private static function wa(string $phone): string
    {
        $d = preg_replace('/\D/', '', bn_to_en_digits($phone)) ?? '';
        return str_starts_with($d, '01') ? '88' . $d : $d;
    }

    /** (admin) Who ordered, with one-tap call / WhatsApp / email links. */
    public static function customer(array $o): string
    {
        $phone = (string) ($o['customer_phone'] ?: $o['shipping_phone']);
        $email = (string) ($o['customer_email'] ?? '');
        $type = !empty($o['is_guest']) ? __('guest') : __('account');
        return '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse;margin:10px 0;border:1px solid #e3ecec;border-radius:10px">'
            . '<tr><td style="padding:12px 14px;font-size:14px;line-height:1.8">'
            . '<div style="font-weight:bold;color:#3d5050">👤 ' . self::esc(__('customer')) . ' <span style="font-weight:normal;font-size:12px;padding:1px 8px;border-radius:20px;background:#eef3f3">' . self::esc($type) . '</span></div>'
            . '<div>' . self::esc($o['customer_name']) . '</div>'
            . ($phone !== '' ? '<div>📞 <a href="tel:' . self::esc($phone) . '" style="color:' . self::brand() . '">' . self::esc($phone) . '</a> · 💬 <a href="https://wa.me/' . self::esc(self::wa($phone)) . '" style="color:#1a8a4a">WhatsApp</a></div>' : '')
            . ($email !== '' ? '<div>✉️ <a href="mailto:' . self::esc($email) . '" style="color:' . self::brand() . '">' . self::esc($email) . '</a></div>' : '')
            . '</td></tr></table>';
    }

    /** Row of buttons: [[label, url, primary?], ...] */
    public static function buttons(array $buttons): string
    {
        $h = '<table role="presentation" cellpadding="0" cellspacing="0" style="border-collapse:separate;margin:14px 0"><tr>';
        foreach ($buttons as $b) {
            [$label, $url, $primary] = $b + [2 => false];
            $h .= '<td style="padding:0 8px 8px 0"><a href="' . self::esc($url) . '" style="display:inline-block;padding:11px 18px;border-radius:8px;text-decoration:none;font-weight:bold;font-size:14px;'
                . ($primary ? 'background:' . self::brand() . ';color:#fff;border:1px solid ' . self::brand() : 'background:#fff;color:' . self::brand() . ';border:1px solid ' . self::brand()) . '">' . self::esc($label) . '</a></td>';
        }
        return $h . '</tr></table>';
    }

    /** (admin) Quick actions for a new order. */
    public static function adminActions(array $o): string
    {
        $phone = (string) ($o['customer_phone'] ?: $o['shipping_phone']);
        $b = [['🧾 ' . __('em_open_order'), Helpers::absoluteUrl(url('admin/orders/' . (int) $o['id'])), true]];
        if ($phone !== '') {
            $b[] = ['📞 ' . __('em_call_customer'), 'tel:' . $phone];
            $b[] = ['💬 WhatsApp', 'https://wa.me/' . self::wa($phone)];
        }
        return self::buttons($b);
    }

    /** All order blocks for the templates' placeholders. */
    public static function forOrder(array $o, array $items, bool $forCustomer = true): array
    {
        return [
            'items'    => self::items($items),
            'summary'  => self::summary($o, $items, $forCustomer),
            'progress' => self::progress((string) $o['status']),
            'delivery' => self::delivery($o),
            'customer' => self::customer($o),
            'actions'  => self::adminActions($o),
        ];
    }
}
