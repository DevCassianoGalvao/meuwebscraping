# PRD — Meu Web Scraping: Plataforma de Prospecção Ativa

Nov 30, 2026 · @Cassiano

## Visão geral

O Meu Web Scraping é um web app pessoal, rodando na sua hospedagem (PHP + MySQL), que encontra empresas com cara de cliente, diagnostica o que falta na presença digital de cada uma e entrega uma abordagem pronta para você disparar por WhatsApp ou e-mail com um clique.

**Decisão de arquitetura (30/11/2026):** tudo roda na hospedagem, sem depender do seu PC. A coleta usa o plano Free da Apify (US$ 5 de uso por mês), as mensagens são escritas pelo Claude da sua assinatura, via conector MCP e tarefa agendada, com a API da Anthropic de reserva, e o Instagram vem da API oficial da Meta. De manhã o sistema coleta e escreve sozinho; à tarde você só entra em contato, nesta ordem: WhatsApp, e-mail e, só quando você pedir, DM.

**Problema.** Prospecção ativa manual consome horas: achar empresas, abrir site e Instagram de cada uma, descobrir o que oferecer e escrever mensagem por mensagem. Sem método, a abordagem vira genérica e a taxa de resposta cai.

**Objetivo para 2027.** Transformar prospecção em rotina diária de 30 a 60 minutos: o sistema faz a coleta e o diagnóstico em segundo plano, e você só revisa, aprova e conversa.

**Como funciona, em uma frase.** Você escolhe *onde* (cidade) e *quem* (nicho, CNAE ou termo), a Apify coleta os dados públicos (Google Maps, sites, Instagram, TikTok, CNPJ), o motor de regras aponta as oportunidades, o Claude escreve a estratégia e as mensagens, e você aprova o envio.

**Escopo do MVP**

- Busca por cidade + nicho no Google Maps, com enriquecimento de site e Instagram
- Busca de empresas recém-abertas por cidade + CNAE (dados abertos da Receita Federal)
- Diagnóstico automático com lead score e sugestão de pacote de serviços
- Mensagem personalizada por lead, botão de WhatsApp e fila de e-mails com aprovação
- Pipeline simples (novo → abordado → respondeu → reunião → proposta → ganho/perdido)

**Fora do escopo do MVP:** envio automático de WhatsApp ou DM (risco de banimento), scraper rodando no seu PC, multiusuário, revenda do sistema para terceiros.

## Oferta: o que o sistema pode vender

O catálogo do sistema sai direto do seu site: quatro frentes, um único profissional, 16 anos de mercado e mais de 1.000 projetos ([cassianogalvao.com.br](https://cassianogalvao.com.br/)). Cada frente vira um **módulo de oferta** que o motor de diagnóstico pode recomendar sozinho ou combinado em pacote.

| Módulo | O que inclui (do seu site) | Gatilho típico no lead |
| --- | --- | --- |
| Site (carro-chefe) | Site institucional ou landing page, WordPress ou código próprio | Sem site, site fraco, só Linktree na bio |
| Sistemas e automação com IA | Automações, ferramentas personalizadas, sistemas e painéis sob medida | Muito volume no WhatsApp, agendamento manual, operação B2B, várias unidades |
| Social media e design | Planejamento, legendas, calendário, posts, carrosséis, criativos para anúncios, apresentações (plano mensal) | Instagram parado, visual inconsistente, anúncios ativos com criativo fraco |
| Motion design | Vídeos animados, comerciais, animações para site, redes e anúncios | Anuncia no Meta, vende no TikTok, lançamento ou inauguração |

**Pacotes que o sistema monta**

- **Presença completa:** site + kit de criativos para redes (o exemplo do dentista sem site)
- **Nasce digital:** para empresa recém-aberta — identidade visual, site ou landing e setup do Instagram
- **Operação inteligente:** sistema interno ou automação (agendamento, orçamentos, CRM de leads), para quem não precisa de site
- **Vitrine que vende:** landing ou loja própria + captura de leads + criativos em vídeo, para quem vende no TikTok Shop e Instagram
- **Escala de anúncios:** criativos estáticos + motion + landing para quem já investe em tráfego

**Argumentos fixos em toda mensagem** (tom do seu site: direto, confiante e próximo): você fala direto com quem faz; estratégia, design e desenvolvimento na mesma pessoa; IA para entregar rápido sem template.

Preços não aparecem no site. O sistema terá uma tabela interna de faixas por módulo (você preenche) usada só para priorizar leads, nunca enviada na primeira mensagem.

## Usuário e jornada

O único usuário é você. O sistema faz o trabalho pesado em segundo plano; a única etapa obrigatória sua é a aprovação antes do contato.

*Diagrama (texto) — jornada de um lead:*
1. Fontes: Google Maps (cidade + nicho), CNPJ da Receita (recém-abertas por CNAE), TikTok e Instagram (termo, hashtag ou perfil)
2. Coleta e enriquecimento (Actors da Apify; site, contatos, Instagram)
3. Diagnóstico e score (sem site, Linktree na bio, Instagram parado → nota A/B/C)
4. Estratégia e mensagens (Claude + playbook do nicho; pacote, WhatsApp e e-mail)
5. Você revisa e aprova (edita, aprova ou descarta; um a um ou em lote) — pode voltar ao passo 4 para ajustar e regerar
6. Contato: WhatsApp (abre com a mensagem pronta) ou E-mail (fila com limite diário)
7. Pipeline e follow-up (respondeu → reunião → proposta → ganho, com lembretes)

A busca é assíncrona: você dispara, o sistema avisa quando os leads estiverem diagnosticados e com mensagem pronta.

**Casos de uso principais**

1. *Dentistas em Nova Friburgo:* buscar no Maps, ver quem não tem site, receber a proposta "site + criativos" com mensagem citando a nota e as avaliações do Google.
2. *Empresas abertas no último mês na cidade:* filtrar por CNAE e oferecer o pacote "Nasce digital".
3. *Lojas que vendem no TikTok:* achar perfis vendedores sem site e oferecer vitrine própria + captura de leads.
4. *Distribuidora sem dor de site:* o diagnóstico aponta operação manual e sugere sistema interno ou automação, não site.
5. *Rotina diária:* abrir a fila de aprovação, aprovar 20 a 40 abordagens, clicar nos WhatsApps e liberar os e-mails.

## Rotina diária e Campanhas

Em todo dia útil, o cron da hospedagem roda a campanha do dia e, até as 8h, entrega na **Fila do dia** os melhores leads com WhatsApp e e-mail já escritos. Seu PC não participa de nada.

| Horário (dias úteis) | O que o sistema faz |
| --- | --- |
| 06:00 | Escolhe a campanha do dia e dispara o Google Maps na Apify, um run por bairro, até o limite diário |
| 06:00 a 07:00 | O webhook da Apify avisa o fim de cada run; o worker importa, deduplica e descarta quem já foi contatado ou pediu para sair |
| 07:00 a 07:30 | Enriquecimento: contatos do site (PHP próprio), Instagram (API da Meta) e PageSpeed; depois diagnóstico e nota |
| 07:30 | A tarefa agendada do Claude (Haiku, pela sua assinatura) usa o conector MCP para escrever WhatsApp e e-mail dos melhores leads (ex.: 30) |
| 08:00 | O cron confere: lead ainda sem mensagem recebe uma pela API (Haiku) ou pelo template. Depois você recebe um e-mail: "30 leads prontos para hoje", com link para a Fila do dia |
| Tarde | Você faz os WhatsApps e aprova os e-mails, no PC ou no celular |
| 14:00 a 18:00 | O cron envia os e-mails aprovados, espaçados |

**Campanha: o que você define**

- **Alvo:** termos de busca (ex.: "dentista", "clínica odontológica"), cidade e lista de bairros para a busca fatiada
- **Playbook:** qual estratégia de oferta usar
- **Filtros:** só sem site ou com site fraco, nota mínima, mínimo de avaliações, só com celular, nomes a excluir (redes e franquias)
- **Volume:** nota mínima para entrar na fila e quantidade de leads por dia
- **Dias da semana:** rodízio de nichos (ex.: segunda dentistas, terça advogados, quarta restaurantes)
- **Status:** ativa ou pausada

**Esgotamento:** cada campanha guarda quais bairros já varreu. Quando uma busca traz poucos leads novos, o painel avisa e sugere o próximo bairro, cidade vizinha ou nicho.

**Fila do dia:** cartões ordenados por nota, cada um com nome, nota do Google, sinais, oferta sugerida, a mensagem de WhatsApp editável e os botões *WhatsApp*, *Enviei*, *Aprovar e-mail* e *Gerar DM* (só aparece se houver Instagram). O que você não abordar fica para o dia seguinte, marcado como pendente.

## Fontes de dados: Actors da Apify

Seis Actors cobrem tudo o que o MVP precisa, mas no MVP só dois deles são usados de verdade, para caber no plano Free. A Apify é um marketplace de ferramentas prontas ("Actors") que você executa por API; o sistema só dispara o Actor, espera terminar e importa o resultado ([apify.com](https://apify.com/)).

| Etapa | Actor | O que entrega para o sistema | Preço de referência |
| --- | --- | --- | --- |
| Descoberta local | [Google Maps Scraper](https://apify.com/compass/crawler-google-places) `compass/crawler-google-places` | Nome, categoria, endereço, telefone, site, nota, nº de avaliações, horários, placeId; opcional: contatos do site e perfis sociais | A partir de US$ 1,50 / 1.000 lugares; contatos e perfis sociais cobrados por evento |
| Contatos do site | [Contact Details Scraper](https://apify.com/vdrmota/contact-info-scraper) `vdrmota/contact-info-scraper` | E-mails, telefones, Instagram, Facebook, LinkedIn, WhatsApp; segue páginas do Linktree | A partir de US$ 1,05 / 1.000 páginas |
| Instagram | `apify/instagram-profile-scraper` (oficial) ou alternativa da comunidade | Bio, seguidores, nº de posts, link da bio, categoria do negócio, posts recentes | ≈ US$ 1,75 a 2,60 / 1.000 perfis ([exemplo](https://apify.com/omaraw/instagram-profile-scraper)) |
| TikTok | [TikTok Scraper](https://apify.com/clockworks/tiktok-scraper) `clockworks/tiktok-scraper` | Busca por termo, hashtag ou perfil; `bioLink`, seguidores (`fans`), `ttSeller` e `commerceUserInfo` (sinal de vendedor) | A partir de US$ 1,70 / 1.000 resultados |
| Empresas novas (CNPJ) | [Newly Opened Brazilian Companies](https://apify.com/gangary/new-brazilian-companies) `gangary/new-brazilian-companies` | CNPJs ativos abertos após uma data, por CNAE, UF e município | US$ 0,80 / 1.000 empresas + US$ 0,005 por execução |
| Dados do CNPJ | [CNPJ Lookup em lote](https://apify.com/gazidev/brazil-cnpj-lookup) `gazidev/brazil-cnpj-lookup` | Razão social, nome fantasia, CNAE, endereço, porte, Simples/MEI, sócios | US$ 0,40 / 1.000 empresas |

**Decisão: a Apify fica só com o Google Maps e o CNPJ.** O resto sai de graça direto do PHP da hospedagem:

- **Contatos do site (PHP próprio):** o worker baixa a home e até 3 páginas internas (contato, sobre, fale conosco), com timeout de 10 s e respeitando o robots.txt. Extrai e-mails, links de WhatsApp, Instagram, Facebook e Linktree (seguindo o Linktree), e de quebra checa HTTPS, meta viewport e ano do copyright para o sinal `site_fraco`. Substitui o enriquecimento pago do Maps e o Contact Details Scraper.
- **Instagram:** API oficial da Meta, detalhada abaixo, com o scraper da Apify só como reserva.
- **Dados do CNPJ:** APIs públicas e gratuitas que servem a base aberta da Receita (como a BrasilAPI) no lugar do lookup pago; a Apify fica só com a descoberta de empresas novas.
- **TikTok:** sai do MVP. Entra depois, se sobrar crédito no mês.

### Instagram pela API oficial da Meta

A Business Discovery da Meta devolve dados de outras contas profissionais do Instagram sem raspar nada e sem risco para a sua conta ([documentação](https://developers.facebook.com/documentation/instagram-platform/instagram-api-with-facebook-login/business-discovery)). A maioria dos negócios usa conta profissional, então cobre bem o público do sistema.

- **O que traz:** seguidores, número de posts, bio, site e posts recentes com curtidas e comentários, o suficiente para os sinais `instagram_parado` e `sem_site`.
- **O que você precisa:** o seu Instagram como conta profissional ligado a uma Página do Facebook, um app no painel de desenvolvedores da Meta e um token de longa duração colado no cartão Instagram das Configurações. O painel avisa antes de o token vencer.
- **Limites:** só contas profissionais; contas com restrição de idade não retornam. Há limite de chamadas por hora (um guia cita 200 por token, [SocialCrawl](https://www.socialcrawl.dev/blog/instagram-scraping-2026)), então o worker enfileira e espaça as consultas. 30 a 60 perfis por dia ficam muito abaixo disso.
- **De onde vem o @:** do link no site (scraper PHP) ou dos dados do Maps. Sem @ encontrado, o lead segue sem Instagram.
- **Reserva:** conta pessoal ou erro na API cai para o Instagram Profile Scraper da Apify, dentro do crédito Free.
- **Regra fixa:** nenhum scraper recebe login de Instagram, nem o seu nem o de uma conta secundária.

**Fase 3 (opcional):** um scraper da Biblioteca de Anúncios da Meta (vários na Store, a partir de ≈ US$ 0,30 / 1.000 anúncios, ex.: [automation-lab](https://apify.com/automation-lab/facebook-ads-library)) mostra quem já investe em tráfego, o sinal mais forte de verba. A análise de velocidade do site fica fora da Apify: a API PageSpeed Insights do Google, chamada direto do PHP.

**Como o sistema chama a API** ([docs](https://docs.apify.com/api/v2))

- Autenticação pelo header `Authorization: Bearer <token>`, com o token guardado fora da pasta pública.
- Sempre assíncrono: `POST /v2/actors/{actor}/runs` devolve `defaultDatasetId`; um webhook da Apify avisa o sistema quando o run termina e o cron faz polling como plano B. O modo síncrono corta em 300 segundos, curto demais para buscas grandes.
- Resultados em `GET /v2/datasets/{id}/items` com `offset` e `limit`, gravados em lote no MySQL.
- Em erro 429, backoff exponencial começando em 500 ms.

**Exemplo de input do Google Maps** (confira os nomes exatos na aba *Input* do Actor antes de codar):

```json
{
  "searchStringsArray": ["dentista"],
  "locationQuery": "Nova Friburgo, RJ, Brasil",
  "maxCrawledPlacesPerSearch": 100,
  "language": "pt-BR",
  "scrapeContacts": false
}
```

**Limites que moldam o sistema**

- Sem localização, o Maps devolve no máximo cerca de 120 lugares, e cada execução aceita uma única localização: o sistema cria um run por cidade.
- O enriquecimento de redes sociais dentro do Maps sai caro no plano Free (US$ 10 por 100 perfis no exemplo da página); o sistema extrai o @ pelos contatos do site e passa no scraper de Instagram, bem mais barato.
- Actors da comunidade podem ser descontinuados. Os IDs dos Actors ficam numa tabela de configuração, para trocar sem mexer no código.

**Plano Free da Apify:** US$ 5 de uso por mês, até 5 execuções simultâneas; quando o crédito acaba, o acesso fica bloqueado até o próximo ciclo, sem cobrança extra ([preços](https://apify.com/pricing)). Os preços "a partir de" das páginas dos Actors valem para os planos maiores; no Free podem ser um pouco mais altos, então o painel grava o custo real de cada run e para de agendar coletas ao chegar em US$ 4,50 no mês.

## Scraper próprio do Google Maps (gosom): avaliado e adiado

O scraper gratuito do vídeo ([gosom/google-maps-scraper](https://github.com/gosom/google-maps-scraper), via [kit da Playbook Lab](https://github.com/vzbaggio/google-maps-scraper-kit)) ficou fora: ele precisa de Docker e navegador headless, que a hospedagem compartilhada não roda, e a decisão é não depender do seu PC. Com o Maps custando ≈ US$ 1,50 por 1.000 lugares na Apify, o volume da rotina diária cabe no plano Free. Se um dia o volume crescer, o gosom pode voltar num VPS como um segundo adaptador de `GoogleMapsSource`, sem mudar o resto do sistema.

**Duas ideias do vídeo que entram no sistema mesmo assim**

- **Busca fatiada por bairro:** buscar bairro por bairro traz mais resultados que uma busca só pela cidade. O sistema ganha uma tabela de bairros (ou uma grade de coordenadas com raio) por cidade e junta tudo pelo `place_id`.
- **Limpeza de categoria:** remover o que não é do nicho (no vídeo, personal trainers e academias numa busca de pilates). Uma regra compara a `categoryName` com o playbook, e o Haiku decide os casos ambíguos.

## Fonte CNPJ: empresas recém-abertas

O sistema vai rodar uma busca quinzenal de CNPJs novos por cidade e CNAE via Apify, sem baixar a base da Receita na hospedagem. A Receita publica o cadastro completo como dados abertos todo mês, mas são arquivos de vários gigabytes, pesados demais para uma hospedagem compartilhada ([exemplo de Actor que explica isso](https://apify.com/foxlabs/brazil-company-data)).

**Fluxo "Radar de novas empresas"**

1. Você cadastra combinações cidade × CNAE (ex.: Nova Friburgo × 8630-5/04 odontologia; Nova Friburgo × 56 alimentação).
2. A cada duas semanas, o cron dispara o [Actor de empresas novas](https://apify.com/gangary/new-brazilian-companies) com `municipio`, `cnae` (aceita prefixo, ex.: `56`) e `desde` = data da última busca.
3. Os CNPJs novos passam no [lookup em lote](https://apify.com/gazidev/brazil-cnpj-lookup) para trazer endereço, porte, MEI e contatos do cadastro.
4. O sistema cruza com o Google Maps (nome fantasia + cidade) e com o Instagram para ver se a empresa já tem presença digital.
5. Entra no diagnóstico com o sinal `empresa_nova` e o playbook "Nasce digital".

**Cuidados com essa fonte**

- **Defasagem:** o índice é um retrato mensal, então uma empresa aberta esta semana só aparece após a próxima atualização. Trate como "aberta nos últimos 30 a 90 dias".
- **Filtro só pelo CNAE principal:** secundários não entram na busca.
- **Contatos do cadastro:** o Actor de descoberta só informa *se* há e-mail e telefone; os dados vêm do lookup. Muitas vezes o e-mail é do contador que abriu a empresa. O sistema marca como `email_provavel_contador` quando o mesmo e-mail aparece em vários CNPJs e prefere o contato achado no Maps ou no Instagram.
- **MEI e pessoa física:** em MEI, o nome da empresa costuma ser o nome do dono. Aplique as regras de LGPD da seção própria e nunca guarde mais do que o necessário.

**Alternativas avaliadas:** APIs comerciais como a da [CNPJá](https://cnpja.com/api/open) têm pesquisa avançada por data de abertura, e plataformas como EmpresAqui têm filtro por data na interface. Ficam como plano B se o Actor da comunidade sair do ar; o código de integração fica isolado num adaptador `CnpjSource` para a troca ser simples.

## TikTok e TikTok Shop

O TikTok entra como fonte nacional de lojistas, não como busca por cidade, usando o TikTok Scraper geral da Apify. Os scrapers específicos de TikTok Shop na Store cobrem os EUA e alguns países asiáticos; nenhum dos que verifiquei lista o Brasil ([exemplo](https://apify.com/sian.agency/tiktok-shop-scraper), [outro](https://apify.com/jmlp/tiktok-shop-scraper)).

**Por que vale o esforço:** o TikTok Shop chegou ao Brasil em maio de 2025 e o volume diário de vendas cresceu 102 vezes até maio de 2026 ([TikTok Newsroom](https://newsroom.tiktok.com/tiktok-shop-cresce-102-vezes-em-seu-primeiro-ano-no-brasil?lang=pt-BR)). O BTG estima R$ 20 bilhões anualizados em 2026 ([InvestNews](https://investnews.com.br/negocios/tiktok-shop-e-novato-no-e-commerce-mas-tem-licoes-para-amazon-e-mercado-livre/amp/)). Muitos desses vendedores são pequenos e vivem só dentro da plataforma, sem site nem base de clientes própria.

**Como encontrar vendedores**

1. Rodar o [TikTok Scraper](https://apify.com/clockworks/tiktok-scraper) com termos e hashtags por nicho (ex.: `#tiktokshopbrasil`, `#achadinhos`, "moda fitness", "semijoias").
2. Filtrar autores com `ttSeller = true` ou `commerceUserInfo.commerceUser = true`.
3. Usar `locationCreated` dos vídeos para manter só contas no Brasil; cidade, quando houver, sai da bio.
4. Classificar o `bioLink`: vazio, Linktree, link de WhatsApp ou site próprio. Os três primeiros são oportunidade.
5. Opcional: buscar o mesmo @ no Instagram para pegar contato e ver se há site.

**O que oferecer (playbook "Vitrine que vende")**

- Site ou landing própria com catálogo e botão de WhatsApp, para não depender só da plataforma
- Captura e gestão de leads: formulário, lista de clientes, mensagens de recompra (sistema simples ou automação)
- Criativos em vídeo e motion para lives e anúncios
- Automação de atendimento no WhatsApp para dúvidas repetidas

**Limite:** o TikTok raramente expõe e-mail ou telefone. O contato costuma ser a DM ou o link da bio, então esses leads entram no pipeline com o canal "manual" quando não houver WhatsApp.

## Motor de diagnóstico e lead score

O diagnóstico é feito por regras em PHP, sem IA: é grátis, instantâneo e auditável. Cada regra gera um **sinal** com a evidência que o provou; a IA só entra depois, para transformar sinais em argumento.

**Sinais do MVP** (limiares editáveis em Configurações)

| Sinal | Como detectar | Pontos | Oferta que puxa |
| --- | --- | --- | --- |
| `sem_site` | Maps sem `website` e Instagram sem link de site | +30 | Site |
| `site_e_rede_social` | `website` aponta para instagram.com, facebook.com, linktr.ee ou wa.me | +25 | Site ou landing |
| `vendedor_tiktok_sem_site` | `ttSeller` verdadeiro e `bioLink` vazio, Linktree ou WhatsApp | +25 | Vitrine que vende |
| `empresa_nova` | Data de abertura do CNPJ há ≤ 90 dias | +20 | Nasce digital |
| `site_fraco` | Sem HTTPS, sem meta viewport, PageSpeed mobile < 50 ou copyright antigo | +20 | Redesign |
| `instagram_parado` | Último post há mais de 45 dias | +15 | Social media |
| `operacao_complexa` | Várias unidades no Maps, porte EPP ou maior, ou CNAE B2B (atacado, indústria, logística) | +15 | Sistema interno |
| `sem_instagram` | Nenhum @ achado no Maps nem no site | +10 | Setup de redes |
| `reputacao_baixa` | Nota < 4,3 ou menos de 15 avaliações | +10 | Automação de pedido de avaliação |
| `alto_volume_atendimento` | Mais de 150 avaliações e atendimento só por WhatsApp | +10 | Automação de agendamento |
| `sem_botao_whatsapp` | Site sem link wa.me ou api.whatsapp.com | +8 | Ajuste de site |
| `reviews_sem_resposta` | Menos de 20% das avaliações com resposta do dono | +5 | Gestão e automação |

**Lead score (0 a 100) = Necessidade + Capacidade + Encaixe + Contato**

- **Necessidade (até 40):** soma dos pontos dos sinais, com teto de 40.
- **Capacidade (até 25):** volume de avaliações, seguidores, anúncios ativos na Meta, porte do CNPJ. Quem anuncia tem verba.
- **Encaixe (até 20):** prioridade do nicho no playbook (você define quais nichos quer mais).
- **Contato (até 15):** celular com provável WhatsApp +10, e-mail do domínio da empresa +5, só telefone fixo +3.

**Faixas:** A ≥ 70 (abordar esta semana), B de 50 a 69 (abordar depois), C < 50 (arquivar). Os pesos começam com esses valores e são recalibrados depois de 4 semanas olhando quem respondeu.

**Regras de dados que evitam erro**

- **WhatsApp:** número brasileiro com 11 dígitos e 9 após o DDD é marcado como celular; fixo pode ter WhatsApp Business, então fica como "incerto".
- **Deduplicação:** a mesma empresa vinda de fontes diferentes é unida por `placeId`, CNPJ, domínio do site, telefone normalizado ou @ do Instagram, nessa ordem.
- **Evidência guardada:** cada sinal salva o fato que o gerou ("nota 4,8 com 230 avaliações; bio leva a linktr.ee"). A mensagem cita esses fatos, e você confere antes de aprovar.

## Playbooks por tipo de empresa

Cada lead recebe um playbook antes de ir para a IA: ele define qual dor procurar, o que oferecer primeiro e o que deixar para o upsell. É assim que uma distribuidora recebe proposta de sistema interno e não de site.

**Como o playbook é escolhido:** pelo prefixo do CNAE quando houver CNPJ; senão, pela `categoryName` do Google Maps ou por palavras-chave da bio. Os sinais do diagnóstico podem trocar a oferta principal (ex.: dentista que já tem site bom passa para "social media + automação de agendamento").

| Playbook | Nichos (CNAE de exemplo) | Dor provável | Oferta principal | Upsell | Gancho da mensagem |
| --- | --- | --- | --- | --- | --- |
| Saúde e bem-estar | Dentistas 8630-5/04, fisioterapia 8650-0/04, nutrição 8650-0/02, psicologia 8650-0/03, clínicas | Agenda depende do WhatsApp; site não passa confiança | Site com agendamento | Criativos mensais; lembrete automático de consulta | Nota alta no Google sem site para converter quem pesquisa |
| Profissionais liberais | Advocacia 6911-7/01, contabilidade 6920-6/01, arquitetura, consultoria | Autoridade online fraca; triagem manual de clientes | Site institucional de autoridade | Automação de triagem; portal de documentos para clientes | Quem procura um advogado pesquisa antes no Google |
| Alimentação | Restaurantes 5611-2/01, lanchonetes, delivery, confeitarias | Pedidos bagunçados no WhatsApp; fotos fracas | Cardápio digital com pedido via WhatsApp | Social media; motion para Reels | Cardápio que vende sozinho fora do iFood |
| Beleza e estética | Salões e barbearias 9602-5/01, estética | Agendamento manual, horários vazios | Agendamento online + site simples | Criativos; automação de retorno de clientes | Agenda cheia sem responder mensagem a toda hora |
| Imobiliário | Imobiliárias e corretores 6821-8/01 | Leads de portais se perdem; imóveis mal apresentados | Site com imóveis + landing por empreendimento | Motion de tour; CRM de leads | Cada imóvel com página própria e lead direto no WhatsApp |
| Varejo local | Lojas de vestuário 4781-4/00, presentes, ótica, pet | Depende de Instagram; sem catálogo | Catálogo online com WhatsApp | Social media mensal; anúncios | Catálogo para mandar no direct em vez de foto por foto |
| Educação e fitness | Academias 9313-1/00, escolas de idiomas, cursos | Matrículas sazonais; leads não recebem retorno | Landing de matrícula | Automação de follow-up; motion | Campanha de matrícula pronta para janeiro |
| Serviços técnicos | Construção, reformas, energia solar, manutenção | Orçamento lento, sem portfólio online | Site com portfólio + formulário de orçamento | Sistema de orçamentos; criativos de antes e depois | Orçamento qualificado chegando organizado |
| Operação B2B | Atacado e distribuição (CNAE 46), indústria, logística | Planilhas, pedidos por telefone, retrabalho | Sistema interno ou automação | Painel de indicadores; integrações | Quanto tempo a equipe perde digitando pedido |
| Vendedor de TikTok Shop | Lojas sem CNPJ local definido | Depende 100% da plataforma | Vitrine própria + captura de leads | CRM de recompra; motion para lives | Clientes que compram uma vez e somem |
| Empresa recém-aberta | Qualquer CNAE com `empresa_nova` | Começar do zero online | Pacote Nasce digital (identidade + site + Instagram) | Social media mensal | Abrir as portas já sendo encontrado no Google |

**Cada playbook guarda no banco:** prefixos de CNAE, palavras-chave, prioridade (vale no score), oferta principal, upsells, dores, objeções comuns e instruções de tom para a IA. Você edita tudo pela tela de Playbooks, sem mexer em código.

## Motor de estratégia e mensagens (Claude)

O Claude recebe um pacote fechado por lead e devolve um JSON validado pelo PHP; nada vai para o cliente sem passar pela sua aprovação. Se a IA estiver indisponível, o sistema usa templates por playbook com variáveis, para a rotina nunca parar.

**Entrada (montada pelo PHP)**

- Dados do lead: nome, nicho, cidade, nota e nº de avaliações, site, @, seguidores, data de abertura
- Sinais com evidência e o lead score
- Playbook escolhido (dores, oferta principal, upsells, objeções, tom)
- Seu perfil fixo: serviços, diferenciais, tom de voz, assinatura e links de portfólio por nicho

**Saída esperada**

```json
{
  "oferta_principal": { "modulo": "site", "por_que": "..." },
  "pacote": ["site", "criativos_redes"],
  "resumo_para_voce": "2 a 3 frases com o diagnóstico",
  "angulo": "a ideia central da abordagem",
  "whatsapp": "até 600 caracteres",
  "email_assunto": "até 60 caracteres",
  "email_corpo": "texto simples, até 120 palavras",
  "followups": [
    { "dia": 3, "canal": "whatsapp", "texto": "..." },
    { "dia": 7, "canal": "email", "texto": "..." }
  ],
  "objecoes_provaveis": ["..."],
  "fatos_citados": ["nota 4,8 com 230 avaliações"],
  "confianca": 0.8
}
```

**Regras fixas no prompt de sistema**

- Citar no máximo dois fatos, e só fatos presentes nas evidências; `fatos_citados` permite ao PHP conferir que cada um existe no banco.
- Primeira pessoa, tom do seu site, sem preço, sem promessa de resultado, sem elogio vazio.
- Uma única pergunta no final, fácil de responder (ex.: "Faz sentido eu te mandar 2 exemplos de sites de clínicas que fiz?").
- No e-mail, identificação completa e uma linha de saída ("Se não fizer sentido, me avisa que não envio mais").
- `confianca` abaixo de 0,6 coloca o lead numa fila "revisar com atenção".

**Modelo:** Claude Haiku 5.5 por padrão, para mensagens e classificações, trocado por uma lista em Configurações (Haiku 5.5 ou Sonnet 5.5). Os IDs dos modelos ficam num arquivo de configuração, então incluir um modelo novo no futuro é uma linha. O prompt de sistema e o perfil fixo são iguais para todos os leads, então entram em cache de prompt nas chamadas à API.

**Botões na ficha do lead:** regerar com outro ângulo, encurtar, mais formal, trocar a oferta principal. Cada versão fica salva.

## IA: créditos da API da Anthropic

**Atualização: a API vira reserva.** As mensagens do dia passam a ser escritas pelo Claude da sua assinatura, numa tarefa agendada com o Haiku que usa o conector MCP do sistema (seção seguinte). A API da Anthropic fica com US$ 5 de crédito para três casos: o botão *Gerar DM* instantâneo, o *Regerar* e as manhãs em que a tarefa agendada falhar. Em Configurações, o campo *Gerador de mensagens* escolhe entre "Assinatura (tarefa agendada via MCP)" e "API".

**Decisão: o modelo padrão é o Claude Haiku 5.5.** As mensagens saem da API da Anthropic, paga com créditos pré-pagos no Console, e custam ≈ US$ 0,60 por mês no ritmo de 30 leads por dia. O modelo é escolhido numa lista em Configurações; trocar para o Sonnet 5.5 depois é um clique.

| Uso | Modelo | Custo estimado |
| --- | --- | --- |
| WhatsApp + e-mail de um lead (≈ 3.000 tokens de entrada, 1.200 de saída) | Sonnet 5.5 (US$ 2 / US$ 10 por milhão) | ≈ US$ 0,018 |
| O mesmo lead | Haiku 5.5 (US$ 0,10 / US$ 0,50 por milhão) | ≈ US$ 0,001 |
| 660 leads por mês (30 por dia útil) | Sonnet 5.5 | ≈ US$ 12 |
| 660 leads por mês | Haiku 5.5 | ≈ US$ 0,60 |
| DM sob demanda | Sonnet 5.5 | ≈ US$ 0,01 cada |

Preços da [tabela da Claude Platform](https://platform.claude.com/docs/en/about-claude/pricing).

- **Configuração:** você cola a chave da API no cartão "Inteligência artificial" da tela Configurações, clica em *Testar* e escolhe o modelo. Defina também um limite mensal no Console da Anthropic (ex.: US$ 5); US$ 5 de crédito inicial duram vários meses com o Haiku.
- **Rotina da manhã:** chamadas normais, uma por lead, às 7h30, para as mensagens estarem prontas às 8h. O prompt de sistema e o seu perfil são iguais para todos os leads e entram em cache, o que barateia a entrada.
- **DM sob demanda:** o botão *Gerar DM* faz uma chamada direta, com o mesmo modelo escolhido, e a resposta chega em segundos.
- **Qualidade com o Haiku:** como ele é menor, o prompt traz 2 ou 3 exemplos de mensagens boas por playbook, escritos ou aprovados por você. Se alguma mensagem sair fraca, o botão *Regerar* pode usar o Sonnet só naquele lead.
- **Sua assinatura do Claude** continua servindo para construir o sistema com o Claude Code. O login dela não pode ir no código PHP; sistemas próprios usam chave de API ([termos](https://code.claude.com/docs/en/legal-and-compliance)).

## MCP do Meu Web Scraping

O sistema expõe um servidor MCP próprio em `https://<seu-domínio>/mcp`, adicionado no Claude como conector personalizado. Com ele, você opera o sistema conversando com o Claude no PC ou no celular, e as mensagens do dia saem da sua assinatura, sem API. O MCP prepara e organiza o trabalho, mas nunca dispara contato: enviar continua sendo um clique seu no painel.

**Por que funciona na hospedagem:** conectores personalizados com MCP remoto existem nos planos Pro e Max e valem no claude.ai, no Desktop e nos apps de celular. O servidor só precisa estar acessível pela internet pública ([Central de Ajuda](https://support.claude.com/en/articles/11175166-get-started-with-custom-connectors-using-remote-mcp)). O SDK oficial de PHP, da PHP Foundation com o Symfony, suporta o transporte Streamable HTTP ([documentação](https://php.sdk.modelcontextprotocol.io/)).

### Ferramentas

| Grupo | Ferramenta | O que faz | Tipo |
| --- | --- | --- | --- |
| Leads | `leads_do_dia` | Fila de hoje com nota, sinais e status (sem mensagem, pronto, abordado) | Leitura |
| Leads | `buscar_leads` | Filtros: cidade, bairro, nicho, faixa, sinal, etapa, texto, período; até 50 por página | Leitura |
| Leads | `ver_lead` | Ficha completa: dados, sinais com evidência, score, playbook, mensagens e histórico | Leitura |
| Mensagens | `leads_sem_mensagem` | Pacote pronto para escrever: dados, evidências, playbook, seu perfil, regras e exemplos aprovados | Leitura |
| Mensagens | `salvar_mensagens` | Grava WhatsApp, assunto, e-mail, follow-ups, oferta e fatos citados como rascunho; o PHP confere os fatos | Escrita |
| Mensagens | `salvar_dm` | Grava uma DM pedida por você na conversa | Escrita |
| Mensagens | `adicionar_exemplo` | Salva uma mensagem que você gostou como exemplo do playbook | Escrita |
| Pipeline | `mudar_etapa` | Etapa, nota e data da próxima ação | Escrita |
| Pipeline | `adicionar_nota` | Anotação livre no lead | Escrita |
| Pipeline | `follow_ups_do_dia` | Quem precisa de retorno hoje e em qual canal | Leitura |
| Pipeline | `descartar_lead` / `nao_contatar` | Tira da fila; o segundo coloca na lista de supressão | Escrita |
| Campanhas | `listar_campanhas` / `ver_campanha` | Campanhas, bairros varridos e rendimento | Leitura |
| Campanhas | `criar_campanha` / `editar_campanha` | Alvo, bairros, filtros, volume e dias da semana | Escrita |
| Campanhas | `pausar_campanha` / `ativar_campanha` | Liga e desliga | Escrita |
| Campanhas | `rodar_campanha_agora` | Enfileira uma coleta, respeitando o teto da Apify, e devolve o número do job | Escrita |
| Campanhas | `sugerir_proximos_bairros` | Bairros e cidades vizinhas ainda não varridos | Leitura |
| Playbooks | `listar_playbooks` / `ver_playbook` / `editar_playbook` | Ofertas, dores, objeções e tom por nicho | Leitura e escrita |
| Análise | `metricas` | Respostas, reuniões e ganhos por período, nicho, playbook, sinal ou canal | Leitura |
| Análise | `gastos_do_mes` | Apify e API da Anthropic, com o teto de cada um | Leitura |
| Análise | `status_do_sistema` | Últimas execuções, jobs com erro, saldo da Apify, validade do token da Meta | Leitura |
| E-mail | `emails_para_aprovar` | Lista o que está esperando aprovação | Leitura |
| E-mail | `aprovar_emails` | Enfileira o envio; **desligado por padrão**, liga em Configurações se um dia quiser | Escrita |

**Fora do MCP, de propósito:** enviar WhatsApp ou DM, enviar e-mail direto, apagar leads ou campanhas, tirar alguém da lista de supressão, ler ou trocar chaves de API.

### Segurança

- **Autenticação por token:** no conector, escolha "No sign in" e adicione um cabeçalho `Authorization: Bearer <token>`, opção prevista para servidores que usam token fixo em vez de OAuth. O token é gerado e revogado no cartão *Conector MCP* de Configurações.
- **Permissões por grupo:** cada grupo de ferramentas tem um interruptor em Configurações.
- **Registro de auditoria:** toda chamada de escrita vai para a tabela `audit_log` com ferramenta, parâmetros e resultado, visível no cartão do conector.
- **Limites:** até 60 chamadas por minuto, respostas paginadas e sempre rápidas. Ações demoradas viram job e devolvem o número dele.
- **Anotações MCP:** ferramentas de leitura marcadas como `readOnlyHint` e as de escrita com descrição clara, para o Claude pedir confirmação quando fizer sentido.

### Tarefa agendada das mensagens (Haiku, pela assinatura)

Em claude.ai, crie uma tarefa agendada com o modelo Claude Haiku 5.5, só com o conector Meu Web Scraping incluído, em dias úteis às 07:37 (fora da hora cheia, para não atrasar). Prompt:

```text
Você escreve as mensagens de prospecção do Cassiano Galvão.
1. Chame leads_sem_mensagem com limite 30.
2. Para cada lead, siga as regras, o playbook e os exemplos que vêm na resposta.
   Escreva o WhatsApp (até 600 caracteres) e o e-mail (assunto até 60 caracteres,
   corpo até 120 palavras). Não escreva DM.
3. Use só fatos presentes nas evidências do lead e liste-os em fatos_citados.
4. Salve com salvar_mensagens, um lead por vez.
5. Termine com um resumo: quantos salvos e quantos com erro.
```

**Plano B automático:** às 07:55 o cron confere a fila. Lead ainda sem mensagem recebe uma pela API (Haiku) ou, sem crédito, pelo template do playbook. O e-mail das 08:00 diz quem escreveu cada lote.

**Cuidados:** as tarefas agendadas consomem o limite da sua assinatura e estão em *research preview*, por isso o plano B existe. Nada de DM automática: DM continua sendo pedida por você, no painel ou na conversa.

### Implementação

- `public/mcp.php` como ponto de entrada; uma classe por ferramenta em `app/Mcp/Tools/`, chamando os mesmos serviços usados pelas telas (nada duplicado).
- SDK oficial `mcp/sdk` com a versão fixada no Composer, porque ainda é experimental antes da 1.0. O transporte é Streamable HTTP sem estado, com respostas JSON e sem conexão longa, o que combina com a hospedagem compartilhada.
- Respostas com texto curto para leitura e `structuredContent` com os dados.
- Testes com o MCP Inspector (`npx @modelcontextprotocol/inspector`) antes de conectar no Claude.

**Exemplos de uso na conversa:** "quais os 5 melhores leads de hoje e por quê?", "cria uma campanha de advogados em Petrópolis para terças", "escreve uma DM para a clínica X citando o Instagram dela e salva", "qual nicho respondeu mais este mês?".

## Canais de contato: WhatsApp e e-mail

O WhatsApp sai sempre por um clique seu; o e-mail sai por uma fila que só envia o que você aprovou, em ritmo controlado. As duas escolhas protegem o seu número e o seu domínio.

### WhatsApp

- **Botão na ficha e na lista:** abre `https://wa.me/55DDDNUMERO?text=<mensagem codificada>` em nova aba, com a mensagem da estratégia já escrita. Você só revisa e aperta enviar.
- **Registro:** o clique grava o evento `whatsapp_aberto`; um botão "enviei" move o lead para *Abordado* e agenda o follow-up.
- **Sem disparo automático:** APIs não oficiais de WhatsApp violam os termos e levam a banimento do número. A API oficial só permite iniciar conversa com modelos aprovados e contatos que consentiram, o que não é o caso de prospecção fria.
- **Ritmo:** o painel mostra um contador diário de novas conversas com meta configurável (sugestão inicial: 20 a 40 por dia), para manter o volume humano.

### E-mail

- **Fila de aprovação:** lista com assunto e corpo editáveis, caixas de seleção e três ações: *aprovar selecionados*, *aprovar todos da faixa A*, *enviar só este agora*.
- **Envio:** PHPMailer pelo SMTP do seu próprio domínio, um e-mail por vez via cron, com 2 a 5 minutos entre envios e janela de horário configurável.
- **Por que não Brevo ou similares:** plataformas de e-mail marketing como a Brevo (300 e-mails/dia grátis) costumam exigir que os contatos tenham consentido; usar listas de prospecção ali arrisca suspensão da conta.
- **Entregabilidade:** SPF, DKIM e DMARC configurados; de preferência um domínio secundário só para prospecção, para proteger o principal. Aquecimento: começar com 10 a 15 por dia e subir aos poucos até cerca de 40 a 50.
- **Formato:** texto simples, sem anexo, no máximo um link, assinatura completa e linha de saída. Respostas caem na sua caixa normal.
- **Opt-out:** link ou resposta "sair" coloca o e-mail, o telefone e o domínio na lista de supressão, que o sistema consulta antes de qualquer envio.

### DM do Instagram (só quando você pedir)

- **Prioridade dos canais:** 1) WhatsApp, 2) e-mail, 3) DM. As duas primeiras mensagens são geradas automaticamente na rotina da manhã; a DM nunca.
- **Gerar DM:** botão na ficha e na Fila do dia, visível só para leads com Instagram. Faz uma chamada direta à API do Claude e devolve em segundos um texto curto (até 400 caracteres), no tom do Instagram, sem link no primeiro contato.
- **Enviar:** o botão *Abrir DM* copia o texto e abre o perfil do lead no Instagram; você cola e envia à mão.
- **Limite:** contador diário de DMs com meta baixa (sugestão: até 10 por dia), porque DM em massa para quem não te segue é o que mais bloqueia conta no Instagram.

### Follow-up

- Sequência padrão: dia 0 primeira mensagem, dia 3 lembrete curto no mesmo canal, dia 7 e-mail com um exemplo do portfólio do nicho, depois para.
- Qualquer resposta encerra a sequência. No MVP você marca "respondeu"; na fase 3, o sistema lê a caixa de entrada por IMAP e marca sozinho.

## Arquitetura técnica

A stack é a que você já tem: HTML, CSS e JavaScript no front, PHP 8 no back e MySQL. Todo trabalho demorado vira um job numa fila no banco, processado pelo cron em fatias curtas, porque hospedagem compartilhada mata scripts longos.

*Diagrama (texto) — arquitetura:*
- Você (navegador ou celular) ⇄ Hospedagem PHP 8 + MySQL, que contém: Telas e API interna (busca, leads, aprovação, playbooks); Cron worker + fila de jobs (coleta, diagnóstico, IA, envio de e-mail); Webhooks e integrações (/mcp · Apify · Meta · PageSpeed); MySQL (leads, sinais e envios)
- Você → WhatsApp (texto pronto, wa.me)
- Hospedagem ⇄ Apify (Maps e CNPJ, plano Free)
- Hospedagem ⇄ Claude (conector MCP e API)
- Hospedagem → SMTP do domínio (e-mails aprovados)

Você só fala com as telas; a coleta, o diagnóstico e os envios acontecem no worker, e o PageSpeed do Google, a API da Meta e a API do Claude são chamados pelo mesmo worker.

**Estrutura de pastas**

```text
meuwebscraping/
├── public/               # única pasta exposta na web
│   ├── index.php         # front controller e rotas
│   ├── mcp.php           # servidor MCP (Streamable HTTP, token Bearer)
│   ├── assets/           # css compilado (Tailwind), js (Alpine), ícones
│   └── webhooks/apify.php
├── app/
│   ├── Controllers/
│   ├── Sources/          # GoogleMaps (Apify), Cnpj, InstagramMeta, InstagramApify, WebsiteContacts
│   ├── Services/         # ApifyClient, MetaClient, PageSpeed, Diagnosis, Scoring,
│   │                     # PlaybookMatcher, CampaignRunner, Mailer, WhatsAppLink, Settings (cripto)
│   ├── Ai/               # AiProvider, ClaudeApiProvider, TemplateProvider
│   ├── Mcp/Tools/        # uma classe por ferramenta MCP, chamando os Services
│   ├── Repositories/
│   └── Views/
├── config/models.php     # lista de modelos da Anthropic
├── cron/worker.php       # processa a fila (até ~45 s por execução, com trava)
├── cron/schedule.php     # rotina da manhã, plano B das 07:55, follow-ups, janela de e-mail
├── database/migrations/
├── prototype/            # protótipos HTML aprovados antes de codar as telas
├── docs/PRD.md
└── .env                  # só banco e APP_KEY; as chaves de API ficam em Configurações
```

**Fila de jobs:** `apify.start` → `apify.import` → `enrich.contacts` / `enrich.instagram` / `enrich.pagespeed` → `diagnose` → `ai.strategy` → `email.send` → `followup.schedule`. Cada job tem tentativas, último erro e próxima execução; falha três vezes, vai para a tela de erros.

**Cron:** `cron/worker.php` a cada 1 a 5 minutos (o mínimo que sua hospedagem permitir) e `cron/schedule.php` uma vez por dia. Confirme na hospedagem o `max_execution_time`, a versão do PHP, Composer, as extensões `curl`, `pdo_mysql`, `mbstring` e `imap`, e o limite de e-mails por hora do SMTP.

**Bibliotecas (Composer):** Guzzle para HTTP, PHPMailer, vlucas/phpdotenv. Sem framework pesado; se quiser rotas organizadas, Slim 4.

**Segurança:** login único com `password_hash`, sessão com cookie seguro, token CSRF nos formulários, webhook da Apify validado por segredo na URL, chaves de API cifradas no banco com libsodium, backups diários do banco.

## Modelo de dados (MySQL)

Dezessete tabelas cobrem o MVP; a central é `companies`, e todo o resto aponta para ela. Use InnoDB, `utf8mb4` e `created_at`/`updated_at` em todas.

| Tabela | Campos principais | Para quê |
| --- | --- | --- |
| `users` | id, email, password\_hash | Seu login |
| `searches` | id, tipo (maps, cnpj, tiktok, instagram), termo, cidade, uf, cnae, params\_json, status, custo\_usd | Cada busca que você dispara |
| `apify_runs` | id, search\_id, actor\_id, run\_id, dataset\_id, status, itens, custo\_usd | Rastrear runs e custo real |
| `companies` | id, nome, nome\_fantasia, cnpj, place\_id, segmento, cnae, cidade, uf, endereco, telefone, telefone\_celular, email, email\_origem, website, instagram, tiktok, nota, avaliacoes, data\_abertura, porte, fonte | O lead unificado (índices únicos: place\_id, cnpj, domínio) |
| `raw_payloads` | id, company\_id, fonte, payload\_json | Dado bruto da Apify, para reprocessar sem pagar de novo |
| `social_profiles` | id, company\_id, rede, handle, seguidores, posts, ultimo\_post\_em, bio, bio\_link, is\_seller | Instagram e TikTok |
| `signals` | id, company\_id, codigo, pontos, evidencia | Resultado do diagnóstico |
| `scores` | company\_id, necessidade, capacidade, encaixe, contato, total, faixa | Lead score A/B/C |
| `playbooks` | id, slug, nome, cnae\_prefixos, palavras\_chave, prioridade, oferta\_principal, upsells\_json, dores\_json, objecoes\_json, tom | Estratégia por tipo de empresa |
| `strategies` | id, company\_id, playbook\_id, versao, json\_ia, whatsapp, email\_assunto, email\_corpo, confianca, provider, status (rascunho, aprovada, descartada) | Mensagens e estratégia, com histórico |
| `outreach` | id, company\_id, strategy\_id, canal, status (fila, enviado, aberto\_wa, respondeu, bounce), agendado\_para, enviado\_em | Cada contato feito |
| `pipeline` | company\_id, etapa, valor\_estimado, notas, proxima\_acao\_em | Funil comercial |
| `suppression` | valor (e-mail, telefone ou domínio), motivo, criado\_em | Quem pediu para não ser contatado |
| `jobs` | id, tipo, payload\_json, status, tentativas, ultimo\_erro, executar\_em, travado\_em | Fila do worker |
| `settings` | chave, valor | Chaves de API (criptografadas), modelo de IA, limites, IDs dos Actors, pesos do score |
| `campaigns` | id, nome, termos\_json, cidade, uf, bairros\_json, bairros\_varridos\_json, playbook\_id, filtros\_json, nota\_minima, leads\_por\_dia, dias\_semana, status | Rotina da manhã e rodízio de nichos |
| `audit_log` | id, origem (mcp, painel, cron), ferramenta, parametros\_json, resultado, criado\_em | Rastrear tudo o que o MCP e as rotinas alteraram |

**Regras de integridade:** antes de inserir em `companies`, o importador procura duplicata pela ordem place\_id → cnpj → domínio → telefone normalizado → @, e faz *merge* preenchendo só campos vazios. Toda consulta de envio faz `LEFT JOIN suppression` e descarta quem estiver lá.

## Telas e requisitos funcionais

Oito telas, todas responsivas, porque boa parte da rotina (clicar no WhatsApp) vai acontecer no celular.

| Tela | O que mostra | Ações | Fase |
| --- | --- | --- | --- |
| Painel | Leads novos por faixa, fila de aprovação, contador de WhatsApps do dia, gasto Apify e IA no mês, funil | Ir para a fila do dia | 1 |
| Nova busca | Tipo (Maps, CNPJ novas, TikTok, Instagram), cidade, nicho ou CNAE, limite de resultados, **custo estimado antes de rodar** | Rodar agora, salvar como busca recorrente | 1 |
| Leads | Tabela com nome, nicho, cidade, faixa, sinais em etiquetas, canal disponível, etapa | Filtrar, ordenar por score, gerar estratégia em lote, descartar, exportar CSV | 1 |
| Ficha do lead | Dados, links (Maps, site, Instagram), sinais com evidência, score detalhado, estratégia, mensagens editáveis, histórico | Botão WhatsApp, enviar e-mail agora, aprovar, regerar, mudar etapa, não contatar | 1 |
| Fila de aprovação | Leads com mensagem pronta, um embaixo do outro, com o texto visível | Aprovar selecionados, aprovar faixa A, editar inline, pular | 2 |
| Pipeline | Kanban: novo, abordado, respondeu, reunião, proposta, ganho, perdido | Arrastar, anotar, agendar próxima ação | 2 |
| Playbooks | Lista de playbooks e seus campos | Criar, editar, ativar e desativar, definir prioridade | 2 |
| Configurações | Seis cartões: IA (gerador, chave e modelo), Coleta, Instagram, E-mail, Seu perfil e Conector MCP; abas de Playbooks e lista de supressão | Testar conexões, importar opt-outs | 1 |
| Campanhas | Campanhas com alvo, bairros, filtros, volume diário, dias da semana e bairros já varridos | Criar, pausar, duplicar para outra cidade, rodar agora | 1 |
| Fila do dia | Leads de hoje por nota, com mensagens prontas e pendentes de ontem no topo | WhatsApp, Enviei, Aprovar e-mail, Gerar DM, Abrir DM, Descartar | 1 |

**Requisitos não funcionais**

- Lista de leads abre em menos de 2 segundos com 5.000 registros (paginação no servidor e índices).
- Nenhuma tela espera a Apify ou a IA: tudo assíncrono, com status "coletando", "diagnosticando", "pronto".
- Custo de cada busca visível antes e depois de rodar.
- Interface em português, com a identidade visual do seu site.

## Configurações simples

Tudo o que você pode querer trocar depois fica numa única tela, em seis cartões, sem abrir código nem arquivo. Cada cartão tem um botão *Testar*, que mostra na hora se a chave funciona.

| Cartão | Campos | Teste |
| --- | --- | --- |
| Inteligência artificial | Gerador de mensagens (Assinatura via MCP ou API), chave da API da Anthropic, modelo da API (lista: Claude Haiku 5.5, padrão, ou Claude Sonnet 5.5), limite mensal em US$ | Gera uma frase de exemplo |
| Coleta | Token da Apify, teto mensal (padrão US$ 4,50), lugares por dia, horário da rotina | Mostra o saldo do mês |
| Instagram | Token da Meta, ID da sua conta profissional, vencimento do token | Consulta um perfil de teste |
| E-mail | Servidor SMTP, porta, usuário, senha, remetente, limite diário, janela de envio | Envia um e-mail para você |
| Seu perfil | Nome, WhatsApp, assinatura, links de portfólio por nicho, tom de voz | Prévia de uma mensagem |
| Conector MCP | URL do conector, token (gerar e revogar), interruptor por grupo de ferramentas, aprovar e-mails pelo MCP (desligado), últimas chamadas do audit\_log | Mostra a última chamada recebida |

**Regras de implementação**

- **Chaves no banco, criptografadas:** ficam na tabela `settings`, cifradas com libsodium usando uma `APP_KEY`. Depois de salvas, aparecem só com os 4 últimos caracteres; para trocar, você cola a nova.
- **O `.env` fica mínimo:** só dados do banco e a `APP_KEY`, gerados na instalação. Você não precisa mexer nele depois.
- **Efeito imediato:** o próximo job já usa o valor novo, sem reiniciar nada.
- **Lista de modelos num arquivo de configuração** (`config/models.php`): incluir um modelo novo no futuro é uma linha.
- **Assistente de primeiro acesso:** no primeiro login, quatro passos guiados: chave da Anthropic, token da Apify, SMTP e primeira campanha. Instagram fica opcional.
- **Abas na mesma tela:** Playbooks e lista de supressão, para a navegação principal ficar curta.

## Design e UX

O painel deve ter cara de SaaS premium: escuro por padrão, alinhado ao seu site (cor de tema `#07060B`), com uma única cor de destaque e muito respiro. Cada tela tem uma ação principal, e a mais importante de todas é abordar o próximo lead.

*Wireframe (texto) — tela Hoje:*
- Menu lateral: logo "Meu Web Scraping"; itens Hoje (ativo), Leads, Campanhas, Pipeline, Configurações; no rodapé, gasto da API no mês
- Cabeçalho: "Bom dia, Cassiano" + "30 leads prontos · Dentistas em Nova Friburgo"; à direita, barra de "Meta do dia"
- Linha de 4 indicadores em cartões: Leads hoje, Abordados, Respostas, Gasto do mês
- Lista de cartões de lead: selo da faixa (A verde, B âmbar), nome, bairro + nota e avaliações do Google, etiquetas de sinais (ex.: "sem site", "Linktree na bio"), botão primário WhatsApp (verde) e botão secundário E-mail; menu ⋯ com Gerar DM e Descartar
- Rodapé da lista: "Ver todos os leads de hoje"

A tela inicial é a própria fila do dia: você abre o sistema e já está trabalhando.

**Navegação mínima:** cinco itens no menu lateral (Hoje, Leads, Campanhas, Pipeline, Configurações). Painel e Fila do dia viram uma tela só, *Hoje*; Playbooks e supressão ficam como abas de Configurações. No celular, o menu vira uma barra inferior com os mesmos cinco itens.

**Identidade visual**

| Elemento | Definição |
| --- | --- |
| Tema | Escuro por padrão (fundo `#07060B`, superfícies um tom acima, bordas de 1 px com 8% de branco); tema claro opcional |
| Cor de destaque | A cor principal do seu logo, usada só em botões primários, item ativo e progresso |
| Cores de status | Verde para faixa A e WhatsApp, âmbar para faixa B, cinza para faixa C, vermelho só para erros |
| Tipografia | Inter (ou Geist) para a interface; números tabulares nos indicadores |
| Formas | Cartões com cantos de 12 px, botões de 8 px, espaçamento em múltiplos de 4 px |
| Ícones | Lucide, traço fino, sempre com rótulo nas ações principais |

**Componentes-chave**

- **Cartão de lead:** selo da faixa, nome, bairro e nota do Google, até três etiquetas de sinal, oferta sugerida em uma linha, prévia da mensagem recolhida, botão primário *WhatsApp*, secundário *E-mail* e um menu ⋯ com *Gerar DM* e *Descartar*.
- **Indicadores do topo:** leads de hoje, abordados, respostas e gasto do mês, mais a barra de meta do dia.
- **Ficha do lead:** painel lateral que abre por cima da fila, sem trocar de página, com dados, sinais e mensagens editáveis.
- **Configurações:** os seis cartões da seção Configurações, cada um com status (conectado, com erro, não configurado).

**Detalhes de UX que fazem diferença**

- Esqueletos de carregamento enquanto a coleta roda, nunca tela vazia
- *Enviei* tira o cartão da fila com uma animação curta e um aviso com *Desfazer*
- Estados vazios com uma frase e o próximo passo ("Nenhuma campanha ativa. Criar a primeira")
- Atalhos de teclado na fila: J e K navegam, W abre o WhatsApp, E aprova o e-mail, D gera a DM
- Áreas de toque com pelo menos 44 px no celular; formatos brasileiros (R$, dd/mm, telefone com DDD)
- Contraste mínimo AA e foco visível em todos os botões

**Stack de front-end**, compatível com PHP e sem Node na hospedagem: Tailwind CSS compilado com o executável standalone durante o desenvolvimento (o CSS final vai no repositório), Alpine.js para a interatividade, ícones Lucide em SVG e Chart.js só nos poucos gráficos do Pipeline.

**Antes de codar as telas:** peça ao Claude Code um protótipo em HTML estático das telas Hoje, Ficha do lead e Configurações, com dados de exemplo. Aprove o visual e só então ligue ao PHP.

## Custos estimados de operação

Com tudo na hospedagem, o Haiku 5.5 e o plano Free da Apify, o custo novo do sistema fica perto de US$ 1 por mês. Hospedagem e domínio você já paga. A base é a rotina de 30 leads abordados por dia útil, a partir de ≈ 60 lugares coletados por dia.

| Item por mês | Base de cálculo | Custo estimado (US$) |
| --- | --- | --- |
| Google Maps, ≈ 1.300 lugares (60 por dia útil) | US$ 1,50 / 1.000, pode ser maior no Free | ≈ 2,00 a 2,50 |
| Contatos do site | Scraper PHP próprio | 0 |
| Instagram, API da Meta | Gratuita | 0 |
| Instagram, reserva na Apify (≈ 300 perfis) | ≈ US$ 2,60 / 1.000 | ≈ 0,80 |
| CNPJs novos, 2 radares de ≈ 300 empresas | US$ 0,80 / 1.000 + US$ 0,005 por execução | ≈ 0,50 |
| Dados do CNPJ | API pública gratuita | 0 |
| **Subtotal Apify** | **dentro dos US$ 5 do plano Free** | **≈ 3,30 a 3,80** |
| Mensagens (660 leads, Haiku 5.5) | ≈ US$ 0,001 por lead | ≈ 12 |
| DMs sob demanda e classificações (Haiku) | Centavos por uso | ≈ 0,50 |
| PageSpeed Insights | API gratuita do Google | 0 |
| E-mail pelo SMTP do domínio | Incluído na hospedagem | 0 |

**Total mensal:** ≈ US$ 1 de API da Anthropic (perto de zero com as mensagens pela assinatura via MCP) e US$ 0 de Apify. Se um dia você trocar para o Sonnet 5.5, as mensagens passam a custar ≈ US$ 12 por mês. Sobra ≈ US$ 1,20 de crédito Free na Apify para um teste de TikTok no fim do mês.

**Controles de gasto:** limite de gastos no console da Apify, limite mensal no Console da Anthropic, estimativa na tela de Nova busca e o campo `custo_usd` real gravado por run. O sistema bloqueia novas buscas quando o gasto do mês passa do teto definido em Configurações.

## LGPD, reputação e boas práticas

Prospecção B2B com dados públicos costuma se apoiar no legítimo interesse (art. 7º, IX, da LGPD), desde que haja finalidade clara, transparência e opção de sair ([SocialHub](https://www.socialhub.pro/blog/e-legal-prospectar-cnpj-lgpd/)). A ANPD já indicou que dado público deve ser usado respeitando a finalidade e a boa-fé que justificaram sua publicação ([Conjur](https://www.conjur.com.br/2023-jul-17/leale-reis-primeira-decisao-sancionatoria-anpd2//?print=1)). Não sou advogado; vale validar este desenho com um profissional antes de escalar o volume.

**Ponto de atenção:** dentista, advogado autônomo e MEI são pessoas físicas, então os dados deles são dados pessoais. As regras abaixo valem para todos os leads.

**Regras embutidas no sistema**

- **Minimização:** guardar só o que serve à abordagem. Desligar no Actor do Maps a opção que coleta dados dos autores das avaliações (vem ligada por padrão) e não guardar sócios do CNPJ.
- **Transparência:** toda mensagem identifica você; se perguntarem, o sistema mostra a origem do contato ("encontrei no Google Maps").
- **Opt-out imediato e permanente:** a lista de supressão vale para todos os canais e nunca é apagada.
- **Retenção:** leads sem resposta e sem negócio são anonimizados após 12 meses; dados brutos da Apify, após 90 dias.
- **Registro:** uma página de avaliação de legítimo interesse (LIA) explicando finalidade, dados usados e salvaguardas, guardada junto ao projeto.
- **Sem revenda:** a base é só para a sua prospecção.

**Reputação (vale tanto quanto a lei)**

- Volume humano: poucas dezenas de abordagens por dia, sempre personalizadas.
- No máximo três toques por lead (primeira mensagem e dois follow-ups).
- Nada de perfil privado, grupo de WhatsApp ou dado que exija login para ver.
- Ritmo moderado nas coletas, para não depender de nada que viole os termos das plataformas de origem.

## Roadmap e métricas de sucesso

Com cerca de 9 semanas de trabalho, o sistema fica completo em fevereiro de 2027, mas a rotina diária de prospecção começa já após a Fase 2. As datas são uma sugestão para quem trabalha no projeto em paralelo aos clientes.

*Roadmap (texto):*
- Fase 0 · Fundação (7 a 11 dez 2026): repositório, hospedagem, banco, login, .env; CLAUDE.md, migrations, protótipo visual e tela Configurações
- Fase 1 · MVP de coleta (14 a 23 dez 2026): Campanhas e rotina da manhã (Maps, contatos do site, diagnóstico, score); botão de WhatsApp com template por playbook
- Fase 2 · IA e e-mail (4 a 15 jan 2027): mensagens pela API do Claude, fila de aprovação, SMTP, follow-ups; Pipeline em kanban e tela de playbooks
- Portão: 50 abordagens reais enviadas e taxa de resposta medida antes de seguir
- Fase 3 · MCP e enriquecimento (18 a 29 jan 2027): conector MCP completo e tarefa agendada das mensagens (Haiku); Instagram pela API da Meta, PageSpeed, leitura de respostas por IMAP
- Fase 4 · Novas fontes (1 a 12 fev 2027): radar quinzenal de CNPJ; TikTok se sobrar crédito na Apify; recalibrar os pesos do score

A Fase 1 já é utilizável sozinha: mesmo sem IA, os templates por playbook permitem começar a abordar em dezembro.

**Métricas** (metas iniciais, revisar após 4 semanas de uso)

| Métrica | Como medir | Meta inicial |
| --- | --- | --- |
| Leads faixa A por semana | `scores.faixa = 'A'` criados na semana | 50 |
| Abordagens por dia útil | Registros em `outreach` | 20 a 40 |
| Taxa de resposta no WhatsApp | Respondeu ÷ abordados | 15% |
| Taxa de resposta no e-mail | Respondeu ÷ enviados | 5% |
| Reuniões por mês | Etapa "reunião" no pipeline | 8 |
| Propostas fechadas por mês | Etapa "ganho" | 2 |
| Tempo diário na ferramenta | Sua percepção | até 60 min |
| Custo por reunião | Gasto Apify + IA ÷ reuniões | acompanhar |

O painel mostra as taxas de resposta por playbook e por sinal; é isso que diz quais nichos e argumentos funcionam na sua região.

## Riscos e mitigação

O maior risco não é técnico: é queimar o número de WhatsApp ou o domínio com volume alto e mensagem genérica. Por isso a aprovação humana e os limites diários são parte do produto, não detalhe.

| Risco | Impacto | Mitigação |
| --- | --- | --- |
| Número de WhatsApp bloqueado | Perde o canal principal | Envio só por clique, meta diária, mensagens personalizadas, nada de API não oficial |
| Conta do Instagram bloqueada | Perde o canal de DM | Nenhum scraper com login, DM só sob demanda e enviada à mão, até 10 por dia |
| E-mails caindo no spam | Canal de e-mail morre | Domínio secundário, SPF/DKIM/DMARC, aquecimento, texto simples, opt-out |
| Crédito Free da Apify acaba antes do fim do mês | Coleta para até o próximo ciclo | Teto de lugares por dia, custo real gravado por run, alerta em 80% e parada em US$ 4,50 |
| Actor da comunidade sai do ar ou muda o formato | Busca para de funcionar | IDs em `settings`, adaptadores por fonte, testes com payload salvo, preferir Actors mantidos pela Apify |
| Token da Meta vence | Instagram para de ser enriquecido | Aviso no painel antes do vencimento; reserva na Apify |
| Hospedagem corta scripts longos | Importações pela metade | Jobs curtos com trava, paginação de datasets, webhook + polling |
| IA inventa fato sobre o lead | Mensagem constrangedora | Só fatos das evidências, campo `fatos_citados` conferido pelo PHP, sua aprovação |
| API da Anthropic fora do ar ou crédito zerado às 7h30 | Fila sem mensagens | Templates por playbook como reserva; aviso no e-mail das 8h |
| Gasto foge do controle | Fatura inesperada | Limite no Console da Anthropic, plano Free da Apify sem cobrança extra, teto mensal no sistema |
| Dados de CNPJ defasados ou com e-mail do contador | Abordagem errada | Tratar como "últimos 30 a 90 dias", marcar e-mail de contador, priorizar contato do Maps |
| Questionamento sobre LGPD | Risco jurídico e de imagem | Minimização, transparência, opt-out permanente, LIA registrada, revisão com advogado |
| Ferramenta pronta e rotina parada | Nenhum cliente novo | Fila do dia com meta; a Fase 1 já permite começar a abordar em dezembro |
| Tarefa agendada do Claude falha ou muda (research preview) | Fila sem mensagens às 8h | Plano B das 07:55 com API (Haiku) ou template; o e-mail das 8h avisa |
| Token do MCP vaza | Alguém opera o seu sistema | Token revogável, permissões por grupo, nenhuma ferramenta de envio, audit\_log, limite de chamadas |

## Plano de execução no Claude Code

Construa uma fase por sessão, sempre a partir deste PRD salvo no repositório [DevCassianoGalvao/meuwebscraping](https://github.com/DevCassianoGalvao/meuwebscraping). Salve este documento como `docs/PRD.md` e o `CLAUDE.md` abaixo na raiz antes do primeiro prompt.

```markdown
# Meu Web Scraping — prospecção ativa (Cassiano Galvão)

Leia docs/PRD.md antes de qualquer tarefa. Trabalhe uma fase por vez, na ordem do roadmap.

## Stack
- PHP 8.2+ sem framework pesado; Composer: guzzlehttp/guzzle, phpmailer/phpmailer,
  vlucas/phpdotenv, mcp/sdk (versão fixada)
- MySQL 8 (InnoDB, utf8mb4)
- Front: HTML + Tailwind CSS (CLI standalone; o CSS compilado vai no repositório),
  Alpine.js, ícones Lucide; Chart.js só no Pipeline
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
- Nunca enviar WhatsApp ou DM automaticamente; DM só é gerada sob demanda
- Nunca enviar e-mail sem aprovação e sem checar a tabela suppression
- Nenhum scraper recebe login de Instagram
- Interface segue a seção Design e UX do PRD; tudo em pt-BR e responsivo
- Testes com PHPUnit e fixtures reais da Apify em tests/fixtures
```

**Prompts na ordem** (comece cada um em modo de planejamento e aprove o plano antes)

1. **Fundação:** "Leia docs/PRD.md. Crie a estrutura de pastas da seção Arquitetura, composer.json, .env.example, front controller com rotas, login único, o serviço Settings com criptografia e as migrations de todas as tabelas do Modelo de dados. Não implemente integrações ainda."
2. **Protótipo visual:** "Leia a seção Design e UX. Crie em /prototype protótipos HTML estáticos (Tailwind + Alpine) das telas Hoje, Ficha do lead, Campanhas e Configurações, com dados de exemplo, tema escuro e versão celular. Não ligue ao PHP." Revise no navegador e peça ajustes até gostar.
3. **Configurações e primeiro acesso:** "Implemente a tela Configurações com os cinco cartões e botões Testar, e o assistente de primeiro acesso, seguindo o protótipo aprovado."
4. **Apify e fila:** "Implemente ApifyClient (iniciar run, consultar run, ler dataset paginado, backoff em 429, custo real do run), a tabela jobs e cron/worker.php com trava e tentativas. Rode o Google Maps Scraper para 'dentista' em Nova Friburgo com limite 20 e salve o payload em tests/fixtures."
5. **Importação, contatos e diagnóstico:** "Implemente GoogleMapsSource com deduplicação e raw\_payloads, o WebsiteContacts em PHP e depois Diagnosis e Scoring com os sinais e pesos da seção Motor de diagnóstico."
6. **Campanhas e Hoje:** "Implemente as telas Campanhas e Hoje a partir do protótipo, o CampaignRunner e o cron/schedule.php com a rotina diária, o teto de gasto da Apify e o e-mail das 8h. Botão wa.me com TemplateProvider por playbook. Seed dos playbooks."
7. **Mensagens com IA:** "Crie a interface AiProvider e o ClaudeApiProvider (Messages API, modelo lido de Configurações com padrão Haiku 5.5, saída JSON validada, prompt caching, limite mensal) e ligue na rotina das 7h30. Depois o botão Gerar DM."
8. **E-mail e pipeline:** "Implemente a fila de aprovação, envio por PHPMailer com janela de horário, intervalo entre envios, supressão e follow-ups. Depois o Pipeline em kanban."
9. **Fases 3 e 4:** primeiro o MCP: "Leia a seção MCP do PRD. Implemente public/mcp.php com o SDK mcp/sdk (versão fixada), as ferramentas da tabela em app/Mcp/Tools reaproveitando os serviços existentes, autenticação Bearer, permissões por grupo, audit\_log, o plano B das 07:55 e o cartão Conector MCP em Configurações. Teste tudo no MCP Inspector." Depois, um prompt por fonte nova (Instagram pela API da Meta, PageSpeed, CNPJ, TikTok), sempre como novo adaptador em app/Sources.

**Antes de começar, confirme na hospedagem:** versão do PHP, acesso a Composer e SSH, intervalo mínimo do cron (o ideal é a cada 1 a 5 minutos), `max_execution_time` e se o SMTP permite cerca de 50 envios por dia. E crie as contas: Apify (Free), Console da Anthropic com crédito e limite mensal, e o app no painel de desenvolvedores da Meta.

## Fontes

- [Site Cassiano Galvão](https://cassianogalvao.com.br/)
- [Apify: página inicial](https://apify.com/), [preços](https://apify.com/pricing) e [documentação da API](https://docs.apify.com/api/v2)
- Actors: [Google Maps Scraper](https://apify.com/compass/crawler-google-places), [Contact Details Scraper](https://apify.com/vdrmota/contact-info-scraper), [TikTok Scraper](https://apify.com/clockworks/tiktok-scraper), [Newly Opened Brazilian Companies](https://apify.com/gangary/new-brazilian-companies), [CNPJ Lookup em lote](https://apify.com/gazidev/brazil-cnpj-lookup), [Instagram Profile Scraper](https://apify.com/omaraw/instagram-profile-scraper), [Facebook Ads Library Scraper](https://apify.com/automation-lab/facebook-ads-library)
- [Claude Code: tarefas agendadas](https://code.claude.com/docs/en/routines), [termos de autenticação](https://code.claude.com/docs/en/legal-and-compliance), [Agent SDK e planos](https://support.claude.com/en/articles/15036540-use-the-claude-agent-sdk-with-your-claude-plan), [preços da API](https://platform.claude.com/docs/en/about-claude/pricing)
- [TikTok Shop: primeiro ano no Brasil](https://newsroom.tiktok.com/tiktok-shop-cresce-102-vezes-em-seu-primeiro-ano-no-brasil?lang=pt-BR), [InvestNews sobre estimativa do BTG](https://investnews.com.br/negocios/tiktok-shop-e-novato-no-e-commerce-mas-tem-licoes-para-amazon-e-mercado-livre/amp/)
- LGPD: [SocialHub](https://www.socialhub.pro/blog/e-legal-prospectar-cnpj-lgpd/), [Conjur sobre decisão da ANPD](https://www.conjur.com.br/2023-jul-17/leale-reis-primeira-decisao-sancionatoria-anpd2//?print=1)

Scraper próprio: [Google Maps Scraper Kit](https://github.com/vzbaggio/google-maps-scraper-kit), [gosom/google-maps-scraper](https://github.com/gosom/google-maps-scraper), [InfoQ sobre a cota gratuita da Oracle](https://infoq.com/news/2026/07/oracle-cloud-free-tier-limits/).

Instagram: [Business Discovery da Meta](https://developers.facebook.com/documentation/instagram-platform/instagram-api-with-facebook-login/business-discovery), [SocialCrawl sobre limites da API](https://www.socialcrawl.dev/blog/instagram-scraping-2026).

MCP: [conectores personalizados com MCP remoto](https://support.claude.com/en/articles/11175166-get-started-with-custom-connectors-using-remote-mcp), [SDK oficial de PHP](https://php.sdk.modelcontextprotocol.io/), [tarefas agendadas na nuvem](https://code.claude.com/docs/en/routines).
