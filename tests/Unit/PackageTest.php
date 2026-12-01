<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Setup\Dependencies;
use PHPUnit\Framework\TestCase;
use ZipArchive;

final class PackageTest extends TestCase
{
    public function test_pacote_de_dependencias_acompanha_o_composer_lock(): void
    {
        $base = dirname(__DIR__, 2);

        self::assertSame(
            hash_file('sha256', "{$base}/composer.lock"),
            trim((string) file_get_contents("{$base}/dist/vendor.hash")),
            'O composer.lock mudou: rode "sh bin/empacotar.sh" no container.',
        );
        $zip = new ZipArchive();
        self::assertTrue($zip->open("{$base}/dist/vendor.zip"));
        self::assertNotFalse($zip->locateName('vendor/autoload.php'));
        self::assertNotFalse($zip->locateName('vendor/guzzlehttp/guzzle/src/Client.php'));
        self::assertFalse($zip->locateName('vendor/phpunit/phpunit/composer.json'), 'sem dependências de desenvolvimento');
        $zip->close();
    }

    public function test_vendor_do_composer_nunca_e_sobrescrito(): void
    {
        $base = sys_get_temp_dir() . '/mws-' . bin2hex(random_bytes(4));
        mkdir("{$base}/vendor", 0700, true);
        file_put_contents("{$base}/vendor/autoload.php", '<?php // do composer');

        Dependencies::refresh($base);

        self::assertStringContainsString('do composer', (string) file_get_contents("{$base}/vendor/autoload.php"));
    }
}
