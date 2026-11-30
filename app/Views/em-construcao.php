<header class="mb-6">
    <h1 class="text-2xl font-semibold"><?= e($titulo) ?></h1>
</header>
<?php if (!empty($aviso)): ?>
    <p class="mb-3 rounded-lg border border-warn/30 bg-warn/10 p-3 text-sm" role="alert">
        <?= e($aviso) ?> <a class="text-accent-light underline" href="<?= e(url('/configuracoes')) ?>#cartao-instagram">Atualizar</a>
    </p>
<?php endif; ?>
<section class="card p-6">
    <p>Esta tela entra nas próximas etapas do plano.</p>
    <p class="mt-2 text-sm text-muted">Já dá para deixar as chaves prontas em <a class="text-accent-light underline" href="<?= e(url('/configuracoes')) ?>">Configurações</a>.</p>
</section>
