/* Dados e comportamento de exemplo da tela Campanhas. */
document.addEventListener('alpine:init', () => {
  const varridos = (nomes, n) => nomes.map((b, i) => [b, i < n]);

  window.Alpine.data('campanhas', () => ({
    estado: 'pronto',
    form: null,
    confirmar: null,
    cidadeNova: '',
    playbooks: window.PLAYBOOKS,
    fmt: window.fmt,
    semana: [{ n: 1, nome: 'Seg' }, { n: 2, nome: 'Ter' }, { n: 3, nome: 'Qua' }, { n: 4, nome: 'Qui' }, { n: 5, nome: 'Sex' }],
    lista: [
      { id: 1, nome: 'Dentistas em Nova Friburgo', termos: ['dentista', 'clínica odontológica'], cidade: 'Nova Friburgo', uf: 'RJ', playbook: 'Saúde e bem-estar', porDia: 30, notaMin: 50, dias: [1, 4], ativa: true, rodando: false, semSite: true, soCelular: false, minAval: 5, excluir: 'OdontoCompany', filtros: ['sem site ou site fraco', '5+ avaliações', 'sem franquias'], bairros: varridos(['Centro', 'Olaria', 'Cônego', 'Vilage', 'Conselheiro Paulino', 'Duas Pedras', 'Cascatinha', 'Braunes'], 5), rendimento: 'última rodada: 22 novos', aviso: '' },
      { id: 2, nome: 'Advogados em Nova Friburgo', termos: ['advogado', 'escritório de advocacia'], cidade: 'Nova Friburgo', uf: 'RJ', playbook: 'Profissionais liberais', porDia: 20, notaMin: 50, dias: [2], ativa: true, rodando: false, semSite: true, soCelular: true, minAval: 0, excluir: '', filtros: ['sem site ou site fraco', 'só com celular'], bairros: varridos(['Centro', 'Olaria', 'Cônego', 'Vilage'], 3), rendimento: 'última rodada: 4 novos', aviso: 'Poucos leads novos. Sugestão: bairro Cordoeira, ou a cidade vizinha Bom Jardim.' },
      { id: 3, nome: 'Restaurantes em Teresópolis', termos: ['restaurante', 'confeitaria'], cidade: 'Teresópolis', uf: 'RJ', playbook: 'Alimentação', porDia: 30, notaMin: 55, dias: [3, 5], ativa: false, rodando: false, semSite: false, soCelular: false, minAval: 20, excluir: 'McDonald’s, Bob’s', filtros: ['20+ avaliações', 'sem redes'], bairros: varridos(['Várzea', 'Alto', 'Agriões', 'Tijuca', 'São Pedro'], 0), rendimento: 'nunca rodou', aviso: '' },
    ],

    lugares(c) { return Math.max(20, (Number(c.porDia) || 0) * 2); },
    custo(c) { return this.lugares(c) / 1000 * 1.5; },
    doDia(n) { return this.lista.filter((c) => c.ativa && c.dias.includes(n)).map((c) => c.nome.split(' ')[0]).join(', '); },

    alternar(c) {
      c.ativa = !c.ativa;
      window.toast(c.nome + (c.ativa ? ' ativada.' : ' pausada.'));
    },
    sugerido(c) {
      c.bairros.push(['Cordoeira', false]);
      c.aviso = '';
      window.toast('Cordoeira adicionado à campanha.');
    },
    novo() {
      this.form = { id: null, nome: '', termosTexto: '', cidade: 'Nova Friburgo', uf: 'RJ', bairrosTexto: '', playbook: 'Saúde e bem-estar', semSite: true, soCelular: false, minAval: 0, excluir: '', notaMin: 50, porDia: 30, dias: [1, 2, 3, 4, 5], ativa: true };
    },
    editar(c) {
      this.form = { ...c, dias: [...c.dias], termosTexto: c.termos.join(', '), bairrosTexto: c.bairros.map((b) => b[0]).join(', ') };
    },
    dia(n) {
      this.form.dias = this.form.dias.includes(n) ? this.form.dias.filter((d) => d !== n) : [...this.form.dias, n].sort();
    },
    salvar() {
      const f = this.form;
      if (!f.dias.length) { window.toast('Escolha ao menos um dia da semana.'); return; }
      const lista = (t) => t.split(',').map((s) => s.trim()).filter(Boolean);
      const antiga = this.lista.find((c) => c.id === f.id);
      const ja = new Map((antiga?.bairros || []).map((b) => [b[0], b[1]]));
      const filtros = [f.semSite && 'sem site ou site fraco', f.soCelular && 'só com celular', f.minAval > 0 && f.minAval + '+ avaliações', f.excluir && 'nomes excluídos'].filter(Boolean);
      const dados = { ...f, uf: f.uf.toUpperCase(), termos: lista(f.termosTexto), bairros: lista(f.bairrosTexto).map((b) => [b, ja.get(b) || false]), filtros };
      if (antiga) Object.assign(antiga, dados);
      else this.lista.push({ ...dados, id: Date.now(), rodando: false, rendimento: 'nunca rodou', aviso: '' });
      this.form = null;
      this.estado = 'pronto';
      window.toast('Campanha salva.');
    },
    rodar() {
      const c = this.confirmar.c;
      this.confirmar = null;
      c.rodando = true;
      window.toast('Coleta enfileirada.');
      setTimeout(() => { c.rodando = false; c.rendimento = 'última rodada: 17 novos'; }, 4000);
    },
    duplicar() {
      const c = this.confirmar.c;
      this.lista.push({ ...c, id: Date.now(), nome: c.nome.replace(c.cidade, this.cidadeNova), cidade: this.cidadeNova, ativa: false, rodando: false, dias: [...c.dias], bairros: [], rendimento: 'nunca rodou', aviso: '' });
      this.confirmar = null;
      window.toast('Campanha duplicada, pausada. Adicione os bairros.');
    },
  }));
});
