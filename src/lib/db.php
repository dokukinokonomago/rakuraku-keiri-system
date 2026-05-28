<?php

declare(strict_types=1);

function db(array $config): PDO
{
    static $pdo = null;

    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $dsn = sprintf(
        'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
        $config['db']['host'],
        $config['db']['port'],
        $config['db']['name']
    );

    $pdo = new PDO($dsn, $config['db']['user'], $config['db']['pass'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);

    return $pdo;
}

function ensure_schema(PDO $pdo): void
{
    static $done = false;

    if ($done) {
        return;
    }

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS clients (
            id INT AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(255) NOT NULL UNIQUE,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        )"
    );

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS work_logs (
            id INT AUTO_INCREMENT PRIMARY KEY,
            client_id INT NOT NULL,
            work_date DATE NOT NULL,
            title VARCHAR(255) NOT NULL,
            description TEXT NULL,
            amount DECIMAL(12,2) NOT NULL,
            tax_type VARCHAR(30) NOT NULL DEFAULT 'taxable',
            billing_status VARCHAR(20) NOT NULL DEFAULT 'unbilled',
            invoice_id INT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX idx_work_logs_client_date (client_id, work_date),
            INDEX idx_work_logs_billing (billing_status, invoice_id)
        )"
    );

    ensure_column(
        $pdo,
        'invoices',
        'invoice_type',
        "ALTER TABLE invoices ADD COLUMN invoice_type VARCHAR(30) NOT NULL DEFAULT 'standard' AFTER payment_method"
    );
    ensure_column(
        $pdo,
        'invoices',
        'target_month',
        "ALTER TABLE invoices ADD COLUMN target_month CHAR(7) NULL AFTER invoice_type"
    );
    ensure_column(
        $pdo,
        'invoices',
        'subtotal_amount',
        "ALTER TABLE invoices ADD COLUMN subtotal_amount DECIMAL(12,2) NOT NULL DEFAULT 0 AFTER amount"
    );
    ensure_column(
        $pdo,
        'invoices',
        'tax_amount',
        "ALTER TABLE invoices ADD COLUMN tax_amount DECIMAL(12,2) NOT NULL DEFAULT 0 AFTER subtotal_amount"
    );
    ensure_column(
        $pdo,
        'invoices',
        'tax_rate',
        "ALTER TABLE invoices ADD COLUMN tax_rate DECIMAL(6,4) NOT NULL DEFAULT 0.1000 AFTER tax_amount"
    );

    $done = true;
}

function ensure_column(PDO $pdo, string $table, string $column, string $sql): void
{
    $stmt = $pdo->prepare(
        'SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = :table_name AND column_name = :column_name'
    );
    $stmt->execute([
        'table_name' => $table,
        'column_name' => $column,
    ]);

    if ((int) $stmt->fetchColumn() === 0) {
        $pdo->exec($sql);
    }
}
