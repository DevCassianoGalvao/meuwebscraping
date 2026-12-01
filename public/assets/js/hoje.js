/* Fila do dia e ficha do lead. Nada é enviado por aqui: o WhatsApp abre com o texto e você envia. */
document.addEventListener('alpine:init', () => {
  const SINAIS = {
    sem_site: 'sem site', site_e_rede_social: 'site é rede social', vendedor_tiktok_sem_site: 'vende no TikTok sem site',
    empresa_nova: 'empresa nova', site_fraco: 'site fraco', instagram_parado: 'Instagram parado',
    operacao_complexa: 'operação complexa', sem_instagram: 'sem Instagram', reputacao_baixa: 'reputação baixa',
    alto_volume_atendimento: 'alto volume', sem_botao_whatsapp: 'sem botão WhatsApp', reviews_sem_resposta: 'avaliações sem resposta',
  };
  const ETAPAS = [['novo', 'Novo'], ['abordado', 'Abordado'], ['respondeu', 'Respondeu'], ['reuniao', 'Reunião'], ['proposta', 'Proposta'], ['ganho', 'Ganho'], ['perdido', 'Perdido']];

  window.Alpine.data('hoje', () => ({
    d: window.initialState(),
    etapas: ETAPAS,
    limite: 30,
    foco: -1,
    menu: null,
    previa: null,
    saindo: null,
    aberta: false,
    ficha: null,
    aba: 'WhatsApp',
    dmAberta: null,
    gerando: null,
    reescrevendo: false,
    usarSonnet: false,

    init() {
      // Enquanto coleta, atualiza sozinho (sem atrapalhar quem está editando).
      setInterval(() => {
        if ((this.d.coletando || this.d.escrevendo) && !this.aberta && this.previa === null && !document.hidden) this.atualizar();
      }, 20000);
    },

    get visiveis() { return this.d.leads.slice(0, this.limite); },
    get saudacao() {
      const h = new Date().getHours();
      return (h < 12 ? 'Bom dia' : h < 18 ? 'Boa tarde' : 'Boa noite') + (this.d.nome ? ', ' + this.d.nome : '');
    },
    get subtitulo() {
      const n = this.d.leads.length;
      const parte = n === 0 ? 'Nada na fila' : n === 1 ? '1 lead pronto' : n + ' leads prontos';
      return parte + (this.d.campanhas_hoje.length ? ' · ' + this.d.campanhas_hoje.join(', ') : '');
    },
    get cartoesResumo() {
      const i = this.d.indicadores;
      return [
        { rotulo: 'Leads hoje', valor: i.na_fila, extra: i.faixa_a + ' na faixa A', icone: 'users' },
        { rotulo: 'Abordados', valor: i.abordados, extra: 'hoje', icone: 'send' },
        { rotulo: 'Respostas', valor: i.respostas, extra: 'nos últimos 7 dias', icone: 'message-circle' },
        { rotulo: 'Gasto do mês', valor: this.usd(i.gasto_apify + i.gasto_ia), extra: 'Apify ' + this.usd(i.gasto_apify) + ' · IA ' + this.usd(i.gasto_ia), icone: 'target' },
      ];
    },

    usd(v) { return 'US$ ' + v.toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); },
    perfil(arroba) { return 'https://www.instagram.com/' + encodeURIComponent(arroba || '') + '/'; },
    autor(e) {
      if (e.provider === 'template') return 'modelo do playbook';
      if (e.provider === 'api') return 'API do Claude' + (e.modelo ? ' (' + e.modelo.replace('claude-', '') + ')' : '');
      if (e.provider === 'mcp') return 'Claude da sua assinatura';
      return e.provider;
    },
    corFaixa(f) { return f === 'A' ? 'badge-ok' : f === 'B' ? 'badge-warn' : 'badge-off'; },
    sinal(c) { return SINAIS[c] || c; },
    nota(v) { return v.toLocaleString('pt-BR', { minimumFractionDigits: 1 }); },
    palavras(t) { return (t || '').trim() ? t.trim().split(/\s+/).length : 0; },
    dataHora(t) { return t.slice(8, 10) + '/' + t.slice(5, 7) + ' ' + t.slice(11, 16); },
    wa(numero, texto) { return 'https://wa.me/' + numero + (texto ? '?text=' + encodeURIComponent(texto) : ''); },
    naFila(id) { return this.d.leads.find((l) => l.id === id) || null; },
    descrever(h) {
      const nomes = { nota: 'Anotação', email_aprovado: 'E-mail aprovado', email_cancelado: 'E-mail retirado da fila', dm_aberta: 'DM copiada e perfil aberto', whatsapp_aberto: 'WhatsApp aberto', enviei: 'Mensagem marcada como enviada', descartado: 'Descartado', desfeito: 'Ação desfeita', respondeu: 'Respondeu', nao_contatar: 'Marcado como não contatar' };
      if (h.tipo === 'etapa_alterada') {
        const n = Object.fromEntries(ETAPAS);
        return 'Etapa: ' + (n[h.dados.de] || h.dados.de) + ' → ' + (n[h.dados.para] || h.dados.para);
      }
      return nomes[h.tipo] || h.tipo;
    },

    async chamar(path, body) {
      try {
        const data = await window.api(path, body);
        this.d = data;
        return true;
      } catch (e) {
        window.toast(e.campos?.lead || Object.values(e.campos || {})[0] || e.message);
        return false;
      }
    },
    async atualizar() {
      try { this.d = await window.api('/hoje/estado'); } catch (e) { /* tenta de novo no próximo ciclo */ }
    },

    /* Salva o texto editado no cartão. */
    guardar(l) {
      this.pendenteGravacao = window.api('/leads/' + l.id + '/mensagens', { whatsapp: l.whatsapp })
        .catch((e) => window.toast(e.campos?.whatsapp || e.message));
    },

    /* O link abre sozinho; aqui só registra o clique. */
    abriu(l) {
      if (!l) return;
      setTimeout(async () => {
        await this.pendenteGravacao;
        if (this.aberta && this.ficha?.id === l.id && this.ficha.estrategia) await this.salvarMensagens(true);
        await this.chamar('/leads/' + l.id + '/whatsapp', {});
      }, 50);
    },

    async enviei(l) {
      if (!l || this.saindo) return;
      this.saindo = l.id;
      await new Promise((r) => setTimeout(r, 260));
      const ok = await this.chamar('/leads/' + l.id + '/enviei', {});
      this.saindo = null;
      if (!ok) return;
      if (this.ficha?.id === l.id) this.fechar();
      window.toast(l.nome + ' movido para Abordado.', { label: 'Desfazer', run: () => this.chamar('/leads/' + l.id + '/desfazer', {}) });
    },

    async descartar(l) {
      if (!l || !(await this.chamar('/leads/' + l.id + '/descartar', {}))) return;
      if (this.ficha?.id === l.id) this.fechar();
      window.toast('Lead descartado.', { label: 'Desfazer', run: () => this.chamar('/leads/' + l.id + '/desfazer', {}) });
    },

    async abrir(id) {
      this.aberta = true;
      this.ficha = null;
      this.aba = 'WhatsApp';
      document.body.classList.add('overflow-hidden');
      try {
        await this.pendenteGravacao;
        const ficha = await window.api('/leads/' + id);
        if (!this.aberta) return;
        this.ficha = ficha;
        this.$nextTick(() => this.$refs.fechar?.focus());
      } catch (e) {
        window.toast(e.message);
        this.fechar();
      }
    },
    fechar() {
      this.aberta = false;
      this.ficha = null;
      document.body.classList.remove('overflow-hidden');
    },

    async salvarMensagens(silencioso) {
      const e = this.ficha.estrategia;
      const ok = await this.chamar('/leads/' + this.ficha.id + '/mensagens', { whatsapp: e.whatsapp, email_assunto: e.email_assunto, email_corpo: e.email_corpo });
      if (ok && !silencioso) window.toast('Mensagens salvas.');
    },
    async salvarEtapa() {
      const id = this.ficha.id;
      const p = this.ficha.pipeline;
      if (await this.chamar('/leads/' + id + '/etapa', p)) {
        window.toast('Etapa e anotações salvas.');
        this.abrir(id);
      }
    },
    async naoContatar() {
      const id = this.ficha.id;
      if (!confirm('Não contatar ' + this.ficha.nome + '?\n\nE-mail, telefone e domínio vão para a lista de supressão, que não é apagada.')) return;
      if (await this.chamar('/leads/' + id + '/nao-contatar', {})) {
        this.fechar();
        window.toast('Incluído na lista de supressão.');
      }
    },

    /* Chamadas de IA: devolvem { estado, ... }. */
    async pedirIa(path, body) {
      try {
        const data = await window.api(path, body);
        this.d = data.estado;
        return data;
      } catch (e) {
        window.toast(Object.values(e.campos || {})[0] || e.message);
        return null;
      }
    },
    async recarregarFicha(id) {
      const ficha = await window.api('/leads/' + id);
      if (this.aberta && this.ficha?.id === id) this.ficha = ficha;
    },

    async gerarDm(id) {
      if (this.gerando !== null) return;
      this.gerando = id;
      if (!this.aberta) this.dmAberta = id;
      const data = await this.pedirIa('/leads/' + id + '/dm', {});
      this.gerando = null;
      if (!data) { if (this.dmAberta === id) this.dmAberta = null; return; }
      const lead = this.naFila(id);
      if (lead && !this.aberta) { this.dmAberta = id; lead.dm = data.dm; }
      if (this.ficha?.id === id) await this.recarregarFicha(id);
    },
    /* O link abre o perfil; aqui o texto é copiado e o clique registrado. */
    abrirDm(id, texto) {
      navigator.clipboard?.writeText(texto)
        .then(() => window.toast('Texto copiado. Cole na conversa do Instagram.'))
        .catch(() => window.toast('Não consegui copiar. Selecione o texto e copie à mão.'));
      this.chamar('/leads/' + id + '/dm-aberta', {});
    },

    async regerar(modo, oferta) {
      if (this.reescrevendo || (modo === 'oferta' && !oferta)) return;
      const id = this.ficha.id;
      this.reescrevendo = true;
      window.toast('Escrevendo uma nova versão…');
      /* Guarda o que está na tela, para a nova versão partir dele. */
      await this.salvarMensagens(true);
      const data = await this.pedirIa('/leads/' + id + '/regerar', { modo, oferta: oferta || '', sonnet: this.usarSonnet });
      this.reescrevendo = false;
      if (data) {
        await this.recarregarFicha(id);
        window.toast('Nova versão pronta.');
      }
    },
    async restaurar(versao) {
      const id = this.ficha.id;
      if (versao !== this.ficha.estrategia.versao && await this.pedirIa('/leads/' + id + '/versao', { versao })) {
        await this.recarregarFicha(id);
      }
    },
    async guardarExemplo() {
      await this.salvarMensagens(true);
      if (await this.pedirIa('/leads/' + this.ficha.id + '/exemplo', {})) window.toast('Exemplo salvo no playbook.');
    },

    atalho(ev) {
      if (ev.key === 'Escape') {
        if (this.menu !== null) this.menu = null;
        else if (this.aberta) this.fechar();
        return;
      }
      if (ev.ctrlKey || ev.metaKey || ev.altKey || /^(INPUT|TEXTAREA|SELECT)$/.test(ev.target.tagName)) return;
      const n = this.visiveis.length;
      if (!n) return;
      const k = ev.key.toLowerCase();
      if (k === 'j' || k === 'k') {
        this.foco = Math.min(n - 1, Math.max(0, this.foco + (k === 'j' ? 1 : -1)));
        const l = this.visiveis[this.foco];
        document.getElementById('card-' + l.id)?.scrollIntoView({ block: 'center', behavior: 'smooth' });
        if (this.aberta) this.abrir(l.id);
        return;
      }
      const l = this.aberta ? this.naFila(this.ficha?.id) : this.visiveis[this.foco];
      if (!l) return;
      if (k === 'w' && l.numero) {
        window.open(this.wa(l.numero, l.whatsapp), '_blank', 'noopener,noreferrer');
        this.abriu(l);
      } else if (k === 'd' && l.instagram) {
        this.gerarDm(l.id);
      } else if (k === 'enter' && ev.target === document.body && !this.aberta) {
        this.abrir(l.id);
      }
    },
  }));
});
