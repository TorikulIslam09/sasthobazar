<?php /** Home: banner slider. Vars: page data + $blk (block row), $blkTitle (custom title or '') */ ?>
<?= View::partial('shop/_hero', ['banners' => $banners, 'defaultSlides' => $defaultSlides]) ?>
