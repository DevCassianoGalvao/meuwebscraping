<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\Diagnosis;
use App\Services\PlaybookMatcher;
use App\Services\Scoring;
use App\Sources\GoogleMapsSource;
use App\Support\Link;
use App\Support\Phone;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class DiagnosisTest extends TestCase
{
    private array $rules;
    private Link $links;

    protected function setUp(): void
    {
        $this->rules = require dirname(__DIR__, 2) . '/config/diagnosis.php';
        $this->links = new Link($this->rules['dominios_sociais'], $this->rules['dominios_compartilhados']);
    }

    private static function company(array $data = []): array
    {
        return $data + [
            'place_id' => 'p1', 'segmento' => 'Dentista', 'nome' => 'Clínica', 'website' => null, 'dominio' => null,
            'instagram' => null, 'nota' => '4.8', 'avaliacoes' => 230, 'telefone_celular' => '22999990001',
            'telefone_normalizado' => '22999990001', 'email' => null, 'cnae' => null, 'porte' => null, 'data_abertura' => null,
        ];
    }

    /** @return array<string, array{codigo:string, pontos:int, evidencia:string}> */
    private function signals(array $company, ?array $site = null, array $social = [], int $units = 1): array
    {
        $found = (new Diagnosis($this->rules, $this->links))->run($company, $site, $social, $units, new DateTimeImmutable('2026-11-30'));

        return array_column($found, null, 'codigo');
    }

    private static function site(array $data = []): array
    {
        return $data + ['tipo' => 'site', 'alcancado' => true, 'https' => true, 'viewport' => true,
            'copyright' => 2026, 'tem_whatsapp' => true, 'paginas' => ['a']];
    }

    public function test_dentista_sem_site_do_exemplo_do_prd(): void
    {
        $signals = $this->signals(self::company());

        self::assertSame(['sem_site', 'sem_instagram', 'alto_volume_atendimento'], array_keys($signals));
        self::assertSame(30, $signals['sem_site']['pontos']);
        self::assertStringContainsString('230 avaliações', $signals['alto_volume_atendimento']['evidencia']);
    }

    public function test_site_que_e_rede_social_nao_conta_como_sem_site(): void
    {
        $signals = $this->signals(self::company(['website' => 'https://linktr.ee/x', 'avaliacoes' => 40]));

        self::assertArrayHasKey('site_e_rede_social', $signals);
        self::assertArrayNotHasKey('sem_site', $signals);
        self::assertStringContainsString('linktr.ee', $signals['site_e_rede_social']['evidencia']);
    }

    public function test_link_de_site_na_bio_do_instagram_evita_sem_site(): void
    {
        $signals = $this->signals(self::company(), social: ['instagram' => ['bio_link' => 'https://clinica.com.br', 'ultimo_post_em' => '2026-09-29 10:00:00']]);

        self::assertArrayNotHasKey('sem_site', $signals);
        self::assertArrayNotHasKey('sem_instagram', $signals);
        self::assertSame('Último post no Instagram há 61 dias', $signals['instagram_parado']['evidencia']);
    }

    public function test_site_fraco_lista_os_problemas(): void
    {
        $company = self::company(['website' => 'http://velho.com.br', 'instagram' => 'x']);
        $signals = $this->signals($company, self::site(['https' => false, 'viewport' => false, 'copyright' => 2024, 'tem_whatsapp' => false]));

        self::assertStringContainsString('sem HTTPS', $signals['site_fraco']['evidencia']);
        self::assertStringContainsString('meta viewport', $signals['site_fraco']['evidencia']);
        self::assertStringContainsString('2024', $signals['site_fraco']['evidencia']);
        self::assertArrayHasKey('sem_botao_whatsapp', $signals);
    }

    public function test_site_bom_nao_gera_sinal_e_copyright_do_ano_passado_passa(): void
    {
        $company = self::company(['website' => 'https://bom.com.br', 'instagram' => 'x', 'avaliacoes' => 40]);

        self::assertSame([], $this->signals($company, self::site(['copyright' => 2025])));
    }

    public function test_site_que_nao_abriu_nao_gera_afirmacao_sobre_ele(): void
    {
        $company = self::company(['website' => 'https://fora.com.br', 'avaliacoes' => 40]);

        self::assertSame([], $this->signals($company, self::site(['alcancado' => false, 'tem_whatsapp' => false, 'https' => null])));
    }

    public function test_empresa_nova_operacao_complexa_e_reputacao(): void
    {
        $company = self::company([
            'website' => 'https://dist.com.br', 'instagram' => 'x', 'nota' => '4.1', 'avaliacoes' => 9,
            'data_abertura' => '2026-10-14', 'cnae' => '4639701', 'porte' => 'EPP',
        ]);
        $signals = $this->signals($company, self::site(), units: 2);

        self::assertSame('CNPJ aberto há 47 dias', $signals['empresa_nova']['evidencia']);
        self::assertStringContainsString('2 unidades', $signals['operacao_complexa']['evidencia']);
        self::assertStringContainsString('B2B', $signals['operacao_complexa']['evidencia']);
        self::assertSame('Nota 4,1 no Google e só 9 avaliações', $signals['reputacao_baixa']['evidencia']);
    }

    public function test_peso_zerado_desliga_o_sinal(): void
    {
        $this->rules['pesos']['sem_site'] = 0;

        self::assertArrayNotHasKey('sem_site', $this->signals(self::company()));
    }

    public function test_score_com_teto_de_necessidade_e_faixas(): void
    {
        $scoring = new Scoring($this->rules);
        $company = self::company(['dominio' => 'clinica.com.br', 'email' => 'contato@clinica.com.br']);
        $signals = [['pontos' => 30], ['pontos' => 25]];

        $score = $scoring->score($company, $signals, ['prioridade' => 20], ['instagram' => ['seguidores' => 3500]]);

        self::assertSame(
            ['necessidade' => 40, 'capacidade' => 18, 'encaixe' => 20, 'contato' => 15, 'total' => 93, 'faixa' => 'A'],
            $score,
        );
        $weak = $scoring->score(
            self::company(['avaliacoes' => null, 'telefone_celular' => null, 'telefone_normalizado' => '2225000103']),
            [['pontos' => 10]],
            null,
            [],
        );
        self::assertSame(['necessidade' => 10, 'capacidade' => 0, 'encaixe' => 10, 'contato' => 3, 'total' => 23, 'faixa' => 'C'], $weak);
        self::assertSame('B', $scoring->score(self::company(['avaliacoes' => 60]), [['pontos' => 30]], ['prioridade' => 5], [])['faixa']);
    }

    public function test_playbook_por_cnae_categoria_e_palavra_inteira(): void
    {
        $playbooks = [
            ['id' => 1, 'cnae_prefixos' => '["56"]', 'palavras_chave' => '["bar","restaurante"]'],
            ['id' => 2, 'cnae_prefixos' => '["8630"]', 'palavras_chave' => '["dentista","odontológica"]'],
            ['id' => 3, 'cnae_prefixos' => '["86"]', 'palavras_chave' => '["barbearia"]'],
        ];
        $match = static fn (array $c) => PlaybookMatcher::match($c, $playbooks)['id'] ?? null;

        self::assertSame(2, $match(['cnae' => '8630-5/04']));
        self::assertSame(2, $match(['segmento' => 'Clínica Odontologica', 'nome' => 'X']));
        self::assertSame(3, $match(['segmento' => 'Barbearia', 'nome' => 'X']));
        self::assertSame(1, $match(['segmento' => 'Bares', 'nome' => 'X']));
        self::assertSame(1, $match(['segmento' => 'Restaurante', 'nome' => 'Dentista Burger']));
        self::assertNull($match(['segmento' => 'Floricultura', 'nome' => 'Embarque']));
    }

    public function test_google_maps_normaliza_o_item(): void
    {
        $source = new GoogleMapsSource($this->links);
        $lead = $source->normalize([
            'title' => ' Clínica ', 'placeId' => 'abc', 'phoneUnformatted' => '+5522999990001', 'state' => 'Rio de Janeiro',
            'website' => 'https://www.instagram.com/clinica.x', 'totalScore' => 0, 'reviewsCount' => 0, 'city' => 'Nova Friburgo',
        ], ['uf' => 'RJ']);

        self::assertSame('Clínica', $lead['nome']);
        self::assertSame('(22) 99999-0001', $lead['telefone']);
        self::assertSame('22999990001', $lead['telefone_celular']);
        self::assertSame('RJ', $lead['uf']);
        self::assertSame('clinica.x', $lead['instagram']);
        self::assertNull($lead['dominio']);
        self::assertNull($lead['nota']);
        self::assertNull($source->normalize(['title' => 'x', 'placeId' => 'y', 'permanentlyClosed' => true], []));
        self::assertNull($source->normalize(['title' => 'sem id'], []));
    }

    public function test_dominio_proprio_e_telefone(): void
    {
        self::assertSame('clinica.com.br', $this->links->ownDomain('https://www.Clinica.com.br/x'));
        self::assertNull($this->links->ownDomain('https://sites.google.com/view/x'));
        self::assertNull($this->links->ownDomain('https://api.whatsapp.com/send?phone=1'));
        self::assertSame('55999990001', Phone::normalize('(55) 99999-0001'));
        self::assertFalse(Phone::isMobile('2225000103'));
        self::assertNull(Phone::normalize('0800 123'));
    }
}
