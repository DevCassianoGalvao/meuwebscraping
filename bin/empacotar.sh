#!/usr/bin/env sh
# Gera dist/vendor.zip (dependências de produção) para a hospedagem não precisar do Composer.
# Rode sempre que o composer.lock mudar, dentro do container:
#   docker compose exec app sh bin/empacotar.sh
set -eu
cd "$(dirname "$0")/.."
RAIZ=$(pwd)
TMP=$(mktemp -d)

cp composer.json composer.lock "$TMP/"
mkdir -p "$TMP/app/Core"
cp app/Core/helpers.php "$TMP/app/Core/"
# Sem autoload otimizado: as classes de app/ são achadas na hora, valendo para versões novas do código.
php -r '$f = $argv[1] . "/composer.json"; $j = json_decode(file_get_contents($f), false); $j->config->{"optimize-autoloader"} = false; file_put_contents($f, json_encode($j, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));' "$TMP"
composer install --working-dir="$TMP" --no-dev --no-interaction --no-progress --quiet

mkdir -p dist
php -r '
    [$tmp, $out] = [$argv[1], $argv[2]];
    $zip = new ZipArchive();
    $zip->open($out . ".novo", ZipArchive::CREATE | ZipArchive::OVERWRITE) === true || exit(1);
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($tmp . "/vendor", FilesystemIterator::SKIP_DOTS));
    foreach ($files as $file) {
        $zip->addFile($file->getPathname(), "vendor/" . substr($file->getPathname(), strlen($tmp . "/vendor/")));
    }
    $zip->close() || exit(1);
    rename($out . ".novo", $out);
' "$TMP" "$RAIZ/dist/vendor.zip"
php -r 'echo hash_file("sha256", "composer.lock"), "\n";' > dist/vendor.hash
ls -l dist
