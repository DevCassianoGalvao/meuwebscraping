# Meu Web Scraping

Plataforma pessoal de prospecção ativa. Requisitos e decisões em [docs/PRD.md](docs/PRD.md); regras para o Claude Code em [CLAUDE.md](CLAUDE.md).

## Rodar localmente (Docker)

```bash
cp .env.example .env
docker compose up -d --build
docker compose exec app composer install
docker compose exec app php bin/gerar-app-key.php
docker compose exec app php database/migrate.php
docker compose exec app php bin/criar-usuario.php voce@seudominio.com.br
```

Abra http://localhost:8088 e entre com o usuário criado. Para ver os erros na tela, use `APP_ENV=local` no `.env`.

- Testes: `docker compose exec app vendor/bin/phpunit`
- Cron (manual, igual à hospedagem): `docker compose exec app php cron/worker.php`
- MySQL no host: porta 3307, usuário e senha do `.env`

## Primeiro acesso e Configurações

No primeiro login, um assistente de quatro passos pede a chave da Anthropic, o token da Apify, o SMTP e a primeira campanha. Todos podem ser pulados e preenchidos depois em **Configurações**.

Cole as chaves só na tela do sistema. Em cada cartão, **Testar** salva e testa na hora: o de IA faz uma chamada paga de frações de centavo, o de e-mail envia uma mensagem apenas para o seu usuário.

## Coleta e fila

O worker (`cron/worker.php`) processa a tabela `jobs`: `apify.start` → `apify.poll` → `apify.import` → `enrich.contacts` → `diagnose`. Um job que falha três vezes fica com status `falhou`. Com o "Endereço público do sistema" (Coleta) em HTTPS, a Apify avisa o fim do run pelo webhook; sem ele, o sistema consulta a cada minuto.

Busca real de ponta a ponta (gasta crédito; mostra a estimativa antes) que salva a fixture anonimizada:

```bash
docker compose exec app php bin/coleta-teste.php
```

Teste de integração (apaga dados; só em ambiente descartável, sem usuários):

```bash
APP_PORT=8089 DB_PORT_HOST=3308 docker compose -p mwse2e up -d
docker compose -p mwse2e exec app php database/migrate.php
docker compose -p mwse2e exec -e MWS_INTEGRACAO=1 app vendor/bin/phpunit --testsuite integracao
APP_PORT=8089 DB_PORT_HOST=3308 docker compose -p mwse2e down -v
```

## Rotina diária

`cron/schedule.php` roda a cada 5 minutos; cada etapa acontece uma vez por dia útil:

1. No horário de *Configurações → Coleta*, dispara as campanhas ativas do dia (um run por bairro, até o limite de lugares).
2. A partir das 07:30, com a coleta terminada, monta a **Fila do dia** e pede as mensagens: pela API da Anthropic (jobs `ai.strategy`, escritos pelo worker) quando há chave; sem chave, pelo modelo do playbook.
3. A partir das 07:55, lead que ainda não tem mensagem recebe a do modelo do playbook.
4. A partir das 08:00, envia o aviso para o e-mail do seu login (no máximo às 08:30, mesmo com pendências).

Para os 30 leads ficarem prontos pela API até 07:55, o `worker.php` precisa rodar a cada 1 a 2 minutos.

Nada é enviado a leads: o WhatsApp abre com o texto pronto e o envio é seu.

## Mensagens com IA

A API escreve em JSON, com o modelo escolhido em *Configurações* (padrão Haiku 5.5) e cache de prompt. O PHP recusa respostas com fato fora das evidências, preço ou tamanho acima do limite, e marca "revisar com atenção" quando vê número desconhecido, mais de uma pergunta ou link. Cada chamada grava o custo em `ai_usage`, e o limite mensal do cartão de IA interrompe novas chamadas.

Na ficha: *Outro ângulo*, *Encurtar*, *Mais formal* e *Trocar oferta* criam uma nova versão (com opção de usar o Sonnet). *Salvar como exemplo* ensina o estilo daquele playbook. A DM do Instagram só é gerada quando você pede.

## Diagnóstico e score

Sinais, pesos e limiares ficam em `config/diagnosis.php` (ajustáveis pelas chaves `score.pesos` e `score.limiares` na tabela `settings`). Os contatos vêm do próprio site da empresa: home, até três páginas internas e o Linktree, respeitando o `robots.txt`; Instagram e Facebook nunca são acessados. Sem dado que prove, o sinal não é gerado.

## CSS

Depois de mudar classes em `app/Views`, `public/assets/js` ou no protótipo, rode `sh bin/tailwind.sh` (ou `--watch` para o app). O tema comum está em `resources/css/theme.css` e o CSS compilado vai no repositório.

## Protótipo visual

Abra `prototype/index.html` no navegador (não precisa de servidor). Os dados são fictícios e nada é enviado.

## Hospedagem

Passo a passo para cPanel em [docs/INSTALACAO.md](docs/INSTALACAO.md): a instalação é feita pelo navegador (`instalar.php`), usando as dependências de `dist/vendor.zip`. Sempre que o `composer.lock` mudar, rode `docker compose exec app sh bin/empacotar.sh`. Resumo para outros ambientes:

1. Aponte a raiz do domínio para `public/`. Se o painel não deixar, suba o projeto na raiz do site: o `.htaccess` da raiz reescreve tudo para `public/` e nada fora dela é servido.
2. `composer install --no-dev --optimize-autoloader`
3. Crie o `.env` (só banco e `APP_KEY`), rode `php database/migrate.php` e `php bin/criar-usuario.php`.
4. Cron: `cron/worker.php` a cada 1 a 5 minutos e `cron/schedule.php` a cada 5 minutos.

A `APP_KEY` cifra as chaves de API salvas em Configurações. Guarde uma cópia: se ela mudar, essas chaves ficam ilegíveis e precisam ser coladas de novo.

## Conector MCP

Servidor em `/mcp` (SDK `mcp/sdk` 0.10.0, Streamable HTTP sem estado), com 28 ferramentas em `app/Mcp/Tools`, login por token fixo ou OAuth com PKCE. Guia em [docs/MCP.md](docs/MCP.md).
