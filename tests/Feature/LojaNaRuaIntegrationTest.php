<?php

use App\Enums\OrderStatus;
use App\Jobs\CancelOrderInErp;
use App\Jobs\SyncErpProducts;
use App\Models\ErpConnection;
use App\Models\Order;
use App\Models\Product;
use App\Models\Store;
use App\Models\User;
use App\Services\Erp\ErpManager;
use App\Services\Erp\Exceptions\ErpException;
use App\Services\Erp\ProductSyncService;
use App\Services\Erp\Providers\LojaNaRuaProvider;
use App\Services\OrderService;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;

const ERP = 'https://erp.test/api/v1';
const PROVISION_KEY = 'chave-de-provisionamento-com-mais-de-32-caracteres';

beforeEach(function () {
    config(['erp.lojanarua.base_url' => ERP, 'erp.lojanarua.provision_key' => PROVISION_KEY, 'erp.lojanarua.invoice_poll_seconds' => 0]);
});

function lnrConnection(?Store $store = null): ErpConnection
{
    return ErpConnection::create([
        'store_id' => ($store ?? Store::factory()->create())->id,
        'provider' => 'lojanarua',
        'credentials' => ['token' => '1|tokentecnico', 'tenant_id' => 'tenant-uuid'],
        'settings' => ['webhook_secret' => 'segredo-do-webhook'],
        'status' => 'active',
    ]);
}

function lnrProvider(): LojaNaRuaProvider
{
    return new LojaNaRuaProvider(['token' => '1|tokentecnico']);
}

it('ativa o LojanaRua: pede a empresa ao ERP com a chave do servidor e guarda o token', function () {
    Queue::fake();
    Http::fake([ERP.'/marketplace/provision' => Http::response(['data' => [
        'tenant_id' => 'tenant-uuid', 'branch_id' => 'branch-uuid', 'token' => '9|novotoken', 'created' => true, 'owner_invited' => true,
    ]], 201)]);
    $store = Store::factory()->create(['name' => 'Brechó da Vila']);
    Sanctum::actingAs($store->owner);

    $this->postJson('/api/seller/erp/lojanarua/connect', ['tax_id' => '529.982.247-25'])->assertCreated();

    $connection = ErpConnection::where('store_id', $store->id)->where('provider', 'lojanarua')->sole();
    expect($connection->status)->toBe('active')
        ->and($connection->credentials)->toBe(['token' => '9|novotoken', 'tenant_id' => 'tenant-uuid'])
        ->and($connection->toArray())->not->toHaveKey('credentials');

    Http::assertSent(fn (Request $r) => $r->hasHeader('X-Marketplace-Key', PROVISION_KEY)
        && $r['store_ref'] === (string) $store->id
        && $r['store_name'] === 'Brechó da Vila'
        && $r['owner_email'] === $store->owner->email
        && $r['tax_id'] === '52998224725'
        && $r['webhook_url'] === url("/api/webhooks/erp/lojanarua/{$connection->id}").'?secret='.$connection->settings['webhook_secret']);
    Queue::assertPushed(SyncErpProducts::class);
});

it('não ativa sem a chave configurada no servidor e mostra o erro do ERP', function () {
    $store = Store::factory()->create();
    Sanctum::actingAs($store->owner);

    config(['erp.lojanarua.provision_key' => '']);
    $this->postJson('/api/seller/erp/lojanarua/connect')->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'LOJANARUA_PROVISION_KEY'));

    config(['erp.lojanarua.provision_key' => PROVISION_KEY]);
    Http::fake([ERP.'/*' => Http::response(['error' => ['message' => 'Dados inválidos.', 'details' => ['tax_id' => ['Já existe uma empresa com este CPF/CNPJ.']]]], 422)]);
    $this->postJson('/api/seller/erp/lojanarua/connect')->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'Já existe uma empresa'));
    expect(ErpConnection::where('store_id', $store->id)->value('status'))->toBe('error');
});

it('não aceita conectar o LojanaRua colando token manualmente', function () {
    $store = Store::factory()->create();
    Sanctum::actingAs($store->owner);

    $this->postJson('/api/seller/erp/connections', ['provider' => 'lojanarua', 'credentials' => ['token' => 'x']])->assertStatus(422);
});

it('importa o catálogo do ERP com preço, estoque e situação', function () {
    Http::fake([ERP.'/marketplace/products*' => Http::sequence()
        ->push(['data' => [['id' => 'p-1', 'code' => 'CAM-01', 'name' => 'Camiseta', 'description' => 'Algodão', 'price_cents' => 4990, 'stock' => 8, 'active' => true]], 'meta' => ['pagination' => ['last_page' => 1]]])
        ->push(['data' => [], 'meta' => ['pagination' => ['last_page' => 1]]])]);
    $connection = lnrConnection();

    $stats = app(ProductSyncService::class)->syncAll($connection);

    $product = Product::where('external_source', 'lojanarua')->where('external_id', 'p-1')->sole();
    expect($stats)->toBe(['created' => 1, 'updated' => 0])
        ->and([$product->store_id, $product->title, (float) $product->price, $product->stock, $product->sku, $product->status])
        ->toBe([$connection->store_id, 'Camiseta', 49.9, 8, 'CAM-01', 'active']);
    Http::assertSent(fn (Request $r) => $r->hasHeader('Authorization', 'Bearer 1|tokentecnico'));
});

it('envia o pedido com os produtos do ERP, valores em centavos e endereço', function () {
    Http::fake([ERP.'/marketplace/orders' => Http::response(['data' => ['id' => 'erp-order-uuid', 'status' => 'confirmed', 'warnings' => []]], 201)]);
    $product = Product::factory()->create(['external_source' => 'lojanarua', 'external_id' => 'p-1']);
    $order = Order::create([
        'buyer_id' => User::factory()->create(['name' => 'João', 'email' => 'joao@example.com'])->id, 'store_id' => $product->store_id,
        'delivery_method' => 'local_delivery', 'payment_method' => 'pix', 'subtotal' => 99.8, 'shipping_fee' => 15, 'discount' => 5, 'total' => 109.8,
        'delivery_address' => ['rua' => 'Rua A', 'numero' => 123, 'bairro' => 'Centro', 'cidade' => 'São Paulo', 'uf' => 'SP', 'cep' => '01000-000'],
    ]);
    $order->items()->create(['product_id' => $product->id, 'title' => 'Camiseta', 'unit_price' => 49.9, 'quantity' => 2]);

    expect(lnrProvider()->pushOrder($order))->toBe('erp-order-uuid');

    Http::assertSent(fn (Request $r) => $r['external_id'] === (string) $order->id
        && $r['items'] === [['product_id' => 'p-1', 'quantity' => 2, 'unit_price_cents' => 4990]]
        && $r['discount_cents'] === 500 && $r['shipping_cents'] === 1500
        && $r['customer']['email'] === 'joao@example.com'
        && $r['customer']['address'] === ['street' => 'Rua A', 'number' => '123', 'district' => 'Centro', 'city' => 'São Paulo', 'state' => 'SP', 'zip' => '01000-000']);
});

it('recusa enviar pedido com produto que não veio do ERP', function () {
    Http::fake();
    $product = Product::factory()->create(['external_source' => null, 'external_id' => null]);
    $order = Order::create(['buyer_id' => User::factory()->create()->id, 'store_id' => $product->store_id, 'delivery_method' => 'pickup', 'subtotal' => 10, 'total' => 10]);
    $order->items()->create(['product_id' => $product->id, 'title' => 'Avulso', 'unit_price' => 10, 'quantity' => 1]);

    expect(fn () => lnrProvider()->pushOrder($order))->toThrow(ErpException::class, 'não veio do ERP');
    Http::assertNothingSent();
});

it('cancelar o pedido aqui cancela no ERP e libera a reserva', function () {
    Queue::fake();
    $product = Product::factory()->create(['stock' => 3]);
    $connection = lnrConnection($product->store);
    $order = Order::create(['buyer_id' => User::factory()->create()->id, 'store_id' => $product->store_id, 'delivery_method' => 'pickup', 'payment_method' => 'on_pickup', 'subtotal' => 10, 'total' => 10]);
    $order->items()->create(['product_id' => $product->id, 'title' => 'x', 'unit_price' => 10, 'quantity' => 1]);

    app(OrderService::class)->cancel($order, 'Teste');

    Queue::assertPushed(CancelOrderInErp::class, fn ($job) => $job->order->is($order) && $job->erpConnection->is($connection));

    Http::fake([ERP.'/marketplace/orders/*/cancel' => Http::sequence()->push(['data' => ['status' => 'canceled']])->push(['error' => ['message' => 'Not found']], 404)]);
    (new CancelOrderInErp($order, $connection))->handle(app(ErpManager::class));
    (new CancelOrderInErp($order, $connection))->handle(app(ErpManager::class)); // pedido que nunca chegou ao ERP: ignora
    Http::assertSent(fn (Request $r) => $r->url() === ERP."/marketplace/orders/{$order->id}/cancel");
});

it('não cria no ERP um pedido já cancelado quando a fila atrasa', function () {
    Http::fake();
    $product = Product::factory()->create(['external_source' => 'lojanarua', 'external_id' => 'p-1']);
    $order = Order::create(['buyer_id' => User::factory()->create()->id, 'store_id' => $product->store_id, 'delivery_method' => 'pickup', 'subtotal' => 10, 'total' => 10, 'status' => OrderStatus::Cancelled]);

    (new \App\Jobs\PushOrderToErp($order, lnrConnection($product->store)))->handle(app(ErpManager::class));

    Http::assertNothingSent();
});

it('aviso do ERP (com o segredo) dispara a ressincronização do catálogo', function () {
    Queue::fake();
    $connection = lnrConnection();
    $url = "/api/webhooks/erp/lojanarua/{$connection->id}";

    $this->postJson("{$url}?secret=errado", ['event' => 'catalog.changed'])->assertUnauthorized();
    Queue::assertNotPushed(SyncErpProducts::class);

    $this->postJson("{$url}?secret=segredo-do-webhook", ['event' => 'catalog.changed'])->assertOk()->assertJsonPath('received', 1);
    Queue::assertPushed(SyncErpProducts::class);
});

it('emite a nota pelo ERP aguardando a SEFAZ e monta os links dos arquivos', function () {
    Http::fake([
        ERP.'/marketplace/orders/77/invoice' => Http::sequence()
            ->push(['data' => ['id' => 'doc-1', 'number' => 15, 'series' => 1, 'status' => 'signed']])
            ->push(['data' => ['id' => 'doc-1', 'number' => 15, 'series' => 1, 'status' => 'processing']])
            ->push(['data' => ['id' => 'doc-1', 'number' => 15, 'series' => 1, 'status' => 'authorized', 'access_key' => str_repeat('3', 44),
                'pdf_path' => '/api/v1/marketplace/documents/t/doc-1/pdf?signature=abc', 'xml_path' => '/api/v1/marketplace/documents/t/doc-1/xml?signature=def']]),
    ]);

    $invoice = lnrProvider()->generateInvoice('77');

    expect($invoice)->toBe([
        'number' => '15', 'series' => '1', 'access_key' => str_repeat('3', 44),
        'pdf_url' => 'https://erp.test/api/v1/marketplace/documents/t/doc-1/pdf?signature=abc',
        'xml_url' => 'https://erp.test/api/v1/marketplace/documents/t/doc-1/xml?signature=def',
        'external_id' => 'doc-1',
    ]);
});

it('nota recusada pela SEFAZ vira erro claro', function () {
    Http::fake([ERP.'/marketplace/orders/77/invoice' => Http::response(['data' => ['id' => 'doc-1', 'status' => 'rejected', 'status_message' => 'Rejeição 539: duplicidade']])]);

    expect(fn () => lnrProvider()->generateInvoice('77'))->toThrow(ErpException::class, 'Rejeição 539');
});
