# Instalação no cPanel (Napoleon Host)

Endereço: `https://cassianogalvao.com.br/scrap`. Os nomes dos menus podem variar um pouco entre temas do cPanel.

## 1. Código (Git Version Control)

cPanel → **Git™ Version Control** → **Create**:

| Campo | Valor |
|---|---|
| Clone a Repository | ligado |
| Clone URL | `https://github.com/DevCassianoGalvao/meuwebscraping.git` |
| Repository Path | `meuwebscraping` (fora de `public_html`) |
| Repository Name | `meuwebscraping` |

Se o repositório for privado, use a chave de leitura (seção **Repositório privado**, no fim).

## 2. Publicar em `/scrap`

Faça tudo **na conta cPanel que hospeda o site `cassianogalvao.com.br`**. Em outra conta, o endereço não funciona.

No Terminal do cPanel, crie um atalho dentro da pasta do site para a pasta `public` do projeto:

```sh
ln -s ~/meuwebscraping/public ~/public_html/scrap
```

- **Não crie a pasta `scrap` antes** pelo Gerenciador de Arquivos. Se ela já existir, o atalho é criado dentro dela; apague a pasta vazia primeiro.
- Se `cassianogalvao.com.br` não for o domínio principal da conta, troque `~/public_html` pela raiz do documento dele (veja em **Domínios**).
- Assim o código e o `.env` ficam fora da pasta pública.

Alternativa, se o atalho der erro 403 ou 404: no passo 1, clone direto em `public_html/scrap` (a pasta não pode existir). O `.htaccess` do projeto bloqueia o acesso ao código; confira a seção "Conferir se está tudo certo". Nesse caso use `cd ~/public_html/scrap` nos comandos.

## 3. PHP

cPanel → **MultiPHP Manager** (ou **Select PHP Version**): o domínio precisa de **PHP 8.2 ou maior**. A troca vale também para o site principal; se ele usa PHP antigo, teste-o depois.
Extensões necessárias: `curl`, `dom`, `json`, `mbstring`, `pdo_mysql`, `sodium`. O instalador avisa se faltar alguma.

## 4. Banco de dados

cPanel → **Bancos de Dados MySQL**:

1. Crie o banco (ex.: `scrap`). O nome final fica com prefixo, como `conta_scrap`.
2. Crie um usuário com senha forte (use o gerador) e anote a senha.
3. **Adicionar usuário ao banco** → marque **Todos os privilégios**.

## 5. Instalar pelo navegador

Abra o endereço do sistema. Na primeira vez ele leva à página **Instalação**:

1. No **Gerenciador de Arquivos**, abra o arquivo `storage/install.key` (o caminho completo aparece na tela) e cole o conteúdo no campo **Código**.
2. Preencha nome, usuário e senha do banco.
3. Escolha o e-mail e a senha (12 caracteres ou mais) com que vai entrar.
4. Clique **Instalar**.

Não precisa de Terminal nem de Composer. Depois que existe um usuário, a página de instalação passa a responder 404.

Com Terminal, a alternativa é `sh bin/instalar.sh`.

## 6. Cron

cPanel → **Cron Jobs**. A tela final da instalação mostra os dois comandos prontos para copiar:

| Frequência | Script |
|---|---|
| `* * * * *` (a cada minuto) | `cron/worker.php` |
| `*/5 * * * *` (a cada 5 minutos) | `cron/schedule.php` |

Se o plano não permitir cron a cada minuto, use o menor intervalo disponível.

O que cada um faz: o `worker` processa coletas, contatos dos sites, Instagram, PageSpeed, diagnóstico e mensagens pela API. O `schedule` roda a rotina da manhã nos dias úteis, envia os e-mails aprovados (modo SMTP, um por vez, na janela de horário) e faz a limpeza diária da LGPD. Em **Configurações → Sistema** aparece quando cada um rodou pela última vez.

## 7. HTTPS

O subcaminho usa o certificado do próprio domínio. Se o site ainda abre sem cadeado, rode **SSL/TLS Status → Run AutoSSL** e ligue **Forçar redirecionamento HTTPS** em **Domínios**.

## 8. No sistema

1. Abra `https://cassianogalvao.com.br/scrap` e entre.
2. **Configurações → Coleta:** token da Apify, "Endereço público do sistema" = `https://cassianogalvao.com.br/scrap`, lugares por dia (sugestão: 45).
3. **Configurações → E-mail:** crie uma conta em cPanel → **Contas de e-mail** e use o servidor SMTP indicado em "Conectar dispositivos" (porta 465 ou 587).
4. **Configurações → Inteligência artificial:** chave da Anthropic.
5. Clique **Testar** em cada cartão.

## Conferir se está tudo certo

- `https://cassianogalvao.com.br/scrap/.env` e `https://cassianogalvao.com.br/scrap/composer.json` devem dar erro (403 ou 404), nunca mostrar conteúdo.
- Cinco minutos depois de cadastrar o cron: `cat ~/meuwebscraping/storage/logs/cron.log` não deve ter erros (vazio é normal).

## Atualizar

cPanel → Git Version Control → **Manage** → aba **Pull or Deploy** → **Update from Remote**. Na primeira visita ao sistema (ou na próxima execução do cron), dependências e tabelas novas entram sozinhas.

## Cópias de segurança

- Guarde o arquivo `.env` fora do servidor. Sem a `APP_KEY`, as chaves salvas ficam ilegíveis.
- Ative o backup diário do banco (cPanel → **Backup** ou **JetBackup**).

## Problemas comuns

| Sintoma | Causa provável |
|---|---|
| Erro 500 em todas as páginas | PHP do domínio abaixo de 8.2, ou instalador não rodado. Veja `storage/logs/php-error.log` |
| `/scrap` dá 404 ou mostra o site principal | Atalho criado em outra pasta ou conta; confira com `ls -l ~/public_html/scrap` |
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
