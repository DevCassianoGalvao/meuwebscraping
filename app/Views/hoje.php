<?php $json = json_encode($estado, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR); ?>
<script type="application/json" id="estado"><?= $json ?></script>

<div x-data="hoje" x-cloak @keydown.window="atalho($event)">
    <?php if (!empty($aviso)): ?>
        <p class="mb-4 rounded-lg border border-warn/30 bg-warn/10 p-3 text-sm" role="alert">
            <?= e($aviso) ?> <a class="text-accent-light underline" href="<?= e(url('/configuracoes')) ?>#cartao-instagram">Atualizar</a>
        </p>
    <?php endif; ?>

    <header class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
        <div>
            <h1 class="text-2xl font-semibold" x-text="saudacao"></h1>
            <p class="text-muted" x-text="subtitulo"></p>
        </div>
        <div class="sm:w-64">
            <div class="flex justify-between text-sm">
                <span class="text-muted">Meta do dia</span>
                <span class="tabular-nums"><b x-text="d.indicadores.abordados"></b> de <span x-text="d.meta"></span></span>
            </div>
            <div class="progress mt-2" role="progressbar" :aria-valuenow="d.indicadores.abordados" aria-valuemin="0" :aria-valuemax="d.meta" aria-label="Meta do dia">
                <span :style="{ width: Math.min(100, d.indicadores.abordados / d.meta * 100) + '%' }"></span>
            </div>
        </div>
    </header>

    <section class="mt-6 grid grid-cols-2 gap-3 lg:grid-cols-4" aria-label="Indicadores">
        <template x-for="k in cartoesResumo" :key="k.rotulo">
            <div class="card p-4">
                <div class="flex items-center gap-2 text-[13px] text-muted"><i x-icon="k.icone"></i><span x-text="k.rotulo"></span></div>
                <div class="mt-1 text-2xl font-semibold tabular-nums" x-text="k.valor"></div>
                <div class="text-xs text-muted" x-text="k.extra"></div>
            </div>
        </template>
    </section>

    <section x-show="d.followups.length" class="mt-8">
        <h2 class="section-title">Follow-ups e retornos de hoje <span class="text-txt tabular-nums normal-case" x-text="'(' + d.followups.length + ')'"></span></h2>
        <ul class="space-y-2">
            <template x-for="f in d.followups" :key="f.id + '-' + f.dia">
                <li class="card p-4">
                    <div class="flex flex-wrap items-start justify-between gap-2">
                        <button type="button" class="text-left font-semibold break-words hover:text-accent-light" @click="abrir(f.id)" x-text="f.nome"></button>
                        <span class="badge" :class="f.tipo === 'followup' ? 'badge-accent' : 'badge-warn'"
                              x-text="f.tipo === 'followup' ? 'Dia ' + f.dia + ' · ' + ({ whatsapp: 'WhatsApp', email: 'E-mail', instagram_dm: 'DM' }[f.canal] || f.canal) : 'Retorno · ' + etapa(f.etapa)"></span>
                    </div>
                    <p x-show="f.notas" class="mt-1 line-clamp-2 text-[13px] text-muted whitespace-pre-line" x-text="f.notas"></p>
                    <details x-show="f.texto" class="mt-2">
                        <summary class="flex min-h-11 items-center gap-1 text-[13px] text-muted sm:min-h-9"><i x-icon="'chevron-right'"></i> Ver texto sugerido</summary>
                        <p class="rounded-lg border border-line p-3 text-sm whitespace-pre-line" x-text="f.texto"></p>
                    </details>
                    <div class="mt-3 flex flex-wrap gap-2">
                        <template x-if="f.canal === 'whatsapp' && f.numero">
                            <a class="btn btn-whats" :target="alvoWa()" :rel="relWa()" :href="wa(f.numero, f.texto)" @click="f.aberto = true"><i x-icon="'message-circle'"></i> WhatsApp</a>
                        </template>
                        <template x-if="f.canal === 'instagram_dm' && f.instagram">
                            <a class="btn btn-ghost" target="_blank" rel="noopener noreferrer" :href="perfil(f.instagram)" @click="navigator.clipboard?.writeText(f.texto); f.aberto = true"><i x-icon="'copy'"></i> Copiar e abrir DM</a>
                        </template>
                        <template x-if="f.canal === 'email' && d.email_modo === 'gmail'">
                            <button type="button" class="btn btn-ghost" @click="followupGmail(f)"><i x-icon="'mail'"></i> Abrir no Gmail</button>
                        </template>
                        <template x-if="f.canal === 'email' && d.email_modo === 'smtp' && !f.na_fila_email">
                            <button type="button" class="btn btn-primary" @click="followupAprovar(f)"><i x-icon="'send'"></i> Aprovar envio</button>
                        </template>
                        <span x-show="f.na_fila_email" class="badge badge-ok self-center">Na fila de envio</span>
                        <button type="button" class="btn btn-primary" x-show="f.tipo === 'followup' && (f.aberto || !(f.canal === 'email' && d.email_modo === 'smtp')) && !f.na_fila_email" @click="followupEnviado(f)"><i x-icon="'check'"></i> Enviei</button>
                        <button type="button" class="btn btn-quiet" x-show="f.tipo === 'followup'" @click="followupPular(f)">Pular</button>
                        <button type="button" class="btn btn-quiet !text-danger" @click="encerrar(f)">Encerrar</button>
                        <button type="button" class="btn btn-quiet" x-show="f.tipo === 'retorno'" @click="abrir(f.id)">Abrir ficha</button>
                    </div>
                </li>
            </template>
        </ul>
    </section>

    <div class="mt-8 mb-3 flex flex-wrap items-center justify-between gap-2">
        <h2 class="section-title !mb-0">Fila do dia</h2>
        <span class="hidden items-center gap-1.5 text-xs text-muted lg:flex"><i x-icon="'keyboard'"></i> J K navegar · Enter ficha · W WhatsApp · D DM</span>
    </div>
    <div x-show="d.leads.length" class="card mb-3 flex flex-wrap items-center gap-2 p-3">
        <label class="label !flex-row items-center gap-2" x-show="d.campanhas_fila.length > 1"><span class="sr-only">Campanha</span>
            <select class="input !min-h-9 !w-auto !py-1" x-model="filtroCampanha" @change="marcados = []; limite = 30" aria-label="Filtrar por campanha">
                <option value="">Todas as campanhas</option>
                <template x-for="c in d.campanhas_fila" :key="c.id"><option :value="String(c.id)" x-text="c.nome"></option></template>
            </select>
        </label>
        <label class="flex min-h-9 items-center gap-2 text-sm"><input type="checkbox" class="check" :checked="selecao.length > 0 && selecao.length === filtrados.length" @change="marcarTodos($event.target.checked)"> Marcar todos</label>
        <span class="text-sm text-muted tabular-nums" x-show="selecao.length" x-text="selecao.length + ' marcado(s)'"></span>
        <div class="ml-auto flex flex-wrap gap-2">
            <button type="button" class="btn btn-ghost !min-h-9" :disabled="!selecao.length" @click="emLote('guardar')"><i x-icon="'inbox'"></i> Guardar para depois</button>
            <button type="button" class="btn btn-quiet !min-h-9" :disabled="!selecao.length" @click="emLote('enviadas')"><i x-icon="'check'"></i> Já enviei</button>
        </div>
    </div>
    <label x-show="d.leads.length" data-opcao="whatsapp-web" class="mb-2 flex min-h-9 items-center gap-2 text-[13px] text-muted">
        <input type="checkbox" class="check" :checked="waWeb" @change="trocarWaWeb()"> Abrir no WhatsApp Web, sempre na mesma aba (sem a tela "Abrir app")
    </label>
    <div x-show="d.leads.length" class="mb-3 flex flex-wrap gap-1.5" role="group" aria-label="Filtrar por quem escreveu">
        <template x-for="o in opcoesEscrita" :key="o[0]">
            <button type="button" class="btn !min-h-9 !px-3 text-[13px]" :class="filtroEscrita === o[0] ? 'btn-primary' : 'btn-ghost'" :aria-pressed="filtroEscrita === o[0]"
                    @click="filtroEscrita = o[0]; limite = 30" x-text="o[1] + ' (' + contarEscrita(o[0]) + ')'"></button>
        </template>
    </div>

    <div x-show="d.coletando" class="mb-3 space-y-3">
        <p class="flex items-center gap-2 text-sm text-muted"><i x-icon="'loader-circle'" class="animate-spin text-accent-light"></i> Coleta e diagnóstico em andamento. A fila é montada quando terminar.</p>
        <template x-for="n in (d.leads.length ? 0 : 3)" :key="n">
            <div class="card p-4">
                <div class="flex gap-3"><div class="skeleton size-8"></div><div class="flex-1 space-y-2"><div class="skeleton h-4 w-2/3"></div><div class="skeleton h-3 w-1/2"></div></div></div>
                <div class="mt-4 flex gap-2"><div class="skeleton h-5 w-20"></div><div class="skeleton h-5 w-28"></div></div>
                <div class="skeleton mt-4 h-10 w-full sm:w-64"></div>
            </div>
        </template>
    </div>

    <div x-show="!d.leads.length && !d.coletando" class="card px-6 py-14 text-center">
        <i x-icon="d.tem_campanha_ativa ? 'circle-check' : 'megaphone'" class="text-4xl text-accent-light"></i>
        <p class="mt-3 font-medium" x-text="!d.tem_campanha_ativa ? 'Nenhuma campanha ativa.' : (d.indicadores.na_fila ? 'Fila do dia zerada.' : 'Nada na fila ainda.')"></p>
        <p class="mt-1 text-sm text-muted" x-text="!d.tem_campanha_ativa ? 'Ative uma campanha e a fila aparece no próximo dia útil.' : (d.indicadores.na_fila ? 'Os próximos leads chegam no próximo dia útil.' : 'A fila é montada na rotina da manhã. Você também pode rodar uma campanha agora.')"></p>
        <a href="<?= e(url('/campanhas')) ?>" class="btn btn-primary mt-5" x-text="d.tem_campanha_ativa ? 'Ver campanhas' : 'Ir para campanhas'"></a>
    </div>

    <ul x-show="d.leads.length" class="space-y-3">
        <template x-for="(l, i) in visiveis" :key="l.id">
            <li class="card relative p-4 transition-all duration-300" :id="'card-' + l.id" :data-lead="l.id" :data-escrita="l.escrita_por || 'sem'" :data-revisar="l.confianca !== null && l.confianca < 0.6 ? '1' : '0'"
                :class="[foco === i && '!border-accent-light/60', saindo === l.id && 'translate-x-24 opacity-0']" @click="foco = i">
                <div class="flex items-start gap-3">
                    <input type="checkbox" class="check mt-2" :checked="marcados.includes(l.id)" @change="marcar(l.id)" :aria-label="'Marcar ' + l.nome">
                    <span class="badge mt-0.5 size-8 justify-center !px-0 text-sm" :class="corFaixa(l.faixa)" :title="'Faixa ' + l.faixa" x-text="l.faixa"></span>
                    <div class="min-w-0 flex-1">
                        <button type="button" class="block max-w-full text-left font-semibold break-words hover:text-accent-light" @click="abrir(l.id)" x-text="l.nome"></button>
                        <p class="flex flex-wrap items-center gap-x-1.5 text-[13px] text-muted">
                            <span x-text="l.bairro"></span>
                            <template x-if="l.nota !== null"><span class="flex items-center gap-1"><span aria-hidden="true">·</span><i x-icon="'star'" class="text-warn"></i><span class="tabular-nums" x-text="nota(l.nota) + ' (' + (l.avaliacoes ?? 0) + ')'"></span></span></template>
                            <span aria-hidden="true">·</span><span class="tabular-nums" x-text="l.total + ' pts'"></span>
                        </p>
                    </div>
                    <div class="relative">
                        <button type="button" class="btn btn-quiet btn-icon" :aria-expanded="menu === l.id" :aria-label="'Mais ações: ' + l.nome" @click.stop="menu = menu === l.id ? null : l.id"><i x-icon="'ellipsis'" class="text-lg"></i></button>
                        <div x-show="menu === l.id" @click.outside="menu = null" x-transition class="absolute right-0 z-20 mt-1 w-48 rounded-lg border border-line-strong bg-raised p-1 shadow-2xl">
                            <button type="button" class="btn btn-quiet w-full !justify-start" @click="menu = null; abrir(l.id)"><i x-icon="'eye'"></i> Abrir ficha</button>
                            <button type="button" class="btn btn-quiet w-full !justify-start" x-show="l.instagram" @click="menu = null; gerarDm(l.id)"><i x-icon="'sparkles'"></i> Gerar DM</button>
                            <button type="button" class="btn btn-quiet w-full !justify-start !text-danger" @click="menu = null; descartar(l)"><i x-icon="'trash-2'"></i> Descartar</button>
                        </div>
                    </div>
                </div>

                <div class="mt-3 flex flex-wrap gap-1.5">
                    <span class="badge badge-warn" x-show="l.pendente"><i x-icon="'clock'"></i> Pendente</span>
                    <span class="badge" :class="{ mcp: 'badge-ok', api: 'badge-accent', template: 'badge-warn' }[l.escrita_por] || 'badge-off'" x-text="nomeEscrita(l.escrita_por)"></span>
                    <span class="badge badge-danger" x-show="l.confianca !== null && l.confianca < 0.6"><i x-icon="'triangle-alert'"></i> Revisar com atenção</span>
                    <template x-for="s in l.sinais" :key="s"><span class="tag" x-text="sinal(s)"></span></template>
                </div>

                <p x-show="l.recusa" class="mt-2 rounded-lg border border-danger/30 bg-danger/10 p-2 text-xs break-words"><b>O Claude tentou, o sistema recusou:</b> <span x-text="l.recusa"></span></p>
                <p class="mt-2 text-sm" x-show="l.oferta"><span class="text-muted">Oferta:</span> <span x-text="l.oferta"></span></p>

                <p x-show="l.escrevendo" class="mt-2 flex items-center gap-2 text-[13px] text-muted"><i x-icon="'loader-circle'" class="animate-spin"></i> Escrevendo a mensagem…</p>
                <button type="button" x-show="!l.escrevendo" class="mt-1 flex min-h-11 w-full items-center gap-2 text-left text-[13px] text-muted hover:text-txt sm:min-h-9" :aria-expanded="previa === l.id" @click="previa = previa === l.id ? null : l.id">
                    <i x-icon="previa === l.id ? 'chevron-down' : 'chevron-right'"></i>
                    <span class="truncate" x-text="previa === l.id ? 'Mensagem de WhatsApp (edite à vontade)' : l.whatsapp"></span>
                </button>
                <div x-show="previa === l.id" x-transition.opacity>
                    <textarea class="input min-h-36" x-model="l.whatsapp" @change="guardar(l)" :aria-label="'Mensagem de WhatsApp para ' + l.nome"></textarea>
                    <p class="mt-1 text-right text-xs tabular-nums" :class="l.whatsapp.length > 600 ? 'text-danger' : 'text-muted'" x-text="l.whatsapp.length + ' / 600'"></p>
                </div>

                <!-- DM sob demanda -->
                <div x-show="dmAberta === l.id" class="mt-2 rounded-lg border border-line bg-bg p-3">
                    <div x-show="gerando === l.id" class="space-y-2"><div class="skeleton h-3 w-full"></div><div class="skeleton h-3 w-3/4"></div></div>
                    <div x-show="gerando !== l.id">
                        <textarea class="input min-h-24" x-model="l.dm" :aria-label="'DM para ' + l.nome"></textarea>
                        <div class="mt-2 flex flex-wrap items-center justify-between gap-2">
                            <span class="text-xs tabular-nums" :class="d.indicadores.dms_hoje >= 10 ? 'text-warn' : 'text-muted'" x-text="l.dm.length + ' / 400 · DMs hoje: ' + d.indicadores.dms_hoje + ' de 10'"></span>
                            <a class="btn btn-ghost" target="_blank" rel="noopener noreferrer" :href="perfil(l.instagram)" @click="abrirDm(l.id, l.dm)"><i x-icon="'copy'"></i> Abrir DM</a>
                        </div>
                    </div>
                </div>

                <div class="mt-3 grid grid-cols-2 gap-2 sm:flex">
                    <a x-show="l.numero && !l.aberto" data-acao="whatsapp" class="btn btn-whats sm:min-w-36" :target="alvoWa()" :rel="relWa()" :href="wa(l.numero, l.whatsapp)" @click="abriu(l)"><i x-icon="'message-circle'"></i> WhatsApp</a>
                    <button type="button" class="btn btn-whats sm:min-w-36" x-show="!l.numero && l.instagram" @click="gerarDm(l.id)"><i x-icon="'sparkles'"></i> <span x-text="l.dm ? 'Nova DM' : 'Gerar DM'"></span></button>
                    <a class="btn btn-ghost sm:min-w-36" x-show="!l.numero && l.instagram" target="_blank" rel="noopener noreferrer" :href="perfil(l.instagram)"><i x-icon="'at-sign'"></i> Ver perfil</a>
                    <button type="button" data-acao="enviei" class="btn btn-primary sm:min-w-36" x-show="l.aberto || !l.numero" @click="enviei(l)" :disabled="!l.numero && !l.instagram"><i x-icon="'check'"></i> <span x-text="l.numero ? 'Enviei' : (l.instagram ? 'Enviei a DM' : 'Sem telefone')"></span></button>
                    <button type="button" class="btn btn-ghost" :disabled="!l.email" @click="emailCartao(l)"><i x-icon="'mail'"></i> <span x-text="l.email ? 'E-mail' : 'Sem e-mail'"></span></button>
                    <a x-show="l.numero && l.aberto" data-acao="whatsapp-de-novo" class="btn btn-quiet col-span-2" :target="alvoWa()" :rel="relWa()" :href="wa(l.numero, l.whatsapp)">Abrir de novo</a>
                </div>
                <p x-show="l.numero && l.incerto" class="mt-2 flex items-center gap-1.5 text-xs text-muted"><i x-icon="'info'"></i> Telefone fixo: WhatsApp incerto.</p>
            </li>
        </template>
    </ul>

    <div x-show="filtrados.length > limite" class="mt-4 text-center">
        <button type="button" class="btn btn-quiet" @click="limite = filtrados.length">Ver todos (<span x-text="filtrados.length"></span>)</button>
    </div>

    <section x-show="d.guardados.length" class="mt-8">
        <h2 class="section-title">Guardados para depois</h2>
        <ul class="divide-y divide-line rounded-xl border border-line">
            <template x-for="g in d.guardados" :key="g.campanha">
                <li class="flex flex-wrap items-center justify-between gap-2 p-3 text-sm">
                    <span><b x-text="g.nome"></b> <span class="text-muted tabular-nums" x-text="'· ' + g.total + ' lead(s)'"></span></span>
                    <button type="button" class="btn btn-ghost !min-h-9" @click="trazer(g)"><i x-icon="'repeat'"></i> Trazer de volta</button>
                </li>
            </template>
        </ul>
    </section>

    <?php require __DIR__ . '/partials/ficha.php'; ?>
</div>
