# Auditoria técnica do Lojas da Quebrada

**Base auditada:** commit `b906954` da branch `main`. **Data:** 28 de novembro de 2026.

O Lojas da Quebrada é um marketplace local com catálogo geolocalizado, painel de lojista, compras por loja e integrações de pagamento e ERP. A cópia auditada é um pacote de integração que depende do esqueleto Laravel. Os pontos de maior impacto estão na integridade do estoque durante cancelamentos concorrentes, na conciliação de pagamentos e na preparação do ambiente Docker.

## Arquitetura

```mermaid
flowchart LR
    U["Comprador · Lojista · Master"] --> SPA["React 18 · TypeScript"]
    SPA -->|"JSON /api · Bearer quando exigido"| API["Laravel 13 · Sanctum"]
    API --> ACL["Middleware · Policies · Escopo por loja"]
    ACL --> MOD["Catálogo · Pedidos · Painéis"]
    MOD --> DB[("SQLite local · MySQL no Compose")]
    MOD --> VOL[("Imagens públicas · Notas privadas")]
    MOD --> PAY["Mercado Pago"]
    PAY -->|"Webhook"| API
    MOD -->|"Jobs"| Q["Fila Laravel"]
    Q --> ERP["Bling · Tiny"]
    Q --> PAY
    ERP -->|"OAuth Bling e webhooks"| API
    MOD --> GEO["Serviço de geocodificação"]
    S["Agendador Laravel"] -->|"Expiração a cada 5 minutos"| MOD
```

Em desenvolvimento, o Vite encaminha `/api` ao Laravel pelo proxy em [vite.config.ts](../frontend/vite.config.ts). O [bootstrap](../bootstrap/app.php) registra `/up` e faz a API responder erros em JSON. A fila processa tarefas de sincronização de catálogo, envio de pedidos ao ERP, atualização de estoque, emissão fiscal e estorno. O agendador chama `orders:expire-pending` a cada cinco minutos com proteção contra sobreposição do próprio comando. [Jobs](../app/Jobs) · [Agendamento](../routes/console.php)

### Mapa da API

| Área | Rotas representativas | Controle esperado |
| --- | --- | --- |
| Acesso e catálogo | `POST /api/register`, `POST /api/login`, `GET /api/products`, `GET /api/stores/{slug}` | Cadastro e login com limitação de requisições. Catálogo público. |
| Compra e pós-venda | `/api/orders`, `/api/orders/{order}/pay`, `/api/orders/{order}/messages`, `/api/orders/{order}/invoice` | Sanctum. Restrições de proprietário ou participante conforme a ação. |
| Lojista | `/api/seller/dashboard`, `/api/seller/products`, `/api/seller/orders`, `/api/seller/reports/*`, `/api/seller/erp/*` | Sanctum, `EnsureSeller` e controles de loja nos endpoints. |
| Master | `/api/admin/overview`, `/api/admin/users` | Sanctum e `EnsureMaster`. O cadastro público permite comprador e lojista. |
| Integrações | `/api/erp/bling/callback`, `/api/webhooks/erp/*`, `/api/webhooks/payments/*` | Entradas externas. O callback usa estado OAuth, ERP usa segredo da conexão e pagamento consulta o provedor. |

O inventário completo está em [routes/api.php](../routes/api.php). Os caminhos do navegador estão em [App.tsx](../frontend/src/App.tsx).

## Dados e fluxos

O pedido preserva o título, o preço unitário e a descrição da variação em seus itens, além de subtotal, desconto, frete, comissão e total. Isso mantém os valores históricos quando o anúncio muda. Credenciais de ERP e de pagamento são gravadas com casts criptografados. A aplicação precisa preservar a mesma `APP_KEY` ao restaurar um banco com integrações configuradas. [Criação de pedidos](../app/Http/Controllers/Api/OrderController.php) · [Modelo ERP](../app/Models/ErpConnection.php) · [Conta de pagamento](../app/Models/StorePaymentAccount.php)

```mermaid
erDiagram
    USERS ||--o{ STORES : possui
    USERS ||--o{ ORDERS : compra
    STORES ||--o{ PRODUCTS : anuncia
    STORES ||--o{ ORDERS : vende
    STORES ||--o{ COUPONS : oferece
    STORES ||--o{ ERP_CONNECTIONS : integra
    STORES ||--o{ STORE_PAYMENT_ACCOUNTS : recebe
    PRODUCTS ||--o{ PRODUCT_VARIANTS : oferece
    PRODUCTS ||--o{ ORDER_ITEMS : referencia
    COUPONS o|--o{ ORDERS : aplica
    ORDERS ||--|{ ORDER_ITEMS : contem
    ORDERS ||--o{ PAYMENTS : cobra
    ORDERS ||--o{ ORDER_MESSAGES : registra
    ORDERS ||--o| INVOICES : documenta
```

O diagrama resume as entidades centrais e segue as chaves estrangeiras do banco. A aplicação expõe uma loja por usuário via `User::store()`, mas a migration inicial não impõe unicidade em `stores.user_id`. Consulte [Banco de Dados](BANCO-DE-DADOS.md) para o inventário de tabelas e as [migrations](../database/migrations) para a definição executável.

### Compra e pagamento online

```mermaid
sequenceDiagram
    participant C as Comprador
    participant A as API Laravel
    participant D as Banco
    participant P as Mercado Pago
    participant Q as Fila
    C->>A: Criar pedido
    A->>D: Validar loja, reservar estoque e registrar pedido em transação
    A-->>C: Pedido pendente
    opt Integração ERP ativa
        A->>Q: Enfileirar envio do pedido ao ERP
    end
    C->>A: Solicitar Pix ou checkout de cartão
    A->>P: Criar cobrança quando não houver tentativa reutilizável
    A-->>C: QR Pix ou endereço do checkout
    P->>A: Notificação de pagamento
    A->>P: Consultar pagamento usando a conta da loja
    A->>D: Conferir pedido e total e registrar situação
    opt Pagamento aprovado e pedido pendente
        A->>D: Marcar pedido como pago
    end
```

A criação usa `lockForUpdate` nos produtos, variações e cupom dentro da transação. Para Pix ou cartão, o pedido recebe prazo de pagamento. O pagamento na retirada fica sem prazo automático e o lojista pode confirmar o recebimento. As transições autorizadas são definidas pelo [enum OrderStatus](../app/Enums/OrderStatus.php).

```mermaid
stateDiagram-v2
    [*] --> Pendente
    Pendente --> Pago
    Pago --> EmPreparacao
    EmPreparacao --> Retirada
    EmPreparacao --> EmEntrega
    Retirada --> Concluido
    EmEntrega --> Concluido
    Pendente --> Cancelado
    Pago --> Cancelado
    EmPreparacao --> Cancelado
    Retirada --> Cancelado
    EmEntrega --> Cancelado
    Concluido --> [*]
    Cancelado --> [*]
```

O diagrama mostra as transições disponíveis ao lojista. O comprador tem regras próprias para cancelamento. O serviço de cancelamento devolve estoque, libera um uso de cupom, atualiza cobranças pendentes e enfileira estorno quando encontra pagamento aprovado. [OrderController](../app/Http/Controllers/Api/OrderController.php) · [OrderService](../app/Services/OrderService.php)

## Achados priorizados

**Alta** indica risco para saldo financeiro, estoque ou preparação de uma instalação. **Média** indica lacuna de confiabilidade, segurança defensiva ou cobertura de testes. Os riscos de concorrência abaixo vêm da leitura do código. A validação dinâmica usou SQLite e não mediu concorrência em MySQL.

| ID | Prioridade | Evidência e impacto | Critério de aceite |
| --- | --- | --- | --- |
| A01 | Alta | `OrderService::cancel` devolve estoque e libera cupom sem reler ou bloquear o pedido na transação. `markPaid` decide com o objeto já carregado. Cancelamento, expiração e confirmação concorrentes podem aplicar efeitos mais de uma vez ou divergir sobre o estado final. [OrderService](../app/Services/OrderService.php) · [ExpirePendingOrders](../app/Console/Commands/ExpirePendingOrders.php) | Revalidar o estado dentro da transação e garantir efeitos únicos. Cobrir corridas entre expiração, cancelamento e confirmação no banco de produção. |
| A02 | Alta | `PaymentService::syncFromProvider` valida loja e total e atualiza o pagamento antes de confirmar o pedido. Se a aprovação chegar após o cancelamento, `markPaid` deixa o pedido cancelado e o fluxo não agenda estorno para essa aprovação tardia. O identificador externo de pagamento possui índice comum. [PaymentService](../app/Services/Payments/PaymentService.php) · [Migration de pagamentos](../database/migrations/2026_11_03_000003_create_payments.php) | Definir tratamento de aprovações tardias, garantir unicidade no escopo da conta do provedor e testar redelivery concorrente. O estado final precisa ser conciliável no provedor e no pedido. |
| A03 | Alta | `make setup` chama `/var/www/src/docker/bootstrap.sh`, enquanto o Compose monta o repositório em `/var/www/app`. O bootstrap também depende de `artisan`, entregue pelo esqueleto Laravel. A divergência impede a preparação pelo caminho documentado. [Makefile](../Makefile) · [Compose](../docker-compose.yml) · [Bootstrap](../docker/bootstrap.sh) | Alinhar o caminho e validá-lo com uma instalação descartável, desde os pré-requisitos até o health check, migrations e fila. |
| A04 | Média | O webhook de pagamento consulta o provedor antes de retornar. `PaymentService` converte `PaymentException` em ausência de resultado e o controller confirma com HTTP 200 nesse caso. O handler não valida assinatura. Isso limita a visibilidade e a recuperação de falhas transitórias. [PaymentWebhookController](../app/Http/Controllers/Api/PaymentWebhookController.php) · [PaymentService](../app/Services/Payments/PaymentService.php) | Validar a autenticidade pelas regras do provedor, persistir eventos aceitos e processá-los com retentativa e registro de falhas. Cobrir falha temporária e reenvio. |
| A05 | Média | Emissão fiscal chama o ERP antes de persistir o resultado local, e o job tem duas tentativas. Uma interrupção após a confirmação no ERP pode levar a nova solicitação. O impacto depende da idempotência do ERP. [IssueInvoiceViaErp](../app/Jobs/IssueInvoiceViaErp.php) | Reconciliar a emissão por referência estável antes de repetir e preservar registros de nota emitida em caso de falha posterior. |
| A06 | Média | A branch não inclui arquivos de entrada do Laravel, lockfiles ou workflow de CI. Os testes exigem elementos do esqueleto, como `Tests\TestCase` e `UserFactory`. O `npm install` sem lockfile permite resolver versões diferentes a cada instalação. [README](../README.md) · [Pest](../tests/Pest.php) · [Pacote frontend](../frontend/package.json) | Fixar a versão do esqueleto e das dependências em um processo reproduzível. Rodar instalação, migrations, testes e build em CI a partir de um clone limpo. |
| A07 | Média | O exemplo habilita debug e a SPA armazena tokens Bearer em `localStorage`. Uma configuração pública que herde debug amplia a exposição de detalhes em erros. O armazenamento do token depende da proteção da origem contra execução de scripts indevidos. [.env.example](../.env.example) · [Cliente HTTP](../frontend/src/lib/api.ts) | Validar a configuração efetiva em produção, aplicar política de segurança de conteúdo compatível com o checkout e revisar validade e revogação dos tokens. |
| A08 | Alta | `NearbySearchTest` incluiu uma loja fora de 50 km em SQLite. O escopo vincula o raio como float no SQL bruto. A comparação isolada via PDO SQLite confirmou que um parâmetro recebido como texto pode deixar passar uma distância maior. [Product::scopeNearby](../app/Models/Product.php) · [Teste de proximidade](../tests/Feature/NearbySearchTest.php) | Forçar comparação numérica do raio e verificar inclusão, exclusão e ordenação com pontos distintos no SQLite e no MySQL. |
| A09 | Média | Oito testes abortaram durante a autenticação de fixtures porque acessam `$store->user`, enquanto o modelo define o relacionamento `owner()`. As respectivas verificações de autorização e etiquetas ficam sem cobertura nessa execução. [Store](../app/Models/Store.php) · [Exemplo de teste](../tests/Feature/SellerAuthorizationTest.php) | Ajustar as fixtures ao relacionamento do modelo e executar integralmente a suíte Feature. |

## Operação e validação

| Etapa | Como verificar |
| --- | --- |
| Preparar o Laravel | Aplicar o pacote sobre um esqueleto Laravel 13, seguindo [Como Rodar](../COMO-RODAR.md). Preservar `.env`, banco e arquivos de storage da instalação que já estiver em uso. |
| Inicializar o ambiente local | Definir `APP_KEY`, executar `php artisan migrate`, semear categorias e criar o link de storage conforme o guia. |
| Subir a aplicação | Executar `bash iniciar.sh` no Laravel integrado. Vite usa `localhost:5173` e Laravel usa `127.0.0.1:8000` por padrão. |
| Verificar tráfego | Consultar `GET /up` na API e `GET /api/categories` pelo Vite. Conferir `php artisan lnr:doctor` e `php artisan route:list --path=api`. |
| Processar tarefas | Executar um worker para a fila e rodar o agendador. Monitorar jobs com falha, atraso de processamento, expirações e estornos pendentes. |
| Preparar a publicação | Compilar a SPA, configurar HTTPS e encaminhar `/api` ao Laravel. Verificar URL pública do webhook e retorno do OAuth. Fazer backup do banco e storage e preservar a chave da aplicação em armazenamento seguro. |

### Evidências desta auditoria

A execução do backend usou Laravel 13.40.0 e PHP 8.4.28 em cópia separada. O ambiente recebeu os arquivos-base do Laravel e as dependências disponíveis localmente. A execução do frontend usou Node 20.19.2 e dependências locais.

| Verificação | Resultado |
| --- | --- |
| Sintaxe | 108 arquivos PHP e quatro scripts Bash verificados. |
| API Laravel | 79 rotas API registradas. `lnr:doctor` aprovou SQLite, tabelas requeridas, Sanctum e registro de rotas. |
| Smoke test local | Site Vite, `GET /up` e `GET /api/categories` via proxy responderam HTTP 200 na execução anterior com o mesmo pacote. |
| Análise estática do frontend | 59 chamadas conferidas e zero imports relativos quebrados. Os sete alertas correspondem aos grupos ERP e aos relatórios por tipo, resolvidos no inventário Laravel. |
| Migrations | Aplicadas em SQLite no ambiente integrado. O simulador executou nove ciclos de subida e descida e verificou integridade referencial. |
| Docker | A configuração Compose passou na validação sintática. |
| Suíte Pest Feature | 28 testes executados em SQLite em memória. 19 passaram, um falhou (filtro por distância) e oito abortaram na preparação de fixtures. O esqueleto de teste temporário forneceu `TestCase`, `UserFactory` e configuração PHPUnit. |
| Build frontend | `npm run build` passou com TypeScript e Vite 5.4.21. O bundle JavaScript produzido tem 353,23 kB e 111,87 kB com gzip. |

A ordem de correção sugerida é tratar conjuntamente as transições de pedido e a conciliação (A01 e A02), corrigir o filtro de proximidade e restaurar a suíte como controle de regressão (A08 e A09), e consolidar o caminho de instalação e CI (A03 e A06). A integração externa deve ser homologada com contas de teste após a correção do recebimento de eventos e da recuperação de emissão fiscal.

Ficam pendentes a execução do Docker de ponta a ponta, as migrations e os testes concorrentes no MySQL, a homologação do Mercado Pago, do Bling e do Tiny, e a validação física de etiquetas. A auditoria cobre o código e a execução local do commit indicado.
