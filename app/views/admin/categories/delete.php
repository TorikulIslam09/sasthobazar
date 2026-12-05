<?php
/** Delete a category: choose what happens to its subcategories and products.
 *  Vars: $cat, $subCount (all levels below), $children (direct), $products (incl. subcategories), $ordered, $targets, $parent */
$opt = static function (array $targets, ?int $selected = null): string {
    $out = '';
    foreach ($targets as $c) {
        $out .= '<option value="' . (int) $c['id'] . '"' . ($selected === (int) $c['id'] ? ' selected' : '') . '>'
            . e(Category::pathOf((int) $c['id']) ?: Category::label($c)) . '</option>';
    }
    return $out;
};
$canDelProducts = can('products.delete');
?>
<div class="mb-3">
    <a href="<?= e(url('admin/categories')) ?>" class="small text-decoration-none"><i class="bi bi-arrow-left"></i> <?= e(__('categories')) ?></a>
    <h1 class="h4 mb-0 text-danger"><i class="bi bi-trash"></i> <?= e(__('cat_delete_title', ['name' => Category::label($cat)])) ?></h1>
</div>
<form method="post" action="<?= e(url('admin/categories/' . (int) $cat['id'] . '/delete')) ?>" class="card border-0 shadow-sm" style="max-width: 760px" data-confirm="<?= e(__('cat_delete_confirm')) ?>" data-confirm-danger="1">
    <?= csrf_field() ?>
    <div class="card-body">
        <div class="row g-2 mb-3 small">
            <div class="col-sm-4"><div class="border rounded p-2 text-center"><div class="fs-4 fw-bold"><?= e(num($subCount)) ?></div><?= e(__('cat_subcategories')) ?></div></div>
            <div class="col-sm-4"><div class="border rounded p-2 text-center"><div class="fs-4 fw-bold"><?= e(num($products)) ?></div><?= e(__('cat_products_inside')) ?></div></div>
            <div class="col-sm-4"><div class="border rounded p-2 text-center"><div class="fs-4 fw-bold"><?= e(num($ordered)) ?></div><?= e(__('cat_products_ordered')) ?></div></div>
        </div>

        <?php if ($children > 0): ?>
            <h2 class="h6 fw-bold"><?= e(__('cat_q_children', ['n' => num($subCount)])) ?></h2>
            <div class="form-check"><input class="form-check-input" type="radio" name="children_action" value="move" id="cm" checked data-cat-choice><label class="form-check-label" for="cm"><?= e(__('cat_children_move')) ?></label></div>
            <div class="ms-4 my-2" data-cat-when="children_action:move">
                <select class="form-select form-select-sm" name="children_target" aria-label="<?= e(__('cat_children_move')) ?>">
                    <option value="<?= $parent ? (int) $parent['id'] : '' ?>"><?= e($parent ? __('cat_to_parent', ['name' => Category::label($parent)]) : __('cat_to_top')) ?></option>
                    <?php if ($parent): ?><option value=""><?= e(__('cat_to_top')) ?></option><?php endif; ?>
                    <?= $opt(array_filter($targets, static fn($c) => !$parent || (int) $c['id'] !== (int) $parent['id'])) ?>
                </select>
            </div>
            <div class="form-check mb-3"><input class="form-check-input" type="radio" name="children_action" value="delete" id="cd" data-cat-choice><label class="form-check-label" for="cd"><?= e(__('cat_children_delete', ['n' => num($subCount)])) ?></label></div>
        <?php endif; ?>

        <?php if ($products > 0): ?>
            <h2 class="h6 fw-bold"><?= e(__('cat_q_products')) ?></h2>
            <div class="form-check"><input class="form-check-input" type="radio" name="products_action" value="move" id="pm" checked data-cat-choice><label class="form-check-label" for="pm"><?= e(__('cat_products_move')) ?></label></div>
            <div class="ms-4 my-2" data-cat-when="products_action:move">
                <select class="form-select form-select-sm" name="products_target" aria-label="<?= e(__('cat_products_move')) ?>">
                    <option value=""><?= e(__('select')) ?>…</option>
                    <?= $opt($targets, $parent ? (int) $parent['id'] : null) ?>
                </select>
                <div class="form-text"><?= e(__('cat_products_move_help')) ?></div>
            </div>
            <div class="form-check"><input class="form-check-input" type="radio" name="products_action" value="delete" id="pd" <?= $canDelProducts ? '' : 'disabled' ?> data-cat-choice><label class="form-check-label" for="pd"><?= e(__('cat_products_delete', ['n' => num($products)])) ?></label></div>
            <div class="form-text ms-4 mb-2"><?= e($canDelProducts ? __('cat_products_delete_help', ['n' => num($ordered)]) : __('cat_need_product_delete')) ?></div>
        <?php endif; ?>

        <?php if ($children === 0 && $products === 0): ?>
            <p class="mb-0"><?= e(__('cat_empty_ok')) ?></p>
        <?php endif; ?>
    </div>
    <div class="card-footer bg-white d-flex gap-2">
        <button class="btn btn-danger"><i class="bi bi-trash"></i> <?= e(__('cat_delete_btn')) ?></button>
        <a class="btn btn-link" href="<?= e(url('admin/categories')) ?>"><?= e(__('cancel')) ?></a>
    </div>
</form>
<script>
document.querySelectorAll('[data-cat-choice]').forEach(function (r) {
    var sync = function () {
        document.querySelectorAll('[data-cat-when]').forEach(function (box) {
            var p = box.getAttribute('data-cat-when').split(':'), c = document.querySelector('input[name="' + p[0] + '"]:checked');
            box.hidden = !c || c.value !== p[1];
        });
    };
    r.addEventListener('change', sync); sync();
});
</script>
