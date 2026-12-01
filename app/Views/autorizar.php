<section class="card w-full max-w-sm p-6">
    <img src="<?= e(asset('favicon.svg')) ?>" alt="" class="size-10 rounded-lg">
    <h1 class="mt-4 text-xl font-semibold">Permitir acesso?</h1>
    <p class="mt-2"><b class="break-words"><?= e($cliente) ?></b> quer operar o Meu Web Scraping.</p>
    <p class="mt-2 text-sm text-muted">Poderá ler leads, escrever rascunhos e organizar campanhas, conforme os grupos ligados em Configurações. Não envia mensagens. Você volta para <b class="text-txt"><?= e($destino) ?></b>.</p>
    <p class="mt-2 text-sm text-warn">Só permita se foi você que pediu esta conexão agora.</p>

    <form method="post" action="<?= e(url('/oauth/authorize')) ?>" class="mt-6 grid gap-2">
        <?= csrf_field() ?>
        <?php foreach ($campos as $nome => $valor): ?>
            <input type="hidden" name="<?= e($nome) ?>" value="<?= e(is_string($valor) ? $valor : '') ?>">
        <?php endforeach; ?>
        <button type="submit" name="decisao" value="permitir" class="btn btn-primary">Permitir</button>
        <button type="submit" name="decisao" value="negar" class="btn btn-ghost">Negar</button>
    </form>
</section>
