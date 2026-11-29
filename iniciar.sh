#!/usr/bin/env bash
# ============================================================
#  Lojas da Quebrada - inicia a API (Laravel, porta 8000) e o Vite
#  (frontend React, porta 5173) ao mesmo tempo, no Linux.
#
#  Uso (na raiz do projeto Laravel; o frontend fica em frontend/):
#      chmod +x iniciar.sh      # so na primeira vez
#      ./iniciar.sh             # sobe tudo; Ctrl+C para os dois
#      ./iniciar.sh --migrate   # roda "php artisan migrate" antes de subir
#
#  Opcoes por variavel de ambiente:
#      API_PORT=8000  VITE_PORT=5173  START_QUEUE=1 (fila: ERP, notas, reembolsos)
#      NO_BROWSER=1 (nao abrir o navegador)
# ============================================================
set -u

API_PORT="${API_PORT:-8000}"
VITE_PORT="${VITE_PORT:-5173}"
START_QUEUE="${START_QUEUE:-0}"
NO_BROWSER="${NO_BROWSER:-0}"
RUN_MIGRATE=0
[ "${1:-}" = "--migrate" ] && RUN_MIGRATE=1

cd "$(dirname "$(readlink -f "$0")")" || exit 1
ROOT="$(pwd)"

if [ -t 1 ]; then R=$'\033[31m'; G=$'\033[32m'; Y=$'\033[33m'; B=$'\033[1m'; N=$'\033[0m'; else R=; G=; Y=; B=; N=; fi
erro() { echo "${R}[ERRO]${N} $*" >&2; exit 1; }
aviso() { echo "${Y}[AVISO]${N} $*"; }
passo() { echo; echo "${B}=== $* ===${N}"; }

# --- 1) O Laravel fica na RAIZ (arquivo artisan) e o frontend em frontend/ ---
BACK=""
for d in .; do
  if [ -f "$d/artisan" ]; then BACK="$d"; break; fi
done
[ -n "$BACK" ] || erro 'Nao achei o arquivo "artisan" na raiz. Rode este script na raiz do projeto Laravel 13 (veja COMO-RODAR.md).'

FRONT=""
for d in frontend; do
  if [ -f "$d/package.json" ]; then FRONT="$d"; break; fi
done
[ -n "$FRONT" ] || erro "Nao achei o package.json do frontend em frontend/."

# --- 2) Programas necessarios ---
command -v php >/dev/null 2>&1 || erro "PHP nao encontrado. No Debian: sudo apt install php-cli php-mbstring php-xml php-curl php-zip php-sqlite3 php-mysql unzip"
command -v npm >/dev/null 2>&1 || erro "Node.js/npm nao encontrado. Instale o Node 20+ (https://nodejs.org ou via nvm)."
php -r 'exit(PHP_VERSION_ID >= 80300 ? 0 : 1);' || aviso "PHP $(php -r 'echo PHP_VERSION;') e antigo: o Laravel 13 pede PHP 8.3+ (no Debian use o repositorio packages.sury.org)."
NODE_MAJOR="$(node -v 2>/dev/null | sed 's/^v//; s/\..*//')"
if [ -n "$NODE_MAJOR" ] && [ "$NODE_MAJOR" -lt 20 ] 2>/dev/null; then aviso "Node $(node -v) e antigo: use o Node 20 ou mais novo."; fi

# --- 3) Portas livres? ---
porta_em_uso() { (exec 3<>"/dev/tcp/127.0.0.1/$1") 2>/dev/null; }
porta_em_uso "$API_PORT" && erro "A porta $API_PORT ja esta em uso. Feche o programa que a usa ou rode: API_PORT=8002 ./iniciar.sh"
porta_em_uso "$VITE_PORT" && erro "A porta $VITE_PORT ja esta em uso. Feche o programa que a usa ou rode: VITE_PORT=5174 ./iniciar.sh"

# --- 4) Backend ---
passo "Preparando o backend em $BACK"
(
  cd "$BACK" || exit 1
  if [ ! -f vendor/autoload.php ]; then
    command -v composer >/dev/null 2>&1 || erro "Composer nao encontrado. No Debian: sudo apt install composer (ou https://getcomposer.org)."
    echo "Instalando dependencias PHP, pode demorar..."
    composer install --no-interaction || erro "composer install falhou."
  fi
  if [ ! -f .env ]; then
    if [ -f .env.example ]; then cp .env.example .env && echo "Criei o .env a partir do .env.example"; else aviso "Nao ha .env nem .env.example nesta pasta."; fi
  fi
  if [ -f .env ] && ! grep -q '^APP_KEY=base64:' .env; then
    echo "Gerando APP_KEY..."
    php artisan key:generate --force || exit 1
  fi
  # Garante que as rotas /api (login, cadastro...) estao registradas no bootstrap/app.php
  php artisan lnr:doctor --routes-only --fix || aviso 'Rotas /api nao registradas: rode "php artisan lnr:doctor --fix" e veja a mensagem.'
  # Laravel precisa gravar nestas pastas
  for p in storage bootstrap/cache; do
    [ -d "$p" ] && [ ! -w "$p" ] && chmod -R u+rwX "$p" 2>/dev/null
  done
  if [ "$RUN_MIGRATE" = 1 ]; then
    echo "Rodando migrations..."
    php artisan migrate --force || exit 1
  fi
) || exit 1

# --- 5) Frontend ---
passo "Preparando o frontend em $FRONT"
if [ ! -d "$FRONT/node_modules" ]; then
  echo "Instalando dependencias do frontend, pode demorar..."
  (cd "$FRONT" && npm install) || erro "npm install falhou."
fi

# --- 6) Sobe tudo no mesmo terminal; Ctrl+C (ou um dos dois cair) encerra os dois ---
passo "Iniciando"
PARANDO=0
parar() {
  [ "$PARANDO" = 1 ] && return
  PARANDO=1
  echo; echo "${Y}Parando os servidores...${N}"
  trap - INT TERM EXIT
  kill 0 2>/dev/null   # encerra o grupo de processos deste script (API, Vite e fila)
}
trap parar INT TERM EXIT

prefixar() { # prefixar "ROTULO" "COR"
  sed -u "s/^/$2[$1]$N /"
}

# APP_URL na porta certa: as URLs das fotos dos produtos sao montadas a partir dele.
( cd "$BACK" && APP_URL="http://127.0.0.1:$API_PORT" php artisan serve --host=127.0.0.1 --port="$API_PORT" 2>&1 | prefixar API "$G" ) &
API_PID=$!

# VITE_API_PROXY faz o /api do site ir para a porta da API (127.0.0.1 evita o problema de IPv6 do Node).
( cd "$FRONT" && VITE_API_PROXY="http://127.0.0.1:$API_PORT" npm run dev -- --port "$VITE_PORT" --strictPort 2>&1 | prefixar VITE "$B" ) &
VITE_PID=$!

if [ "$START_QUEUE" = 1 ]; then
  ( cd "$BACK" && php artisan queue:work --tries=3 --sleep=2 2>&1 | prefixar FILA "$Y" ) &
fi

# Abre o navegador quando o Vite responder (so se houver ambiente grafico)
if [ "$NO_BROWSER" != 1 ] && command -v xdg-open >/dev/null 2>&1 && { [ -n "${DISPLAY:-}" ] || [ -n "${WAYLAND_DISPLAY:-}" ]; }; then
  (
    for _ in $(seq 1 40); do
      porta_em_uso "$VITE_PORT" && { xdg-open "http://localhost:$VITE_PORT" >/dev/null 2>&1; break; }
      sleep 0.5
    done
  ) &
fi

echo
echo "  Site: ${B}http://localhost:$VITE_PORT${N}"
echo "  API : http://127.0.0.1:$API_PORT/api"
echo "  Ctrl+C para parar tudo."
echo

# Fica aqui enquanto API e Vite estiverem vivos (o abridor de navegador nao conta).
while kill -0 "$API_PID" 2>/dev/null && kill -0 "$VITE_PID" 2>/dev/null; do sleep 1; done
echo "${R}Um dos servidores parou (veja as mensagens acima).${N}"
parar
