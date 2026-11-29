<?php

use App\Enums\OrderStatus;
use App\Jobs\RefundPayment;
use App\Models\Order;
use App\Models\Product;
use App\Models\Store;
use App\Models\User;
use App\Services\OrderService;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Sanctum;

function orderPayload(Store $store, Product $product, int $qty = 1, array $extra = []): array
{
    return $extra + [
        'store_id' => $store->id,
        'delivery_method' => 'pickup',
        'payment_method' => 'on_pickup',
        'items' => [['product_id' => $product->id, 'quantity' => $qty]],
    ];
}

it('decrements stock when an order is placed', function () {
    $product = Product::factory()->create(['stock' => 5]);
    Sanctum::actingAs(User::factory()->create(['role' => 'buyer']));

    $this->postJson('/api/orders', orderPayload($product->store, $product, 2))->assertCreated();

    expect($product->fresh()->stock)->toBe(3);
});

it('rejects insufficient stock without changing it', function () {
    $product = Product::factory()->create(['stock' => 1]);
    Sanctum::actingAs(User::factory()->create(['role' => 'buyer']));

    $this->postJson('/api/orders', orderPayload($product->store, $product, 3))->assertStatus(422);

    expect($product->fresh()->stock)->toBe(1);
});

it('blocks buying from your own store', function () {
    $product = Product::factory()->create();
    Sanctum::actingAs($product->store->owner);

    $this->postJson('/api/orders', orderPayload($product->store, $product))->assertStatus(422);
});

it('blocks stores on vacation', function () {
    $product = Product::factory()->for(Store::factory()->state(['vacation_mode' => true]))->create();
    Sanctum::actingAs(User::factory()->create(['role' => 'buyer']));

    $this->postJson('/api/orders', orderPayload($product->store, $product))->assertStatus(422);
});

it('restores stock when the buyer cancels', function () {
    $product = Product::factory()->create(['stock' => 5]);
    Sanctum::actingAs($buyer = User::factory()->create(['role' => 'buyer']));

    $id = $this->postJson('/api/orders', orderPayload($product->store, $product, 2))->json('id');
    $this->postJson("/api/orders/{$id}/cancel")->assertOk();

    expect($product->fresh()->stock)->toBe(5);
});

it('restores stock only once when cancellation receives a stale order', function () {
    $product = Product::factory()->create(['stock' => 5]);
    Sanctum::actingAs(User::factory()->create(['role' => 'buyer']));
    $id = $this->postJson('/api/orders', orderPayload($product->store, $product, 2))
        ->assertCreated()->json('id');
    $staleOrder = Order::findOrFail($id);
    $service = app(OrderService::class);

    $service->cancel($staleOrder, 'Cancelado');
    expect(fn () => $service->cancel($staleOrder, 'Cancelado novamente'))
        ->toThrow(ValidationException::class);
    expect($product->fresh()->stock)->toBe(5);
});

it('queues one refund when a cancelled order receives a repeated approval', function () {
    Queue::fake([RefundPayment::class]);
    $product = Product::factory()->create(['stock' => 5]);
    $store = $product->store;
    $store->paymentAccounts()->create([
        'provider' => 'mercadopago',
        'credentials' => ['access_token' => 'test'],
        'active' => true,
    ]);
    Sanctum::actingAs(User::factory()->create(['role' => 'buyer']));
    $id = $this->postJson('/api/orders', orderPayload($store, $product, extra: ['payment_method' => 'card']))
        ->assertCreated()->json('id');
    $order = Order::findOrFail($id);
    $this->postJson("/api/orders/{$id}/cancel")->assertOk();
    Http::fake(['*/v1/payments/123' => Http::response([
        'id' => 123, 'status' => 'approved', 'external_reference' => (string) $id,
        'transaction_amount' => (float) $order->total,
    ])]);

    $url = "/api/webhooks/payments/mercadopago/{$store->id}";
    $event = ['type' => 'payment', 'data' => ['id' => '123']];
    $this->postJson($url, $event)->assertOk();
    $this->postJson($url, $event)->assertOk();

    expect($order->fresh()->status)->toBe(OrderStatus::Cancelled)
        ->and($order->payments()->where('status', 'approved')->count())->toBe(1)
        ->and($product->fresh()->stock)->toBe(5);
    Queue::assertPushed(RefundPayment::class, 1);
});
