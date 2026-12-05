#!/usr/bin/env bash
# Corre todas las pruebas del plugin: PHP (lógica sobre SQLite), render de páginas y pruebas JS (jsdom).
set -euo pipefail
cd "$(dirname "$0")"
for f in ../olz-prospectos/olz-prospectos.php ../olz-prospectos/includes/*.php; do php -l "$f" > /dev/null; done
node --check ../olz-prospectos/assets/admin.js
php test.php
sed '/^exit( \$fails/d; /test_v161\|test_v19[3-9]\|test_v11[0-9][0-9]\./d' test.php > test.php_nolexit.php
php render.php > /dev/null
[ -d node_modules ] || npm install --silent --no-audit --no-fund
for f in js-test.js js-today.js js-today2.js js-cform.js; do node "$f" | tail -1; done
echo "Todo OK"
