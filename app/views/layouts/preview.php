<?php
/**
 * Live preview frame (admin): the storefront's look without header / footer, for one section or one product card.
 * $content = rendered view. Nothing here is saved.
 */
$themeCss = Menu::themeCss();
?>
<!doctype html>
<html lang="<?= e(lang()) ?>">
<head>
<?= View::partial('partials/head', ['title' => $title ?? '']) ?>
<meta name="robots" content="noindex">
<link href="<?= e(asset('assets/css/shop.css')) ?>" rel="stylesheet">
<?php if ($themeCss !== ''): ?><style><?= $themeCss /* built only from validated #rrggbb values */ ?></style><?php endif; ?>
</head>
<body class="shop-body lang-<?= e(lang()) ?> lp-frame" data-lang="<?= e(lang()) ?>">
<?= $content ?>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="<?= e(asset('assets/js/dialog.js')) ?>"></script>
<script src="<?= e(asset('assets/js/app.js')) ?>"></script>
<script src="<?= e(asset('assets/js/shop.js')) ?>"></script>
</body>
</html>
