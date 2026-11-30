<?php
$menu = [
    'hoje' => ['Hoje', '/'],
    'leads' => ['Leads', '/leads'],
    'campanhas' => ['Campanhas', '/campanhas'],
    'pipeline' => ['Pipeline', '/pipeline'],
    'configuracoes' => ['Configurações', '/configuracoes'],
];
$ativo ??= '';
?>
<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#07060B">
    <meta name="robots" content="noindex, nofollow">
    <title><?= e(($titulo ?? '') !== '' ? $titulo . ' · Meu Web Scraping' : 'Meu Web Scraping') ?></title>
    <link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
</head>
<body>
<div class="shell">
    <aside class="sidebar">
        <div class="logo">Meu Web Scraping</div>
        <nav class="nav" aria-label="Menu principal">
            <?php foreach ($menu as $key => [$label, $href]): ?>
                <a href="<?= e(url($href)) ?>" class="nav-item<?= $ativo === $key ? ' is-active' : '' ?>"<?= $ativo === $key ? ' aria-current="page"' : '' ?>><?= e($label) ?></a>
            <?php endforeach; ?>
        </nav>
        <form method="post" action="<?= e(url('/logout')) ?>" class="logout">
            <?= csrf_field() ?>
            <button type="submit" class="btn btn-ghost">Sair</button>
        </form>
    </aside>

    <main class="content">
        <?= $content ?>
    </main>
</div>
</body>
</html>
