#!/usr/bin/env sh
# Compila o CSS com o Tailwind standalone (sem Node). O CSS final vai no repositório.
#   sh bin/tailwind.sh           compila o app e o protótipo
#   sh bin/tailwind.sh --watch   recompila o CSS do app enquanto você edita
set -eu
cd "$(dirname "$0")/.."

VERSAO=v4.3.5
case "$(uname -s)" in
  MINGW*|MSYS*|CYGWIN*) ARQ=tailwindcss-windows-x64.exe; BIN=tools/tailwindcss.exe ;;
  Darwin) ARQ="tailwindcss-macos-$([ "$(uname -m)" = arm64 ] && echo arm64 || echo x64)"; BIN=tools/tailwindcss ;;
  *) ARQ="tailwindcss-linux-$([ "$(uname -m)" = aarch64 ] && echo arm64 || echo x64)"; BIN=tools/tailwindcss ;;
esac

if [ ! -f "$BIN" ]; then
  URL="https://github.com/tailwindlabs/tailwindcss/releases/download/$VERSAO"
  mkdir -p tools
  curl -fL "$URL/$ARQ" -o "$BIN.baixando"
  ESPERADO=$(curl -fsL "$URL/sha256sums.txt" | grep "$ARQ\$" | awk '{print $1}')
  OBTIDO=$(sha256sum "$BIN.baixando" | awk '{print $1}')
  [ "$ESPERADO" = "$OBTIDO" ] || { echo "Checksum não confere; arquivo descartado." >&2; rm -f "$BIN.baixando"; exit 1; }
  mv "$BIN.baixando" "$BIN"
  chmod +x "$BIN"
fi

"$BIN" -i resources/css/app.css -o public/assets/css/app.css --minify "$@"
[ "$#" -gt 0 ] || "$BIN" -i prototype/src/input.css -o prototype/assets/app.css --minify
