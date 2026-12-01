<?php $json = json_encode($estado, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR); ?>
<script type="application/json" id="estado"><?= $json ?></script>

<div x-data="pipeline" x-cloak @keydown.window.escape="aberta && fechar()">
    <header class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="text-2xl font-semibold">Pipeline</h1>
            <p class="text-muted" x-text="resumo"></p>
        </div>
        <div class="flex overflow-x-auto border-b border-line" role="tablist">
            <template x-for="t in [['quadro', 'Quadro'], ['resultados', 'Resultados'], ['emails', 'E-mails']]" :key="t[0]">
                <button type="button" role="tab" class="tab" :class="aba2 === t[0] && 'tab-active'" :aria-selected="aba2 === t[0]" @click="aba2 = t[0]; t[0] === 'resultados' && $nextTick(() => grafico())" x-text="t[1]"></button>
            </template>
        </div>
    </header>

    <!-- Quadro: arraste os cartões entre as colunas (no celular, use a lista de etapas do cartão). -->
    <section x-show="aba2 === 'quadro'" class="-mx-4 mt-6 overflow-x-auto px-4 pb-4 md:mx-0 md:px-0">
        <div class="grid auto-cols-[16rem] grid-flow-col gap-3">
            <template x-for="col in colunas" :key="col[0]">
                <div class="flex min-h-40 flex-col rounded-xl border border-line bg-surface/60 p-2" :class="sobre === col[0] && '!border-accent-light'"
                     @dragover.prevent="sobre = col[0]" @dragleave="sobre === col[0] && (sobre = null)" @drop.prevent="soltar(col[0])">
                    <h2 class="flex items-center justify-between px-1 pb-2 text-sm font-semibold">
                        <span x-text="col[1]"></span><span class="badge badge-off tabular-nums" x-text="d.contagem[col[0]] || 0"></span>
                    </h2>
                    <p x-show="!d.quadro[col[0]].length" class="px-1 py-4 text-center text-xs text-muted">Arraste um lead para cá.</p>
                    <ul class="space-y-2">
                        <template x-for="c in d.quadro[col[0]]" :key="c.id">
                            <li class="card cursor-grab p-3 active:cursor-grabbing" draggable="true" @dragstart="arrastando = c.id" @dragend="arrastando = null; sobre = null">
                                <div class="flex items-start gap-2">
                                    <span class="badge size-6 shrink-0 justify-center !px-0 text-xs" :class="corFaixa(c.faixa)" x-text="c.faixa"></span>
                                    <button type="button" class="min-w-0 flex-1 text-left text-sm font-medium break-words hover:text-accent-light" @click="abrir(c.id)" x-text="c.nome"></button>
                                </div>
                                <p class="mt-1 text-xs text-muted" x-text="c.local"></p>
                                <p x-show="c.proxima" class="mt-1 flex items-center gap-1 text-xs" :class="c.proxima <= d.hoje ? 'text-warn' : 'text-muted'">
                                    <i x-icon="'clock'"></i><span x-text="(c.proxima <= d.hoje ? 'Para hoje · ' : 'Próxima ação: ') + dia(c.proxima)"></span>
                                </p>
                                <p x-show="c.notas" class="mt-1 line-clamp-2 text-xs text-muted" x-text="c.notas"></p>
                                <label class="mt-2 block md:hidden">
                                    <select class="input !min-h-9 !py-1 text-xs" :aria-label="'Mudar etapa de ' + c.nome" @change="mover(c.id, $event.target.value)">
                                        <template x-for="e in colunas" :key="e[0]"><option :value="e[0]" :selected="e[0] === col[0]" x-text="e[1]"></option></template>
                                    </select>
                                </label>
                            </li>
                        </template>
                    </ul>
                </div>
            </template>
        </div>
        <p class="mt-2 text-xs text-muted">Os leads "Novo" ficam em <a class="text-accent-light underline" href="<?= e(url('/leads')) ?>">Leads</a>. Cada coluna mostra até 100, os com próxima ação primeiro.</p>
    </section>

    <!-- Resultados -->
    <section x-show="aba2 === 'resultados'" class="mt-6 space-y-4">
        <div class="flex flex-wrap gap-3">
            <label class="label">Ver por
                <select class="input" x-model="d.recorte" @change="carregar()">
                    <option value="nicho">Nicho</option><option value="playbook">Playbook</option><option value="sinal">Sinal</option><option value="canal">Canal</option><option value="cidade">Cidade</option>
                </select>
            </label>
            <label class="label">Período
                <select class="input" x-model.number="d.dias" @change="carregar()">
                    <option value="7">7 dias</option><option value="30">30 dias</option><option value="90">90 dias</option><option value="365">12 meses</option>
                </select>
            </label>
        </div>
        <p x-show="!d.metricas.length" class="card p-8 text-center text-sm text-muted">Ainda não há contatos neste período.</p>
        <div x-show="d.metricas.length" class="card p-4"><div class="relative h-72"><canvas x-ref="grafico" aria-label="Taxa de resposta por recorte" role="img"></canvas></div></div>
        <div x-show="d.metricas.length" class="card overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="text-left text-xs text-muted"><tr><th class="p-3">Recorte</th><th class="p-3 text-right">Abordados</th><th class="p-3 text-right">Responderam</th><th class="p-3 text-right">Taxa</th><th class="p-3 text-right">Reuniões</th><th class="p-3 text-right">Ganhos</th></tr></thead>
                <tbody class="divide-y divide-line">
                    <template x-for="m in d.metricas" :key="m.recorte">
                        <tr><td class="p-3" x-text="d.recorte === 'sinal' ? sinal(m.recorte) : nomeCanal(m.recorte)"></td><td class="p-3 text-right tabular-nums" x-text="m.abordados"></td><td class="p-3 text-right tabular-nums" x-text="m.responderam"></td><td class="p-3 text-right tabular-nums" x-text="m.taxa_resposta.toLocaleString('pt-BR') + '%'"></td><td class="p-3 text-right tabular-nums" x-text="m.reunioes"></td><td class="p-3 text-right tabular-nums" x-text="m.ganhos"></td></tr>
                    </template>
                </tbody>
            </table>
        </div>
        <p class="text-xs text-muted">Resposta = lead marcado como "Respondeu" (ou etapa seguinte). Mude a etapa na ficha ou arrastando no quadro.</p>
    </section>

    <!-- E-mails -->
    <section x-show="aba2 === 'emails'" class="mt-6 space-y-6">
        <p class="rounded-lg border border-line p-3 text-sm" x-text="d.email_modo === 'gmail'
            ? 'Modo Gmail: o e-mail abre como rascunho no seu Gmail, pela ficha do lead. Para o sistema enviar sozinho depois da sua aprovação, mude para SMTP em Configurações → E-mail.'
            : 'Modo SMTP: você aprova e o sistema envia na janela de horário dos dias úteis, com 2 a 5 minutos entre envios e limite diário.'"></p>

        <div x-show="d.email_modo === 'smtp'">
            <div class="mb-2 flex flex-wrap items-center justify-between gap-2">
                <h2 class="section-title !mb-0">Esperando aprovação <span class="text-txt normal-case" x-text="'(' + d.emails_aguardando.length + ')'"></span></h2>
                <div class="flex gap-2">
                    <button type="button" class="btn btn-ghost" :disabled="!d.emails_aguardando.length" @click="aprovarSel = d.emails_aguardando.filter((e) => e.faixa === 'A').map((e) => e.id)">Marcar faixa A</button>
                    <button type="button" class="btn btn-primary" :disabled="!aprovarSel.length || ocupado" @click="aprovar()" x-text="'Aprovar ' + aprovarSel.length"></button>
                </div>
            </div>
            <p x-show="!d.emails_aguardando.length" class="card p-6 text-center text-sm text-muted">Nada esperando. Os leads da fila com e-mail e texto aparecem aqui.</p>
            <ul class="space-y-2">
                <template x-for="e in d.emails_aguardando" :key="e.id">
                    <li class="card flex items-start gap-3 p-3">
                        <input type="checkbox" class="check mt-1" :checked="aprovarSel.includes(e.id)" @change="aprovarSel = aprovarSel.includes(e.id) ? aprovarSel.filter((x) => x !== e.id) : [...aprovarSel, e.id]" :aria-label="'Aprovar ' + e.nome">
                        <div class="min-w-0 flex-1">
                            <button type="button" class="text-left font-medium break-words hover:text-accent-light" @click="abrir(e.id); aba = 'E-mail'" x-text="e.nome"></button>
                            <p class="truncate text-[13px] text-muted" x-text="e.email + ' · ' + e.assunto"></p>
                        </div>
                        <span class="badge" :class="corFaixa(e.faixa)" x-text="e.faixa"></span>
                    </li>
                </template>
            </ul>
        </div>

        <div>
            <h2 class="section-title">Fila e envios dos últimos 14 dias</h2>
            <p x-show="!d.emails.length" class="card p-6 text-center text-sm text-muted">Nenhum e-mail ainda.</p>
            <ul class="divide-y divide-line rounded-xl border border-line" x-show="d.emails.length">
                <template x-for="(e, i) in d.emails" :key="i">
                    <li class="flex flex-wrap items-center justify-between gap-2 p-3 text-sm">
                        <div class="min-w-0">
                            <button type="button" class="text-left font-medium hover:text-accent-light" @click="abrir(e.id)" x-text="e.nome"></button>
                            <p class="truncate text-[13px] text-muted" x-text="(e.dia ? 'Follow-up dia ' + e.dia + ' · ' : '') + e.assunto"></p>
                            <p x-show="e.erro" class="text-xs text-danger break-words" x-text="e.erro"></p>
                        </div>
                        <span class="badge" :class="{ fila: 'badge-warn', enviado: 'badge-ok', respondeu: 'badge-ok' }[e.status] || 'badge-off'"
                              x-text="({ fila: 'Na fila', enviado: 'Enviado ' + (e.enviado_em ? dataHora(e.enviado_em) : ''), erro: 'Erro', bounce: 'Voltou', cancelado: 'Cancelado', respondeu: 'Respondeu' })[e.status] || e.status"></span>
                    </li>
                </template>
            </ul>
        </div>
    </section>

    <?php require __DIR__ . '/partials/ficha.php'; ?>
</div>
