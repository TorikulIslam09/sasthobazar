<?php
declare(strict_types=1);

/** Staff and seller ID cards: what is printed on them (My profile / Employees / vendor panel / Vendors → ID card). */
final class IdCard
{
    public const BLOOD_GROUPS = ['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'];

    /** A card needs a photo (a seller may use the shop logo); everything else is optional. */
    public static function ready(array $u): bool
    {
        return self::photo($u) !== '';
    }

    private static function photo(array $u): string
    {
        $p = trim((string) ($u['avatar'] ?? ''));
        if ($p === '' && $u['user_type'] === 'vendor' && ($v = self::shop($u))) {
            $p = trim((string) ($v['logo'] ?? ''));
        }
        return $p;
    }

    /** The seller's shop (vendor accounts only). */
    public static function shop(array $u): ?array
    {
        static $cache = [];
        return $cache[(int) $u['id']] ??= (Database::getInstance()->fetch('SELECT * FROM vendors WHERE user_id = :u AND deleted_at IS NULL ORDER BY id LIMIT 1', ['u' => (int) $u['id']]) ?: null);
    }

    /** Card number: shop initials + account number, e.g. "SB-0012". */
    public static function number(array $u): string
    {
        $en = Helpers::transIn('app_name', 'en');
        preg_match_all('/[A-Z]/', ucwords($en), $m);
        $pre = substr(implode('', $m[0]), 0, 3) ?: 'ID';
        return $pre . ($u['user_type'] === 'vendor' ? 'V' : '') . '-' . str_pad((string) (int) $u['id'], 4, '0', STR_PAD_LEFT);
    }

    /** Everything the card shows, in the current language. */
    public static function data(array $u): array
    {
        $db = Database::getInstance();
        $shop = $u['user_type'] === 'vendor' ? self::shop($u) : null;
        $role = match (true) {
            $u['user_type'] === 'super_admin' => __('super_admin'),
            $shop !== null                   => VendorType::vendorLabel($shop) ?: __('idc_seller'),
            default => ($r = $db->fetch('SELECT name, name_bn FROM roles WHERE id = :id', ['id' => (int) $u['role_id']])) ? Role::label($r) : '',
        };
        $designation = trim((string) ($u['designation'] ?? ''));
        if ($shop !== null && $designation === '') { // seller: the shop they own
            $designation = __('idc_owner_of', ['shop' => tr($shop['shop_name_bn'] ?? null, (string) $shop['shop_name'])]);
        }
        $logo = (string) setting('site_logo', '');
        return [
            'id'          => (int) $u['id'],
            'number'      => self::number($u),
            'name'        => (string) $u['name'],
            'designation' => $designation,
            'tag'         => __($shop !== null ? 'idc_seller_card' : 'idc_staff_card'),
            'role'        => $role,
            'email'       => (string) ($u['email'] ?: ($shop['email'] ?? '')),
            'phone'       => (string) (($u['phone'] ?? '') ?: ($shop['phone'] ?? '')),
            'blood'       => in_array($u['blood_group'] ?? '', self::BLOOD_GROUPS, true) ? $u['blood_group'] : '',
            'photo'       => self::photo($u),
            'joined'      => $u['created_at'] ? date('d M Y', strtotime((string) $u['created_at'])) : '',
            'active'      => $u['status'] === 'active' && ($shop === null || $shop['status'] === 'approved'),
            'logo'        => $logo,
            'shop'        => __('app_name'),
            'address'     => trim((string) setting('contact_address', '')),
            'shop_phone'  => trim((string) setting('contact_phone', '')),
            'shop_email'  => trim((string) setting('contact_email', '')),
            'website'     => preg_replace('#^https?://#', '', rtrim(Helpers::absoluteUrl(''), '/')),
        ];
    }
}
