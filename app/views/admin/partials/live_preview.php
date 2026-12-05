<?php
/**
 * Live preview panel for an edit form: shows the unsaved changes as they are typed (nothing is saved).
 * Vars: $form (CSS selector of the form), $endpoint (POST url answering JSON urls), $modes (key => label, the keys of
 * that JSON), $extra (hidden values sent with the form, e.g. ['_pv_id' => 5]), $kind (remembers open / closed).
 */
$extra = $extra ?? [];
$kind = preg_replace('/[^a-z_]/', '', (string) ($kind ?? 'x'));
?>
<button type="button" class="btn btn-brand lp-toggle" data-lp-toggle aria-controls="lpPanel" aria-expanded="false">
    <i class="bi bi-eye"></i> <span><?= e(__('lp_title')) ?></span>
</button>
<aside class="lp-panel" id="lpPanel" data-lp data-form="<?= e($form) ?>" data-endpoint="<?= e($endpoint) ?>" data-kind="<?= e($kind) ?>"
       data-extra="<?= e(json_encode($extra)) ?>" data-t-updating="<?= e(__('lp_updating')) ?>" data-t-updated="<?= e(__('lp_updated')) ?>"
       data-t-failed="<?= e(__('lp_failed')) ?>" aria-label="<?= e(__('lp_title')) ?>" hidden>
    <div class="lp-head">
        <strong class="me-auto"><i class="bi bi-eye"></i> <?= e(__('lp_title')) ?> <span class="badge text-bg-warning fw-normal"><?= e(__('lp_unsaved')) ?></span></strong>
        <button type="button" class="btn btn-sm btn-light" data-lp-refresh title="<?= e(__('lp_refresh')) ?>" aria-label="<?= e(__('lp_refresh')) ?>"><i class="bi bi-arrow-clockwise"></i></button>
        <a class="btn btn-sm btn-light" href="#" target="_blank" rel="noopener" data-lp-open title="<?= e(__('lp_new_tab')) ?>" aria-label="<?= e(__('lp_new_tab')) ?>"><i class="bi bi-box-arrow-up-right"></i></a>
        <button type="button" class="btn btn-sm btn-light" data-lp-close title="<?= e(__('close')) ?>" aria-label="<?= e(__('close')) ?>"><i class="bi bi-x-lg"></i></button>
    </div>
    <div class="lp-bar">
        <?php if (count($modes) > 1): ?>
            <div class="btn-group btn-group-sm" role="group" aria-label="<?= e(__('lp_show')) ?>">
                <?php $first = true; foreach ($modes as $m => $label): ?>
                    <button type="button" class="btn btn-outline-secondary<?= $first ? ' active' : '' ?>" data-lp-mode="<?= e($m) ?>"><?= e($label) ?></button>
                <?php $first = false; endforeach; ?>
            </div>
        <?php else: ?>
            <span data-lp-mode-single="<?= e((string) array_key_first($modes)) ?>"></span>
        <?php endif; ?>
        <div class="btn-group btn-group-sm ms-auto" role="group" aria-label="<?= e(__('lp_device')) ?>">
            <button type="button" class="btn btn-outline-secondary active" data-lp-device="1280" title="<?= e(__('lp_desktop')) ?>" aria-label="<?= e(__('lp_desktop')) ?>"><i class="bi bi-display"></i></button>
            <button type="button" class="btn btn-outline-secondary" data-lp-device="820" title="<?= e(__('lp_tablet')) ?>" aria-label="<?= e(__('lp_tablet')) ?>"><i class="bi bi-tablet"></i></button>
            <button type="button" class="btn btn-outline-secondary" data-lp-device="390" title="<?= e(__('lp_phone')) ?>" aria-label="<?= e(__('lp_phone')) ?>"><i class="bi bi-phone"></i></button>
        </div>
    </div>
    <div class="lp-stage" data-lp-stage>
        <iframe title="<?= e(__('lp_title')) ?>" data-lp-frame></iframe>
    </div>
    <div class="lp-foot small text-muted"><span data-lp-status></span><span class="ms-auto"><?= e(__('lp_help')) ?></span></div>
</aside>
