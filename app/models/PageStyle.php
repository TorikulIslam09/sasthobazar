<?php
declare(strict_types=1);

/**
 * Page builder "Design" panel: CSS properties per element (widget / column / section) with Desktop / Tablet / Phone
 * values, plus custom CSS. Every value is checked against a whitelist; the CSS is written into one <style> per page.
 *
 * Stored on the node: settings.design = {d: {prop: value}, t: {...}, m: {...}}, settings.custom_css (text, "selector" = this
 * element), settings.css_class (extra class names).
 */
final class PageStyle
{
    public const DEVICES = ['d' => '', 't' => '(max-width: 991.98px)', 'm' => '(max-width: 767.98px)'];

    /** group => [property => [type, options]] (types: sel, len, lenn = may be negative, int, num, color, text, img, grid, font, shadow) */
    public const PROPS = [
        'layout' => [
            'display'         => ['sel', ['block', 'flex', 'grid', 'inline-block', 'inline-flex', 'inline', 'none']],
            'flex-direction'  => ['sel', ['row', 'row-reverse', 'column', 'column-reverse']],
            'flex-wrap'       => ['sel', ['nowrap', 'wrap', 'wrap-reverse']],
            'justify-content' => ['sel', ['flex-start', 'center', 'flex-end', 'space-between', 'space-around', 'space-evenly', 'stretch']],
            'align-items'     => ['sel', ['stretch', 'flex-start', 'center', 'flex-end', 'baseline']],
            'align-content'   => ['sel', ['stretch', 'flex-start', 'center', 'flex-end', 'space-between', 'space-around']],
            'gap'             => ['len'],
            'row-gap'         => ['len'],
            'column-gap'      => ['len'],
            'grid-template-columns' => ['grid'],
            'grid-template-rows'    => ['grid'],
            'grid-column'     => ['grid'],
            'grid-row'        => ['grid'],
            'order'           => ['int', [-99, 99]],
            'flex-grow'       => ['num', [0, 99]],
            'flex-shrink'     => ['num', [0, 99]],
            'flex-basis'      => ['len'],
            'align-self'      => ['sel', ['auto', 'stretch', 'flex-start', 'center', 'flex-end', 'baseline']],
            'justify-self'    => ['sel', ['auto', 'stretch', 'start', 'center', 'end']],
        ],
        'spacing' => [
            'margin-top' => ['lenn'], 'margin-right' => ['lenn'], 'margin-bottom' => ['lenn'], 'margin-left' => ['lenn'],
            'padding-top' => ['len'], 'padding-right' => ['len'], 'padding-bottom' => ['len'], 'padding-left' => ['len'],
        ],
        'size' => [
            'width' => ['len'], 'height' => ['len'],
            'min-width' => ['len'], 'max-width' => ['len'], 'min-height' => ['len'], 'max-height' => ['len'],
            'aspect-ratio' => ['grid'],
        ],
        'position' => [
            'position' => ['sel', ['static', 'relative', 'absolute', 'fixed', 'sticky']],
            'top' => ['lenn'], 'right' => ['lenn'], 'bottom' => ['lenn'], 'left' => ['lenn'],
            'z-index' => ['int', [-10, 9999]],
        ],
        'typography' => [
            'font-family'     => ['font'],
            'font-size'       => ['len'],
            'font-weight'     => ['sel', ['300', '400', '500', '600', '700', '800', '900']],
            'font-style'      => ['sel', ['normal', 'italic']],
            'line-height'     => ['len'],
            'letter-spacing'  => ['lenn'],
            'text-align'      => ['sel', ['left', 'center', 'right', 'justify']],
            'text-transform'  => ['sel', ['none', 'uppercase', 'lowercase', 'capitalize']],
            'text-decoration' => ['sel', ['none', 'underline', 'line-through', 'overline']],
            'color'           => ['color'],
        ],
        'background' => [
            'background-color'    => ['color'],
            'background-image'    => ['img'],
            'background-size'     => ['sel', ['cover', 'contain', 'auto', '100% 100%']],
            'background-position' => ['sel', ['center', 'top', 'bottom', 'left', 'right', 'center top', 'center bottom']],
            'background-repeat'   => ['sel', ['no-repeat', 'repeat', 'repeat-x', 'repeat-y']],
        ],
        'border' => [
            'border-width'  => ['len'],
            'border-style'  => ['sel', ['none', 'solid', 'dashed', 'dotted', 'double']],
            'border-color'  => ['color'],
            'border-radius' => ['grid'],
            'box-shadow'    => ['shadow'],
        ],
        'effects' => [
            'opacity'    => ['num', [0, 1]],
            'overflow'   => ['sel', ['visible', 'hidden', 'auto', 'scroll']],
            'cursor'     => ['sel', ['default', 'pointer', 'not-allowed', 'zoom-in']],
            'transform'  => ['grid'],
            'transition' => ['grid'],
        ],
    ];

    /** box-shadow presets */
    public const SHADOWS = [
        'sm' => '0 1px 3px rgba(0,0,0,.08), 0 1px 2px rgba(0,0,0,.06)',
        'md' => '0 6px 16px rgba(0,0,0,.10)',
        'lg' => '0 14px 34px rgba(0,0,0,.14)',
        'xl' => '0 24px 60px rgba(0,0,0,.20)',
        'none' => 'none',
    ];

    /** suggested font families (any safe family name may be typed) */
    public const FONTS = ['inherit', 'system-ui, sans-serif', 'Arial, sans-serif', 'Georgia, serif', 'Hind Siliguri, sans-serif', 'Noto Sans Bengali, sans-serif', 'Poppins, sans-serif', 'monospace'];

    private static array $css = [];

    /* ---------------------------------------------------------------- cleaning (on save) */

    /** settings.design from the editor → only known properties with valid values */
    public static function cleanDesign(mixed $v): array
    {
        $out = [];
        if (!is_array($v)) {
            return $out;
        }
        $types = self::types();
        foreach (array_keys(self::DEVICES) as $dev) {
            if (!is_array($v[$dev] ?? null)) {
                continue;
            }
            foreach ($v[$dev] as $prop => $val) {
                if (!is_string($prop) || !isset($types[$prop]) || !is_scalar($val)) {
                    continue;
                }
                $clean = self::cleanProp($types[$prop], trim((string) $val));
                if ($clean !== '') {
                    $out[$dev][$prop] = $clean;
                }
            }
        }
        return $out;
    }

    /** property => [type, options] */
    public static function types(): array
    {
        static $t = null;
        if ($t === null) {
            $t = [];
            foreach (self::PROPS as $props) {
                $t += $props;
            }
        }
        return $t;
    }

    private static function cleanProp(array $spec, string $v): string
    {
        if ($v === '' || mb_strlen($v) > 200 || preg_match('/[<>{};\\\\]|url\s*\(|expression|javascript|@import/i', $v)) {
            return '';
        }
        [$type, $opt] = $spec + [1 => null];
        $len = '/^(-?\d{1,5}(\.\d{1,3})?(px|%|em|rem|vh|vw|vmin|vmax|ch|fr)?|auto|none|fit-content|max-content|min-content|calc\([0-9a-z%+\-*\/.\s()]{1,80}\))$/i';
        switch ($type) {
            case 'sel':
                return in_array($v, (array) $opt, true) ? $v : '';
            case 'len':
            case 'lenn':
                // what people type: Bangla digits, "20 px", "20PX"
                $v = strtr($v, ['০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4', '৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9']);
                $v = preg_replace('/^(-?[\d.]+)\s+(px|%|em|rem|vh|vw|vmin|vmax|ch|fr)$/i', '$1$2', $v) ?? $v;
                if (preg_match('/^-?[\d.]+[a-z]+$/i', $v)) {
                    $v = strtolower($v);
                }
                if (!preg_match($len, $v) || ($type === 'len' && str_starts_with($v, '-'))) {
                    return '';
                }
                return preg_match('/^-?\d+(\.\d+)?$/', $v) && (float) $v != 0 ? $v . 'px' : $v; // a plain number = px
            case 'int':
                [$min, $max] = $opt;
                return preg_match('/^-?\d{1,5}$/', $v) ? (string) max($min, min($max, (int) $v)) : '';
            case 'num':
                [$min, $max] = $opt;
                return is_numeric($v) ? (string) max($min, min($max, round((float) $v, 3))) : '';
            case 'color':
                return preg_match('/^(#[0-9a-f]{3,8}|(rgb|rgba|hsl|hsla)\([0-9.,%\sdeg]{3,60}\)|transparent|currentcolor|inherit)$/i', $v) ? $v : '';
            case 'img':
                $ok = (preg_match('#^uploads/[A-Za-z0-9_\-/]+\.(jpe?g|png|webp|gif|svg)$#i', $v) && !str_contains($v, '..')) || preg_match('#^https://[^\s<>"\'()]+$#i', $v)
                    || preg_match('/^(linear|radial)-gradient\([0-9a-z#.,%\s()\-]{3,180}\)$/i', $v);
                return $ok ? $v : '';
            case 'grid': // grid templates, spans, radius, transform, transition, aspect-ratio
                return preg_match('/^[a-z0-9#.%(),\/\s\-+]{1,160}$/i', $v) ? $v : '';
            case 'font':
                return preg_match('/^[a-z0-9\s,\-\'"]{1,120}$/i', $v) ? $v : '';
            case 'shadow':
                return isset(self::SHADOWS[$v]) || preg_match('/^[a-z0-9#.%(),\s\-]{1,160}$/i', $v) ? $v : '';
        }
        return '';
    }

    /** Custom CSS: keep it CSS only (nothing that can run scripts or leave the <style> tag); braces must match. */
    public static function cleanCustom(mixed $v): string
    {
        if (!is_string($v)) {
            return '';
        }
        $css = mb_substr(str_replace(["\0", '<', '\\'], '', $v), 0, 8000);
        $css = preg_replace('/expression\s*\(|javascript\s*:|vbscript\s*:|behaviou?r\s*:|-moz-binding|@import|@charset|@namespace/i', '', $css) ?? '';
        // url(): only https:// links or our own uploads/ files
        $css = preg_replace_callback('/url\s*\(\s*([\'"]?)(.*?)\1\s*\)/i', static function ($m) {
            $u = trim($m[2]);
            return preg_match('#^(https://|uploads/)[^\s"\'()]+$#i', $u) && !str_contains($u, '..') ? 'url("' . $u . '")' : 'none';
        }, $css) ?? '';
        return substr_count($css, '{') === substr_count($css, '}') ? trim($css) : '';
    }

    public static function cleanClasses(mixed $v): string
    {
        $v = is_string($v) ? trim(preg_replace('/\s+/', ' ', $v) ?? '') : '';
        return preg_match('/^[A-Za-z][A-Za-z0-9_\- ]{0,119}$/', $v) ? $v : '';
    }

    /* ---------------------------------------------------------------- output (on render) */

    /** Class names for an element + remember its CSS for the page's <style>. */
    public static function classes(string $id, array $s, array $base = []): string
    {
        $design = is_array($s['design'] ?? null) ? $s['design'] : [];
        // the item's simple style fields (background, text colour) go here instead of inline when any screen size overrides them
        foreach ($base as $prop => $val) {
            if ((string) $val !== '' && self::sets($s, $prop) && !isset($design['d'][$prop])) {
                $design['d'][$prop] = (string) $val;
            }
        }
        $custom = (string) ($s['custom_css'] ?? '');
        $extra = trim((string) ($s['css_class'] ?? ''));
        if (!$design && $custom === '') {
            return $extra !== '' ? ' ' . $extra : '';
        }
        $cls = 'pb-n-' . $id;
        $sel = '.pb-root .' . $cls . '.' . $cls; // stronger than the widget's own styles
        foreach (self::DEVICES as $dev => $media) {
            $rules = [];
            foreach ($design[$dev] ?? [] as $prop => $val) {
                $rules[] = $prop . ':' . self::value($prop, (string) $val);
            }
            if ($rules) {
                $block = $sel . '{' . implode(';', $rules) . '}';
                self::$css[] = $media === '' ? $block : '@media ' . $media . '{' . $block . '}';
            }
        }
        if ($custom !== '') {
            $c = str_contains($custom, '{') ? $custom : 'selector{' . $custom . '}';
            $c = preg_replace_callback('#url\("uploads/#', static fn() => 'url("' . rtrim(url(''), '/') . '/uploads/', $c) ?? $c;
            self::$css[] = str_replace('selector', $sel, $c);
        }
        return ' ' . $cls . ($extra !== '' ? ' ' . $extra : '');
    }

    /** Does the design set this property on any screen size? (then the simple style field is not written inline) */
    public static function sets(array $s, string $prop): bool
    {
        foreach (array_keys(self::DEVICES) as $dev) {
            if (isset($s['design'][$dev][$prop])) {
                return true;
            }
        }
        return false;
    }

    private static function value(string $prop, string $v): string
    {
        return match (true) {
            $prop === 'background-image' => preg_match('/gradient\(/i', $v) ? $v : 'url("' . (str_starts_with($v, 'https://') ? $v : url($v)) . '")',
            $prop === 'box-shadow' && isset(self::SHADOWS[$v]) => self::SHADOWS[$v],
            $prop === 'grid-template-columns' && preg_match('/^\d{1,2}$/', $v) => 'repeat(' . max(1, min(24, (int) $v)) . ', minmax(0, 1fr))',
            default => $v,
        };
    }

    /** The page's collected CSS as one <style> (and start over). */
    public static function flush(): string
    {
        $css = implode("\n", self::$css);
        self::$css = [];
        return $css === '' ? '' : '<style data-pb-css>' . $css . '</style>';
    }

    /* ---------------------------------------------------------------- editor */

    public static function schema(): array
    {
        $groups = [];
        foreach (self::PROPS as $g => $props) {
            $list = [];
            foreach ($props as $p => $spec) {
                $list[] = ['p' => $p, 'type' => $spec[0], 'label' => __('pbd_' . str_replace('-', '_', $p)), 'options' => $spec[0] === 'sel' ? $spec[1] : null];
            }
            $groups[] = ['key' => $g, 'label' => __('pbd_g_' . $g), 'props' => $list];
        }
        return ['groups' => $groups, 'shadows' => array_keys(self::SHADOWS), 'fonts' => self::FONTS,
                'devices' => ['d' => __('pbd_dev_d'), 't' => __('pbd_dev_t'), 'm' => __('pbd_dev_m')]];
    }
}
