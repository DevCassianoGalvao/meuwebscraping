/* Dados FICTÍCIOS, só para o protótipo. Nomes, telefones e endereços são inventados. */
(function () {
  const OFERTAS = {
    presenca: ['Presença completa', ['Site', 'Criativos para redes']],
    nasce: ['Nasce digital', ['Identidade visual', 'Site ou landing', 'Setup do Instagram']],
    operacao: ['Operação inteligente', ['Sistema interno', 'Automação']],
    vitrine: ['Vitrine que vende', ['Loja própria', 'Captura de leads', 'Vídeos']],
    redes: ['Social media + agendamento', ['Social media', 'Automação de agendamento']],
  };

  function lead(d) {
    const [oferta, pacote] = OFERTAS[d.oferta];
    const s = d.score;
    const total = s[0] + s[1] + s[2] + s[3];
    const nome1 = d.nome;
    const fato = d.fato;
    const whatsapp = d.whatsapp
      || 'Oi! Sou o Cassiano Galvão, faço design e desenvolvimento aqui na região. Vi que ' + fato
      + '. Dá para transformar isso em mais contato direto, e quem faz a estratégia, o design e o código sou eu mesmo. Faz sentido eu te mandar 2 exemplos que fiz para ' + d.exemplo + '?';

    return Object.assign({
      cidade: 'Nova Friburgo, RJ',
      pendente: false,
      instagram: null,
      email: null,
      site: null,
      confianca: 0.84,
      provider: 'Assinatura (MCP)',
      emailAprovado: false,
      whatsAberto: false,
      dm: '',
    }, d, {
      oferta, pacote, total,
      faixa: total >= 70 ? 'A' : total >= 50 ? 'B' : 'C',
      score: [
        ['Necessidade', s[0], 40], ['Capacidade', s[1], 25], ['Encaixe', s[2], 20], ['Contato', s[3], 15],
      ],
      whatsapp,
      emailAssunto: d.emailAssunto || 'Uma ideia para ' + nome1,
      emailCorpo: d.emailCorpo || 'Oi, tudo bem?\n\nSou o Cassiano Galvão, designer e desenvolvedor. Vi que ' + fato
        + '.\n\nPosso cuidar disso do começo ao fim, sem template. Faz sentido eu te mandar 2 exemplos que fiz para ' + d.exemplo
        + '?\n\nCassiano Galvão\ncassianogalvao.com.br\n\nSe não fizer sentido, me avisa que não envio mais.',
      resumo: d.resumo,
      angulo: d.angulo,
      objecoes: d.objecoes || ['“Já tenho Instagram, não preciso de site.”', '“Agora não é o momento de gastar.”'],
      fatos: d.fatos,
      followups: [
        { dia: 3, canal: 'WhatsApp', texto: 'Oi! Passando só para saber se posso te mandar os 2 exemplos que comentei.' },
        { dia: 7, canal: 'E-mail', texto: 'Segue um exemplo do meu portfólio para ' + d.exemplo + '. Se não fizer sentido, é só me avisar.' },
      ],
      historico: [
        { quando: 'Hoje, 07:41', texto: 'Mensagens escritas (versão 1)' },
        { quando: 'Hoje, 07:12', texto: 'Diagnóstico concluído: ' + d.sinais.length + ' sinais, nota ' + total },
        { quando: 'Hoje, 06:08', texto: 'Importado do Google Maps' },
      ],
    });
  }

  window.LEADS = [
    lead({
      id: 1, nome: 'Clínica Sorriso Serrano', segmento: 'Dentista', bairro: 'Olaria', nota: 4.8, avaliacoes: 230,
      telefone: '(22) 90000-0101', email: 'contato@sorrisoserrano.exemplo', instagram: 'sorrisoserrano.exemplo', pendente: true,
      oferta: 'presenca', exemplo: 'clínicas', score: [40, 18, 18, 15],
      sinais: [
        ['sem site', 30, 'Google Maps sem website e bio do Instagram sem link de site'],
        ['Linktree na bio', 25, 'Bio leva a linktr.ee/sorrisoserrano.exemplo'],
        ['Instagram parado', 15, 'Último post há 62 dias'],
      ],
      fato: 'a clínica tem nota 4,8 com 230 avaliações no Google, mas ainda não tem site',
      fatos: ['nota 4,8 com 230 avaliações', 'sem site'],
      resumo: 'Reputação muito boa e nenhuma página própria. Quem pesquisa no Google para no perfil do Maps ou num Linktree.',
      angulo: 'Transformar a nota alta em consulta marcada com um site que converte.',
    }),
    lead({
      id: 2, nome: 'Estúdio Corpo em Eixo', segmento: 'Pilates', bairro: 'Cônego', nota: 4.9, avaliacoes: 88,
      telefone: '(22) 90000-0102', instagram: 'corpoemeixo.exemplo', pendente: true, provider: 'API (Haiku)',
      oferta: 'redes', exemplo: 'estúdios', score: [33, 14, 16, 10], site: 'corpoemeixo.exemplo',
      sinais: [
        ['Instagram parado', 15, 'Último post há 51 dias'],
        ['sem botão WhatsApp', 8, 'Site sem link wa.me'],
        ['site fraco', 20, 'PageSpeed mobile 38'],
      ],
      fato: 'o site demora para abrir no celular e o último post do Instagram tem 51 dias',
      fatos: ['PageSpeed mobile 38', 'último post há 51 dias'],
      resumo: 'Boa avaliação, presença digital esfriando. Site lento no celular e sem caminho direto para o WhatsApp.',
      angulo: 'Retomar as redes e encurtar o caminho até a aula experimental.',
    }),
    lead({
      id: 3, nome: 'Distribuidora Vale Alto', segmento: 'Atacado de alimentos', bairro: 'Conselheiro Paulino', nota: 4.1, avaliacoes: 34,
      telefone: '(22) 2500-0103', email: 'compras@valealto.exemplo', site: 'valealto.exemplo',
      oferta: 'operacao', exemplo: 'distribuidoras', score: [25, 20, 17, 8],
      sinais: [
        ['operação complexa', 15, '2 unidades no Maps e CNAE de atacado (46)'],
        ['reputação baixa', 10, 'Nota 4,1'],
      ],
      fato: 'vocês têm duas unidades atendendo atacado',
      fatos: ['2 unidades no Maps'],
      resumo: 'O site existe e cumpre o papel. A dor provável é operação manual: pedidos por telefone e planilha.',
      angulo: 'Quanto tempo a equipe perde digitando pedido.',
      objecoes: ['“Já usamos um sistema.”', '“A equipe não vai se adaptar.”'],
      emailAssunto: 'Pedidos das duas unidades sem retrabalho',
    }),
    lead({
      id: 4, nome: 'Barbearia Dois Irmãos', segmento: 'Barbearia', bairro: 'Centro', nota: 4.7, avaliacoes: 192,
      telefone: '(22) 90000-0104', instagram: 'doisirmaos.exemplo',
      oferta: 'presenca', exemplo: 'barbearias', score: [40, 12, 14, 10],
      sinais: [
        ['sem site', 30, 'Google Maps sem website'],
        ['alto volume', 10, '192 avaliações e atendimento só por WhatsApp'],
      ],
      fato: 'a barbearia tem nota 4,7 com 192 avaliações e o agendamento passa todo pelo WhatsApp',
      fatos: ['nota 4,7 com 192 avaliações', 'atendimento só por WhatsApp'],
      resumo: 'Movimento alto e agenda manual. Site simples com agendamento resolve as duas coisas.',
      angulo: 'Agenda cheia sem responder mensagem a toda hora.',
    }),
    lead({
      id: 5, nome: 'Sabor da Serra Confeitaria', segmento: 'Confeitaria', bairro: 'Vilage', nota: 4.6, avaliacoes: 57,
      telefone: '(22) 90000-0105', email: 'pedidos@sabordaserra.exemplo', instagram: 'sabordaserra.exemplo',
      oferta: 'nasce', exemplo: 'confeitarias', score: [35, 6, 15, 15],
      sinais: [
        ['empresa nova', 20, 'CNPJ aberto há 47 dias'],
        ['site é rede social', 25, 'Website no Maps aponta para o Instagram'],
      ],
      fato: 'a confeitaria abriu há pouco e o link do Google leva direto para o Instagram',
      fatos: ['CNPJ aberto há 47 dias', 'website aponta para instagram.com'],
      resumo: 'Empresa recente começando do zero online.',
      angulo: 'Abrir as portas já sendo encontrada no Google.',
    }),
    lead({
      id: 6, nome: 'Dra. Helena Prado Advocacia', segmento: 'Advocacia', bairro: 'Centro', nota: 5.0, avaliacoes: 9,
      telefone: '(22) 90000-0106', email: 'helena@pradoadv.exemplo', confianca: 0.52, provider: 'Template',
      oferta: 'presenca', exemplo: 'escritórios', score: [40, 4, 12, 15],
      sinais: [
        ['sem site', 30, 'Google Maps sem website'],
        ['sem Instagram', 10, 'Nenhum @ achado no Maps nem em site'],
        ['poucas avaliações', 10, '9 avaliações'],
      ],
      fato: 'o escritório aparece no Google com nota 5,0, mas sem site',
      fatos: ['nota 5,0', 'sem site'],
      resumo: 'Autoridade online fraca. Confira o tom antes de enviar: a mensagem veio do template.',
      angulo: 'Quem procura um advogado pesquisa antes no Google.',
    }),
    lead({
      id: 7, nome: 'Solar Montanha Energia', segmento: 'Energia solar', bairro: 'Duas Pedras', nota: 4.5, avaliacoes: 41,
      telefone: '(22) 2500-0107', site: 'solarmontanha.exemplo', instagram: 'solarmontanha.exemplo',
      oferta: 'presenca', exemplo: 'instaladoras', score: [28, 10, 15, 3],
      sinais: [
        ['site fraco', 20, 'Sem HTTPS e copyright de 2019'],
        ['sem botão WhatsApp', 8, 'Site sem link wa.me'],
      ],
      fato: 'o site de vocês abre sem cadeado de segurança e não tem botão de WhatsApp',
      fatos: ['sem HTTPS', 'sem link wa.me'],
      resumo: 'Telefone fixo: WhatsApp incerto. Site antigo afasta quem pede orçamento.',
      angulo: 'Orçamento qualificado chegando organizado.',
    }),
  ];

  window.PLAYBOOKS = [
    ['Saúde e bem-estar', '8630, 8650', 'Site com agendamento', 20],
    ['Profissionais liberais', '6911, 6920, 7111', 'Site institucional de autoridade', 14],
    ['Alimentação', '56', 'Cardápio digital com WhatsApp', 15],
    ['Beleza e estética', '9602', 'Agendamento online + site', 14],
    ['Imobiliário', '6821', 'Site com imóveis + landing', 12],
    ['Varejo local', '47', 'Catálogo online com WhatsApp', 10],
    ['Educação e fitness', '9313, 85', 'Landing de matrícula', 16],
    ['Serviços técnicos', '41, 43', 'Portfólio + orçamento', 15],
    ['Operação B2B', '46, 10-33, 49-53', 'Sistema interno ou automação', 17],
    ['Vendedor de TikTok Shop', '—', 'Vitrine própria + captura de leads', 8],
    ['Empresa recém-aberta', 'qualquer', 'Nasce digital', 18],
  ].map(([nome, cnae, oferta, prioridade], i) => ({
    id: i + 1, nome, cnae, oferta, prioridade, ativo: nome !== 'Vendedor de TikTok Shop',
    upsells: 'Criativos mensais; automação de atendimento',
    dores: 'Atendimento depende do WhatsApp; presença online não passa confiança',
    objecoes: '“Já tenho Instagram.”; “Agora não.”',
    tom: 'Direto, confiante e próximo. Primeira pessoa, sem preço.',
    palavras: nome.toLowerCase().split(' ')[0],
  }));
})();
