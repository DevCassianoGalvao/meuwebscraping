<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;

/** Placeholders das cinco áreas do menu. As telas de verdade vêm depois do protótipo aprovado. */
final class PageController extends Controller
{
    public function hoje(Request $request): Response
    {
        return $this->page('Hoje', 'hoje');
    }

    public function leads(Request $request): Response
    {
        return $this->page('Leads', 'leads');
    }

    public function campanhas(Request $request): Response
    {
        return $this->page('Campanhas', 'campanhas');
    }

    public function pipeline(Request $request): Response
    {
        return $this->page('Pipeline', 'pipeline');
    }

    public function configuracoes(Request $request): Response
    {
        return $this->page('Configurações', 'configuracoes');
    }

    private function page(string $title, string $active): Response
    {
        return $this->view('em-construcao', ['titulo' => $title, 'ativo' => $active]);
    }
}
