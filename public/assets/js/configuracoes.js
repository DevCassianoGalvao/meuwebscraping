/* Cartões (usados também no assistente), Playbooks e Supressão. */
(function () {
  /** Lógica dos cartões: preencher, salvar e testar. */
  window.cardsMixin = (state) => ({
    cartoes: state.cartoes,
    erros: {},
    ocupado: null,
    resultados: {},
    status: {
      ok: ['Conectado', 'badge-ok', 'circle-check'],
      erro: ['Com erro', 'badge-danger', 'circle-x'],
      pendente: ['Não testado', 'badge-warn', 'circle-dashed'],
      vazio: ['Não configurado', 'badge-off', 'circle-dashed'],
    },

    cartao(id) { return this.cartoes.find((c) => c.id === id); },
    resultado(c) { return this.resultados[c.id] ?? c.teste; },

    /* Atualiza situação sem perder o que está digitado nos outros cartões. */
    atualizar(novos, salvo) {
      novos.forEach((novo) => {
        const atual = this.cartao(novo.id);
        atual.status = novo.status;
        atual.resumo = novo.resumo;
        atual.teste = novo.teste;
        if (novo.id === salvo) {
          atual.campos = novo.campos.map((f) => ({ ...f, trocando: false }));
        }
      });
    },

    valores(c, nomes) {
      return Object.fromEntries(c.campos
        .filter((f) => !nomes || nomes.includes(f.nome))
        .map((f) => [f.nome, f.tipo === 'switch' ? (f.valor === '1' ? '1' : '0') : f.valor]));
    },

    async gravar(c, nomes) {
      this.erros = {};
      const data = await window.api('/configuracoes/cartoes/' + c.id, { campos: this.valores(c, nomes) });
      delete this.resultados[c.id];
      this.atualizar(data.cartoes, c.id);
    },

    async salvar(c, nomes) {
      this.ocupado = c.id + ':salvar';
      try {
        await this.gravar(c, nomes);
        window.toast(c.nome + ': salvo.');
        return true;
      } catch (e) {
        this.erros = e.campos || {};
        window.toast(e.message);
        return false;
      } finally {
        this.ocupado = null;
      }
    },

    /* Testar salva antes, para testar exatamente o que está na tela. */
    async testar(c, nomes) {
      this.ocupado = c.id + ':testar';
      try {
        await this.gravar(c, nomes);
        const data = await window.api('/configuracoes/cartoes/' + c.id + '/testar', {});
        this.resultados[c.id] = data.resultado;
        this.atualizar(data.cartoes);
      } catch (e) {
        this.erros = e.campos || {};
        this.resultados[c.id] = { ok: false, texto: e.message };
      } finally {
        this.ocupado = null;
      }
    },
  });

  document.addEventListener('alpine:init', () => {
    window.Alpine.data('configuracoes', () => {
      const state = window.initialState();
      return Object.assign(window.cardsMixin(state), {
        aba: 'geral',
        aberto: 'ia',
        mcp: state.mcp,
        tokenNovo: '',
        playbooks: state.playbooks,
        playbook: null,
        supressao: state.supressao,
        busca: '',
        novoValor: '',
        novoMotivo: '',
        score: state.score,
        sistema: state.sistema,

        init() {
          const hash = location.hash.slice(1);
          if (['geral', 'playbooks', 'score', 'supressao', 'sistema'].includes(hash)) this.aba = hash;
          const card = (hash.match(/^cartao-(\w+)$/) || [])[1];
          if (card) this.aberto = card;
        },
        ir(aba) { this.aba = aba; this.erros = {}; history.replaceState(null, '', '#' + aba); },
        abrir(id) { this.aberto = this.aberto === id ? null : id; this.erros = {}; },

        nomeSinal(c) { return { sem_site: 'sem site', site_e_rede_social: 'site é rede social', vendedor_tiktok_sem_site: 'vende no TikTok sem site', empresa_nova: 'empresa nova', site_fraco: 'site fraco', instagram_parado: 'Instagram parado', operacao_complexa: 'operação complexa', sem_instagram: 'sem Instagram', reputacao_baixa: 'reputação baixa', alto_volume_atendimento: 'alto volume de atendimento', sem_botao_whatsapp: 'sem botão de WhatsApp' }[c] || c; },
        quando(t) { return t ? t.slice(8, 10) + '/' + t.slice(5, 7) + ' às ' + t.slice(11, 16) : 'nunca rodou'; },
        cronAtrasado(t, minutos) { return !t || (Date.now() - new Date(t.replace(' ', 'T')).getTime()) > minutos * 60000; },

        async removerSegredo(c, f) {
          if (!confirm('Remover "' + f.rotulo + '"? O que depende desta chave para de funcionar até você salvar outra.')) return;
          try {
            const data = await window.api('/configuracoes/cartoes/' + c.id + '/remover', { campo: f.nome });
            this.atualizar(data.cartoes, c.id);
            window.toast(f.rotulo + ' removida.');
          } catch (e) {
            window.toast(e.message);
          }
        },
        async salvarScore() {
          this.erros = {};
          this.ocupado = 'score';
          try {
            const data = await window.api('/configuracoes/score', { pesos: this.score.pesos, limiares: this.score.limiares });
            this.score = data.score;
            window.toast('Score salvo. Reavaliando ' + data.recalculando + ' lead(s) em segundo plano.');
          } catch (e) {
            this.erros = e.campos || {};
            window.toast(e.message);
          } finally {
            this.ocupado = null;
          }
        },
        async atualizarSistema() {
          try { this.sistema = await window.api('/configuracoes/sistema'); } catch (e) { window.toast(e.message); }
        },
        async repetir(id) {
          try { this.sistema = await window.api('/configuracoes/jobs/' + id + '/repetir', {}); window.toast('Tarefa de volta à fila.'); } catch (e) { window.toast(e.message); }
        },
        async limparErros() {
          if (!confirm('Apagar todas as tarefas com erro? Isso só limpa a lista.')) return;
          try { this.sistema = await window.api('/configuracoes/jobs/limpar', {}); } catch (e) { window.toast(e.message); }
        },

        async copiar(texto) {
          try {
            await navigator.clipboard.writeText(texto);
            window.toast('Copiado.');
          } catch (e) {
            window.toast('Não consegui copiar. Selecione o texto e copie à mão.');
          }
        },

        async gerarToken() {
          if (this.mcp.token && !confirm('O token atual deixa de funcionar. Gerar um novo?')) return;
          try {
            const data = await window.api('/configuracoes/mcp/token', {});
            this.tokenNovo = data.token;
            this.mcp = data.mcp;
            this.atualizar(data.cartoes);
          } catch (e) { window.toast(e.message); }
        },
        async revogar() {
          if (!confirm('Revogar todos os acessos (token e login)? O conector para de funcionar até você conectar de novo.')) return;
          try {
            const data = await window.api('/configuracoes/mcp/revogar', {});
            this.tokenNovo = '';
            this.mcp = data.mcp;
            delete this.resultados.mcp;
            this.atualizar(data.cartoes);
            window.toast('Acessos revogados.');
          } catch (e) { window.toast(e.message); }
        },

        novoPlaybook() {
          this.erros = {};
          this.playbook = { id: 0, nome: '', cnae_prefixos: '', palavras_chave: '', prioridade: 10, oferta_principal: '', upsells_json: '', dores_json: '', objecoes_json: '', tom: '', ativo: true };
        },
        editarPlaybook(p) { this.erros = {}; this.playbook = { ...p }; },
        async gravarPlaybook(dados) {
          const data = await window.api('/configuracoes/playbooks', dados);
          this.playbooks = data.playbooks;
        },
        async salvarPlaybook() {
          this.ocupado = 'playbook';
          try {
            await this.gravarPlaybook(this.playbook);
            this.playbook = null;
            window.toast('Playbook salvo.');
          } catch (e) {
            this.erros = e.campos || {};
            window.toast(e.message);
          } finally { this.ocupado = null; }
        },
        async ativarPlaybook(p, ativo) {
          try {
            await this.gravarPlaybook({ ...p, ativo });
          } catch (e) {
            window.toast(e.message);
            this.playbooks = [...this.playbooks];
          }
        },

        async buscar() {
          try {
            const data = await window.api('/configuracoes/supressao?q=' + encodeURIComponent(this.busca));
            this.supressao.itens = data.itens;
          } catch (e) { window.toast(e.message); }
        },
        async suprimir() {
          try {
            const data = await window.api('/configuracoes/supressao', { valor: this.novoValor, motivo: this.novoMotivo });
            this.supressao = data.supressao;
            this.novoValor = '';
            this.novoMotivo = '';
            this.busca = '';
            window.toast(data.mensagem);
          } catch (e) { window.toast(e.campos?.valor || e.message); }
        },
        async importar(event) {
          const file = event.target.files[0];
          event.target.value = '';
          if (!file) return;
          if (file.size > 512 * 1024) { window.toast('Arquivo grande demais: máximo de 512 KB.'); return; }
          try {
            const data = await window.api('/configuracoes/supressao/importar', { conteudo: await file.text() });
            this.supressao = data.supressao;
            this.busca = '';
            window.toast(data.mensagem);
          } catch (e) { window.toast(e.campos?.arquivo || e.message); }
        },
        data(texto) { return texto.slice(0, 10).split('-').reverse().join('/'); },
      });
    });
  });
})();
