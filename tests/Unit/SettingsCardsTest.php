<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\Connection\TestResult;
use App\Services\ValidationException;
use DateTimeImmutable;
use Tests\Support\SettingsTestCase;

final class SettingsCardsTest extends SettingsTestCase
{
    public function test_seis_cartoes_com_padroes_do_prd(): void
    {
        self::assertSame(
            ['ia', 'coleta', 'instagram', 'email', 'perfil', 'mcp'],
            array_column($this->cards->state(), 'id'),
        );
        self::assertSame('claude-haiku-5-5', $this->cards->value('ia', 'modelo'));
        self::assertSame('4.50', $this->cards->value('coleta', 'teto_usd'));
        self::assertSame('0', $this->cards->value('mcp', 'aprovar_emails'));
        self::assertSame('1', $this->cards->value('mcp', 'grupo_leads'));
    }

    public function test_segredo_e_cifrado_mascarado_e_nunca_vai_para_a_tela_nem_para_o_log(): void
    {
        $this->cards->save('coleta', ['apify_token' => '  apify_api_SEGREDO9876  ']);

        self::assertSame('apify_api_SEGREDO9876', $this->cards->value('coleta', 'apify_token'));
        self::assertTrue($this->repo->rows['coleta.apify_token']['criptografado']);
        self::assertStringNotContainsString('SEGREDO', json_encode($this->cards->state()));
        self::assertStringNotContainsString('SEGREDO', json_encode($this->audit->entries));
        self::assertStringContainsString('9876', json_encode($this->cards->state()));
    }

    public function test_segredo_em_branco_mantem_o_salvo(): void
    {
        $this->cards->save('coleta', ['apify_token' => 'token-original-1234']);
        $this->cards->save('coleta', ['apify_token' => '', 'teto_usd' => '3,5']);

        self::assertSame('token-original-1234', $this->cards->value('coleta', 'apify_token'));
        self::assertSame('3.50', $this->cards->value('coleta', 'teto_usd'));
    }

    public function test_campo_desconhecido_e_ignorado(): void
    {
        $this->cards->save('coleta', ['onboarding.concluido' => '1', 'xpto' => '2']);

        self::assertSame([], $this->repo->rows);
    }

    public function test_validacao_nao_grava_nada_quando_um_campo_falha(): void
    {
        try {
            $this->cards->save('email', ['host' => 'https://smtp.x.com/', 'porta' => '70000', 'remetente' => 'x', 'usuario' => 'ok']);
            self::fail('Deveria recusar');
        } catch (ValidationException $e) {
            self::assertSame(['host', 'porta', 'remetente'], array_keys($e->errors));
        }
        self::assertSame([], $this->repo->rows);
    }

    public function test_janela_de_envio_precisa_terminar_depois_do_inicio(): void
    {
        $this->expectException(ValidationException::class);
        $this->cards->save('email', ['janela_inicio' => '18:00', 'janela_fim' => '14:00']);
    }

    public function test_modelo_fora_da_lista_e_recusado(): void
    {
        $this->expectException(ValidationException::class);
        $this->cards->save('ia', ['modelo' => 'modelo-inventado']);
    }

    public function test_situacao_vazio_pendente_ok_e_volta_a_pendente_quando_muda(): void
    {
        self::assertSame('vazio', $this->cardState('coleta')['status']);

        $this->cards->save('coleta', ['apify_token' => 'abc123456789']);
        self::assertSame('pendente', $this->cardState('coleta')['status']);

        $this->cards->recordTest('coleta', TestResult::ok('certo'));
        self::assertSame('ok', $this->cardState('coleta')['status']);

        // Salvar sem mudar nada preserva o resultado do teste.
        $this->cards->save('coleta', ['teto_usd' => '4.50', 'apify_token' => '']);
        self::assertSame('ok', $this->cardState('coleta')['status']);

        $this->cards->save('coleta', ['teto_usd' => '4.00']);
        self::assertSame('pendente', $this->cardState('coleta')['status']);

        $this->cards->recordTest('coleta', TestResult::fail('falhou'));
        self::assertSame('erro', $this->cardState('coleta')['status']);
    }

    public function test_mcp_depende_de_token_ativo(): void
    {
        self::assertSame('vazio', $this->cardState('mcp')['status']);
        $this->tokens->generate();
        self::assertSame('pendente', $this->cardState('mcp')['status']);
    }

    public function test_aviso_de_vencimento_do_token_da_meta(): void
    {
        $today = new DateTimeImmutable('2026-11-30');
        $this->cards->save('instagram', ['vence_em' => '2026-12-06']);
        self::assertNull($this->cards->metaExpiryWarning($today), 'sem token não avisa');

        $this->cards->save('instagram', ['meta_token' => 'EAAB-token', 'conta_id' => '178414']);
        self::assertSame('O token da Meta vence em 6 dias.', $this->cards->metaExpiryWarning($today));

        $this->cards->save('instagram', ['vence_em' => '2026-11-29']);
        self::assertSame('O token da Meta venceu.', $this->cards->metaExpiryWarning($today));

        $this->cards->save('instagram', ['vence_em' => '2027-01-30']);
        self::assertNull($this->cards->metaExpiryWarning($today));
    }

    public function test_chave_ilegivel_aparece_como_erro_sem_quebrar_a_tela(): void
    {
        $this->repo->put('ia.anthropic_key', base64_encode(random_bytes(64)), true);

        $card = $this->cardState('ia');
        self::assertSame('erro', $card['status']);
        self::assertStringContainsString('APP_KEY', $card['resumo']);
    }

    public function test_gerar_token_mcp_revoga_o_anterior_e_guarda_so_o_hash(): void
    {
        $first = $this->tokens->generate();
        $second = $this->tokens->generate();

        self::assertMatchesRegularExpression('/^mws_[a-f0-9]{48}$/', $second);
        self::assertNotSame($first, $second);
        self::assertSame(substr($second, -4), $this->tokens->active()['ultimos4']);
        self::assertStringNotContainsString($second, json_encode($this->audit->entries));

        $this->tokens->revoke();
        self::assertNull($this->tokens->active());
    }
}
