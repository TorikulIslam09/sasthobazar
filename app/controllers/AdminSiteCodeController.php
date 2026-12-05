<?php
declare(strict_types=1);

/**
 * Admin → Settings → SEO, tracking & code: Tag Manager / Analytics / Pixel ids, verification codes,
 * fonts, and custom HTML / JS / CSS for the storefront. Custom code: super admin only.
 */
class AdminSiteCodeController extends Controller
{
    public function index(): void
    {
        $values = [];
        foreach (array_keys(SiteCode::KEYS) as $k) {
            $values[$k] = (string) setting($k, '');
        }
        if (setting('font_en', null) === null) {
            $values['font_en'] = SiteCode::DEFAULT_EN;
        }
        $old = $_SESSION['_old'] ?? null;
        $this->view('admin/settings/site_code', [
            'title'     => __('settings'),
            'input'     => is_array($old) ? array_merge($values, $old) : $values,
            'errors'    => $_SESSION['_errors'] ?? [],
            'canCode'   => Auth::isSuperAdmin(),
            'csp'       => SiteCode::cspSources(),
        ], 'admin');
        unset($_SESSION['_errors']);
        Helpers::clearOld();
    }

    public function save(): void
    {
        $canCode = Auth::isSuperAdmin();
        $errors = [];
        $save = [];
        foreach (SiteCode::KEYS as $k => $re) {
            if (in_array($k, SiteCode::CODE_KEYS, true) && !$canCode) {
                continue; // only the super admin changes code that runs for every visitor
            }
            $v = trim(str_replace("\r\n", "\n", (string) ($_POST[$k] ?? '')));
            if (in_array($k, ['google_verification', 'facebook_verification', 'bing_verification'], true)
                && preg_match('/content\s*=\s*["\']([^"\']+)["\']/i', $v, $m)) {
                $v = trim($m[1]); // the whole <meta …> tag was pasted: keep only its code
            }
            if ($k === 'gtm_id' || $k === 'ga4_id') {
                $v = strtoupper($v);
            }
            if ($v !== '' && $re !== '' && !preg_match($re, $v)) {
                $errors[$k] = __('code_bad_' . $k);
                continue;
            }
            if ($k === 'font_bn' && !in_array($v, SiteCode::FONTS_BN, true)) {
                $v = SiteCode::DEFAULT_BN;
            }
            if ($k === 'font_en' && !in_array($v, SiteCode::FONTS_EN, true)) {
                $v = SiteCode::DEFAULT_EN;
            }
            if (in_array($k, ['custom_head', 'custom_body', 'custom_footer', 'custom_css'], true) && mb_strlen($v) > 20000) {
                $errors[$k] = __('code_too_long');
                continue;
            }
            if ($k === 'custom_head' || $k === 'custom_body' || $k === 'custom_footer') {
                if (preg_match('/<\?(php|=)?/i', $v)) {
                    $errors[$k] = __('code_no_php');
                    continue;
                }
            }
            $save[$k] = [$v, 'code', 'string'];
        }
        if ($errors) {
            $_SESSION['_errors'] = $errors;
            Helpers::setOld(array_map(static fn($v) => is_scalar($v) ? (string) $v : '', $_POST));
            flash('error', __('form_has_errors'));
            redirect('admin/settings/code');
        }
        Setting::saveMany($save);
        flash('success', __('settings_saved'));
        redirect('admin/settings/code');
    }
}
