# Relatório de correções do Lojas da Quebrada

**Data:** 29 de novembro de 2026. **Referência:** [Auditoria técnica](AUDITORIA-TECNICA.md), sobre o commit `b906954`.

## Correções entregues

| Achado | Alteração | Resultado verificado |
| --- | --- | --- |
| A01 · Estoque e concorrência | Transições do lojista, cancelamento e expiração recarregam o pedido com bloqueio dentro da transação. A confirmação de pagamento só altera uma linha ainda pendente. A expiração percorre pedidos por ID para continuar cobrindo todo o lote mesmo quando muda o estado dos registros. | Testes confirmaram que uma segunda tentativa, com uma instância desatualizada do pedido, preserva o estoque já devolvido. [Serviço de pedidos](../app/Services/OrderService.php) · [Comando de expiração](../app/Console/Commands/ExpirePendingOrders.php) |
| A02 · Aprovação após cancelamento | A conciliação serializa as alterações do pagamento por pedido. Uma aprovação registrada pela primeira vez em pedido cancelado agenda o estorno após o commit. Eventos pendentes atrasados preservam aprovações já registradas e eventos posteriores preservam estornos concluídos. | Duas entregas do mesmo evento simulado produziram um pagamento aprovado, um job de estorno e nenhuma mudança adicional no estoque. [Serviço de pagamentos](../app/Services/Payments/PaymentService.php) · [Teste de fluxo](../tests/Feature/OrderFlowTest.php) |
| A03 · Docker | `make setup` usa o caminho do script dentro do volume montado pelo Compose. | `make -n setup` gerou o comando para `/var/www/app/docker/bootstrap.sh`. A configuração passou em `docker compose config --quiet`. [Makefile](../Makefile) · [Compose](../docker-compose.yml) |
| A08 · Busca por proximidade | O filtro de distância converte explicitamente o raio em valor numérico no SQL. | O teste de busca excluiu a loja fora do raio no SQLite. [Modelo Product](../app/Models/Product.php) · [Teste de proximidade](../tests/Feature/NearbySearchTest.php) |
| A09 · Fixtures de autorização | Os testes usam o relacionamento `Store::owner()` ao autenticar o lojista. | Os oito testes antes interrompidos chegaram às suas verificações e passaram. [Modelo Store](../app/Models/Store.php) · [Testes de autorização](../tests/Feature/SellerAuthorizationTest.php) |

## Aprovação tardia

```mermaid
sequenceDiagram
    participant MP as Mercado Pago
    participant API as Aplicação Laravel
    participant DB as Banco
    participant Q as Fila de estorno
    MP->>API: Notificação de pagamento
    API->>MP: Consultar pagamento na conta da loja
    API->>DB: Bloquear pedido e registrar situação
    alt Primeira aprovação para pedido cancelado
        DB-->>API: Transação confirmada
        API->>Q: Agendar estorno
    else Aprovação repetida para pedido cancelado
        DB-->>API: Aprovação já registrada
    else Pedido pendente com pagamento aprovado
        API->>DB: Confirmar pedido como pago
    end
```

## Validação

A suíte foi executada com Laravel 13.40.0 e SQLite em memória em uma cópia isolada, com `artisan`, dependências, `Tests\TestCase` e `UserFactory` fornecidos pelo esqueleto Laravel.

| Verificação | Resultado |
| --- | --- |
| `php artisan test --testsuite=Feature` | 30 de 30 testes passaram, com 82 asserções. |
| Sintaxe PHP | 108 arquivos verificados. |
| `make -n setup` e `docker compose config --quiet` | Caminho e configuração conferidos. |

## Pendências

- **A01 e A02:** validar operações simultâneas em MySQL. A serialização implementada usa o bloqueio do pedido. Uma restrição de unicidade por conta e identificador de pagamento, a recuperação de falhas no enfileiramento e a conciliação de estorno no provedor ainda precisam de tratamento.
- **A03:** executar o setup e os serviços Docker de ponta a ponta com Laravel integrado e banco descartável.
- **A04 e A05:** homologar a assinatura e a recuperação de eventos dos webhooks, além de reconciliar a emissão fiscal após uma interrupção.
- **A06:** definir o fluxo de instalação reproduzível, fixar dependências e configurar CI.
- **A07:** validar a configuração de produção e revisar armazenamento, expiração e revogação dos tokens.
