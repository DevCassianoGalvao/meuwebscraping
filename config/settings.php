<?php

declare(strict_types=1);

// Os seis cartões de Configurações. É daqui que saem a tela, a validação e os valores padrão.
// A chave gravada em settings é "<cartão>.<campo>", exceto onde houver 'chave'.
$models = require __DIR__ . '/models.php';
$modelOptions = array_map(static fn (array $m) => $m['nome'], $models['modelos']);

$switch = static fn (string $label, string $help, bool $default = true) => [
    'rotulo' => $label, 'tipo' => 'switch', 'padrao' => $default ? '1' : '0', 'ajuda' => $help,
];

return [
    'ia' => [
        'nome' => 'Inteligência artificial', 'icone' => 'bot', 'botao' => 'Testar',
        'descricao' => 'Quem escreve as mensagens',
        'obrigatorios' => ['anthropic_key'],
        'campos' => [
            'gerador' => ['rotulo' => 'Gerador de mensagens', 'tipo' => 'lista', 'padrao' => 'mcp', 'largo' => true,
                'opcoes' => ['mcp' => 'Assinatura (tarefa agendada via MCP)', 'api' => 'API'],
                'ajuda' => 'Assinatura: a tarefa agendada do Claude escreve às 07:37 pelo conector; a API só entra como reserva às 07:55.'],
            'anthropic_key' => ['rotulo' => 'Chave da API da Anthropic', 'tipo' => 'segredo', 'largo' => true,
                'ajuda' => 'Usada no Gerar DM, no Regerar e quando a tarefa agendada falha. O botão Testar faz uma chamada paga (frações de centavo).'],
            'modelo' => ['rotulo' => 'Modelo da API', 'tipo' => 'lista', 'padrao' => $models['padrao'], 'opcoes' => $modelOptions],
            'limite_usd' => ['rotulo' => 'Limite mensal (US$)', 'tipo' => 'number', 'padrao' => '5.00', 'min' => 0, 'max' => 1000, 'passo' => '0.50'],
        ],
    ],
    'coleta' => [
        'nome' => 'Coleta', 'icone' => 'database', 'botao' => 'Testar',
        'descricao' => 'Apify e rotina da manhã',
        'obrigatorios' => ['apify_token'],
        'campos' => [
            'apify_token' => ['rotulo' => 'Token da Apify', 'tipo' => 'segredo', 'largo' => true],
            'teto_usd' => ['rotulo' => 'Teto mensal (US$)', 'tipo' => 'number', 'padrao' => '4.50', 'min' => 0, 'max' => 1000, 'passo' => '0.10'],
            'lugares_dia' => ['rotulo' => 'Lugares por dia', 'tipo' => 'number', 'padrao' => '60', 'min' => 1, 'max' => 1000, 'inteiro' => true],
            'perfis_busca' => ['rotulo' => 'Instagram: perfis por busca', 'tipo' => 'number', 'padrao' => '20', 'min' => 1, 'max' => 250, 'inteiro' => true,
                'ajuda' => 'A rotina repete a busca de perfis de cada campanha uma vez por semana.'],
            'perfis_instagram_dia' => ['rotulo' => 'Instagram: perfis lidos por dia', 'tipo' => 'number', 'padrao' => '30', 'min' => 0, 'max' => 500, 'inteiro' => true,
                'ajuda' => 'Perfis de leads do Maps. Pela Meta é grátis; pela Apify, cerca de US$ 0,0026 cada.'],
            'pagespeed_key' => ['rotulo' => 'Chave da API PageSpeed (opcional)', 'tipo' => 'segredo', 'largo' => true,
                'ajuda' => 'Sem chave funciona, com limite menor de consultas. Crie grátis no Google Cloud (PageSpeed Insights API).'],
            'horario' => ['rotulo' => 'Horário da rotina', 'tipo' => 'time', 'padrao' => '06:00'],
            'url_publica' => ['rotulo' => 'Endereço público do sistema', 'tipo' => 'url', 'largo' => true,
                'ajuda' => 'Ex.: https://prospeccao.seudominio.com.br. A Apify avisa neste endereço quando um run termina. Vazio ou sem HTTPS: o sistema consulta a cada minuto.'],
        ],
    ],
    'instagram' => [
        'nome' => 'Instagram', 'icone' => 'camera', 'botao' => 'Testar',
        'descricao' => 'API oficial da Meta (opcional; sem ela, os perfis são lidos pela Apify)',
        'obrigatorios' => ['meta_token', 'conta_id'],
        'campos' => [
            'meta_token' => ['rotulo' => 'Token da Meta', 'tipo' => 'segredo', 'largo' => true,
                'ajuda' => 'Token de longa duração. Nunca informe login ou senha do Instagram.'],
            'conta_id' => ['rotulo' => 'ID da sua conta profissional', 'tipo' => 'digitos'],
            'vence_em' => ['rotulo' => 'Vencimento do token', 'tipo' => 'date'],
            'perfil_teste' => ['rotulo' => 'Perfil usado no teste', 'tipo' => 'arroba', 'padrao' => 'bluebottle',
                'ajuda' => 'Qualquer conta profissional pública.'],
        ],
    ],
    'email' => [
        'nome' => 'E-mail', 'icone' => 'mail', 'botao' => 'Enviar teste',
        'descricao' => 'Gmail (padrão) ou SMTP do seu domínio',
        'obrigatorios' => [],
        'campos' => [
            'modo' => ['rotulo' => 'Como enviar e-mail para leads', 'tipo' => 'lista', 'padrao' => 'gmail', 'largo' => true,
                'opcoes' => ['gmail' => 'Gmail: abre o rascunho pronto e eu envio', 'smtp' => 'SMTP: eu aprovo e o sistema envia na janela'],
                'ajuda' => 'O SMTP abaixo também envia o seu aviso diário "leads prontos".'],
            'gmail_conta' => ['rotulo' => 'Conta do Gmail (se usar mais de uma)', 'tipo' => 'email',
                'ajuda' => 'Abre o rascunho nesta conta. Vazio: a conta principal do navegador.'],
            'host' => ['rotulo' => 'Servidor SMTP', 'tipo' => 'host'],
            'porta' => ['rotulo' => 'Porta', 'tipo' => 'number', 'padrao' => '587', 'min' => 1, 'max' => 65535, 'inteiro' => true,
                'ajuda' => '465 usa SSL; as demais, STARTTLS.'],
            'usuario' => ['rotulo' => 'Usuário', 'tipo' => 'texto'],
            'senha' => ['rotulo' => 'Senha', 'tipo' => 'segredo'],
            'remetente' => ['rotulo' => 'Remetente', 'tipo' => 'email'],
            'limite_diario' => ['rotulo' => 'Limite diário', 'tipo' => 'number', 'padrao' => '15', 'min' => 1, 'max' => 500, 'inteiro' => true,
                'ajuda' => 'Comece com 10 a 15 e suba aos poucos.'],
            'janela_inicio' => ['rotulo' => 'Janela de envio: início', 'tipo' => 'time', 'padrao' => '14:00'],
            'janela_fim' => ['rotulo' => 'Janela de envio: fim', 'tipo' => 'time', 'padrao' => '18:00'],
        ],
    ],
    'perfil' => [
        'nome' => 'Seu perfil', 'icone' => 'user', 'botao' => 'Prévia',
        'descricao' => 'Assinatura e tom das mensagens',
        'obrigatorios' => ['nome'],
        'campos' => [
            'nome' => ['rotulo' => 'Nome', 'tipo' => 'texto', 'padrao' => 'Cassiano Galvão'],
            'whatsapp' => ['rotulo' => 'WhatsApp', 'tipo' => 'telefone', 'ajuda' => 'Com DDD.'],
            'cidade' => ['rotulo' => 'Sua cidade (opcional)', 'tipo' => 'texto',
                'ajuda' => 'A mensagem só diz que você é da região quando o lead é desta mesma cidade. Vazio: nunca fala de onde você é.'],
            'meta_diaria' => ['rotulo' => 'Meta de conversas por dia', 'tipo' => 'number', 'padrao' => '30', 'min' => 1, 'max' => 100, 'inteiro' => true,
                'ajuda' => 'Sugestão: 20 a 40, para manter o volume humano.'],
            'apresentacao' => ['rotulo' => 'Como você se apresenta', 'tipo' => 'area', 'largo' => true,
                'padrao' => 'sou web designer e desenvolvo sites, criativos para redes sociais, sistemas e automações com inteligência artificial',
                'ajuda' => 'Entra depois de "Meu nome é Cassiano,".'],
            'assinatura' => ['rotulo' => 'Assinatura', 'tipo' => 'area', 'largo' => true,
                'padrao' => "Cassiano Galvão\ncassianogalvao.com.br"],
            'portfolio' => ['rotulo' => 'Links de portfólio por nicho (um por linha: nicho = link)', 'tipo' => 'area', 'largo' => true],
            'tom' => ['rotulo' => 'Tom de voz', 'tipo' => 'area', 'largo' => true,
                'padrao' => 'Cordial, leve e próximo, sem ser insistente. Primeira pessoa, sem preço e sem promessa de resultado.'],
        ],
    ],
    'mcp' => [
        'nome' => 'Conector MCP', 'icone' => 'plug', 'botao' => 'Testar',
        'descricao' => 'Operar o sistema pelo Claude',
        'obrigatorios' => [],
        'campos' => [
            'grupo_leads' => $switch('Leads', 'Ler fila, buscar e ver fichas'),
            'grupo_mensagens' => $switch('Mensagens', 'Escrever rascunhos e DMs pedidas'),
            'grupo_pipeline' => $switch('Pipeline', 'Mudar etapa, anotar, descartar'),
            'grupo_campanhas' => $switch('Campanhas', 'Criar, editar e rodar'),
            'grupo_playbooks' => $switch('Playbooks', 'Ler e editar estratégias'),
            'grupo_analise' => $switch('Análise', 'Métricas, gastos e status'),
            'aprovar_emails' => $switch('Aprovar e-mails pelo MCP', 'Enfileira envios. Desligado por padrão', false),
        ],
    ],
];
