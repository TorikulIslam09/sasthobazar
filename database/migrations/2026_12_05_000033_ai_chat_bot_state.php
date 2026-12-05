<?php
/**
 * Free (rule-based) chat assistant: where each chat is in a step (waiting for an order number, a phone, an area ...)
 * and the last product list, so "2" can open the second product. Safe to re-run.
 */
declare(strict_types=1);

return function (PDO $pdo): void {
    $has = (int) $pdo->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ai_conversations' AND COLUMN_NAME = 'bot_state'")->fetchColumn();
    if (!$has) {
        $pdo->exec("ALTER TABLE ai_conversations ADD bot_state VARCHAR(2000) NULL COMMENT 'free rule-based bot: current step + last product list (JSON)' AFTER api_history");
    }
};
