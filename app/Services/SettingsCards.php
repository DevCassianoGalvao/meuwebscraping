<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\AuditLogRepository;
use App\Services\Connection\TestResult;
use DateTimeImmutable;
use InvalidArgumentException;
use RuntimeException;

/** Regras dos cartões de Configurações: valores padrão, validação, gravação e situação de cada um. */
final class SettingsCards
{
    public const EXPIRY_WARNING_DAYS = 7;

    /** @param array<string, array<string,mixed>> $schema */
    public function __construct(
        private readonly Settings $settings,
        private readonly AuditLogRepository $audit,
        private readonly McpTokens $tokens,
        private readonly array $schema,
    ) {
    }

    /** Valor em vigor de um campo (o salvo ou o padrão). Segredos voltam decifrados. */
    public function value(string $card, string $field): ?string
    {
        $definition = $this->field($card, $field);

        return $this->settings->get("{$card}.{$field}", $definition['padrao'] ?? null);
    }

    /** @return array<string, ?string> */
    public function values(string $card): array
    {
        $values = [];
        foreach (array_keys($this->card($card)['campos']) as $field) {
            $values[$field] = $this->value($card, $field);
        }

        return $values;
    }

    /**
     * Grava só os campos enviados. Segredo em branco mantém o que já está salvo.
     *
     * @param array<string,mixed> $input
     */
    public function save(string $card, array $input, string $origin = 'painel'): void
    {
        $fields = $this->card($card)['campos'];
        $clean = [];
        $errors = [];

        foreach (array_intersect_key($input, $fields) as $name => $raw) {
            $definition = $fields[$name];
            if (!is_scalar($raw) && $raw !== null) {
                $errors[$name] = 'Valor inválido.';
                continue;
            }
            if ($definition['tipo'] === 'segredo') {
                $secret = trim((string) $raw);
                if ($secret === '') {
                    continue;
                }
                if (mb_strlen($secret) > 4000 || preg_match('/[\r\n]/', $secret)) {
                    $errors[$name] = 'Cole só a chave, em uma linha.';
                    continue;
                }
                $clean[$name] = $secret;
                continue;
            }
            try {
                $clean[$name] = $this->normalize($definition, $raw);
            } catch (InvalidArgumentException $e) {
                $errors[$name] = $e->getMessage();
            }
        }

        if ($card === 'email') {
            $start = $clean['janela_inicio'] ?? $this->value('email', 'janela_inicio');
            $end = $clean['janela_fim'] ?? $this->value('email', 'janela_fim');
            if (!isset($errors['janela_fim']) && $end <= $start) {
                $errors['janela_fim'] = 'O fim precisa ser depois do início.';
            }
        }

        if ($errors !== []) {
            throw new ValidationException($errors);
        }
        if ($clean === []) {
            return;
        }

        $changed = [];
        foreach ($clean as $name => $value) {
            $secret = $fields[$name]['tipo'] === 'segredo';
            // Não regrava o que não mudou, para não apagar o resultado do último teste à toa.
            if (!$secret && $value === $this->value($card, $name)) {
                continue;
            }
            $this->settings->set("{$card}.{$name}", $value, $secret);
            $changed[] = $name;
        }

        if ($changed !== []) {
            $this->settings->delete("teste.{$card}");
            // Só os nomes dos campos: valores (e segredos) não vão para o log.
            $this->audit->add($origin, 'configuracoes.salvar', ['cartao' => $card, 'campos' => $changed], 'ok');
        }
    }

    public function recordTest(string $card, TestResult $result): void
    {
        $this->card($card);
        $this->settings->setJson("teste.{$card}", [
            'ok' => $result->ok,
            'texto' => $result->message,
            'quando' => date('Y-m-d H:i'),
        ]);
    }

    /** Apaga um segredo salvo (o campo volta a ficar vazio). */
    public function removeSecret(string $card, string $field, string $origin = 'painel'): void
    {
        $definition = $this->field($card, $field);
        if ($definition['tipo'] !== 'segredo') {
            throw new ValidationException([$field => 'Só chaves e senhas podem ser removidas assim.']);
        }
        $this->settings->delete("{$card}.{$field}");
        $this->audit->add($origin, 'configuracoes.remover_chave', ['cartao' => $card, 'campo' => $field], 'ok');
    }

    /** Situação de todos os cartões para a tela. Segredos saem apenas mascarados. */
    public function state(?DateTimeImmutable $today = null): array
    {
        $cards = [];
        foreach ($this->schema as $id => $card) {
            $fields = [];
            $unreadable = false;
            foreach ($card['campos'] as $name => $definition) {
                $field = ['nome' => $name] + $definition;
                if (isset($definition['opcoes'])) {
                    $field['opcoes'] = array_map(
                        static fn ($value, $label) => ['valor' => (string) $value, 'rotulo' => $label],
                        array_keys($definition['opcoes']),
                        array_values($definition['opcoes']),
                    );
                }
                if ($definition['tipo'] === 'segredo') {
                    $field['valor'] = '';
                    try {
                        $field['mascara'] = $this->settings->masked("{$id}.{$name}");
                    } catch (RuntimeException) {
                        $field['mascara'] = 'ilegível';
                        $unreadable = true;
                    }
                } else {
                    $field['valor'] = (string) $this->value($id, $name);
                }
                $fields[] = $field;
            }

            [$status, $summary] = $this->status($id, $card, $fields, $unreadable, $today);
            $cards[] = [
                'id' => $id,
                'nome' => $card['nome'],
                'icone' => $card['icone'],
                'botao' => $card['botao'],
                'status' => $status,
                'resumo' => $summary,
                'teste' => $this->settings->getJson("teste.{$id}"),
                'campos' => $fields,
            ];
        }

        return $cards;
    }

    /** Aviso de vencimento do token da Meta, ou null. */
    public function metaExpiryWarning(?DateTimeImmutable $today = null): ?string
    {
        $date = $this->value('instagram', 'vence_em');
        if ($date === null || $date === '' || !$this->settings->has('instagram.meta_token')) {
            return null;
        }
        $today = ($today ?? new DateTimeImmutable())->setTime(0, 0);
        $days = (int) $today->diff(new DateTimeImmutable($date))->format('%r%a');

        return match (true) {
            $days < 0 => 'O token da Meta venceu.',
            $days === 0 => 'O token da Meta vence hoje.',
            $days === 1 => 'O token da Meta vence amanhã.',
            $days <= self::EXPIRY_WARNING_DAYS => "O token da Meta vence em {$days} dias.",
            default => null,
        };
    }

    /**
     * @param array<string,mixed> $card
     * @param list<array<string,mixed>> $fields
     * @return array{0:string,1:string}
     */
    private function status(string $id, array $card, array $fields, bool $unreadable, ?DateTimeImmutable $today): array
    {
        if ($unreadable) {
            return ['erro', 'Chave ilegível: a APP_KEY mudou. Cole a chave de novo.'];
        }

        $filled = [];
        foreach ($fields as $field) {
            $filled[$field['nome']] = ($field['tipo'] === 'segredo' ? $field['mascara'] : $field['valor']) ?: null;
        }
        $missing = array_filter($card['obrigatorios'], static fn ($name) => $filled[$name] === null);
        if ($id === 'mcp' && !$this->tokens->connected()) {
            return ['vazio', 'Nenhuma conexão ainda'];
        }
        if ($missing !== []) {
            return ['vazio', $card['descricao']];
        }

        $warning = $id === 'instagram' ? $this->metaExpiryWarning($today) : null;
        if ($warning !== null) {
            return ['erro', $warning];
        }

        $test = $this->settings->getJson("teste.{$id}");
        if ($test === null) {
            return ['pendente', $card['descricao']];
        }

        return [$test['ok'] ? 'ok' : 'erro', 'Testado em ' . date('d/m H:i', (int) strtotime($test['quando']))];
    }

    /** @param array<string,mixed> $definition */
    private function normalize(array $definition, mixed $raw): string
    {
        $type = $definition['tipo'];
        if ($type === 'switch') {
            return in_array($raw, [true, 1, '1', 'true', 'on'], true) ? '1' : '0';
        }

        $value = trim(str_replace("\r\n", "\n", (string) $raw));
        if ($type !== 'area' && str_contains($value, "\n")) {
            throw new InvalidArgumentException('Use uma linha só.');
        }
        if (mb_strlen($value) > ($type === 'area' ? 5000 : 255)) {
            throw new InvalidArgumentException('Texto longo demais.');
        }

        if ($type === 'lista') {
            if (!array_key_exists($value, $definition['opcoes'])) {
                throw new InvalidArgumentException('Escolha uma das opções.');
            }

            return $value;
        }
        if ($type === 'number') {
            return $this->normalizeNumber($definition, $value);
        }
        if ($value === '') {
            // Campo com padrão não pode ficar vazio; os demais podem.
            if (in_array($type, ['time'], true)) {
                throw new InvalidArgumentException('Informe o horário.');
            }

            return '';
        }

        $valid = match ($type) {
            'time' => (bool) preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $value),
            'date' => ($d = DateTimeImmutable::createFromFormat('!Y-m-d', $value)) !== false && $d->format('Y-m-d') === $value,
            'email' => filter_var($value, FILTER_VALIDATE_EMAIL) !== false,
            'host' => (bool) preg_match('/^[a-z0-9]([a-z0-9.-]*[a-z0-9])?$/i', $value),
            'digitos' => (bool) preg_match('/^\d{1,30}$/', $value),
            'arroba' => (bool) preg_match('/^@?[a-z0-9._]{1,30}$/i', $value),
            'url' => filter_var($value, FILTER_VALIDATE_URL) !== false && preg_match('#^https?://[^?\#@]+$#i', $value),
            'telefone' => (bool) preg_match('/^\d{10,13}$/', (string) preg_replace('/[\s()+.-]/', '', $value)),
            default => true,
        };
        if (!$valid) {
            throw new InvalidArgumentException(match ($type) {
                'time' => 'Use o formato HH:MM.',
                'date' => 'Data inválida.',
                'email' => 'E-mail inválido.',
                'host' => 'Informe só o endereço do servidor, como smtp.seudominio.com.br.',
                'digitos' => 'Use apenas números.',
                'arroba' => 'Perfil inválido.',
                'url' => 'Informe um endereço como https://seudominio.com.br.',
                default => 'Telefone inválido.',
            });
        }

        return match ($type) {
            'arroba' => ltrim($value, '@'),
            'url' => rtrim($value, '/'),
            default => $value,
        };
    }

    /** @param array<string,mixed> $definition */
    private function normalizeNumber(array $definition, string $value): string
    {
        $value = str_replace(',', '.', $value);
        if (!is_numeric($value)) {
            throw new InvalidArgumentException('Informe um número.');
        }
        $number = (float) $value;
        if ($number < $definition['min'] || $number > $definition['max']) {
            throw new InvalidArgumentException("Use um valor entre {$definition['min']} e {$definition['max']}.");
        }
        if ($definition['inteiro'] ?? false) {
            if (floor($number) !== $number) {
                throw new InvalidArgumentException('Use um número inteiro.');
            }

            return (string) (int) $number;
        }

        return number_format($number, 2, '.', '');
    }

    /** @return array<string,mixed> */
    private function card(string $card): array
    {
        return $this->schema[$card] ?? throw new InvalidArgumentException("Cartão desconhecido: {$card}");
    }

    /** @return array<string,mixed> */
    private function field(string $card, string $field): array
    {
        return $this->card($card)['campos'][$field]
            ?? throw new InvalidArgumentException("Campo desconhecido: {$card}.{$field}");
    }
}
