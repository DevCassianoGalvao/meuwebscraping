/* Pipeline: quadro do funil, resultados (Chart.js só aqui) e e-mails. A ficha vem de ficha.js. */
document.addEventListener('alpine:init', () => {
  let chart = null;

  window.Alpine.data('pipeline', () => ({
    ...window.fichaMixin(),
    d: window.initialState(),
    aba2: 'quadro',
    arrastando: null,
    sobre: null,
    aprovarSel: [],
    ocupado: false,
    colunas: window.ETAPAS.filter((e) => e[0] !== 'novo'),

    aplicar() { this.carregar(); },

    get resumo() {
      const c = this.d.contagem;
      const ativos = ['abordado', 'respondeu', 'reuniao', 'proposta'].reduce((s, k) => s + (c[k] || 0), 0);
      return ativos + ' em andamento · ' + (c.ganho || 0) + ' ganho(s) · ' + (c.perdido || 0) + ' perdido(s)';
    },
    nomeCanal(r) { return { whatsapp: 'WhatsApp', email: 'E-mail', instagram_dm: 'DM do Instagram' }[r] || r; },

    async carregar() {
      try {
        this.d = await window.api('/pipeline/estado?recorte=' + this.d.recorte + '&dias=' + this.d.dias);
        if (this.aba2 === 'resultados') this.$nextTick(() => this.grafico());
      } catch (e) {
        window.toast(e.message);
      }
    },

    async soltar(etapa) {
      const id = this.arrastando;
      this.sobre = null;
      this.arrastando = null;
      if (id !== null) await this.mover(id, etapa);
    },
    async mover(id, etapa) {
      const atual = this.colunas.find((col) => this.d.quadro[col[0]].some((c) => c.id === id));
      if (!atual || atual[0] === etapa) return;
      // Move na tela na hora; o servidor confirma.
      const card = this.d.quadro[atual[0]].find((c) => c.id === id);
      this.d.quadro[atual[0]] = this.d.quadro[atual[0]].filter((c) => c.id !== id);
      this.d.quadro[etapa] = [card, ...this.d.quadro[etapa]];
      try {
        await window.api('/pipeline/mover', { id, etapa });
        window.toast(card.nome + ' → ' + this.etapa(etapa));
      } catch (e) {
        window.toast(e.message);
      }
      this.carregar();
    },

    async aprovar() {
      if (!confirm('Aprovar ' + this.aprovarSel.length + ' e-mail(s)? Eles saem na próxima janela de envio.')) return;
      this.ocupado = true;
      try {
        const r = await window.api('/pipeline/emails/aprovar', { ids: this.aprovarSel });
        window.toast(r.mensagem);
        this.aprovarSel = [];
        await this.carregar();
      } catch (e) {
        window.toast(e.message);
      } finally {
        this.ocupado = false;
      }
    },

    grafico() {
      const canvas = this.$refs.grafico;
      if (!canvas || !window.Chart || !this.d.metricas.length) return;
      const css = getComputedStyle(document.documentElement);
      const cor = (nome, reserva) => css.getPropertyValue(nome).trim() || reserva;
      const dados = this.d.metricas.slice(0, 12);
      const rotulo = (m) => this.d.recorte === 'sinal' ? this.sinal(m.recorte) : this.nomeCanal(m.recorte);
      chart?.destroy();
      chart = new window.Chart(canvas, {
        type: 'bar',
        data: {
          labels: dados.map(rotulo),
          datasets: [{ label: 'Taxa de resposta (%)', data: dados.map((m) => m.taxa_resposta), backgroundColor: cor('--color-accent', '#8b5cf6'), borderRadius: 6 }],
        },
        options: {
          indexAxis: 'y',
          maintainAspectRatio: false,
          plugins: {
            legend: { display: false },
            tooltip: { callbacks: { label: (c) => c.raw + '% · ' + dados[c.dataIndex].responderam + ' de ' + dados[c.dataIndex].abordados } },
          },
          scales: {
            x: { beginAtZero: true, suggestedMax: 30, ticks: { color: cor('--color-muted', '#999'), callback: (v) => v + '%' }, grid: { color: 'rgba(255,255,255,.06)' } },
            y: { ticks: { color: cor('--color-txt', '#eee') }, grid: { display: false } },
          },
        },
      });
    },
  }));
});
