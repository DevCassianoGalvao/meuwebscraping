# Funções comuns aos scripts de instalação e atualização. Carregado com ". bin/lib.sh".

# Primeiro PHP 8.2+ disponível. Em cPanel o "php" padrão costuma ser antigo.
# Para forçar um específico:  PHP=/caminho/do/php sh bin/instalar.sh
achar_php() {
  for c in "${PHP:-}" \
    /opt/cpanel/ea-php84/root/usr/bin/php /opt/cpanel/ea-php83/root/usr/bin/php /opt/cpanel/ea-php82/root/usr/bin/php \
    /opt/alt/php84/usr/bin/php /opt/alt/php83/usr/bin/php /opt/alt/php82/usr/bin/php \
    "$(command -v php || true)"; do
    [ -n "$c" ] && [ -x "$c" ] || continue
    # Precisa ser o PHP de linha de comando, 8.2+ e com todas as extensões.
    if "$c" -r 'exit(PHP_SAPI === "cli" && PHP_VERSION_ID >= 80200 && !array_filter(["curl","dom","json","mbstring","pdo_mysql","sodium"], fn($e) => !extension_loaded($e)) ? 0 : 1);' 2>/dev/null; then
      PHP_BIN=$c
      return 0
    fi
  done

  echo "Não encontrei um PHP 8.2 ou maior com as extensões necessárias." >&2
  for c in /opt/cpanel/ea-php8*/root/usr/bin/php /opt/alt/php8*/usr/bin/php "$(command -v php || true)"; do
    [ -n "$c" ] && [ -x "$c" ] || continue
    "$c" -r '$f = array_filter(["curl","dom","json","mbstring","pdo_mysql","sodium"], fn($e) => !extension_loaded($e)); echo PHP_BINARY, " = ", PHP_VERSION, $f ? " (faltam: " . implode(", ", $f) . ")" : "", PHP_EOL;' >&2 2>/dev/null || true
  done
  echo "Ative a versão e as extensões no cPanel (ou peça ao suporte) e rode de novo." >&2
  return 1
}

# Instala as dependências com o Composer do servidor ou baixa um, conferindo a assinatura.
instalar_dependencias() {
  COMPOSER_BIN=""
  for c in /opt/cpanel/composer/bin/composer "$(command -v composer || true)" tools/composer.phar; do
    [ -n "$c" ] && [ -f "$c" ] || continue
    if "$PHP_BIN" "$c" --version >/dev/null 2>&1; then COMPOSER_BIN=$c; break; fi
  done

  if [ -z "$COMPOSER_BIN" ]; then
    echo "Baixando o Composer..."
    mkdir -p tools
    "$PHP_BIN" -r '
      $sig = trim((string) file_get_contents("https://composer.github.io/installer.sig"));
      $setup = (string) file_get_contents("https://getcomposer.org/installer");
      if ($sig === "" || !hash_equals($sig, hash("sha384", $setup))) { fwrite(STDERR, "Assinatura do instalador não confere.\n"); exit(1); }
      file_put_contents("tools/composer-setup.php", $setup);'
    "$PHP_BIN" tools/composer-setup.php --quiet --install-dir=tools --filename=composer.phar
    rm -f tools/composer-setup.php
    COMPOSER_BIN=tools/composer.phar
  fi

  "$PHP_BIN" "$COMPOSER_BIN" install --no-dev --optimize-autoloader --no-interaction
}

# O cPanel acrescenta linhas ao public/.htaccess (versão do PHP); o Git passa a ignorar essa mudança.
proteger_htaccess() {
  command -v git >/dev/null 2>&1 && git update-index --skip-worktree public/.htaccess 2>/dev/null || true
}
