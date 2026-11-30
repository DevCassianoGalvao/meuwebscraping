<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;

/** Telas que ainda não foram construídas. */
final class PageController extends Controller
{
    public function leads(Request $request): Response
    {
        return $this->page('Leads', 'leads');
    }

    public function pipeline(Request $request): Response
    {
        return $this->page('Pipeline', 'pipeline');
    }

    private function page(string $title, string $active): Response
    {
        return $this->view('em-construcao', ['titulo' => $title, 'ativo' => $active]);
    }
}
