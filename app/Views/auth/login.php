<section class="card login-card">
    <h1 class="login-title">Meu Web Scraping</h1>
    <p class="muted">Entre para abrir a fila do dia.</p>

    <?php if (!empty($erro)): ?>
        <p class="alert" role="alert"><?= e($erro) ?></p>
    <?php endif; ?>

    <form method="post" action="<?= e(url('/login')) ?>" class="form">
        <?= csrf_field() ?>
        <label class="field">
            <span>E-mail</span>
            <input type="email" name="email" value="<?= e($email ?? '') ?>" autocomplete="username" required autofocus>
        </label>
        <label class="field">
            <span>Senha</span>
            <input type="password" name="senha" autocomplete="current-password" required>
        </label>
        <button type="submit" class="btn btn-primary">Entrar</button>
    </form>
</section>
