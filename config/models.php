<?php

declare(strict_types=1);

// Modelos da API da Anthropic disponíveis em Configurações. Incluir um novo é uma linha.
// Preços em US$ por milhão de tokens (entrada / saída), usados para estimar o gasto do mês.
return [
    'padrao' => 'claude-haiku-5-5',
    'modelos' => [
        'claude-haiku-5-5' => ['nome' => 'Claude Haiku 5.5', 'entrada_usd_mtok' => 0.10, 'saida_usd_mtok' => 0.50],
        'claude-sonnet-5-5' => ['nome' => 'Claude Sonnet 5.5', 'entrada_usd_mtok' => 2.00, 'saida_usd_mtok' => 10.00],
    ],
];
