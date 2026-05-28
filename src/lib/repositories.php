<?php

declare(strict_types=1);

function dashboard_data(PDO $pdo, string $month): array
{
    [$start, $end] = month_bounds($month);

    $salesStmt = $pdo->prepare('SELECT COALESCE(SUM(amount), 0) AS total FROM sales WHERE sale_date BETWEEN :start AND :end');
    $salesStmt->execute(['start' => $start, 'end' => $end]);
    $salesTotal = (float) $salesStmt->fetchColumn();

    $expenseStmt = $pdo->prepare('SELECT COALESCE(SUM(amount), 0) AS total FROM expenses WHERE expense_date BETWEEN :start AND :end');
    $expenseStmt->execute(['start' => $start, 'end' => $end]);
    $expenseTotal = (float) $expenseStmt->fetchColumn();

    $unpaidSalesStmt = $pdo->query('SELECT COUNT(*) FROM sales WHERE received_flag = 0 AND invoice_id IS NULL');
    $unpaidInvoicesStmt = $pdo->query("SELECT COUNT(*) FROM invoices WHERE status != 'paid'");
    $unbilledWorkStmt = $pdo->query("SELECT COUNT(*) FROM work_logs WHERE billing_status = 'unbilled'");
    $unpaidCount = (int) $unpaidSalesStmt->fetchColumn() + (int) $unpaidInvoicesStmt->fetchColumn();

    $invoiceStmt = $pdo->prepare('SELECT * FROM invoices WHERE issue_date BETWEEN :start AND :end ORDER BY issue_date DESC, id DESC');
    $invoiceStmt->execute(['start' => $start, 'end' => $end]);
    $monthlyInvoices = $invoiceStmt->fetchAll();

    $recentSql = "
        SELECT sale_date AS activity_date, '売上' AS kind, customer_name AS title, description AS subtitle, amount
        FROM sales
        UNION ALL
        SELECT work_date AS activity_date, '作業' AS kind, clients.name AS title, work_logs.title AS subtitle, amount
        FROM work_logs
        INNER JOIN clients ON clients.id = work_logs.client_id
        UNION ALL
        SELECT expense_date AS activity_date, '経費' AS kind, description AS title, category AS subtitle, amount
        FROM expenses
        UNION ALL
        SELECT transfer_date AS activity_date, '送金' AS kind, CONCAT(from_account, ' → ', to_account) AS title, COALESCE(memo, '') AS subtitle, amount
        FROM transfers
        UNION ALL
        SELECT issue_date AS activity_date, '請求' AS kind, customer_name AS title, item_name AS subtitle, amount
        FROM invoices
        ORDER BY activity_date DESC
        LIMIT 8
    ";
    $recentTransactions = $pdo->query($recentSql)->fetchAll();

    return [
        'sales_total' => $salesTotal,
        'expense_total' => $expenseTotal,
        'profit' => $salesTotal - $expenseTotal,
        'unpaid_count' => $unpaidCount,
        'unbilled_work_count' => (int) $unbilledWorkStmt->fetchColumn(),
        'recent_transactions' => $recentTransactions,
        'monthly_invoices' => $monthlyInvoices,
    ];
}

function list_sales(PDO $pdo): array
{
    return $pdo->query('SELECT * FROM sales ORDER BY sale_date DESC, id DESC')->fetchAll();
}

function list_work_logs(PDO $pdo): array
{
    $sql = "
        SELECT work_logs.*, clients.name AS client_name, invoices.invoice_number
        FROM work_logs
        INNER JOIN clients ON clients.id = work_logs.client_id
        LEFT JOIN invoices ON invoices.id = work_logs.invoice_id
        ORDER BY work_logs.work_date DESC, work_logs.id DESC
    ";

    return $pdo->query($sql)->fetchAll();
}

function list_expenses(PDO $pdo): array
{
    return $pdo->query('SELECT * FROM expenses ORDER BY expense_date DESC, id DESC')->fetchAll();
}

function list_transfers(PDO $pdo): array
{
    return $pdo->query('SELECT * FROM transfers ORDER BY transfer_date DESC, id DESC')->fetchAll();
}

function list_invoices(PDO $pdo): array
{
    return $pdo->query('SELECT * FROM invoices ORDER BY issue_date DESC, id DESC')->fetchAll();
}

function list_client_names(PDO $pdo, bool $unbilledOnly = false): array
{
    if ($unbilledOnly) {
        $stmt = $pdo->query(
            "SELECT DISTINCT clients.name
             FROM work_logs
             INNER JOIN clients ON clients.id = work_logs.client_id
             WHERE work_logs.billing_status = 'unbilled'
             ORDER BY clients.name ASC"
        );

        return array_column($stmt->fetchAll(), 'name');
    }

    $sql = "
        SELECT name FROM clients
        UNION
        SELECT customer_name AS name FROM invoices
        UNION
        SELECT customer_name AS name FROM sales
        ORDER BY name ASC
    ";

    return array_column($pdo->query($sql)->fetchAll(), 'name');
}

function get_client_by_name(PDO $pdo, string $name): ?array
{
    $stmt = $pdo->prepare('SELECT * FROM clients WHERE name = :name LIMIT 1');
    $stmt->execute(['name' => trim($name)]);
    $client = $stmt->fetch();

    return $client ?: null;
}

function find_or_create_client(PDO $pdo, string $name): int
{
    $cleanName = trim($name);
    if ($cleanName === '') {
        throw new RuntimeException('請求先が未入力です。');
    }

    $existing = get_client_by_name($pdo, $cleanName);
    if ($existing) {
        return (int) $existing['id'];
    }

    $stmt = $pdo->prepare('INSERT INTO clients (name) VALUES (:name)');
    $stmt->execute(['name' => $cleanName]);

    return (int) $pdo->lastInsertId();
}

function get_invoice(PDO $pdo, int $id): ?array
{
    $stmt = $pdo->prepare('SELECT * FROM invoices WHERE id = :id');
    $stmt->execute(['id' => $id]);
    $invoice = $stmt->fetch();

    return $invoice ?: null;
}

function list_invoice_work_logs(PDO $pdo, int $invoiceId): array
{
    $stmt = $pdo->prepare(
        "SELECT work_logs.*, clients.name AS client_name
         FROM work_logs
         INNER JOIN clients ON clients.id = work_logs.client_id
         WHERE work_logs.invoice_id = :invoice_id
         ORDER BY work_logs.work_date ASC, work_logs.id ASC"
    );
    $stmt->execute(['invoice_id' => $invoiceId]);

    return $stmt->fetchAll();
}

function create_sale(PDO $pdo, array $data): void
{
    $stmt = $pdo->prepare(
        'INSERT INTO sales (invoice_id, sale_date, customer_name, description, amount, payment_method, received_flag, notes)
         VALUES (:invoice_id, :sale_date, :customer_name, :description, :amount, :payment_method, :received_flag, :notes)'
    );

    $stmt->execute([
        'invoice_id' => $data['invoice_id'] ?? null,
        'sale_date' => $data['sale_date'],
        'customer_name' => trim($data['customer_name']),
        'description' => trim($data['description']),
        'amount' => (float) $data['amount'],
        'payment_method' => $data['payment_method'],
        'received_flag' => !empty($data['received_flag']) ? 1 : 0,
        'notes' => trim($data['notes'] ?? ''),
    ]);
}

function create_work_log(PDO $pdo, array $data): void
{
    $clientId = find_or_create_client($pdo, $data['client_name']);
    $stmt = $pdo->prepare(
        "INSERT INTO work_logs (client_id, work_date, title, description, amount, tax_type, billing_status, invoice_id)
         VALUES (:client_id, :work_date, :title, :description, :amount, :tax_type, :billing_status, :invoice_id)"
    );

    $stmt->execute([
        'client_id' => $clientId,
        'work_date' => $data['work_date'],
        'title' => trim($data['title']),
        'description' => trim($data['description'] ?? ''),
        'amount' => (float) $data['amount'],
        'tax_type' => $data['tax_type'],
        'billing_status' => $data['billing_status'] ?? 'unbilled',
        'invoice_id' => null,
    ]);
}

function create_expense(PDO $pdo, array $data): void
{
    $hint = find_expense_hint($data['description'] . ' ' . ($data['memo'] ?? ''));
    $suggestedAccount = $data['suggested_account'] ?: ($hint['account'] ?? null);
    $ownerBorrowFlag = in_array($data['payment_source'], ['personal_card', 'personal_account'], true) ? 1 : 0;

    $stmt = $pdo->prepare(
        'INSERT INTO expenses (expense_date, description, amount, payment_source, category, suggested_account, memo, owner_borrow_flag)
         VALUES (:expense_date, :description, :amount, :payment_source, :category, :suggested_account, :memo, :owner_borrow_flag)'
    );

    $stmt->execute([
        'expense_date' => $data['expense_date'],
        'description' => trim($data['description']),
        'amount' => (float) $data['amount'],
        'payment_source' => $data['payment_source'],
        'category' => $data['category'],
        'suggested_account' => $suggestedAccount,
        'memo' => trim($data['memo'] ?? ''),
        'owner_borrow_flag' => $ownerBorrowFlag,
    ]);
}

function create_transfer(PDO $pdo, array $data): void
{
    $stmt = $pdo->prepare(
        'INSERT INTO transfers (transfer_date, from_account, to_account, amount, memo)
         VALUES (:transfer_date, :from_account, :to_account, :amount, :memo)'
    );

    $stmt->execute([
        'transfer_date' => $data['transfer_date'],
        'from_account' => trim($data['from_account']),
        'to_account' => trim($data['to_account']),
        'amount' => (float) $data['amount'],
        'memo' => trim($data['memo'] ?? ''),
    ]);
}

function next_invoice_number(PDO $pdo, ?string $issueDate = null): string
{
    $date = new DateTimeImmutable($issueDate ?: today());
    $prefix = 'INV-' . $date->format('Ym');

    $stmt = $pdo->prepare('SELECT COUNT(*) FROM invoices WHERE invoice_number LIKE :prefix');
    $stmt->execute(['prefix' => $prefix . '%']);
    $count = (int) $stmt->fetchColumn() + 1;

    return sprintf('%s-%03d', $prefix, $count);
}

function create_invoice(PDO $pdo, array $data, float $defaultTaxRate = 0.10): void
{
    $invoiceNumber = trim($data['invoice_number']) !== '' ? trim($data['invoice_number']) : next_invoice_number($pdo, $data['issue_date']);
    $amount = (float) $data['amount'];
    $status = $data['status'] ?? 'unpaid';
    $paidAmount = $status === 'paid' ? $amount : (float) ($data['paid_amount'] ?? 0);

    $stmt = $pdo->prepare(
        'INSERT INTO invoices (
            invoice_number, customer_name, item_name, amount, subtotal_amount, tax_amount, tax_rate,
            issue_date, due_date, payment_method, invoice_type, target_month, status, paid_amount, reminder_note
        ) VALUES (
            :invoice_number, :customer_name, :item_name, :amount, :subtotal_amount, :tax_amount, :tax_rate,
            :issue_date, :due_date, :payment_method, :invoice_type, :target_month, :status, :paid_amount, :reminder_note
        )'
    );

    $stmt->execute([
        'invoice_number' => $invoiceNumber,
        'customer_name' => trim($data['customer_name']),
        'item_name' => trim($data['item_name']),
        'amount' => $amount,
        'subtotal_amount' => $amount,
        'tax_amount' => 0,
        'tax_rate' => $defaultTaxRate,
        'issue_date' => $data['issue_date'],
        'due_date' => $data['due_date'],
        'payment_method' => $data['payment_method'],
        'invoice_type' => 'standard',
        'target_month' => null,
        'status' => $status,
        'paid_amount' => $paidAmount,
        'reminder_note' => trim($data['reminder_note'] ?? ''),
    ]);

    $invoiceId = (int) $pdo->lastInsertId();

    create_sale($pdo, [
        'invoice_id' => $invoiceId,
        'sale_date' => $data['issue_date'],
        'customer_name' => $data['customer_name'],
        'description' => '請求書: ' . $data['item_name'],
        'amount' => $amount,
        'payment_method' => $data['payment_method'],
        'received_flag' => $status === 'paid',
        'notes' => '請求書 ' . $invoiceNumber . ' から自動作成',
    ]);
}

function fetch_billing_work_logs(PDO $pdo, int $clientId, string $month, bool $forUpdate = false): array
{
    [$start, $end] = month_bounds($month);
    $sql = "
        SELECT work_logs.*, clients.name AS client_name
        FROM work_logs
        INNER JOIN clients ON clients.id = work_logs.client_id
        WHERE work_logs.client_id = :client_id
          AND work_logs.work_date BETWEEN :start AND :end
          AND work_logs.billing_status = 'unbilled'
          AND work_logs.invoice_id IS NULL
        ORDER BY work_logs.work_date ASC, work_logs.id ASC
    ";

    if ($forUpdate) {
        $sql .= ' FOR UPDATE';
    }

    $stmt = $pdo->prepare($sql);
    $stmt->execute([
        'client_id' => $clientId,
        'start' => $start,
        'end' => $end,
    ]);

    return $stmt->fetchAll();
}

function monthly_invoice_preview(PDO $pdo, string $month, string $clientName, float $taxRate): array
{
    $client = get_client_by_name($pdo, $clientName);
    if (!$client) {
        return [
            'customer_name' => trim($clientName),
            'month' => $month,
            'logs' => [],
            'subtotal' => 0,
            'tax_amount' => 0,
            'total_amount' => 0,
            'tax_rate' => $taxRate,
        ];
    }

    $logs = fetch_billing_work_logs($pdo, (int) $client['id'], $month);
    $totals = calculate_invoice_totals($logs, $taxRate);

    return [
        'customer_name' => $client['name'],
        'month' => $month,
        'logs' => $logs,
        'subtotal' => $totals['subtotal'],
        'tax_amount' => $totals['tax_amount'],
        'total_amount' => $totals['total_amount'],
        'tax_rate' => $totals['tax_rate'],
    ];
}

function create_summary_invoice(PDO $pdo, array $data, float $defaultTaxRate = 0.10): int
{
    $taxRate = isset($data['tax_rate']) ? (float) $data['tax_rate'] : $defaultTaxRate;
    $client = get_client_by_name($pdo, $data['customer_name']);
    if (!$client) {
        throw new RuntimeException('対象の請求先が見つかりません。');
    }

    $pdo->beginTransaction();

    try {
        $logs = fetch_billing_work_logs($pdo, (int) $client['id'], $data['summary_month'], true);
        if (!$logs) {
            throw new RuntimeException('対象月の未請求作業がありません。');
        }

        $totals = calculate_invoice_totals($logs, $taxRate);
        $invoiceNumber = trim($data['invoice_number']) !== '' ? trim($data['invoice_number']) : next_invoice_number($pdo, $data['issue_date']);
        $itemName = format_month_label($data['summary_month']) . ' 分ご請求';

        $stmt = $pdo->prepare(
            'INSERT INTO invoices (
                invoice_number, customer_name, item_name, amount, subtotal_amount, tax_amount, tax_rate,
                issue_date, due_date, payment_method, invoice_type, target_month, status, paid_amount, reminder_note
            ) VALUES (
                :invoice_number, :customer_name, :item_name, :amount, :subtotal_amount, :tax_amount, :tax_rate,
                :issue_date, :due_date, :payment_method, :invoice_type, :target_month, :status, :paid_amount, :reminder_note
            )'
        );

        $stmt->execute([
            'invoice_number' => $invoiceNumber,
            'customer_name' => $client['name'],
            'item_name' => $itemName,
            'amount' => $totals['total_amount'],
            'subtotal_amount' => $totals['subtotal'],
            'tax_amount' => $totals['tax_amount'],
            'tax_rate' => $taxRate,
            'issue_date' => $data['issue_date'],
            'due_date' => $data['due_date'],
            'payment_method' => $data['payment_method'],
            'invoice_type' => 'monthly_summary',
            'target_month' => $data['summary_month'],
            'status' => 'unpaid',
            'paid_amount' => 0,
            'reminder_note' => trim($data['reminder_note'] ?? ''),
        ]);

        $invoiceId = (int) $pdo->lastInsertId();

        create_sale($pdo, [
            'invoice_id' => $invoiceId,
            'sale_date' => $data['issue_date'],
            'customer_name' => $client['name'],
            'description' => '請求書: ' . $itemName,
            'amount' => $totals['total_amount'],
            'payment_method' => $data['payment_method'],
            'received_flag' => false,
            'notes' => '月まとめ請求 ' . $invoiceNumber . ' から自動作成',
        ]);

        $workLogIds = array_column($logs, 'id');
        $placeholders = implode(',', array_fill(0, count($workLogIds), '?'));
        $params = array_merge([$invoiceId], $workLogIds);
        $updateSql = "UPDATE work_logs SET billing_status = 'billed', invoice_id = ? WHERE id IN ($placeholders) AND billing_status = 'unbilled' AND invoice_id IS NULL";
        $updateStmt = $pdo->prepare($updateSql);
        $updateStmt->execute($params);

        if ($updateStmt->rowCount() !== count($workLogIds)) {
            throw new RuntimeException('別の処理で請求状態が変更されました。再度プレビューしてください。');
        }

        $pdo->commit();

        return $invoiceId;
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}

function update_invoice_payment(PDO $pdo, array $data): void
{
    $invoice = get_invoice($pdo, (int) $data['id']);
    if (!$invoice) {
        throw new RuntimeException('請求書が見つかりません。');
    }

    $paidAmount = (float) ($data['paid_amount'] ?? 0);
    if ($data['status'] === 'paid' && $paidAmount <= 0) {
        $paidAmount = (float) $invoice['amount'];
    }

    $stmt = $pdo->prepare(
        'UPDATE invoices
         SET status = :status, paid_amount = :paid_amount, reminder_note = :reminder_note
         WHERE id = :id'
    );

    $stmt->execute([
        'id' => (int) $data['id'],
        'status' => $data['status'],
        'paid_amount' => $paidAmount,
        'reminder_note' => trim($data['reminder_note'] ?? ''),
    ]);

    $saleStmt = $pdo->prepare('UPDATE sales SET received_flag = :received_flag WHERE invoice_id = :invoice_id');
    $saleStmt->execute([
        'invoice_id' => (int) $data['id'],
        'received_flag' => $data['status'] === 'paid' ? 1 : 0,
    ]);
}

function update_sale_received(PDO $pdo, int $id, bool $received): void
{
    $stmt = $pdo->prepare('UPDATE sales SET received_flag = :received_flag WHERE id = :id');
    $stmt->execute([
        'id' => $id,
        'received_flag' => $received ? 1 : 0,
    ]);

    $syncStmt = $pdo->prepare('SELECT invoice_id, amount FROM sales WHERE id = :id');
    $syncStmt->execute(['id' => $id]);
    $sale = $syncStmt->fetch();
    if (!$sale || !$sale['invoice_id']) {
        return;
    }

    $invoiceStmt = $pdo->prepare('UPDATE invoices SET status = :status, paid_amount = :paid_amount WHERE id = :id');
    $invoiceStmt->execute([
        'id' => (int) $sale['invoice_id'],
        'status' => $received ? 'paid' : 'unpaid',
        'paid_amount' => $received ? (float) $sale['amount'] : 0,
    ]);
}

function payment_board(PDO $pdo): array
{
    $salesStmt = $pdo->query('SELECT * FROM sales WHERE received_flag = 0 AND invoice_id IS NULL ORDER BY sale_date ASC, id ASC');
    $invoiceStmt = $pdo->query("SELECT * FROM invoices WHERE status != 'paid' ORDER BY due_date ASC, id ASC");

    return [
        'sales' => $salesStmt->fetchAll(),
        'invoices' => $invoiceStmt->fetchAll(),
    ];
}

function moneyforward_rows(PDO $pdo, string $month): array
{
    [$start, $end] = month_bounds($month);
    $rows = [];
    $number = 1;

    $salesStmt = $pdo->prepare('SELECT * FROM sales WHERE sale_date BETWEEN :start AND :end ORDER BY sale_date ASC, id ASC');
    $salesStmt->execute(['start' => $start, 'end' => $end]);
    foreach ($salesStmt->fetchAll() as $sale) {
        $debit = account_from_sale_payment_method($sale['payment_method'], (bool) $sale['received_flag']);
        $credit = ['account' => '売上高', 'subaccount' => '', 'partner' => $sale['customer_name']];
        $rows[] = build_moneyforward_row(
            $number++,
            $sale['sale_date'],
            $debit,
            $sale['amount'],
            $credit,
            trim($sale['customer_name'] . ' ' . $sale['description']),
            '売上登録から出力'
        );
    }

    $expensesStmt = $pdo->prepare('SELECT * FROM expenses WHERE expense_date BETWEEN :start AND :end ORDER BY expense_date ASC, id ASC');
    $expensesStmt->execute(['start' => $start, 'end' => $end]);
    foreach ($expensesStmt->fetchAll() as $expense) {
        $debit = [
            'account' => account_from_expense_category($expense['category'], $expense['suggested_account']),
            'subaccount' => '',
            'partner' => '',
        ];
        $credit = account_from_expense_payment_source($expense['payment_source']);
        $rows[] = build_moneyforward_row(
            $number++,
            $expense['expense_date'],
            $debit,
            $expense['amount'],
            $credit,
            $expense['description'],
            $expense['owner_borrow_flag'] ? '個人立替の支出' : '経費登録から出力'
        );
    }

    $transfersStmt = $pdo->prepare('SELECT * FROM transfers WHERE transfer_date BETWEEN :start AND :end ORDER BY transfer_date ASC, id ASC');
    $transfersStmt->execute(['start' => $start, 'end' => $end]);
    foreach ($transfersStmt->fetchAll() as $transfer) {
        $debit = account_from_transfer_name($transfer['to_account']);
        $credit = account_from_transfer_name($transfer['from_account']);
        $rows[] = build_moneyforward_row(
            $number++,
            $transfer['transfer_date'],
            $debit,
            $transfer['amount'],
            $credit,
            trim($transfer['from_account'] . ' → ' . $transfer['to_account']),
            '口座間送金'
        );
    }

    return $rows;
}
