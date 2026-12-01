# LGPD: base legal e regras de dados

Documento de avaliação de legítimo interesse (LIA) do Meu Web Scraping. Revise uma vez por ano ou quando mudar o uso dos dados.

## 1. Finalidade

Encontrar pequenas empresas que podem precisar de site, criativos, sistemas ou automação e oferecer esses serviços com uma abordagem individual, feita por uma pessoa (Cassiano Galvão), um contato por vez.

## 2. Base legal

Legítimo interesse do controlador (art. 7º, IX, da LGPD) para prospecção comercial B2B, com dados de contato **profissionais e públicos** das empresas.

## 3. Teste de necessidade

- Só dados publicados pela própria empresa: nome comercial, categoria, endereço, telefone, site, nota no Google, perfil profissional do Instagram e cadastro público do CNPJ.
- Nada de dados sensíveis, de clientes das empresas ou de autores de avaliações (o coletor do Google Maps roda com essas opções desligadas).
- Nenhum scraper recebe login de Instagram.

## 4. Teste de balanceamento

- O contato tem relação direta com a atividade da empresa e é o tipo de abordagem que um negócio aberto ao público espera receber.
- Volume humano: meta de 20 a 40 contatos por dia, mensagens escritas para cada empresa, no máximo três toques (primeiro contato, dia 3 e dia 7).
- Nada é enviado automaticamente por WhatsApp ou Instagram: o envio é sempre feito por você.
- E-mail só sai depois da sua aprovação (ou é enviado por você pelo Gmail).

## 5. Salvaguardas

| Regra | Como o sistema cumpre |
| --- | --- |
| Identificação clara | Toda mensagem diz quem escreve; o e-mail leva nome e assinatura. |
| Saída fácil (opt-out) | Todo e-mail termina com "Se não fizer sentido, me avisa que não envio mais."; o botão **Não contatar** põe e-mail, telefone, domínio e Instagram na lista de supressão. |
| Supressão permanente | A lista de supressão nunca é apagada e é conferida antes de cada fila, de cada e-mail e na hora do envio pelo SMTP. E-mail que volta (bounce) entra nela sozinho. |
| Retenção mínima | Dado bruto das fontes: apagado após **90 dias**. Lead sem resposta há **12 meses**: anonimizado (some nome, contatos, textos e perfis). Roda todo dia pelo cron (`App\Services\Retention`). |
| Segurança | Chaves cifradas com a APP_KEY, login único com limite de tentativas, sessões fora do `/tmp`, conector MCP com OAuth e registro de todas as ações em `audit_log`. |

## 6. Direitos do titular

Pedido de acesso ou exclusão: procure a empresa em **Leads**, abra a ficha e use **Não contatar**. Para apagar de vez, peça a exclusão e registre o pedido; os dados de contato continuam só na lista de supressão, para garantir que ninguém volte a contatar.

## 7. Conclusão

O interesse é legítimo, o uso é necessário e limitado, e as salvaguardas acima equilibram o impacto sobre as empresas contatadas.
