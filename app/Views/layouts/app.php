<?php
$menu = [
    'hoje' => ['Hoje', 'Hoje', 'sun', '/'],
    'leads' => ['Leads', 'Leads', 'users', '/leads'],
    'campanhas' => ['Campanhas', 'Campanhas', 'megaphone', '/campanhas'],
    'pipeline' => ['Pipeline', 'Pipeline', 'kanban', '/pipeline'],
    'configuracoes' => ['Configurações', 'Ajustes', 'settings', '/configuracoes'],
];
$ativo ??= '';
?>
<!doctype html>
<html lang="pt-BR">
<head>
    <?php require __DIR__ . '/../partials/head.php'; ?>
</head>
<body class="md:pl-60">
<aside class="fixed inset-x-0 bottom-0 z-30 border-t border-line bg-surface pb-[env(safe-area-inset-bottom)] md:inset-y-0 md:right-auto md:flex md:w-60 md:flex-col md:border-t-0 md:border-r md:p-4">
    <a href="<?= e(url('/')) ?>" class="mb-6 hidden items-center gap-2.5 px-2 font-semibold md:flex">
        <img src="<?= e(asset('favicon.svg')) ?>" alt="" class="size-8 rounded-lg">Meu Web Scraping
    </a>
    <nav class="grid grid-cols-5 gap-1 p-1 md:grid-cols-1 md:p-0" aria-label="Menu principal">
        <?php foreach ($menu as $key => [$label, $short, $icon, $href]): $on = $ativo === $key; ?>
            <a href="<?= e(url($href)) ?>"<?= $on ? ' aria-current="page"' : '' ?>
               class="flex min-h-14 flex-col items-center justify-center gap-1 rounded-lg px-1 text-[11px] font-medium md:min-h-11 md:flex-row md:justify-start md:gap-3 md:px-3 md:text-sm <?= $on ? 'bg-accent/18 text-txt' : 'text-muted hover:bg-white/5 hover:text-txt' ?>">
                <i data-icon="<?= e($icon) ?>" class="icon text-[20px] md:text-[18px] <?= $on ? 'text-accent-light' : '' ?>"></i>
                <span class="max-w-full truncate md:hidden"><?= e($short) ?></span>
                <span class="hidden md:inline"><?= e($label) ?></span>
            </a>
        <?php endforeach; ?>
    </nav>
    <form method="post" action="<?= e(url('/logout')) ?>" class="mt-auto hidden md:block">
        <?= csrf_field() ?>
        <button type="submit" class="btn btn-quiet w-full !justify-start"><i data-icon="log-out" class="icon"></i> Sair</button>
    </form>
</aside>

<main class="mx-auto max-w-4xl px-4 pt-5 pb-28 md:px-8 md:pt-8 md:pb-12">
    <?= $content ?>
</main>
</body>
</html>
