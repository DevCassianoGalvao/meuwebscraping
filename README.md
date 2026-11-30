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

## Protótipo visual

Abra `prototype/index.html` no navegador (não precisa de servidor). Os dados são fictícios e nada é enviado.

Depois de editar classes no HTML ou JS, recompile o CSS com `sh bin/tailwind.sh` (ou `--watch`). O script baixa o Tailwind standalone para `tools/` na primeira vez; o `prototype/assets/app.css` compilado vai no repositório.

## Hospedagem

1. Aponte a raiz do domínio para `public/`. Se o painel não deixar, suba o projeto na raiz do site: o `.htaccess` da raiz reescreve tudo para `public/` e nada fora dela é servido.
2. `composer install --no-dev --optimize-autoloader`
3. Crie o `.env` (só banco e `APP_KEY`), rode `php database/migrate.php` e `php bin/criar-usuario.php`.
4. Cron: `cron/worker.php` a cada 1 a 5 minutos e `cron/schedule.php` conforme a rotina diária.

A `APP_KEY` cifra as chaves de API salvas em Configurações. Guarde uma cópia: se ela mudar, essas chaves ficam ilegíveis e precisam ser coladas de novo.
