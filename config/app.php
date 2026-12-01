<?php

declare(strict_types=1);

return [
    'nome' => 'Meu Web Scraping',
    'timezone' => 'America/Sao_Paulo',

    // Sessão: 7 dias, para não precisar logar toda hora no celular.
    'sessao_duracao_segundos' => 7 * 24 * 3600,

    // Login: 5 falhas por IP em 15 minutos bloqueiam até a janela passar.
    'login_max_falhas' => 5,
    'login_janela_minutos' => 15,

    // Cron: tempo máximo de cada execução do worker (hospedagem compartilhada).
    'worker_limite_segundos' => 45,
    // Fatia menor quando é a tela que processa: a requisição precisa responder rápido.
    'rodada_forcada_segundos' => 25,
];
