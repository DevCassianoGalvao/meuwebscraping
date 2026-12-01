<?php

declare(strict_types=1);

namespace App\Setup;

use RuntimeException;
use ZipArchive;

/**
 * Dependências de produção empacotadas em dist/vendor.zip, para a hospedagem não precisar do
 * Composer. Este arquivo não pode depender de nada do vendor/.
 */
final class Dependencies
{
    /** @return bool true quando vendor/ está pronto para uso */
    public static function ready(string $base): bool
    {
        return is_file("{$base}/vendor/autoload.php");
    }

    public static function install(string $base): void
    {
        $zip = "{$base}/dist/vendor.zip";
        if (!class_exists(ZipArchive::class)) {
            throw new RuntimeException('Ative a extensão "zip" do PHP no cPanel (Select PHP Version → Extensões).');
        }
        $archive = new ZipArchive();
        if (!is_file($zip) || $archive->open($zip) !== true) {
            throw new RuntimeException('Não consegui abrir dist/vendor.zip. Atualize o repositório.');
        }
        $ok = $archive->extractTo($base);
        $archive->close();
        if (!$ok || !self::ready($base)) {
            throw new RuntimeException('Não consegui extrair as dependências. Confira as permissões da pasta do projeto.');
        }
        file_put_contents("{$base}/vendor/.pacote", self::packageHash($base));
    }

    /**
     * Depois de uma atualização do código, extrai o pacote novo. Um vendor/ instalado pelo
     * Composer (sem o marcador) nunca é mexido.
     */
    public static function refresh(string $base): void
    {
        $marker = "{$base}/vendor/.pacote";
        if (is_file($marker) && trim((string) file_get_contents($marker)) !== self::packageHash($base)) {
            self::install($base);
        }
    }

    private static function packageHash(string $base): string
    {
        return trim((string) @file_get_contents("{$base}/dist/vendor.hash"));
    }
}
