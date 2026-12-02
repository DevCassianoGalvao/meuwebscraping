/* Ficha do lead, usada em Hoje, Leads e Pipeline. Cada tela define aplicar(estado) e, se quiser, naFila(id). */
(function () {
  const SINAIS = {
    sem_site: 'sem site', site_e_rede_social: 'site é rede social', vendedor_tiktok_sem_site: 'vende no TikTok sem site',
    empresa_nova: 'empresa nova', site_fraco: 'site fraco', instagram_parado: 'Instagram parado',
    operacao_complexa: 'operação complexa', sem_instagram: 'sem Instagram', reputacao_baixa: 'reputação baixa',
    alto_volume_atendimento: 'alto volume', sem_botao_whatsapp: 'sem botão WhatsApp', reviews_sem_resposta: 'avaliações sem resposta',
    anuncios_ativos: 'anuncia na Meta',
  };
  const ETAPAS = [['novo', 'Novo'], ['abordado', 'Abordado'], ['respondeu', 'Respondeu'], ['reuniao', 'Reunião'], ['proposta', 'Proposta'], ['ganho', 'Ganho'], ['perdido', 'Perdido']];
  window.SINAIS = SINAIS;
  window.ETAPAS = ETAPAS;

  window.fichaMixin = () => ({
    etapas: ETAPAS,
    aberta: false,
    ficha: null,
    aba: 'WhatsApp',
    dmAberta: null,
    gerando: null,
    reescrevendo: false,
    usarSonnet: false,
    pendenteGravacao: null,

    /* Cada tela sobrescreve. */
    aplicar() {},
    naFila() { return null; },
    dmsHoje() { return this.d?.indicadores?.dms_hoje ?? 0; },

    usd(v) { return 'US$ ' + (v || 0).toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); },
    perfil(arroba) { return 'https://www.instagram.com/' + encodeURIComponent(arroba || '') + '/'; },
    autor(e) {
      if (e.provider === 'template') return 'modelo do playbook';
      if (e.provider === 'api') return 'API do Claude' + (e.modelo ? ' (' + e.modelo.replace('claude-', '') + ')' : '');
      if (e.provider === 'mcp') return 'Claude da sua assinatura';
      return e.provider;
    },
    corFaixa(f) { return f === 'A' ? 'badge-ok' : f === 'B' ? 'badge-warn' : 'badge-off'; },
    sinal(c) { return SINAIS[c] || c; },
    etapa(c) { return Object.fromEntries(ETAPAS)[c] || c; },
    nota(v) { return v.toLocaleString('pt-BR', { minimumFractionDigits: 1 }); },
    palavras(t) { return (t || '').trim() ? t.trim().split(/\s+/).length : 0; },
    dataHora(t) { return t.slice(8, 10) + '/' + t.slice(5, 7) + ' ' + t.slice(11, 16); },
    dia(t) { return t ? t.slice(8, 10) + '/' + t.slice(5, 7) : ''; },
    /*
     * WhatsApp Web (computador): abre a conversa direto, sem a tela "Abrir app", sempre na mesma aba
     * ("whatsapp-web"). No celular, wa.me abre o aplicativo.
     */
    waWeb: (() => {
      try {
        const salvo = localStorage.getItem('mws.waweb');
        return salvo === null ? window.matchMedia('(pointer: fine)').matches : salvo === '1';
      } catch (e) { return false; }
    })(),
    wa(numero, texto) {
      return this.waWeb
        ? 'https://web.whatsapp.com/send?phone=' + numero + (texto ? '&text=' + encodeURIComponent(texto) : '')
        : 'https://wa.me/' + numero + (texto ? '?text=' + encodeURIComponent(texto) : '');
    },
    alvoWa() { return this.waWeb ? 'whatsapp-web' : '_blank'; },
    relWa() { return this.waWeb ? 'external' : 'noopener noreferrer'; },
    trocarWaWeb() {
      this.waWeb = !this.waWeb;
      try { localStorage.setItem('mws.waweb', this.waWeb ? '1' : '0'); } catch (e) { /* só nesta visita */ }
    },
    descrever(h) {
      const nomes = {
        nota: 'Anotação', email_aprovado: 'E-mail aprovado para envio', email_cancelado: 'E-mail retirado da fila', email_aberto: 'E-mail aberto no Gmail',
        email_enviado: 'E-mail enviado', email_erro: 'E-mail não saiu', dm_aberta: 'DM copiada e perfil aberto', whatsapp_aberto: 'WhatsApp aberto',
        enviei: 'Mensagem marcada como enviada', followup: 'Follow-up enviado', followup_pulado: 'Follow-up pulado', descartado: 'Descartado',
        desfeito: 'Ação desfeita', guardado: 'Guardado para depois', respondeu: 'Respondeu', nao_contatar: 'Marcado como não contatar', fila: 'Colocado na fila do dia',
      };
      if (h.tipo === 'etapa_alterada') return 'Etapa: ' + this.etapa(h.dados.de) + ' → ' + this.etapa(h.dados.para);
      if (h.tipo === 'followup') return 'Follow-up do dia ' + h.dados.dia + ' enviado';
      return nomes[h.tipo] || h.tipo;
    },

    async chamar(path, body) {
      try {
        const data = await window.api(path, body);
        this.aplicar(data);
        return data;
      } catch (e) {
        window.toast(e.campos?.lead || Object.values(e.campos || {})[0] || e.message);
        return null;
      }
    },
    /* Chamadas de IA: devolvem { estado, ... }. */
    async pedirIa(path, body) {
      try {
        const data = await window.api(path, body);
        this.aplicar(data.estado);
        return data;
      } catch (e) {
        window.toast(Object.values(e.campos || {})[0] || e.message);
        return null;
      }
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
    async recarregarFicha(id) {
      const ficha = await window.api('/leads/' + id);
      if (this.aberta && this.ficha?.id === id) this.ficha = ficha;
    },

    async salvarMensagens(silencioso) {
      const e = this.ficha.estrategia;
      const ok = await this.chamar('/leads/' + this.ficha.id + '/mensagens', { whatsapp: e.whatsapp, email_assunto: e.email_assunto, email_corpo: e.email_corpo });
      if (ok && !silencioso) window.toast('Mensagens salvas.');
      return ok;
    },
    async salvarEtapa() {
      const id = this.ficha.id;
      if (await this.chamar('/leads/' + id + '/etapa', this.ficha.pipeline)) {
        window.toast('Etapa e anotações salvas.');
        this.recarregarFicha(id);
      }
    },
    async naoContatar() {
      const id = this.ficha.id;
      if (!confirm('Não contatar ' + this.ficha.nome + '?\n\nE-mail, telefone, domínio e Instagram vão para a lista de supressão, que não é apagada.')) return;
      if (await this.chamar('/leads/' + id + '/nao-contatar', {})) {
        this.fechar();
        window.toast('Incluído na lista de supressão.');
      }
    },

    /* WhatsApp e "Enviei" fora da fila do dia (Leads e Pipeline). */
    async abriuFicha() {
      if (this.ficha.estrategia) await this.salvarMensagens(true);
      this.chamar('/leads/' + this.ficha.id + '/whatsapp', {});
    },
    async envieiFicha() {
      const id = this.ficha.id;
      if (await this.chamar('/leads/' + id + '/enviei', {})) {
        window.toast('Contato registrado. Follow-up agendado para daqui a 3 dias.');
        this.recarregarFicha(id);
      }
    },

    /* E-mail: Gmail (abre o rascunho) ou fila SMTP (aprovação). Nada sai sem você. */
    async emailGmail() {
      if (!(await this.salvarMensagens(true))) return;
      const id = this.ficha.id;
      const aba = window.open('about:blank', '_blank');
      try {
        const data = await window.api('/leads/' + id + '/email/gmail', {});
        if (aba) aba.location = data.url; else window.location.assign(data.url);
        this.ficha.email_aberto = true;
      } catch (e) {
        aba?.close();
        window.toast(Object.values(e.campos || {})[0] || e.message);
      }
    },
    async emailEnviado() {
      const id = this.ficha.id;
      if (await this.chamar('/leads/' + id + '/email/enviei', {})) {
        window.toast('E-mail registrado como enviado.');
        this.recarregarFicha(id);
      }
    },
    async emailAprovar() {
      if (!(await this.salvarMensagens(true))) return;
      const id = this.ficha.id;
      if (await this.chamar('/leads/' + id + '/email/aprovar', {})) {
        window.toast('E-mail aprovado. Sai na próxima janela de envio.');
        this.recarregarFicha(id);
      }
    },
    async emailCancelar() {
      const id = this.ficha.id;
      if (await this.chamar('/leads/' + id + '/email/cancelar', {})) {
        window.toast('E-mail retirado da fila.');
        this.recarregarFicha(id);
      }
    },

    async gerarDm(id) {
      if (this.gerando !== null) return;
      this.gerando = id;
      if (!this.aberta) this.dmAberta = id;
      const data = await this.pedirIa('/leads/' + id + '/dm', {});
      this.gerando = null;
      if (!data) { if (this.dmAberta === id) this.dmAberta = null; return; }
      const lead = this.naFila(id);
      if (lead && !this.aberta) { this.dmAberta = id; lead.dm = data.dm; }
      if (this.ficha?.id === id) await this.recarregarFicha(id);
    },
    /* O link abre o perfil; aqui o texto é copiado e o clique registrado. */
    abrirDm(id, texto) {
      navigator.clipboard?.writeText(texto)
        .then(() => window.toast('Texto copiado. Cole na conversa do Instagram.'))
        .catch(() => window.toast('Não consegui copiar. Selecione o texto e copie à mão.'));
      this.chamar('/leads/' + id + '/dm-aberta', {});
    },

    async regerar(modo, oferta) {
      if (this.reescrevendo || (modo === 'oferta' && !oferta)) return;
      const id = this.ficha.id;
      this.reescrevendo = true;
      window.toast(modo === 'modelo' ? 'Refazendo pelo modelo…' : 'Escrevendo uma nova versão…');
      /* Guarda o que está na tela, para a nova versão partir dele. */
      if (this.ficha.estrategia) await this.salvarMensagens(true);
      const data = await this.pedirIa('/leads/' + id + '/regerar', { modo, oferta: oferta || '', sonnet: this.usarSonnet });
      this.reescrevendo = false;
      if (data) {
        await this.recarregarFicha(id);
        window.toast('Nova versão pronta.');
      }
    },
    async restaurar(versao) {
      const id = this.ficha.id;
      if (versao !== this.ficha.estrategia.versao && await this.pedirIa('/leads/' + id + '/versao', { versao })) {
        await this.recarregarFicha(id);
      }
    },
    async guardarExemplo() {
      await this.salvarMensagens(true);
      if (await this.pedirIa('/leads/' + this.ficha.id + '/exemplo', {})) window.toast('Exemplo salvo no playbook.');
    },
  });
})();
