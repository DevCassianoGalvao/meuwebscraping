<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Services\Settings;
use App\Services\SettingsCards;

/** Placeholders das cinco áreas do menu. As telas de verdade vêm depois do protótipo aprovado. */
final class PageController extends Controller
{
    public function hoje(Request $request): Response
    {
        // No primeiro acesso, o assistente aparece antes da fila.
        if (!$this->container->get(Settings::class)->getBool(OnboardingController::DONE)) {
            return $this->redirect('/primeiro-acesso');
        }

        return $this->view('em-construcao', [
            'titulo' => 'Hoje',
            'ativo' => 'hoje',
            'aviso' => $this->container->get(SettingsCards::class)->metaExpiryWarning(),
        ]);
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

    private function page(string $title, string $active): Response
    {
        return $this->view('em-construcao', ['titulo' => $title, 'ativo' => $active]);
    }
}
