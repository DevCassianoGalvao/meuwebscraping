<?php $json = json_encode($estado, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR); ?>
<script type="application/json" id="estado"><?= $json ?></script>

<div x-data="campanhas" x-cloak @keydown.window.escape="form = null; confirmar = null">
    <header class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="text-2xl font-semibold">Campanhas</h1>
            <p class="text-muted" x-text="'A rotina roda em dias úteis a partir das ' + d.horario + '.'"></p>
        </div>
        <button type="button" class="btn btn-primary" @click="novo()"><i x-icon="'plus'"></i> Nova campanha</button>
    </header>

    <section class="card mt-6 p-4">
        <div class="flex flex-wrap justify-between gap-2 text-sm">
            <span class="text-muted">Apify neste mês</span>
            <span class="tabular-nums"><b x-text="usd(d.gasto)"></b> de <span x-text="usd(d.teto)"></span><span x-show="d.reservado > 0" x-text="' · ' + usd(d.reservado) + ' em andamento'"></span> · a coleta para no teto</span>
        </div>
        <div class="progress mt-2"><span :style="{ width: Math.min(100, d.teto ? (d.gasto + d.reservado) / d.teto * 100 : 100) + '%' }"></span></div>
        <p class="mt-2 text-xs text-warn" x-show="mensal > d.teto" x-text="'No ritmo das campanhas ativas, o mês custaria cerca de ' + usd(mensal) + ', acima do teto.'"></p>
    </section>

    <template x-if="d.rodada">
        <section class="card mt-4 !border-accent-light/50 p-4" aria-live="polite">
            <div class="flex items-start justify-between gap-3">
                <h2 class="flex items-center gap-2 font-semibold">
                    <i x-icon="d.rodada.fase === 'concluida' ? 'check' : 'loader-circle'" :class="d.rodada.fase !== 'concluida' && 'animate-spin'"></i>
                    <span x-text="tituloRodada()"></span>
                </h2>
                <button type="button" class="btn btn-quiet btn-icon" aria-label="Fechar acompanhamento" @click="fecharRodada()"><i x-icon="'x'"></i></button>
            </div>
            <ol class="mt-3 grid gap-2 text-sm sm:grid-cols-3">
                <li class="rounded-lg border border-line p-3"><span class="block text-xs text-muted">Empresas da campanha</span><b class="tabular-nums" x-text="d.rodada.empresas"></b></li>
                <li class="rounded-lg border border-line p-3"><span class="block text-xs text-muted" x-text="'Com nota ' + d.rodada.nota_minima + ' ou mais'"></span><b class="tabular-nums" x-text="d.rodada.com_nota"></b></li>
                <li class="rounded-lg border border-line p-3"><span class="block text-xs text-muted">Na fila de hoje</span><b class="tabular-nums" x-text="d.rodada.na_fila + ' de ' + d.rodada.limite_dia"></b></li>
            </ol>
            <ul class="mt-3 flex flex-wrap gap-1.5" x-show="d.rodada.buscas.length">
                <template x-for="(b, i) in d.rodada.buscas" :key="i">
                    <li class="badge" :class="b.status === 'pronto' ? 'badge-ok' : ['falhou', 'bloqueada'].includes(b.status) ? 'badge-off !text-danger' : 'badge-accent'"
                        x-text="nomeBusca(b) + ': ' + situacao(b)"></li>
                </template>
            </ul>
            <p class="mt-3 text-sm text-muted" x-show="d.rodada.fase !== 'concluida'" x-text="andamento()"></p>
            <p class="mt-3 text-sm" x-show="d.rodada.fase === 'concluida'" x-text="resultado()"></p>
            <p class="mt-2 text-sm text-danger" x-show="falha" x-text="falha"></p>
            <template x-for="(e, i) in d.rodada.erros" :key="i">
                <p class="mt-2 rounded-lg border border-warn/30 bg-warn/10 p-2 text-xs break-words"><b x-text="etapa(e.tipo)"></b>: <span x-text="e.erro"></span><span x-show="e.status === 'pendente'"> (vai tentar de novo)</span></p>
            </template>
            <div class="mt-3 flex flex-wrap gap-2" x-show="d.rodada.fase === 'concluida'">
                <a class="btn btn-primary" href="<?= e(url('/')) ?>">Abrir a fila de hoje</a>
                <button type="button" class="btn btn-ghost" @click="fecharRodada()">Fechar</button>
            </div>
        </section>
    </template>

    <section class="mt-6" x-show="d.campanhas.length">
        <h2 class="section-title">Rodízio da semana</h2>
        <div class="grid grid-cols-5 gap-2">
            <template x-for="s in semana" :key="s.n">
                <div class="card min-w-0 p-2 sm:p-3" :class="s.n === d.dia_hoje && '!border-accent-light/50'">
                    <p class="text-xs text-muted" x-text="s.nome + (s.n === d.dia_hoje ? ' · hoje' : '')"></p>
                    <p class="mt-1 line-clamp-2 text-xs font-medium break-words sm:text-sm" :class="!doDia(s.n) && 'text-muted'" x-text="doDia(s.n) || 'livre'"></p>
                </div>
            </template>
        </div>
    </section>

    <h2 class="section-title mt-8" x-show="d.campanhas.length">Suas campanhas</h2>
    <div x-show="!d.campanhas.length" class="card mt-8 px-6 py-14 text-center">
        <i x-icon="'megaphone'" class="text-4xl text-accent-light"></i>
        <p class="mt-3 font-medium">Nenhuma campanha ainda.</p>
        <p class="mt-1 text-sm text-muted">Escolha um nicho e uma cidade para a rotina começar.</p>
        <button type="button" class="btn btn-primary mt-5" @click="novo()">Criar a primeira</button>
    </div>

    <ul class="space-y-3">
        <template x-for="c in d.campanhas" :key="c.id">
            <li class="card p-4">
                <div class="flex items-start justify-between gap-3">
                    <div class="min-w-0">
                        <h3 class="font-semibold break-words" x-text="c.nome"></h3>
                        <p class="text-[13px] break-words text-muted" x-text="c.termos.join(', ') + ' · ' + c.cidade + ', ' + c.uf"></p>
                    </div>
                    <span class="badge" :class="c.rodando ? 'badge-accent' : c.ativa ? 'badge-ok' : 'badge-off'">
                        <i x-icon="c.rodando ? 'loader-circle' : c.ativa ? 'play' : 'pause'" :class="c.rodando && 'animate-spin'"></i>
                        <span x-text="c.rodando ? 'Coletando' : c.ativa ? 'Ativa' : 'Pausada'"></span>
                    </span>
                </div>

                <dl class="mt-4 grid grid-cols-2 gap-3 text-sm sm:grid-cols-4">
                    <div><dt class="text-xs text-muted">Playbook</dt><dd x-text="c.playbook || 'automático'"></dd></div>
                    <div><dt class="text-xs text-muted">Leads por dia</dt><dd class="tabular-nums" x-text="c.leads_por_dia + ' · nota ≥ ' + c.nota_minima"></dd></div>
                    <div><dt class="text-xs text-muted">Dias</dt>
                        <dd class="mt-0.5 flex gap-1"><template x-for="s in semana" :key="s.n"><span class="flex size-5 items-center justify-center rounded text-[11px]" :class="c.dias.includes(s.n) ? 'bg-accent text-white' : 'bg-white/5 text-muted'" :title="s.nome" x-text="s.nome[0]"></span></template></dd></div>
                    <div><dt class="text-xs text-muted">Próxima rodada</dt><dd class="tabular-nums" x-text="c.plano.alvos.length || c.plano.instagram ? '≈ ' + usd(c.plano.custo_usd) : '—'"></dd></div>
                </dl>

                <div class="mt-3 flex flex-wrap gap-1.5"><template x-for="f in nomesFontes(c)" :key="f"><span class="tag"><i x-icon="'target'"></i><span x-text="f"></span></span></template><template x-for="f in filtros(c)" :key="f"><span class="tag"><i x-icon="'filter'"></i><span x-text="f"></span></span></template></div>

                <div class="mt-4">
                    <div class="flex flex-wrap justify-between gap-2 text-xs text-muted">
                        <span x-text="c.bairros.length ? c.bairros.filter((b) => b.varrido).length + ' de ' + c.bairros.length + ' bairros varridos' : 'Busca na cidade toda'"></span>
                        <span x-text="c.rendimento ? 'última rodada (' + dia(c.rendimento.quando) + '): ' + c.rendimento.novos + ' novas' : 'sem rodada concluída'"></span>
                    </div>
                    <div class="progress mt-1.5" x-show="c.bairros.length"><span :style="{ width: (c.bairros.filter((b) => b.varrido).length / (c.bairros.length || 1) * 100) + '%' }"></span></div>
                    <details class="mt-1" x-show="c.bairros.length">
                        <summary class="flex min-h-11 items-center gap-1 text-[13px] text-muted sm:min-h-9"><i x-icon="'map-pin'"></i> Ver bairros</summary>
                        <div class="flex flex-wrap gap-1.5 pb-1"><template x-for="b in c.bairros" :key="b.nome"><span class="badge" :class="b.varrido ? 'badge-ok' : 'badge-off'"><i x-icon="b.varrido ? 'check' : 'circle-dashed'"></i><span x-text="b.nome"></span></span></template></div>
                    </details>
                </div>

                <div x-show="c.aviso" class="mt-3 flex flex-col gap-3 rounded-lg border border-warn/30 bg-warn/10 p-3 text-sm sm:flex-row sm:items-center sm:justify-between">
                    <p class="flex gap-2"><i x-icon="'triangle-alert'" class="mt-0.5 text-warn"></i><span x-text="c.aviso"></span></p>
                    <button type="button" class="btn btn-ghost" x-show="!c.plano.alvos.length" @click="recomecar(c)">Recomeçar varredura</button>
                </div>

                <div class="mt-4 grid grid-cols-2 gap-2 border-t border-line pt-3 sm:flex">
                    <button type="button" class="btn btn-ghost" :disabled="ocupado" @click="abrirRodada(c)"><i x-icon="'refresh-cw'"></i> Rodar agora</button>
                    <button type="button" class="btn btn-ghost" :disabled="ocupado" @click="alternar(c)"><i x-icon="c.ativa ? 'pause' : 'play'"></i><span x-text="c.ativa ? 'Pausar' : 'Ativar'"></span></button>
                    <button type="button" class="btn btn-quiet" @click="editar(c)"><i x-icon="'pencil'"></i> Editar</button>
                    <button type="button" class="btn btn-quiet" @click="cidadeNova = ''; erros = {}; confirmar = { tipo: 'duplicar', c }"><i x-icon="'copy'"></i> Duplicar</button>
                </div>
            </li>
        </template>
    </ul>

    <div x-show="form" x-transition.opacity class="overlay" @click="form = null"></div>
    <aside x-show="form" class="drawer" role="dialog" aria-modal="true" aria-label="Campanha"
           x-transition:enter="transition duration-200" x-transition:enter-start="translate-x-full" x-transition:enter-end="translate-x-0"
           x-transition:leave="transition duration-150" x-transition:leave-start="translate-x-0" x-transition:leave-end="translate-x-full">
        <template x-if="form">
            <form class="flex h-full flex-col" @submit.prevent="salvar()" novalidate>
                <header class="flex items-center justify-between border-b border-line p-4">
                    <h2 class="text-lg font-semibold" x-text="form.id ? 'Editar campanha' : 'Nova campanha'"></h2>
                    <button type="button" class="btn btn-quiet btn-icon" aria-label="Fechar" @click="form = null"><i x-icon="'x'" class="text-xl"></i></button>
                </header>
                <div class="flex-1 space-y-7 overflow-y-auto p-4">
                    <section class="grid gap-3">
                        <h3 class="section-title !mb-0">Alvo</h3>
                        <label class="label">Nome<input class="input" x-model="form.nome" placeholder="Dentistas em Nova Friburgo"><span class="text-xs text-danger" x-text="erros.nome"></span></label>
                        <label class="label">Termos de busca (separados por vírgula)<input class="input" x-model="form.termos" placeholder="dentista, clínica odontológica"><span class="text-xs text-danger" x-text="erros.termos"></span></label>
                        <div class="grid grid-cols-[1fr_5rem] gap-3">
                            <label class="label">Cidade<input class="input" x-model="form.cidade"><span class="text-xs text-danger" x-text="erros.cidade"></span></label>
                            <label class="label">UF<input class="input uppercase" x-model="form.uf" maxlength="2"><span class="text-xs text-danger" x-text="erros.uf"></span></label>
                        </div>
                        <label class="label">Bairros para a busca fatiada (separados por vírgula)<textarea class="input min-h-20" x-model="form.bairros"></textarea></label>
                    </section>

                    <fieldset class="grid gap-1">
                        <legend class="section-title !mb-1">Onde buscar</legend>
                        <label class="flex min-h-11 items-center justify-between gap-3 text-sm">Google Maps<input type="checkbox" class="switch" :checked="form.fontes.includes('maps')" @change="fonte('maps')"></label>
                        <label class="flex min-h-11 items-center justify-between gap-3 text-sm">Instagram: procurar perfis pelo termo e cidade<input type="checkbox" class="switch" :checked="form.fontes.includes('instagram_busca')" @change="fonte('instagram_busca')"></label>
                        <label class="flex min-h-11 items-center justify-between gap-3 text-sm" x-show="form.fontes.includes('instagram_busca')">Só perfis que citam a cidade ou um bairro<input type="checkbox" class="switch" x-model="form.instagram_so_cidade"></label>
                        <label class="flex min-h-11 items-center justify-between gap-3 text-sm">Ler o Instagram dos leads (bio, seguidores, último post)<input type="checkbox" class="switch" :checked="form.fontes.includes('instagram')" @change="fonte('instagram')"></label>
                        <label class="flex min-h-11 items-center justify-between gap-3 text-sm">Medir a velocidade do site no celular (PageSpeed, grátis)<input type="checkbox" class="switch" :checked="form.fontes.includes('pagespeed')" @change="fonte('pagespeed')"></label>
                        <p class="mt-2 text-[13px] text-muted">Opcionais (desligados por padrão, gastam crédito da Apify):</p>
                        <label class="flex min-h-11 items-center justify-between gap-3 text-sm">TikTok: perfis de quem posta sobre o termo e a cidade<input type="checkbox" class="switch" :checked="form.fontes.includes('tiktok')" @change="fonte('tiktok')"></label>
                        <label class="flex min-h-11 items-center justify-between gap-3 text-sm">Biblioteca de Anúncios da Meta: marca quem já anuncia<input type="checkbox" class="switch" :checked="form.fontes.includes('anuncios')" @change="fonte('anuncios')"></label>
                        <label class="flex min-h-11 items-center justify-between gap-3 text-sm">CNPJ: empresas abertas nos últimos 90 dias<input type="checkbox" class="switch" :checked="form.fontes.includes('cnpj')" @change="fonte('cnpj')"></label>
                        <label class="label" x-show="form.fontes.includes('cnpj')">CNAE (código ou começo dele)<input class="input" x-model="form.cnae" placeholder="8630 (clínicas) ou 8630-5/04"><span class="text-xs text-danger" x-text="erros.cnae"></span></label>
                        <span class="text-xs text-danger" x-text="erros.fontes"></span>
                    </fieldset>

                    <label class="label">Playbook preferido
                        <select class="input" x-model.number="form.playbook_id">
                            <option value="0">Automático</option>
                            <template x-for="p in d.playbooks" :key="p.id"><option :value="p.id" :selected="p.id === form.playbook_id" x-text="p.nome"></option></template>
                        </select>
                        <span class="text-xs">Usado quando a categoria da empresa não indica um playbook.</span>
                    </label>

                    <section class="grid gap-3">
                        <h3 class="section-title !mb-0">Filtros</h3>
                        <label class="flex min-h-11 items-center justify-between gap-3 text-sm">Só sem site ou com site fraco<input type="checkbox" class="switch" x-model="form.sem_site"></label>
                        <label class="flex min-h-11 items-center justify-between gap-3 text-sm">Só com celular<input type="checkbox" class="switch" x-model="form.so_celular"></label>
                        <label class="label">Mínimo de avaliações<input type="number" min="0" class="input" x-model.number="form.min_avaliacoes"><span class="text-xs text-danger" x-text="erros.min_avaliacoes"></span></label>
                        <label class="label">Nomes a excluir (redes e franquias, vírgula)<input class="input" x-model="form.excluir" placeholder="OdontoCompany, Sorridents"></label>
                    </section>

                    <section class="grid gap-3">
                        <h3 class="section-title !mb-0">Volume e dias</h3>
                        <label class="label"><span>Nota mínima para entrar na fila: <b class="text-txt tabular-nums" x-text="form.nota_minima"></b></span><input type="range" min="0" max="100" step="5" class="min-h-11 w-full accent-accent" x-model.number="form.nota_minima"></label>
                        <label class="label">Leads por dia<input type="number" min="1" max="120" class="input" x-model.number="form.leads_por_dia"><span class="text-xs text-danger" x-text="erros.leads_por_dia"></span></label>
                        <fieldset>
                            <legend class="mb-1.5 text-[13px] text-muted">Dias da semana</legend>
                            <div class="grid grid-cols-5 gap-2"><template x-for="s in semana" :key="s.n">
                                <button type="button" class="btn !px-0" :class="form.dias.includes(s.n) ? 'btn-primary' : 'btn-ghost'" :aria-pressed="form.dias.includes(s.n)" @click="marcarDia(s.n)" x-text="s.nome"></button>
                            </template></div>
                            <p class="mt-1 text-xs text-danger" x-text="erros.dias"></p>
                        </fieldset>
                        <label class="flex min-h-11 items-center justify-between gap-3 text-sm">Campanha ativa<input type="checkbox" class="switch" x-model="form.ativa"></label>
                    </section>
                </div>
                <footer class="border-t border-line p-3 pb-[max(0.75rem,env(safe-area-inset-bottom))]">
                    <p class="mb-2 text-[13px] text-muted">Custo estimado: <b class="text-txt tabular-nums" x-text="'≈ ' + usd(custoDia)"></b> por rodada · <span class="tabular-nums" x-text="'≈ ' + usd(custoDia * form.dias.length * 4.4) + ' por mês'"></span>
                        <span class="block text-xs" x-text="'Até ' + d.lugares_dia + ' lugares por dia no Maps; a busca no Instagram (' + d.perfis_busca + ' perfis) repete uma vez por semana. Ajuste em Configurações.'"></span></p>
                    <button type="submit" class="btn btn-primary w-full" :disabled="ocupado">Salvar campanha</button>
                </footer>
            </form>
        </template>
    </aside>

    <div x-show="confirmar" class="overlay" @click="confirmar = null"></div>
    <div x-show="confirmar" class="modal" role="dialog" aria-modal="true" aria-label="Confirmação">
        <template x-if="confirmar?.tipo === 'rodar'">
            <form @submit.prevent="rodar()">
                <h2 class="font-semibold">Rodar agora</h2>
                <p class="mt-2 text-sm text-muted"><span class="text-txt" x-text="confirmar.c.nome"></span>: coleta, avalia e monta a fila de hoje sem esperar o horário.</p>
                <label class="mt-4 flex min-h-11 items-center justify-between gap-3 text-sm">Buscar leads novos<input type="checkbox" class="switch" x-model="opcoes.coletar" :disabled="!podeColetar(confirmar.c)"></label>
                <p class="text-xs text-muted" x-show="confirmar.c.rodando">Já há uma coleta em andamento; vou acompanhar essa.</p>
                <p class="text-xs text-muted" x-show="!confirmar.c.rodando && !podeColetar(confirmar.c)">Todos os bairros já foram varridos; só monto a fila com o que existe.</p>
                <div x-show="opcoes.coletar && podeColetar(confirmar.c)">
                    <label class="label mt-2">Quantos resultados buscar em cada fonte<input type="number" min="1" max="200" class="input" x-model.number="opcoes.lugares"><span class="text-xs text-danger" x-text="erros.lugares"></span></label>
                    <p class="mt-2 rounded-lg border border-line p-3 text-sm">Custo estimado <b class="tabular-nums" x-text="'≈ ' + usd3(custoRodada(confirmar.c))"></b>. Saldo até o teto: <b class="tabular-nums" x-text="usd(Math.max(0, d.teto - d.gasto - d.reservado))"></b>.
                        <span class="mt-1 block text-xs text-muted" x-show="confirmar.c.plano.alvos.length && opcoes.lugares < d.lugares_dia">Rodada menor que a do dia conta como teste: o bairro continua na lista.</span>
                        <span class="mt-1 block text-xs text-muted" x-text="detalheRodada(confirmar.c)"></span></p>
                </div>
                <label class="label mt-3">Quem escreve as mensagens
                    <select class="input" x-model="opcoes.escritor">
                        <option value="mcp">Claude (deixar sem mensagem para eu pedir no Claude)</option>
                        <option value="api" :disabled="!d.tem_api" x-text="d.tem_api ? 'API do Claude (paga por uso)' : 'API do Claude (sem chave salva)'"></option>
                        <option value="template">Modelo pronto do playbook (grátis)</option>
                    </select>
                    <span class="text-xs text-danger" x-text="erros.escritor"></span>
                </label>
                <div class="mt-5 flex justify-end gap-2">
                    <button type="button" class="btn btn-ghost" @click="confirmar = null">Cancelar</button>
                    <button type="submit" class="btn btn-primary" :disabled="ocupado">Rodar agora</button>
                </div>
            </form>
        </template>
        <template x-if="confirmar?.tipo === 'duplicar'">
            <form @submit.prevent="duplicar()">
                <h2 class="font-semibold">Duplicar para outra cidade</h2>
                <label class="label mt-3">Nova cidade<input class="input" x-model="cidadeNova" placeholder="Teresópolis"><span class="text-xs text-danger" x-text="erros.cidade"></span></label>
                <p class="mt-2 text-[13px] text-muted">A cópia nasce pausada e sem bairros.</p>
                <div class="mt-5 flex justify-end gap-2">
                    <button type="button" class="btn btn-ghost" @click="confirmar = null">Cancelar</button>
                    <button type="submit" class="btn btn-primary" :disabled="ocupado">Duplicar</button>
                </div>
            </form>
        </template>
    </div>
</div>
