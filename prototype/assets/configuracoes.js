/* Dados e comportamento de exemplo da tela Configurações. Os testes são simulados. */
document.addEventListener('alpine:init', () => {
  const campo = (k, rotulo, tipo, valor = '', extra = {}) => ({ k, rotulo, tipo, valor, ...extra });
  const segredo = (k, rotulo, mascara, extra = {}) => campo(k, rotulo, 'segredo', '', { mascara, trocando: false, largo: true, ...extra });
  const cartao = (id, nome, icone, resumo, status, botao, ok, campos) => ({ id, nome, icone, resumo, status, botao, ok, campos, testando: false, resultado: null });

  window.Alpine.data('configuracoes', () => ({
    aba: 'geral',
    abertoCartao: 'ia',
    playbook: null,
    playbooks: window.PLAYBOOKS,
    busca: '',
    novoValor: '',
    novoMotivo: '',
    status: {
      ok: ['Conectado', 'badge-ok', 'circle-check'],
      erro: ['Com erro', 'badge-danger', 'circle-x'],
      vazio: ['Não configurado', 'badge-off', 'circle-dashed'],
    },
    token: { mascara: '••••••••x7Qm', novo: '' },
    grupos: [
      { nome: 'Leads', ajuda: 'Ler fila, buscar e ver fichas', on: true },
      { nome: 'Mensagens', ajuda: 'Escrever rascunhos e DMs pedidas', on: true },
      { nome: 'Pipeline', ajuda: 'Mudar etapa, anotar, descartar', on: true },
      { nome: 'Campanhas', ajuda: 'Criar, editar e rodar', on: true },
      { nome: 'Playbooks', ajuda: 'Ler e editar estratégias', on: true },
      { nome: 'Análise', ajuda: 'Métricas, gastos e status', on: true },
      { nome: 'Aprovar e-mails pelo MCP', ajuda: 'Enfileira envios. Desligado por padrão', on: false },
    ],
    cartoes: [
      cartao('ia', 'Inteligência artificial', 'bot', 'Assinatura via MCP · Haiku 5.5', 'ok', 'Testar', 'Frase de exemplo: “Oi! Vi a nota 4,8 da clínica no Google e tive uma ideia.”', [
        campo('gerador', 'Gerador de mensagens', 'lista', 'Assinatura (tarefa agendada via MCP)', { opcoes: ['Assinatura (tarefa agendada via MCP)', 'API'], largo: true }),
        segredo('anthropic', 'Chave da API da Anthropic', '••••••••A9fK', { ajuda: 'Usada no Gerar DM, no Regerar e quando a tarefa agendada falha.' }),
        campo('modelo', 'Modelo da API', 'lista', 'Claude Haiku 5.5', { opcoes: ['Claude Haiku 5.5', 'Claude Sonnet 5.5'] }),
        campo('limite', 'Limite mensal (US$)', 'number', '5.00', { passo: '0.50' }),
      ]),
      cartao('coleta', 'Coleta', 'database', 'US$ 2,31 de US$ 4,50 neste mês', 'ok', 'Testar', 'Token válido. Saldo do mês: US$ 2,19 até o teto.', [
        segredo('apify', 'Token da Apify', '••••••••pR4t'),
        campo('teto', 'Teto mensal (US$)', 'number', '4.50', { passo: '0.10' }),
        campo('lugares', 'Lugares por dia', 'number', '60'),
        campo('horario', 'Horário da rotina', 'time', '06:00'),
      ]),
      cartao('instagram', 'Instagram', 'camera', 'Token vence em 6 dias', 'erro', 'Testar', 'O token venceu ou é inválido. Gere um token de longa duração no painel da Meta e cole aqui.', [
        segredo('meta', 'Token da Meta', '••••••••Zk2d', { ajuda: 'Opcional. Nunca informe login ou senha do Instagram.' }),
        campo('conta', 'ID da sua conta profissional', 'texto', '17841400000000000'),
        campo('vence', 'Vencimento do token', 'date', '2026-12-06'),
      ]),
      cartao('email', 'E-mail', 'mail', 'SMTP do seu domínio', 'vazio', 'Enviar teste', 'E-mail de teste enviado para você.', [
        campo('host', 'Servidor SMTP', 'texto'),
        campo('porta', 'Porta', 'number', '587'),
        campo('usuario', 'Usuário', 'texto'),
        segredo('smtp', 'Senha', '', { largo: false }),
        campo('remetente', 'Remetente', 'email'),
        campo('diario', 'Limite diário', 'number', '15', { ajuda: 'Comece com 10 a 15 e suba aos poucos.' }),
        campo('inicio', 'Janela de envio: início', 'time', '14:00'),
        campo('fim', 'Janela de envio: fim', 'time', '18:00'),
      ]),
      cartao('perfil', 'Seu perfil', 'user', 'Assinatura e tom das mensagens', 'ok', 'Prévia', 'Oi! Sou o Cassiano Galvão. Vi sua empresa no Google e tive uma ideia. Posso te mandar 2 exemplos?\n\nCassiano Galvão · cassianogalvao.com.br', [
        campo('nome', 'Nome', 'texto', 'Cassiano Galvão'),
        campo('whats', 'WhatsApp', 'texto', '', { ajuda: 'Com DDD.' }),
        campo('assinatura', 'Assinatura', 'area', 'Cassiano Galvão\nDesign e desenvolvimento\ncassianogalvao.com.br', { largo: true }),
        campo('portfolio', 'Links de portfólio por nicho (um por linha: nicho = link)', 'area', 'clínicas = https://cassianogalvao.com.br/', { largo: true }),
        campo('tom', 'Tom de voz', 'area', 'Direto, confiante e próximo. Sem preço, sem promessa de resultado.', { largo: true }),
      ]),
      cartao('mcp', 'Conector MCP', 'plug', 'Última chamada hoje às 07:41', 'ok', 'Testar', 'Última chamada recebida: salvar_mensagens, hoje às 07:41.', []),
    ],
    suprimidos_: [
      { tipo: 'e-mail', valor: 'contato@lojaexemplo.exemplo', motivo: 'respondeu “sair”', data: '28/11/2026' },
      { tipo: 'telefone', valor: '(22) 90000-0999', motivo: 'pediu por WhatsApp', data: '25/11/2026' },
      { tipo: 'domínio', valor: 'redeexemplo.exemplo', motivo: 'franquia', data: '20/11/2026' },
    ],

    init() {
      const aba = location.hash.slice(1);
      if (['geral', 'playbooks', 'supressao'].includes(aba)) this.aba = aba;
      const card = (aba.match(/^cartao-(\w+)$/) || [])[1];
      if (card) this.abertoCartao = card;
    },
    ir(aba) { this.aba = aba; history.replaceState(null, '', '#' + aba); },
    get suprimidos() {
      const q = this.busca.trim().toLowerCase();
      return this.suprimidos_.filter((s) => !q || (s.valor + ' ' + s.motivo).toLowerCase().includes(q));
    },

    testar(c) {
      c.testando = true;
      c.resultado = null;
      setTimeout(() => {
        const falta = c.campos.some((f) => (f.k === 'host' || f.k === 'usuario') && !f.valor);
        const semToken = c.id === 'mcp' && !this.token.mascara;
        const ok = c.id !== 'instagram' && !falta && !semToken;
        c.resultado = { ok, texto: ok ? c.ok : falta ? 'Preencha servidor e usuário antes de testar.' : semToken ? 'Gere um token primeiro.' : c.ok };
        c.status = ok ? 'ok' : falta ? 'vazio' : 'erro';
        c.testando = false;
      }, 900);
    },
    salvar(c) {
      c.campos.filter((f) => f.tipo === 'segredo' && f.valor).forEach((f) => {
        f.mascara = '••••••••' + f.valor.slice(-4);
        f.valor = '';
        f.trocando = false;
      });
      window.toast(c.nome + ': salvo.');
    },
    copiar(texto) {
      navigator.clipboard?.writeText(texto).catch(() => {});
      window.toast('Copiado.');
    },
    gerarToken() {
      const t = 'mws_' + Array.from(crypto.getRandomValues(new Uint8Array(18)), (b) => b.toString(16).padStart(2, '0')).join('');
      this.token = { novo: t, mascara: '••••••••' + t.slice(-4) };
    },
    revogar() {
      this.token = { novo: '', mascara: '' };
      window.toast('Token revogado.');
    },

    novoPlaybook() {
      this.playbook = { id: null, nome: '', cnae: '', palavras: '', prioridade: 10, oferta: '', upsells: '', dores: '', objecoes: '', tom: '', ativo: true };
    },
    salvarPlaybook() {
      const p = this.playbook;
      const atual = this.playbooks.find((x) => x.id === p.id);
      if (atual) Object.assign(atual, p);
      else this.playbooks.push({ ...p, id: Date.now() });
      this.playbook = null;
      window.toast('Playbook salvo.');
    },
    suprimir() {
      const v = this.novoValor.trim();
      if (!v) return;
      const tipo = /@/.test(v) ? 'e-mail' : /^[\d\s()+-]+$/.test(v) ? 'telefone' : 'domínio';
      if (!this.suprimidos_.some((s) => s.valor === v)) {
        this.suprimidos_.unshift({ tipo, valor: v, motivo: this.novoMotivo.trim() || 'adicionado à mão', data: new Date().toLocaleDateString('pt-BR') });
      }
      this.novoValor = '';
      this.novoMotivo = '';
      window.toast('Adicionado à supressão.');
    },
  }));
});
