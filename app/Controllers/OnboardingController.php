<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Services\Campaigns;
use App\Services\Settings;
use App\Services\SettingsCards;
use App\Services\ValidationException;

/** Assistente de primeiro acesso: chave da Anthropic, token da Apify, SMTP e primeira campanha. */
final class OnboardingController extends Controller
{
    public const DONE = 'onboarding.concluido';

    public function index(Request $request): Response
    {
        return $this->view('primeiro-acesso', [
            'titulo' => 'Primeiro acesso',
            'scripts' => ['configuracoes.js', 'primeiro-acesso.js'],
            'estado' => [
                'cartoes' => $this->container->get(SettingsCards::class)->state(),
                'campanhas' => $this->container->get(Campaigns::class)->count(),
            ],
        ], 200, 'layouts/focus');
    }

    public function createCampaign(Request $request): Response
    {
        try {
            $this->container->get(Campaigns::class)->create($request->all());
        } catch (ValidationException $e) {
            return Response::json(['erro' => 'Confira os campos marcados.', 'campos' => $e->errors], 422);
        }

        return Response::json(['campanhas' => $this->container->get(Campaigns::class)->count()]);
    }

    /** Vale tanto para "concluir" quanto para "fazer depois". */
    public function finish(Request $request): Response
    {
        $this->container->get(Settings::class)->set(self::DONE, '1');

        return Response::json(['ok' => true]);
    }
}
