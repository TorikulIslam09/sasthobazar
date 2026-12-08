<?php
/**
 * Storefront popups (Admin → Popups): age verification + one promotional popup.
 * Vars: $page = ['path', 'home', 'category_id', 'shop'] (see Popup::matches). Script: shop.js, styles: shop.css (.sb-pop).
 */
$set = Popup::forPage($page ?? []);
$age = $set['age'];
$promo = $set['promo'];
if (!$age && !$promo) {
    return;
}
$preview = $set['preview'] ? '1' : '0';
$cls = static fn(array $p): string => ' size-' . e($p['size']) . ' anim-' . e($p['animation']);
?>
<?php if ($age):
    $n = num((int) $age['min_age']);
    $aTitle = Popup::title($age) ?: __('pop_age_title', ['age' => $n]);
    $aBody = Popup::body($age) ?: __('pop_age_body', ['age' => $n]);
    $leave = Banner::href($age['link_url']) ?: ($age['show_on'] === 'all' ? 'https://www.google.com/' : url('')); ?>
    <div class="sb-pop sb-pop-age lay-center is-open<?= $cls($age) ?>" id="sbAgePop" role="dialog" aria-modal="true" aria-labelledby="sbAgeTitle"
         data-age-key="<?= e(Popup::key($age)) ?>" data-age-days="<?= (int) $age['remember_days'] ?>" data-preview="<?= $preview ?>">
        <div class="sb-pop-box">
            <?php if ($age['image']): ?><img class="sb-pop-img" src="<?= e(url($age['image'])) ?>" alt=""><?php endif; ?>
            <div class="sb-pop-body" data-age-ask>
                <div class="sb-pop-badge"><?= e($n) ?>+</div>
                <h3 id="sbAgeTitle"><?= e($aTitle) ?></h3>
                <p><?= nl2br(e($aBody)) ?></p>
                <div class="sb-pop-actions">
                    <button type="button" class="btn btn-primary" data-age-yes><?= e(__('pop_age_yes', ['age' => $n])) ?></button>
                    <button type="button" class="btn btn-outline-secondary" data-age-no><?= e(__('pop_age_no', ['age' => $n])) ?></button>
                </div>
            </div>
            <div class="sb-pop-body" data-age-denied hidden>
                <div class="sb-pop-badge is-no"><i class="bi bi-slash-circle"></i></div>
                <h3><?= e(__('pop_age_denied_title')) ?></h3>
                <p><?= e(__('pop_age_denied', ['age' => $n])) ?></p>
                <div class="sb-pop-actions">
                    <a class="btn btn-primary" href="<?= e($leave) ?>"><?= e(__('pop_age_leave')) ?></a>
                    <button type="button" class="btn btn-link" data-age-back><?= e(__('pop_age_back')) ?></button>
                </div>
            </div>
        </div>
    </div>
<?php endif; ?>
<?php if ($promo):
    $href = Banner::href($promo['link_url']);
    $pTitle = Popup::title($promo);
    $pBody = Popup::body($promo);
    $btn = Popup::button($promo) ?: __('shop_now'); ?>
    <div class="sb-pop sb-pop-promo lay-<?= e($promo['layout']) ?><?= $cls($promo) ?><?= $promo['image'] ? ' has-img' : '' ?><?= ($pTitle !== '' || $pBody !== '') ? '' : ' img-only' ?>" id="sbPromoPop" hidden
         role="dialog" <?= $promo['layout'] === 'center' ? 'aria-modal="true"' : '' ?> aria-label="<?= e($pTitle ?: $promo['name']) ?>"
         data-pop-key="<?= e(Popup::key($promo)) ?>" data-pop-trigger="<?= e($promo['trigger_type']) ?>" data-pop-value="<?= (int) $promo['trigger_value'] ?>"
         data-pop-freq="<?= e($promo['frequency']) ?>" data-pop-device="<?= e($promo['device']) ?>" data-preview="<?= $preview ?>">
        <div class="sb-pop-box">
            <button type="button" class="sb-pop-x" data-pop-close aria-label="<?= e(__('close')) ?>">&times;</button>
            <?php if ($promo['image']): ?>
                <?php if ($href): ?><a class="sb-pop-imgwrap" href="<?= e($href) ?>" data-pop-go><?php else: ?><div class="sb-pop-imgwrap"><?php endif; ?>
                <img class="sb-pop-img" src="<?= e(url($promo['image'])) ?>" alt="<?= e($pTitle) ?>">
                <?= $href ? '</a>' : '</div>' ?>
            <?php endif; ?>
            <?php if ($pTitle !== '' || $pBody !== ''): ?>
                <div class="sb-pop-body">
                    <?php if ($pTitle !== ''): ?><h3><?= e($pTitle) ?></h3><?php endif; ?>
                    <?php if ($pBody !== ''): ?><p><?= nl2br(e($pBody)) ?></p><?php endif; ?>
                    <?php if ($href): ?><div class="sb-pop-actions"><a class="btn btn-primary" href="<?= e($href) ?>" data-pop-go><?= e($btn) ?></a></div><?php endif; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
<?php endif; ?>
