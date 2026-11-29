<?php

use App\Models\Product;
use App\Models\User;
use Laravel\Sanctum\Sanctum;

it('registers a user and returns a token', function () {
    $this->postJson('/api/register', [
        'name' => 'Maria', 'email' => 'maria@example.com', 'password' => 'segredo123',
        'password_confirmation' => 'segredo123', 'role' => 'buyer',
    ])->assertCreated()->assertJsonStructure(['token', 'user' => ['id', 'email']]);
});

it('does not allow self-registering as master', function () {
    $this->postJson('/api/register', [
        'name' => 'X', 'email' => 'x@example.com', 'password' => 'segredo123',
        'password_confirmation' => 'segredo123', 'role' => 'master',
    ])->assertStatus(422);
});

it('logs in with the right password and rejects the wrong one', function () {
    User::factory()->create(['email' => 'a@example.com', 'password' => 'segredo123', 'role' => 'buyer']);

    $this->postJson('/api/login', ['email' => 'a@example.com', 'password' => 'segredo123'])
        ->assertOk()->assertJsonStructure(['token']);
    $this->postJson('/api/login', ['email' => 'a@example.com', 'password' => 'errada!!'])->assertStatus(422);
    $this->postJson('/api/login', ['email' => 'nao@existe.com', 'password' => 'segredo123'])->assertStatus(422);
});

it('creates the master user with the artisan command', function () {
    $this->artisan('master:create', ['--password' => 'senhaforte1'])->assertSuccessful();

    $master = User::where('email', 'elvis@luzicity.com.br')->first();
    expect($master->role)->toBe('master')->and($master->isMaster())->toBeTrue();
    $this->postJson('/api/login', ['email' => 'elvis@luzicity.com.br', 'password' => 'senhaforte1'])->assertOk();
});

it('lets the master manage any store but not ordinary users', function () {
    $product = Product::factory()->create();
    $master = User::factory()->create(['role' => 'master']);

    Sanctum::actingAs($master);
    $this->getJson('/api/admin/overview')->assertOk();
    // Policy bypass: o Master edita o anúncio de qualquer loja pelo registro.
    expect(\Illuminate\Support\Facades\Gate::forUser($master)->allows('manage', $product))->toBeTrue();

    Sanctum::actingAs($product->store->owner);
    $this->getJson('/api/admin/overview')->assertForbidden();
});

it('keeps at least one master', function () {
    $master = User::factory()->create(['role' => 'master']);
    Sanctum::actingAs($master);

    $this->patchJson("/api/admin/users/{$master->id}", ['role' => 'buyer'])->assertStatus(422);
});

it('has every users column the app writes to (role, phone, notify_email)', function () {
    foreach (['role', 'phone', 'notify_email'] as $col) {
        expect(\Illuminate\Support\Facades\Schema::hasColumn('users', $col))->toBeTrue("falta users.$col: rode php artisan migrate");
    }
});

it('registers a seller with phone', function () {
    $this->postJson('/api/register', [
        'name' => 'Loja', 'email' => 'loja@example.com', 'password' => 'segredo123',
        'password_confirmation' => 'segredo123', 'role' => 'seller', 'phone' => '11999990000',
    ])->assertCreated();
    $this->assertDatabaseHas('users', ['email' => 'loja@example.com', 'phone' => '11999990000']);
});
