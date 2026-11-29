<?php

use App\Models\Product;
use App\Models\Store;
use App\Models\User;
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
    Sanctum::actingAs($product->store->user);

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
