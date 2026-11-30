<?php

declare(strict_types=1);

namespace App\Repositories;

interface SettingsRepository
{
    /** @return array<string, array{valor: ?string, criptografado: bool}> */
    public function all(): array;

    public function put(string $key, ?string $value, bool $encrypted): void;

    public function delete(string $key): void;
}
