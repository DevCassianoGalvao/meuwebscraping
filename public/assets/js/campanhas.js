/* Tela Campanhas. */
document.addEventListener('alpine:init', () => {
  window.Alpine.data('campanhas', () => ({
    d: window.initialState(),
    form: null,
    confirmar: null,
    cidadeNova: '',
    erros: {},
    ocupado: false,
    opcoes: { coletar: true, lugares: 10, escritor: 'mcp' },
    acompanhando: false,
    falha: '',
    semana: [{ n: 1, nome: 'Seg' }, { n: 2, nome: 'Ter' }, { n: 3, nome: 'Qua' }, { n: 4, nome: 'Qui' }, { n: 5, nome: 'Sex' }],

    init() {
      this.acompanhar();
      setInterval(async () => {
        if (this.form || this.confirmar || this.acompanhando || document.hidden || !this.d.campanhas.some((c) => c.rodando)) return;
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
      return this.d.campanhas.filter((c) => c.ativa).reduce((s, c) => s
        + (c.fontes.includes('maps') ? c.dias.length * 4.4 * this.d.lugares_dia * this.d.usd_por_lugar : 0)
        + (c.fontes.includes('instagram_busca') ? 4.4 * this.d.perfis_busca * this.d.usd_por_busca_ig : 0), 0);
    },
    get custoDia() {
      const fontes = this.form ? this.form.fontes : [];
      return (fontes.includes('maps') ? this.d.lugares_dia * this.d.usd_por_lugar : 0)
        + (fontes.includes('instagram_busca') ? this.d.perfis_busca * this.d.usd_por_busca_ig / (this.form.dias.length || 1) : 0);
    },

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
      this.form = { id: 0, nome: '', termos: '', cidade: '', uf: 'RJ', bairros: '', playbook_id: 0, sem_site: false, so_celular: false, min_avaliacoes: 0, excluir: '', instagram_so_cidade: true, fontes: ['maps', 'instagram_busca', 'instagram', 'pagespeed'], cnae: '', nota_minima: 50, leads_por_dia: 30, dias: [1, 2, 3, 4, 5], ativa: true };
    },
    editar(c) {
      this.erros = {};
      this.form = { ...c, termos: c.termos.join(', '), bairros: c.bairros.map((b) => b.nome).join(', '), excluir: c.excluir.join(', '), dias: [...c.dias], fontes: [...c.fontes] };
    },
    marcarDia(n) {
      this.form.dias = this.form.dias.includes(n) ? this.form.dias.filter((d) => d !== n) : [...this.form.dias, n].sort();
    },
    async salvar() {
      const campos = ['id', 'nome', 'termos', 'cidade', 'uf', 'bairros', 'playbook_id', 'sem_site', 'so_celular', 'min_avaliacoes', 'excluir', 'instagram_so_cidade', 'fontes', 'cnae', 'nota_minima', 'leads_por_dia', 'dias', 'ativa'];
      if (await this.enviar('/campanhas', Object.fromEntries(campos.map((k) => [k, this.form[k]])))) this.form = null;
    },
    alternar(c) { this.enviar('/campanhas/' + c.id + '/status', { ativa: !c.ativa }); },
    /* Rodada forçada: a tela pede uma fatia do trabalho por vez. */
    usd3(v) { return 'US$ ' + v.toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 3 }); },
    podeColetar(c) { return c.rodando || c.plano.alvos.length > 0 || ['instagram_busca', 'tiktok', 'anuncios', 'cnpj'].some((f) => c.fontes.includes(f)); },
    nomesFontes(c) {
      const nomes = { maps: 'Google Maps', instagram_busca: 'busca no Instagram', instagram: 'lê o Instagram', pagespeed: 'PageSpeed', tiktok: 'TikTok', anuncios: 'anúncios da Meta', cnpj: 'CNPJ novos' };
      return c.fontes.map((f) => nomes[f]);
    },
    nomeBusca(b) {
      if (b.tipo === 'instagram') return 'Instagram: busca';
      if (b.tipo === 'instagram_perfil') return 'Instagram: perfis';
      if (b.tipo === 'tiktok') return 'TikTok';
      if (b.tipo === 'anuncios') return 'Anúncios da Meta';
      if (b.tipo === 'cnpj') return 'CNPJ novos';
      return b.bairro || 'cidade toda';
    },
    custoRodada(c) {
      const n = this.opcoes.lugares || 0;
      const maps = c.plano.alvos.length ? n * this.d.usd_por_lugar : 0;
      const busca = c.fontes.includes('instagram_busca') ? Math.min(n, this.d.perfis_busca) * this.d.usd_por_busca_ig : 0;
      const extras = ['tiktok', 'anuncios', 'cnpj'].filter((f) => c.fontes.includes(f) && (f !== 'cnpj' || c.cnae))
        .reduce((s, f) => { const p = this.d.opcionais.precos[f]; return s + Math.min(n, this.d.opcionais.por_rodada[f]) * p.por_resultado + (p.por_execucao || 0); }, 0);
      return maps + busca + extras;
    },
    detalheRodada(c) {
      const partes = [];
      if (c.plano.alvos.length) partes.push('até ' + this.opcoes.lugares + ' lugares no Maps');
      if (c.fontes.includes('instagram_busca')) partes.push('até ' + Math.min(this.opcoes.lugares || 0, this.d.perfis_busca) + ' perfis na busca do Instagram');
      if (c.fontes.includes('tiktok')) partes.push('até ' + Math.min(this.opcoes.lugares || 0, this.d.opcionais.por_rodada.tiktok) + ' vídeos do TikTok');
      if (c.fontes.includes('anuncios')) partes.push('até ' + Math.min(this.opcoes.lugares || 0, this.d.opcionais.por_rodada.anuncios) + ' anúncios da Meta');
      if (c.fontes.includes('cnpj') && c.cnae) partes.push('até ' + Math.min(this.opcoes.lugares || 0, this.d.opcionais.por_rodada.cnpj) + ' CNPJs novos');
      if (c.fontes.includes('instagram') && c.plano.alvos.length) partes.push('perfis dos leads do Maps à parte (grátis pela Meta, ou ≈ ' + this.usd3(this.d.usd_por_perfil_ig) + ' cada)');
      return partes.join('; ') + '.';
    },
    fonte(nome) {
      this.form.fontes = this.form.fontes.includes(nome) ? this.form.fontes.filter((f) => f !== nome) : [...this.form.fontes, nome];
    },
    abrirRodada(c) {
      this.erros = {};
      this.opcoes = { coletar: this.podeColetar(c), lugares: Math.min(10, this.d.lugares_dia), escritor: this.d.escritor_padrao };
      this.confirmar = { tipo: 'rodar', c };
    },
    async rodar() {
      const id = this.confirmar.c.id;
      if (await this.enviar('/campanhas/' + id + '/rodar', { ...this.opcoes })) {
        this.confirmar = null;
        window.scrollTo({ top: 0, behavior: 'smooth' });
        this.acompanhar();
      }
    },
    async acompanhar() {
      if (this.acompanhando) return;
      this.acompanhando = true;
      this.falha = '';
      let erros = 0;
      while (this.d.rodada && this.d.rodada.fase !== 'concluida' && erros < 5) {
        try {
          const data = await window.api('/campanhas/rodada/passo', {});
          if (!this.d.rodada) break; // fechada enquanto esperava
          this.d = data;
          erros = 0;
          this.falha = '';
        } catch (e) {
          erros++;
          this.falha = e.message + (erros < 5 ? ' Tentando de novo.' : ' Recarregue a página para continuar.');
        }
        await new Promise((r) => setTimeout(r, 4000));
      }
      this.acompanhando = false;
    },
    async fecharRodada() {
      const rodada = this.d.rodada;
      if (rodada && rodada.fase !== 'concluida' && !confirm('Parar de acompanhar? A coleta continua pelo cron, mas a fila não será montada agora.')) return;
      this.d.rodada = null;
      await this.enviar('/campanhas/rodada/fechar', {});
    },
    tituloRodada() {
      const r = this.d.rodada;
      const fase = { coletando: 'Coletando', escrevendo: 'Escrevendo as mensagens', concluida: 'Rodada concluída' }[r.fase];
      return fase + ': ' + r.nome;
    },
    situacao(b) {
      const nomes = { pendente: 'na fila', coletando: 'coletando', importando: 'importando', pronto: 'pronta', falhou: 'falhou', bloqueada: 'bloqueada pelo teto' };
      return (nomes[b.status] || b.status) + (b.status === 'pronto' && b.itens !== null ? ' (' + b.itens + ')' : '');
    },
    etapa(tipo) {
      return { 'enrich.cnpj': 'Dados do CNPJ', 'enrich.pagespeed': 'PageSpeed', 'instagram.batch': 'Instagram', 'enrich.instagram': 'Instagram', 'apify.start': 'Início da busca', 'apify.poll': 'Consulta da busca', 'apify.import': 'Importação', 'enrich.contacts': 'Contatos do site', diagnose: 'Avaliação', 'ai.strategy': 'Mensagem' }[tipo] || tipo;
    },
    andamento() {
      const r = this.d.rodada;
      if (r.ocupado) return 'O cron está processando agora; sigo acompanhando.';
      return r.fase === 'escrevendo' ? r.sem_mensagem + ' mensagem(ns) por escrever.' : 'A busca na Apify leva de 1 a alguns minutos. ' + r.pendentes + ' tarefa(s) na fila.';
    },
    resultado() {
      const r = this.d.rodada;
      if (r.na_fila === 0) {
        if (r.empresas === 0) {
          return r.erros.length || r.buscas.some((b) => b.status !== 'pronto') ? 'A busca não trouxe empresas. Veja o erro abaixo.' : 'A busca não encontrou empresas com esses termos nesse local.';
        }
        return r.com_nota === 0 ? 'Nenhum lead entrou: nenhuma empresa atingiu a nota mínima. Veja os erros abaixo ou baixe a nota da campanha.'
          : 'Nenhum lead entrou: os filtros barraram todos, ou eles já passaram pela fila.';
      }
      const entrou = r.entraram + ' lead(s) entraram agora; ' + r.na_fila + ' na fila de hoje.';
      if (r.escritor === 'mcp' && r.sem_mensagem > 0) return entrou + ' Agora peça no Claude: "escreva as mensagens da fila de hoje".';
      return entrou;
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
