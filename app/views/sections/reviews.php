<?php
/**
 * Customer reviews - testimonial style: centred heading (badge, title, subtitle), optional rating summary,
 * cards (3 / 2 / 1 per view) with quote mark, stars, review, customer photo or initials, name, verified buyer + district.
 * Vars: $s, $set, $d [rows, total, avg, happy, dist], $t
 */
$showSummary = !empty($set['show_summary']);
$showProduct = !empty($set['show_product']);
$grid = ($set['layout'] ?? 'scroll') === 'grid';
$rid = 'rv' . (int) $s['id'];
$title = Section::title($s);
$badge = $t('badge');
$subtitle = $t('subtitle');
// public name: "Rahim Uddin" -> "Rahim U."
$short = static function (string $name): string {
    $parts = preg_split('/\s+/', trim($name)) ?: [''];
    return $parts[0] . (count($parts) > 1 ? ' ' . mb_substr((string) end($parts), 0, 1) . '.' : '');
};
$initials = static function (string $name): string {
    $parts = array_values(array_filter(preg_split('/\s+/', trim($name)) ?: []));
    $i = mb_substr($parts[0] ?? '?', 0, 1) . (count($parts) > 1 ? mb_substr((string) end($parts), 0, 1) : '');
    return mb_strtoupper($i);
};
$stars = static function (float $n): string {
    $out = '';
    for ($i = 1; $i <= 5; $i++) {
        $out .= '<i class="bi ' . ($n >= $i ? 'bi-star-fill' : ($n >= $i - 0.5 ? 'bi-star-half' : 'bi-star')) . '"></i>';
    }
    return $out;
};
?>
<div class="sb-tm">
    <?php if ($badge !== '' || $title !== '' || $subtitle !== ''): ?>
        <div class="sb-tm-head">
            <?php if ($badge !== ''): ?><span class="sb-tm-badge"><?= e($badge) ?></span><?php endif; ?>
            <?php if ($title !== ''): ?><h2><?= e($title) ?></h2><?php endif; ?>
            <?php if ($subtitle !== ''): ?><p><?= nl2br(e($subtitle)) ?></p><?php endif; ?>
        </div>
    <?php endif; ?>

    <?php if ($showSummary && $d['total'] > 0): ?>
        <div class="sb-tm-summary">
            <b><?= e(num(number_format($d['avg'], 1))) ?></b>
            <span class="sb-tm-stars" aria-label="<?= e(__('rating_n_of_5', ['n' => num(number_format($d['avg'], 1))])) ?>"><?= $stars($d['avg']) ?></span>
            <span><?= e(__('rv_based_on', ['n' => num($d['total'])])) ?> · <?= e(num($d['happy'])) ?>% <?= e(__('rv_recommend')) ?></span>
        </div>
    <?php endif; ?>

    <div class="sb-tm-wrap<?= $grid ? ' is-grid' : '' ?>">
        <div class="sb-tm-track" id="<?= $rid ?>">
            <?php foreach ($d['rows'] as $i => $r):
                $city = tr($r['city_bn'] ?? null, $r['city_en'] ?? null);
                $long = mb_strlen((string) $r['comment']) > 180; ?>
                <figure class="sb-tm-card sb-rv-card">
                    <span class="sb-tm-quote" aria-hidden="true">&rdquo;</span>
                    <div>
                        <div class="sb-tm-stars" aria-label="<?= e(__('rating_n_of_5', ['n' => num((int) $r['rating'])])) ?>"><?= $stars((float) $r['rating']) ?></div>
                        <?php if ($r['title']): ?><b class="d-block mb-1"><?= e($r['title']) ?></b><?php endif; ?>
                        <blockquote class="sb-tm-text<?= $long ? ' clamp' : '' ?>">“<?= e((string) $r['comment']) ?>”</blockquote>
                        <?php if ($long): ?><button type="button" class="sb-rv-more" data-rv-more><?= e(__('rv_read_more')) ?></button><?php endif; ?>
                        <?php if ($showProduct): ?>
                            <a class="sb-tm-product" href="<?= e(url('product/' . rawurlencode($r['slug']))) ?>"><i class="bi bi-bag"></i> <?= e(tr($r['name_bn'], $r['name_en'])) ?></a>
                        <?php endif; ?>
                    </div>
                    <figcaption class="sb-tm-author">
                        <?php if (!empty($r['avatar'])): ?>
                            <img class="sb-tm-avatar" src="<?= e(url($r['avatar'])) ?>" alt="" loading="lazy">
                        <?php else: ?>
                            <span class="sb-tm-avatar sb-tm-initials<?= $i % 2 ? ' alt' : '' ?>" aria-hidden="true"><?= e($initials((string) $r['customer'])) ?></span>
                        <?php endif; ?>
                        <span class="min-w-0">
                            <b class="d-block text-truncate"><?= e($short((string) $r['customer'])) ?></b>
                            <?php if ((int) $r['is_verified_purchase']): ?>
                                <small class="sb-tm-verified"><i class="bi bi-check-lg"></i> <?= e(__('verified_buyer')) ?><?= $city !== '' ? ' (' . e($city) . ')' : '' ?></small>
                            <?php else: ?>
                                <small class="text-muted"><?= e(Helpers::ago($r['created_at'])) ?></small>
                            <?php endif; ?>
                        </span>
                    </figcaption>
                </figure>
            <?php endforeach; ?>
        </div>
    </div>
</div>
