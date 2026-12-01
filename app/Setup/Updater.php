<?php

declare(strict_types=1);

namespace App\Setup;

use App\Core\Lock;
use PDO;
use Throwable;

/**
 * Deixa a instalação em dia depois de uma atualização do código, na primeira requisição (do site,
 * do conector ou do cron). Não depende de Terminal nem de o cron estar cadastrado.
 */
final class Updater
{
    /** Antes do autoload: extrai o pacote de dependências quando ele mudou. */
    public static function dependencies(string $base): void
    {
        $marker = "{$base}/vendor/.pacote";
        $package = trim((string) @file_get_contents("{$base}/dist/vendor.hash"));
        if (!is_file($marker) || trim((string) file_get_contents($marker)) === $package) {
            return;
        }
        self::locked($base, static fn () => Dependencies::refresh($base));
    }

    /**
     * Depois do autoload: aplica as migrations pendentes. Só consulta o banco quando a lista de
     * arquivos mudou desde a última vez.
     *
     * @param callable():PDO $connect
     * @return list<string> migrations aplicadas agora
     */
    public static function database(string $base, callable $connect): array
    {
        $dir = "{$base}/database/migrations";
        $version = hash('sha256', implode("\n", array_map('basename', glob("{$dir}/*.sql") ?: [])));
        $marker = "{$base}/storage/schema.version";
        if (trim((string) @file_get_contents($marker)) === $version) {
            return [];
        }

        $applied = [];
        self::locked($base, static function () use ($dir, $version, $marker, $connect, &$applied): void {
            if (trim((string) @file_get_contents($marker)) === $version) {
                return; // outra requisição acabou de fazer
            }
            $applied = Migrator::run($connect(), $dir);
            file_put_contents($marker, $version);
        });

        return $applied;
    }

    /** Uma atualização por vez: quem chega junto espera a primeira terminar (até 20 s). */
    private static function locked(string $base, callable $action): void
    {
        require_once "{$base}/app/Core/Lock.php";
        $deadline = microtime(true) + 20;
        do {
            $lock = Lock::acquire("{$base}/storage/locks", 'atualizacao');
            if ($lock !== null) {
                try {
                    $action();
                } finally {
                    $lock->release();
                }

                return;
            }
            usleep(200_000);
        } while (microtime(true) < $deadline);
    }
}
