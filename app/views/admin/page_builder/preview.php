<?php /** One unsaved section alone (live preview frame). Vars: $html, $page */ ?>
<main class="container sb-main sb-page-<?= e(preg_replace('/[^a-z0-9-]+/', '-', (string) $page)) ?>" style="padding-top: 18px">
    <?php if (trim($html) === ''): ?>
        <div class="text-center text-muted py-5 small"><i class="bi bi-eye-slash fs-3 d-block mb-2"></i><?= e(__('lp_nothing')) ?></div>
    <?php else: ?>
        <?= $html ?>
    <?php endif; ?>
</main>
