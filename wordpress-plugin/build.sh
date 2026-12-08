#!/usr/bin/env bash
# Arma los 4 zips del plugin desde el mismo código: OLZ Media, Molivoco, ilpedido (con Agenmarka) y Agenmarka sola.
# Uso: ./build.sh [carpeta_destino]
set -euo pipefail
cd "$(dirname "$0")"
OUT="$(cd "${1:-.}" && pwd)"
V=$(grep -m1 "Version:" olz-prospectos/olz-prospectos.php | awk '{print $NF}')
TMP=$(mktemp -d)
trap 'rm -rf "$TMP"' EXIT
build() { # marca carpeta nombre url zip
  local brand=$1 dir=$2 name=$3 url=$4 zipname=$5
  rm -rf "$TMP/$dir"; cp -r olz-prospectos "$TMP/$dir"
  rm -f "$TMP/$dir/includes/brand-config.php"
  if [ "$brand" != "olzmedia" ]; then
    printf "<?php\n// Marca de esta copia del plugin (la pone el empaquetado).\ndefined( 'ABSPATH' ) || exit;\ndefine( 'OLZP_BRAND', '%s' );\n" "$brand" > "$TMP/$dir/includes/brand-config.php"
    sed -i "s#^ \* Plugin Name: .*# * Plugin Name: $name#; s#^ \* Plugin URI:  .*# * Plugin URI:  $url#" "$TMP/$dir/olz-prospectos.php"
  fi
  php -l "$TMP/$dir/olz-prospectos.php" > /dev/null
  (cd "$TMP" && rm -f "$OUT/$zipname-$V.zip" && zip -qr "$OUT/$zipname-$V.zip" "$dir")
  echo "$OUT/$zipname-$V.zip"
}
build olzmedia olz-prospectos "OLZ Prospectos" "https://olzmedia.com" OLZ-Prospectos
build molivoco molivoco-prospectos "Molivoco Prospectos" "https://molivoco.com" Molivoco-Prospectos
build ilpedido ilpedido-prospectos "ilpedido Prospectos (ilpedido y Agenmarka)" "https://ilpedido.com" ilpedido-Prospectos
build agenmarka agenmarka-prospectos "Agenmarka Prospectos" "https://agenmarka.com" Agenmarka-Prospectos
