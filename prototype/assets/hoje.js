/* Comportamento de exemplo da tela Hoje. Nada é enviado: os botões só simulam. */
document.addEventListener('alpine:init', () => {
  window.Alpine.data('hoje', () => ({
    leads: window.LEADS,
    estado: 'pronto',
    meta: 30,
    abordados: 8,
    dms: 2,
    foco: -1,
    menu: null,
    previa: null,
    dmAberta: null,
    gerando: null,
    saindo: null,
    aberto: null,
    aba: 'WhatsApp',
    abas: ['WhatsApp', 'E-mail', 'DM', 'Follow-ups'],
    naoContatar: null,
    removidos: [],
    fmt: window.fmt,

    init() {
      // Permite abrir direto uma ficha: hoje.html#lead-1
      const id = Number((location.hash.match(/^#lead-(\d+)$/) || [])[1]);
      const lead = this.leads.find((l) => l.id === id);
      if (lead) this.abrir(lead);
    },

    get fila() {
      return this.leads
        .filter((l) => !this.removidos.includes(l.id))
        .sort((a, b) => (b.pendente - a.pendente) || (b.total - a.total));
    },
    get subtitulo() {
      if (this.estado === 'coletando') return 'Coleta em andamento · Dentistas em Nova Friburgo';
      if (this.estado === 'vazio') return 'Nada na fila por enquanto';
      const restam = Math.max(0, this.meta - this.abordados);
      return restam + ' leads prontos · Dentistas em Nova Friburgo';
    },
    get indicadores() {
      return [
        { rotulo: 'Leads hoje', valor: this.estado === 'pronto' ? 30 : 0, extra: '11 na faixa A', icone: 'users' },
        { rotulo: 'Abordados', valor: this.abordados, extra: 'WhatsApp e e-mail', icone: 'send' },
        { rotulo: 'Respostas', valor: 3, extra: 'nos últimos 7 dias', icone: 'message-circle' },
        { rotulo: 'Gasto do mês', valor: window.fmt.usd(2.69), extra: 'Apify 2,31 · IA 0,38', icone: 'target' },
      ];
    },

    corFaixa(f) { return f === 'A' ? 'badge-ok' : f === 'B' ? 'badge-warn' : 'badge-off'; },
    incerto(l) { return /^\(\d{2}\) [2-5]/.test(l.telefone); },

    abrir(l) {
      this.menu = null;
      this.aberto = l;
      this.aba = 'WhatsApp';
      this.$nextTick(() => setTimeout(() => this.$refs.fechar?.focus(), 60));
    },
    fechar() { this.aberto = null; },

    whatsapp(l) {
      l.whatsAberto = true;
      const numero = '55' + l.telefone.replace(/\D/g, '');
      window.toast('Protótipo: abriria wa.me/' + numero + ' com a mensagem pronta.');
    },
    enviei(l) {
      this.saindo = l.id;
      setTimeout(() => {
        this.removidos.push(l.id);
        this.abordados++;
        this.saindo = null;
        if (this.aberto?.id === l.id) this.fechar();
        window.toast(l.nome + ' movido para Abordado.', {
          label: 'Desfazer',
          run: () => { this.removidos = this.removidos.filter((i) => i !== l.id); this.abordados--; },
        });
      }, 280);
    },
    aprovarEmail(l) {
      if (!l.email || l.emailAprovado) return;
      l.emailAprovado = true;
      window.toast('E-mail aprovado. Sai entre 14h e 18h.', { label: 'Desfazer', run: () => { l.emailAprovado = false; } });
    },
    descartar(l) {
      this.menu = null;
      this.removidos.push(l.id);
      if (this.aberto?.id === l.id) this.fechar();
      window.toast('Lead descartado.', { label: 'Desfazer', run: () => { this.removidos = this.removidos.filter((i) => i !== l.id); } });
    },
    suprimir() {
      const l = this.naoContatar;
      this.naoContatar = null;
      this.removidos.push(l.id);
      this.fechar();
      window.toast('Incluído na lista de supressão.');
    },

    gerarDm(l) {
      if (!l.instagram) { window.toast('Este lead não tem Instagram.'); return; }
      this.menu = null;
      this.dmAberta = l.id;
      this.gerando = l.id;
      setTimeout(() => {
        l.dm = 'Oi! Vi o perfil de vocês e as avaliações no Google, trabalho bonito. Faço site e criativos para negócios daqui. Posso te mandar 2 exemplos?';
        this.gerando = null;
      }, 1200);
    },
    abrirDm(l) {
      navigator.clipboard?.writeText(l.dm).catch(() => {});
      this.dms++;
      window.toast('Texto copiado. Abriria instagram.com/' + l.instagram + '.');
    },
    regerar(como) {
      window.toast(como + ': no sistema, gera e salva uma nova versão.');
    },

    atalho(ev) {
      if (ev.key === 'Escape') {
        if (this.naoContatar) this.naoContatar = null;
        else if (this.menu) this.menu = null;
        else this.fechar();
        return;
      }
      if (ev.ctrlKey || ev.metaKey || ev.altKey || /^(INPUT|TEXTAREA|SELECT)$/.test(ev.target.tagName)) return;
      if (this.estado !== 'pronto' || this.naoContatar) return;

      const k = ev.key.toLowerCase();
      const n = this.fila.length;
      if (!n) return;
      if (k === 'j' || k === 'k') {
        this.foco = Math.min(n - 1, Math.max(0, this.foco + (k === 'j' ? 1 : -1)));
        const l = this.fila[this.foco];
        document.getElementById('card-' + l.id)?.scrollIntoView({ block: 'center', behavior: 'smooth' });
        if (this.aberto) this.abrir(l);
        return;
      }
      const l = this.aberto || this.fila[this.foco];
      if (!l) return;
      if (k === 'w') this.whatsapp(l);
      else if (k === 'e') this.aprovarEmail(l);
      else if (k === 'd') this.gerarDm(l);
      else if (k === 'enter' && ev.target === document.body) this.abrir(l);
    },
  }));
});
