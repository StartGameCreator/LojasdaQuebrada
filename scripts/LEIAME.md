# scripts/ — verificações reproduzíveis (sem Laravel instalado)
- `python3 scripts/auditar-endpoints.py` — cruza chamadas do frontend com `routes/api.php` (análise estática; 7 falsos positivos conhecidos: prefixo `erp` aninhado e `reports/{kind}`).
- `php scripts/migracoes/run.php` — roda as migrations num **simulador mínimo** de Schema sobre SQLite (`stub.php`). **Não substitui** `php artisan migrate` no Laravel real; serve só como checagem rápida de sintaxe/ordem/FKs.
Os testes oficiais são `php artisan test` e `./integrar.sh`.
