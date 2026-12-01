# Instalação no cPanel (Napoleon Host)

Endereço: `https://scrap.cassianogalvao.com.br`. Os nomes dos menus podem variar um pouco entre temas do cPanel.

## 1. Código (Git Version Control)

cPanel → **Git™ Version Control** → **Create**:

| Campo | Valor |
|---|---|
| Clone a Repository | ligado |
| Clone URL | `https://github.com/DevCassianoGalvao/meuwebscraping.git` |
| Repository Path | `meuwebscraping` (fora de `public_html`) |
| Repository Name | `meuwebscraping` |

Se o repositório for privado, use a chave de leitura (seção **Repositório privado**, no fim).

## 2. Subdomínio

cPanel → **Domínios** → **Criar um novo domínio**:

- Domínio: `scrap.cassianogalvao.com.br`
- **Desmarque** "Compartilhar a raiz do documento"
- Raiz do documento: `meuwebscraping/public`

A raiz precisa terminar em `/public`. Assim o `.env` e o código ficam fora da web.

Se o DNS do domínio não estiver na Napoleon (Cloudflare, Registro.br etc.), crie um registro **A** `scrap` apontando para o IP da hospedagem.

## 3. PHP

cPanel → **MultiPHP Manager** (ou **Select PHP Version**): escolha **PHP 8.2 ou maior** para o subdomínio.
Extensões necessárias: `curl`, `dom`, `json`, `mbstring`, `pdo_mysql`, `sodium`. O instalador avisa se faltar alguma.

## 4. Banco de dados

cPanel → **Bancos de Dados MySQL**:

1. Crie o banco (ex.: `scrap`). O nome final fica com prefixo, como `conta_scrap`.
2. Crie um usuário com senha forte (use o gerador) e anote a senha.
3. **Adicionar usuário ao banco** → marque **Todos os privilégios**.

## 5. Instalar

cPanel → **Terminal**:

```sh
cd ~/meuwebscraping
sh bin/instalar.sh
```

O script instala as dependências, pergunta os dados do banco, cria o `.env`, cria as tabelas, cria o seu usuário e imprime os dois comandos do cron.

## 6. Cron

cPanel → **Cron Jobs**. Cole os dois comandos que o instalador mostrou:

| Frequência | Script |
|---|---|
| `* * * * *` (a cada minuto) | `cron/worker.php` |
| `*/5 * * * *` (a cada 5 minutos) | `cron/schedule.php` |

Se o plano não permitir cron a cada minuto, use o menor intervalo disponível.

## 7. HTTPS

cPanel → **SSL/TLS Status** → marque o subdomínio → **Run AutoSSL**. Depois, em **Domínios**, ligue **Forçar redirecionamento HTTPS** no subdomínio.

## 8. No sistema

1. Abra `https://scrap.cassianogalvao.com.br` e entre.
2. **Configurações → Coleta:** token da Apify, "Endereço público do sistema" = `https://scrap.cassianogalvao.com.br`, lugares por dia (sugestão: 45).
3. **Configurações → E-mail:** crie uma conta em cPanel → **Contas de e-mail** e use o servidor SMTP indicado em "Conectar dispositivos" (porta 465 ou 587).
4. **Configurações → Inteligência artificial:** chave da Anthropic.
5. Clique **Testar** em cada cartão.

## Conferir se está tudo certo

- `https://scrap.cassianogalvao.com.br/.env` deve dar erro (403 ou 404), nunca mostrar conteúdo.
- Cinco minutos depois de cadastrar o cron: `cat ~/meuwebscraping/storage/logs/cron.log` não deve ter erros (vazio é normal).

## Atualizar

1. cPanel → Git Version Control → **Manage** → aba **Pull or Deploy** → **Update from Remote**.
2. Terminal: `cd ~/meuwebscraping && sh bin/atualizar.sh`

## Cópias de segurança

- Guarde o arquivo `.env` fora do servidor. Sem a `APP_KEY`, as chaves salvas ficam ilegíveis.
- Ative o backup diário do banco (cPanel → **Backup** ou **JetBackup**).

## Problemas comuns

| Sintoma | Causa provável |
|---|---|
| Erro 500 em todas as páginas | PHP do subdomínio abaixo de 8.2, ou instalador não rodado. Veja `storage/logs/php-error.log` |
| Lista de arquivos ou página padrão | Raiz do documento não aponta para `meuwebscraping/public` |
| "Update from Remote" reclama de alterações locais | `git status` no Terminal mostra o arquivo alterado |
| Coletas não andam | Cron não cadastrado ou com caminho de PHP diferente do mostrado pelo instalador |

## Repositório privado

No Terminal do cPanel:

```sh
ssh-keygen -t ed25519 -f ~/.ssh/github_scrap -N ""
printf 'Host github.com\n  IdentityFile ~/.ssh/github_scrap\n' >> ~/.ssh/config
chmod 600 ~/.ssh/config
cat ~/.ssh/github_scrap.pub
```

Copie a linha exibida em GitHub → repositório → **Settings → Deploy keys → Add deploy key** (sem permissão de escrita). Depois confirme a conexão com `ssh -T git@github.com` (responda `yes`) e use a Clone URL `git@github.com:DevCassianoGalvao/meuwebscraping.git`.
