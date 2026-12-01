<?php

declare(strict_types=1);

// Actors e preços da Apify. O ID do Actor pode ser trocado sem mexer no código,
// gravando "actors.google_maps" na tabela settings.
return [
    'actors' => [
        'google_maps' => 'compass~crawler-google-places',
        'instagram_busca' => 'apify~instagram-search-scraper',
        'instagram_perfil' => 'apify~instagram-profile-scraper',
        'tiktok' => 'clockworks~tiktok-scraper',
        'anuncios' => 'apify~facebook-ads-scraper',
        'cnpj' => 'gangary~new-brazilian-companies',
    ],

    // Preço por evento do Google Maps Scraper no plano Free, conferido em 30/11/2026
    // (https://apify.com/compass/crawler-google-places). Usado só na estimativa: o custo
    // real de cada run é lido da própria Apify.
    'google_maps' => [
        'usd_por_lugar' => 0.004,
        'usd_por_inicio' => 0.00005,
        // A Apify recusa um limite de gasto por run menor que este.
        'teto_minimo_por_run_usd' => 0.50,
    ],

    // Preço por resultado no plano Free, conferido em 30/11/2026 nas páginas dos Actors oficiais.
    'instagram' => [
        'usd_por_busca' => 0.0027,
        'usd_por_perfil' => 0.0026,
    ],

    // Fontes opcionais da campanha, preços do plano Free conferidos em 01/12/2026.
    'opcionais' => [
        'precos' => [
            'tiktok' => ['por_resultado' => 0.0037],
            'anuncios' => ['por_resultado' => 0.0058],
            'cnpj' => ['por_resultado' => 0.0008, 'por_execucao' => 0.005],
        ],
        // Resultados por rodada na rotina (o botão Rodar agora usa o menor entre este e o pedido).
        'por_rodada' => ['tiktok' => 20, 'anuncios' => 30, 'cnpj' => 50],
        // A rotina repete cada fonte depois de N dias.
        'a_cada_dias' => ['tiktok' => 7, 'anuncios' => 7, 'cnpj' => 14],
    ],

    'run_timeout_segundos' => 3600,
    'consultar_run_a_cada_segundos' => 60,
    'desistir_do_run_apos_segundos' => 7200,
    'itens_por_pagina' => 100,
];
