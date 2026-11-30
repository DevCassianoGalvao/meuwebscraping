<?php

declare(strict_types=1);

// Modelos da API da Anthropic disponíveis em Configurações. Incluir um novo é um bloco.
// Preços em US$ por milhão de tokens, conferidos em 30/11/2026. Escrita de cache custa 1,25x a entrada.
// O Haiku 5.5 cobra mais em pedidos acima de 100 mil tokens, o que este sistema não faz.
// "reserva_em_recusa": o modelo aceita o parâmetro fallbacks da API quando recusa um pedido.
return [
    'padrao' => 'claude-haiku-5-5',
    'modelos' => [
        'claude-haiku-5-5' => [
            'nome' => 'Claude Haiku 5.5', 'entrada_usd_mtok' => 0.10, 'saida_usd_mtok' => 0.50,
            'cache_leitura_usd_mtok' => 0.01, 'reserva_em_recusa' => false,
        ],
        'claude-sonnet-5-5' => [
            'nome' => 'Claude Sonnet 5.5', 'entrada_usd_mtok' => 2.00, 'saida_usd_mtok' => 10.00,
            'cache_leitura_usd_mtok' => 0.10, 'reserva_em_recusa' => true,
        ],
    ],
];
