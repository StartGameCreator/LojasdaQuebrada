# Lojas da Quebrada

Marketplace local inspirado no Mercado Livre. **Laravel 13** (API, Sanctum com tokens Bearer) + **React 18/TypeScript/Vite**, com integrações ERP (Bling, Tiny), pagamentos Mercado Pago (Pix/cartão), variações, mensagens pós-venda, notas fiscais, relatórios CSV, etiquetas de envio 10x15, notificações, tema claro/escuro estilo Windows 11.

## Documentação

- [Guia geral do projeto](GUIA-GERAL.md) — perfis, arquitetura, fluxos, API, instalação e operação.
- [Como rodar](COMO-RODAR.md) — integração ao Laravel e execução local.
- [Banco de dados](docs/BANCO-DE-DADOS.md) — tabelas e campos.
- [Auditoria técnica](docs/AUDITORIA-TECNICA.md) e [relatório de correções](docs/RELATORIO-CORRECOES.md) — achados, validações e pendências.

## Estrutura (única, padrão Laravel)
```
app/ bootstrap/ config/ database/ routes/ tests/   ← backend na RAIZ (não existe mais backend/)
frontend/                                           ← React + Vite
docker/ docker-compose.yml Makefile                 ← opcional
integrar.sh  iniciar.sh  iniciar.bat                ← scripts
docs/BANCO-DE-DADOS.md  CHANGELOG-AUDITORIA.md  RELATORIO-TESTES.md  COMO-RODAR.md
```
Este pacote é uma **sobreposição** sobre o esqueleto Laravel 13 já presente em `C:\loja-na-rua` (que fornece `artisan`, `composer.json`, `public/`, etc.). Veja `COMO-RODAR.md`.

## Perfis
`buyer`, `seller`, `master` (acesso total + `/admin`). Cadastro público só cria buyer/seller.

## Comandos úteis
`php artisan lnr:doctor` (diagnóstico), `master:create`, `demo:catalog [--clear]`, `orders:expire-pending`, `php artisan test`.
