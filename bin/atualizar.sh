#!/usr/bin/env sh
# Depois de "Update from Remote" no cPanel:
#   sh bin/atualizar.sh
set -eu
cd "$(dirname "$0")/.."
. bin/lib.sh

achar_php
instalar_dependencias
proteger_htaccess
"$PHP_BIN" database/migrate.php
echo "Atualização concluída."
