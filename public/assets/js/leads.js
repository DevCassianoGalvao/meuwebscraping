/* Tela Leads: a base toda, com filtros no servidor e ações em lote. A ficha vem de ficha.js. */
document.addEventListener('alpine:init', () => {
  const VAZIO = { texto: '', campanha: '', cidade: '', sinal: '', faixa: '', situacao: '', etapa: '', fonte: '', canal: '', nicho: '', bairro: '', nota_min: '', dias: '' };

  window.Alpine.data('leads', () => ({
    ...window.fichaMixin(),
    d: window.initialState(),
    lista: window.initialState().lista,
    f: { ...VAZIO },
    ordem: 'nota',
    selecionados: [],
    carregando: false,
    ocupado: false,
    avancado: false,
    sinais: window.SINAIS,
    pedido: 0,

    /* Depois de uma ação na ficha, a lista é recarregada. */
    aplicar() { this.buscar(this.lista.pagina, true); },

    get filtrosAtivos() { return Object.values(this.f).some((v) => v !== ''); },
    get todosMarcados() { return this.lista.itens.length > 0 && this.lista.itens.every((l) => this.selecionados.includes(l.id)); },

    consulta(pagina) {
      const p = new URLSearchParams();
      Object.entries(this.f).forEach(([k, v]) => { if (v !== '') p.set(k, v); });
      p.set('ordem', this.ordem);
      if (pagina) p.set('pagina', pagina);
      return p.toString();
    },
    exportar() {
      return document.querySelector('meta[name="base-path"]').content + '/leads/exportar?' + this.consulta();
    },
    async buscar(pagina, silencioso) {
      const n = ++this.pedido;
      if (!silencioso) this.carregando = true;
      try {
        const lista = await window.api('/leads/lista?' + this.consulta(pagina));
        if (n === this.pedido) this.lista = lista;
      } catch (e) {
        window.toast(e.message);
      } finally {
        if (n === this.pedido) this.carregando = false;
      }
    },
    limpar() { this.f = { ...VAZIO }; this.ordem = 'nota'; this.buscar(1); },

    marcar(id) {
      this.selecionados = this.selecionados.includes(id) ? this.selecionados.filter((x) => x !== id) : [...this.selecionados, id];
    },
    marcarTodos(sim) {
      const ids = this.lista.itens.map((l) => l.id);
      this.selecionados = sim ? [...new Set([...this.selecionados, ...ids])] : this.selecionados.filter((x) => !ids.includes(x));
    },
    async lote(acao) {
      const avisos = {
        encerrar: 'Encerrar ' + this.selecionados.length + ' contato(s)? Vão para Perdido e não aparecem mais em follow-ups.',
        descartar: 'Descartar ' + this.selecionados.length + ' lead(s)? Eles não entram mais na fila.',
        api: 'Escrever ' + this.selecionados.length + ' mensagem(ns) pela API? É pago por uso.',
      };
      if (avisos[acao] && !confirm(avisos[acao])) return;
      this.ocupado = true;
      if (acao === 'api' || acao === 'modelo') window.toast('Escrevendo… pode levar alguns segundos.');
      try {
        const r = await window.api('/leads/lote', { acao, ids: this.selecionados.slice(0, 100) });
        window.toast(r.mensagem);
        this.selecionados = [];
        await this.buscar(this.lista.pagina, true);
      } catch (e) {
        window.toast(e.message);
      } finally {
        this.ocupado = false;
      }
    },
  }));
});
