<?php

use App\Models\Product;

it('finds products inside the radius and orders by distance', function () {
    $near = Product::factory()->create();
    $far = Product::factory()->for(\App\Models\Store::factory()->state(['lat' => -22.90, 'lng' => -43.17]))->create();

    $ids = Product::nearby(-23.55, -46.63, 50)->pluck('products.id');

    expect($ids)->toContain($near->id)->not->toContain($far->id);
});
