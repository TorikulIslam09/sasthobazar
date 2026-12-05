<?php /** Home: bottom banners (Admin → Banners → Home bottom). Vars: page data + $blk (block row), $blkTitle (custom title or '') */ ?>
<?= View::partial('shop/_banners', ['banners' => $bottomBanners]) ?>
