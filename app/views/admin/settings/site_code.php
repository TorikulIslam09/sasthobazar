<?php
/** SEO, tracking & code. Vars: $input, $errors, $canCode, $csp */
$ro = !can('settings.edit');
$err = static fn(string $f) => isset($errors[$f]) ? '<div class="invalid-feedback d-block">' . e($errors[$f]) . '</div>' : '';
$cls = static fn(string $f) => 'form-control' . (isset($errors[$f]) ? ' is-invalid' : '');
$val = static fn(string $f) => (string) ($input[$f] ?? '');
$id = static function (string $k, string $label, string $ph, string $help) use ($cls, $val, $err): string {
    return '<div class="col-md-6"><label class="form-label small fw-semibold" for="c_' . $k . '">' . e($label) . '</label>'
        . '<input class="' . $cls($k) . ' font-monospace" id="c_' . $k . '" name="' . $k . '" value="' . e($val($k)) . '" placeholder="' . e($ph) . '" autocomplete="off" spellcheck="false">'
        . $err($k) . '<div class="form-text">' . e($help) . '</div></div>';
};
$code = static function (string $k, string $label, string $help, int $rows = 6) use ($cls, $val, $err, $canCode): string {
    return '<div class="mb-3"><label class="form-label small fw-semibold" for="c_' . $k . '">' . e($label) . '</label>'
        . '<textarea class="' . $cls($k) . ' font-monospace" style="font-size:13px" id="c_' . $k . '" name="' . $k . '" rows="' . $rows . '" spellcheck="false"' . ($canCode ? '' : ' readonly') . '>' . e($val($k)) . '</textarea>'
        . $err($k) . '<div class="form-text">' . e($help) . '</div></div>';
};
?>
<?= View::partial('admin/settings/_nav', ['active' => 'code']) ?>
<form method="post" action="<?= e(url('admin/settings/code')) ?>" novalidate>
    <?= csrf_field() ?>
    <fieldset <?= $ro ? 'disabled' : '' ?>>
    <div class="row g-3">
        <div class="col-xl-7">
            <!-- Tracking -->
            <div class="card border-0 shadow-sm mb-3">
                <div class="card-header bg-white fw-semibold"><i class="bi bi-graph-up-arrow"></i> <?= e(__('code_tracking')) ?></div>
                <div class="card-body row g-3">
                    <?= $id('fb_pixel_id', 'Facebook (Meta) Pixel ID', '123456789012345', __('code_help_pixel')) ?>
                    <?= $id('gtm_id', 'Google Tag Manager ID', 'GTM-XXXXXXX', __('code_help_gtm')) ?>
                    <?= $id('ga4_id', 'Google Analytics 4 ID', 'G-XXXXXXXXXX', __('code_help_ga4')) ?>
                    <div class="col-12"><div class="alert alert-light border small mb-0"><i class="bi bi-cart-check"></i> <?= e(__('code_events')) ?></div></div>
                </div>
            </div>
            <!-- Verification -->
            <div class="card border-0 shadow-sm mb-3">
                <div class="card-header bg-white fw-semibold"><i class="bi bi-patch-check"></i> <?= e(__('code_verify')) ?></div>
                <div class="card-body row g-3">
                    <?= $id('google_verification', 'Google Search Console', 'abc123XYZ…', __('code_help_google')) ?>
                    <?= $id('facebook_verification', 'Facebook domain verification', 'a1b2c3…', __('code_help_fbdomain')) ?>
                    <?= $id('bing_verification', 'Bing Webmaster', 'A1B2C3…', __('code_help_bing')) ?>
                    <div class="col-md-6 small">
                        <div class="fw-semibold mb-1">Sitemap</div>
                        <code class="d-block text-break"><?= e(Helpers::absoluteUrl(url('sitemap.xml'))) ?></code>
                        <div class="form-text"><?= e(__('code_help_sitemap')) ?></div>
                    </div>
                </div>
            </div>
            <!-- Custom code -->
            <div class="card border-0 shadow-sm mb-3">
                <div class="card-header bg-white fw-semibold d-flex align-items-center gap-2"><i class="bi bi-code-slash"></i> <?= e(__('code_custom')) ?>
                    <?php if (!$canCode): ?><span class="badge text-bg-secondary ms-auto"><?= e(__('code_super_only')) ?></span><?php endif; ?></div>
                <div class="card-body">
                    <div class="alert alert-warning small"><i class="bi bi-exclamation-triangle"></i> <?= e(__('code_warning')) ?></div>
                    <?= $code('custom_head', __('code_head'), __('code_help_head')) ?>
                    <?= $code('custom_body', __('code_body'), __('code_help_body'), 4) ?>
                    <?= $code('custom_footer', __('code_footer'), __('code_help_footer')) ?>
                    <?= $code('custom_css', __('code_css'), __('code_help_css'), 8) ?>
                    <?= $code('csp_extra', __('code_domains'), __('code_help_domains'), 3) ?>
                </div>
            </div>
        </div>
        <div class="col-xl-5">
            <!-- Fonts -->
            <div class="card border-0 shadow-sm mb-3">
                <div class="card-header bg-white fw-semibold"><i class="bi bi-fonts"></i> <?= e(__('code_fonts')) ?></div>
                <div class="card-body">
                    <label class="form-label small fw-semibold" for="c_font_bn"><?= e(__('code_font_bn')) ?></label>
                    <select class="form-select mb-3" id="c_font_bn" name="font_bn">
                        <?php foreach (SiteCode::FONTS_BN as $f): ?><option value="<?= e($f) ?>" <?= ($val('font_bn') ?: SiteCode::DEFAULT_BN) === $f ? 'selected' : '' ?>><?= e($f) ?></option><?php endforeach; ?>
                    </select>
                    <label class="form-label small fw-semibold" for="c_font_en"><?= e(__('code_font_en')) ?></label>
                    <select class="form-select" id="c_font_en" name="font_en">
                        <?php foreach (SiteCode::FONTS_EN as $f): ?><option value="<?= e($f) ?>" <?= $val('font_en') === $f ? 'selected' : '' ?>><?= e($f === '' ? __('code_font_same') : $f) ?></option><?php endforeach; ?>
                    </select>
                    <div class="form-text"><?= e(__('code_help_fonts')) ?></div>
                    <div class="border rounded p-3 mt-3" style="font-size:18px">
                        <div class="fw-bold">স্বাস্থ্যবাজার — SasthoBazar</div>
                        <div>নাপা এক্সট্রা ৫০০ mg · Napa Extra 500 mg · ৳২৫.০০</div>
                        <div class="small text-muted"><?= e(__('code_font_preview')) ?></div>
                    </div>
                </div>
            </div>
            <!-- What is allowed -->
            <div class="card border-0 shadow-sm mb-3">
                <div class="card-header bg-white fw-semibold"><i class="bi bi-shield-check"></i> <?= e(__('code_allowed')) ?></div>
                <div class="card-body small">
                    <p class="text-muted"><?= e(__('code_allowed_help')) ?></p>
                    <?php $all = array_values(array_unique(array_merge($csp['script'], $csp['connect'], $csp['frame']))); ?>
                    <?php if ($all): ?>
                        <ul class="mb-0 font-monospace"><?php foreach ($all as $h): ?><li><?= e($h) ?></li><?php endforeach; ?></ul>
                    <?php else: ?>
                        <span class="text-muted"><?= e(__('code_allowed_none')) ?></span>
                    <?php endif; ?>
                </div>
            </div>
            <?php if (!$ro): ?><button class="btn btn-brand w-100 mb-3"><i class="bi bi-check2"></i> <?= e(__('save')) ?></button><?php endif; ?>
            <div class="alert alert-light border small"><i class="bi bi-info-circle"></i> <?= e(__('code_no_php_note')) ?></div>
        </div>
    </div>
    </fieldset>
</form>
