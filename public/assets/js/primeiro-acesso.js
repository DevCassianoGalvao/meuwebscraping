/* Assistente de primeiro acesso: quatro passos, todos puláveis. */
document.addEventListener('alpine:init', () => {
  window.Alpine.data('assistente', () => {
    const state = window.initialState();
    // O objeto com getters é o alvo: Object.assign sobre ele não congela o valor de "atual".
    return Object.assign({
      passo: 0,
      campanhas: state.campanhas,
      campanha: { nome: '', termos: '', cidade: '', uf: 'RJ', bairros: '' },
      passos: [
        { cartao: 'ia', titulo: 'Chave da Anthropic', texto: 'Usada no Gerar DM, no Regerar e como reserva das mensagens da manhã.', campos: ['anthropic_key', 'modelo'] },
        { cartao: 'coleta', titulo: 'Token da Apify', texto: 'É com ele que o sistema busca empresas no Google Maps.', campos: ['apify_token', 'teto_usd'] },
        { cartao: 'email', titulo: 'SMTP do seu domínio', texto: 'Para enviar os e-mails que você aprovar. O teste manda um e-mail só para você.', campos: ['host', 'porta', 'usuario', 'senha', 'remetente'] },
        { cartao: null, titulo: 'Primeira campanha', texto: 'O alvo da rotina diária. Ela nasce pausada.' },
      ],

      get atual() { return this.passos[this.passo]; },
      campos(c) { return c.campos.filter((f) => this.atual.campos.includes(f.nome)); },
      voltar() { this.erros = {}; this.passo--; },
      pular() { this.erros = {}; if (this.passo < this.passos.length - 1) this.passo++; else this.concluir(); },

      async continuar() {
        if (await this.salvar(this.cartao(this.atual.cartao), this.atual.campos)) this.pular();
      },
      async criarCampanha() {
        this.ocupado = 'campanha';
        this.erros = {};
        try {
          await window.api('/primeiro-acesso/campanha', this.campanha);
          await this.concluir();
        } catch (e) {
          this.erros = e.campos || {};
          window.toast(e.message);
        } finally { this.ocupado = null; }
      },
      async concluir() {
        try {
          await window.api('/primeiro-acesso/concluir', {});
          location.assign((document.querySelector('meta[name="base-path"]').content || '') + '/configuracoes');
        } catch (e) { window.toast(e.message); }
      },
    }, window.cardsMixin(state));
  });
});
