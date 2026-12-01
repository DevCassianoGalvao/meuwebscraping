<?php

declare(strict_types=1);

// As ferramentas do conector MCP, na ordem em que aparecem para o Claude.
return [
    App\Mcp\Tools\LeadsDoDia::class,
    App\Mcp\Tools\BuscarLeads::class,
    App\Mcp\Tools\VerLead::class,
    App\Mcp\Tools\LeadsSemMensagem::class,
    App\Mcp\Tools\SalvarMensagens::class,
    App\Mcp\Tools\SalvarDm::class,
    App\Mcp\Tools\AdicionarExemplo::class,
    App\Mcp\Tools\MudarEtapa::class,
    App\Mcp\Tools\AdicionarNota::class,
    App\Mcp\Tools\FollowUpsDoDia::class,
    App\Mcp\Tools\DescartarLead::class,
    App\Mcp\Tools\NaoContatar::class,
    App\Mcp\Tools\ListarCampanhas::class,
    App\Mcp\Tools\VerCampanha::class,
    App\Mcp\Tools\CriarCampanha::class,
    App\Mcp\Tools\EditarCampanha::class,
    App\Mcp\Tools\PausarCampanha::class,
    App\Mcp\Tools\AtivarCampanha::class,
    App\Mcp\Tools\RodarCampanhaAgora::class,
    App\Mcp\Tools\SugerirProximosBairros::class,
    App\Mcp\Tools\ListarPlaybooks::class,
    App\Mcp\Tools\VerPlaybook::class,
    App\Mcp\Tools\EditarPlaybook::class,
    App\Mcp\Tools\Metricas::class,
    App\Mcp\Tools\GastosDoMes::class,
    App\Mcp\Tools\StatusDoSistema::class,
    App\Mcp\Tools\EmailsParaAprovar::class,
    App\Mcp\Tools\AprovarEmails::class,
];
