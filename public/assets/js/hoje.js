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

    init() {
      // Enquanto coleta, atualiza sozinho (sem atrapalhar quem está editando).
      setInterval(() => {
        if (this.d.coletando && !this.aberta && this.previa === null && !document.hidden) this.atualizar();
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
        { rotulo: 'Gasto do mês', valor: 'US$ ' + i.gasto_apify.toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 }), extra: 'Apify', icone: 'target' },
      ];
    },

    corFaixa(f) { return f === 'A' ? 'badge-ok' : f === 'B' ? 'badge-warn' : 'badge-off'; },
    sinal(c) { return SINAIS[c] || c; },
    nota(v) { return v.toLocaleString('pt-BR', { minimumFractionDigits: 1 }); },
    palavras(t) { return (t || '').trim() ? t.trim().split(/\s+/).length : 0; },
    dataHora(t) { return t.slice(8, 10) + '/' + t.slice(5, 7) + ' ' + t.slice(11, 16); },
    wa(numero, texto) { return 'https://wa.me/' + numero + (texto ? '?text=' + encodeURIComponent(texto) : ''); },
    naFila(id) { return this.d.leads.find((l) => l.id === id) || null; },
    descrever(h) {
      const nomes = { whatsapp_aberto: 'WhatsApp aberto', enviei: 'Mensagem enviada por WhatsApp', descartado: 'Descartado', desfeito: 'Ação desfeita', respondeu: 'Respondeu', nao_contatar: 'Marcado como não contatar' };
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
      } else if (k === 'enter' && ev.target === document.body && !this.aberta) {
        this.abrir(l.id);
      }
    },
  }));
});
