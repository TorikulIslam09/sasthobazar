<?php
/** Date range bar with presets. Vars: $f (from, to), $base (path), $extra (hidden inputs: name => value) */
$extra ??= [];
$keep = array_filter($extra, static fn($v) => $v !== '' && $v !== null);
?>
<form method="get" action="<?= e(url($base)) ?>" class="d-flex flex-wrap align-items-end gap-2 mb-3 d-print-none">
    <?php foreach ($keep as $k => $v): ?><input type="hidden" name="<?= e($k) ?>" value="<?= e((string) $v) ?>"><?php endforeach; ?>
    <div class="d-flex flex-wrap gap-1">
        <?php foreach (Reports::presets() as $p => [$pf, $pt]): $on = $f['from'] === $pf && $f['to'] === $pt; ?>
            <a class="btn btn-sm <?= $on ? 'btn-brand' : 'btn-outline-secondary' ?>" href="<?= e(url($base) . '?' . http_build_query($keep + ['from' => $pf, 'to' => $pt])) ?>"><?= e(__('rp_preset_' . $p)) ?></a>
        <?php endforeach; ?>
    </div>
    <div>
        <label class="form-label small mb-0" for="rfrom"><?= e(__('from')) ?></label>
        <input class="form-control form-control-sm" type="date" id="rfrom" name="from" value="<?= e($f['from']) ?>">
    </div>
    <div>
        <label class="form-label small mb-0" for="rto"><?= e(__('to')) ?></label>
        <input class="form-control form-control-sm" type="date" id="rto" name="to" value="<?= e($f['to']) ?>">
    </div>
    <button class="btn btn-sm btn-brand"><i class="bi bi-funnel"></i> <?= e(__('apply')) ?></button>
</form>
