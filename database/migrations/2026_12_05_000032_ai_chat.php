<?php
/**
 * AI chat (website bubble + WhatsApp).
 *  ai_conversations  one per website visitor / WhatsApp number. api_history = the exact messages sent to Claude
 *                    (append-only JSON, replayed verbatim every turn); system_prompt is frozen when the chat starts.
 *  ai_messages       what people see: customer, bot and staff messages (the admin inbox and the chat window).
 *  orders.source     + 'chat', 'whatsapp' for orders the bot places.
 * Safe to re-run.
 */
declare(strict_types=1);

return function (PDO $pdo): void {
    $pdo->exec("CREATE TABLE IF NOT EXISTS ai_conversations (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        channel ENUM('web','whatsapp') NOT NULL,
        token CHAR(40) NULL COMMENT 'website visitor key (kept in the PHP session)',
        wa_phone VARCHAR(20) NULL COMMENT 'WhatsApp number, digits only (8801...)',
        user_id BIGINT UNSIGNED NULL,
        name VARCHAR(150) NULL,
        phone VARCHAR(20) NULL,
        mode ENUM('bot','human') NOT NULL DEFAULT 'bot',
        status ENUM('open','closed') NOT NULL DEFAULT 'open',
        needs_staff TINYINT(1) NOT NULL DEFAULT 0,
        handover_reason VARCHAR(255) NULL,
        system_prompt MEDIUMTEXT NULL,
        api_history MEDIUMTEXT NULL,
        synced_message_id BIGINT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'last ai_messages.id already sent to Claude',
        busy_until DATETIME NULL,
        turns INT UNSIGNED NOT NULL DEFAULT 0,
        tokens_in BIGINT UNSIGNED NOT NULL DEFAULT 0,
        tokens_out BIGINT UNSIGNED NOT NULL DEFAULT 0,
        last_error VARCHAR(255) NULL,
        last_customer_at DATETIME NULL,
        last_message_at DATETIME NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        UNIQUE KEY uq_ai_conv_token (token),
        KEY idx_ai_conv_wa (wa_phone, status),
        KEY idx_ai_conv_list (status, needs_staff, last_message_at),
        KEY idx_ai_conv_user (user_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $pdo->exec("CREATE TABLE IF NOT EXISTS ai_messages (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        conversation_id BIGINT UNSIGNED NOT NULL,
        sender ENUM('customer','bot','staff','system') NOT NULL,
        body TEXT NOT NULL,
        staff_id BIGINT UNSIGNED NULL,
        wa_message_id VARCHAR(128) NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        UNIQUE KEY uq_ai_msg_wa (wa_message_id),
        KEY idx_ai_msg_conv (conversation_id, id),
        CONSTRAINT fk_ai_msg_conv FOREIGN KEY (conversation_id) REFERENCES ai_conversations (id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $type = (string) $pdo->query("SELECT COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'orders' AND COLUMN_NAME = 'source'")->fetchColumn();
    if ($type !== '' && !str_contains($type, "'whatsapp'")) {
        $pdo->exec("ALTER TABLE orders MODIFY source ENUM('web','mobile','admin','phone','chat','whatsapp') NOT NULL DEFAULT 'web'");
    }
};
