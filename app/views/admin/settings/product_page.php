<?php
/** Settings → Product page: one information block shown on every product page. Vars: $input (enabled, position, title_*, body_*), $isNew, $sampleUrl */
$ro = !can('settings.edit');
?>
<?= View::partial('admin/settings/_nav', ['active' => 'product_page']) ?>
<form method="post" action="<?= e(url('admin/settings/product-page')) ?>" class="card border-0 shadow-sm">
    <?= csrf_field() ?>
    <fieldset <?= $ro ? 'disabled' : '' ?>>
    <div class="card-body">
        <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-2">
            <div>
                <h2 class="h6 fw-bold mb-1"><i class="bi bi-info-circle"></i> <?= e(__('ppi_title')) ?></h2>
                <p class="text-muted small mb-0"><?= e(__('ppi_intro')) ?></p>
            </div>
            <?php if ($sampleUrl): ?><a class="btn btn-outline-secondary btn-sm" href="<?= e($sampleUrl) ?>" target="_blank" rel="noopener"><i class="bi bi-box-arrow-up-right"></i> <?= e(__('ppi_view_product')) ?></a><?php endif; ?>
        </div>
        <?php if ($isNew): ?><div class="alert alert-info small py-2"><i class="bi bi-lightbulb"></i> <?= e(__('ppi_sample_note')) ?></div><?php endif; ?>

        <div class="row g-3 mb-3">
            <div class="col-md-6">
                <div class="form-check form-switch">
                    <input class="form-check-input" type="checkbox" role="switch" name="enabled" value="1" id="ppiOn" <?= $input['enabled'] ? 'checked' : '' ?>>
                    <label class="form-check-label fw-semibold" for="ppiOn"><?= e(__('ppi_enable')) ?></label>
                </div>
            </div>
            <div class="col-md-6">
                <label class="form-label small fw-semibold" for="ppiPos"><?= e(__('ppi_position')) ?></label>
                <select class="form-select form-select-sm" name="position" id="ppiPos">
                    <?php foreach (ProductPageInfo::POSITIONS as $pos): ?>
                        <option value="<?= e($pos) ?>" <?= $input['position'] === $pos ? 'selected' : '' ?>><?= e(__('ppi_pos_' . $pos)) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-6">
                <label class="form-label small fw-semibold" for="ppiTbn"><?= e(__('ppi_heading')) ?> (বাংলা)</label>
                <input class="form-control" id="ppiTbn" name="title_bn" maxlength="150" value="<?= e($input['title_bn']) ?>" lang="bn">
            </div>
            <div class="col-md-6">
                <label class="form-label small fw-semibold" for="ppiTen"><?= e(__('ppi_heading')) ?> (English)</label>
                <input class="form-control" id="ppiTen" name="title_en" maxlength="150" value="<?= e($input['title_en']) ?>">
            </div>
        </div>
        <div class="row g-3">
            <div class="col-lg-6"><?= View::partial('admin/cms/_editor', ['name' => 'body_bn', 'id' => 'ppiBbn', 'value' => $input['body_bn'], 'label' => __('ppi_text') . ' (বাংলা)', 'rows' => 12, 'lang' => 'bn']) ?></div>
            <div class="col-lg-6"><?= View::partial('admin/cms/_editor', ['name' => 'body_en', 'id' => 'ppiBen', 'value' => $input['body_en'], 'label' => __('ppi_text') . ' (English)', 'rows' => 12]) ?></div>
        </div>
    </div>
    <?php if (!$ro): ?><div class="card-footer bg-white text-end"><button class="btn btn-brand"><i class="bi bi-check-lg"></i> <?= e(__('save')) ?></button></div><?php endif; ?>
    </fieldset>
</form>
