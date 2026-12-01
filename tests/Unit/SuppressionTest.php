<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Repositories\SuppressionRepository;
use App\Services\Playbooks;
use App\Services\Suppression;
use App\Services\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\InMemoryAuditLog;

final class SuppressionTest extends TestCase
{
    public static function valores(): array
    {
        return [
            'e-mail' => ['  Contato@Loja.COM.br ', 'email', 'contato@loja.com.br'],
            'celular com +55' => ['+55 (22) 99999-0001', 'telefone', '22999990001'],
            'celular sem país' => ['22 99999 0001', 'telefone', '22999990001'],
            'fixo' => ['(22) 2500-0103', 'telefone', '2225000103'],
            'DDD 55 não é confundido com o país' => ['(55) 99999-0001', 'telefone', '55999990001'],
            'domínio com URL' => ['https://www.Exemplo.com.br/contato?x=1', 'dominio', 'exemplo.com.br'],
            '@ do Instagram' => ['@Loja.Exemplo', 'instagram', 'loja.exemplo'],
            'link do perfil' => ['https://www.instagram.com/Loja_Exemplo/?hl=pt', 'instagram', 'loja_exemplo'],
        ];
    }

    #[DataProvider('valores')]
    public function test_normaliza(string $raw, string $type, string $value): void
    {
        self::assertSame(['tipo' => $type, 'valor' => $value], Suppression::normalize($raw));
    }

    #[DataProvider('invalidos')]
    public function test_recusa_invalidos(string $raw): void
    {
        self::assertNull(Suppression::normalize($raw));
    }

    public static function invalidos(): array
    {
        return [[''], ['abc'], ['123'], ['a@'], ['nome da loja']];
    }

    public function test_importa_csv_com_cabecalho_repetidos_e_invalidos(): void
    {
        $service = new Suppression($this->repository(), new InMemoryAuditLog());

        $result = $service->import("\xEF\xBB\xBFvalor;motivo\r\na@x.com;pediu\r\nA@X.com\r\n\r\n(22) 99999-0001,respondeu sair\r\nlixo\r\n");

        self::assertSame(['novos' => 2, 'repetidos' => 1, 'invalidos' => 1], $result);
    }

    public function test_adicionar_invalido_gera_erro_de_campo(): void
    {
        $this->expectException(ValidationException::class);
        (new Suppression($this->repository(), new InMemoryAuditLog()))->add('nada');
    }

    public function test_slug_de_playbook(): void
    {
        self::assertSame('saude-e-bem-estar', Playbooks::slug('Saúde e bem-estar'));
        self::assertSame('playbook', Playbooks::slug('***'));
    }

    private function repository(): SuppressionRepository
    {
        return new class implements SuppressionRepository {
            private array $rows = [];

            public function add(string $type, string $value, ?string $reason): bool
            {
                if (isset($this->rows["{$type}:{$value}"])) {
                    return false;
                }
                $this->rows["{$type}:{$value}"] = $reason;

                return true;
            }

            public function search(string $term, int $limit): array
            {
                return [];
            }

            public function count(): int
            {
                return count($this->rows);
            }
        };
    }
}
