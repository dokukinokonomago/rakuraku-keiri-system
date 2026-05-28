<?php

declare(strict_types=1);

function h(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function redirect(string $path): never
{
    header('Location: ' . $path);
    exit;
}

function flash_set(string $type, string $message): void
{
    $_SESSION['flash'] = [
        'type' => $type,
        'message' => $message,
    ];
}

function flash_get(): ?array
{
    if (!isset($_SESSION['flash'])) {
        return null;
    }

    $flash = $_SESSION['flash'];
    unset($_SESSION['flash']);

    return $flash;
}

function money(float|string|int $amount): string
{
    return '¥' . number_format((float) $amount);
}

function today(): string
{
    return date('Y-m-d');
}

function current_month(): string
{
    return date('Y-m');
}

function month_bounds(string $month): array
{
    $start = DateTimeImmutable::createFromFormat('Y-m', $month) ?: new DateTimeImmutable('first day of this month');
    $first = $start->modify('first day of this month');
    $last = $start->modify('last day of this month');

    return [$first->format('Y-m-d'), $last->format('Y-m-d')];
}

function sale_payment_methods(): array
{
    return [
        'bank_rakuten' => '楽天銀行',
        'bank_paypay' => 'PayPay銀行',
        'cash' => '現金',
        'other' => 'その他',
    ];
}

function expense_payment_sources(): array
{
    return [
        'business_card' => '事業カード',
        'personal_card' => '個人カード',
        'cash' => '現金',
        'personal_account' => '個人口座',
        'business_account' => '事業口座',
    ];
}

function expense_categories(): array
{
    return [
        'software' => 'ソフト利用',
        'communication' => '通信・ネット',
        'meeting' => '打ち合わせ',
        'vehicle' => '車・移動',
        'advertising' => '広告・販促',
        'supplies' => '備品',
        'travel' => '出張・交通',
        'outsourcing' => '外注',
        'rent' => '家賃・場所代',
        'utilities' => '水道光熱',
        'misc' => 'その他',
    ];
}

function invoice_statuses(): array
{
    return [
        'unpaid' => '未入金',
        'partial' => '一部入金',
        'paid' => '入金済み',
    ];
}

function page_links(): array
{
    return [
        'dashboard' => 'ダッシュボード',
        'sales' => '売上登録',
        'work_logs' => '作業記録',
        'expenses' => '経費登録',
        'transfers' => '口座間送金',
        'invoices' => '請求書',
        'payments' => '入金管理',
        'exports' => 'CSV出力',
    ];
}

function expense_hints(): array
{
    return [
        [
            'keywords' => ['adobe', 'canva', 'figma', 'notion'],
            'category' => 'software',
            'friendly' => 'ソフト利用',
            'account' => '通信費',
            'message' => 'ソフト利用の支出としてまとめる候補です。',
        ],
        [
            'keywords' => ['cafe', 'coffee', 'スタバ', 'カフェ', '喫茶'],
            'category' => 'meeting',
            'friendly' => '打ち合わせ',
            'account' => '会議費',
            'message' => '打ち合わせ費として扱う候補です。',
        ],
        [
            'keywords' => ['gasoline', 'ガソリン', 'eneos', '出光'],
            'category' => 'vehicle',
            'friendly' => '車・移動',
            'account' => '車両費',
            'message' => '車関連の支出として扱う候補です。',
        ],
        [
            'keywords' => ['docomo', 'softbank', 'au', 'wifi', 'internet', 'サーバー', 'ドメイン'],
            'category' => 'communication',
            'friendly' => '通信・ネット',
            'account' => '通信費',
            'message' => '通信やネット利用の支出として扱う候補です。',
        ],
        [
            'keywords' => ['meta', 'google ads', 'instagram広告', '広告', 'チラシ'],
            'category' => 'advertising',
            'friendly' => '広告・販促',
            'account' => '広告宣伝費',
            'message' => '集客や宣伝に使った費用の候補です。',
        ],
    ];
}

function find_expense_hint(string $text): ?array
{
    $needle = mb_strtolower(trim($text));
    if ($needle === '') {
        return null;
    }

    foreach (expense_hints() as $hint) {
        foreach ($hint['keywords'] as $keyword) {
            if (mb_strpos($needle, mb_strtolower($keyword)) !== false) {
                return $hint;
            }
        }
    }

    return null;
}

function account_from_expense_category(string $category, ?string $suggestedAccount = null): string
{
    if ($suggestedAccount) {
        return $suggestedAccount;
    }

    return match ($category) {
        'software', 'communication' => '通信費',
        'meeting' => '会議費',
        'vehicle' => '車両費',
        'advertising' => '広告宣伝費',
        'supplies' => '消耗品費',
        'travel' => '旅費交通費',
        'outsourcing' => '外注費',
        'rent' => '地代家賃',
        'utilities' => '水道光熱費',
        default => '雑費',
    };
}

function account_from_sale_payment_method(string $method, bool $received): array
{
    if (!$received) {
        return ['account' => '売掛金', 'subaccount' => '', 'partner' => ''];
    }

    return match ($method) {
        'bank_rakuten' => ['account' => '普通預金', 'subaccount' => '楽天銀行', 'partner' => ''],
        'bank_paypay' => ['account' => '普通預金', 'subaccount' => 'PayPay銀行', 'partner' => ''],
        'cash' => ['account' => '現金', 'subaccount' => '', 'partner' => ''],
        default => ['account' => '普通預金', 'subaccount' => 'その他', 'partner' => ''],
    };
}

function account_from_expense_payment_source(string $source): array
{
    return match ($source) {
        'business_card' => ['account' => '未払金', 'subaccount' => '事業カード'],
        'personal_card' => ['account' => '事業主借', 'subaccount' => '個人カード'],
        'cash' => ['account' => '現金', 'subaccount' => ''],
        'personal_account' => ['account' => '事業主借', 'subaccount' => '個人口座'],
        default => ['account' => '普通預金', 'subaccount' => '事業口座'],
    };
}

function account_from_transfer_name(string $name): array
{
    $lower = mb_strtolower($name);

    if (mb_strpos($lower, '現金') !== false || mb_strpos($lower, 'cash') !== false) {
        return ['account' => '現金', 'subaccount' => ''];
    }

    return ['account' => '普通預金', 'subaccount' => $name];
}

function moneyforward_headers(): array
{
    return [
        '取引No',
        '取引日',
        '借方勘定科目',
        '借方補助科目',
        '借方部門',
        '借方取引先',
        '借方税区分',
        '借方インボイス',
        '借方金額(円)',
        '借方税額',
        '貸方勘定科目',
        '貸方補助科目',
        '貸方部門',
        '貸方取引先',
        '貸方税区分',
        '貸方インボイス',
        '貸方金額(円)',
        '貸方税額',
        '摘要',
        '仕訳メモ',
        'タグ',
        'MF仕訳タイプ',
        '決算整理仕訳',
        '作成日時',
        '作成者',
        '最終更新日時',
        '最終更新者',
    ];
}

function build_moneyforward_row(
    int $transactionNo,
    string $date,
    array $debit,
    int|float|string $amount,
    array $credit,
    string $summary,
    string $memo
): array {
    $value = (string) (int) round((float) $amount);

    return [
        (string) $transactionNo,
        (new DateTimeImmutable($date))->format('Y/m/d'),
        $debit['account'] ?? '',
        $debit['subaccount'] ?? '',
        '',
        $debit['partner'] ?? '',
        '',
        '',
        $value,
        '0',
        $credit['account'] ?? '',
        $credit['subaccount'] ?? '',
        '',
        $credit['partner'] ?? '',
        '',
        '',
        $value,
        '0',
        $summary,
        $memo,
        '',
        'インポート',
        '',
        '',
        '',
        '',
        '',
    ];
}

function work_log_tax_types(): array
{
    return [
        'taxable' => '課税',
        'tax_included' => '税込',
        'non_taxable' => '非課税',
    ];
}

function work_log_billing_statuses(): array
{
    return [
        'unbilled' => '未請求',
        'billed' => '請求済み',
    ];
}

function invoice_type_labels(): array
{
    return [
        'standard' => '通常請求',
        'monthly_summary' => '月まとめ請求',
    ];
}

function default_invoice_tax_rate(array $config): float
{
    return (float) ($config['invoice']['default_tax_rate'] ?? 0.10);
}

function format_month_label(string $month): string
{
    $date = DateTimeImmutable::createFromFormat('Y-m', $month) ?: new DateTimeImmutable('first day of this month');
    return $date->format('Y年m月');
}

function percent_label(float $value): string
{
    return rtrim(rtrim(number_format($value * 100, 2), '0'), '.') . '%';
}

function calculate_invoice_totals(array $rows, float $taxRate): array
{
    $subtotal = 0.0;
    $taxAmount = 0.0;

    foreach ($rows as $row) {
        $amount = (float) ($row['amount'] ?? 0);
        $taxType = $row['tax_type'] ?? 'taxable';

        if ($taxType === 'tax_included') {
            $baseAmount = $amount / (1 + $taxRate);
            $subtotal += $baseAmount;
            $taxAmount += $amount - $baseAmount;
            continue;
        }

        $subtotal += $amount;
        if ($taxType === 'taxable') {
            $taxAmount += $amount * $taxRate;
        }
    }

    $subtotal = round($subtotal, 2);
    $taxAmount = round($taxAmount, 2);

    return [
        'subtotal' => $subtotal,
        'tax_amount' => $taxAmount,
        'total_amount' => round($subtotal + $taxAmount, 2),
        'tax_rate' => $taxRate,
    ];
}

function invoice_totals(array $invoice): array
{
    $subtotal = (float) ($invoice['subtotal_amount'] ?? 0);
    $taxAmount = (float) ($invoice['tax_amount'] ?? 0);
    $taxRate = (float) ($invoice['tax_rate'] ?? 0.10);
    $amount = (float) ($invoice['amount'] ?? 0);

    if ($subtotal <= 0 && $amount > 0 && (($invoice['invoice_type'] ?? 'standard') === 'standard')) {
        $subtotal = $amount;
    }

    return [
        'subtotal' => $subtotal,
        'tax_amount' => $taxAmount,
        'total_amount' => $amount > 0 ? $amount : round($subtotal + $taxAmount, 2),
        'tax_rate' => $taxRate,
    ];
}
