<?php
/** Financial reports list. */
?>
<div class="mb-3">
    <h1 class="h4 mb-0"><i class="bi bi-file-earmark-bar-graph"></i> <?= e(__('fin_reports')) ?></h1>
    <div class="small text-muted"><?= e(__('fin_reports_help')) ?></div>
</div>
<?= View::partial('admin/finance/_nav', ['active' => 'reports']) ?>
<div class="row g-3">
    <?php foreach (FinanceReports::LIST as $k => [$icon]): ?>
        <div class="col-sm-6 col-lg-4">
            <a class="card border-0 shadow-sm h-100 text-reset text-decoration-none" href="<?= e(url('admin/finance/reports/' . $k)) ?>">
                <div class="card-body d-flex gap-3">
                    <i class="bi <?= e($icon) ?> fs-3 brand-text"></i>
                    <div>
                        <div class="fw-semibold"><?= e(__('rp_' . $k)) ?></div>
                        <div class="small text-muted"><?= e(__('rpd_' . $k)) ?></div>
                    </div>
                </div>
            </a>
        </div>
    <?php endforeach; ?>
</div>
<p class="small text-muted mt-3"><i class="bi bi-filetype-pdf"></i> <?= e(__('fin_export_formats')) ?></p>
