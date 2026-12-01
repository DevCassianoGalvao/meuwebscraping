<?php /* Ficha do lead: painel lateral (Hoje, Leads e Pipeline). "ficha" é o lead aberto; a lógica está em ficha.js. */ ?>
<div x-show="aberta" x-transition.opacity class="overlay" @click="fechar()"></div>
<aside x-show="aberta" class="drawer" role="dialog" aria-modal="true" aria-label="Ficha do lead"
       x-transition:enter="transition duration-200" x-transition:enter-start="translate-x-full" x-transition:enter-end="translate-x-0"
       x-transition:leave="transition duration-150" x-transition:leave-start="translate-x-0" x-transition:leave-end="translate-x-full">
    <div x-show="aberta && !ficha" class="space-y-3 p-4"><div class="skeleton h-8 w-2/3"></div><div class="skeleton h-24 w-full"></div><div class="skeleton h-40 w-full"></div></div>
    <template x-if="ficha">
        <div class="flex h-full flex-col">
            <header class="flex items-start gap-3 border-b border-line p-4">
                <span class="badge mt-0.5 size-10 justify-center !px-0 text-base" :class="corFaixa(ficha.score?.faixa)" x-text="ficha.score?.faixa || '?'"></span>
                <div class="min-w-0 flex-1">
                    <h2 class="text-lg leading-snug font-semibold break-words" x-text="ficha.nome"></h2>
                    <p class="text-[13px] text-muted" x-text="[ficha.segmento, [ficha.bairro, ficha.cidade, ficha.uf].filter(Boolean).join(', ')].filter(Boolean).join(' · ')"></p>
                </div>
                <button type="button" class="btn btn-quiet btn-icon" aria-label="Fechar ficha" x-ref="fechar" @click="fechar()"><i x-icon="'x'" class="text-xl"></i></button>
            </header>

            <div class="flex-1 space-y-7 overflow-y-auto p-4">
                <p x-show="ficha.suprimido" class="rounded-lg border border-danger/30 bg-danger/10 p-3 text-sm">Na lista de supressão: não contatar.</p>

                <section>
                    <h3 class="section-title">Dados</h3>
                    <dl class="grid gap-x-4 gap-y-2 text-sm sm:grid-cols-2">
                        <div class="flex items-center gap-2"><i x-icon="'phone'" class="text-muted"></i><span class="tabular-nums" x-text="ficha.telefone || 'sem telefone'"></span></div>
                        <div class="flex min-w-0 items-center gap-2"><i x-icon="'mail'" class="text-muted"></i><span class="truncate" x-text="ficha.email || 'sem e-mail'"></span></div>
                        <div class="flex items-center gap-2"><i x-icon="'star'" class="text-muted"></i><span x-text="ficha.nota === null ? 'sem avaliações' : nota(ficha.nota) + ' com ' + (ficha.avaliacoes ?? 0) + ' avaliações'"></span></div>
                        <div class="flex items-center gap-2"><i x-icon="'briefcase'" class="text-muted"></i><span x-text="'Fonte: ' + ficha.fonte"></span></div>
                        <div x-show="ficha.anuncia" class="flex items-center gap-2 text-ok"><i x-icon="'target'"></i><span>Anuncia na Meta agora</span></div>
                        <div x-show="ficha.data_abertura" class="flex items-center gap-2"><i x-icon="'calendar-days'" class="text-muted"></i><span x-text="'CNPJ aberto em ' + dia(ficha.data_abertura || '') + '/' + (ficha.data_abertura || '').slice(0, 4)"></span></div>
                    </dl>
                    <div class="mt-3 flex flex-wrap gap-2">
                        <a x-show="ficha.maps_url" class="btn btn-ghost" target="_blank" rel="noopener noreferrer" :href="ficha.maps_url"><i x-icon="'map-pin'"></i> Maps</a>
                        <a x-show="ficha.site" class="btn btn-ghost" target="_blank" rel="noopener noreferrer" :href="ficha.site"><i x-icon="'globe'"></i> Site</a>
                        <a x-show="ficha.tiktok" class="btn btn-ghost" target="_blank" rel="noopener noreferrer" :href="'https://www.tiktok.com/@' + encodeURIComponent(ficha.tiktok)"><i x-icon="'at-sign'"></i> TikTok</a>
                        <a x-show="ficha.instagram" class="btn btn-ghost" target="_blank" rel="noopener noreferrer" :href="'https://www.instagram.com/' + encodeURIComponent(ficha.instagram) + '/'"><i x-icon="'at-sign'"></i> Instagram</a>
                    </div>
                </section>

                <section>
                    <h3 class="section-title">Sinais e evidências</h3>
                    <p x-show="!ficha.sinais.length" class="text-sm text-muted">Nenhum sinal encontrado.</p>
                    <ul x-show="ficha.sinais.length" class="divide-y divide-line rounded-lg border border-line">
                        <template x-for="s in ficha.sinais" :key="s.codigo">
                            <li class="flex items-start justify-between gap-3 p-3">
                                <div class="min-w-0"><p class="text-sm font-medium first-letter:uppercase" x-text="sinal(s.codigo)"></p><p class="text-[13px] break-words text-muted" x-text="s.evidencia"></p></div>
                                <span class="badge badge-accent tabular-nums" x-text="'+' + s.pontos"></span>
                            </li>
                        </template>
                    </ul>
                </section>

                <template x-if="ficha.score">
                    <section>
                        <h3 class="section-title">Score <span class="text-txt tabular-nums normal-case" x-text="ficha.score.total + ' de 100'"></span></h3>
                        <div class="space-y-2.5">
                            <template x-for="p in ficha.score.partes" :key="p[0]">
                                <div class="grid grid-cols-[6.5rem_1fr_3.5rem] items-center gap-3 text-[13px]">
                                    <span class="text-muted" x-text="p[0]"></span>
                                    <div class="progress"><span :style="{ width: (p[1] / p[2] * 100) + '%' }"></span></div>
                                    <span class="text-right tabular-nums" x-text="p[1] + '/' + p[2]"></span>
                                </div>
                            </template>
                        </div>
                        <p class="mt-2 text-[13px] text-muted" x-show="ficha.score.playbook" x-text="'Playbook: ' + ficha.score.playbook"></p>
                    </section>
                </template>

                <div x-show="!ficha.estrategia" class="flex flex-wrap items-center gap-2 text-sm text-muted">
                    <span>Este lead ainda não tem mensagem.</span>
                    <button type="button" class="btn btn-ghost" :disabled="reescrevendo" @click="regerar('modelo')"><i x-icon="'repeat'"></i> Escrever pelo modelo (grátis)</button>
                </div>
                <template x-if="ficha.estrategia">
                    <div class="space-y-7">
                        <section>
                            <h3 class="section-title">Estratégia</h3>
                            <div class="space-y-3 rounded-lg border border-line p-3 text-sm">
                                <div><p class="text-[13px] text-muted">Oferta principal</p><p class="font-medium" x-text="ficha.estrategia.oferta"></p></div>
                                <div><p class="text-[13px] text-muted">Resumo para você</p><p class="break-words" x-text="ficha.estrategia.resumo"></p></div>
                                <div><p class="text-[13px] text-muted">Ângulo</p><p x-text="ficha.estrategia.angulo"></p></div>
                                <div x-show="ficha.estrategia.objecoes.length"><p class="text-[13px] text-muted">Objeções prováveis</p><ul class="list-disc pl-5"><template x-for="o in ficha.estrategia.objecoes" :key="o"><li x-text="o"></li></template></ul></div>
                                <div x-show="ficha.estrategia.fatos.length"><p class="text-[13px] text-muted">Fatos citados, conferidos nas evidências</p>
                                    <ul class="mt-1 space-y-1"><template x-for="f in ficha.estrategia.fatos" :key="f"><li class="flex gap-2"><i x-icon="'check'" class="mt-1 text-ok"></i><span class="break-words" x-text="f"></span></li></template></ul></div>
                                <p class="text-[13px] text-muted" x-text="'Confiança ' + Math.round(ficha.estrategia.confianca * 100) + '% · escrita por: ' + autor(ficha.estrategia)"></p>
                            </div>
                        </section>

                        <section id="ficha-mensagens">
                            <h3 class="section-title">Mensagens</h3>
                            <div class="flex overflow-x-auto border-b border-line" role="tablist">
                                <template x-for="a in ['WhatsApp', 'E-mail', 'DM', 'Follow-ups']" :key="a">
                                    <button type="button" role="tab" class="tab" x-show="a !== 'DM' || ficha.instagram" :class="aba === a && 'tab-active'" :aria-selected="aba === a" x-text="a" @click="aba = a"></button>
                                </template>
                            </div>
                            <div x-show="aba === 'WhatsApp'" class="pt-3">
                                <textarea class="input min-h-44" x-model="ficha.estrategia.whatsapp" aria-label="Mensagem de WhatsApp"></textarea>
                                <p class="mt-1 text-right text-xs tabular-nums" :class="ficha.estrategia.whatsapp.length > 600 ? 'text-danger' : 'text-muted'" x-text="ficha.estrategia.whatsapp.length + ' / 600 caracteres'"></p>
                            </div>
                            <div x-show="aba === 'E-mail'" class="space-y-3 pt-3">
                                <label class="label">Assunto<input class="input" x-model="ficha.estrategia.email_assunto"><span class="text-right text-xs tabular-nums" :class="ficha.estrategia.email_assunto.length > 60 && 'text-danger'" x-text="ficha.estrategia.email_assunto.length + ' / 60'"></span></label>
                                <label class="label">Corpo<textarea class="input min-h-52" x-model="ficha.estrategia.email_corpo"></textarea><span class="text-right text-xs tabular-nums" :class="palavras(ficha.estrategia.email_corpo) > 120 && 'text-danger'" x-text="palavras(ficha.estrategia.email_corpo) + ' / 120 palavras'"></span></label>
                                <div class="rounded-lg border border-line p-3 text-sm">
                                    <p x-show="ficha.email_envio.situacao === 'sem_email'" class="text-muted">Este lead não tem e-mail.</p>
                                    <p x-show="ficha.email_envio.situacao === 'suprimido'" class="text-danger">Na lista de supressão: nenhum e-mail sai para ele.</p>
                                    <p x-show="ficha.email_envio.situacao === 'enviado'" class="text-ok" x-text="'E-mail enviado em ' + dataHora(ficha.email_envio.quando || '') + '.'"></p>
                                    <div x-show="ficha.email_envio.situacao === 'fila'" class="flex flex-wrap items-center justify-between gap-2">
                                        <span x-text="'Aprovado, na fila de envio para ' + ficha.email + '.'"></span>
                                        <button type="button" class="btn btn-quiet" @click="emailCancelar()">Tirar da fila</button>
                                    </div>
                                    <p x-show="ficha.email_envio.situacao === 'erro'" class="text-danger" x-text="'Não saiu: ' + ficha.email_envio.erro"></p>
                                    <div x-show="['pronto', 'erro'].includes(ficha.email_envio.situacao)" class="flex flex-wrap items-center gap-2">
                                        <template x-if="ficha.email_envio.modo === 'gmail'">
                                            <div class="flex flex-wrap gap-2">
                                                <button type="button" class="btn btn-ghost" @click="emailGmail()"><i x-icon="'mail'"></i> Abrir no Gmail</button>
                                                <button type="button" class="btn btn-primary" x-show="ficha.email_aberto" @click="emailEnviado()"><i x-icon="'check'"></i> Enviei o e-mail</button>
                                            </div>
                                        </template>
                                        <button type="button" class="btn btn-primary" x-show="ficha.email_envio.modo === 'smtp'" @click="emailAprovar()"><i x-icon="'send'"></i> Aprovar envio</button>
                                        <span class="text-xs text-muted" x-text="ficha.email_envio.modo === 'gmail' ? 'Abre um rascunho no seu Gmail com o texto acima. Você envia de lá.' : 'Sai pelo SMTP na janela de envio, com o limite diário.'"></span>
                                    </div>
                                </div>
                            </div>
                            <ol x-show="aba === 'Follow-ups'" class="space-y-2 pt-3">
                                <template x-for="f in ficha.estrategia.followups" :key="f.dia">
                                    <li class="rounded-lg border border-line p-3 text-sm"><p class="mb-1 text-[13px] text-muted" x-text="'Dia ' + f.dia + ' · ' + (f.canal === 'email' ? 'E-mail' : 'WhatsApp')"></p><p class="whitespace-pre-line" x-text="f.texto"></p></li>
                                </template>
                            </ol>
                            <div x-show="aba === 'DM'" class="pt-3">
                                <p x-show="!ficha.estrategia.dm && gerando !== ficha.id" class="mb-3 text-sm text-muted">A DM nunca é gerada sozinha. Peça quando quiser.</p>
                                <div x-show="gerando === ficha.id" class="mb-3 space-y-2"><div class="skeleton h-3 w-full"></div><div class="skeleton h-3 w-2/3"></div></div>
                                <textarea x-show="ficha.estrategia.dm" class="input min-h-28" x-model="ficha.estrategia.dm" aria-label="DM do Instagram"></textarea>
                                <p x-show="ficha.estrategia.dm" class="mt-1 text-right text-xs text-muted tabular-nums" x-text="ficha.estrategia.dm.length + ' / 400 · DMs hoje: ' + dmsHoje() + ' de 10'"></p>
                                <div class="mt-2 flex flex-wrap gap-2">
                                    <button type="button" class="btn btn-ghost" :disabled="gerando !== null" @click="gerarDm(ficha.id)"><i x-icon="'sparkles'"></i><span x-text="ficha.estrategia.dm ? 'Gerar outra' : 'Gerar DM'"></span></button>
                                    <a x-show="ficha.estrategia.dm" class="btn btn-ghost" target="_blank" rel="noopener noreferrer" :href="perfil(ficha.instagram)" @click="abrirDm(ficha.id, ficha.estrategia.dm)"><i x-icon="'copy'"></i> Abrir DM</a>
                                </div>
                            </div>
                            <div x-show="aba === 'WhatsApp' || aba === 'E-mail'" class="mt-3 flex flex-wrap justify-end gap-2">
                                <button type="button" class="btn btn-quiet" x-show="aba === 'WhatsApp'" @click="guardarExemplo()" title="A IA passa a usar esta mensagem como referência neste playbook"><i x-icon="'thumbs-up'"></i> Salvar como exemplo</button>
                                <button type="button" class="btn btn-ghost" @click="salvarMensagens()">Salvar mensagens</button>
                            </div>

                            <div x-show="aba === 'WhatsApp' || aba === 'E-mail'" class="mt-4 space-y-2 border-t border-line pt-4">
                                <button type="button" class="btn btn-ghost" :disabled="reescrevendo" @click="regerar('modelo')" title="Escreve de novo pelo modelo do playbook, sem custo"><i x-icon="'repeat'"></i> Refazer pelo modelo (grátis)</button>
                                <p x-show="!ficha.ia_disponivel" class="text-[13px] text-muted">Para reescrever com IA, cole a chave da Anthropic em <a class="text-accent-light underline" href="<?= e(url('/configuracoes')) ?>#cartao-ia">Configurações</a>.</p>
                                <div x-show="ficha.ia_disponivel" class="flex flex-wrap items-center gap-2">
                                    <button type="button" class="btn btn-ghost" :disabled="reescrevendo" @click="regerar('angulo')"><i x-icon="'refresh-cw'" :class="reescrevendo && 'animate-spin'"></i> Outro ângulo</button>
                                    <button type="button" class="btn btn-ghost" :disabled="reescrevendo" @click="regerar('curta')"><i x-icon="'scissors'"></i> Encurtar</button>
                                    <button type="button" class="btn btn-ghost" :disabled="reescrevendo" @click="regerar('formal')"><i x-icon="'briefcase'"></i> Mais formal</button>
                                    <select class="input !w-auto" aria-label="Trocar oferta principal" :disabled="reescrevendo" @change="regerar('oferta', $event.target.value); $event.target.selectedIndex = 0">
                                        <option value="">Trocar oferta…</option>
                                        <template x-for="o in ficha.ofertas" :key="o"><option :value="o" x-text="o"></option></template>
                                    </select>
                                    <label class="flex min-h-11 items-center gap-2 text-sm text-muted"><input type="checkbox" class="check" x-model="usarSonnet"> Usar Sonnet (custa mais)</label>
                                </div>
                                <label class="label" x-show="ficha.versoes.length > 1">Versões
                                    <select class="input" @change="restaurar(Number($event.target.value))">
                                        <template x-for="v in ficha.versoes" :key="v.versao"><option :value="v.versao" :selected="v.versao === ficha.estrategia.versao" x-text="'Versão ' + v.versao + ' · ' + dataHora(v.quando) + (v.versao === ficha.estrategia.versao ? ' (atual)' : '')"></option></template>
                                    </select>
                                </label>
                            </div>
                        </section>
                    </div>
                </template>

                <form class="grid gap-3 sm:grid-cols-2" @submit.prevent="salvarEtapa()">
                    <label class="label">Etapa
                        <select class="input" x-model="ficha.pipeline.etapa">
                            <template x-for="e in etapas" :key="e[0]"><option :value="e[0]" :selected="e[0] === ficha.pipeline.etapa" x-text="e[1]"></option></template>
                        </select>
                    </label>
                    <label class="label">Próxima ação<input type="date" class="input" x-model="ficha.pipeline.proxima_acao"></label>
                    <label class="label sm:col-span-2">Anotações<textarea class="input min-h-20" x-model="ficha.pipeline.notas" placeholder="O que vale lembrar sobre este lead"></textarea></label>
                    <div class="flex justify-end sm:col-span-2"><button type="submit" class="btn btn-ghost">Salvar etapa e anotações</button></div>
                </form>

                <section x-show="ficha.historico.length">
                    <h3 class="section-title">Histórico</h3>
                    <ol class="space-y-2 border-l border-line pl-4 text-sm">
                        <template x-for="(h, i) in ficha.historico" :key="i">
                            <li><span class="text-[13px] text-muted tabular-nums" x-text="dataHora(h.quando)"></span><br><span x-text="descrever(h)"></span></li>
                        </template>
                    </ol>
                </section>

                <section class="flex flex-wrap gap-2 border-t border-line pt-4">
                    <button type="button" class="btn btn-danger" x-show="!ficha.suprimido" @click="naoContatar()"><i x-icon="'shield-ban'"></i> Não contatar</button>
                </section>
            </div>

            <footer class="grid grid-cols-2 gap-2 border-t border-line bg-surface p-3 pb-[max(0.75rem,env(safe-area-inset-bottom))]" x-show="!naFila(ficha.id) && !ficha.suprimido && (ficha.whatsapp_numero || ficha.instagram)">
                <a x-show="ficha.whatsapp_numero" class="btn btn-whats" target="_blank" rel="noopener noreferrer" :href="wa(ficha.whatsapp_numero, ficha.estrategia?.whatsapp)" @click="abriuFicha()"><i x-icon="'message-circle'"></i> WhatsApp</a>
                <a x-show="!ficha.whatsapp_numero && ficha.instagram" class="btn btn-ghost" target="_blank" rel="noopener noreferrer" :href="perfil(ficha.instagram)"><i x-icon="'at-sign'"></i> Ver perfil</a>
                <button type="button" class="btn btn-primary" @click="envieiFicha()"><i x-icon="'check'"></i> <span x-text="ficha.whatsapp_numero ? 'Enviei' : 'Enviei a DM'"></span></button>
            </footer>
            <footer class="grid grid-cols-2 gap-2 border-t border-line bg-surface p-3 pb-[max(0.75rem,env(safe-area-inset-bottom))]" x-show="naFila(ficha.id)">
                <a x-show="ficha.whatsapp_numero && !naFila(ficha.id)?.aberto" class="btn btn-whats" target="_blank" rel="noopener noreferrer" :href="wa(ficha.whatsapp_numero, ficha.estrategia?.whatsapp)" @click="abriu(naFila(ficha.id))"><i x-icon="'message-circle'"></i> WhatsApp</a>
                <button type="button" class="btn btn-primary" x-show="naFila(ficha.id)?.aberto" @click="enviei(naFila(ficha.id))"><i x-icon="'check'"></i> Enviei</button>
                <button type="button" class="btn btn-quiet" @click="descartar(naFila(ficha.id))"><i x-icon="'trash-2'"></i> Descartar</button>
            </footer>
        </div>
    </template>
</aside>
