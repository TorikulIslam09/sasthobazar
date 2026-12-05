<?php
/** Pagination links. Vars: $p (Paginator), $sizes (page sizes to offer; admin / seller lists) */
$sizes ??= [];
$start = max(1, $p->page - 2);
$end = min($p->pages, $p->page + 2);
?>
<div class="d-flex flex-wrap align-items-center gap-2 sb-pager">
<?php if ($sizes): ?>
    <div class="d-flex align-items-center gap-2 small text-muted">
        <span><?= e(__('pager_showing', ['from' => num($p->from()), 'to' => num($p->to()), 'total' => num($p->total)])) ?></span>
        <select class="form-select form-select-sm w-auto" aria-label="<?= e(__('pager_per_page')) ?>" onchange="location.href=this.value">
            <?php foreach ($sizes as $n): ?>
                <option value="<?= e($p->sizeUrl($n)) ?>" <?= $n === $p->perPage ? 'selected' : '' ?>><?= e(__('per_page', ['n' => num($n)])) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
<?php endif; ?>
<?php if ($p->pages > 1): ?>
<nav aria-label="Pagination">
    <ul class="pagination pagination-sm flex-wrap mb-0">
        <li class="page-item <?= $p->page <= 1 ? 'disabled' : '' ?>">
            <a class="page-link" href="<?= e($p->url(max(1, $p->page - 1))) ?>" aria-label="Previous">&laquo;</a>
        </li>
        <?php if ($start > 1): ?>
            <li class="page-item"><a class="page-link" href="<?= e($p->url(1)) ?>"><?= e(num(1)) ?></a></li>
            <?php if ($start > 2): ?><li class="page-item disabled"><span class="page-link">…</span></li><?php endif; ?>
        <?php endif; ?>
        <?php for ($i = $start; $i <= $end; $i++): ?>
            <li class="page-item <?= $i === $p->page ? 'active' : '' ?>"><a class="page-link" href="<?= e($p->url($i)) ?>"><?= e(num($i)) ?></a></li>
        <?php endfor; ?>
        <?php if ($end < $p->pages): ?>
            <?php if ($end < $p->pages - 1): ?><li class="page-item disabled"><span class="page-link">…</span></li><?php endif; ?>
            <li class="page-item"><a class="page-link" href="<?= e($p->url($p->pages)) ?>"><?= e(num($p->pages)) ?></a></li>
        <?php endif; ?>
        <li class="page-item <?= $p->page >= $p->pages ? 'disabled' : '' ?>">
            <a class="page-link" href="<?= e($p->url(min($p->pages, $p->page + 1))) ?>" aria-label="Next">&raquo;</a>
        </li>
    </ul>
</nav>
<?php endif; ?>
</div>
