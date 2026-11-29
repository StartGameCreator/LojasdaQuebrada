#!/usr/bin/env bash
# Lojas da Quebrada — pacote de integração Laravel 13.
# Rode na RAIZ do projeto Laravel (onde está o arquivo "artisan"), depois de extrair o zip por cima.
#
#   ./integrar.sh --dry-run   só verifica o ambiente e mostra o que faria (não altera nada)
#   ./integrar.sh             integra (pede confirmação antes de mover backend/ antigo)
#   ./integrar.sh --yes       sem perguntas
#
# NUNCA usa migrate:fresh. Testes/migrations de verificação rodam em SQLite EM MEMÓRIA (descartável).
# NÃO sobrescreve o .env. Gera: logs-integracao/<data>/*.log (sem truncar) e EVIDENCIAS-EXECUCAO.md.
set -u
DRY=0; YES=0
for a in "$@"; do case "$a" in --dry-run) DRY=1;; --yes) YES=1;; *) echo "Opção desconhecida: $a"; exit 2;; esac; done

cd "$(dirname "$(readlink -f "$0")")" || exit 1
ROOT="$(pwd)"; TS="$(date +%Y%m%d-%H%M%S)"
LOGDIR="$ROOT/logs-integracao/$TS"; BKP="$ROOT/_backup_antes_da_integracao/$TS"
REPORT="$ROOT/EVIDENCIAS-EXECUCAO.md"
STEPS=(); STATUS=(); FAILED=0

erro() { echo "[ERRO] $*" >&2; exit 1; }
[ -f artisan ] || erro 'Não achei "artisan" aqui. Extraia o zip sobre a raiz do esqueleto Laravel 13 (veja COMO-RODAR.md).'
[ -f composer.json ] || erro "composer.json ausente: este diretório não é um projeto Laravel."
for f in bootstrap/app.php routes/api.php app/Http/Controllers/Api/AuthController.php database/migrations/2026_11_01_000000_create_personal_access_tokens_table.php; do
  [ -f "$f" ] || erro "Arquivo do pacote ausente: $f (extraia o zip completo antes de rodar)."
done

# ---- pré-requisitos ----
faltando=()
command -v php >/dev/null || faltando+=("php (sudo apt install php-cli)")
command -v composer >/dev/null || faltando+=("composer (https://getcomposer.org/download/)")
command -v node >/dev/null || faltando+=("node 20+ (https://nodejs.org)")
command -v npm >/dev/null || faltando+=("npm")
if command -v php >/dev/null; then
  php -r 'exit(PHP_VERSION_ID>=80300?0:1);' || faltando+=("PHP 8.3+ (atual: $(php -r 'echo PHP_VERSION;'))")
  php -m | grep -qi '^pdo_sqlite$' || faltando+=("extensão pdo_sqlite (sudo apt install php-sqlite3)")
fi
if command -v node >/dev/null; then
  [ "$(node -v | sed 's/^v//;s/\..*//')" -ge 20 ] 2>/dev/null || faltando+=("Node 20+ (atual: $(node -v))")
fi
if [ ${#faltando[@]} -gt 0 ]; then printf '[ERRO] Pré-requisito faltando: %s\n' "${faltando[@]}" >&2; exit 1; fi

echo "Projeto: $ROOT"
echo "php $(php -r 'echo PHP_VERSION;') | $(composer --version 2>/dev/null | head -1) | node $(node -v) | npm $(npm -v)"
[ $DRY -eq 1 ] && {
  echo; echo "[DRY-RUN] Nada será alterado. Faria:"
  echo "  1. backup de app bootstrap config database routes tests composer.json composer.lock .env sqlite em $BKP"
  [ -d backend ] && echo "  2. (com confirmação) mover backend/ antigo para $BKP/backend_antigo" || echo "  2. backend/ antigo não existe: nada a mover"
  echo "  3. composer require laravel/sanctum; composer require --dev pestphp/pest pestphp/pest-plugin-laravel"
  echo "  4. route:list, migrate:status/migrate/test em SQLite em memória, lnr:doctor, npm install, npm run build"
  exit 0
}

mkdir -p "$LOGDIR" "$BKP"
# ---- backup amplo (tudo que o processo pode alterar) ----
itens=(); for i in app bootstrap config database routes tests composer.json composer.lock .env phpunit.xml; do [ -e "$i" ] && itens+=("$i"); done
tar --exclude='database/*.sqlite-journal' -czf "$BKP/arquivos-do-projeto.tar.gz" "${itens[@]}" || erro "Falha ao criar o backup; nada foi alterado."
echo "Backup: $BKP/arquivos-do-projeto.tar.gz"

# ---- backend/ antigo: só move com confirmação e depois de conferir que os arquivos novos existem ----
if [ -d backend ]; then
  ok=$YES
  if [ $YES -eq 0 ]; then read -r -p "Mover a pasta antiga backend/ para o backup (não apaga)? [s/N] " r; [[ "$r" =~ ^[sSyY]$ ]] && ok=1; fi
  if [ $ok -eq 1 ]; then mv backend "$BKP/backend_antigo" && echo "backend/ movida para $BKP/backend_antigo"; else echo "backend/ mantida (código duplicado: remova-a quando quiser)."; fi
fi

[ -f .env ] || { cp .env.example .env && echo ".env criado a partir do .env.example"; }

# ---- execução de etapas: loga tudo; falha em etapa pula as dependentes ----
etapa() { # etapa "nome" dependeDe(0/1) cmd...
  local nome="$1" dep="$2"; shift 2
  local n=$(( ${#STEPS[@]} + 1 )); local log="$LOGDIR/$(printf '%02d' $n).log"
  STEPS+=("$nome")
  if [ "$dep" = 1 ] && [ $FAILED -eq 1 ]; then STATUS+=("PULADA|-|"); echo "[PULADA] $nome (etapa anterior falhou)"; return 1; fi
  echo; echo "=== $nome"; echo "\$ $*"
  { echo "# $nome"; echo "\$ $*"; echo "# dir: $(pwd)"; echo "# inicio: $(date '+%F %T')"; } >"$log"
  "$@" >>"$log" 2>&1; local rc=$?
  echo "# fim: $(date '+%F %T') | codigo de saida: $rc" >>"$log"
  tail -n 15 "$log"
  STATUS+=("$([ $rc -eq 0 ] && echo OK || echo FALHOU)|$rc|$log")
  [ $rc -ne 0 ] && FAILED=1
  return $rc
}

restaurar_composer() {
  case "${STATUS[-1]:-}" in FALHOU*) ;; *) return 0;; esac
  echo "[RECUPERAÇÃO] Restaurando composer.json/composer.lock do backup."
  tar -xzf "$BKP/arquivos-do-projeto.tar.gz" composer.json 2>/dev/null
  tar -xzf "$BKP/arquivos-do-projeto.tar.gz" composer.lock 2>/dev/null
}
sqlite_mem=(env DB_CONNECTION=sqlite DB_DATABASE=:memory: CACHE_STORE=array SESSION_DRIVER=array QUEUE_CONNECTION=sync)

etapa "Versões das ferramentas" 0 bash -c 'php -v; composer --version; node -v; npm -v; php artisan --version'
etapa "composer install (se faltar vendor/)" 0 bash -c '[ -f vendor/autoload.php ] || composer install --no-interaction'
etapa "composer require laravel/sanctum" 1 composer require laravel/sanctum --no-interaction || restaurar_composer
etapa "composer require --dev pest + plugin laravel" 1 composer require --dev pestphp/pest pestphp/pest-plugin-laravel --with-all-dependencies --no-interaction || restaurar_composer
etapa "composer show laravel/sanctum" 1 composer show laravel/sanctum
etapa "composer dump-autoload" 1 composer dump-autoload
etapa "php artisan route:list --path=api" 1 php artisan route:list --path=api
etapa "migrate:status (SQLite em memória)" 1 "${sqlite_mem[@]}" php artisan migrate:status
etapa "migrate --force (SQLite em memória; descartável)" 1 "${sqlite_mem[@]}" php artisan migrate --force
etapa "php artisan test (SQLite em memória)" 1 "${sqlite_mem[@]}" php artisan test
etapa "php artisan lnr:doctor (contra o SEU .env; só leitura)" 1 php artisan lnr:doctor
etapa "npm install (frontend)" 0 bash -c 'cd frontend && npm install'
etapa "npm run build (frontend)" 1 bash -c 'cd frontend && npm run build'

# ---- relatório final: lista TODAS as etapas ----
{
  echo "# Evidências de execução — $(date '+%F %T')"; echo
  echo "Diretório: \`$ROOT\` | Logs completos: \`logs-integracao/$TS/\`"; echo
  echo "| # | Etapa | Resultado | Código | Log |"; echo "|---|---|---|---|---|"
  for i in "${!STEPS[@]}"; do IFS='|' read -r st rc lg <<<"${STATUS[$i]}"; echo "| $((i+1)) | ${STEPS[$i]} | $st | $rc | ${lg#$ROOT/} |"; done
} >"$REPORT"
echo; echo "Relatório: $REPORT"
if [ $FAILED -eq 0 ]; then echo "TODAS as etapas passaram."; else
  echo "HOUVE FALHAS. Envie EVIDENCIAS-EXECUCAO.md e a pasta logs-integracao/$TS/."
  echo "Recuperação: backup em $BKP (composer.json/lock já restaurados se o composer falhou)."; fi
echo "Para criar as tabelas no SEU banco: php artisan migrate   (nunca migrate:fresh)"
exit $FAILED
