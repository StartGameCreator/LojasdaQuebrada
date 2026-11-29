# RELATORIO-TESTES

**Ambiente onde as correções foram feitas (sandbox Linux):** PHP 8.3.6, Node 22, Composer 2.8.12 (binário presente), **sem acesso a Packagist, npm e GitHub**. Consequência: não há `vendor/`, `artisan` nem Laravel real aqui. **Nada que dependa de Laravel/Composer/npm foi executado.** Este relatório não usa "aprovado" para o que não rodou.

## A. Executado neste ambiente (comando → resultado → código)
| Verificação | Comando | Resultado | Cód. |
|---|---|---|---|
| Sintaxe PHP (app, bootstrap, config, database, routes, tests) | `php -l` em cada `.php` | sem erros | 0 |
| Sintaxe dos scripts | `bash -n integrar.sh iniciar.sh montar-pasta-autonoma.sh` | ok | 0 |
| `integrar.sh --dry-run` (cópia descartável, `artisan` falso) | `./integrar.sh --dry-run` | imprime ambiente e plano; nada alterado | 0 |
| `integrar.sh --bogus` | idem | recusa opção desconhecida | 2 |
| `integrar.sh --yes` (cópia descartável, `artisan` falso, sem rede) | `./integrar.sh --yes` | backup criado, `backend/` movida, `composer require` falhou (sem rede, cód. 100), composer.json restaurado, 8 etapas dependentes **PULADAS** e todas listadas em `EVIDENCIAS-EXECUCAO.md`; sai com 1 | 1 (esperado) |
| Rotas ↔ chamadas do frontend | `python3 scripts/verificacao-estatica/endpoints.py` | 79 rotas, 59 chamadas; 7 alertas = falsos positivos conhecidos (prefixo `erp` aninhado; `reports/{kind}`) | 0 |
| Imports relativos do frontend | `python3 scripts/verificacao-estatica/imports-frontend.py` | 0 quebrados | 0 |
| Migrations em **SIMULADOR** de Schema (não é o Laravel; só pega erros grosseiros) | `php scripts/verificacao-estatica/migrations-simulador.php` | 9 `up` e 9 `down` ok, FKs ok, colunas esperadas presentes | 0 |

## B. NÃO executado (pendente) — critérios de aceite do relatório
Nenhuma caixa abaixo está marcada: falta evidência real. `./integrar.sh` produz `EVIDENCIAS-EXECUCAO.md` para as linhas 1–8 e 11.

| # | Critério | Estado | O que falta |
|---|---|---|---|
| 1 | Laravel 13.x executa na raiz | NÃO EXECUTADO | `php artisan --version` na máquina do usuário |
| 2 | `route:list --path=api` | NÃO EXECUTADO | idem |
| 3 | Sanctum instalado + autenticação | NÃO EXECUTADO | `composer require`; testes `AuthTest`/`TokenAuthTest` escritos, nunca rodados |
| 4 | Migrations Laravel reais em banco descartável | NÃO EXECUTADO | `migrate` (SQLite memória) pelo `integrar.sh`; MySQL/MariaDB não testado |
| 5 | `php artisan test` | NÃO EXECUTADO | Pest instalado só pelo `integrar.sh` |
| 6 | `lnr:doctor` / `--fix` | NÃO EXECUTADO | rodar no projeto real; o `--fix` altera só `bootstrap/app.php` (cria `.bak`) |
| 7 | `npm install` + `npm run build` | NÃO EXECUTADO | sem npm registry aqui; sem `package-lock.json` |
| 8 | Frontend ↔ API sem CORS/404/419 | NÃO EXECUTADO | teste manual com os dois servidores (Bearer + proxy Vite → 127.0.0.1:8000) |
| 9 | Cadastro/login/logout | NÃO EXECUTADO (testes escritos) | |
| 10 | Isolamento comprador/vendedor/loja/master | NÃO EXECUTADO (testes escritos: SellerAuthorization, ShippingLabel, TokenAuth) | falta teste de pedido/cupom/pergunta entre lojas |
| 11 | Produto/carrinho/pedido/estoque/cancelamento | NÃO EXECUTADO (testes OrderFlow escritos) | |
| 12 | Pagamento e webhook com idempotência | NÃO EXECUTADO | sem teste automatizado de webhook repetido/inválido; falta mock do gateway |
| 13 | Filas e agendador | NÃO EXECUTADO | `queue:work`, `schedule:work` |
| 14 | Docker e scripts | NÃO TESTADO | `docker compose up --build`; `iniciar.sh`/`iniciar.bat` só passaram em `bash -n`/leitura |
| 15 | Integrações externas | PENDENTE DE HOMOLOGAÇÃO | ver C |
| 16 | Backup/atualização preservam `.env` e banco | PARCIAL | lógica exercitada em cópia descartável (seção A); não rodada no seu projeto |

## C. Pendente de homologação externa
- **Mercado Pago:** token de teste por loja + URL pública para webhook; validação da assinatura do webhook conforme a documentação vigente não foi feita (hoje o webhook consulta o provedor, não confia no corpo).
- **Bling/Tiny:** credenciais e conta de homologação; OAuth/refresh/rate limit não testados.
- **Geocodificação:** rede (Nominatim) ou chave Google.
- **Etiqueta 10x15:** impressão térmica e leitura por scanner.
