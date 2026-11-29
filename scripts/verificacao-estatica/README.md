# Verificações estáticas (NÃO substituem executar o Laravel)
Rode na raiz do projeto:
```bash
python3 scripts/verificacao-estatica/endpoints.py          # rotas de routes/api.php x chamadas do frontend (7 alertas conhecidos: prefixo erp aninhado e reports/{kind})
python3 scripts/verificacao-estatica/imports-frontend.py   # imports relativos do frontend
php scripts/verificacao-estatica/migrations-simulador.php  # SIMULADOR de Schema em SQLite: só detecta erros grosseiros; migrations reais = php artisan migrate
```
Dependências: PHP 8.3 CLI com pdo_sqlite, Python 3.
