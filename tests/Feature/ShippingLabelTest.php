<?php

use App\Models\Order;
use App\Models\Product;
use Laravel\Sanctum\Sanctum;

function orderFor(Product $product, string $status = 'preparing'): Order
{
    $order = Order::create([
        'buyer_id' => \App\Models\User::factory()->create()->id,
        'store_id' => $product->store_id,
        'status' => $status,
        'delivery_method' => 'local_delivery',
        'delivery_address' => ['text' => 'Rua A, 10 - Centro'],
        'subtotal' => 100, 'total' => 100,
    ]);
    $order->items()->create(['product_id' => $product->id, 'title' => 'Tênis', 'unit_price' => 100, 'quantity' => 2, 'variant_label' => '42']);

    return $order;
}

it('returns label data and stamps the order as printed', function () {
    $product = Product::factory()->create();
    $order = orderFor($product);
    Sanctum::actingAs($product->store->owner);

    $res = $this->postJson('/api/seller/orders/labels', ['ids' => [$order->id]])->assertOk();

    $res->assertJsonPath('0.code', 'LNR'.str_pad((string) $order->id, 6, '0', STR_PAD_LEFT))
        ->assertJsonPath('0.recipient.address', 'Rua A, 10 - Centro')
        ->assertJsonPath('0.total_quantity', 2)
        ->assertJsonPath('0.items.0.variant', '42');
    expect($order->fresh()->label_printed_at)->not->toBeNull();
});

it('refuses labels for unpaid or cancelled orders', function () {
    $product = Product::factory()->create();
    $pending = orderFor($product, 'pending');
    Sanctum::actingAs($product->store->owner);

    $this->postJson('/api/seller/orders/labels', ['ids' => [$pending->id]])->assertStatus(422);
    expect($pending->fresh()->label_printed_at)->toBeNull();
});

it('forbids printing labels for another store order', function () {
    $order = orderFor(Product::factory()->create());
    Sanctum::actingAs(Product::factory()->create()->store->owner);

    $this->postJson('/api/seller/orders/labels', ['ids' => [$order->id]])->assertForbidden();
});
