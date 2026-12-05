<?php /** Vars: $d (brands with product counts) */ ?>
<?= View::partial('shop/_brand_grid', ['brands' => $d]) ?>
<div class="text-center mt-3"><a href="<?= e(url('brands')) ?>" class="btn btn-outline-primary btn-sm rounded-pill px-3"><?= e(__('all_brands')) ?> <i class="bi bi-arrow-right"></i></a></div>
