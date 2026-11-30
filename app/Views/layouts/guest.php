<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#07060B">
    <meta name="robots" content="noindex, nofollow">
    <title><?= e($titulo ?? 'Meu Web Scraping') ?></title>
    <link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
</head>
<body class="guest">
<main class="guest-main">
    <?= $content ?>
</main>
</body>
</html>
