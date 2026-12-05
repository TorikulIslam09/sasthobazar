<?php
/** Contact form (contact page + page builder "Contact form" widget): phone / email, then the form. */
$errs = $_SESSION['_errors'] ?? [];
unset($_SESSION['_errors']);
$ref = $_SESSION['contact_ref'] ?? null;
unset($_SESSION['contact_ref']);
$me = Auth::type() === 'customer' ? Auth::user() : null;
$val = static fn(string $k, string $d = '') => old($k, $d);
$err = static fn(string $k) => isset($errs[$k]) ? '<div class="invalid-feedback d-block">' . e($errs[$k]) . '</div>' : '';
$cls = static fn(string $k) => 'form-control' . (isset($errs[$k]) ? ' is-invalid' : ''); ?>
<div class="row g-3 mt-2">
    <div class="col-sm-6"><div class="sb-promo-hint mb-0"><i class="bi bi-telephone"></i> <a href="tel:<?= e(setting('contact_phone', '')) ?>"><?= e(num((string) setting('contact_phone', ''))) ?></a></div></div>
    <div class="col-sm-6"><div class="sb-promo-hint mb-0"><i class="bi bi-envelope"></i> <a href="mailto:<?= e(setting('contact_email', '')) ?>"><?= e(setting('contact_email', '')) ?></a></div></div>
</div>

<!-- Contact form: saved for the team, confirmation email to the visitor -->
<section class="sb-contact mt-4" id="contact-form" aria-labelledby="contactH">
    <h2 class="h5 fw-bold mb-1" id="contactH"><i class="bi bi-envelope-paper"></i> <?= e(__('contact_form_title')) ?></h2>
    <p class="text-muted small mb-3"><?= e(__('contact_form_intro')) ?></p>
    <?php if ($ref): ?>
        <div class="alert alert-success d-flex gap-2 align-items-start" role="status">
            <i class="bi bi-check-circle-fill fs-5"></i>
            <div><b><?= e(__('contact_thanks_title')) ?></b><br><?= e(__('contact_thanks_ref', ['ref' => $ref])) ?></div>
        </div>
    <?php endif; ?>
    <form method="post" action="<?= e(url('contact')) ?>" class="row g-3" novalidate>
        <?= csrf_field() ?>
        <input type="hidden" name="_t" value="<?= time() ?>">
        <div class="sb-hp" aria-hidden="true"><label for="cWebsite">Website</label><input type="text" id="cWebsite" name="website" tabindex="-1" autocomplete="off"></div>
        <div class="col-md-6">
            <label class="form-label" for="cName"><?= e(__('contact_name')) ?> *</label>
            <input class="<?= $cls('name') ?>" id="cName" name="name" value="<?= e($val('name', (string) ($me['name'] ?? ''))) ?>" maxlength="100" required autocomplete="name">
            <?= $err('name') ?>
        </div>
        <div class="col-md-6">
            <label class="form-label" for="cPhone"><?= e(__('contact_phone_label')) ?> *</label>
            <input class="<?= $cls('phone') ?>" id="cPhone" name="phone" value="<?= e($val('phone', (string) ($me['phone'] ?? ''))) ?>" maxlength="20" inputmode="tel" placeholder="01XXXXXXXXX" required autocomplete="tel">
            <?= $err('phone') ?>
        </div>
        <div class="col-12">
            <label class="form-label" for="cEmail"><?= e(__('contact_email_label')) ?> *</label>
            <input class="<?= $cls('email') ?>" type="email" id="cEmail" name="email" value="<?= e($val('email', (string) ($me['email'] ?? ''))) ?>" maxlength="190" required autocomplete="email">
            <div class="form-text"><?= e(__('contact_email_help')) ?></div>
            <?= $err('email') ?>
        </div>
        <div class="col-12">
            <label class="form-label" for="cMsg"><?= e(__('contact_message_label')) ?> *</label>
            <textarea class="<?= $cls('message') ?>" id="cMsg" name="message" rows="5" maxlength="3000" required data-count-max="3000"><?= e($val('message')) ?></textarea>
            <?= $err('message') ?>
        </div>
        <div class="col-12 d-flex flex-wrap gap-2 align-items-center">
            <button class="btn btn-primary px-4"><i class="bi bi-send"></i> <?= e(__('contact_send')) ?></button>
            <a class="btn btn-outline-secondary" href="<?= e(url('account/support/new')) ?>"><i class="bi bi-headset"></i> <?= e(__('open_ticket')) ?></a>
        </div>
    </form>
</section>
<?php Helpers::clearOld(); ?>
