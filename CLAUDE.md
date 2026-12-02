# Meu Web Scraping — prospecção ativa (Cassiano Galvão)

Leia docs/PRD.md antes de qualquer tarefa. Trabalhe uma fase por vez, na ordem do roadmap.

## Stack
- PHP 8.2+ sem framework pesado; Composer: guzzlehttp/guzzle, phpmailer/phpmailer,
  vlucas/phpdotenv, mcp/sdk (versão fixada)
- MySQL 8 (InnoDB, utf8mb4)
- Front: HTML + Tailwind CSS (CLI standalone; o CSS compilado vai no repositório),
  Alpine.js, ícones Lucide (sem tela Pipeline nem gráficos: removidos a pedido em 12/2026)
- Hospedagem compartilhada: nada de processo longo. Trabalho pesado vira job
  na tabela jobs, processado por cron/worker.php em até 45 s por execução.

## Integrações
- Apify (plano Free, teto de US$ 4,50/mês), Meta Business Discovery,
  PageSpeed Insights, SMTP do domínio
- Mensagens: tarefa agendada do Claude (Haiku, assinatura) via servidor MCP;
  API da Anthropic (padrão claude-haiku-5-5) como reserva e para ações instantâneas

## Regras
- PDO com prepared statements; nunca concatenar SQL
- Chaves de API ficam na tabela settings, cifradas com libsodium (APP_KEY);
  o .env guarda só o banco e a APP_KEY
- Modelos de IA listados em config/models.php e escolhidos em Configurações
- Toda integração externa atrás de interface (app/Sources, app/Ai)
- Ferramentas MCP em app/Mcp/Tools chamam os mesmos Services das telas;
  toda escrita vai para audit_log; nenhuma ferramenta envia mensagens
- O sistema nunca envia WhatsApp ou DM sozinho; DM só é gerada sob demanda. O envio pelo WhatsApp Web
  só acontece pela skill skills/enviar-whatsapp, iniciada pelo Cassiano e com ele presente
- Nunca enviar e-mail sem aprovação e sem checar a tabela suppression
- Nenhum scraper recebe login de Instagram
- Interface segue a seção Design e UX do PRD; tudo em pt-BR e responsivo
- Testes com PHPUnit e fixtures reais da Apify em tests/fixtures

## Modelo e economia de uso
Desenvolvo pela assinatura do Claude e quero gastar o mínimo do limite sem perder
qualidade. Você não troca de modelo sozinho; eu troco com /model. Seu papel é avisar.

1. No início de cada sessão e antes de cada prompt do "Plano de execução" do PRD, diga
   em uma linha: "Modelo recomendado: <alias>. Se não for o atual, rode /model <alias>."
2. Mapa por etapa do Plano de execução:
   - Prompt 1 (Fundação): opusplan
   - Prompt 2 (Protótipo visual): sonnet
   - Prompt 3 (Configurações e primeiro acesso): sonnet
   - Prompt 4 (Apify e fila): sonnet
   - Prompt 5 (Importação, contatos e diagnóstico): sonnet
   - Prompt 6 (Campanhas, tela Hoje e rotina da manhã): opusplan
   - Prompt 7 (Mensagens com IA): sonnet
   - Prompt 8 (E-mail e pipeline): sonnet
   - Prompt 9: MCP em opusplan; fontes novas (Instagram, PageSpeed, CNPJ, TikTok) em sonnet
3. Fora do plano, use este critério e avise quando o pedido não combinar com o modelo atual:
   - haiku: ajustes pequenos e óbvios (texto, cor, espaçamento, renomear, bug de uma linha)
   - sonnet: o dia a dia (telas, PHP, integrações, correções comuns)
   - opusplan: decisões de arquitetura, mudanças que atravessam vários módulos, segurança
   - opus: só se tentarmos duas vezes no sonnet e o problema continuar
   - fable: nunca, porque pode cobrar créditos extras
4. Se a tarefa for trivial, sugira também /effort low.
5. Ao terminar cada etapa do plano: rode os testes, faça o commit com mensagem clara,
   diga qual é o próximo prompt e qual modelo usar, e lembre-me de rodar /clear antes.
6. Se a conversa ficar longa no meio de uma etapa, sugira /compact.
7. Avisos breves: uma linha, sem repetir a explicação toda vez.
