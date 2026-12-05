<?php
/**
 * Bangla SEO title + description next to the English ones (products, categories, brands, pages, blog posts).
 * The storefront shows meta_title_bn / meta_description_bn to Bangla visitors and meta_title / meta_description to
 * English visitors; an empty field is written automatically (Seo model). Safe to re-run.
 */
declare(strict_types=1);

return function (PDO $pdo): void {
    foreach (['products', 'categories', 'brands', 'pages', 'blog_posts'] as $t) {
        $has = static fn(string $c): bool => (bool) $pdo->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '{$t}' AND COLUMN_NAME = '{$c}'")->fetchColumn();
        if (!$has('meta_title_bn')) {
            $pdo->exec("ALTER TABLE {$t} ADD meta_title_bn VARCHAR(255) NULL AFTER meta_title");
        }
        if (!$has('meta_description_bn')) {
            $pdo->exec("ALTER TABLE {$t} ADD meta_description_bn VARCHAR(500) NULL AFTER meta_description");
        }
    }
};
