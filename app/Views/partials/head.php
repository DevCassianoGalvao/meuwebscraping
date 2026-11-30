<?php

use App\Core\Csrf;

$versao = static function (string $arquivo): string {
    $caminho = BASE_PATH . '/public/assets/' . $arquivo;

    return asset($arquivo) . (is_file($caminho) ? '?v=' . filemtime($caminho) : '');
};
?>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="theme-color" content="#07060B">
<meta name="robots" content="noindex, nofollow">
<meta name="csrf-token" content="<?= e(Csrf::token()) ?>">
<meta name="base-path" content="<?= e(rtrim(url('/'), '/')) ?>">
<title><?= e(($titulo ?? '') !== '' ? $titulo . ' · Meu Web Scraping' : 'Meu Web Scraping') ?></title>
<link rel="icon" href="<?= e($versao('favicon.svg')) ?>">
<link rel="stylesheet" href="<?= e($versao('css/app.css')) ?>">
<script defer src="<?= e($versao('js/icons.js')) ?>"></script>
<script defer src="<?= e($versao('js/app.js')) ?>"></script>
<?php foreach ($scripts ?? [] as $script): ?>
<script defer src="<?= e($versao('js/' . $script)) ?>"></script>
<?php endforeach; ?>
<script defer src="<?= e($versao('js/alpine.min.js')) ?>"></script>
