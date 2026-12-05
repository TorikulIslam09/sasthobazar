<?php
/**
 * Staff ID card, front + back, real size (CR80 portrait: 54 × 85.6 mm). Shown larger on screen, printed at real size.
 * Vars: $card (null = no photo yet), $user, $mine, $backUrl, $photoUrl (where the owner adds a photo)
 */
$back = url($backUrl);
$initials = static function (string $n): string {
    $p = preg_split('/\s+/u', trim($n)) ?: [];
    return mb_strtoupper(mb_substr($p[0] ?? '', 0, 1) . (count($p) > 1 ? mb_substr((string) end($p), 0, 1) : ''));
};
?>
<!doctype html>
<html lang="<?= e(lang()) ?>">
<head>
<?= View::partial('partials/head', ['title' => $title, 'robots' => 'noindex, nofollow']) ?>
<style>
    :root { --idc-a: #0b5f5c; --idc-b: #0e7673; --idc-c: #19b3a6; --idc-ink: #12302f; --idc-mute: #6b8584; --idc-gold: #f2b84b; --idc-red: #e11d48; --idc-red2: #fb7185; }
    body { background: radial-gradient(circle at 20% 0%, #e6f4f2, #eef2f5 55%); min-height: 100vh; }
    .idc-bar { max-width: 760px; margin: 0 auto; padding: 18px 16px 0; display: flex; gap: 8px; align-items: center; flex-wrap: wrap; }
    .idc-bar h1 { font-size: 1.1rem; margin: 0 auto 0 0; }
    .idc-sheet { display: flex; gap: 10mm; justify-content: center; flex-wrap: wrap; padding: 10mm 0 4mm; zoom: 1.55; }
    .idc-side-label { text-align: center; font-size: 2.4mm; color: var(--idc-mute); letter-spacing: .3mm; text-transform: uppercase; margin-top: 2mm; }

    /* ---- the card ---- */
    .idc { width: 54mm; height: 85.6mm; border-radius: 3.2mm; overflow: hidden; position: relative; background: #fff;
           box-shadow: 0 1.5mm 5mm rgba(14, 60, 58, .18), 0 .2mm .6mm rgba(0, 0, 0, .08);
           -webkit-print-color-adjust: exact; print-color-adjust: exact; color: var(--idc-ink); font-size: 2.3mm; line-height: 1.25; }
    .idc-head { position: relative; height: 30mm; color: #fff; padding: 3.2mm 3.4mm 0;
                background:
                    radial-gradient(circle at 88% 8%, rgba(255,255,255,.17) 0 8.5mm, transparent 8.7mm),
                    radial-gradient(circle at 104% 46%, rgba(255,255,255,.10) 0 10mm, transparent 10.2mm),
                    radial-gradient(circle at -6% 96%, rgba(255,255,255,.09) 0 9mm, transparent 9.2mm),
                    linear-gradient(140deg, var(--idc-a) 0%, var(--idc-b) 48%, var(--idc-c) 100%); }
    .idc-head::after { /* fine medical-cross pattern */
        content: ""; position: absolute; inset: 0; opacity: .09;
        background-image: linear-gradient(#fff, #fff), linear-gradient(#fff, #fff);
        background-size: .5mm 2.2mm, 2.2mm .5mm; background-position: 0 0, -.85mm .85mm; background-repeat: no-repeat; }
    .idc-wave { position: absolute; left: 0; right: 0; bottom: -.2mm; width: 100%; height: 9mm; display: block; }
    .idc-brand { display: flex; align-items: center; gap: 1.6mm; position: relative; z-index: 1; }
    .idc-logo { width: 6.4mm; height: 6.4mm; border-radius: 1.6mm; background: #fff; display: grid; place-items: center; overflow: hidden; flex-shrink: 0; }
    .idc-logo img { width: 100%; height: 100%; object-fit: contain; padding: .5mm; }
    .idc-logo i { color: var(--idc-red); font-size: 3.6mm; }
    .idc-shop { font-weight: 700; font-size: 3.1mm; letter-spacing: .1mm; line-height: 1.05; }
    .idc-tag { font-size: 1.55mm; letter-spacing: .55mm; text-transform: uppercase; opacity: .85; margin-top: .4mm; }

    .idc-photo { position: absolute; left: 50%; top: 13.2mm; transform: translateX(-50%); width: 25mm; height: 25mm; border-radius: 50%; z-index: 2;
                 padding: .9mm; background: conic-gradient(from 200deg, var(--idc-red), var(--idc-red2), var(--idc-gold), #fff3d4, var(--idc-c), var(--idc-b), var(--idc-red));
                 box-shadow: 0 1mm 2.6mm rgba(8, 60, 57, .28); }
    .idc-photo-in { width: 100%; height: 100%; border-radius: 50%; border: .8mm solid #fff; overflow: hidden; background: #e8f3f2; display: grid; place-items: center; }
    .idc-photo-in img { width: 100%; height: 100%; object-fit: cover; }
    .idc-photo-in span { font-size: 8mm; font-weight: 700; color: var(--idc-b); }
    .idc-blood { position: absolute; right: -1mm; bottom: .4mm; width: 8mm; height: 8mm; z-index: 3; display: grid; place-items: center; }
    .idc-blood svg { position: absolute; inset: 0; width: 100%; height: 100%; filter: drop-shadow(0 .3mm .5mm rgba(120, 0, 0, .35)); }
    .idc-blood b { position: relative; color: #fff; font-size: 2.05mm; margin-top: 1.4mm; letter-spacing: -.05mm; }

    .idc-body { position: absolute; left: 0; right: 0; top: 40.3mm; bottom: 8.6mm; padding: 0 3.6mm; text-align: center; overflow: hidden; }
    .idc-name { font-weight: 800; font-size: 3.7mm; line-height: 1.12; color: var(--idc-ink); max-height: 8.4mm; overflow: hidden; }
    .idc-cross { position: absolute; top: 3.2mm; right: 3.2mm; width: 5.6mm; height: 5.6mm; border-radius: 50%; background: #fff; z-index: 1;
                 box-shadow: 0 0 0 .7mm rgba(255,255,255,.25), 0 .4mm 1mm rgba(0,0,0,.18); }
    .idc-cross::before, .idc-cross::after { content: ""; position: absolute; left: 50%; top: 50%; transform: translate(-50%, -50%); background: var(--idc-red); border-radius: .3mm; }
    .idc-cross::before { width: 1.25mm; height: 3.5mm; }
    .idc-cross::after { width: 3.5mm; height: 1.25mm; }
    .idc-rule { width: 10mm; height: .6mm; border-radius: 1mm; margin: 1.1mm auto 0; background: linear-gradient(90deg, var(--idc-red), var(--idc-red2) 45%, var(--idc-c)); }
    .idc-desig { color: var(--idc-b); font-weight: 700; font-size: 2.15mm; letter-spacing: .35mm; text-transform: uppercase; margin-top: .9mm; }
    .idc-role { display: inline-block; margin-top: 1.2mm; padding: .45mm 2.1mm; border-radius: 5mm; font-size: 1.85mm; font-weight: 600;
                color: var(--idc-a); background: linear-gradient(90deg, #e3f5f2, #f1faf8); border: .2mm solid #bfe5df; }
    .idc-rows { margin-top: 2.2mm; text-align: left; display: grid; gap: 1.15mm; }
    .idc-row { display: flex; align-items: center; gap: 1.6mm; }
    .idc-ico { width: 4.2mm; height: 4.2mm; border-radius: 50%; background: #e7f5f3; color: var(--idc-b); display: grid; place-items: center; flex-shrink: 0; font-size: 2.2mm; }
    .idc-k { font-size: 1.55mm; color: var(--idc-mute); text-transform: uppercase; letter-spacing: .25mm; line-height: 1; }
    .idc-v { font-size: 2.15mm; font-weight: 600; word-break: break-all; line-height: 1.15; }
    .idc-ecg { position: absolute; left: 0; right: 0; bottom: 8.6mm; width: 100%; height: 6mm; opacity: .45; }
    .idc-foot { position: absolute; left: 0; right: 0; bottom: 0; height: 8mm; color: #fff; display: flex; align-items: center; justify-content: space-between; padding: 0 3.4mm;
                background: linear-gradient(90deg, var(--idc-a), var(--idc-b) 60%, var(--idc-c)); font-size: 1.75mm; }
    .idc-foot::before { content: ""; position: absolute; left: 0; right: 0; top: 0; height: .55mm; background: linear-gradient(90deg, var(--idc-red), var(--idc-red2) 28%, var(--idc-gold) 50%, var(--idc-red2) 72%, var(--idc-red)); }
    .idc-foot b { font-size: 2.3mm; letter-spacing: .3mm; }
    .idc-off { position: absolute; top: 9mm; right: -9mm; transform: rotate(40deg); background: #c62828; color: #fff; font-weight: 700; font-size: 1.8mm;
               letter-spacing: .4mm; padding: .6mm 10mm; z-index: 4; text-transform: uppercase; }

    /* ---- back ---- */
    .idc-back .idc-head { height: 17mm; }
    .idc-back .idc-wave { height: 6mm; }
    .idc-back-body { position: absolute; left: 0; right: 0; top: 17.5mm; bottom: 8mm; padding: 0 4mm; text-align: center; display: flex; flex-direction: column; align-items: center; }
    .idc-qr { width: 19mm; height: 19mm; padding: 1.1mm; border-radius: 2mm; background: #fff; border: .25mm solid #d5ebe8; box-shadow: 0 .5mm 1.4mm rgba(14, 60, 58, .1); display: grid; place-items: center; }
    .idc-qr svg { width: 100%; height: 100%; display: block; }
    .idc-qr-num { font-size: 1.7mm; color: var(--idc-mute); letter-spacing: .3mm; margin-top: .8mm; }
    .idc-note { font-size: 1.8mm; color: var(--idc-mute); margin-top: 2.2mm; line-height: 1.35; }
    .idc-contact { margin-top: 1.6mm; font-size: 1.95mm; line-height: 1.45; display: grid; gap: .5mm; width: 100%; }
    .idc-contact div { display: flex; gap: 1.2mm; align-items: flex-start; justify-content: center; }
    .idc-contact i { color: var(--idc-red); }
    .idc-sign { margin-top: auto; width: 26mm; padding-top: .9mm; border-top: .25mm solid #9db8b6; font-size: 1.65mm; color: var(--idc-mute); letter-spacing: .2mm; margin-bottom: 1.6mm; }

    /* Bangla: letter-spacing and capitals break joined letters; slightly larger small text */
    html[lang="bn"] .idc-tag, html[lang="bn"] .idc-k, html[lang="bn"] .idc-desig, html[lang="bn"] .idc-side-label, html[lang="bn"] .idc-sign, html[lang="bn"] .idc-foot span { letter-spacing: 0; text-transform: none; }
    html[lang="bn"] .idc-tag { font-size: 1.9mm; }
    html[lang="bn"] .idc-k { font-size: 1.8mm; }
    html[lang="bn"] .idc-desig { font-size: 2.5mm; }

    .idc-empty { max-width: 460px; margin: 40px auto; }
    @media print {
        @page { size: A4; margin: 14mm; }
        body { background: #fff; }
        .no-print { display: none !important; }
        .idc-sheet { zoom: 1; padding: 0; gap: 8mm; justify-content: flex-start; }
        .idc { box-shadow: none; outline: .2mm dashed #b8c4c4; outline-offset: 1.2mm; } /* cut line */
        .idc-side-label { display: none; }
    }
</style>
</head>
<body>
<div class="idc-bar no-print">
    <a class="btn btn-sm btn-outline-secondary" href="<?= e($back) ?>"><i class="bi bi-arrow-left"></i> <?= e(__('back')) ?></a>
    <h1 class="fw-semibold"><i class="bi bi-person-vcard" style="color:#e11d48"></i> <?= e(__(($user['user_type'] ?? '') === 'vendor' ? 'idc_seller_card' : 'idc_title')) ?></h1>
    <?php if ($card): ?>
        <button class="btn btn-sm btn-success" type="button" onclick="window.print()"><i class="bi bi-printer"></i> <?= e(__('idc_print')) ?></button>
    <?php endif; ?>
</div>

<?php if (!$card): ?>
    <div class="idc-empty card border-0 shadow-sm text-center p-4">
        <div style="font-size: 3rem" class="text-success"><i class="bi bi-person-bounding-box"></i></div>
        <h2 class="h5 mt-2"><?= e(__('idc_need_photo')) ?></h2>
        <p class="text-muted small mb-3"><?= e(__($mine ? 'idc_need_photo_mine' : 'idc_need_photo_other', ['name' => $user['name']])) ?></p>
        <?php if ($mine): ?><a class="btn btn-success" href="<?= e(url($photoUrl)) ?>"><i class="bi bi-camera"></i> <?= e(__('idc_add_photo')) ?></a><?php endif; ?>
    </div>
<?php else: $c = $card; ?>
    <?php ob_start(); ?>
        <svg class="idc-wave" viewBox="0 0 54 9" preserveAspectRatio="none" aria-hidden="true">
            <path d="M0 5.2 C 12 9.5, 24 1.2, 36 4.4 S 50 7.4, 54 3.2 L54 9 L0 9 Z" fill="rgba(255,255,255,.35)"/>
            <path d="M0 6.6 C 14 10.2, 26 3, 38 5.6 S 50 8, 54 5 L54 9 L0 9 Z" fill="#fff"/>
        </svg>
        <div class="idc-brand">
            <span class="idc-logo"><?php if ($c['logo'] !== ''): ?><img src="<?= e(url($c['logo'])) ?>" alt=""><?php else: ?><i class="bi bi-heart-pulse-fill"></i><?php endif; ?></span>
            <div><div class="idc-shop"><?= e($c['shop']) ?></div><div class="idc-tag"><?= e($c['tag']) ?></div></div>
        </div>
        <span class="idc-cross" aria-hidden="true"></span>
    <?php $head = ob_get_clean(); ?>
    <div class="idc-sheet">
        <!-- front -->
        <div>
            <div class="idc">
                <div class="idc-head"><?= $head ?></div>
                <?php if (!$c['active']): ?><div class="idc-off"><?= e(__('inactive')) ?></div><?php endif; ?>
                <div class="idc-photo">
                    <div class="idc-photo-in"><img src="<?= e(url($c['photo'])) ?>" alt="<?= e($c['name']) ?>" onerror="this.replaceWith(Object.assign(document.createElement('span'),{textContent:<?= e(json_encode($initials($c['name']))) ?>}))"></div>
                    <?php if ($c['blood'] !== ''): ?>
                        <div class="idc-blood" title="<?= e(__('blood_group')) ?>">
                            <svg viewBox="0 0 24 24"><defs><linearGradient id="bg" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#ef4b4b"/><stop offset="1" stop-color="#b3141b"/></linearGradient></defs><path d="M12 1.5 C 12 1.5, 3.5 11, 3.5 15.6 A 8.5 8.5 0 0 0 20.5 15.6 C 20.5 11, 12 1.5, 12 1.5 Z" fill="url(#bg)" stroke="#fff" stroke-width="1.6"/></svg>
                            <b><?= e($c['blood']) ?></b>
                        </div>
                    <?php endif; ?>
                </div>
                <div class="idc-body"><div class="idc-fit">
                    <div class="idc-name"><?= e($c['name']) ?></div>
                    <div class="idc-rule"></div>
                    <?php // no designation yet: the role takes its place, so the title line is never empty
                    $title = $c['designation'] !== '' ? $c['designation'] : $c['role']; ?>
                    <?php if ($title !== ''): ?><div class="idc-desig"><?= e($title) ?></div><?php endif; ?>
                    <?php if ($c['role'] !== '' && $title !== $c['role']): ?><div class="idc-role"><i class="bi bi-shield-check"></i> <?= e($c['role']) ?></div><?php endif; ?>
                    <div class="idc-rows">
                        <?php if ($c['email'] !== ''): ?><div class="idc-row"><span class="idc-ico"><i class="bi bi-envelope"></i></span><div><div class="idc-k"><?= e(__('email')) ?></div><div class="idc-v"><?= e($c['email']) ?></div></div></div><?php endif; ?>
                        <?php if ($c['phone'] !== ''): ?><div class="idc-row"><span class="idc-ico"><i class="bi bi-telephone"></i></span><div><div class="idc-k"><?= e(__('phone')) ?></div><div class="idc-v"><?= e($c['phone']) ?></div></div></div><?php endif; ?>
                        <div class="idc-row">
                            <span class="idc-ico" style="background:#fdeaea;color:#c62828"><i class="bi bi-droplet-fill"></i></span>
                            <div style="flex:1"><div class="idc-k"><?= e(__('blood_group')) ?></div><div class="idc-v"><?= e($c['blood'] !== '' ? $c['blood'] : '—') ?></div></div>
                            <span class="idc-ico"><i class="bi bi-calendar-check"></i></span>
                            <div style="flex:1"><div class="idc-k"><?= e(__('idc_joined')) ?></div><div class="idc-v"><?= e($c['joined']) ?></div></div>
                        </div>
                    </div>
                </div></div>
                <?php if ($c['phone'] === '' && mb_strlen($c['name']) <= 22): /* only when there is room */ ?>
                <svg class="idc-ecg" viewBox="0 0 54 6" preserveAspectRatio="none" aria-hidden="true"><polyline points="0,3.6 16,3.6 18,3.6 19.2,1.6 20.4,5.2 22,0.4 23.6,5.6 25,3.6 34,3.6 35.2,2.4 36.4,3.6 54,3.6" fill="none" stroke="#e11d48" stroke-width=".35" stroke-linejoin="round"/></svg>
                <?php endif; ?>
                <div class="idc-foot"><span><?= e(__('idc_id_no')) ?></span><b><?= e($c['number']) ?></b></div>
            </div>
            <div class="idc-side-label no-print"><?= e(__('idc_front')) ?></div>
        </div>

        <!-- back -->
        <div>
            <div class="idc idc-back">
                <div class="idc-head"><?= $head ?></div>
                <div class="idc-back-body">
                    <div class="idc-qr" id="idcQr" data-text="<?= e(implode("\n", array_filter([$c['shop'] . ' - ' . $c['tag'], $c['number'], $c['name'], $c['designation'], $c['role'], $c['email'], $c['blood'] !== '' ? __('blood_group') . ': ' . $c['blood'] : '']))) ?>"><i class="bi bi-qr-code" style="font-size:12mm;color:#cfe3e1"></i></div>
                    <div class="idc-qr-num"><?= e($c['number']) ?></div>
                    <div class="idc-note"><?= e(__('idc_property', ['shop' => $c['shop']])) ?></div>
                    <div class="idc-contact">
                        <?php if ($c['address'] !== ''): ?><div><i class="bi bi-geo-alt-fill"></i><span><?= e($c['address']) ?></span></div><?php endif; ?>
                        <?php if ($c['shop_phone'] !== ''): ?><div><i class="bi bi-telephone-fill"></i><span><?= e($c['shop_phone']) ?></span></div><?php endif; ?>
                        <?php if ($c['shop_email'] !== ''): ?><div><i class="bi bi-envelope-fill"></i><span><?= e($c['shop_email']) ?></span></div><?php endif; ?>
                        <div><i class="bi bi-globe2"></i><span><?= e($c['website']) ?></span></div>
                    </div>
                    <div class="idc-sign"><?= e(__('idc_signature')) ?></div>
                </div>
                <div class="idc-foot"><span><?= e(__(($user['user_type'] ?? '') === 'vendor' ? 'idc_valid_seller' : 'idc_valid_note')) ?></span><b><?= e($c['number']) ?></b></div>
            </div>
            <div class="idc-side-label no-print"><?= e(__('idc_back')) ?></div>
        </div>
    </div>
    <p class="text-center small text-muted no-print pb-4"><i class="bi bi-info-circle"></i> <?= e(__('idc_print_help')) ?></p>
    <script src="https://cdn.jsdelivr.net/npm/qrcode-generator@1.4.4/qrcode.min.js"></script>
    <script>
    document.querySelectorAll('.idc-body').forEach(function (b) { // long names / titles: shrink just enough to fit above the footer
        var w = b.querySelector('.idc-fit'), z = 1;
        while (w && b.scrollHeight > b.clientHeight + 1 && z > 0.7) { z -= 0.03; w.style.zoom = z; }
    });
    (function () { // QR on the back (offline-readable staff details); the card still works if the library cannot load
        var box = document.getElementById('idcQr');
        if (!box || typeof qrcode !== 'function') { return; }
        try {
            qrcode.stringToBytes = qrcode.stringToBytesFuncs['UTF-8'];
            var q = qrcode(0, 'M'); q.addData(box.getAttribute('data-text'), 'Byte'); q.make();
            box.innerHTML = q.createSvgTag({ cellSize: 2, margin: 0, scalable: true });
            box.querySelectorAll('path').forEach(function (el) { el.setAttribute('fill', '#0b4f4c'); });
        } catch (e) { /* keep the placeholder icon */ }
    })();
    </script>
<?php endif; ?>
</body>
</html>
