<?php $json = json_encode($estado, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR); ?>
<script type="application/json" id="estado"><?= $json ?></script>

<div x-data="configuracoes" x-cloak @keydown.window.escape="playbook = null">
    <header class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <h1 class="text-2xl font-semibold">Configurações</h1>
            <p class="text-muted">O que você salvar vale já no próximo job.</p>
        </div>
        <div class="flex gap-2">
            <a class="btn btn-quiet" href="<?= e(url('/primeiro-acesso')) ?>">Assistente</a>
            <form method="post" action="<?= e(url('/logout')) ?>" class="md:hidden">
                <?= csrf_field() ?>
                <button type="submit" class="btn btn-ghost"><i x-icon="'log-out'"></i> Sair</button>
            </form>
        </div>
    </header>

    <div class="mt-5 flex overflow-x-auto border-b border-line" role="tablist">
        <template x-for="a in [['geral', 'Geral'], ['playbooks', 'Playbooks'], ['score', 'Score'], ['supressao', 'Supressão'], ['sistema', 'Sistema']]" :key="a[0]">
            <button type="button" role="tab" class="tab" :class="aba === a[0] && 'tab-active'" :aria-selected="aba === a[0]" x-text="a[1]" @click="ir(a[0])"></button>
        </template>
    </div>

    <!-- Geral: seis cartões -->
    <div x-show="aba === 'geral'" class="mt-5 space-y-3">
        <template x-for="c in cartoes" :key="c.id">
            <section class="card" :id="'cartao-' + c.id">
                <h2>
                    <button type="button" class="flex w-full items-center gap-3 rounded-xl p-4 text-left" :aria-expanded="aberto === c.id" @click="abrir(c.id)">
                        <span class="flex size-10 shrink-0 items-center justify-center rounded-lg bg-accent/15 text-accent-light"><i x-icon="c.icone" class="text-lg"></i></span>
                        <span class="min-w-0 flex-1">
                            <span class="block font-semibold" x-text="c.nome"></span>
                            <span class="block truncate text-[13px] text-muted" x-text="c.resumo"></span>
                        </span>
                        <span class="badge" :class="status[c.status][1]">
                            <i x-icon="status[c.status][2]"></i>
                            <span class="sr-only sm:not-sr-only" x-text="status[c.status][0]"></span>
                        </span>
                        <i x-icon="aberto === c.id ? 'chevron-down' : 'chevron-right'" class="text-muted"></i>
                    </button>
                </h2>

                <form x-show="aberto === c.id" x-transition.opacity class="border-t border-line p-4" @submit.prevent="salvar(c)" novalidate>
                    <?php require __DIR__ . '/partials/campos.php'; ?>

                    <!-- Conector MCP -->
                    <template x-if="c.id === 'mcp'">
                        <div class="space-y-5">
                            <div class="label">URL do conector
                                <div class="flex gap-2">
                                    <output class="input flex items-center overflow-x-auto font-mono text-xs whitespace-nowrap" x-text="mcp.url"></output>
                                    <button type="button" class="btn btn-ghost btn-icon" aria-label="Copiar URL" @click="copiar(mcp.url)"><i x-icon="'copy'"></i></button>
                                </div>
                            </div>
                            <div class="rounded-lg border border-line p-3 text-sm">
                                <p class="font-medium">Como conectar no Claude</p>
                                <ol class="mt-1 list-decimal space-y-1 pl-5 text-muted">
                                    <li>No claude.ai: <b class="text-txt">Personalizar → Conectores → Adicionar conector personalizado</b>.</li>
                                    <li>Nome <b class="text-txt">Meu Web Scraping</b> e a URL acima.</li>
                                    <li>Entre com o login do sistema e clique <b class="text-txt">Permitir</b>.</li>
                                </ol>
                                <p class="mt-2 text-muted">Se a sua conta mostrar "Cabeçalhos da requisição", você pode usar o token abaixo: nome <code>Authorization</code>, valor <code>Bearer seu-token</code>.</p>
                                <p class="mt-2" x-show="mcp.conexoes > 0"><span class="badge badge-ok" x-text="mcp.conexoes + ' conexão(ões) por login ativa(s)'"></span></p>
                            </div>
                            <div class="label">Token fixo (opcional)
                                <div class="flex flex-wrap gap-2">
                                    <output class="input flex min-w-0 flex-1 basis-40 items-center overflow-x-auto font-mono text-xs whitespace-nowrap" x-text="tokenNovo || (mcp.token ? '••••••••' + mcp.token.ultimos4 : 'nenhum token ativo')"></output>
                                    <button type="button" class="btn btn-ghost" x-show="tokenNovo" @click="copiar(tokenNovo)"><i x-icon="'copy'"></i> Copiar</button>
                                    <button type="button" class="btn btn-ghost" @click="gerarToken()" x-text="mcp.token ? 'Gerar novo' : 'Gerar token'"></button>
                                    <button type="button" class="btn btn-danger" x-show="mcp.token || mcp.conexoes > 0" @click="revogar()">Revogar acessos</button>
                                </div>
                                <p x-show="tokenNovo" class="text-xs text-warn">Copie agora: o token completo aparece só uma vez.</p>
                            </div>
                            <fieldset>
                                <legend class="section-title">Permissões por grupo</legend>
                                <div class="divide-y divide-line rounded-lg border border-line">
                                    <template x-for="g in c.campos" :key="g.nome">
                                        <label class="flex min-h-12 items-center justify-between gap-3 px-3 py-2 text-sm">
                                            <span><span x-text="g.rotulo"></span><span class="block text-xs text-muted" x-text="g.ajuda"></span></span>
                                            <input type="checkbox" class="switch" :checked="g.valor === '1'" @change="g.valor = $event.target.checked ? '1' : '0'">
                                        </label>
                                    </template>
                                </div>
                            </fieldset>
                            <div class="label">
                                <h3 class="section-title !mb-0">Tarefa agendada das mensagens</h3>
                                <p>No claude.ai, crie uma tarefa agendada com o modelo <b class="text-txt">Claude Haiku</b>, só com este conector, em dias úteis às <b class="text-txt">07:37</b>. Cole este texto:</p>
                                <textarea class="input min-h-48 font-mono !text-xs" readonly aria-label="Texto da tarefa agendada" x-text="mcp.tarefa"></textarea>
                                <div class="flex justify-end"><button type="button" class="btn btn-ghost" @click="copiar(mcp.tarefa)"><i x-icon="'copy'"></i> Copiar texto</button></div>
                            </div>
                            <div>
                                <h3 class="section-title">Últimas chamadas</h3>
                                <p class="text-[13px] text-muted" x-show="!mcp.chamadas.length">Nenhuma chamada de escrita ainda.</p>
                                <ul class="space-y-1.5 text-[13px]">
                                    <template x-for="(h, i) in mcp.chamadas" :key="i">
                                        <li class="flex justify-between gap-3"><span class="font-mono" x-text="h.ferramenta"></span><span class="text-muted" x-text="h.created_at.slice(0, 16)"></span></li>
                                    </template>
                                </ul>
                            </div>
                        </div>
                    </template>

                    <?php require __DIR__ . '/partials/resultado.php'; ?>

                    <div class="mt-4 flex flex-wrap justify-end gap-2">
                        <button type="button" class="btn btn-ghost" :disabled="ocupado !== null" @click="testar(c)">
                            <i x-icon="ocupado === c.id + ':testar' ? 'loader-circle' : 'flask-conical'" :class="ocupado === c.id + ':testar' && 'animate-spin'"></i>
                            <span x-text="ocupado === c.id + ':testar' ? 'Testando…' : c.botao"></span>
                        </button>
                        <button type="submit" class="btn btn-primary" :disabled="ocupado !== null">Salvar</button>
                    </div>
                </form>
            </section>
        </template>
    </div>

    <!-- Playbooks -->
    <div x-show="aba === 'playbooks'" class="mt-5">
        <div class="mb-3 flex justify-end"><button type="button" class="btn btn-primary" @click="novoPlaybook()"><i x-icon="'plus'"></i> Novo playbook</button></div>
        <div x-show="!playbooks.length" class="card px-6 py-12 text-center">
            <p class="font-medium">Nenhum playbook ainda.</p>
            <p class="mt-1 text-sm text-muted">Os onze playbooks do plano entram junto com as campanhas. Se quiser, crie o primeiro agora.</p>
        </div>
        <ul class="card divide-y divide-line" x-show="playbooks.length">
            <template x-for="p in playbooks" :key="p.id">
                <li class="flex flex-wrap items-center gap-3 p-4">
                    <div class="min-w-0 flex-1" :class="!p.ativo && 'opacity-60'">
                        <p class="font-medium" x-text="p.nome"></p>
                        <p class="text-[13px] text-muted" x-text="p.oferta_principal + (p.cnae_prefixos ? ' · CNAE ' + p.cnae_prefixos : '')"></p>
                    </div>
                    <span class="badge badge-accent tabular-nums" x-text="'prioridade ' + p.prioridade"></span>
                    <input type="checkbox" class="switch" :checked="p.ativo" :aria-label="'Ativar ' + p.nome" @change="ativarPlaybook(p, $event.target.checked)">
                    <button type="button" class="btn btn-ghost btn-icon" :aria-label="'Editar ' + p.nome" @click="editarPlaybook(p)"><i x-icon="'pencil'"></i></button>
                </li>
            </template>
        </ul>
    </div>

    <!-- Supressão -->
    <div x-show="aba === 'supressao'" class="mt-5 space-y-3">
        <p class="text-sm text-muted">Quem pediu para não ser contatado. Vale para todos os canais e nunca é apagada.</p>
        <form class="card flex flex-col gap-2 p-4 sm:flex-row" @submit.prevent="suprimir()">
            <input class="input sm:flex-1" x-model="novoValor" placeholder="E-mail, telefone, domínio ou @instagram" aria-label="E-mail, telefone, domínio ou @ do Instagram" required>
            <input class="input sm:flex-1" x-model="novoMotivo" placeholder="Motivo (opcional)" aria-label="Motivo" maxlength="255">
            <button type="submit" class="btn btn-primary"><i x-icon="'plus'"></i> Adicionar</button>
        </form>
        <div class="flex flex-col gap-2 sm:flex-row sm:justify-between">
            <input type="search" class="input sm:max-w-xs" x-model="busca" @input.debounce.300ms="buscar()" placeholder="Buscar" aria-label="Buscar na lista">
            <label class="btn btn-ghost cursor-pointer focus-within:outline-2 focus-within:outline-accent-light">
                <i x-icon="'upload'"></i> Importar opt-outs (CSV)
                <input type="file" accept=".csv,.txt,text/csv,text/plain" class="sr-only" @change="importar($event)">
            </label>
        </div>
        <p class="text-xs text-muted" x-text="supressao.total + ' na lista' + (supressao.total > 200 ? '; mostrando os 200 mais recentes' : '')"></p>
        <ul class="card divide-y divide-line">
            <template x-for="s in supressao.itens" :key="s.tipo + s.valor">
                <li class="flex flex-wrap items-center justify-between gap-x-3 gap-y-1 p-3 text-sm">
                    <span class="flex min-w-0 items-center gap-2"><span class="tag" x-text="({ email: 'e-mail', telefone: 'telefone', dominio: 'domínio', instagram: 'Instagram' })[s.tipo]"></span><span class="truncate" x-text="s.valor"></span></span>
                    <span class="text-[13px] text-muted" x-text="(s.motivo || '') + ' · ' + data(s.created_at)"></span>
                </li>
            </template>
            <li x-show="!supressao.itens.length" class="p-6 text-center text-sm text-muted" x-text="busca ? 'Nada encontrado.' : 'Ninguém na lista ainda.'"></li>
        </ul>
    </div>

    <!-- Editor de playbook -->
    <div x-show="playbook" x-transition.opacity class="overlay" @click="playbook = null"></div>
    <aside x-show="playbook" class="drawer" role="dialog" aria-modal="true" aria-label="Playbook"
           x-transition:enter="transition duration-200" x-transition:enter-start="translate-x-full" x-transition:enter-end="translate-x-0"
           x-transition:leave="transition duration-150" x-transition:leave-start="translate-x-0" x-transition:leave-end="translate-x-full">
        <template x-if="playbook">
            <form class="flex h-full flex-col" @submit.prevent="salvarPlaybook()" novalidate>
                <header class="flex items-center justify-between border-b border-line p-4">
                    <h2 class="text-lg font-semibold" x-text="playbook.id ? 'Editar playbook' : 'Novo playbook'"></h2>
                    <button type="button" class="btn btn-quiet btn-icon" aria-label="Fechar" @click="playbook = null"><i x-icon="'x'" class="text-xl"></i></button>
                </header>
                <div class="flex-1 space-y-3 overflow-y-auto p-4">
                    <label class="label">Nome<input class="input" x-model="playbook.nome" maxlength="120"><span class="text-xs text-danger" x-text="erros.nome"></span></label>
                    <label class="label">Prefixos de CNAE (vírgula)<input class="input" x-model="playbook.cnae_prefixos" placeholder="8630, 8650"></label>
                    <label class="label">Palavras-chave (vírgula)<input class="input" x-model="playbook.palavras_chave" placeholder="dentista, odontologia"></label>
                    <label class="label"><span>Prioridade (Encaixe no score, 0 a 20): <b class="text-txt" x-text="playbook.prioridade"></b></span><input type="range" min="0" max="20" class="min-h-11 w-full accent-accent" x-model.number="playbook.prioridade"></label>
                    <label class="label">Oferta principal<input class="input" x-model="playbook.oferta_principal" maxlength="60"><span class="text-xs text-danger" x-text="erros.oferta_principal"></span></label>
                    <label class="label">Upsells (separe com ;)<input class="input" x-model="playbook.upsells_json"></label>
                    <label class="label">Dores (separe com ;)<textarea class="input min-h-20" x-model="playbook.dores_json"></textarea></label>
                    <label class="label">Objeções comuns (separe com ;)<textarea class="input min-h-20" x-model="playbook.objecoes_json"></textarea></label>
                    <label class="label">Tom para a IA<textarea class="input min-h-20" x-model="playbook.tom"></textarea></label>
                    <label class="flex min-h-11 items-center justify-between gap-3 text-sm">Ativo<input type="checkbox" class="switch" x-model="playbook.ativo"></label>
                </div>
                <footer class="border-t border-line p-3"><button type="submit" class="btn btn-primary w-full" :disabled="ocupado !== null">Salvar playbook</button></footer>
            </form>
        </template>
    </aside>

    <!-- Score: pesos dos sinais e limiares -->
    <form x-show="aba === 'score'" class="mt-5 space-y-5" @submit.prevent="salvarScore()">
        <p class="text-sm text-muted">Ao salvar, todos os leads são reavaliados em segundo plano (alguns minutos). A fila do dia já montada não muda.</p>
        <section class="card p-4">
            <h2 class="section-title">Pontos de cada sinal (Necessidade, até 40 no total)</h2>
            <div class="grid gap-3 sm:grid-cols-2">
                <template x-for="(v, codigo) in score.pesos" :key="codigo">
                    <label class="label"><span class="first-letter:uppercase" x-text="nomeSinal(codigo) + ' (padrão ' + score.padrao.pesos[codigo] + ')'"></span>
                        <input type="number" min="0" max="40" class="input" x-model.number="score.pesos[codigo]">
                        <span class="text-xs text-danger" x-text="erros['peso_' + codigo]"></span></label>
                </template>
            </div>
        </section>
        <section class="card p-4">
            <h2 class="section-title">Limiares</h2>
            <div class="grid gap-3 sm:grid-cols-2">
                <template x-for="(v, chave) in score.limiares" :key="chave">
                    <label class="label"><span x-text="score.rotulos[chave] + ' (padrão ' + score.padrao.limiares[chave] + ')'"></span>
                        <input type="number" :step="chave === 'nota_minima' ? '0.1' : '1'" class="input" x-model.number="score.limiares[chave]">
                        <span class="text-xs text-danger" x-text="erros['limiar_' + chave]"></span></label>
                </template>
            </div>
        </section>
        <div class="flex flex-wrap justify-end gap-2">
            <button type="button" class="btn btn-quiet" @click="score.pesos = { ...score.padrao.pesos }; score.limiares = { ...score.padrao.limiares }">Voltar ao padrão</button>
            <button type="submit" class="btn btn-primary" :disabled="ocupado !== null">Salvar e recalcular</button>
        </div>
    </form>

    <!-- Sistema: saúde, cron e erros -->
    <div x-show="aba === 'sistema'" class="mt-5 space-y-5">
        <section class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
            <div class="card p-4"><p class="text-[13px] text-muted">Tarefas na fila</p><p class="text-2xl font-semibold tabular-nums" x-text="sistema.jobs_pendentes"></p></div>
            <div class="card p-4"><p class="text-[13px] text-muted">Com erro (7 dias)</p><p class="text-2xl font-semibold tabular-nums" :class="sistema.jobs_com_erro && 'text-danger'" x-text="sistema.jobs_com_erro"></p></div>
            <div class="card p-4"><p class="text-[13px] text-muted">Cron do worker</p><p class="text-sm" :class="cronAtrasado(sistema.cron_worker, 10) && 'text-danger'" x-text="quando(sistema.cron_worker)"></p></div>
            <div class="card p-4"><p class="text-[13px] text-muted">Cron da rotina</p><p class="text-sm" :class="cronAtrasado(sistema.cron_schedule, 15) && 'text-danger'" x-text="quando(sistema.cron_schedule)"></p></div>
        </section>
        <p x-show="!sistema.cron_worker || !sistema.cron_schedule" class="rounded-lg border border-warn/30 bg-warn/10 p-3 text-sm">Algum cron nunca rodou. Sem ele, a rotina da manhã e o envio de e-mails pelo SMTP não acontecem (o botão Rodar agora funciona mesmo assim). Os comandos estão em docs/INSTALACAO.md.</p>

        <section>
            <div class="mb-2 flex flex-wrap items-center justify-between gap-2">
                <h2 class="section-title !mb-0">Tarefas que falharam</h2>
                <div class="flex gap-2">
                    <button type="button" class="btn btn-quiet" @click="atualizarSistema()"><i x-icon="'refresh-cw'"></i> Atualizar</button>
                    <button type="button" class="btn btn-quiet !text-danger" x-show="sistema.erros.length" @click="limparErros()">Apagar todas</button>
                </div>
            </div>
            <p x-show="!sistema.erros.length" class="card p-6 text-center text-sm text-muted">Nenhuma tarefa com erro.</p>
            <ul class="space-y-2">
                <template x-for="j in sistema.erros" :key="j.id">
                    <li class="card flex flex-wrap items-start justify-between gap-3 p-3">
                        <div class="min-w-0 flex-1">
                            <p class="font-medium" x-text="j.tipo"></p>
                            <p class="text-[13px] break-words text-muted" x-text="j.erro"></p>
                            <p class="text-xs text-muted" x-text="j.tentativas + ' tentativa(s) · ' + quando(j.quando)"></p>
                        </div>
                        <button type="button" class="btn btn-ghost" @click="repetir(j.id)"><i x-icon="'repeat'"></i> Repetir</button>
                    </li>
                </template>
            </ul>
        </section>

        <section>
            <h2 class="section-title">Últimas buscas</h2>
            <ul class="divide-y divide-line rounded-xl border border-line text-sm">
                <template x-for="(b, i) in sistema.ultimas_buscas" :key="i">
                    <li class="flex flex-wrap justify-between gap-2 p-3">
                        <span class="min-w-0 break-words" x-text="({ maps: 'Maps', instagram: 'Instagram', instagram_perfil: 'Perfis' })[b.tipo] + ': ' + b.termo + (b.bairro ? ' · ' + b.bairro : '')"></span>
                        <span class="text-muted tabular-nums" x-text="b.status + ' · ' + b.itens + ' itens · US$ ' + Number(b.custo_usd).toFixed(3)"></span>
                    </li>
                </template>
                <li x-show="!sistema.ultimas_buscas.length" class="p-4 text-center text-muted">Nenhuma busca ainda.</li>
            </ul>
        </section>
    </div>
</div>
