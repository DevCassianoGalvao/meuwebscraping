<?php

declare(strict_types=1);

// Sinais, pesos e limiares do PRD ("Motor de diagnóstico e lead score").
// Para ajustar sem mexer no código, grave JSON em settings: "score.pesos" e "score.limiares".
return [
    'pesos' => [
        'sem_site' => 30,
        'site_e_rede_social' => 25,
        'vendedor_tiktok_sem_site' => 25,
        'empresa_nova' => 20,
        'site_fraco' => 20,
        'instagram_parado' => 15,
        'operacao_complexa' => 15,
        'sem_instagram' => 10,
        'reputacao_baixa' => 10,
        'alto_volume_atendimento' => 10,
        'sem_botao_whatsapp' => 8,
        // reviews_sem_resposta (5 pontos no PRD) fica de fora: o sistema não coleta avaliações.
    ],

    'limiares' => [
        'empresa_nova_dias' => 90,
        'instagram_parado_dias' => 45,
        'pagespeed_mobile_minimo' => 50,
        'copyright_antigo_anos' => 2,
        'nota_minima' => 4.3,
        'avaliacoes_minimas' => 15,
        'alto_volume_avaliacoes' => 150,
        'faixa_a' => 70,
        'faixa_b' => 50,
        'teto_necessidade' => 40,
        'encaixe_sem_playbook' => 10,
    ],

    // CNAE B2B: indústria (10 a 33), atacado (46) e transporte/logística (49 a 53).
    'cnae_b2b' => [[10, 33], [46, 46], [49, 53]],

    // Links que são rede social ou agregador, não um site da empresa.
    'dominios_sociais' => ['instagram.com', 'facebook.com', 'fb.com', 'linktr.ee', 'wa.me', 'whatsapp.com', 'wa.link'],

    // Hospedam várias empresas: servem como site, mas nunca identificam uma empresa na deduplicação.
    'dominios_compartilhados' => [
        'sites.google.com', 'google.com', 'business.site', 'negocio.site', 'g.page', 'goo.gl', 'bit.ly',
        'ifood.com.br', 'doctoralia.com.br', 'booksy.com', 'trinks.com', 'beacons.ai', 'linkin.bio',
        'youtube.com', 'tiktok.com', 'twitter.com', 'x.com', 'linkedin.com',
    ],
];
