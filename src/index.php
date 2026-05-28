<?php

declare(strict_types=1);

use Dompdf\Dompdf;
use Dompdf\Options;

session_start();

require __DIR__ . '/vendor/autoload.php';

$config = require __DIR__ . '/config.php';
$pdo = db($config);
ensure_schema($pdo);

$page = $_GET['page'] ?? 'dashboard';
$month = $_GET['month'] ?? current_month();
$defaultTaxRate = default_invoice_tax_rate($config);

function require_fields(array $data, array $fields): void
{
    foreach ($fields as $field) {
        if (!isset($data[$field]) || trim((string) $data[$field]) === '') {
            throw new RuntimeException('未入力の項目があります。');
        }
    }
}

function invoice_lines_for_render(PDO $pdo, array $invoice): array
{
    if (($invoice['invoice_type'] ?? 'standard') === 'monthly_summary') {
        $workLogs = list_invoice_work_logs($pdo, (int) $invoice['id']);
        if ($workLogs) {
            return array_map(static function (array $log): array {
                return [
                    'date' => $log['work_date'],
                    'title' => $log['title'],
                    'description' => $log['description'],
                    'amount' => (float) $log['amount'],
                    'tax_type' => $log['tax_type'],
                ];
            }, $workLogs);
        }
    }

    return [[
        'date' => $invoice['issue_date'],
        'title' => $invoice['item_name'],
        'description' => '',
        'amount' => (float) $invoice['amount'],
        'tax_type' => 'non_taxable',
    ]];
}

function invoice_html(array $invoice, array $lines, array $config): string
{
    $statusLabel = invoice_statuses()[$invoice['status']] ?? $invoice['status'];
    $appName = $config['app_name'];
    $totals = invoice_totals($invoice);
    $typeLabel = invoice_type_labels()[$invoice['invoice_type'] ?? 'standard'] ?? '請求書';

    ob_start();
    ?>
    <!DOCTYPE html>
    <html lang="ja">
    <head>
        <meta charset="UTF-8">
        <style>
            body { font-family: ipag, DejaVu Sans, sans-serif; color: #243126; margin: 32px; }
            .sheet { border: 1px solid #d9cab0; border-radius: 20px; padding: 32px; }
            .row { display: flex; justify-content: space-between; margin-bottom: 14px; }
            .muted { color: #67756b; font-size: 12px; }
            .title { font-size: 28px; font-weight: bold; margin-bottom: 8px; }
            .hero { margin-bottom: 30px; }
            .amount { font-size: 32px; font-weight: bold; color: #2f4d35; }
            table { width: 100%; border-collapse: collapse; margin-top: 24px; }
            th, td { border-bottom: 1px solid #eadcc8; padding: 12px; text-align: left; }
            th { background: #faf5ea; }
            .footer { margin-top: 36px; font-size: 12px; color: #67756b; }
            .summary { margin-top: 28px; width: 320px; margin-left: auto; }
            .summary-row { display: flex; justify-content: space-between; padding: 8px 0; border-bottom: 1px solid #eadcc8; }
            .summary-row.total { font-size: 18px; font-weight: bold; color: #2f4d35; }
        </style>
    </head>
    <body>
        <div class="sheet">
            <div class="hero">
                <div class="title">請求書</div>
                <div class="muted"><?= h($appName) ?> / <?= h($typeLabel) ?></div>
            </div>
            <div class="row"><div>請求書番号</div><div><?= h($invoice['invoice_number']) ?></div></div>
            <div class="row"><div>宛名</div><div><?= h($invoice['customer_name']) ?> 御中</div></div>
            <div class="row"><div>発行日</div><div><?= h($invoice['issue_date']) ?></div></div>
            <div class="row"><div>支払期限</div><div><?= h($invoice['due_date']) ?></div></div>
            <?php if (!empty($invoice['target_month'])): ?>
                <div class="row"><div>対象月</div><div><?= h(format_month_label($invoice['target_month'])) ?></div></div>
            <?php endif; ?>
            <div class="row"><div>入金状況</div><div><?= h($statusLabel) ?></div></div>
            <div class="row"><div>ご請求金額</div><div class="amount"><?= h(money($totals['total_amount'])) ?></div></div>

            <table>
                <thead>
                    <tr>
                        <th>日付</th>
                        <th>内容</th>
                        <th>補足</th>
                        <th>金額</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($lines as $line): ?>
                        <tr>
                            <td><?= h($line['date']) ?></td>
                            <td><?= h($line['title']) ?></td>
                            <td><?= h((string) ($line['description'] ?? '')) ?></td>
                            <td><?= h(money($line['amount'])) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>

            <div class="summary">
                <div class="summary-row"><span>小計</span><span><?= h(money($totals['subtotal'])) ?></span></div>
                <div class="summary-row"><span>消費税 (<?= h(percent_label($totals['tax_rate'])) ?>)</span><span><?= h(money($totals['tax_amount'])) ?></span></div>
                <div class="summary-row total"><span>合計</span><span><?= h(money($totals['total_amount'])) ?></span></div>
            </div>

            <?php if (!empty($invoice['reminder_note'])): ?>
                <div class="footer">メモ: <?= nl2br(h($invoice['reminder_note'])) ?></div>
            <?php endif; ?>
        </div>
    </body>
    </html>
    <?php

    return (string) ob_get_clean();
}

try {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $action = $_POST['action'] ?? '';

        switch ($action) {
            case 'save_sale':
                require_fields($_POST, ['sale_date', 'customer_name', 'description', 'amount', 'payment_method']);
                create_sale($pdo, $_POST);
                flash_set('success', '売上を登録しました。');
                redirect('/?page=sales');

            case 'save_work_log':
                require_fields($_POST, ['work_date', 'client_name', 'title', 'amount', 'tax_type', 'billing_status']);
                create_work_log($pdo, $_POST);
                flash_set('success', '作業記録を登録しました。');
                redirect('/?page=work_logs');

            case 'save_expense':
                require_fields($_POST, ['expense_date', 'description', 'amount', 'payment_source', 'category']);
                create_expense($pdo, $_POST);
                flash_set('success', '経費を登録しました。');
                redirect('/?page=expenses');

            case 'save_transfer':
                require_fields($_POST, ['transfer_date', 'from_account', 'to_account', 'amount']);
                create_transfer($pdo, $_POST);
                flash_set('success', '口座間送金を登録しました。');
                redirect('/?page=transfers');

            case 'save_invoice':
                require_fields($_POST, ['customer_name', 'item_name', 'amount', 'issue_date', 'due_date', 'payment_method']);
                create_invoice($pdo, $_POST, $defaultTaxRate);
                flash_set('success', '通常請求書を作成しました。売上にも反映しています。');
                redirect('/?page=invoices');

            case 'save_summary_invoice':
                require_fields($_POST, ['customer_name', 'summary_month', 'issue_date', 'due_date', 'payment_method']);
                create_summary_invoice($pdo, $_POST, $defaultTaxRate);
                flash_set('success', '月まとめ請求書を作成しました。対象作業を請求済みに変更しています。');
                redirect('/?page=invoices');

            case 'update_invoice_payment':
                require_fields($_POST, ['id', 'status']);
                update_invoice_payment($pdo, $_POST);
                flash_set('success', '請求書の入金状況を更新しました。');
                redirect('/?page=payments');

            case 'update_sale_received':
                update_sale_received($pdo, (int) $_POST['id'], isset($_POST['received_flag']));
                flash_set('success', '売上の入金状況を更新しました。');
                redirect('/?page=payments');
        }
    }

    $action = $_GET['action'] ?? '';

    if ($action === 'export_csv') {
        $rows = moneyforward_rows($pdo, $month);
        $filename = 'moneyforward_' . $month . '.csv';

        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        echo "\xEF\xBB\xBF";
        $stream = fopen('php://output', 'wb');
        fputcsv($stream, moneyforward_headers());
        foreach ($rows as $row) {
            fputcsv($stream, $row);
        }
        fclose($stream);
        exit;
    }

    if ($action === 'invoice_pdf') {
        $invoice = get_invoice($pdo, (int) ($_GET['id'] ?? 0));
        if (!$invoice) {
            throw new RuntimeException('請求書が見つかりません。');
        }

        $lines = invoice_lines_for_render($pdo, $invoice);
        $options = new Options();
        $options->set('defaultFont', 'ipag');
        $dompdf = new Dompdf($options);
        $dompdf->loadHtml(invoice_html($invoice, $lines, $config), 'UTF-8');
        $dompdf->setPaper('A4');
        $dompdf->render();
        $dompdf->stream($invoice['invoice_number'] . '.pdf', ['Attachment' => true]);
        exit;
    }
} catch (Throwable $e) {
    flash_set('error', $e->getMessage());
    redirect('/?page=' . urlencode($page));
}

$pageTitle = $page === 'invoice_view' ? '請求書表示' : (page_links()[$page] ?? 'ダッシュボード');
$activePage = $page;
$expenseHints = expense_hints();

$workLogCustomers = list_client_names($pdo, true);
$allClients = list_client_names($pdo);
$summaryMonth = $_GET['summary_month'] ?? current_month();
$summaryCustomerName = trim($_GET['customer_name'] ?? '');
$summaryPreview = null;
if ($page === 'invoices' && isset($_GET['preview_summary']) && $summaryCustomerName !== '') {
    $summaryPreview = monthly_invoice_preview($pdo, $summaryMonth, $summaryCustomerName, $defaultTaxRate);
}

ob_start();

switch ($page) {
    case 'sales':
        $sales = list_sales($pdo);
        ?>
        <section class="grid gap-6 lg:grid-cols-[420px_1fr]">
            <div class="card-surface rounded-[28px] p-6">
                <div class="mb-5">
                    <h2 class="font-display text-xl font-semibold">売上登録</h2>
                    <p class="mt-1 text-sm text-ink-700/65">売上が入った日を、家計簿のようにさっと記録します。</p>
                </div>
                <form method="post" class="space-y-4">
                    <input type="hidden" name="action" value="save_sale">
                    <label class="block">
                        <span class="mb-2 block text-sm font-medium">いつ？</span>
                        <input class="w-full rounded-2xl border-sand-200 bg-sand-50" type="date" name="sale_date" value="<?= h(today()) ?>" required>
                    </label>
                    <label class="block">
                        <span class="mb-2 block text-sm font-medium">誰から？</span>
                        <input class="w-full rounded-2xl border-sand-200 bg-sand-50" type="text" name="customer_name" placeholder="例: 株式会社サンプル" required>
                    </label>
                    <label class="block">
                        <span class="mb-2 block text-sm font-medium">何の売上？</span>
                        <input class="w-full rounded-2xl border-sand-200 bg-sand-50" type="text" name="description" placeholder="例: デザイン制作費" required>
                    </label>
                    <label class="block">
                        <span class="mb-2 block text-sm font-medium">いくら？</span>
                        <input class="w-full rounded-2xl border-sand-200 bg-sand-50" type="number" name="amount" min="0" step="1" required>
                    </label>
                    <label class="block">
                        <span class="mb-2 block text-sm font-medium">どこに入った？</span>
                        <select class="w-full rounded-2xl border-sand-200 bg-sand-50" name="payment_method" required>
                            <?php foreach (sale_payment_methods() as $value => $label): ?>
                                <option value="<?= h($value) ?>"><?= h($label) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label class="flex items-center gap-3 rounded-2xl bg-sand-50 px-4 py-3 text-sm">
                        <input type="checkbox" name="received_flag" value="1" class="rounded border-sand-300 text-moss-600">
                        <span>もう入金された</span>
                    </label>
                    <label class="block">
                        <span class="mb-2 block text-sm font-medium">メモ</span>
                        <textarea class="w-full rounded-2xl border-sand-200 bg-sand-50" name="notes" rows="3" placeholder="任意"></textarea>
                    </label>
                    <button class="w-full rounded-2xl bg-moss-600 px-4 py-3 font-medium text-white transition hover:bg-moss-700">売上を登録する</button>
                </form>
            </div>

            <div class="card-surface rounded-[28px] p-6">
                <div class="mb-5">
                    <h2 class="font-display text-xl font-semibold">最近の売上一覧</h2>
                    <p class="mt-1 text-sm text-ink-700/65">請求書から自動追加された売上もここに並びます。</p>
                </div>
                <div class="table-wrap overflow-x-auto">
                    <table>
                        <thead>
                            <tr>
                                <th>日付</th>
                                <th>顧客</th>
                                <th>内容</th>
                                <th>金額</th>
                                <th>入金先</th>
                                <th>状況</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($sales as $sale): ?>
                                <tr>
                                    <td><?= h($sale['sale_date']) ?></td>
                                    <td><?= h($sale['customer_name']) ?></td>
                                    <td><?= h($sale['description']) ?></td>
                                    <td class="font-semibold"><?= h(money($sale['amount'])) ?></td>
                                    <td><?= h(sale_payment_methods()[$sale['payment_method']] ?? $sale['payment_method']) ?></td>
                                    <td><span class="status-pill <?= $sale['received_flag'] ? 'status-paid' : 'status-unpaid' ?>"><?= $sale['received_flag'] ? '入金済み' : '未入金' ?></span></td>
                                </tr>
                            <?php endforeach; ?>
                            <?php if (!$sales): ?>
                                <tr><td colspan="6" class="text-center text-sm text-ink-700/55">まだ売上がありません。</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </section>
        <?php
        break;

    case 'work_logs':
        $workLogs = list_work_logs($pdo);
        ?>
        <section class="grid gap-6 lg:grid-cols-[420px_1fr]">
            <div class="card-surface rounded-[28px] p-6">
                <div class="mb-5">
                    <h2 class="font-display text-xl font-semibold">作業記録</h2>
                    <p class="mt-1 text-sm text-ink-700/65">月末にまとめ請求する前提で、日々の作業を積み上げておきます。</p>
                </div>
                <form method="post" class="space-y-4">
                    <input type="hidden" name="action" value="save_work_log">
                    <label class="block">
                        <span class="mb-2 block text-sm font-medium">作業日</span>
                        <input class="w-full rounded-2xl border-sand-200 bg-sand-50" type="date" name="work_date" value="<?= h(today()) ?>" required>
                    </label>
                    <label class="block">
                        <span class="mb-2 block text-sm font-medium">請求先</span>
                        <input class="w-full rounded-2xl border-sand-200 bg-sand-50" type="text" name="client_name" list="client-list" placeholder="例: 株式会社サンプル" required>
                        <datalist id="client-list">
                            <?php foreach ($allClients as $clientName): ?>
                                <option value="<?= h($clientName) ?>"></option>
                            <?php endforeach; ?>
                        </datalist>
                    </label>
                    <label class="block">
                        <span class="mb-2 block text-sm font-medium">作業内容</span>
                        <input class="w-full rounded-2xl border-sand-200 bg-sand-50" type="text" name="title" placeholder="例: SNS投稿作成 4本" required>
                    </label>
                    <label class="block">
                        <span class="mb-2 block text-sm font-medium">詳細メモ</span>
                        <textarea class="w-full rounded-2xl border-sand-200 bg-sand-50" name="description" rows="3" placeholder="任意"></textarea>
                    </label>
                    <label class="block">
                        <span class="mb-2 block text-sm font-medium">金額</span>
                        <input class="w-full rounded-2xl border-sand-200 bg-sand-50" type="number" name="amount" min="0" step="1" required>
                    </label>
                    <label class="block">
                        <span class="mb-2 block text-sm font-medium">課税区分</span>
                        <select class="w-full rounded-2xl border-sand-200 bg-sand-50" name="tax_type" required>
                            <?php foreach (work_log_tax_types() as $value => $label): ?>
                                <option value="<?= h($value) ?>"><?= h($label) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label class="block">
                        <span class="mb-2 block text-sm font-medium">請求状態</span>
                        <select class="w-full rounded-2xl border-sand-200 bg-sand-50" name="billing_status" required>
                            <?php foreach (work_log_billing_statuses() as $value => $label): ?>
                                <option value="<?= h($value) ?>"><?= h($label) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <button class="w-full rounded-2xl bg-moss-600 px-4 py-3 font-medium text-white transition hover:bg-moss-700">作業記録を登録する</button>
                </form>
            </div>

            <div class="card-surface rounded-[28px] p-6">
                <div class="mb-5">
                    <h2 class="font-display text-xl font-semibold">作業記録一覧</h2>
                    <p class="mt-1 text-sm text-ink-700/65">未請求の作業だけが月まとめ請求の候補になります。</p>
                </div>
                <div class="table-wrap overflow-x-auto">
                    <table>
                        <thead>
                            <tr>
                                <th>作業日</th>
                                <th>請求先</th>
                                <th>作業内容</th>
                                <th>金額</th>
                                <th>課税区分</th>
                                <th>請求状態</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($workLogs as $log): ?>
                                <tr>
                                    <td><?= h($log['work_date']) ?></td>
                                    <td><?= h($log['client_name']) ?></td>
                                    <td>
                                        <div class="font-medium"><?= h($log['title']) ?></div>
                                        <?php if (!empty($log['description'])): ?>
                                            <div class="mt-1 text-sm text-ink-700/60"><?= h($log['description']) ?></div>
                                        <?php endif; ?>
                                    </td>
                                    <td class="font-semibold"><?= h(money($log['amount'])) ?></td>
                                    <td><?= h(work_log_tax_types()[$log['tax_type']] ?? $log['tax_type']) ?></td>
                                    <td>
                                        <span class="status-pill <?= $log['billing_status'] === 'billed' ? 'status-paid' : 'status-unpaid' ?>">
                                            <?= h(work_log_billing_statuses()[$log['billing_status']] ?? $log['billing_status']) ?>
                                        </span>
                                        <?php if (!empty($log['invoice_number'])): ?>
                                            <div class="mt-1 text-xs text-ink-700/55"><?= h($log['invoice_number']) ?></div>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            <?php if (!$workLogs): ?>
                                <tr><td colspan="6" class="text-center text-sm text-ink-700/55">まだ作業記録がありません。</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </section>
        <?php
        break;

    case 'expenses':
        $expenses = list_expenses($pdo);
        ?>
        <section class="grid gap-6 lg:grid-cols-[420px_1fr]">
            <div class="card-surface rounded-[28px] p-6">
                <div class="mb-5">
                    <h2 class="font-display text-xl font-semibold">経費登録</h2>
                    <p class="mt-1 text-sm text-ink-700/65">「何に使った？」「どこから払った？」だけで登録できます。</p>
                </div>
                <form method="post" class="space-y-4">
                    <input type="hidden" name="action" value="save_expense">
                    <input type="hidden" name="suggested_account" value="" data-suggested-account>
                    <label class="block">
                        <span class="mb-2 block text-sm font-medium">いつ？</span>
                        <input class="w-full rounded-2xl border-sand-200 bg-sand-50" type="date" name="expense_date" value="<?= h(today()) ?>" required>
                    </label>
                    <label class="block">
                        <span class="mb-2 block text-sm font-medium">何に使った？</span>
                        <input class="w-full rounded-2xl border-sand-200 bg-sand-50" type="text" name="description" placeholder="例: Adobe / カフェ / ガソリン" data-expense-description required>
                    </label>
                    <div data-expense-hint class="hidden rounded-2xl bg-moss-500/10 p-4 text-sm text-moss-700">
                        <div class="font-semibold">おすすめ候補</div>
                        <div class="mt-2">カテゴリ: <span data-expense-hint-category></span></div>
                        <div>会計ソフト向け変換候補: <span data-expense-hint-account></span></div>
                        <div class="mt-2 text-xs" data-expense-hint-message></div>
                    </div>
                    <label class="block">
                        <span class="mb-2 block text-sm font-medium">いくら？</span>
                        <input class="w-full rounded-2xl border-sand-200 bg-sand-50" type="number" name="amount" min="0" step="1" required>
                    </label>
                    <label class="block">
                        <span class="mb-2 block text-sm font-medium">どこから払った？</span>
                        <select class="w-full rounded-2xl border-sand-200 bg-sand-50" name="payment_source" required>
                            <?php foreach (expense_payment_sources() as $value => $label): ?>
                                <option value="<?= h($value) ?>"><?= h($label) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label class="block">
                        <span class="mb-2 block text-sm font-medium">ざっくりカテゴリ</span>
                        <select class="w-full rounded-2xl border-sand-200 bg-sand-50" name="category" data-expense-category required>
                            <?php foreach (expense_categories() as $value => $label): ?>
                                <option value="<?= h($value) ?>"><?= h($label) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label class="block">
                        <span class="mb-2 block text-sm font-medium">メモ</span>
                        <textarea class="w-full rounded-2xl border-sand-200 bg-sand-50" name="memo" rows="3" placeholder="任意"></textarea>
                    </label>
                    <button class="w-full rounded-2xl bg-moss-600 px-4 py-3 font-medium text-white transition hover:bg-moss-700">経費を登録する</button>
                </form>
            </div>

            <div class="card-surface rounded-[28px] p-6">
                <div class="mb-5">
                    <h2 class="font-display text-xl font-semibold">最近の経費一覧</h2>
                    <p class="mt-1 text-sm text-ink-700/65">個人カードや個人口座での支払いは「個人立替」として見えるようにしています。</p>
                </div>
                <div class="table-wrap overflow-x-auto">
                    <table>
                        <thead>
                            <tr>
                                <th>日付</th>
                                <th>内容</th>
                                <th>金額</th>
                                <th>支払い元</th>
                                <th>カテゴリ</th>
                                <th>補足</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($expenses as $expense): ?>
                                <tr>
                                    <td><?= h($expense['expense_date']) ?></td>
                                    <td><?= h($expense['description']) ?></td>
                                    <td class="font-semibold"><?= h(money($expense['amount'])) ?></td>
                                    <td><?= h(expense_payment_sources()[$expense['payment_source']] ?? $expense['payment_source']) ?></td>
                                    <td><?= h(expense_categories()[$expense['category']] ?? $expense['category']) ?></td>
                                    <td>
                                        <?php if ((int) $expense['owner_borrow_flag'] === 1): ?>
                                            <span class="status-pill status-unpaid">個人立替</span>
                                        <?php else: ?>
                                            <span class="text-sm text-ink-700/60"><?= h($expense['suggested_account'] ?: '通常支出') ?></span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            <?php if (!$expenses): ?>
                                <tr><td colspan="6" class="text-center text-sm text-ink-700/55">まだ経費がありません。</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </section>
        <?php
        break;

    case 'transfers':
        $transfers = list_transfers($pdo);
        ?>
        <section class="grid gap-6 lg:grid-cols-[420px_1fr]">
            <div class="card-surface rounded-[28px] p-6">
                <div class="mb-5">
                    <h2 class="font-display text-xl font-semibold">口座間送金</h2>
                    <p class="mt-1 text-sm text-ink-700/65">楽天銀行→PayPay銀行のような移動だけを整理します。</p>
                </div>
                <form method="post" class="space-y-4">
                    <input type="hidden" name="action" value="save_transfer">
                    <label class="block">
                        <span class="mb-2 block text-sm font-medium">いつ？</span>
                        <input class="w-full rounded-2xl border-sand-200 bg-sand-50" type="date" name="transfer_date" value="<?= h(today()) ?>" required>
                    </label>
                    <label class="block">
                        <span class="mb-2 block text-sm font-medium">どこから？</span>
                        <input class="w-full rounded-2xl border-sand-200 bg-sand-50" type="text" name="from_account" placeholder="例: 楽天銀行" required>
                    </label>
                    <label class="block">
                        <span class="mb-2 block text-sm font-medium">どこへ？</span>
                        <input class="w-full rounded-2xl border-sand-200 bg-sand-50" type="text" name="to_account" placeholder="例: PayPay銀行" required>
                    </label>
                    <label class="block">
                        <span class="mb-2 block text-sm font-medium">いくら？</span>
                        <input class="w-full rounded-2xl border-sand-200 bg-sand-50" type="number" name="amount" min="0" step="1" required>
                    </label>
                    <label class="block">
                        <span class="mb-2 block text-sm font-medium">メモ</span>
                        <textarea class="w-full rounded-2xl border-sand-200 bg-sand-50" name="memo" rows="3" placeholder="任意"></textarea>
                    </label>
                    <button class="w-full rounded-2xl bg-moss-600 px-4 py-3 font-medium text-white transition hover:bg-moss-700">送金を登録する</button>
                </form>
            </div>

            <div class="card-surface rounded-[28px] p-6">
                <h2 class="mb-5 font-display text-xl font-semibold">送金履歴</h2>
                <div class="table-wrap overflow-x-auto">
                    <table>
                        <thead>
                            <tr>
                                <th>日付</th>
                                <th>移動</th>
                                <th>金額</th>
                                <th>メモ</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($transfers as $transfer): ?>
                                <tr>
                                    <td><?= h($transfer['transfer_date']) ?></td>
                                    <td><?= h($transfer['from_account']) ?> → <?= h($transfer['to_account']) ?></td>
                                    <td class="font-semibold"><?= h(money($transfer['amount'])) ?></td>
                                    <td><?= h($transfer['memo']) ?></td>
                                </tr>
                            <?php endforeach; ?>
                            <?php if (!$transfers): ?>
                                <tr><td colspan="4" class="text-center text-sm text-ink-700/55">まだ送金履歴がありません。</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </section>
        <?php
        break;

    case 'invoices':
        $invoices = list_invoices($pdo);
        $invoiceNumber = next_invoice_number($pdo);
        ?>
        <section class="space-y-6">
            <div class="grid gap-6 xl:grid-cols-2">
                <div class="card-surface rounded-[28px] p-6">
                    <div class="mb-5">
                        <h2 class="font-display text-xl font-semibold">通常請求書</h2>
                        <p class="mt-1 text-sm text-ink-700/65">単発の売上をそのまま請求書にする時はこちらです。</p>
                    </div>
                    <form method="post" class="space-y-4">
                        <input type="hidden" name="action" value="save_invoice">
                        <label class="block">
                            <span class="mb-2 block text-sm font-medium">請求書番号</span>
                            <input class="w-full rounded-2xl border-sand-200 bg-sand-50" type="text" name="invoice_number" value="<?= h($invoiceNumber) ?>">
                        </label>
                        <label class="block">
                            <span class="mb-2 block text-sm font-medium">宛名</span>
                            <input class="w-full rounded-2xl border-sand-200 bg-sand-50" type="text" name="customer_name" required>
                        </label>
                        <label class="block">
                            <span class="mb-2 block text-sm font-medium">品目</span>
                            <input class="w-full rounded-2xl border-sand-200 bg-sand-50" type="text" name="item_name" placeholder="例: SNS運用代行" required>
                        </label>
                        <label class="block">
                            <span class="mb-2 block text-sm font-medium">金額</span>
                            <input class="w-full rounded-2xl border-sand-200 bg-sand-50" type="number" name="amount" min="0" step="1" required>
                        </label>
                        <label class="block">
                            <span class="mb-2 block text-sm font-medium">発行日</span>
                            <input class="w-full rounded-2xl border-sand-200 bg-sand-50" type="date" name="issue_date" value="<?= h(today()) ?>" required>
                        </label>
                        <label class="block">
                            <span class="mb-2 block text-sm font-medium">支払期限</span>
                            <input class="w-full rounded-2xl border-sand-200 bg-sand-50" type="date" name="due_date" value="<?= h((new DateTimeImmutable('+14 days'))->format('Y-m-d')) ?>" required>
                        </label>
                        <label class="block">
                            <span class="mb-2 block text-sm font-medium">入金予定先</span>
                            <select class="w-full rounded-2xl border-sand-200 bg-sand-50" name="payment_method" required>
                                <?php foreach (sale_payment_methods() as $value => $label): ?>
                                    <option value="<?= h($value) ?>"><?= h($label) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                        <button class="w-full rounded-2xl bg-moss-600 px-4 py-3 font-medium text-white transition hover:bg-moss-700">通常請求書を作成する</button>
                    </form>
                </div>

                <div class="card-surface rounded-[28px] p-6">
                    <div class="mb-5">
                        <h2 class="font-display text-xl font-semibold">月まとめ請求</h2>
                        <p class="mt-1 text-sm text-ink-700/65">対象月と請求先を選ぶと、未請求の作業記録を1枚にまとめます。</p>
                    </div>
                    <form method="get" class="space-y-4">
                        <input type="hidden" name="page" value="invoices">
                        <input type="hidden" name="preview_summary" value="1">
                        <label class="block">
                            <span class="mb-2 block text-sm font-medium">対象月</span>
                            <input class="w-full rounded-2xl border-sand-200 bg-sand-50" type="month" name="summary_month" value="<?= h($summaryMonth) ?>" required>
                        </label>
                        <label class="block">
                            <span class="mb-2 block text-sm font-medium">請求先</span>
                            <select class="w-full rounded-2xl border-sand-200 bg-sand-50" name="customer_name" required>
                                <option value="">選択してください</option>
                                <?php foreach ($workLogCustomers as $clientName): ?>
                                    <option value="<?= h($clientName) ?>" <?= $summaryCustomerName === $clientName ? 'selected' : '' ?>><?= h($clientName) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                        <div class="rounded-2xl bg-sand-50 p-4 text-sm text-ink-700/70">
                            消費税率: <?= h(percent_label($defaultTaxRate)) ?>。設定値から変更できる構成です。
                        </div>
                        <button class="w-full rounded-2xl bg-sand-100 px-4 py-3 font-medium text-ink-800">月まとめ請求をプレビューする</button>
                    </form>
                </div>
            </div>

            <?php if ($summaryPreview): ?>
                <div class="card-surface rounded-[28px] p-6">
                    <div class="mb-5 flex flex-col gap-2 md:flex-row md:items-end md:justify-between">
                        <div>
                            <h2 class="font-display text-xl font-semibold">月まとめ請求プレビュー</h2>
                            <p class="mt-1 text-sm text-ink-700/65"><?= h($summaryPreview['customer_name']) ?> / <?= h(format_month_label($summaryPreview['month'])) ?></p>
                        </div>
                        <div class="text-sm text-ink-700/60">対象件数 <?= count($summaryPreview['logs']) ?>件</div>
                    </div>

                    <?php if ($summaryPreview['logs']): ?>
                        <div class="table-wrap overflow-x-auto">
                            <table>
                                <thead>
                                    <tr>
                                        <th>作業日</th>
                                        <th>作業内容</th>
                                        <th>課税区分</th>
                                        <th>金額</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($summaryPreview['logs'] as $log): ?>
                                        <tr>
                                            <td><?= h($log['work_date']) ?></td>
                                            <td>
                                                <div class="font-medium"><?= h($log['title']) ?></div>
                                                <?php if (!empty($log['description'])): ?>
                                                    <div class="mt-1 text-sm text-ink-700/60"><?= h($log['description']) ?></div>
                                                <?php endif; ?>
                                            </td>
                                            <td><?= h(work_log_tax_types()[$log['tax_type']] ?? $log['tax_type']) ?></td>
                                            <td class="font-semibold"><?= h(money($log['amount'])) ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>

                        <div class="mt-6 grid gap-6 xl:grid-cols-[1fr_340px]">
                            <form method="post" class="space-y-4">
                                <input type="hidden" name="action" value="save_summary_invoice">
                                <input type="hidden" name="customer_name" value="<?= h($summaryPreview['customer_name']) ?>">
                                <input type="hidden" name="summary_month" value="<?= h($summaryPreview['month']) ?>">
                                <input type="hidden" name="tax_rate" value="<?= h((string) $summaryPreview['tax_rate']) ?>">
                                <label class="block">
                                    <span class="mb-2 block text-sm font-medium">請求書番号</span>
                                    <input class="w-full rounded-2xl border-sand-200 bg-sand-50" type="text" name="invoice_number" value="<?= h(next_invoice_number($pdo)) ?>">
                                </label>
                                <label class="block">
                                    <span class="mb-2 block text-sm font-medium">発行日</span>
                                    <input class="w-full rounded-2xl border-sand-200 bg-sand-50" type="date" name="issue_date" value="<?= h(today()) ?>" required>
                                </label>
                                <label class="block">
                                    <span class="mb-2 block text-sm font-medium">支払期限</span>
                                    <input class="w-full rounded-2xl border-sand-200 bg-sand-50" type="date" name="due_date" value="<?= h((new DateTimeImmutable('+14 days'))->format('Y-m-d')) ?>" required>
                                </label>
                                <label class="block">
                                    <span class="mb-2 block text-sm font-medium">入金予定先</span>
                                    <select class="w-full rounded-2xl border-sand-200 bg-sand-50" name="payment_method" required>
                                        <?php foreach (sale_payment_methods() as $value => $label): ?>
                                            <option value="<?= h($value) ?>"><?= h($label) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </label>
                                <label class="block">
                                    <span class="mb-2 block text-sm font-medium">メモ</span>
                                    <textarea class="w-full rounded-2xl border-sand-200 bg-sand-50" name="reminder_note" rows="3" placeholder="任意"></textarea>
                                </label>
                                <button class="w-full rounded-2xl bg-moss-600 px-4 py-3 font-medium text-white transition hover:bg-moss-700">この内容で請求書を確定する</button>
                            </form>

                            <div class="rounded-[28px] bg-sand-50 p-5">
                                <div class="space-y-3 text-sm">
                                    <div class="flex items-center justify-between"><span>小計</span><span class="font-semibold"><?= h(money($summaryPreview['subtotal'])) ?></span></div>
                                    <div class="flex items-center justify-between"><span>消費税 (<?= h(percent_label($summaryPreview['tax_rate'])) ?>)</span><span class="font-semibold"><?= h(money($summaryPreview['tax_amount'])) ?></span></div>
                                    <div class="flex items-center justify-between border-t border-sand-200 pt-3 text-lg font-semibold text-moss-700"><span>合計金額</span><span><?= h(money($summaryPreview['total_amount'])) ?></span></div>
                                </div>
                            </div>
                        </div>
                    <?php else: ?>
                        <div class="rounded-3xl bg-sand-50 px-4 py-6 text-center text-sm text-ink-700/55">この条件に一致する未請求の作業記録はありません。</div>
                    <?php endif; ?>
                </div>
            <?php endif; ?>

            <div class="card-surface rounded-[28px] p-6">
                <div class="mb-5">
                    <h2 class="font-display text-xl font-semibold">請求一覧</h2>
                    <p class="mt-1 text-sm text-ink-700/65">月まとめ請求も通常請求もここで確認できます。</p>
                </div>
                <div class="table-wrap overflow-x-auto">
                    <table>
                        <thead>
                            <tr>
                                <th>番号</th>
                                <th>種別</th>
                                <th>宛名</th>
                                <th>内容</th>
                                <th>合計</th>
                                <th>期限</th>
                                <th>状況</th>
                                <th>操作</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($invoices as $invoice): ?>
                                <tr>
                                    <td><?= h($invoice['invoice_number']) ?></td>
                                    <td>
                                        <?= h(invoice_type_labels()[$invoice['invoice_type'] ?? 'standard'] ?? '請求書') ?>
                                        <?php if (!empty($invoice['target_month'])): ?>
                                            <div class="mt-1 text-xs text-ink-700/55"><?= h(format_month_label($invoice['target_month'])) ?></div>
                                        <?php endif; ?>
                                    </td>
                                    <td><?= h($invoice['customer_name']) ?></td>
                                    <td><?= h($invoice['item_name']) ?></td>
                                    <td class="font-semibold"><?= h(money($invoice['amount'])) ?></td>
                                    <td><?= h($invoice['due_date']) ?></td>
                                    <td><span class="status-pill status-<?= h($invoice['status']) ?>"><?= h(invoice_statuses()[$invoice['status']] ?? $invoice['status']) ?></span></td>
                                    <td class="space-x-2">
                                        <a href="/?page=invoice_view&id=<?= (int) $invoice['id'] ?>" class="rounded-full bg-sand-100 px-3 py-2 text-xs font-medium text-ink-700">表示</a>
                                        <a href="/?action=invoice_pdf&id=<?= (int) $invoice['id'] ?>" class="rounded-full bg-moss-600 px-3 py-2 text-xs font-medium text-white">PDF</a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            <?php if (!$invoices): ?>
                                <tr><td colspan="8" class="text-center text-sm text-ink-700/55">まだ請求書がありません。</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </section>
        <?php
        break;

    case 'payments':
        $board = payment_board($pdo);
        ?>
        <section class="space-y-6">
            <div class="card-surface rounded-[28px] p-6">
                <div class="mb-5">
                    <h2 class="font-display text-xl font-semibold">入金管理</h2>
                    <p class="mt-1 text-sm text-ink-700/65">未入金・一部入金・督促メモをここで確認します。</p>
                </div>
                <div class="table-wrap overflow-x-auto">
                    <table>
                        <thead>
                            <tr>
                                <th>請求書番号</th>
                                <th>宛名</th>
                                <th>金額</th>
                                <th>期限</th>
                                <th>入金更新</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($board['invoices'] as $invoice): ?>
                                <tr>
                                    <td><?= h($invoice['invoice_number']) ?></td>
                                    <td><?= h($invoice['customer_name']) ?></td>
                                    <td><?= h(money($invoice['amount'])) ?></td>
                                    <td><?= h($invoice['due_date']) ?></td>
                                    <td>
                                        <form method="post" class="grid gap-2">
                                            <input type="hidden" name="action" value="update_invoice_payment">
                                            <input type="hidden" name="id" value="<?= (int) $invoice['id'] ?>">
                                            <div class="grid gap-2 md:grid-cols-[1fr_120px_auto]">
                                                <select class="rounded-2xl border-sand-200 bg-sand-50 text-sm" name="status">
                                                    <?php foreach (invoice_statuses() as $value => $label): ?>
                                                        <option value="<?= h($value) ?>" <?= $invoice['status'] === $value ? 'selected' : '' ?>><?= h($label) ?></option>
                                                    <?php endforeach; ?>
                                                </select>
                                                <input class="rounded-2xl border-sand-200 bg-sand-50 text-sm" type="number" name="paid_amount" min="0" step="1" value="<?= h((string) (int) $invoice['paid_amount']) ?>" placeholder="入金額">
                                                <button class="rounded-2xl bg-moss-600 px-4 py-2 text-sm font-medium text-white">更新</button>
                                            </div>
                                            <textarea class="w-full rounded-2xl border-sand-200 bg-sand-50 text-sm" name="reminder_note" rows="2" placeholder="督促内容や次回連絡日"><?= h($invoice['reminder_note']) ?></textarea>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            <?php if (!$board['invoices']): ?>
                                <tr><td colspan="5" class="text-center text-sm text-ink-700/55">未入金の請求書はありません。</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="card-surface rounded-[28px] p-6">
                <div class="mb-5">
                    <h2 class="font-display text-xl font-semibold">未入金の売上</h2>
                    <p class="mt-1 text-sm text-ink-700/65">請求書なしで管理している売上もここから入金済みにできます。</p>
                </div>
                <div class="table-wrap overflow-x-auto">
                    <table>
                        <thead>
                            <tr>
                                <th>日付</th>
                                <th>顧客</th>
                                <th>内容</th>
                                <th>金額</th>
                                <th>入金切替</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($board['sales'] as $sale): ?>
                                <tr>
                                    <td><?= h($sale['sale_date']) ?></td>
                                    <td><?= h($sale['customer_name']) ?></td>
                                    <td><?= h($sale['description']) ?></td>
                                    <td><?= h(money($sale['amount'])) ?></td>
                                    <td>
                                        <form method="post" class="flex items-center gap-3">
                                            <input type="hidden" name="action" value="update_sale_received">
                                            <input type="hidden" name="id" value="<?= (int) $sale['id'] ?>">
                                            <label class="flex items-center gap-2 text-sm">
                                                <input type="checkbox" name="received_flag" value="1" class="rounded border-sand-300 text-moss-600">
                                                入金済みにする
                                            </label>
                                            <button class="rounded-2xl bg-moss-600 px-4 py-2 text-sm font-medium text-white">更新</button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            <?php if (!$board['sales']): ?>
                                <tr><td colspan="5" class="text-center text-sm text-ink-700/55">未入金の売上はありません。</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </section>
        <?php
        break;

    case 'exports':
        $rows = moneyforward_rows($pdo, $month);
        ?>
        <section class="grid gap-6 lg:grid-cols-[420px_1fr]">
            <div class="card-surface rounded-[28px] p-6">
                <div class="mb-5">
                    <h2 class="font-display text-xl font-semibold">CSV出力</h2>
                    <p class="mt-1 text-sm text-ink-700/65">MVPではマネーフォワード形式に対応しています。</p>
                </div>
                <form method="get" class="space-y-4">
                    <input type="hidden" name="page" value="exports">
                    <label class="block">
                        <span class="mb-2 block text-sm font-medium">対象月</span>
                        <input class="w-full rounded-2xl border-sand-200 bg-sand-50" type="month" name="month" value="<?= h($month) ?>">
                    </label>
                    <button class="w-full rounded-2xl bg-sand-100 px-4 py-3 font-medium text-ink-800">プレビューを更新</button>
                </form>
                <a href="/?action=export_csv&month=<?= h($month) ?>" class="mt-4 inline-flex w-full items-center justify-center rounded-2xl bg-moss-600 px-4 py-3 font-medium text-white">CSVをダウンロード</a>
                <div class="mt-4 rounded-2xl bg-sand-50 p-4 text-sm text-ink-700/70">出力対象: 売上・経費・口座間送金</div>
            </div>

            <div class="card-surface rounded-[28px] p-6">
                <div class="mb-5">
                    <h2 class="font-display text-xl font-semibold">出力プレビュー</h2>
                    <p class="mt-1 text-sm text-ink-700/65"><?= h($month) ?> の出力予定行数: <?= count($rows) ?> 行</p>
                </div>
                <div class="table-wrap overflow-x-auto">
                    <table>
                        <thead>
                            <tr>
                                <th>取引No</th>
                                <th>取引日</th>
                                <th>入る先</th>
                                <th>出る元</th>
                                <th>金額</th>
                                <th>摘要</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($rows as $row): ?>
                                <tr>
                                    <td><?= h($row[0]) ?></td>
                                    <td><?= h($row[1]) ?></td>
                                    <td><?= h(trim($row[2] . ' ' . $row[3])) ?></td>
                                    <td><?= h(trim($row[10] . ' ' . $row[11])) ?></td>
                                    <td><?= h(money((int) $row[8])) ?></td>
                                    <td><?= h($row[18]) ?></td>
                                </tr>
                            <?php endforeach; ?>
                            <?php if (!$rows): ?>
                                <tr><td colspan="6" class="text-center text-sm text-ink-700/55">この月の出力対象はまだありません。</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </section>
        <?php
        break;

    case 'invoice_view':
        $invoice = get_invoice($pdo, (int) ($_GET['id'] ?? 0));
        if (!$invoice) {
            ?>
            <div class="card-surface rounded-[28px] p-6">請求書が見つかりません。</div>
            <?php
            break;
        }
        $invoiceLines = invoice_lines_for_render($pdo, $invoice);
        $totals = invoice_totals($invoice);
        ?>
        <section class="space-y-6">
            <div class="no-print flex flex-wrap gap-3">
                <a href="/?page=invoices" class="rounded-full bg-sand-100 px-4 py-2 text-sm font-medium text-ink-800">一覧へ戻る</a>
                <a href="/?action=invoice_pdf&id=<?= (int) $invoice['id'] ?>" class="rounded-full bg-moss-600 px-4 py-2 text-sm font-medium text-white">PDFダウンロード</a>
                <button type="button" data-print-page class="rounded-full bg-ink-800 px-4 py-2 text-sm font-medium text-white">印刷</button>
            </div>
            <div class="invoice-sheet mx-auto max-w-5xl rounded-[32px] p-8 md:p-12">
                <div class="flex flex-col gap-6 border-b border-sand-200 pb-8 md:flex-row md:items-start md:justify-between">
                    <div>
                        <div class="font-display text-3xl font-semibold">請求書</div>
                        <p class="mt-2 text-sm text-ink-700/65"><?= h($config['app_name']) ?> / <?= h(invoice_type_labels()[$invoice['invoice_type'] ?? 'standard'] ?? '請求書') ?></p>
                    </div>
                    <div class="rounded-3xl bg-sand-50 px-5 py-4">
                        <div class="text-xs uppercase tracking-[0.2em] text-ink-700/50">Invoice No.</div>
                        <div class="mt-2 font-display text-2xl font-semibold"><?= h($invoice['invoice_number']) ?></div>
                    </div>
                </div>

                <div class="mt-10 grid gap-8 md:grid-cols-2">
                    <div>
                        <div class="text-sm text-ink-700/55">宛名</div>
                        <div class="mt-2 text-2xl font-semibold"><?= h($invoice['customer_name']) ?> 御中</div>
                    </div>
                    <div class="grid gap-4 text-sm">
                        <div class="flex justify-between gap-6 border-b border-sand-200 pb-3"><span>発行日</span><span><?= h($invoice['issue_date']) ?></span></div>
                        <div class="flex justify-between gap-6 border-b border-sand-200 pb-3"><span>支払期限</span><span><?= h($invoice['due_date']) ?></span></div>
                        <div class="flex justify-between gap-6 border-b border-sand-200 pb-3"><span>入金予定先</span><span><?= h(sale_payment_methods()[$invoice['payment_method']] ?? $invoice['payment_method']) ?></span></div>
                        <?php if (!empty($invoice['target_month'])): ?>
                            <div class="flex justify-between gap-6 border-b border-sand-200 pb-3"><span>対象月</span><span><?= h(format_month_label($invoice['target_month'])) ?></span></div>
                        <?php endif; ?>
                        <div class="flex justify-between gap-6 border-b border-sand-200 pb-3"><span>入金状況</span><span><?= h(invoice_statuses()[$invoice['status']] ?? $invoice['status']) ?></span></div>
                    </div>
                </div>

                <div class="mt-10 rounded-[28px] bg-moss-500/8 p-6">
                    <div class="text-sm text-ink-700/55">ご請求金額</div>
                    <div class="mt-3 font-display text-4xl font-semibold text-moss-700"><?= h(money($totals['total_amount'])) ?></div>
                </div>

                <div class="mt-10 overflow-hidden rounded-[28px] border border-sand-200">
                    <table class="w-full">
                        <thead class="bg-sand-50">
                            <tr>
                                <th class="px-5 py-4 text-left text-sm font-semibold">日付</th>
                                <th class="px-5 py-4 text-left text-sm font-semibold">内容</th>
                                <th class="px-5 py-4 text-left text-sm font-semibold">補足</th>
                                <th class="px-5 py-4 text-left text-sm font-semibold">金額</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($invoiceLines as $line): ?>
                                <tr>
                                    <td class="px-5 py-4"><?= h($line['date']) ?></td>
                                    <td class="px-5 py-4 font-medium"><?= h($line['title']) ?></td>
                                    <td class="px-5 py-4"><?= h((string) ($line['description'] ?? '')) ?></td>
                                    <td class="px-5 py-4 font-semibold"><?= h(money($line['amount'])) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <div class="mt-8 ml-auto max-w-sm rounded-[24px] bg-sand-50 p-5">
                    <div class="space-y-3 text-sm">
                        <div class="flex justify-between"><span>小計</span><span class="font-semibold"><?= h(money($totals['subtotal'])) ?></span></div>
                        <div class="flex justify-between"><span>消費税 (<?= h(percent_label($totals['tax_rate'])) ?>)</span><span class="font-semibold"><?= h(money($totals['tax_amount'])) ?></span></div>
                        <div class="flex justify-between border-t border-sand-200 pt-3 text-base font-semibold text-moss-700"><span>合計</span><span><?= h(money($totals['total_amount'])) ?></span></div>
                    </div>
                </div>

                <?php if (!empty($invoice['reminder_note'])): ?>
                    <div class="mt-8 rounded-[24px] bg-sand-50 p-5">
                        <div class="text-sm font-semibold">メモ</div>
                        <div class="mt-2 text-sm text-ink-700/70"><?= nl2br(h($invoice['reminder_note'])) ?></div>
                    </div>
                <?php endif; ?>
            </div>
        </section>
        <?php
        break;

    case 'dashboard':
    default:
        $dashboard = dashboard_data($pdo, $month);
        ?>
        <section class="space-y-6">
            <div class="flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between">
                <div>
                    <h2 class="font-display text-3xl font-semibold">今月の全体像</h2>
                    <p class="mt-2 text-sm text-ink-700/65">数字が苦手でも、今どれくらい動いているかだけ把握できる画面です。</p>
                </div>
                <form method="get" class="flex items-center gap-3">
                    <input type="hidden" name="page" value="dashboard">
                    <input type="month" name="month" value="<?= h($month) ?>" class="rounded-2xl border-sand-200 bg-white">
                    <button class="rounded-2xl bg-sand-100 px-4 py-2 text-sm font-medium text-ink-800">月を切り替える</button>
                </form>
            </div>

            <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-6">
                <div class="card-surface metric-card rounded-[28px] p-5">
                    <div class="text-sm text-ink-700/55">今月売上</div>
                    <div class="mt-3 font-display text-3xl font-semibold"><?= h(money($dashboard['sales_total'])) ?></div>
                </div>
                <div class="card-surface metric-card rounded-[28px] p-5">
                    <div class="text-sm text-ink-700/55">今月経費</div>
                    <div class="mt-3 font-display text-3xl font-semibold"><?= h(money($dashboard['expense_total'])) ?></div>
                </div>
                <div class="card-surface metric-card rounded-[28px] p-5">
                    <div class="text-sm text-ink-700/55">今月利益</div>
                    <div class="mt-3 font-display text-3xl font-semibold"><?= h(money($dashboard['profit'])) ?></div>
                </div>
                <div class="card-surface metric-card rounded-[28px] p-5">
                    <div class="text-sm text-ink-700/55">未入金件数</div>
                    <div class="mt-3 font-display text-3xl font-semibold"><?= (int) $dashboard['unpaid_count'] ?>件</div>
                </div>
                <div class="card-surface metric-card rounded-[28px] p-5">
                    <div class="text-sm text-ink-700/55">未請求作業</div>
                    <div class="mt-3 font-display text-3xl font-semibold"><?= (int) $dashboard['unbilled_work_count'] ?>件</div>
                </div>
                <div class="card-surface metric-card rounded-[28px] p-5">
                    <div class="text-sm text-ink-700/55">今月請求数</div>
                    <div class="mt-3 font-display text-3xl font-semibold"><?= count($dashboard['monthly_invoices']) ?>件</div>
                </div>
            </div>

            <div class="grid gap-6 xl:grid-cols-[1.2fr_0.8fr]">
                <div class="card-surface rounded-[28px] p-6">
                    <div class="mb-5">
                        <h3 class="font-display text-xl font-semibold">最近の取引</h3>
                        <p class="mt-1 text-sm text-ink-700/65">売上・作業・経費・送金・請求をまとめて見られます。</p>
                    </div>
                    <div class="space-y-3">
                        <?php foreach ($dashboard['recent_transactions'] as $item): ?>
                            <div class="flex items-start justify-between gap-4 rounded-3xl bg-sand-50 px-4 py-4">
                                <div>
                                    <div class="text-xs uppercase tracking-[0.2em] text-ink-700/45"><?= h($item['kind']) ?></div>
                                    <div class="mt-1 font-medium"><?= h($item['title']) ?></div>
                                    <div class="mt-1 text-sm text-ink-700/60"><?= h($item['subtitle']) ?></div>
                                </div>
                                <div class="text-right">
                                    <div class="text-sm text-ink-700/55"><?= h($item['activity_date']) ?></div>
                                    <div class="mt-2 font-display text-2xl font-semibold"><?= h(money($item['amount'])) ?></div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                        <?php if (!$dashboard['recent_transactions']): ?>
                            <div class="rounded-3xl bg-sand-50 px-4 py-6 text-center text-sm text-ink-700/55">まだ取引がありません。</div>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="card-surface rounded-[28px] p-6">
                    <div class="mb-5">
                        <h3 class="font-display text-xl font-semibold">今月の請求一覧</h3>
                        <p class="mt-1 text-sm text-ink-700/65">期限と入金状況だけ先に確認できます。</p>
                    </div>
                    <div class="space-y-3">
                        <?php foreach ($dashboard['monthly_invoices'] as $invoice): ?>
                            <div class="rounded-3xl bg-white px-4 py-4 shadow-sm">
                                <div class="flex items-start justify-between gap-4">
                                    <div>
                                        <div class="font-medium"><?= h($invoice['customer_name']) ?></div>
                                        <div class="mt-1 text-sm text-ink-700/60"><?= h($invoice['item_name']) ?></div>
                                    </div>
                                    <span class="status-pill status-<?= h($invoice['status']) ?>"><?= h(invoice_statuses()[$invoice['status']] ?? $invoice['status']) ?></span>
                                </div>
                                <div class="mt-4 flex items-end justify-between">
                                    <div class="text-sm text-ink-700/55">支払期限 <?= h($invoice['due_date']) ?></div>
                                    <div class="font-display text-2xl font-semibold"><?= h(money($invoice['amount'])) ?></div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                        <?php if (!$dashboard['monthly_invoices']): ?>
                            <div class="rounded-3xl bg-sand-50 px-4 py-6 text-center text-sm text-ink-700/55">今月の請求はまだありません。</div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </section>
        <?php
        break;
}

$content = (string) ob_get_clean();

include __DIR__ . '/partials/header.php';
echo $content;
include __DIR__ . '/partials/footer.php';
