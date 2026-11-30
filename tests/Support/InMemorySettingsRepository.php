<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Repositories\SettingsRepository;

final class InMemorySettingsRepository implements SettingsRepository
{
    /** @var array<string, array{valor: ?string, criptografado: bool}> */
    public array $rows = [];

    public int $loads = 0;

    public function all(): array
    {
        $this->loads++;

        return $this->rows;
    }

    public function put(string $key, ?string $value, bool $encrypted): void
    {
        $this->rows[$key] = ['valor' => $value, 'criptografado' => $encrypted];
    }

    public function delete(string $key): void
    {
        unset($this->rows[$key]);
    }
}
