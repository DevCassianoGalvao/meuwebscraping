# Conector MCP

Endereço: o do sistema seguido de `/mcp` (ex.: `https://cassianogalvao.com.br/scrap/mcp`).

## Conectar no Claude

1. claude.ai → **Personalizar → Conectores → Adicionar conector personalizado**.
2. Nome `Meu Web Scraping` e a URL. Com a tela de verificação verde, avance.
3. O Claude abre o sistema: faça login e clique **Permitir**.

Contas com a opção **Cabeçalhos da requisição** podem, em vez do login, usar o token de *Configurações → Conector MCP*: cabeçalho `Authorization`, valor `Bearer <token>`.

No Claude Code: `claude mcp add --transport http mws https://SEU-ENDERECO/mcp --header "Authorization: Bearer <token>"`.

## Tarefa agendada

Em *Configurações → Conector MCP* há o texto pronto. Dias úteis às 07:37, modelo Haiku, só este conector. Em *Configurações → Inteligência artificial*, deixe **Gerador = Assinatura**.

Se a tarefa falhar, às 07:55 a API escreve o que faltar (só se houver chave) e, às 08:30, o modelo do playbook cobre o resto.

## Se não conectar

- **Cloudflare:** em *Security*, não deixe "Bot Fight Mode" nem desafios valerem para `/scrap/mcp`, `/scrap/oauth/` e `/scrap/.well-known/`.
- **Descoberta não encontrada:** acrescente no `.htaccess` da raiz do site principal, antes das outras regras:

```apache
RewriteEngine On
RewriteRule ^\.well-known/(oauth-protected-resource|oauth-authorization-server|openid-configuration)/scrap(/mcp)?$ /scrap/.well-known/$1 [L]
```

## Segurança

Toda chamada que altera dados vai para o registro de auditoria. Há limite de 60 chamadas por minuto, interruptores por grupo e o botão **Revogar acessos**. Nenhuma ferramenta envia mensagens, apaga leads, tira alguém da supressão ou lê chaves. *Aprovar e-mails pelo MCP* nasce desligado.
