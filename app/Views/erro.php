<section class="card w-full max-w-sm p-6">
    <h1 class="text-2xl font-semibold"><?= e((string) $status) ?></h1>
    <p class="mt-2 break-words"><?= e($mensagem) ?></p>
    <p class="mt-4"><a class="text-accent-light underline" href="<?= e(url('/')) ?>">Voltar ao início</a></p>
</section>
