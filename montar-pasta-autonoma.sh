#!/usr/bin/env bash
# Cria uma pasta AUTÔNOMA: esqueleto oficial do Laravel 13 (composer create-project) + este pacote por cima.
# Não toca na sua pasta atual. Uso:  ./montar-pasta-autonoma.sh ~/lojas-da-quebrada-nova
set -eu
DEST="${1:?Informe a pasta de destino (nova), ex.: ~/lojas-da-quebrada-nova}"
[ -e "$DEST" ] && { echo "[ERRO] $DEST já existe; escolha uma pasta nova."; exit 1; }
PKG="$(cd "$(dirname "$(readlink -f "$0")")" && pwd)"
composer create-project laravel/laravel "$DEST" "^13.0" --no-interaction
# o pacote por cima do esqueleto (sem .env, vendor, node_modules, backups ou logs)
tar -C "$PKG" --exclude='./.env' --exclude='./vendor' --exclude='./node_modules' --exclude='./frontend/node_modules' \
    --exclude='./_backup_antes_da_integracao' --exclude='./logs-integracao' -cf - . | tar -C "$DEST" -xf -
echo "Pasta criada em $DEST. Próximo passo:  cd $DEST && ./integrar.sh"
