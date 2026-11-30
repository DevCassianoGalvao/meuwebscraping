/* Tela Campanhas. */
document.addEventListener('alpine:init', () => {
  window.Alpine.data('campanhas', () => ({
    d: window.initialState(),
    form: null,
    confirmar: null,
    cidadeNova: '',
    erros: {},
    ocupado: false,
    semana: [{ n: 1, nome: 'Seg' }, { n: 2, nome: 'Ter' }, { n: 3, nome: 'Qua' }, { n: 4, nome: 'Qui' }, { n: 5, nome: 'Sex' }],

    init() {
      setInterval(async () => {
        if (this.form || this.confirmar || document.hidden || !this.d.campanhas.some((c) => c.rodando)) return;
        try { this.d = await window.api('/campanhas/estado'); } catch (e) { /* tenta depois */ }
      }, 15000);
    },

    usd(v) { return 'US$ ' + v.toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); },
    dia(t) { return t.slice(8, 10) + '/' + t.slice(5, 7); },
    doDia(n) { return this.d.campanhas.filter((c) => c.ativa && c.dias.includes(n)).map((c) => c.nome).join(', '); },
    alvos(c) { return c.plano.alvos.filter(Boolean).join(', '); },
    filtros(c) {
      return [c.sem_site && 'sem site ou site fraco', c.so_celular && 'só com celular', c.min_avaliacoes > 0 && c.min_avaliacoes + '+ avaliações', c.excluir.length && 'sem ' + c.excluir.join(', ')].filter(Boolean);
    },
    /* Estimativa mensal das campanhas ativas, no preço por lugar. */
    get mensal() {
      return this.d.campanhas.filter((c) => c.ativa).reduce((s, c) => s + c.dias.length * 4.4 * this.d.lugares_dia * this.d.usd_por_lugar, 0);
    },
    get custoDia() { return this.d.lugares_dia * this.d.usd_por_lugar; },

    async enviar(path, body) {
      this.ocupado = true;
      this.erros = {};
      try {
        const data = await window.api(path, body);
        this.d = data;
        window.toast(data.mensagem);
        return true;
      } catch (e) {
        this.erros = e.campos || {};
        window.toast(e.campos?.teto || e.campos?.id || (Object.keys(this.erros).length ? 'Confira os campos marcados.' : e.message));
        return false;
      } finally {
        this.ocupado = false;
      }
    },

    novo() {
      this.erros = {};
      this.form = { id: 0, nome: '', termos: '', cidade: '', uf: 'RJ', bairros: '', playbook_id: 0, sem_site: false, so_celular: false, min_avaliacoes: 0, excluir: '', nota_minima: 50, leads_por_dia: 30, dias: [1, 2, 3, 4, 5], ativa: true };
    },
    editar(c) {
      this.erros = {};
      this.form = { ...c, termos: c.termos.join(', '), bairros: c.bairros.map((b) => b.nome).join(', '), excluir: c.excluir.join(', '), dias: [...c.dias] };
    },
    marcarDia(n) {
      this.form.dias = this.form.dias.includes(n) ? this.form.dias.filter((d) => d !== n) : [...this.form.dias, n].sort();
    },
    async salvar() {
      const campos = ['id', 'nome', 'termos', 'cidade', 'uf', 'bairros', 'playbook_id', 'sem_site', 'so_celular', 'min_avaliacoes', 'excluir', 'nota_minima', 'leads_por_dia', 'dias', 'ativa'];
      if (await this.enviar('/campanhas', Object.fromEntries(campos.map((k) => [k, this.form[k]])))) this.form = null;
    },
    alternar(c) { this.enviar('/campanhas/' + c.id + '/status', { ativa: !c.ativa }); },
    async rodar() {
      const id = this.confirmar.c.id;
      await this.enviar('/campanhas/' + id + '/rodar', {});
      this.confirmar = null;
    },
    async duplicar() {
      if (await this.enviar('/campanhas/' + this.confirmar.c.id + '/duplicar', { cidade: this.cidadeNova })) this.confirmar = null;
    },
    recomecar(c) {
      if (confirm('Buscar de novo os mesmos bairros? A Apify cobra por lugar, inclusive os repetidos.')) {
        this.enviar('/campanhas/' + c.id + '/recomecar', {});
      }
    },
  }));
});
