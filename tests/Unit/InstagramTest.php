<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\SettingsCards;
use App\Sources\InstagramApify;
use App\Sources\InstagramProfile;
use App\Sources\MetaInstagram;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use RuntimeException;
use Tests\Support\SettingsTestCase;

final class InstagramTest extends SettingsTestCase
{
    public function test_le_contatos_e_ultimo_post_do_perfil(): void
    {
        $profile = InstagramProfile::fromApify([
            'username' => 'Sorriso.Friburgo', 'fullName' => 'Sorriso Odontologia',
            'biography' => "Dentista em Nova Friburgo\nCRO 12345 · (22) 99999-1234 · contato@sorriso.com.br",
            'externalUrl' => 'https://linktr.ee/sorriso', 'businessCategoryName' => 'None,Dentist',
            'followersCount' => 1500, 'postsCount' => 80,
            'latestPosts' => [['timestamp' => '2026-08-01T12:00:00.000Z'], ['timestamp' => '2026-09-15T12:00:00.000Z']],
        ]);

        self::assertSame(['sorriso.friburgo', 'Dentist', 1500], [$profile->handle, $profile->category, $profile->followers]);
        self::assertSame('22999991234', $profile->phone());
        self::assertSame('contato@sorriso.com.br', $profile->email());
        self::assertSame('https://linktr.ee/sorriso', $profile->bioLink());
        self::assertStringStartsWith('2026-09-15', (string) $profile->lastPostAt);
        self::assertTrue($profile->mentions(['Nova Friburgo']));
        self::assertFalse($profile->mentions(['Teresópolis']));
    }

    public function test_telefone_vem_do_link_de_whatsapp_e_numero_solto_nao_conta(): void
    {
        $with = InstagramProfile::fromApify(['username' => 'a', 'externalUrl' => 'https://wa.me/5522988887777']);
        self::assertSame('22988887777', $with->phone());

        $without = InstagramProfile::fromApify(['username' => 'b', 'biography' => 'Desde 2015 · CNPJ 12345678000199 · CRO 22123']);
        self::assertNull($without->phone());
        self::assertNull(InstagramProfile::fromApify(['error' => 'not_found', 'username' => 'c']));
    }

    public function test_dado_bruto_guarda_so_o_necessario(): void
    {
        $kept = InstagramApify::minimize([
            'username' => 'a', 'profilePicUrl' => 'x', 'relatedProfiles' => [['username' => 'z']],
            'latestPosts' => [['timestamp' => 't', 'caption' => 'texto', 'latestComments' => [['text' => 'oi']]]],
        ]);

        self::assertArrayNotHasKey('profilePicUrl', $kept);
        self::assertArrayNotHasKey('relatedProfiles', $kept);
        self::assertSame([['timestamp' => 't']], $kept['latestPosts']);
    }

    public function test_meta_devolve_o_perfil_sem_expor_o_token_na_url(): void
    {
        $history = [];
        $meta = $this->meta($history, new Response(200, [], (string) json_encode(['business_discovery' => [
            'username' => 'loja', 'followers_count' => 10, 'media_count' => 2, 'website' => 'https://loja.com.br',
            'media' => ['data' => [['timestamp' => '2026-10-01T10:00:00+0000']]],
        ]])));

        $profile = $meta->fetch('loja');

        self::assertSame([10, 'https://loja.com.br'], [$profile->followers, $profile->bioLink()]);
        self::assertStringNotContainsString('segredo-meta', (string) $history[0]['request']->getUri());
        self::assertSame('Bearer segredo-meta', $history[0]['request']->getHeaderLine('Authorization'));
    }

    public function test_meta_recusa_cai_na_reserva_e_limite_pede_nova_tentativa(): void
    {
        $history = [];
        $meta = $this->meta($history,
            new Response(400, [], '{"error":{"code":110,"message":"Invalid user id"}}'),
            new Response(403, [], '{"error":{"code":4,"message":"rate limit"}}'),
        );

        self::assertNull($meta->fetch('pessoal'));
        self::assertNull($meta->fetch('nome){id}'), '@ inválido não vai para a consulta');
        $this->expectException(RuntimeException::class);
        $meta->fetch('loja');
    }

    private function meta(array &$history, Response ...$responses): MetaInstagram
    {
        $this->cards->save('instagram', ['meta_token' => 'segredo-meta', 'conta_id' => '123']);
        $stack = HandlerStack::create(new MockHandler($responses));
        $stack->push(Middleware::history($history));

        return new MetaInstagram(new Client(['handler' => $stack, 'http_errors' => false]), $this->cards);
    }
}
