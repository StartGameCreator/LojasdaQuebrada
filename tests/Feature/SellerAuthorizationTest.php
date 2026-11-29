<?php

use App\Models\Product;
use App\Models\User;
use Laravel\Sanctum\Sanctum;

it('forbids a seller from editing another seller product', function () {
    $product = Product::factory()->create();
    $other = Product::factory()->create();
    Sanctum::actingAs($other->store->owner);

    $this->putJson("/api/seller/products/{$product->id}", ['title' => 'x'])->assertForbidden();
    $this->putJson("/api/seller/products/{$product->id}/variants", ['variants' => []])->assertForbidden();
});

it('forbids buyers from seller routes', function () {
    Sanctum::actingAs(User::factory()->create(['role' => 'buyer']));

    $this->getJson('/api/seller/products')->assertForbidden();
});

it('lets the owner edit the product', function () {
    $product = Product::factory()->create();
    Sanctum::actingAs($product->store->owner);

    $this->putJson("/api/seller/products/{$product->id}", ['title' => 'Novo título'])->assertOk();
});

it('does not delete a product that already has sales', function () {
    $product = Product::factory()->create();
    $order = \App\Models\Order::create([
        'buyer_id' => \App\Models\User::factory()->create()->id, 'store_id' => $product->store_id,
        'delivery_method' => 'pickup', 'subtotal' => 100, 'total' => 100,
    ]);
    $order->items()->create(['product_id' => $product->id, 'title' => 'x', 'unit_price' => 100, 'quantity' => 1]);
    Sanctum::actingAs($product->store->owner);

    $this->deleteJson("/api/seller/products/{$product->id}")->assertStatus(422);
    expect(Product::find($product->id))->not->toBeNull();
});
