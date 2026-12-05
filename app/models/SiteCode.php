<?php
declare(strict_types=1);

/**
 * Settings → SEO, tracking & code:
 *  - Google Tag Manager, Google Analytics 4, Facebook (Meta) Pixel - with shop events (ViewContent, AddToCart,
 *    InitiateCheckout, Purchase) sent to all of them
 *  - verification codes (Google Search Console, Facebook domain, Bing)
 *  - custom HTML / JavaScript for <head>, the start of <body> and the footer, and custom CSS (super admin only)
 *  - fonts: one Bangla + one English Google font (English letters use the English font, Bangla letters the Bangla font)
 * Tracking and custom code run on the storefront only - never in the admin or seller panel.
 * The security policy (CSP) is widened automatically for exactly the services that are switched on.
 */
final class SiteCode
{
    /** Bangla fonts (Google Fonts) */
    public const FONTS_BN = ['Hind Siliguri', 'Noto Sans Bengali', 'Anek Bangla', 'Baloo Da 2', 'Tiro Bangla', 'Atma'];
    /** English fonts (Google Fonts); '' = use the Bangla font for English too */
    public const FONTS_EN = ['Inter', 'Poppins', 'Roboto', 'Open Sans', 'Lato', 'Nunito', 'Montserrat', 'Hind', ''];
    public const DEFAULT_BN = 'Hind Siliguri';
    public const DEFAULT_EN = 'Inter';

    /** Setting keys this tab saves: key => validation pattern ('' = free text) */
    public const KEYS = [
        'gtm_id'                => '/^GTM-[A-Z0-9]{4,12}$/',
        'ga4_id'                => '/^G-[A-Z0-9]{4,14}$/',
        'fb_pixel_id'           => '/^\d{8,20}$/',
        'google_verification'   => '/^[A-Za-z0-9_\-]{10,100}$/',
        'facebook_verification' => '/^[a-z0-9]{10,64}$/',
        'bing_verification'     => '/^[A-F0-9]{16,64}$/i',
        'font_bn'               => '',
        'font_en'               => '',
        'custom_head'           => '',
        'custom_body'           => '',
        'custom_footer'         => '',
        'custom_css'            => '',
        'csp_extra'             => '',
    ];
    /** Only the super admin may change these (they run on every page for every visitor) */
    public const CODE_KEYS = ['custom_head', 'custom_body', 'custom_footer', 'custom_css', 'csp_extra'];

    private static function s(string $k): string
    {
        return trim((string) setting($k, ''));
    }

    private static function e(string $v): string
    {
        return htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
    }

    /* ---------------- fonts (every page) ---------------- */

    public static function fontBn(): string
    {
        $f = self::s('font_bn');
        return in_array($f, self::FONTS_BN, true) ? $f : self::DEFAULT_BN;
    }

    public static function fontEn(): string
    {
        $raw = setting('font_en', null);
        if ($raw === null) {
            return self::DEFAULT_EN;
        }
        $f = trim((string) $raw);
        return in_array($f, self::FONTS_EN, true) ? $f : self::DEFAULT_EN;
    }

    /** Google Fonts link + the font stack (names only from FONTS_BN / FONTS_EN, so safe inside <style>): the English font first (it has no Bangla letters, so those use the Bangla font). */
    public static function fontsHead(): string
    {
        $families = array_values(array_unique(array_filter([self::fontEn(), self::fontBn()])));
        $q = implode('&', array_map(static fn($f) => 'family=' . str_replace(' ', '+', $f) . ':wght@400;500;600;700;800', $families));
        $stack = implode(', ', array_map(static fn($f) => "'" . $f . "'", $families)) . ", system-ui, -apple-system, 'Segoe UI', Roboto, sans-serif";
        return '<link href="https://fonts.googleapis.com/css2?' . self::e($q) . '&display=swap" rel="stylesheet">' . "\n"
            . '<style>html:root{--sb-font:' . $stack . ';--bs-body-font-family:var(--sb-font);--bs-font-sans-serif:var(--sb-font)}</style>';
    }

    /* ---------------- storefront head / body / footer ---------------- */

    public static function head(): string
    {
        $h = '';
        foreach (['google_verification' => 'google-site-verification', 'facebook_verification' => 'facebook-domain-verification', 'bing_verification' => 'msvalidate.01'] as $k => $name) {
            if (($v = self::valid($k)) !== '') {
                $h .= '<meta name="' . $name . '" content="' . self::e($v) . '">' . "\n";
            }
        }
        if (($gtm = self::valid('gtm_id')) !== '') {
            $h .= "<script>window.dataLayer=window.dataLayer||[];(function(w,d,s,l,i){w[l].push({'gtm.start':new Date().getTime(),event:'gtm.js'});var f=d.getElementsByTagName(s)[0],j=d.createElement(s),dl=l!='dataLayer'?'&l='+l:'';j.async=true;j.src='https://www.googletagmanager.com/gtm.js?id='+i+dl;f.parentNode.insertBefore(j,f);})(window,document,'script','dataLayer','" . $gtm . "');</script>\n";
        }
        if (($ga = self::valid('ga4_id')) !== '') {
            $h .= '<script async src="https://www.googletagmanager.com/gtag/js?id=' . $ga . '"></script>'
                . "<script>window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments);}gtag('js',new Date());gtag('config','" . $ga . "');" . (self::valid('gtm_id') === '' ? 'window.sbGtag=true;' : '') . "</script>\n";
        }
        if (($px = self::valid('fb_pixel_id')) !== '') {
            $h .= "<script>!function(f,b,e,v,n,t,s){if(f.fbq)return;n=f.fbq=function(){n.callMethod?n.callMethod.apply(n,arguments):n.queue.push(arguments)};if(!f._fbq)f._fbq=n;n.push=n;n.loaded=!0;n.version='2.0';n.queue=[];t=b.createElement(e);t.async=!0;t.src=v;s=b.getElementsByTagName(e)[0];s.parentNode.insertBefore(t,s)}(window,document,'script','https://connect.facebook.net/en_US/fbevents.js');fbq('init','" . $px . "');fbq('track','PageView');</script>\n";
        }
        if (($css = self::s('custom_css')) !== '') {
            $h .= '<style id="sb-custom-css">' . str_ireplace('</style', '<\/style', $css) . "</style>\n";
        }
        return $h . self::s('custom_head');
    }

    public static function bodyStart(): string
    {
        $h = '';
        if (($gtm = self::valid('gtm_id')) !== '') {
            $h .= '<noscript><iframe src="https://www.googletagmanager.com/ns.html?id=' . $gtm . '" height="0" width="0" style="display:none;visibility:hidden"></iframe></noscript>';
        }
        if (($px = self::valid('fb_pixel_id')) !== '') {
            $h .= '<noscript><img height="1" width="1" style="display:none" alt="" src="https://www.facebook.com/tr?id=' . $px . '&amp;ev=PageView&amp;noscript=1"></noscript>';
        }
        return $h . self::s('custom_body');
    }

    public static function footer(): string
    {
        return self::s('custom_footer');
    }

    /** Is any tracker on? (shop events are only sent then) */
    public static function tracking(): bool
    {
        return self::valid('gtm_id') !== '' || self::valid('ga4_id') !== '' || self::valid('fb_pixel_id') !== '';
    }

    /**
     * One shop event for every tracker: Meta Pixel (standard event), GA4 / GTM (dataLayer, GA4 e-commerce format).
     * $items: [['id' => …, 'name' => …, 'price' => …, 'qty' => …], …]
     */
    public static function event(string $fbEvent, string $gaEvent, float $value, array $items, array $extra = []): string
    {
        if (!self::tracking()) {
            return '';
        }
        $ids = array_map(static fn($i) => (string) $i['id'], $items);
        $fb = ['content_ids' => $ids, 'content_type' => 'product', 'value' => round($value, 2), 'currency' => 'BDT', 'num_items' => array_sum(array_map(static fn($i) => (int) ($i['qty'] ?? 1), $items))] + ($extra['fb'] ?? []);
        $ga = ['currency' => 'BDT', 'value' => round($value, 2), 'items' => array_map(static fn($i) => ['item_id' => (string) $i['id'], 'item_name' => (string) $i['name'], 'price' => round((float) $i['price'], 2), 'quantity' => (int) ($i['qty'] ?? 1)], $items)] + ($extra['ga'] ?? []);
        $j = static fn($v) => json_encode($v, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
        return '<script>(function(){var fb=' . $j($fb) . ',ga=' . $j($ga) . ';'
            . 'if(window.fbq)fbq("track",' . $j($fbEvent) . ',fb' . (!empty($extra['event_id']) ? ',{eventID:' . $j($extra['event_id']) . '}' : '') . ');'
            . 'window.dataLayer=window.dataLayer||[];dataLayer.push({ecommerce:null});dataLayer.push({event:' . $j($gaEvent) . ',ecommerce:ga});'
            . 'if(window.gtag&&' . (self::valid('ga4_id') !== '' && self::valid('gtm_id') === '' ? 'true' : 'false') . ')gtag("event",' . $j($gaEvent) . ',ga);})();</script>';
    }

    /** "Purchase" for an order, sent only once per order in this browser (the thank-you page can be reloaded). */
    public static function purchase(array $o, array $items): string
    {
        if (!self::tracking() || !empty($_SESSION['tracked_orders'][$o['order_no']])) {
            return '';
        }
        $_SESSION['tracked_orders'][$o['order_no']] = 1;
        $rows = array_map(static fn($i) => ['id' => (int) $i['product_id'], 'name' => (string) $i['product_name'], 'price' => (float) $i['unit_price'], 'qty' => (int) $i['quantity']], $items);
        return self::event('Purchase', 'purchase', (float) $o['grand_total'], $rows, [
            'event_id' => (string) $o['order_no'], // the same id lets Facebook drop a duplicate
            'ga'       => ['transaction_id' => (string) $o['order_no'], 'shipping' => (float) $o['shipping_total']],
        ]);
    }

    /** A saved id / code, or '' when it does not match its pattern. */
    public static function valid(string $k): string
    {
        $v = self::s($k);
        $re = self::KEYS[$k] ?? '';
        return $v !== '' && ($re === '' || preg_match($re, $v)) ? $v : '';
    }

    /* ---------------- security policy ---------------- */

    /**
     * Extra CSP sources for what is switched on: [script, connect, frame, img] host lists.
     * Custom code: every https:// host its src / href attributes name, plus the "extra domains" list.
     */
    public static function cspSources(): array
    {
        $script = $connect = $frame = $img = [];
        if (self::valid('gtm_id') !== '' || self::valid('ga4_id') !== '') {
            $script[] = 'https://www.googletagmanager.com';
            $script[] = 'https://*.googletagmanager.com';
            $connect = array_merge($connect, ['https://www.google-analytics.com', 'https://*.google-analytics.com', 'https://*.analytics.google.com', 'https://*.googletagmanager.com', 'https://www.google.com']);
            $frame[] = 'https://www.googletagmanager.com';
        }
        if (self::valid('fb_pixel_id') !== '') {
            $script[] = 'https://connect.facebook.net';
            $connect = array_merge($connect, ['https://www.facebook.com', 'https://connect.facebook.net']);
            $frame[] = 'https://www.facebook.com';
        }
        $code = self::s('custom_head') . self::s('custom_body') . self::s('custom_footer');
        if ($code !== '' && preg_match_all('#(?:src|href)\s*=\s*["\'](https://[a-z0-9.-]+\.[a-z]{2,})(?::\d+)?[/"\']#i', $code, $m)) {
            foreach (array_unique(array_map('strtolower', $m[1])) as $host) {
                $script[] = $host;
                $connect[] = $host;
                $frame[] = $host;
            }
        }
        foreach (preg_split('/[\s,]+/', self::s('csp_extra')) ?: [] as $d) {
            $d = strtolower(trim($d));
            if ($d === '') {
                continue;
            }
            if (!str_starts_with($d, 'https://')) {
                $d = 'https://' . $d;
            }
            if (preg_match('#^https://(\*\.)?[a-z0-9.-]+\.[a-z]{2,}$#', rtrim($d, '/'))) {
                $d = rtrim($d, '/');
                $script[] = $d;
                $connect[] = $d;
                $frame[] = $d;
                $img[] = $d;
            }
        }
        return array_map(static fn($l) => array_values(array_unique($l)), compact('script', 'connect', 'frame', 'img'));
    }
}
