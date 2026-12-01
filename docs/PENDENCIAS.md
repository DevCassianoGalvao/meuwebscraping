# O que falta para o sistema ficar completo

Atualizado em 01/12/2026.

## Concluído

Fundação, protótipo, Configurações e primeiro acesso, Apify e fila, importação e diagnóstico, Campanhas e Hoje, rotina diária, IA pela API (reserva) e DM, instalação pelo navegador (cPanel, em `/scrap`), conector MCP (28 ferramentas, OAuth, modo assinatura), atualização sem Terminal.

- [x] **Rodar agora**: coleta e monta a fila pela tela, escolhendo quem escreve (Claude, API ou modelo).
- [x] **Mensagens** no tom de primeiro contato (cumprimento, apresentação editável, o que foi visto e onde, convite para o portfólio); botão "Refazer pelo modelo".
- [x] **Fontes por campanha**: Google Maps, busca de perfis no Instagram, leitura do Instagram dos leads (Meta com reserva na Apify, sem login) e PageSpeed.
- [x] **Leads**: filtros, paginação no servidor, ações em lote (fila de hoje, mensagem pelo modelo ou API, descartar), exportação CSV.
- [x] **Pipeline**: quadro arrastável, resultados por nicho, playbook, sinal, canal e cidade (Chart.js), fila de e-mails.
- [x] **E-mail**: modo Gmail (padrão, rascunho pronto) ou SMTP (aprovação; envio pelo cron na janela, 2 a 5 min entre envios, limite diário, supressão na hora, bounce para a supressão).
- [x] **Follow-ups** dia 3 e dia 7 em Hoje, no máximo três toques; resposta encerra.
- [x] **Configurações**: pesos e limiares do score (recalcula), remover chave salva, aba Sistema com saúde dos crons e tarefas com erro (repetir).
- [x] **LGPD**: dado bruto apagado após 90 dias, anonimização após 12 meses sem resposta, documento de legítimo interesse (`docs/LGPD.md`).

## Fora do escopo por decisão (com motivo)

- `reviews_sem_resposta`: exigiria coletar avaliações e dados de autores (custo e LGPD).
- Leitura automática de respostas por IMAP: a hospedagem nem sempre tem a extensão IMAP; a resposta é marcada na ficha (etapa "Respondeu"), o que encerra a sequência.
- Busca avulsa separada: uma campanha pausada + **Rodar agora** faz o mesmo, com custo estimado antes.
- Preços por módulo: a tabela existe, mas não entra em mensagem nem em score (decisão do PRD).

- [x] **Fontes opcionais por campanha** (desligadas por padrão): TikTok (vendedores, sinal `vendedor_tiktok_sem_site`), Biblioteca de Anúncios da Meta (quem anuncia soma em Capacidade) e CNPJ novos por CNAE (contatos pela BrasilAPI, e-mail de contador marcado, sinal `empresa_nova`). A rotina repete TikTok e anúncios a cada 7 dias e o CNPJ a cada 14.

## Validar em produção (com o dono)

- [ ] Update from Remote, conectar o MCP no Claude e cadastrar os dois crons.
- [ ] Primeira coleta real, e-mail de teste, SPF/DKIM/DMARC do domínio, backup do banco.
- [ ] Recalibrar pesos após 4 semanas (Configurações → Score).
