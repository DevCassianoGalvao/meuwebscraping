/* Fila do dia. Nada é enviado por aqui: o WhatsApp abre com o texto e você envia. A ficha vem de ficha.js. */
document.addEventListener('alpine:init', () => {
  window.Alpine.data('hoje', () => ({
    ...window.fichaMixin(),
    d: window.initialState(),
    limite: 30,
    foco: -1,
    menu: null,
    previa: null,
    saindo: null,
    abaFila: 'fila',
    filtroEscrita: 'todos',
    opcoesEscrita: [['todos', 'Todos'], ['template', 'Falta o Claude'], ['sem', 'Sem mensagem'], ['mcp', 'Escritos pelo Claude'], ['api', 'Pela API']],

    init() {
      // Enquanto coleta, atualiza sozinho (sem atrapalhar quem está editando).
      setInterval(() => {
        if ((this.d.coletando || this.d.escrevendo) && !this.aberta && this.previa === null && !document.hidden) this.atualizar();
      }, 20000);
    },

    aplicar(data) { if (data && data.leads) this.d = data; },
    naFila(id) { return this.d.leads.find((l) => l.id === id) || null; },

    get filtrados() {
      const f = this.filtroEscrita;
      return f === 'todos' ? this.d.leads : this.d.leads.filter((l) => (l.escrita_por || 'sem') === f);
    },
    get visiveis() { return this.filtrados.slice(0, this.limite); },
    contarEscrita(f) { return f === 'todos' ? this.d.leads.length : this.d.leads.filter((l) => (l.escrita_por || 'sem') === f).length; },
    nomeEscrita(p) { return { mcp: 'Claude', api: 'API', template: 'Texto do modelo' }[p] || 'Sem mensagem'; },
    get saudacao() {
      const h = new Date().getHours();
      return (h < 12 ? 'Bom dia' : h < 18 ? 'Boa tarde' : 'Boa noite') + (this.d.nome ? ', ' + this.d.nome : '');
    },
    get subtitulo() {
      const n = this.d.leads.length;
      const parte = n === 0 ? 'Nada na fila' : n === 1 ? '1 lead pronto' : n + ' leads prontos';
      const f = this.d.followups.length;
      return parte + (f ? ' · ' + f + ' follow-up(s)' : '') + (this.d.campanhas_hoje.length ? ' · ' + this.d.campanhas_hoje.join(', ') : '');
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

    /* Follow-ups: o texto já vem pronto; você envia e marca. */
    async followupEnviado(f) {
      if (await this.chamar('/leads/' + f.id + '/followup', { dia: f.dia, canal: f.canal })) {
        window.toast('Follow-up registrado.');
      }
    },
    async followupPular(f) {
      if (await this.chamar('/leads/' + f.id + '/followup/pular', { dia: f.dia })) window.toast('Follow-up pulado.');
    },
    async followupGmail(f) {
      const aba = window.open('about:blank', '_blank');
      try {
        const data = await window.api('/leads/' + f.id + '/email/gmail', { followup: f.dia });
        if (aba) aba.location = data.url; else window.location.assign(data.url);
        f.aberto = true;
      } catch (e) {
        aba?.close();
        window.toast(Object.values(e.campos || {})[0] || e.message);
      }
    },
    async followupAprovar(f) {
      if (await this.chamar('/leads/' + f.id + '/email/aprovar', { followup: f.dia })) window.toast('Follow-up aprovado. Sai na próxima janela de envio.');
    },

    /* Cartão: e-mail pelo Gmail ou pela fila, conforme Configurações. */
    async emailCartao(l) {
      await this.abrir(l.id);
      this.aba = 'E-mail';
      this.$nextTick(() => document.getElementById('ficha-mensagens')?.scrollIntoView({ block: 'start' }));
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
