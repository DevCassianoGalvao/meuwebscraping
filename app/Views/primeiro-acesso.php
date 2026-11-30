<?php $json = json_encode($estado, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR); ?>
<script type="application/json" id="estado"><?= $json ?></script>

<div x-data="assistente" x-cloak>
    <header class="flex items-center justify-between gap-3">
        <img src="<?= e(asset('favicon.svg')) ?>" alt="" class="size-10 rounded-lg">
        <button type="button" class="btn btn-quiet" @click="concluir()">Fazer depois</button>
    </header>

    <p class="mt-6 text-sm text-muted" x-text="`Passo ${passo + 1} de ${passos.length}`"></p>
    <div class="progress mt-2"><span :style="{ width: ((passo + 1) / passos.length * 100) + '%' }"></span></div>
    <h1 class="mt-6 text-2xl font-semibold" x-text="atual.titulo"></h1>
    <p class="text-muted" x-text="atual.texto"></p>

    <!-- Passos 1 a 3: um cartão -->
    <template x-for="c in cartoes.filter((x) => x.id === atual.cartao)" :key="c.id">
        <form class="card mt-5 p-4" @submit.prevent="continuar()" novalidate>
            <?php $lista = 'campos(c)';
            require __DIR__ . '/partials/campos.php'; ?>
            <?php require __DIR__ . '/partials/resultado.php'; ?>
            <div class="mt-5 flex flex-wrap justify-between gap-2">
                <button type="button" class="btn btn-ghost" :disabled="ocupado !== null" @click="testar(c, atual.campos)">
                    <i x-icon="ocupado === c.id + ':testar' ? 'loader-circle' : 'flask-conical'" :class="ocupado === c.id + ':testar' && 'animate-spin'"></i>
                    <span x-text="ocupado === c.id + ':testar' ? 'Testando…' : c.botao"></span>
                </button>
                <button type="submit" class="btn btn-primary" :disabled="ocupado !== null">Salvar e continuar</button>
            </div>
        </form>
    </template>

    <!-- Passo 4: primeira campanha -->
    <template x-if="atual.cartao === null">
        <form class="card mt-5 grid gap-4 p-4" @submit.prevent="criarCampanha()" novalidate>
            <p class="text-sm text-muted" x-show="campanhas > 0" x-text="`Você já tem ${campanhas} campanha(s). Crie outra ou conclua.`"></p>
            <label class="label">Nome<input class="input" x-model="campanha.nome" placeholder="Dentistas em Nova Friburgo"><span class="text-xs text-danger" x-text="erros.nome"></span></label>
            <label class="label">Termos de busca (vírgula)<input class="input" x-model="campanha.termos" placeholder="dentista, clínica odontológica"><span class="text-xs text-danger" x-text="erros.termos"></span></label>
            <div class="grid grid-cols-[1fr_5rem] gap-3">
                <label class="label">Cidade<input class="input" x-model="campanha.cidade" placeholder="Nova Friburgo"><span class="text-xs text-danger" x-text="erros.cidade"></span></label>
                <label class="label">UF<input class="input uppercase" x-model="campanha.uf" maxlength="2"><span class="text-xs text-danger" x-text="erros.uf"></span></label>
            </div>
            <label class="label">Bairros (vírgula, opcional)<textarea class="input min-h-20" x-model="campanha.bairros" placeholder="Centro, Olaria, Cônego"></textarea></label>
            <div class="flex justify-end"><button type="submit" class="btn btn-primary" :disabled="ocupado !== null">Criar campanha e concluir</button></div>
        </form>
    </template>

    <div class="mt-4 flex justify-between">
        <button type="button" class="btn btn-quiet" :class="passo === 0 && 'invisible'" @click="voltar()">Voltar</button>
        <button type="button" class="btn btn-quiet" @click="pular()" x-text="passo === passos.length - 1 ? 'Concluir sem campanha' : 'Pular este passo'"></button>
    </div>
</div>
