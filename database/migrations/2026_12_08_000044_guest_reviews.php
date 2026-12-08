<?php
/**
 * Anyone can write a product review, not only customers with an account. A visitor gives a name and a mobile
 * number (kept for staff, never shown on the site). user_id becomes optional for those reviews.
 * The first run also switches automatic approval off, so every review waits for staff in Admin -> Reviews.
 * Safe to re-run: the setting is touched only when the columns are added.
 */
declare(strict_types=1);

return function (PDO $pdo): void {
    if ($pdo->query("SHOW COLUMNS FROM reviews LIKE 'guest_name'")->fetch()) {
        return;
    }
    $pdo->exec('ALTER TABLE reviews MODIFY user_id BIGINT UNSIGNED NULL');
    $pdo->exec('ALTER TABLE reviews
                    ADD COLUMN guest_name VARCHAR(120) NULL AFTER user_id,
                    ADD COLUMN guest_phone VARCHAR(20) NULL AFTER guest_name,
                    ADD KEY idx_reviews_guest (product_id, guest_phone)');
    $st = $pdo->prepare("INSERT INTO settings (`group`, `key`, `value`, `type`) VALUES ('order', 'review_auto_approve', '0', 'bool')
                         ON DUPLICATE KEY UPDATE `value` = '0'");
    $st->execute();
};
