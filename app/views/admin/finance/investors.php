<?php
/** Investors list + add form. Vars: $rows, $total, $input, $errors */
$canEdit = can('investors.edit');
$err = static fn(string $k) => isset($errors[$k]) ? '<div class="invalid-feedback d-block">' . e($errors[$k]) . '</div>' : '';
$val = static fn(string $k) => (string) ($input[$k] ?? '');
$q = Helpers::str('q');
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
        <h1 class="h4 mb-0"><i class="bi bi-person-vcard"></i> <?= e(__('fin_investors')) ?></h1>
        <div class="small text-muted"><?= e(__('fin_investors_help')) ?></div>
    </div>
    <div class="d-flex gap-2">
        <?php if ($canEdit): ?><button class="btn btn-brand btn-sm" data-bs-toggle="collapse" data-bs-target="#fInvestor"><i class="bi bi-person-plus"></i> <?= e(__('fin_add_investor')) ?></button><?php endif; ?>
        <?php if (can('fin_reports.view')): ?><a class="btn btn-outline-secondary btn-sm" href="<?= e(url('admin/finance/reports/investors')) ?>"><i class="bi bi-download"></i> <?= e(__('rp_investors')) ?></a><?php endif; ?>
    </div>
</div>
<?= View::partial('admin/finance/_nav', ['active' => 'investors']) ?>

<?php if ($canEdit): ?>
    <form method="post" action="<?= e(url('admin/finance/investors')) ?>" class="collapse card border-0 shadow-sm mb-3 <?= $errors ? 'show' : '' ?>" id="fInvestor" novalidate>
        <?= csrf_field() ?>
        <div class="card-header bg-white fw-semibold small"><?= e(__('fin_add_investor')) ?></div>
        <div class="card-body row g-2">
            <div class="col-md-4"><label class="form-label small mb-1"><?= e(__('fin_full_name')) ?> *</label><input class="form-control form-control-sm" name="name" maxlength="150" value="<?= e($val('name')) ?>" required><?= $err('name') ?></div>
            <div class="col-md-4"><label class="form-label small mb-1"><?= e(__('phone')) ?> *</label><input class="form-control form-control-sm" name="phone" inputmode="tel" maxlength="20" value="<?= e($val('phone')) ?>" placeholder="01XXXXXXXXX" required><?= $err('phone') ?></div>
            <div class="col-md-4"><label class="form-label small mb-1"><?= e(__('email')) ?></label><input class="form-control form-control-sm" type="email" name="email" maxlength="150" value="<?= e($val('email')) ?>"><?= $err('email') ?></div>
            <div class="col-md-6"><label class="form-label small mb-1"><?= e(__('address')) ?></label><input class="form-control form-control-sm" name="address" maxlength="255" value="<?= e($val('address')) ?>"></div>
            <div class="col-md-6"><label class="form-label small mb-1"><?= e(__('notes')) ?></label><input class="form-control form-control-sm" name="notes" maxlength="2000" value="<?= e($val('notes')) ?>"></div>
        </div>
        <div class="card-footer bg-white"><button class="btn btn-brand btn-sm"><i class="bi bi-check2"></i> <?= e(__('save')) ?></button></div>
    </form>
<?php endif; ?>

<div class="row g-3 mb-3">
    <div class="col-6 col-md-3"><div class="card stat-card border-0 shadow-sm h-100"><div class="card-body"><div class="small text-muted"><?= e(__('fin_investors')) ?></div><div class="fs-5 fw-semibold"><?= e(num(count($rows))) ?></div></div></div></div>
    <div class="col-6 col-md-3"><div class="card stat-card border-0 shadow-sm h-100"><div class="card-body"><div class="small text-muted"><?= e(__('fin_total_invested')) ?></div><div class="fs-5 fw-semibold"><?= e(money(array_sum(array_column($rows, 'invested')))) ?></div></div></div></div>
    <div class="col-6 col-md-3"><div class="card stat-card border-0 shadow-sm h-100"><div class="card-body"><div class="small text-muted"><?= e(__('fin_total_withdrawn')) ?></div><div class="fs-5 fw-semibold"><?= e(money(array_sum(array_column($rows, 'withdrawn')))) ?></div></div></div></div>
    <div class="col-6 col-md-3"><div class="card stat-card border-0 shadow-sm h-100"><div class="card-body"><div class="small text-muted"><?= e(__('fin_net_investment')) ?></div><div class="fs-5 fw-semibold"><?= e(money($total)) ?></div></div></div></div>
</div>

<div class="card border-0 shadow-sm">
    <div class="card-header bg-white">
        <form method="get" class="d-flex gap-2" role="search">
            <input class="form-control form-control-sm" name="q" value="<?= e($q) ?>" placeholder="<?= e(__('fin_search_investor')) ?>" style="max-width: 320px">
            <button class="btn btn-sm btn-outline-secondary"><i class="bi bi-search"></i></button>
        </form>
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0 small">
            <thead class="table-light"><tr><th><?= e(__('fin_investor')) ?></th><th class="text-end"><?= e(__('fin_total_invested')) ?></th><th class="text-end"><?= e(__('fin_total_withdrawn')) ?></th><th class="text-end"><?= e(__('fin_balance')) ?></th><th class="text-end"><?= e(__('fin_share')) ?></th><th><?= e(__('fin_last_date')) ?></th><th></th></tr></thead>
            <tbody>
            <?php if (!$rows): ?><tr><td colspan="7" class="text-center text-muted py-4"><?= e(__('fin_no_investors')) ?></td></tr><?php endif; ?>
            <?php foreach ($rows as $r): ?>
                <tr class="<?= (int) $r['is_active'] ? '' : 'text-muted' ?>">
                    <td><a class="fw-semibold text-decoration-none" href="<?= e(url('admin/finance/investors/' . (int) $r['id'])) ?>"><?= e($r['name']) ?></a>
                        <div class="text-muted"><?= e($r['phone']) ?><?= $r['email'] ? ' · ' . e($r['email']) : '' ?></div></td>
                    <td class="text-end text-nowrap"><?= e(money($r['invested'])) ?></td>
                    <td class="text-end text-nowrap"><?= e(money($r['withdrawn'])) ?></td>
                    <td class="text-end text-nowrap fw-semibold"><?= e(money($r['balance'])) ?></td>
                    <td class="text-end"><?= $total > 0 ? e(num(number_format($r['balance'] / $total * 100, 1))) . '%' : '—' ?></td>
                    <td class="text-nowrap"><?= $r['last_date'] ? e(dt($r['last_date'], 'd M Y')) : '—' ?></td>
                    <td class="text-end text-nowrap">
                        <?php if (can('investments.create') && (int) $r['is_active']): ?><a class="btn btn-outline-primary btn-sm py-0" href="<?= e(url('admin/finance/investments/create?investor=' . (int) $r['id'])) ?>" title="<?= e(__('fin_add_investment')) ?>"><i class="bi bi-plus-lg"></i></a><?php endif; ?>
                        <a class="btn btn-outline-secondary btn-sm py-0" href="<?= e(url('admin/finance/investors/' . (int) $r['id'])) ?>"><i class="bi bi-eye"></i></a>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
