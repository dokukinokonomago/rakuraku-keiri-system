<?php
$flash = flash_get();
$pageTitle = $pageTitle ?? '経理・請求ダッシュボード';
$activePage = $activePage ?? 'dashboard';
$appName = $config['app_name'] ?? '経理・請求ダッシュボード';
?>
<!DOCTYPE html>
<html lang="ja">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= h($pageTitle) ?> | <?= h($appName) ?></title>
    <script src="https://cdn.tailwindcss.com?plugins=forms,typography"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    fontFamily: {
                        sans: ['"Zen Kaku Gothic New"', 'sans-serif'],
                        display: ['Outfit', 'sans-serif']
                    },
                    colors: {
                        sand: {
                            50: '#fcfaf5',
                            100: '#f5efe4',
                            200: '#eadcc8',
                            300: '#dfc4a3'
                        },
                        moss: {
                            500: '#4d7c56',
                            600: '#3f6748',
                            700: '#2f4d35'
                        },
                        ink: {
                            700: '#2f3a33',
                            800: '#212923'
                        }
                    },
                    boxShadow: {
                        soft: '0 20px 45px rgba(88, 80, 58, 0.10)'
                    }
                }
            }
        };
    </script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@500;600;700&family=Zen+Kaku+Gothic+New:wght@400;500;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/assets/app.css">
</head>
<body class="min-h-screen bg-[#fcfaf5] text-ink-800" data-expense-hints='<?= h(json_encode(expense_hints(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) ?>'>
<div class="page-shell">
    <header class="border-b border-sand-200/80 bg-white/80 backdrop-blur">
        <div class="mx-auto flex max-w-7xl flex-col gap-4 px-4 py-5 md:flex-row md:items-end md:justify-between md:px-8">
            <div>
                <p class="font-display text-xs uppercase tracking-[0.24em] text-moss-600">Freelance Backoffice MVP</p>
                <h1 class="mt-2 text-2xl font-bold text-ink-800"><?= h($appName) ?></h1>
                <p class="mt-1 text-sm text-ink-700/70">簿記を見せずに、売上・支出・請求をひとつに整理します。</p>
            </div>
            <div class="rounded-2xl bg-sand-50 px-4 py-3 text-sm text-ink-700 shadow-soft">
                <div>今日: <?= h((new DateTimeImmutable())->format('Y年m月d日')) ?></div>
                <div class="mt-1 text-xs text-ink-700/60">入力ストレスを減らす家計簿感覚の業務画面</div>
            </div>
        </div>
        <nav class="mx-auto max-w-7xl overflow-x-auto px-4 pb-4 md:px-8">
            <ul class="flex min-w-max gap-2">
                <?php foreach (page_links() as $key => $label): ?>
                    <li>
                        <a
                            href="/?page=<?= h($key) ?>"
                            class="<?= $activePage === $key ? 'bg-moss-600 text-white' : 'bg-white text-ink-700 hover:bg-sand-100' ?> inline-flex rounded-full px-4 py-2 text-sm font-medium shadow-sm transition"
                        >
                            <?= h($label) ?>
                        </a>
                    </li>
                <?php endforeach; ?>
            </ul>
        </nav>
    </header>

    <main class="mx-auto max-w-7xl px-4 py-8 md:px-8">
        <?php if ($flash): ?>
            <div class="mb-6 rounded-2xl border border-moss-500/20 bg-moss-500/10 px-4 py-3 text-sm text-moss-700">
                <?= h($flash['message']) ?>
            </div>
        <?php endif; ?>
