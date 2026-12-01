<?php

declare(strict_types=1);

namespace App\Mcp;

use App\Core\Container;
use App\Services\ValidationException;

/**
 * Uma ferramenta do conector. Chama os mesmos serviços das telas. Nenhuma envia mensagem.
 */
abstract class Tool
{
    /** Nome usado pelo Claude. */
    public const NAME = '';
    /** Grupo do interruptor em Configurações: leads, mensagens, pipeline, campanhas, playbooks, analise, aprovar_emails. */
    public const GROUP = '';
    /** true quando altera dados: vai para o audit_log e não é marcada como somente leitura. */
    public const WRITES = false;
    public const DESCRIPTION = '';

    public function __construct(protected readonly Container $c)
    {
    }

    /** @return array<string, array<string,mixed>> propriedades do JSON Schema de entrada */
    public function properties(): array
    {
        return [];
    }

    /** @return list<string> */
    public function required(): array
    {
        return [];
    }

    /**
     * @param array<string,mixed> $args já validados pelo esquema
     * @return array{0:string, 1:array<string,mixed>} [resumo curto, dados]
     */
    abstract public function run(array $args): array;

    /** @return array<string,mixed> */
    public function schema(): array
    {
        $schema = ['type' => 'object', 'properties' => $this->properties() ?: new \stdClass()];
        if ($this->required() !== []) {
            $schema['required'] = $this->required();
        }

        return $schema;
    }

    /** @return array<string,mixed> */
    protected static function str(string $description, array $extra = []): array
    {
        return ['type' => 'string', 'description' => $description] + $extra;
    }

    /** @return array<string,mixed> */
    protected static function int(string $description, int $min = 1, int $max = PHP_INT_MAX): array
    {
        return ['type' => 'integer', 'description' => $description, 'minimum' => $min] + ($max < PHP_INT_MAX ? ['maximum' => $max] : []);
    }

    /** @return array<string,mixed> */
    protected static function list(string $description): array
    {
        return ['type' => 'array', 'items' => ['type' => 'string'], 'description' => $description];
    }

    /** @return array<string,mixed> */
    protected static function bool(string $description): array
    {
        return ['type' => 'boolean', 'description' => $description];
    }

    /** @return array<string,mixed> */
    protected static function leadId(): array
    {
        return self::int('ID do lead');
    }

    protected function notFound(string $what): never
    {
        throw new ValidationException(['id' => "{$what} não encontrado."]);
    }
}
