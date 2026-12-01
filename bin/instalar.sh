#!/usr/bin/env sh
# Instalação na hospedagem. Pode rodar de novo sem estragar nada.
#   sh bin/instalar.sh
set -eu
cd "$(dirname "$0")/.."
. bin/lib.sh

echo "== 1/5 Conferindo o PHP"
achar_php
echo "Usando $PHP_BIN ($("$PHP_BIN" -r 'echo PHP_VERSION;'))"

echo "== 2/5 Dependências"
instalar_dependencias
mkdir -p storage/logs storage/sessions storage/locks
chmod 700 storage/sessions storage/locks
proteger_htaccess

echo "== 3/5 Banco de dados e .env"
"$PHP_BIN" bin/configurar-env.php

echo "== 4/5 Tabelas"
"$PHP_BIN" database/migrate.php

echo "== 5/5 Seu usuário"
printf 'Seu e-mail para entrar no sistema (Enter para pular): '
read -r EMAIL || EMAIL=""
if [ -n "$EMAIL" ]; then
  "$PHP_BIN" bin/criar-usuario.php "$EMAIL" || echo "Para tentar de novo: $PHP_BIN bin/criar-usuario.php $EMAIL"
fi

RAIZ=$(pwd)
cat <<FIM

Instalação concluída.

Cadastre estes dois comandos em cPanel > Cron Jobs:

  A cada minuto   (* * * * *)
  $PHP_BIN $RAIZ/cron/worker.php >> $RAIZ/storage/logs/cron.log 2>&1

  A cada 5 minutos (*/5 * * * *)
  $PHP_BIN $RAIZ/cron/schedule.php >> $RAIZ/storage/logs/cron.log 2>&1

Guarde uma cópia do arquivo $RAIZ/.env: a APP_KEY dele abre as chaves salvas no sistema.
FIM
