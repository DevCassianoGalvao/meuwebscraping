# O que falta para o sistema ficar completo

Atualizado em 30/11/2026. Pedido: concluir tudo, sem pular etapa. Faça na ordem, com testes e commit a cada bloco.

## Concluído

Fundação, protótipo, Configurações e primeiro acesso, Apify e fila, importação e diagnóstico, Campanhas e Hoje, rotina diária, IA pela API (reserva) e DM, instalação pelo navegador (cPanel, em `/scrap`), **conector MCP** (28 ferramentas, OAuth, modo assinatura).

Já existe a base de aprovação de e-mail (`EmailQueue`, `EmailRepository`) e de relatórios (`ReportRepository`: lista de leads, follow-ups, métricas, jobs com erro).

## 1. Forçar rodada de teste
- [x] Botão na campanha: coletar, processar a fila e montar a Fila do dia na hora, pela tela, sem esperar o cron nem o dia útil, com progresso e erros visíveis.
- [x] Escolher quem escreve nesse teste: Claude (deixar sem mensagem), API ou modelo.

## 2. E-mail e funil
- [ ] Modo de envio em Configurações: **Gmail (padrão)** ou fila SMTP.
- [ ] Gmail: botão abre `https://mail.google.com/mail/?view=cm&fs=1&to=&su=&body=` (opção de `authuser` para a conta certa); botão *Enviei* registra; conferir supressão antes.
- [ ] Tela Fila de aprovação: editar assunto e corpo, aprovar selecionados, aprovar faixa A, enviar só este, pular, cancelar.
- [ ] Envio SMTP pelo worker: janela de horário, 2 a 5 min entre envios, limite diário, supressão na hora do envio, erro e bounce.
- [ ] Opt-out: linha de saída; marcar "pediu para sair".
- [ ] Follow-ups dia 3 (mesmo canal) e dia 7 (e-mail), no máximo três toques, encerram com resposta.
- [ ] Pipeline em kanban (arrastar, anotar, próxima ação) com taxas de resposta por nicho, playbook, sinal e canal (Chart.js só aqui).

## 3. Telas
- [ ] Leads: filtros, ordenação, paginação no servidor (menos de 2 s com 5.000), gerar mensagens em lote, descartar, exportar CSV.
- [ ] Nova busca avulsa com custo estimado antes de rodar e busca recorrente.
- [ ] Erros: jobs que falharam três vezes, com repetir.
- [ ] Configurações: pesos e limiares do score, preços por módulo, remover chave salva.

## 4. Fontes por campanha (`campaigns.fontes_json`; `CampaignRunner::sources` já lê)
- [x] Escolha de fontes por campanha: Google Maps e Instagram.
- [x] Busca de perfis no Instagram pelo termo e cidade (Apify).
- [ ] Incluir na escolha CNPJ, PageSpeed e os opcionais TikTok e Biblioteca de Anúncios (desligados por padrão).
- [x] Instagram dos leads pela Business Discovery da Meta, reserva no scraper da Apify (nunca com login).
- [ ] Validar na primeira coleta real quantos perfis a busca por termo e cidade traz.
- [ ] PageSpeed Insights (sinal `site_fraco`).
- [ ] CNPJ: radar quinzenal na Apify, dados pela BrasilAPI, e-mail de contador, sinal `empresa_nova`.
- [ ] TikTok (opcional): vendedores, `vendedor_tiktok_sem_site`.
- [ ] Biblioteca de Anúncios da Meta (opcional): anúncios ativos somam em Capacidade.
- [ ] Leitura de respostas por IMAP.
- [ ] Conferir nomes de campos e preços de cada Actor antes de codar.

## 5. Regras restantes do PRD
- [ ] LGPD: apagar dado bruto após 90 dias, anonimizar após 12 meses sem resposta, documento de legítimo interesse.
- [ ] Limpeza de categoria fora do nicho.
- [ ] Sugestão de cidade vizinha quando os bairros acabam.
- [ ] `reviews_sem_resposta` segue de fora (exigiria coletar avaliações).

## 6. Validar em produção (com o dono)
- [ ] Atualizar o repositório na hospedagem e conectar o MCP no Claude.
- [ ] Cron, primeira coleta real, e-mail de teste, SPF/DKIM/DMARC, backup do banco.
- [ ] Recalibrar pesos após 4 semanas.
