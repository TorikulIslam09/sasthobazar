<?php
declare(strict_types=1);

/**
 * Product types (Admin → Catalog → Product types) and the fields each type shows on the product form.
 *
 * A field is either
 *   - bound to an existing products column (generic_name, strength, usage_instructions ...; COLUMNS below) so search,
 *     listings and old data keep working, or
 *   - a free attribute stored in product_attributes (product_id, field_key, value).
 * Values are kept per field_key, so a key shared by several types (expiry_date, ingredients ...) survives a type change.
 * The product form posts column fields by their column name and attributes as attr[key].
 */
final class ProductType
{
    /** products columns a field may be bound to => max length (0 = long text, 'rx' = the prescription switch) */
    public const COLUMNS = [
        'generic_name' => 255, 'strength' => 100, 'dosage_form' => 100, 'pack_size' => 100,
        'usage_instructions' => 0, 'indications' => 0, 'side_effects' => 0, 'requires_prescription' => 'rx',
    ];
    public const KINDS = ['text', 'textarea', 'number', 'date', 'select', 'rx'];
    public const MAX_TEXT = 255;
    public const MAX_LONG = 20000;

    /** type => [name_en, name_bn, icon, [field_key, label_en, label_bn, kind, column|null, required, on_page, options]] */
    public const DEFAULTS = [
        'medicine' => ['Medicine', 'ওষুধ', 'bi-capsule', [
            ['generic_name', 'Generic name', 'জেনেরিক নাম', 'text', 'generic_name', 1, 1, ''],
            ['strength', 'Strength', 'শক্তি (স্ট্রেংথ)', 'text', 'strength', 0, 1, ''],
            ['dosage_form', 'Dosage form', 'ডোজের ধরন', 'select', 'dosage_form', 0, 1, "Tablet\nCapsule\nSyrup\nSuspension\nInjection\nCream\nOintment\nGel\nDrops\nInhaler\nSuppository\nPowder\nSachet\nSpray"],
            ['pack_size', 'Pack size', 'প্যাক সাইজ', 'text', 'pack_size', 0, 1, ''],
            ['requires_prescription', 'Prescription required', 'প্রেসক্রিপশন লাগবে', 'rx', 'requires_prescription', 0, 1, ''],
            ['usage_instructions', 'Usage instructions', 'সেবনবিধি', 'textarea', 'usage_instructions', 0, 1, ''],
            ['indications', 'Indications', 'নির্দেশনা (কী রোগে)', 'textarea', 'indications', 0, 1, ''],
            ['side_effects', 'Side effects', 'পার্শ্বপ্রতিক্রিয়া', 'textarea', 'side_effects', 0, 1, ''],
            ['storage_instructions', 'Storage instructions', 'সংরক্ষণ পদ্ধতি', 'textarea', null, 0, 1, ''],
            ['expiry_date', 'Expiry date', 'মেয়াদ শেষের তারিখ', 'date', null, 0, 0, ''],
            ['batch_number', 'Batch number', 'ব্যাচ নম্বর', 'text', null, 0, 0, ''],
        ]],
        'beauty' => ['Beauty & Personal Care', 'সৌন্দর্য ও ব্যক্তিগত যত্ন', 'bi-stars', [
            ['item_type', 'Product type', 'পণ্যের ধরন', 'text', null, 0, 1, ''],
            ['skin_type', 'Skin type', 'ত্বকের ধরন', 'select', null, 0, 1, "All skin types\nNormal\nDry\nOily\nCombination\nSensitive"],
            ['hair_type', 'Hair type', 'চুলের ধরন', 'select', null, 0, 1, "All hair types\nNormal\nDry\nOily\nCurly\nDamaged / colored"],
            ['ingredients', 'Ingredients', 'উপাদান', 'textarea', null, 0, 1, ''],
            ['net_volume', 'Net weight / volume', 'নিট ওজন / পরিমাণ', 'text', 'pack_size', 0, 1, ''],
            ['usage_instructions', 'Usage instructions', 'ব্যবহারবিধি', 'textarea', 'usage_instructions', 0, 1, ''],
            ['country_of_origin', 'Country of origin', 'উৎপত্তির দেশ', 'text', null, 0, 1, ''],
            ['expiry_date', 'Expiry date', 'মেয়াদ শেষের তারিখ', 'date', null, 0, 0, ''],
        ]],
        'equipment' => ['Medical Equipment', 'মেডিকেল যন্ত্রপাতি', 'bi-heart-pulse', [
            ['equipment_type', 'Equipment type', 'যন্ত্রের ধরন', 'text', null, 0, 1, ''],
            ['model_number', 'Model number', 'মডেল নম্বর', 'text', null, 0, 1, ''],
            ['pack_size', 'Pack size / quantity', 'প্যাক সাইজ / পরিমাণ', 'text', 'pack_size', 0, 1, ''],
            ['specifications', 'Technical specifications', 'কারিগরি বৈশিষ্ট্য', 'textarea', null, 0, 1, ''],
            ['warranty', 'Warranty period', 'ওয়ারেন্টি', 'text', null, 0, 1, ''],
            ['power_source', 'Power source', 'পাওয়ার সোর্স', 'select', null, 0, 1, "Battery\nRechargeable battery\nElectric (AC)\nUSB\nManual / no power"],
            ['accessories', 'Included accessories', 'সাথে যা থাকে', 'textarea', null, 0, 1, ''],
            ['usage_instructions', 'Usage instructions', 'ব্যবহারবিধি', 'textarea', 'usage_instructions', 0, 1, ''],
            ['country_of_origin', 'Country of origin', 'উৎপত্তির দেশ', 'text', null, 0, 1, ''],
        ]],
        'baby' => ['Baby Food & Baby Care', 'শিশু খাদ্য ও শিশু যত্ন', 'bi-emoji-smile', [
            ['item_category', 'Product category', 'পণ্যের ক্যাটাগরি', 'text', null, 0, 1, ''],
            ['age_range', 'Age range', 'বয়সসীমা', 'text', null, 0, 1, ''],
            ['ingredients', 'Ingredients', 'উপাদান', 'textarea', null, 0, 1, ''],
            ['nutrition_info', 'Nutrition information', 'পুষ্টি তথ্য', 'textarea', null, 0, 1, ''],
            ['net_volume', 'Weight / volume', 'ওজন / পরিমাণ', 'text', 'pack_size', 0, 1, ''],
            ['feeding_instructions', 'Feeding instructions', 'খাওয়ানোর নিয়ম', 'textarea', 'usage_instructions', 0, 1, ''],
            ['storage_instructions', 'Storage instructions', 'সংরক্ষণ পদ্ধতি', 'textarea', null, 0, 1, ''],
            ['expiry_date', 'Expiry date', 'মেয়াদ শেষের তারিখ', 'date', null, 0, 0, ''],
        ]],
        'supplement' => ['Supplements & Nutrition', 'সাপ্লিমেন্ট ও পুষ্টি', 'bi-capsule-pill', [
            ['supplement_type', 'Supplement type', 'সাপ্লিমেন্টের ধরন', 'text', null, 0, 1, ''],
            ['active_ingredients', 'Active ingredients', 'সক্রিয় উপাদান', 'textarea', 'generic_name', 0, 1, ''],
            ['strength', 'Strength / dosage', 'শক্তি / ডোজ', 'text', 'strength', 0, 1, ''],
            ['dosage_form', 'Form', 'ধরন', 'select', 'dosage_form', 0, 1, "Tablet\nCapsule\nSoftgel\nPowder\nLiquid\nGummy\nSachet"],
            ['pack_size', 'Pack size', 'প্যাক সাইজ', 'text', 'pack_size', 0, 1, ''],
            ['usage_instructions', 'Usage instructions', 'সেবনবিধি', 'textarea', 'usage_instructions', 0, 1, ''],
            ['warnings', 'Warnings', 'সতর্কতা', 'textarea', 'side_effects', 0, 1, ''],
            ['expiry_date', 'Expiry date', 'মেয়াদ শেষের তারিখ', 'date', null, 0, 0, ''],
        ]],
        'home_kitchen' => ['Home & Kitchen', 'ঘর ও রান্নাঘর', 'bi-house-heart', [
            ['item_category', 'Product category', 'পণ্যের ক্যাটাগরি', 'text', null, 0, 1, ''],
            ['material', 'Material', 'উপকরণ', 'text', null, 0, 1, ''],
            ['dimensions', 'Dimensions', 'মাপ', 'text', null, 0, 1, ''],
            ['item_weight', 'Weight', 'ওজন', 'text', null, 0, 1, ''],
            ['pack_size', 'Pack size / quantity', 'প্যাক সাইজ / পরিমাণ', 'text', 'pack_size', 0, 1, ''],
            ['color', 'Color', 'রং', 'text', null, 0, 1, ''],
            ['specifications', 'Product specifications', 'বৈশিষ্ট্য', 'textarea', null, 0, 1, ''],
            ['warranty', 'Warranty', 'ওয়ারেন্টি', 'text', null, 0, 1, ''],
            ['country_of_origin', 'Country of origin', 'উৎপত্তির দেশ', 'text', null, 0, 1, ''],
        ]],
    ];

    /** Old fixed types → new type (used by the migration and by CSV files made before the change). */
    public const LEGACY = ['otc' => 'medicine', 'device' => 'equipment'];

    private static ?array $types = null;
    private static ?array $fields = null;

    private static function db(): Database
    {
        return Database::getInstance();
    }

    public static function flush(): void
    {
        self::$types = self::$fields = null;
    }

    /** slug => row, in display order (inactive ones too). */
    public static function all(): array
    {
        if (self::$types === null) {
            self::$types = [];
            try {
                foreach (self::db()->fetchAll('SELECT * FROM product_types ORDER BY sort_order, id') as $t) {
                    self::$types[$t['slug']] = $t;
                }
            } catch (Throwable $e) {
                // not migrated yet: the built-in list
                $i = 0;
                foreach (self::DEFAULTS as $slug => [$en, $bn, $icon]) {
                    self::$types[$slug] = ['id' => ++$i, 'slug' => $slug, 'name_en' => $en, 'name_bn' => $bn, 'icon' => $icon, 'is_active' => 1, 'is_system' => 1, 'sort_order' => $i];
                }
            }
        }
        return self::$types;
    }

    /** Types that can be chosen for a product ($keep = the product's current type, kept even when switched off). */
    public static function options(?string $keep = null): array
    {
        return array_filter(self::all(), static fn($t) => (int) $t['is_active'] === 1 || $t['slug'] === $keep);
    }

    public static function keys(): array
    {
        return array_keys(self::all());
    }

    public static function exists(string $slug): bool
    {
        return isset(self::all()[$slug]);
    }

    public static function get(string $slug): ?array
    {
        return self::all()[$slug] ?? null;
    }

    public static function label(?string $slug): string
    {
        $t = self::all()[(string) $slug] ?? null;
        return $t ? tr($t['name_bn'], $t['name_en']) : (string) $slug;
    }

    /** Map any value (new slug, old type, English name) to a type slug, or null. */
    public static function normalize(string $v): ?string
    {
        $v = strtolower(trim($v));
        if (self::exists($v)) {
            return $v;
        }
        if (isset(self::LEGACY[$v])) {
            return self::LEGACY[$v];
        }
        foreach (self::all() as $slug => $t) {
            if ($v === strtolower($t['name_en']) || $v === mb_strtolower((string) $t['name_bn'])) {
                return $slug;
            }
        }
        return null;
    }

    /** type slug => active fields in order. */
    public static function allFields(): array
    {
        if (self::$fields === null) {
            self::$fields = [];
            $ids = array_column(self::all(), 'slug', 'id');
            try {
                foreach (self::db()->fetchAll('SELECT * FROM product_type_fields WHERE is_active = 1 ORDER BY sort_order, id') as $f) {
                    if (isset($ids[(int) $f['type_id']])) {
                        self::$fields[$ids[(int) $f['type_id']]][] = $f;
                    }
                }
            } catch (Throwable $e) {
                self::$fields = [];
            }
        }
        return self::$fields;
    }

    public static function fields(string $slug): array
    {
        return self::allFields()[$slug] ?? [];
    }

    public static function fieldLabel(array $f): string
    {
        return tr($f['label_bn'], $f['label_en']);
    }

    /** Form input name of a field: the column name, or attr_{key} for attributes. */
    public static function inputName(array $f): string
    {
        return $f['column_name'] ? (string) $f['column_name'] : 'attr_' . $f['field_key'];
    }

    /** Choices of a select field (one per line). */
    public static function choices(array $f): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/\R/', (string) $f['options']))));
    }

    /* ---------------- product values ---------------- */

    /** field_key => value for one product. */
    public static function values(int $productId): array
    {
        if ($productId <= 0) {
            return [];
        }
        try {
            return array_column(self::db()->fetchAll('SELECT field_key, value FROM product_attributes WHERE product_id = :p', ['p' => $productId]), 'value', 'field_key');
        } catch (Throwable $e) {
            return [];
        }
    }

    /** Attribute values as form input (attr_{key} => value). */
    public static function toInput(int $productId): array
    {
        $out = [];
        foreach (self::values($productId) as $k => $v) {
            $out['attr_' . $k] = (string) $v;
        }
        return $out;
    }

    /** Read attr[key] from the POST into $in['attr_key'] (only scalars, trimmed). */
    public static function readPost(array $in): array
    {
        foreach ((array) ($_POST['attr'] ?? []) as $k => $v) {
            if (is_string($k) && preg_match('/^[a-z][a-z0-9_]{0,49}$/', $k) && is_scalar($v)) {
                $in['attr_' . $k] = trim((string) $v);
            }
        }
        return $in;
    }

    /** Errors for the fields of the chosen type (keys = input names). */
    public static function validate(string $slug, array $in): array
    {
        $errors = [];
        foreach (self::fields($slug) as $f) {
            $name = self::inputName($f);
            $val = (string) ($in[$name] ?? '');
            if ($f['kind'] === 'rx') {
                continue;
            }
            if ($val === '') {
                if ((int) $f['is_required']) {
                    $errors[$name] = __('v_required');
                }
                continue;
            }
            $max = $f['column_name'] ? (int) (self::COLUMNS[$f['column_name']] ?? 255) : 0;
            $max = $max > 0 ? $max : ($f['kind'] === 'textarea' ? self::MAX_LONG : self::MAX_TEXT);
            if (mb_strlen($val) > $max) {
                $errors[$name] = __('v_max', ['n' => $max]);
            } elseif ($f['kind'] === 'number' && !is_numeric($val)) {
                $errors[$name] = __('v_numeric');
            } elseif ($f['kind'] === 'date' && (!($d = DateTime::createFromFormat('!Y-m-d', $val)) || $d->format('Y-m-d') !== $val)) {
                $errors[$name] = __('v_date');
            }
        }
        return $errors;
    }

    /**
     * products columns to write for the chosen type: the bound columns of its fields.
     * The prescription flag is 0 for a type without the prescription field.
     */
    public static function columnValues(string $slug, array $in): array
    {
        $out = [];
        $hasRx = false;
        foreach (self::fields($slug) as $f) {
            $col = $f['column_name'];
            if (!$col || !array_key_exists($col, self::COLUMNS)) {
                continue;
            }
            if (self::COLUMNS[$col] === 'rx') {
                $hasRx = true;
                $out[$col] = ($in[$col] ?? '') === '1' ? 1 : 0;
                continue;
            }
            $out[$col] = ($in[$col] ?? '') !== '' ? (string) $in[$col] : null;
        }
        if (!$hasRx) {
            $out['requires_prescription'] = 0;
        }
        return $out;
    }

    /** Save the attribute fields of the chosen type (other keys are left as they are, so nothing is lost). */
    public static function saveValues(int $productId, string $slug, array $in): void
    {
        $db = self::db();
        foreach (self::fields($slug) as $f) {
            if ($f['column_name']) {
                continue;
            }
            $val = (string) ($in['attr_' . $f['field_key']] ?? '');
            if ($val === '') {
                $db->query('DELETE FROM product_attributes WHERE product_id = :p AND field_key = :k', ['p' => $productId, 'k' => $f['field_key']]);
            } else {
                $db->query(
                    'INSERT INTO product_attributes (product_id, field_key, value) VALUES (:p, :k, :v) ON DUPLICATE KEY UPDATE value = VALUES(value)',
                    ['p' => $productId, 'k' => $f['field_key'], 'v' => $val]
                );
            }
        }
    }

    /** Do the posted attribute values of the type differ from the saved ones? (seller edits go back for review) */
    public static function changed(int $productId, string $slug, array $in): bool
    {
        $saved = self::values($productId);
        foreach (self::fields($slug) as $f) {
            if (!$f['column_name'] && (string) ($in['attr_' . $f['field_key']] ?? '') !== (string) ($saved[$f['field_key']] ?? '')) {
                return true;
            }
        }
        return false;
    }

    /**
     * Rows for the product page: [label, value, long?] of the type's fields that have a value and are shown to
     * customers. $skip = columns the page already shows elsewhere.
     */
    public static function display(array $p, array $skip = []): array
    {
        $vals = self::values((int) $p['id']);
        $rows = [];
        foreach (self::fields((string) $p['product_type']) as $f) {
            if (!(int) $f['show_on_page'] || $f['kind'] === 'rx' || in_array($f['column_name'], $skip, true)) {
                continue;
            }
            $v = trim((string) ($f['column_name'] ? ($p[$f['column_name']] ?? '') : ($vals[$f['field_key']] ?? '')));
            if ($v === '') {
                continue;
            }
            if ($f['kind'] === 'date') {
                $v = dt($v, 'd M Y');
            }
            $rows[$f['field_key']] = [self::fieldLabel($f), $v, $f['kind'] === 'textarea'];
        }
        return $rows;
    }

    /** Guess a type from category words (CSV import, old 'general' products). */
    public static function guessFromText(string $text, bool $rx = false): string
    {
        $t = mb_strtolower($text);
        $rules = [
            'equipment'    => '/device|equipment|thermomet|monitor|oximet|glucomet|nebuli|first aid|bandage|healthcare/u',
            'baby'         => '/baby|mom|infant|diaper|kid|child/u',
            'supplement'   => '/supplement|nutrition|vitamin|protein|whey|mineral/u',
            'home_kitchen' => '/home|kitchen|clean|household|disinfect/u',
            'medicine'     => '/medicine|homeopath|herbal|unani|ayurved|veterinar|antibiot|drug|pharma|tablet|syrup|capsule/u',
            'beauty'       => '/beauty|personal|skin|hair|cosmetic|wellness|care/u',
        ];
        foreach ($rules as $slug => $re) {
            if (self::exists($slug) && preg_match($re, $t)) {
                return $slug;
            }
        }
        return $rx ? 'medicine' : (self::exists('beauty') ? 'beauty' : (self::keys()[0] ?? 'medicine'));
    }
}
