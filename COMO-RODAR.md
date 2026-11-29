# Como rodar — Lojas da Quebrada (WSL Debian 13)

Projeto em `C:\loja-na-rua` = `/mnt/c/loja-na-rua` no WSL. Dica: `/mnt/c` é lento; para `composer install`/`npm install` mais rápidos, copie o projeto para `~/loja-na-rua`.

## 0. Antes de tudo (backup)
Copie sua pasta atual (`C:\loja-na-rua`) e seu `.env` para outro lugar. Este pacote **não** traz `.env`, `vendor/`, `node_modules/` nem banco de dados. Ele **não sobrescreve** seu `.env`.

## 1. Pré-requisitos (uma vez)
```bash
sudo apt update
sudo apt install -y php-cli php-mbstring php-xml php-curl php-zip php-sqlite3 php-mysql php-bcmath php-intl unzip curl git
php -v          # precisa ser 8.3 ou mais novo (Debian 13 traz 8.4)
# Composer: https://getcomposer.org/download/    Node 20+: https://nodejs.org (ou nvm)
```

## 2. Escolha UM caminho

> **Este zip é um "pacote de integração Laravel 13": NÃO contém `artisan`, `composer.json`, `composer.lock` nem `vendor/`.**
> Ele deve ser extraído **por cima** da raiz do seu Laravel existente (que fornece esses arquivos). Nunca substitua a pasta inteira por ele.
> Arquivos que o pacote **não** traz e portanto **não** sobrescreve: `.env`, `artisan`, `composer.json/lock`, `public/`, `vendor/`, `storage/`, banco de dados. Arquivos que ele **sobrescreve** (por isso o backup do `integrar.sh`): `bootstrap/app.php`, `routes/web.php`, `routes/api.php`, `routes/console.php`, e os conteúdos de `app/`, `config/{erp,geocoding,marketplace,payments}.php`, `database/`, `tests/`, `frontend/`.

**Caminho A — sobre a pasta atual** (abaixo).
**Caminho B — pasta nova autônoma** (esqueleto oficial + pacote, sem tocar na atual):
```bash
./montar-pasta-autonoma.sh ~/lojas-da-quebrada-nova   # usa composer create-project laravel/laravel ^13 (precisa de internet)
cd ~/lojas-da-quebrada-nova && ./integrar.sh
```

### Caminho A
```bash
cd /mnt/c/loja-na-rua
unzip -o ~/loja-na-rua-corrigido.zip -d .   # ajuste o caminho do zip
sed -i 's/\r$//' *.sh                       # evita erro de CRLF do Windows
chmod +x integrar.sh iniciar.sh
```
Seu `.env` existente continua intacto. Se não existir, o `integrar.sh` cria um a partir do `.env.example`.

## 3. Integrar e verificar
```bash
./integrar.sh --dry-run   # 1º: só confere ambiente e mostra o plano, não altera nada
./integrar.sh             # depois: integra de verdade (pede confirmação antes de mover backend/)
```
Ele: faz backup (`_backup_antes_da_integracao/`), move a pasta antiga `backend/` para o backup (não apaga), instala `laravel/sanctum` e `pest`, roda migrations e testes em **SQLite em memória** (banco descartável), roda `lnr:doctor` e o build do frontend. Registra versões, comandos, códigos de saída e logs completos em `logs-integracao/<data>/` e gera **`EVIDENCIAS-EXECUCAO.md`** listando todas as etapas (inclusive as puladas por falha anterior). Se o `composer require` falhar, `composer.json/lock` são restaurados do backup (`_backup_antes_da_integracao/<data>/arquivos-do-projeto.tar.gz`). Se algo falhar, envie esse arquivo.

## 4. Criar as tabelas no seu banco
```bash
php artisan migrate               # NUNCA use migrate:fresh no banco com dados
php artisan db:seed --class=CategorySeeder
php artisan storage:link
php artisan master:create         # cria o usuário Master (pede a senha)
php artisan demo:catalog          # opcional: vitrine fictícia
```

## 5. Ligar
```bash
./iniciar.sh      # API em http://127.0.0.1:8000 e Vite em http://localhost:5173 (porta ocupada = o script avisa e para; não mata processos alheios)
```
Fila (ERP, notas, reembolsos): `START_QUEUE=1 ./iniciar.sh`. Agendador: `php artisan schedule:work`.

## Problemas comuns
- **404 "A API não tem rota"**: `php artisan lnr:doctor --fix` (registra `routes/api.php` no `bootstrap/app.php`; este pacote já traz o correto).
- **`Class ...Sanctum... not found`**: `composer require laravel/sanctum` e `php artisan migrate`.
- **Imagens não carregam**: `php artisan storage:link` e confira `APP_URL=http://localhost:8000`.

## Verificações estáticas (opcionais)
`scripts/verificacao-estatica/` (veja o README da pasta). Não substituem `php artisan test`.

## Limitações conhecidas
- Etiqueta de envio é **própria** (PDF 10x15 gerado pelo sistema); **não** compra frete de transportadora.
- `frontend/package-lock.json` não veio no pacote (sem npm no ambiente de correção): o primeiro `npm install` o gera; faça commit dele.
- Não testado em Windows nativo (`iniciar.bat`) nem em Docker.
