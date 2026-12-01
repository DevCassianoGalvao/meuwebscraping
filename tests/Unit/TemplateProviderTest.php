<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Ai\TemplateProvider;
use App\Services\QueueBuilder;
use App\Services\WhatsAppLink;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class TemplateProviderTest extends TestCase
{
    private static function templates(): array
    {
        return require dirname(__DIR__, 2) . '/config/templates.php';
    }

    private static function write(array $company = [], array $signals = [], ?string $slug = 'saude-bem-estar'): array
    {
        return (new TemplateProvider(self::templates()))->write([
            'empresa' => $company + ['nome' => 'Clínica Sorriso', 'nota' => '4.8', 'avaliacoes' => 230],
            'sinais' => $signals,
            'playbook' => $slug === null ? null : ['slug' => $slug, 'oferta_principal' => 'Site com agendamento', 'objecoes_json' => '["Já tenho Instagram."]'],
            'perfil' => ['nome' => 'Cassiano Galvão', 'assinatura' => "Cassiano Galvão\ncassianogalvao.com.br"],
        ]);
    }

    private static function signal(string $code, string $evidence): array
    {
        return ['codigo' => $code, 'pontos' => 10, 'evidencia' => $evidence];
    }

    public function test_dentista_sem_site_no_tom_leve(): void
    {
        $r = self::write(['nome' => 'Dra. Amanda Guimarães - Odontologia'], [self::signal('sem_site', 'Perfil no Google Maps sem site cadastrado')]);

        self::assertStringStartsWith('Olá, Dra. Amanda, tudo bem? Meu nome é Cassiano, sou web designer', $r['whatsapp']);
        self::assertStringContainsString('Vi no seu perfil do Google que você ainda não tem um site', $r['whatsapp']);
        self::assertStringContainsString('teria interesse em conhecer meu trabalho?', $r['whatsapp']);
        self::assertStringEndsWith('Posso te apresentar meu portfólio.', $r['whatsapp']);
        self::assertStringNotContainsString('exemplos', $r['whatsapp']);
        self::assertSame(['Perfil no Google Maps sem site cadastrado'], $r['fatos_citados']);
        self::assertSame(0.7, $r['confianca']);
        self::assertSame([3, 7], array_column($r['followups'], 'dia'));
    }

    public function test_empresa_e_fonte_instagram(): void
    {
        $r = self::write(['nome' => 'Clínica Sorriso', 'fonte' => 'instagram'], [self::signal('site_e_rede_social', 'O link da bio leva a linktr.ee')]);

        self::assertStringStartsWith('Olá, tudo bem? Meu nome é Cassiano', $r['whatsapp']);
        self::assertStringContainsString('o link da bio do seu Instagram leva para uma rede social', $r['whatsapp']);
        self::assertSame('Dr. Paulo', TemplateProvider::addressing('DR PAULO Silva'));
        self::assertNull(TemplateProvider::addressing('Drogaria Central'));
    }

    #[DataProvider('playbooks')]
    public function test_regras_do_prd_em_todos_os_playbooks(string $slug): void
    {
        $r = self::write(
            ['nome' => 'Distribuidora e Atacadista de Alimentos da Serra Fluminense Limitada - Unidade Centro | Nova Friburgo'],
            [self::signal('site_fraco', 'O site abre sem HTTPS')],
            $slug,
        );

        self::assertLessThanOrEqual(600, mb_strlen($r['whatsapp']));
        self::assertLessThanOrEqual(60, mb_strlen($r['email_assunto']));
        self::assertLessThanOrEqual(120, count(preg_split('/\s+/u', trim($r['email_corpo']))));
        self::assertSame(1, substr_count(str_replace('tudo bem?', '', $r['whatsapp']), '?'), 'uma única pergunta além do cumprimento');
        self::assertStringContainsString('Se não fizer sentido, me avisa que não envio mais.', $r['email_corpo']);
        self::assertStringContainsString('cassianogalvao.com.br', $r['email_corpo']);
        self::assertDoesNotMatchRegularExpression('/R\$|US\$|preço|garant/iu', $r['whatsapp'] . $r['email_corpo']);
        self::assertLessThanOrEqual(2, count($r['fatos_citados']));
    }

    public static function playbooks(): array
    {
        return array_map(static fn (string $slug) => [$slug], array_keys(self::templates()));
    }

    public function test_reputacao_ruim_nunca_e_dita_ao_cliente_e_pede_revisao(): void
    {
        $r = self::write(['nota' => '3.2', 'avaliacoes' => 4], [self::signal('reputacao_baixa', 'Nota 3,2 no Google')]);

        self::assertStringNotContainsString('3,2', $r['whatsapp'] . $r['email_corpo']);
        self::assertSame([], $r['fatos_citados']);
        self::assertSame(0.5, $r['confianca']);
    }

    public function test_link_do_whatsapp(): void
    {
        self::assertSame('5522999990001', WhatsAppLink::number('22999990001', '2225000103'));
        self::assertSame('552225000103', WhatsAppLink::number(null, '(22) 2500-0103'));
        self::assertNull(WhatsAppLink::number(null, null));
        self::assertSame('https://wa.me/5522999990001?text=Oi%21%20Tudo%20bem%3F%0A%26', WhatsAppLink::build('5522999990001', "Oi! Tudo bem?\n&"));
    }

    public function test_filtros_da_campanha(): void
    {
        $company = ['nome' => 'OdontoCompany Friburgo', 'telefone_normalizado' => '2225000103', 'telefone_celular' => null,
            'email' => null, 'avaliacoes' => 10, 'sinais' => 'sem_instagram,site_fraco'];

        self::assertTrue(QueueBuilder::passes($company, []));
        self::assertTrue(QueueBuilder::passes($company, ['sem_site' => true]));
        self::assertFalse(QueueBuilder::passes(['sinais' => 'sem_instagram'] + $company, ['sem_site' => true]));
        self::assertFalse(QueueBuilder::passes($company, ['so_celular' => true]));
        self::assertFalse(QueueBuilder::passes($company, ['min_avaliacoes' => 11]));
        self::assertFalse(QueueBuilder::passes($company, ['excluir' => ['Odonto Company']]));
        self::assertFalse(QueueBuilder::passes(['telefone_normalizado' => null] + $company, []), 'sem como abordar');
    }
}
