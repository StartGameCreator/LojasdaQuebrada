# CHANGELOG — Auditoria (base: RELATORIO_TECNICO_AUDITORIA_LOJA_NA_RUA.md)

## Corrigido
1. **Arquitetura duplicada**: o código do marketplace ficava em `backend/` sem estar integrado ao Laravel da raiz. Agora é uma única estrutura na raiz (`app/`, `config/`, `database/`, `routes/`, `tests/`). `integrar.sh` move `backend/` antigo para backup (não apaga).
2. **Só 4 rotas no `route:list`**: `bootstrap/app.php` não registrava `routes/api.php`. Novo `bootstrap/app.php` com `api:` + respostas JSON para `/api/*`. `lnr:doctor --fix` também corrige.
3. **Sanctum ausente**: `integrar.sh`/`docker/bootstrap.sh` executam `composer require laravel/sanctum`. Adicionada migration protegida (`2026_11_01_000000`) da tabela `personal_access_tokens` (não colide com a publicada pelo pacote).
4. **Pest não declarado**: instalado por `integrar.sh` (`pestphp/pest` + `pest-plugin-laravel`, dev).
5. **Segurança — webhook ERP**: segredo vazio na conexão permitia acesso com `?secret=` vazio; agora exige segredo não vazio (`ErpWebhookController`).
6. `.env.example` completo (inclui `BLING_BASE_URL`, `TINY_BASE_URL`, `SANCTUM_*`, `MAIL_*`). Nenhuma credencial real incluída.
7. Porta padrão da API: 8000 (iniciar.sh/.bat, proxy do Vite, Docker). Dicas do `lnr:doctor` atualizadas (sem `install:api`).
8. `routes/web.php` mínimo; Docker ajustado para raiz = Laravel e sem `migrate:fresh`.

## Já estava correto (conferido)
Rotas do frontend ↔ API (59/59), classes/namespaces, chaves de config, factories/fillable vs. schema, webhook de pagamento consulta o provedor (não confia no corpo), upload de nota valida pdf/xml (5 MB), policies com bypass Master.

## Não alterado / observações
- `User::$fillable` contém `role`: o registro público limita a buyer/seller (`AuthController`); manter assim.
- Token Sanctum sem expiração por padrão: defina `SANCTUM_EXPIRATION` (minutos) se quiser expirar (exige `config/sanctum.php` publicado: `php artisan vendor:publish --provider="Laravel\Sanctum\SanctumServiceProvider"`).

---
# 2ª rodada (base: RELATORIO_PENDENCIAS_CLAUDE_LOJA_NA_RUA.md)
| Arquivo | Mudança | Por quê |
|---|---|---|
| `integrar.sh` | reescrito: `--dry-run`, `--yes`, validação de PHP 8.3+/Node 20+/Composer/pdo_sqlite, backup tar.gz de app/bootstrap/config/database/routes/tests/composer.*/.env, confirmação antes de mover `backend/`, logs completos por etapa, etapas dependentes puladas em falha (todas listadas no relatório), restauração de composer.json/lock se `composer require` falhar, `migrate:status` | itens 4.2, 4.5 |
| `montar-pasta-autonoma.sh` (novo) | cria pasta autônoma com `composer create-project laravel/laravel ^13` + pacote | item 4.1 (alternativa autônoma) |
| `scripts/verificacao-estatica/*` (novo) | `endpoints.py`, `imports-frontend.py`, `migrations-simulador.php` + `stub.php` + README | item 5.2: scripts citados agora vão no pacote |
| `COMO-RODAR.md`, `README.md` | deixa explícito que é pacote de sobreposição, o que sobrescreve/preserva, caminhos A/B, limitações | 4.1, 4.16 |
| `iniciar.sh`, `iniciar.bat` | comentários e detecção da arquitetura antiga (`backend/`) removidos; Laravel na raiz, front em `frontend/` | 4.16, 5.6 |
| `tests/Feature/TokenAuthTest.php` (novo) | sem token/token inválido → 401; Bearer válido em `/api/me`; logout revoga; comprador/vendedor barrados em `/api/admin`; pedidos exigem login | 4.4, 4.11 |
| `app/Console/Commands/Doctor.php` | dica de Sanctum é `composer require laravel/sanctum` (conferido por `grep -rn "artisan composer"`: 0 ocorrências) | 4.3 |
Modelo de autenticação: **exclusivamente Bearer token** (Sanctum `HasApiTokens`, sem cookies/CSRF/SPA stateful); é o que o frontend usa (`Authorization: Bearer`).
