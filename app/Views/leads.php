<?php $json = json_encode($estado, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR); ?>
<script type="application/json" id="estado"><?= $json ?></script>

<div x-data="leads" x-cloak @keydown.window.escape="aberta && fechar()">
    <header class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="text-2xl font-semibold">Leads</h1>
            <p class="text-muted" x-text="lista.total.toLocaleString('pt-BR') + (lista.total === 1 ? ' lead' : ' leads') + (filtrosAtivos ? ' com estes filtros' : ' na base')"></p>
        </div>
        <a class="btn btn-ghost" :href="exportar()"><i x-icon="'upload'"></i> Exportar CSV</a>
    </header>

    <form class="card mt-6 grid gap-3 p-4 sm:grid-cols-2 lg:grid-cols-4" @submit.prevent="buscar(1)" @change="buscar(1)">
        <label class="label sm:col-span-2">Buscar<input class="input" type="search" x-model="f.texto" placeholder="Nome, e-mail, telefone ou @" @input.debounce.500ms="buscar(1)"></label>
        <label class="label">Campanha
            <select class="input" x-model="f.campanha"><option value="">Todas</option><template x-for="c in d.campanhas" :key="c.id"><option :value="c.id" x-text="c.nome"></option></template></select>
        </label>
        <label class="label">Cidade
            <select class="input" x-model="f.cidade"><option value="">Todas</option><template x-for="c in d.cidades" :key="c"><option :value="c" x-text="c"></option></template></select>
        </label>
        <label class="label">Sinal
            <select class="input" x-model="f.sinal"><option value="">Qualquer</option><template x-for="(nome, codigo) in sinais" :key="codigo"><option :value="codigo" x-text="nome"></option></template></select>
        </label>
        <label class="label">Faixa
            <select class="input" x-model="f.faixa"><option value="">Todas</option><option>A</option><option>B</option><option>C</option></select>
        </label>
        <label class="label">Situação
            <select class="input" x-model="f.situacao">
                <option value="">Todas</option><option value="fora_da_fila">Nunca entrou na fila</option><option value="na_fila">Na fila, pendente</option>
                <option value="sem_mensagem">Sem mensagem</option><option value="texto_modelo">Só texto do modelo (falta o Claude)</option><option value="texto_claude">Escrita pelo Claude ou API</option><option value="contatado">Já contatado</option><option value="guardado">Guardado para depois</option><option value="descartado">Descartado</option>
            </select>
        </label>
        <label class="label">Etapa
            <select class="input" x-model="f.etapa"><option value="">Todas</option><template x-for="e in etapas" :key="e[0]"><option :value="e[0]" x-text="e[1]"></option></template></select>
        </label>
        <details class="sm:col-span-2 lg:col-span-4" :open="avancado">
            <summary class="flex min-h-11 items-center gap-1 text-[13px] text-muted sm:min-h-9" @click="avancado = !avancado"><i x-icon="'filter'"></i> Mais filtros</summary>
            <div class="grid gap-3 pt-2 sm:grid-cols-2 lg:grid-cols-4">
                <label class="label">Fonte<select class="input" x-model="f.fonte"><option value="">Todas</option><option value="google_maps">Google Maps</option><option value="instagram">Instagram</option><option value="tiktok">TikTok</option><option value="cnpj">CNPJ</option></select></label>
                <label class="label">Contato<select class="input" x-model="f.canal"><option value="">Qualquer</option><option value="whatsapp">Com telefone</option><option value="email">Com e-mail</option></select></label>
                <label class="label">Nicho (categoria)<input class="input" x-model="f.nicho" @input.debounce.500ms="buscar(1)"></label>
                <label class="label">Bairro<input class="input" x-model="f.bairro" @input.debounce.500ms="buscar(1)"></label>
                <label class="label">Score mínimo<input class="input" type="number" min="0" max="100" x-model="f.nota_min"></label>
                <label class="label">Encontrados nos últimos<select class="input" x-model="f.dias"><option value="">Qualquer data</option><option value="1">1 dia</option><option value="7">7 dias</option><option value="30">30 dias</option></select></label>
                <label class="label">Ordem<select class="input" x-model="ordem"><option value="nota">Maior score</option><option value="recentes">Mais recentes</option><option value="avaliacoes">Mais avaliações</option><option value="nome">Nome</option></select></label>
                <div class="flex items-end"><button type="button" class="btn btn-quiet" @click="limpar()">Limpar filtros</button></div>
            </div>
        </details>
    </form>

    <div x-show="selecionados.length" class="sticky top-2 z-20 mt-4 flex flex-wrap items-center gap-2 rounded-xl border border-accent-light/50 bg-raised p-3 shadow-2xl">
        <span class="text-sm tabular-nums" x-text="selecionados.length + ' selecionado(s)'"></span>
        <button type="button" class="btn btn-primary" :disabled="ocupado" @click="lote('fila')"><i x-icon="'inbox'"></i> Pôr na fila de hoje</button>
        <button type="button" class="btn btn-ghost" :disabled="ocupado" @click="lote('modelo')"><i x-icon="'repeat'"></i> Mensagem pelo modelo</button>
        <button type="button" class="btn btn-ghost" x-show="d.tem_api" :disabled="ocupado" @click="lote('api')"><i x-icon="'sparkles'"></i> Mensagem pela API</button>
        <button type="button" class="btn btn-ghost" :disabled="ocupado" @click="lote('encerrar')"><i x-icon="'circle-x'"></i> Encerrar contato</button>
        <button type="button" class="btn btn-quiet !text-danger" :disabled="ocupado" @click="lote('descartar')"><i x-icon="'trash-2'"></i> Descartar</button>
        <button type="button" class="btn btn-quiet ml-auto" @click="selecionados = []">Limpar seleção</button>
    </div>

    <div class="mt-4 flex items-center gap-3 text-sm text-muted" x-show="lista.itens.length">
        <label class="flex min-h-11 items-center gap-2"><input type="checkbox" class="check" :checked="todosMarcados" @change="marcarTodos($event.target.checked)"> Marcar esta página</label>
    </div>

    <div x-show="carregando" class="mt-3 space-y-2"><template x-for="n in 4" :key="n"><div class="skeleton h-20 w-full"></div></template></div>
    <p x-show="!carregando && !lista.itens.length" class="card mt-4 p-8 text-center text-sm text-muted">Nenhum lead com estes filtros.</p>

    <ul x-show="!carregando" class="mt-1 space-y-2">
        <template x-for="l in lista.itens" :key="l.id">
            <li class="card flex items-start gap-3 p-3 sm:p-4" :class="selecionados.includes(l.id) && '!border-accent-light/60'">
                <input type="checkbox" class="check mt-2" :aria-label="'Selecionar ' + l.nome" :checked="selecionados.includes(l.id)" @change="marcar(l.id)">
                <span class="badge mt-0.5 size-8 shrink-0 justify-center !px-0 text-sm" :class="corFaixa(l.faixa)" x-text="l.faixa"></span>
                <div class="min-w-0 flex-1">
                    <button type="button" class="block max-w-full text-left font-semibold break-words hover:text-accent-light" @click="abrir(l.id)" x-text="l.nome"></button>
                    <p class="flex flex-wrap items-center gap-x-1.5 text-[13px] text-muted">
                        <span x-text="l.local || 'sem local'"></span>
                        <template x-if="l.nota !== null"><span class="flex items-center gap-1"><span aria-hidden="true">·</span><i x-icon="'star'" class="text-warn"></i><span class="tabular-nums" x-text="nota(l.nota) + ' (' + (l.avaliacoes ?? 0) + ')'"></span></span></template>
                        <span aria-hidden="true">·</span><span class="tabular-nums" x-text="(l.total ?? '?') + ' pts'"></span>
                        <span aria-hidden="true">·</span><span x-text="({ instagram: 'Instagram', tiktok: 'TikTok', cnpj: 'CNPJ' })[l.fonte] || 'Google Maps'"></span>
                    </p>
                    <div class="mt-2 flex flex-wrap gap-1.5">
                        <span class="badge" :class="l.etapa === 'novo' ? 'badge-off' : 'badge-accent'" x-text="etapa(l.etapa)"></span>
                        <span class="badge badge-warn" x-show="l.fila === 'pendente'">Na fila</span>
                        <span class="badge" x-show="l.escrita_por" :class="l.escrita_por === 'template' ? 'badge-warn' : 'badge-ok'" x-text="{ mcp: 'Texto do Claude', api: 'Texto da API', template: 'Texto do modelo' }[l.escrita_por]"></span>
                        <span class="badge badge-off" x-show="l.fila === 'descartado'">Descartado</span>
                        <span class="badge badge-accent" x-show="l.fila === 'guardado'">Guardado</span>
                        <template x-for="s in l.sinais" :key="s"><span class="tag" x-text="sinal(s)"></span></template>
                    </div>
                </div>
                <div class="hidden shrink-0 gap-1 text-muted sm:flex" aria-hidden="true">
                    <i x-icon="'phone'" :class="l.numero ? 'text-ok' : 'opacity-30'"></i>
                    <i x-icon="'mail'" :class="l.email ? 'text-ok' : 'opacity-30'"></i>
                    <i x-icon="'at-sign'" :class="l.instagram ? 'text-ok' : 'opacity-30'"></i>
                    <i x-icon="'globe'" :class="l.site ? 'text-ok' : 'opacity-30'"></i>
                </div>
            </li>
        </template>
    </ul>

    <nav class="mt-4 flex items-center justify-between gap-2" x-show="lista.paginas > 1" aria-label="Páginas">
        <button type="button" class="btn btn-ghost" :disabled="lista.pagina <= 1 || carregando" @click="buscar(lista.pagina - 1)">Anterior</button>
        <span class="text-sm text-muted tabular-nums" x-text="'Página ' + lista.pagina + ' de ' + lista.paginas"></span>
        <button type="button" class="btn btn-ghost" :disabled="lista.pagina >= lista.paginas || carregando" @click="buscar(lista.pagina + 1)">Próxima</button>
    </nav>

    <?php require __DIR__ . '/partials/ficha.php'; ?>
</div>
