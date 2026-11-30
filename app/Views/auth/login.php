<section class="card w-full max-w-sm p-6">
    <img src="<?= e(asset('favicon.svg')) ?>" alt="" class="size-10 rounded-lg">
    <h1 class="mt-4 text-xl font-semibold">Meu Web Scraping</h1>
    <p class="text-muted">Entre para abrir a fila do dia.</p>

    <?php if (!empty($erro)): ?>
        <p class="mt-4 rounded-lg border border-danger/30 bg-danger/10 p-3 text-sm" role="alert"><?= e($erro) ?></p>
    <?php endif; ?>

    <form method="post" action="<?= e(url('/login')) ?>" class="mt-6 grid gap-4">
        <?= csrf_field() ?>
        <label class="label">E-mail
            <input class="input" type="email" name="email" value="<?= e($email ?? '') ?>" autocomplete="username" required autofocus>
        </label>
        <label class="label">Senha
            <input class="input" type="password" name="senha" autocomplete="current-password" required>
        </label>
        <button type="submit" class="btn btn-primary">Entrar</button>
    </form>
</section>
