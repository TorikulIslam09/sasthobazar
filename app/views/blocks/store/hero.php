<?php /** Store: banner slider. Vars: page data + $blk (block row), $blkTitle (custom title or '') */ ?>
<?php if ($banners): ?>
    <?= View::partial('shop/_hero', ['banners' => $banners]) ?>
<?php endif; ?>
