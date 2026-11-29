<?php

use App\Models\Product;
use App\Models\Review;
use App\Models\User;
use Illuminate\Support\Facades\Storage;

it('seeds the demo catalog and serves it publicly without login', function () {
    Storage::fake('public');
    $this->artisan('db:seed', ['--class' => \Database\Seeders\DemoCatalogSeeder::class, '--force' => true])->assertSuccessful();

    expect(Product::where('slug', 'like', 'demo-%')->count())->toBeGreaterThan(40);

    $res = $this->getJson('/api/products?sort=best_selling')->assertOk(); // sem token
    expect($res->json('data'))->not->toBeEmpty();
    expect($res->json('data.0.images.0.url'))->toContain('demo/');

    $this->getJson('/api/products?on_sale=1')->assertOk()->assertJsonPath('data.0.on_sale', true);
    expect(Review::count())->toBeGreaterThan(100);
});

it('filters by parent category including its subcategories', function () {
    Storage::fake('public');
    $this->artisan('db:seed', ['--class' => \Database\Seeders\DemoCatalogSeeder::class, '--force' => true]);

    $eletronicos = \App\Models\Category::where('slug', 'eletronicos')->value('id');
    $res = $this->getJson("/api/products?category={$eletronicos}")->assertOk();

    expect($res->json('total'))->toBeGreaterThan(10);
});

it('is idempotent and can be fully removed', function () {
    Storage::fake('public');
    $seed = fn () => $this->artisan('db:seed', ['--class' => \Database\Seeders\DemoCatalogSeeder::class, '--force' => true]);

    $seed();
    $count = Product::count();
    $seed();
    expect(Product::count())->toBe($count);

    \Database\Seeders\DemoCatalogSeeder::purge();
    expect(Product::count())->toBe(0)->and(User::where('email', 'like', '%@demo.lojanarua.test')->count())->toBe(0);
});
