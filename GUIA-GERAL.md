# Lojas da Quebrada

O Lojas da Quebrada é um marketplace de comércio local. Compradores descobrem produtos perto de um endereço ou da localização atual, fazem pedidos por loja e acompanham a entrega ou a retirada. Lojistas administram catálogo, estoque e vendas e podem conectar pagamentos online e ERP. O perfil Master administra contas e acompanha indicadores gerais.

**Referência da implementação:** branch `main`, commit `9868ca5`. **Atualização:** 29 de novembro de 2026.

## Índice

- [Perfis e jornadas](#perfis-e-jornadas)
- [Arquitetura e organização do código](#arquitetura-e-organização-do-código)
- [Catálogo, estoque e pedidos](#catálogo-estoque-e-pedidos)
- [Pagamentos, ERP e documentos](#pagamentos-erp-e-documentos)
- [Mapa da API](#mapa-da-api)
- [Instalação e execução](#instalação-e-execução)
- [Configuração e publicação](#configuração-e-publicação)
- [Operação e diagnóstico](#operação-e-diagnóstico)
- [Validação e pendências](#validação-e-pendências)

## Perfis e jornadas

| Perfil | Caminhos no site | Atividades |
| --- | --- | --- |
| Visitante | `/`, `/produto/:slug`, `/login`, `/cadastro` | Buscar produtos por localização, categoria, preço ou texto. Consultar detalhes, perguntas e avaliações. |
| Comprador | `/carrinho`, `/compras` | Escolher itens e variações, aplicar cupom, finalizar por loja, pagar, acompanhar pedidos, trocar mensagens e acessar notas disponíveis. Pode avaliar após a conclusão do pedido. |
| Lojista | `/vendedor`, `/vendedor/loja` | Criar a loja, configurar endereço, retirada, entrega local e modo férias. Com a loja cadastrada, acessa indicadores, catálogo e vendas. |
| Master | `/admin` | Consultar o painel geral e administrar usuários. A criação inicial usa `php artisan master:create`. O cadastro público admite os perfis `buyer` e `seller`. |

### Painel do lojista

| Área | Caminho | Uso |
| --- | --- | --- |
| Resumo e reputação | `/vendedor`, `/vendedor/reputacao` | Acompanhar vendas, pendências, estoque baixo e avaliação da operação. |
| Anúncios | `/vendedor/anuncios` | Cadastrar e editar produtos, preços, fotos e variações. Alterar status em lote, duplicar anúncios e trocar imagem de capa. |
| Vendas e etiquetas | `/vendedor/vendas`, `/vendedor/etiquetas` | Atualizar pedidos, registrar despacho ou retirada, tratar mensagens e notas, imprimir etiquetas elegíveis. |
| Perguntas e cupons | `/vendedor/perguntas`, `/vendedor/cupons` | Responder ao público e gerenciar descontos da loja. |
| Relatórios | `/vendedor/relatorios` | Exportar vendas, produtos e financeiro em CSV. |
| Pagamentos e integrações | `/vendedor/pagamentos`, `/vendedor/integracoes` | Configurar a conta de recebimento e as conexões Bling e Tiny. |

O React Router resolve as telas do site. O Laravel aplica os controles de acesso da API por token, perfil e vínculo com a loja ou o pedido. [Rotas do frontend](frontend/src/App.tsx) · [Rotas da API](routes/api.php) · [Policies](app/Policies)

## Arquitetura e organização do código

```mermaid
flowchart LR
    U["Visitante, comprador, lojista e Master"] --> FE["React · TypeScript · Vite"]
    FE -->|"JSON /api · Bearer nas áreas restritas"| API["Laravel · Sanctum"]
    API --> DB[("SQLite ou MySQL")]
    API --> ST[("Storage de imagens e notas")]
    API --> MP["Mercado Pago"]
    MP -->|"Notificação"| API
    API --> GEO["Nominatim ou Google"]
    API --> Q["Jobs Laravel"]
    Q --> ERP["Bling e Tiny"]
    ERP -->|"OAuth Bling e webhooks"| API
    Q --> MP
    CRON["Agendador Laravel"] -->|"Expirar pedidos pendentes"| API
```

| Caminho | Responsabilidade |
| --- | --- |
| `frontend/src/pages`, `components`, `hooks`, `lib` | Telas React, componentes de interface, autenticação e carrinho, cliente da API e utilitários. |
| `routes`, `bootstrap` | Registro da API, rota de saúde `/up`, comandos agendados e respostas JSON de erro. |
| `app/Http/Controllers/Api`, `app/Policies` | Validação de requisições, autorização e endpoints públicos, do comprador, do lojista e do Master. |
| `app/Services`, `app/Jobs` | Regras de pedido, pagamentos, ERP, variações, reputação e notificações. Jobs executam operações externas e estornos. |
| `app/Models`, `database` | Relacionamentos Eloquent, migrations, factories e seeders. |
| `app/Console/Commands`, `tests/Feature` | Diagnóstico, catálogo demonstrativo, gestão inicial do Master, expiração de pedidos e testes de funcionalidade. |
| `docker`, `scripts` | Ambiente Docker e verificações estáticas de apoio. |

O pacote fica na raiz do Laravel após integração. O Vite usa o proxy para encaminhar `/api` ao backend durante o desenvolvimento. A publicação precisa configurar esse encaminhamento no servidor web e servir o build da SPA. [Configuração Vite](frontend/vite.config.ts) · [Bootstrap Laravel](bootstrap/app.php)

## Catálogo, estoque e pedidos

Produtos pertencem a uma loja e podem ter categoria, fotos, variações e promoções. A busca aplica ordenação por distância quando recebe latitude e longitude. O limite padrão de imagem, o aviso de estoque baixo, o prazo de pagamento online e as taxas de comissão são definidos em configuração. Os valores atuais são oito imagens por produto, aviso quando o estoque cruza o limite de três unidades, 60 minutos para pagamento online e taxas de 11% para anúncios clássicos e 16% para premium. [Catálogo](app/Http/Controllers/Api/ProductController.php) · [Configuração do marketplace](config/marketplace.php)

### Formação de um pedido

1. O comprador escolhe produtos de uma loja e informa retirada ou entrega local conforme a disponibilidade. Cada pedido pertence a uma única loja.
2. O Laravel verifica disponibilidade, modo férias, preço, estoque, variações, modalidade de envio e forma de pagamento. O total é calculado no servidor.
3. A transação reserva estoque e registra itens, cupom, desconto, frete, comissão e total. Cada item guarda seus dados comerciais para preservar o histórico do pedido.
4. O comprador acompanha o pedido em `/compras`. O lojista segue o fluxo em `/vendedor/vendas`. Mensagens e notas dependem da participação no pedido.
5. O sistema registra notificações de eventos como novo pedido, pagamento, mudança de status e mensagem. Alguns eventos também podem gerar e-mail conforme a preferência do usuário e o transporte configurado.

```mermaid
stateDiagram-v2
    [*] --> Pendente
    Pendente --> Pago
    Pago --> Preparando
    Preparando --> ProntoParaRetirada
    Preparando --> SaiuParaEntrega
    ProntoParaRetirada --> Concluido
    SaiuParaEntrega --> Concluido
    Pendente --> Cancelado
    Pago --> Cancelado
    Preparando --> Cancelado
    ProntoParaRetirada --> Cancelado
    SaiuParaEntrega --> Cancelado
    Concluido --> [*]
    Cancelado --> [*]
```

O diagrama mostra as transições autorizadas ao lojista. O comprador pode cancelar enquanto o status for `pending` ou `paid`. O cancelamento devolve estoque, libera a utilização do cupom e pode agendar estorno. O agendador verifica pedidos pendentes com prazo vencido a cada cinco minutos. Pedidos com pagamento na retirada ou na entrega, representados por `on_pickup`, ficam sem prazo automático de pagamento. [Criação e cancelamento](app/Http/Controllers/Api/OrderController.php) · [Estados do pedido](app/Enums/OrderStatus.php) · [Serviço de pedidos](app/Services/OrderService.php)

### Modelo de dados

| Domínio | Tabelas principais | Relações |
| --- | --- | --- |
| Acesso e lojas | `users`, `stores`, `personal_access_tokens` | A loja identifica seu proprietário. Tokens Sanctum vinculam chamadas a uma conta. |
| Catálogo | `categories`, `products`, `product_variants`, `product_images` | Produtos identificam sua loja. Variações e imagens pertencem ao anúncio. |
| Compra e pagamento | `orders`, `order_items`, `coupons`, `payments`, `store_payment_accounts` | O pedido reúne comprador, loja, itens, descontos e tentativas de pagamento. A conta do provedor pertence à loja. |
| Pós-venda e ERP | `order_messages`, `invoices`, `reviews`, `notifications`, `erp_connections`, `erp_sync_logs` | Registro de atendimento, documentos fiscais, avaliações, avisos e integrações. |

Consulte a descrição das colunas e o diagrama de entidades nos documentos de [banco de dados](docs/BANCO-DE-DADOS.md) e de [auditoria técnica](docs/AUDITORIA-TECNICA.md).

## Pagamentos, ERP e documentos

### Mercado Pago

O lojista configura uma conta de recebimento no painel. Para Pix, o comprador recebe QR e código copia e cola. Para cartão, o frontend abre o checkout do provedor. O backend consulta o pagamento na conta da loja, vincula a resposta ao pedido e confere o valor antes de confirmar o pagamento. A aprovação tardia de pedido cancelado agenda estorno. Um worker precisa consumir a fila para enviar o estorno ao provedor.

```mermaid
sequenceDiagram
    participant U as Comprador
    participant A as API do marketplace
    participant M as Mercado Pago
    participant D as Banco
    participant Q as Fila
    U->>A: Iniciar pagamento do pedido
    A->>M: Criar Pix ou preferência de checkout
    A-->>U: Dados para pagar
    M->>A: Notificação de pagamento
    A->>M: Consultar o pagamento
    A->>D: Validar e registrar a situação
    alt Pedido pendente com aprovação
        A->>D: Confirmar o pedido como pago
    else Nova aprovação para pedido cancelado
        A->>Q: Enfileirar estorno após o commit
        Q->>M: Solicitar estorno
    end
```

Os tokens por loja ficam criptografados no banco. O recebimento de eventos, a recuperação de falhas e a conciliação financeira estão detalhados no [relatório de correções](docs/RELATORIO-CORRECOES.md). [Serviço de pagamentos](app/Services/Payments/PaymentService.php) · [Gateway Mercado Pago](app/Services/Payments/MercadoPagoGateway.php)

### ERP e operações assíncronas

| Operação | Caminho |
| --- | --- |
| Autorizar Bling | No painel de integrações, iniciar o OAuth. O Laravel recebe o retorno em `/api/erp/bling/callback` e redireciona para `/vendedor/integracoes`. |
| Conectar Tiny | Configurar a credencial da loja no painel de integrações. |
| Sincronizar catálogo | O lojista dispara a sincronização pelo painel. Eventos de estoque reconhecidos pelo webhook também podem disparar o job. |
| Enviar pedidos e estoque | Jobs encaminham pedidos às conexões ativas e publicam atualizações de estoque nas operações que disparam essa sincronização. |
| Emitir nota fiscal | O lojista solicita a emissão via ERP quando existe uma conexão compatível e o pedido foi vinculado no provedor. Também há upload manual de PDF e XML. |
| Imprimir etiqueta | O painel verifica a elegibilidade do pedido e fornece dados de impressão em 10 × 15 cm no navegador. A operação registra a impressão no pedido. A compra de frete fica fora desse fluxo. |

As fotos do catálogo são servidas pelo disco público. PDFs e XMLs fiscais são armazenados no disco local privado e baixados pela API com autorização. [Controller de notas](app/Http/Controllers/Api/InvoiceController.php) · [Controller de etiquetas](app/Http/Controllers/Api/Seller/LabelController.php) · [Jobs](app/Jobs)

## Mapa da API

A API usa prefixo `/api`, JSON e autenticação `Authorization: Bearer <token>` nas rotas restritas. Uploads de imagem e documentos podem exigir `multipart/form-data`. Respostas comuns incluem 401 para autenticação exigida, 403 para acesso negado, 404 para recurso ausente, 422 para validação ou regra de negócio e 429 para limite de requisições.

| Área | Endpoints representativos | Acesso |
| --- | --- | --- |
| Saúde e catálogo | `GET /up`, `GET /api/categories`, `GET /api/products`, `GET /api/products/{slug}`, `GET /api/stores/{slug}`, `GET /api/geocode` | Público. A rota de saúde fica fora do prefixo `/api`. |
| Sessão | `POST /api/register`, `POST /api/login`, `GET /api/me`, `POST /api/logout` | Cadastro e login públicos. Perfil e logout exigem token. |
| Pedidos | `GET /api/orders`, `POST /api/orders`, `POST /api/orders/{order}/cancel`, `POST /api/orders/{order}/pay` | Usuário autenticado. Operações sobre pedido existente verificam o vínculo aplicável. |
| Pós-venda | `/api/orders/{order}/messages`, `/api/orders/{order}/invoice`, `/api/orders/{order}/reviews`, `/api/notifications` | Usuário autenticado com autorização para a operação. |
| Lojista | `/api/seller/dashboard`, `/api/seller/products`, `/api/seller/orders`, `/api/seller/coupons`, `/api/seller/reports/*`, `/api/seller/erp/*` | Token e perfil de lojista com loja cadastrada. |
| Master | `GET /api/admin/overview`, `GET /api/admin/users`, `PATCH /api/admin/users/{user}` | Token e perfil Master. |
| Webhooks | `POST /api/webhooks/payments/{provider}/{store}`, `POST /api/webhooks/erp/{provider}/{connection}` | Integração externa. O ERP verifica segredo por conexão. O pagamento é conferido por consulta ao provedor. |

Use `php artisan route:list --path=api` no Laravel integrado para obter o inventário completo com verbos e middleware. [Definição das rotas](routes/api.php)

## Instalação e execução

### Pré-requisitos

- PHP compatível com Laravel 13 e Composer. O ambiente validado usou PHP 8.4.28 e Laravel 13.40.0. Habilite o driver PDO do banco escolhido e as extensões do Laravel.
- Node.js e npm. O build foi validado com Node 20.19.2. O Compose do projeto usa Node 22.
- SQLite para uma instalação local simples ou MySQL para o ambiente Docker.
- Git e acesso aos registros de dependências para instalar a partir de um clone limpo.

### Integrar o pacote ao Laravel

O repositório fornece a aplicação de domínio, frontend e scripts como uma sobreposição. O esqueleto Laravel fornece `artisan`, `composer.json`, `public/index.php`, a estrutura de storage e os arquivos-base usados pelos testes.

- **Instalação existente:** faça backup da aplicação, do `.env`, do banco e do storage. Compare os arquivos que serão sobrepostos antes de integrar. O [guia de instalação](COMO-RODAR.md) identifica os caminhos afetados.
- **Ambiente novo:** crie um Laravel 13 separado, aplique o pacote e confira `.env.example` para configurar o ambiente. O projeto fornece `bash montar-pasta-autonoma.sh <destino-novo>` para preparar a cópia.
- **Dependências:** instale Laravel Sanctum no backend e use `npm install` dentro de `frontend/`. Os testes usam Pest e seu plugin Laravel. O script `integrar.sh` reúne a preparação e os diagnósticos. Rode-o primeiro com `--dry-run` para ver as ações previstas.

Na raiz integrada, confira `APP_KEY` e a conexão ao banco. Em um ambiente novo, `php artisan key:generate` preenche uma chave vazia. Para SQLite, crie o arquivo configurado antes das migrations. No caminho padrão, use `touch database/database.sqlite`. Em seguida, execute os comandos abaixo.

```bash
php artisan migrate
php artisan db:seed --class=CategorySeeder
php artisan storage:link
php artisan lnr:doctor
bash iniciar.sh
```

O site abre em `http://localhost:5173` e a API fica em `http://127.0.0.1:8000`. O script aceita `API_PORT`, `VITE_PORT`, `START_QUEUE=1` e `NO_BROWSER=1`. Para criar o administrador, rode `php artisan master:create`. Use `php artisan demo:catalog` em um ambiente de demonstração para preencher a vitrine com dados fictícios.

### Docker

Execute na raiz Laravel integrada. O Compose usa MySQL 8.4, PHP, Vite, worker e agendador. O serviço PHP monta a aplicação em `/var/www/app`.

```bash
docker compose config --quiet
make setup
make up
```

O script de setup ajusta parâmetros de banco no `.env` para o Compose e executa migrations. Use um ambiente próprio para essa configuração. O caminho de setup e a configuração do Compose foram verificados. A execução completa permanece pendente. [Makefile](Makefile) · [Bootstrap Docker](docker/bootstrap.sh) · [Compose](docker-compose.yml)

## Configuração e publicação

| Variáveis | Finalidade |
| --- | --- |
| `APP_ENV`, `APP_DEBUG`, `APP_KEY`, `APP_URL` | Ambiente, exposição de erros, chave de criptografia e URLs geradas pelo Laravel. Use `APP_DEBUG=false` na publicação. Preserve a chave da aplicação ao restaurar dados criptografados. |
| `DB_CONNECTION`, `DB_DATABASE`, `DB_HOST`, `DB_PORT`, `DB_USERNAME`, `DB_PASSWORD` | Banco, arquivo SQLite ou conexão MySQL. |
| `FRONTEND_URL`, `VITE_API_PROXY` | URL pública da SPA para retornos e links. O proxy Vite define o destino da API no desenvolvimento. |
| `SANCTUM_EXPIRATION` | Validade do token em minutos quando configurada. |
| `QUEUE_CONNECTION`, `CACHE_STORE`, `SESSION_DRIVER` | Persistência de tarefas, cache e sessões. A configuração local de exemplo usa banco. |
| `PAYMENT_WEBHOOK_BASE_URL`, `MERCADOPAGO_BASE_URL` | Base pública das notificações e endpoint do gateway. As credenciais de pagamento são configuradas por loja. |
| `BLING_CLIENT_ID`, `BLING_CLIENT_SECRET`, `BLING_OAUTH_URL`, `BLING_BASE_URL`, `TINY_BASE_URL` | Configuração dos ERPs. Tokens de conexão são armazenados por loja. |
| `GEOCODING_PROVIDER`, `GEOCODING_USER_AGENT`, `GOOGLE_MAPS_API_KEY` | Provedor de geocodificação, identificação da aplicação e chave quando aplicável. |
| `MAIL_MAILER`, `MAIL_FROM_ADDRESS`, `MAIL_FROM_NAME` | Transporte e remetente. O transporte local `log` registra mensagens nos logs. |

Os valores de referência estão em [.env.example](.env.example). Segredos da instalação pertencem ao ambiente e às conexões privadas.

Para publicar o frontend, rode `npm run build` em `frontend/` e sirva `frontend/dist`. Configure fallback para `index.html` nas rotas da SPA e encaminhe `/api` ao Laravel. Exponha somente a raiz `public/` do Laravel no servidor web. Configure HTTPS, caminhos de mídia, webhook público e retorno OAuth conforme o ambiente. Mantenha worker e agendador sob supervisão e prepare backups de banco, storage e chave da aplicação.

## Operação e diagnóstico

| Tarefa | Comando ou verificação |
| --- | --- |
| Saúde do Laravel | `GET /up` deve responder com sucesso. |
| Teste de ponta a ponta do proxy | `GET /api/categories` pelo endereço do Vite deve retornar JSON. |
| Diagnosticar integração | `php artisan lnr:doctor` verifica chave, banco, tabelas, Sanctum, rotas e extensões. |
| Processar fila | `php artisan queue:work --tries=3 --sleep=2`. Consulte `php artisan queue:failed` ao investigar tarefas. |
| Rodar agendador | `php artisan schedule:work` em desenvolvimento ou `php artisan schedule:run` a cada minuto via cron em produção. |
| Conferir schema | `php artisan migrate:status` informa o estado das migrations. |
| Verificar frontend | Dentro de `frontend/`, execute `npm run build`. |
| Rodar testes | Execute `php artisan test --testsuite=Feature` com o banco de teste configurado para SQLite em memória. |

### Diagnóstico por sintoma

| Sintoma | Conferência |
| --- | --- |
| Site abre, mas o catálogo falha | Confira se o Laravel responde em `/up`, se `/api/categories` funciona diretamente e se o proxy aponta para a porta da API. |
| Painel do lojista retorna 403 | Confirme o perfil, a loja cadastrada e o vínculo com o recurso consultado. |
| Imagens não aparecem | Confira o disco público, o diretório alvo do link e a URL gerada por `APP_URL`. |
| Pedido pago permanece pendente | Confira a conta ativa da loja, a URL pública do webhook, a consulta ao provedor e a correspondência entre pedido e valor. |
| ERP, nota ou estorno ficam pendentes | Confira a fila, os jobs com falha e os logs do provedor antes de repetir operações externas. |
| Pedidos vencidos continuam pendentes | Confira a execução do agendador e o comando `orders:expire-pending`. |

### Executar a suíte em banco descartável

Na raiz integrada, com Pest e o plugin Laravel instalados, use:

```bash
DB_CONNECTION=sqlite DB_DATABASE=:memory: CACHE_STORE=array \
SESSION_DRIVER=array QUEUE_CONNECTION=sync \
php artisan test --testsuite=Feature
```

Confira se o PHPUnit e o ambiente de testes apontam para o banco em memória antes da execução. As verificações auxiliares de imports, rotas e migrations simuladas estão em [scripts/verificacao-estatica](scripts/verificacao-estatica/README.md).

## Validação e pendências

| Área | Evidência disponível |
| --- | --- |
| Funcionalidades Laravel | O último ciclo registrou **30 testes aprovados e 82 asserções** em Laravel 13.40.0 com SQLite em memória. Inclui busca por raio, autenticação, autorização, estoque e aprovação tardia simulada. |
| Frontend | O build TypeScript/Vite foi aprovado na auditoria. O smoke test anterior verificou o site, `/up` e `/api/categories` via proxy. |
| Docker | Configuração Compose e caminho de `make setup` validados. Inicialização completa e integração com MySQL aguardam execução. |
| Pagamentos e ERP | Aprovação repetida exercitada com HTTP e fila simulados. A homologação real com Mercado Pago, Bling e Tiny segue pendente. |
| Concorrência e entregas | Testes concorrentes em MySQL, recuperação de falhas de webhook, conciliação de notas e impressão física de etiquetas permanecem pendentes. |

Os resultados de execução e os pontos de manutenção estão na [auditoria técnica](docs/AUDITORIA-TECNICA.md) e no [relatório de correções](docs/RELATORIO-CORRECOES.md). O [guia de instalação](COMO-RODAR.md) detalha a integração do pacote, e a [referência de banco](docs/BANCO-DE-DADOS.md) descreve as entidades.
