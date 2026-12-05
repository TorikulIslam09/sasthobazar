<?php
/**
 * Business finance: investors & investments, cash / bank accounts with one transaction ledger,
 * expense approval (on the existing account_entries table), COD collection tracking (on top of shipments).
 *
 * Safe: only creates new tables / adds columns / adds categories. Existing rows are untouched -
 * existing expense entries become "approved" (they were already counted in the P&L).
 * Safe to re-run.
 */
declare(strict_types=1);

return function (PDO $pdo): void {
    $hasCol = static function (string $table, string $col) use ($pdo): bool {
        $s = $pdo->prepare('SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?');
        $s->execute([$table, $col]);
        return (bool) $s->fetchColumn();
    };
    $hasIndex = static function (string $table, string $idx) use ($pdo): bool {
        $s = $pdo->prepare('SELECT 1 FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND INDEX_NAME = ?');
        $s->execute([$table, $idx]);
        return (bool) $s->fetchColumn();
    };

    // ---------- cash / bank accounts ----------
    $pdo->exec("CREATE TABLE IF NOT EXISTS fin_accounts (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT,
        name VARCHAR(100) NOT NULL,
        type ENUM('cash','bank','bkash','nagad','rocket','other') NOT NULL DEFAULT 'cash',
        account_no VARCHAR(50) NULL,
        bank_name VARCHAR(100) NULL,
        branch VARCHAR(100) NULL,
        opening_balance DECIMAL(14,2) NOT NULL DEFAULT 0.00,
        opening_date DATE NOT NULL,
        note VARCHAR(255) NULL,
        is_active TINYINT(1) NOT NULL DEFAULT 1,
        created_by BIGINT UNSIGNED NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        UNIQUE KEY uq_fin_accounts_name (name),
        KEY idx_fin_accounts_type (type, is_active)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    // ---------- the ledger: every money movement in / out / between accounts ----------
    // Never deleted. A mistake is undone by a reversal row (from/to swapped) and the original is marked 'reversed'.
    // Balance of an account = opening_balance + SUM(amount where to_account) - SUM(amount where from_account), all rows.
    $pdo->exec("CREATE TABLE IF NOT EXISTS fin_transactions (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        txn_no VARCHAR(30) NOT NULL,
        txn_date DATE NOT NULL,
        type ENUM('investment','withdrawal','expense','cod_deposit','transfer','receipt','payment','reversal') NOT NULL,
        purpose VARCHAR(40) NULL,
        amount DECIMAL(14,2) NOT NULL,
        method VARCHAR(20) NOT NULL DEFAULT 'cash',
        from_account_id INT UNSIGNED NULL,
        to_account_id INT UNSIGNED NULL,
        reference VARCHAR(100) NULL,
        source_type VARCHAR(30) NULL,
        source_id BIGINT UNSIGNED NULL,
        status ENUM('posted','reversed') NOT NULL DEFAULT 'posted',
        reversal_of BIGINT UNSIGNED NULL,
        reversed_by_txn BIGINT UNSIGNED NULL,
        notes VARCHAR(500) NULL,
        created_by BIGINT UNSIGNED NULL,
        approved_by BIGINT UNSIGNED NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        UNIQUE KEY uq_fin_txn_no (txn_no),
        UNIQUE KEY uq_fin_txn_reversal (reversal_of),
        KEY idx_fin_txn_date (txn_date, type),
        KEY idx_fin_txn_from (from_account_id, txn_date),
        KEY idx_fin_txn_to (to_account_id, txn_date),
        KEY idx_fin_txn_source (source_type, source_id),
        KEY idx_fin_txn_ref (method, reference),
        CONSTRAINT fk_fin_txn_from FOREIGN KEY (from_account_id) REFERENCES fin_accounts (id),
        CONSTRAINT fk_fin_txn_to FOREIGN KEY (to_account_id) REFERENCES fin_accounts (id),
        CONSTRAINT chk_fin_txn_amount CHECK (amount > 0),
        CONSTRAINT chk_fin_txn_side CHECK (from_account_id IS NOT NULL OR to_account_id IS NOT NULL)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    // ---------- investors & investments ----------
    $pdo->exec("CREATE TABLE IF NOT EXISTS fin_investors (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT,
        name VARCHAR(150) NOT NULL,
        phone VARCHAR(20) NOT NULL,
        email VARCHAR(150) NULL,
        address VARCHAR(255) NULL,
        notes TEXT NULL,
        is_active TINYINT(1) NOT NULL DEFAULT 1,
        created_by BIGINT UNSIGNED NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        UNIQUE KEY uq_fin_investors_phone (phone),
        KEY idx_fin_investors_name (name)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $pdo->exec("CREATE TABLE IF NOT EXISTS fin_investments (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        investment_no VARCHAR(30) NOT NULL,
        investor_id INT UNSIGNED NOT NULL,
        kind ENUM('investment','withdrawal') NOT NULL DEFAULT 'investment',
        amount DECIMAL(14,2) NOT NULL,
        invest_date DATE NOT NULL,
        payment_method VARCHAR(20) NOT NULL,
        account_id INT UNSIGNED NOT NULL,
        reference VARCHAR(100) NULL,
        purpose VARCHAR(255) NULL,
        notes TEXT NULL,
        receipt_path VARCHAR(255) NULL,
        receipt_name VARCHAR(150) NULL,
        status ENUM('confirmed','reversed') NOT NULL DEFAULT 'confirmed',
        txn_id BIGINT UNSIGNED NULL,
        reversed_at DATETIME NULL,
        reversed_by BIGINT UNSIGNED NULL,
        reverse_reason VARCHAR(255) NULL,
        created_by BIGINT UNSIGNED NULL,
        updated_by BIGINT UNSIGNED NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        UNIQUE KEY uq_fin_investments_no (investment_no),
        KEY idx_fin_investments_investor (investor_id, status),
        KEY idx_fin_investments_date (invest_date, status),
        KEY idx_fin_investments_ref (payment_method, reference),
        CONSTRAINT fk_fin_investments_investor FOREIGN KEY (investor_id) REFERENCES fin_investors (id),
        CONSTRAINT fk_fin_investments_account FOREIGN KEY (account_id) REFERENCES fin_accounts (id),
        CONSTRAINT chk_fin_investments_amount CHECK (amount > 0)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    // ---------- expenses: the existing account_entries table gets approval, receipt and account ----------
    $add = [
        'title'          => "VARCHAR(150) NULL AFTER category_id",
        'paid_to'        => "VARCHAR(150) NULL AFTER payment_method",
        'notes'          => "TEXT NULL AFTER description",
        'receipt_path'   => "VARCHAR(255) NULL AFTER notes",
        'receipt_name'   => "VARCHAR(150) NULL AFTER receipt_path",
        'account_id'     => "INT UNSIGNED NULL AFTER payment_method",
        'status'         => "ENUM('pending','approved','rejected','reversed') NOT NULL DEFAULT 'approved' AFTER amount",
        'approved_by'    => "BIGINT UNSIGNED NULL AFTER created_by",
        'approved_at'    => "DATETIME NULL AFTER approved_by",
        'reject_reason'  => "VARCHAR(255) NULL AFTER approved_at",
        'txn_id'         => "BIGINT UNSIGNED NULL AFTER reject_reason",
        'reversed_at'    => "DATETIME NULL AFTER txn_id",
        'reversed_by'    => "BIGINT UNSIGNED NULL AFTER reversed_at",
        'reverse_reason' => "VARCHAR(255) NULL AFTER reversed_by",
    ];
    foreach ($add as $col => $def) {
        if (!$hasCol('account_entries', $col)) {
            $pdo->exec("ALTER TABLE account_entries ADD COLUMN {$col} {$def}");
        }
    }
    if (!$hasIndex('account_entries', 'idx_account_entries_status')) {
        $pdo->exec('ALTER TABLE account_entries ADD KEY idx_account_entries_status (status, entry_date)');
    }
    if (!$hasIndex('account_entries', 'idx_account_entries_ref')) {
        $pdo->exec('ALTER TABLE account_entries ADD KEY idx_account_entries_ref (payment_method, reference)');
    }
    if (!$hasIndex('account_entries', 'fk_account_entries_account')) {
        $pdo->exec('ALTER TABLE account_entries ADD CONSTRAINT fk_account_entries_account FOREIGN KEY (account_id) REFERENCES fin_accounts (id)');
    }
    // in_pnl = 0: money paid out that is NOT an operating expense (product purchase -> counted as cost of goods when sold)
    if (!$hasCol('account_categories', 'in_pnl')) {
        $pdo->exec('ALTER TABLE account_categories ADD COLUMN in_pnl TINYINT(1) NOT NULL DEFAULT 1 AFTER is_active');
    }

    // the 16 expense categories (added by slug; existing categories that are not used yet and are replaced get switched off)
    $cats = [
        ['product-purchase', 'Product Purchase', 'পণ্য ক্রয়', 0],
        ['employee-salary', 'Employee Salary', 'কর্মীদের বেতন', 1],
        ['office-rent', 'Office Rent', 'অফিস ভাড়া', 1],
        ['electricity-bill', 'Electricity Bill', 'বিদ্যুৎ বিল', 1],
        ['internet-bill', 'Internet Bill', 'ইন্টারনেট বিল', 1],
        ['marketing-advertising', 'Marketing & Advertising', 'মার্কেটিং ও বিজ্ঞাপন', 1],
        ['facebook-ads', 'Facebook Ads', 'ফেসবুক বিজ্ঞাপন', 1],
        ['google-ads', 'Google Ads', 'গুগল বিজ্ঞাপন', 1],
        ['delivery-courier', 'Delivery & Courier Charges', 'ডেলিভারি ও কুরিয়ার খরচ', 1],
        ['packaging-cost', 'Packaging', 'প্যাকেজিং', 1],
        ['website-software', 'Website & Software Development', 'ওয়েবসাইট ও সফটওয়্যার ডেভেলপমেন্ট', 1],
        ['hosting-domain', 'Hosting & Domain', 'হোস্টিং ও ডোমেইন', 1],
        ['transportation', 'Transportation', 'যাতায়াত ও পরিবহন', 1],
        ['office-supplies', 'Office Supplies', 'অফিস সামগ্রী', 1],
        ['maintenance', 'Maintenance', 'রক্ষণাবেক্ষণ', 1],
        ['other-expenses', 'Other Expenses', 'অন্যান্য খরচ', 1],
    ];
    $ins = $pdo->prepare("INSERT INTO account_categories (type, name_en, name_bn, slug, is_system, is_active, in_pnl, sort_order)
                          VALUES ('expense', ?, ?, ?, 1, 1, ?, ?) ON DUPLICATE KEY UPDATE in_pnl = VALUES(in_pnl)");
    foreach ($cats as $i => [$slug, $en, $bn, $inPnl]) {
        $ins->execute([$en, $bn, $slug, $inPnl, $i + 1]);
    }
    // replaced by the list above - switched off only while nothing is booked on them (nothing is deleted)
    $pdo->exec("UPDATE account_categories c SET c.is_active = 0
                 WHERE c.type = 'expense' AND c.slug IN ('rent','salaries','utilities','marketing','packaging','transport','software','office','other-expense')
                   AND NOT EXISTS (SELECT 1 FROM account_entries e WHERE e.category_id = c.id)");

    // ---------- COD collections: one row per COD shipment (unique), filled from shipments ----------
    $pdo->exec("CREATE TABLE IF NOT EXISTS fin_cod_collections (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        shipment_id BIGINT UNSIGNED NOT NULL,
        order_id BIGINT UNSIGNED NOT NULL,
        courier_id INT UNSIGNED NULL,
        delivery_person VARCHAR(150) NULL,
        cod_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
        collected_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
        courier_fee DECIMAL(12,2) NOT NULL DEFAULT 0.00,
        handover_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
        status ENUM('pending','collected','submitted','deposited','reconciled','cancelled') NOT NULL DEFAULT 'pending',
        holder_type ENUM('courier','rider','staff','account') NULL,
        holder_user_id BIGINT UNSIGNED NULL,
        holder_name VARCHAR(150) NULL,
        collected_at DATETIME NULL,
        submitted_at DATETIME NULL,
        received_by BIGINT UNSIGNED NULL,
        payment_method VARCHAR(20) NULL,
        reference VARCHAR(100) NULL,
        cod_settlement_id BIGINT UNSIGNED NULL,
        account_id INT UNSIGNED NULL,
        deposit_txn_id BIGINT UNSIGNED NULL,
        deposited_at DATETIME NULL,
        reconciled_at DATETIME NULL,
        reconciled_by BIGINT UNSIGNED NULL,
        notes VARCHAR(255) NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        UNIQUE KEY uq_fin_cod_shipment (shipment_id),
        KEY idx_fin_cod_status (status, collected_at),
        KEY idx_fin_cod_courier (courier_id, status),
        KEY idx_fin_cod_order (order_id),
        KEY idx_fin_cod_holder (holder_user_id, status),
        KEY idx_fin_cod_deposit (deposit_txn_id),
        CONSTRAINT fk_fin_cod_shipment FOREIGN KEY (shipment_id) REFERENCES shipments (id) ON DELETE CASCADE,
        CONSTRAINT fk_fin_cod_account FOREIGN KEY (account_id) REFERENCES fin_accounts (id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $pdo->exec("CREATE TABLE IF NOT EXISTS fin_cod_events (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        collection_id BIGINT UNSIGNED NOT NULL,
        from_status VARCHAR(20) NULL,
        to_status VARCHAR(20) NOT NULL,
        holder_name VARCHAR(150) NULL,
        amount DECIMAL(12,2) NULL,
        note VARCHAR(255) NULL,
        created_by BIGINT UNSIGNED NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        KEY idx_fin_cod_events_col (collection_id, id),
        CONSTRAINT fk_fin_cod_events_col FOREIGN KEY (collection_id) REFERENCES fin_cod_collections (id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    // a "Cash in Hand" account to start with
    $pdo->exec("INSERT IGNORE INTO fin_accounts (name, type, opening_balance, opening_date) VALUES ('Cash in Hand', 'cash', 0, CURDATE())");

    // permissions for the new modules (config/modules.php). Super admins have all of them; other roles get none until given.
    Permission::sync($pdo);
};
